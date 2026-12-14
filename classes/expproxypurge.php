<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_proxy_purge
 */

/**
 * Tells the reverse proxies and CDNs in front of the site what changed.
 *
 * The kernel's content cache manager announces every change it clears the view cache for:
 * content/cache (the node and object lists of Smart View Cache Clear) and content/cache/all. This
 * class listens to both (settings/site.ini.append.php [Event]), turns a change into the same purge
 * tags the kernel's HTTP cache uses for its own pages (ezpHttpCacheListener::purgeNodes()) plus the
 * URLs of the changed nodes, collects them for the whole request, and sends them once at its end
 * through every driver of exp_proxy_purge.ini [GeneralSettings] Drivers[]. Large batches, and drivers
 * that may not run inside a web request, go to a queue the cron part "exp_proxy_purge" sends.
 */
class expProxyPurge
{
    /** @var expProxyPurgeBatch|null what this request has to purge */
    private static $batch = null;
    /** @var bool flush() is registered for the end of this request */
    private static $flushRegistered = false;
    /** @var bool listeners attached by registerListeners() (scripts) */
    private static $listenersAttached = false;

    // ── Settings ─────────────────────────────────────────────────────────

    private static function ini()
    {
        return eZINI::instance( 'exp_proxy_purge.ini' );
    }

    private static function general( $name, $default = '' )
    {
        $ini = self::ini();
        return $ini->hasVariable( 'GeneralSettings', $name ) ? $ini->variable( 'GeneralSettings', $name ) : $default;
    }

    public static function isEnabled()
    {
        return self::general( 'Enabled', 'disabled' ) === 'enabled';
    }

    /**
     * Whether this runs inside a web request. Not PHP_SAPI alone: a persistent worker (Exponential Velocity and
     * similar application servers) answers web requests from the CLI SAPI, with REQUEST_METHOD set per request.
     */
    public static function isWebRequest()
    {
        return PHP_SAPI !== 'cli' || !empty( $_SERVER['REQUEST_METHOD'] );
    }

    /** Absolute base URLs of the public site, without a trailing slash: the URLs of a change are built on them. */
    public static function siteUrls()
    {
        $urls = array();
        foreach ( (array)self::general( 'SiteUrls', array() ) as $url )
        {
            $url = rtrim( trim( (string)$url ), '/' );
            if ( $url !== '' && preg_match( '#^https?://[^\s/]+(/[^\s]*)?$#i', $url ) )
                $urls[] = $url;
        }
        return $urls;
    }

    /**
     * What a content change purges: "tags" (the changed nodes, objects and parents) or "all". inherit
     * follows the kernel's httpcache.ini [HttpCacheSettings] ContentChangePurges, so the proxies purge
     * what the kernel's own cache purges.
     */
    public static function changePurges()
    {
        $mode = strtolower( (string)self::general( 'ChangePurges', 'inherit' ) );
        if ( $mode === 'inherit' )
        {
            $http = eZINI::instance( 'httpcache.ini' );
            $mode = $http->hasVariable( 'HttpCacheSettings', 'ContentChangePurges' )
                ? strtolower( (string)$http->variable( 'HttpCacheSettings', 'ContentChangePurges' ) ) : 'all';
        }
        return $mode === 'tags' ? 'tags' : 'all';
    }

    /**
     * The response header the pages carry their tags in, as the kernel sends it (httpcache.ini
     * TagHeader, read with the kernel's own ezpHttpCacheContract::tagHeaderName()), so the tags a
     * driver purges are the tags the pages were served with. [GeneralSettings] TagHeader=<name> sets it
     * when the header is added by something else; '' when no header is sent.
     */
    public static function tagHeader()
    {
        $own = trim( (string)self::general( 'TagHeader', 'inherit' ) );
        if ( $own !== '' && strtolower( $own ) !== 'inherit' )
            return strtolower( $own ) === 'disabled' ? '' : $own;
        $http = eZINI::instance( 'httpcache.ini' );
        $value = $http->hasVariable( 'HttpCacheSettings', 'TagHeader' ) ? $http->variable( 'HttpCacheSettings', 'TagHeader' ) : '';
        $legacy = $http->hasVariable( 'HttpCacheSettings', 'ProxyHeaders' ) ? $http->variable( 'HttpCacheSettings', 'ProxyHeaders' ) : '';
        if ( class_exists( 'ezpHttpCacheContract' ) && method_exists( 'ezpHttpCacheContract', 'tagHeaderName' ) )
            return ezpHttpCacheContract::tagHeaderName( $value, $legacy );
        $value = trim( (string)$value );
        return in_array( strtolower( $value ), array( '', 'disabled', 'false', 'off', 'none' ), true ) ? '' : $value;
    }

    /**
     * The configured drivers, by name.
     *
     * @param string[]|null $only names to build (null: [GeneralSettings] Drivers[])
     * @return expProxyPurgeDriver[]
     */
    public static function drivers( $only = null )
    {
        $ini = self::ini();
        $types = $ini->hasVariable( 'DriverSettings', 'Types' ) ? (array)$ini->variable( 'DriverSettings', 'Types' ) : array();
        $names = $only !== null ? (array)$only : (array)self::general( 'Drivers', array() );
        $tagHeader = self::tagHeader();
        $drivers = array();
        foreach ( $names as $name )
        {
            $name = trim( (string)$name );
            if ( $name === '' || isset( $drivers[$name] ) || !$ini->hasGroup( 'Driver_' . $name ) )
            {
                if ( $name !== '' && !$ini->hasGroup( 'Driver_' . $name ) )
                    self::log( 'driver "' . $name . '" has no [Driver_' . $name . '] group; skipped' );
                continue;
            }
            $settings = $ini->group( 'Driver_' . $name );
            $type = isset( $settings['Type'] ) ? strtolower( (string)$settings['Type'] ) : '';
            $class = isset( $types[$type] ) ? $types[$type] : '';
            if ( $class === '' || !class_exists( $class ) || !is_subclass_of( $class, 'expProxyPurgeDriver' ) )
            {
                self::log( 'driver "' . $name . '": type "' . $type . '" has no driver class ([DriverSettings] Types[]); skipped' );
                continue;
            }
            $drivers[$name] = new $class( $name, $settings, $tagHeader );
        }
        return $drivers;
    }

    // ── What a change purges ─────────────────────────────────────────────

    /**
     * The purge tags of a content change, the ones the kernel's HTTP cache purges for it
     * (ezpHttpCacheListener::purgeNodes()): each node's location (l), the lists of its children (pl)
     * and pages relating to it (rl); each object's content (c) and pages relating to it (r); and dq,
     * the pages whose blocks run queries. With ChangePurges=all, the one tag every page carries.
     *
     * @return string[]
     */
    public static function tagsForChange( array $nodeIDs, array $objectIDs, $mode = null )
    {
        if ( ( $mode !== null ? $mode : self::changePurges() ) !== 'tags' )
            return array( 'ez-all' );
        $tags = array();
        foreach ( $nodeIDs as $id )
        {
            $tags[] = 'l' . (int)$id;
            $tags[] = 'pl' . (int)$id;
            $tags[] = 'rl' . (int)$id;
        }
        foreach ( $objectIDs as $id )
        {
            $tags[] = 'c' . (int)$id;
            $tags[] = 'r' . (int)$id;
        }
        $tags[] = 'dq';
        return array_values( array_unique( $tags ) );
    }

    /**
     * The public URLs of nodes: each node's URL alias, without the siteaccess PathPrefix, on every base
     * of SiteUrls[]; the node of the site's root is "/".
     *
     * @param int[] $nodeIDs
     * @return string[]
     */
    public static function urlsForNodes( array $nodeIDs )
    {
        $sites = self::siteUrls();
        $nodeIDs = array_values( array_unique( array_filter( array_map( 'intval', $nodeIDs ) ) ) );
        $max = (int)self::general( 'MaxNodeUrls', 200 );
        if ( !$sites || !$nodeIDs )
            return array();
        if ( $max > 0 && count( $nodeIDs ) > $max )
            $nodeIDs = array_slice( $nodeIDs, 0, $max );
        $prefix = trim( (string)self::general( 'PathPrefix', '' ), '/' );
        $rootNode = (int)self::general( 'RootNodeID', 0 );
        $nodes = eZContentObjectTreeNode::fetch( $nodeIDs, false, true );
        if ( $nodes instanceof eZContentObjectTreeNode )
            $nodes = array( $nodes );
        $paths = array();
        foreach ( is_array( $nodes ) ? $nodes : array() as $node )
        {
            if ( !$node instanceof eZContentObjectTreeNode )
                continue;
            $path = self::publicPath( (string)$node->attribute( 'url_alias' ), $prefix );
            if ( $rootNode > 0 && (int)$node->attribute( 'node_id' ) === $rootNode )
                $path = '/';
            if ( $path !== null )
                $paths[$path] = true;
            // The URL the page had before this change (a renamed article gets a new alias; the proxy still holds
            // the page under the old one), its translations and custom aliases: the newest HistoryUrlsPerNode.
            foreach ( self::otherAliases( (int)$node->attribute( 'node_id' ) ) as $alias )
            {
                $other = self::publicPath( $alias, $prefix );
                if ( $other !== null && $other !== '/' )
                    $paths[$other] = true;
            }
        }
        $urls = array();
        foreach ( $sites as $site )
        {
            foreach ( array_keys( $paths ) as $path )
                $urls[] = $site . ( $path === '/' ? '/' : $path );
        }
        return $urls;
    }

    /**
     * Every other URL alias of a node, newest first: history entries (the alias before a rename or move),
     * translations and custom aliases. At most [GeneralSettings] HistoryUrlsPerNode (0: none).
     *
     * @return string[] alias paths without a leading slash
     */
    public static function otherAliases( $nodeID )
    {
        $max = (int)self::general( 'HistoryUrlsPerNode', 5 );
        if ( $max <= 0 || !class_exists( 'eZURLAliasML' ) )
            return array();
        $rows = eZURLAliasML::fetchByAction( 'eznode', (int)$nodeID, false, false, true );
        if ( !is_array( $rows ) )
            return array();
        usort( $rows, function ( $a, $b ) { return (int)$b->attribute( 'id' ) - (int)$a->attribute( 'id' ); } );
        $paths = array();
        foreach ( $rows as $row )
        {
            $path = trim( (string)$row->getPath(), '/' );
            if ( $path !== '' && !in_array( $path, $paths, true ) )
                $paths[] = $path;
            if ( count( $paths ) >= $max )
                break;
        }
        return $paths;
    }

    /**
     * A node's URL alias as the visitor sees it: the PathPrefix removed; an alias outside the prefix (a
     * PathPrefixExclude tree such as media or shared folders) is kept whole, as the site serves it. Each
     * segment URL-encoded, a leading slash.
     */
    public static function publicPath( $alias, $prefix )
    {
        $alias = trim( (string)$alias, '/' );
        $prefix = trim( (string)$prefix, '/' );
        if ( $prefix !== '' )
        {
            if ( strcasecmp( $alias, $prefix ) === 0 )
                $alias = '';
            elseif ( strncasecmp( $alias, $prefix . '/', strlen( $prefix ) + 1 ) === 0 )
                $alias = substr( $alias, strlen( $prefix ) + 1 );
        }
        if ( $alias === '' )
            return '/';
        return '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $alias ) ) );
    }

    // ── Kernel events ────────────────────────────────────────────────────

    /** content/cache: the nodes and objects whose view cache Smart View Cache Clear cleared. */
    public static function onContentCache( $nodeList = array(), $objectList = array() )
    {
        if ( !self::isEnabled() )
            return;
        $nodeList = (array)$nodeList;
        $objectList = (array)$objectList;
        $batch = new expProxyPurgeBatch();
        $batch->addTags( self::tagsForChange( $nodeList, $objectList ) );
        if ( self::changePurges() === 'all' )
            $batch->setAll( true );
        foreach ( self::urlsForNodes( $nodeList ) as $url )
            $batch->addUrl( $url );
        self::add( $batch );
    }

    /** content/cache/all: every page may have changed. */
    public static function onCacheAll()
    {
        if ( !self::isEnabled() )
            return;
        $batch = new expProxyPurgeBatch();
        $batch->setAll( true )->addTag( 'ez-all' );
        self::add( $batch );
    }

    /**
     * For scripts (eZScript, cron parts, console commands), where site.ini [Event] listeners are not
     * attached: attach the two listeners so a publish made by the script purges too.
     */
    public static function registerListeners()
    {
        if ( self::$listenersAttached || !class_exists( 'ezpEvent' ) )
            return;
        $events = ezpEvent::getInstance();
        $events->attach( 'content/cache', 'expProxyPurge::onContentCache' );
        $events->attach( 'content/cache/all', 'expProxyPurge::onCacheAll' );
        self::$listenersAttached = true;
    }

    // ── Collect, then send once ──────────────────────────────────────────

    /** Adds to this request's batch; flush() sends it when the request ends. */
    public static function add( expProxyPurgeBatch $batch )
    {
        if ( $batch->isEmpty() )
            return;
        if ( self::$batch === null )
            self::$batch = new expProxyPurgeBatch();
        self::$batch->merge( $batch );
        if ( !self::$flushRegistered )
        {
            self::$flushRegistered = true;
            if ( class_exists( 'eZExecution' ) && method_exists( 'eZExecution', 'addCleanupHandler' ) )
                eZExecution::addCleanupHandler( array( __CLASS__, 'flush' ) );
            register_shutdown_function( array( __CLASS__, 'flush' ) );
        }
    }

    /** This request's batch so far (a copy), for the status page and the tests. */
    public static function pending()
    {
        $copy = new expProxyPurgeBatch();
        return self::$batch !== null ? $copy->merge( self::$batch ) : $copy;
    }

    /**
     * Sends this request's batch (once; a second call finds it empty). A web request queues a batch
     * larger than QueueThreshold, so the visitor's page is not held up by many purge requests.
     */
    public static function flush()
    {
        $batch = self::$batch;
        self::$batch = null;
        self::$flushRegistered = false;
        if ( $batch === null || $batch->isEmpty() )
            return array();
        $threshold = (int)self::general( 'QueueThreshold', 50 );
        if ( self::isWebRequest() && $threshold > 0 && $batch->count() > $threshold )
        {
            self::enqueue( $batch, null );
            return array();
        }
        return self::dispatch( $batch );
    }

    /**
     * Sends a batch through the drivers. A driver that may not send now (a command in a web request)
     * gets its part queued instead.
     *
     * @param string[]|null $driverNames null: every configured driver
     * @return array driver name => results
     */
    public static function dispatch( expProxyPurgeBatch $batch, $dryRun = false, $driverNames = null, $mayQueue = true )
    {
        $http = expProxyPurgeHttp::fromIni( $dryRun );
        $all = array();
        foreach ( self::drivers( $driverNames ) as $name => $driver )
        {
            if ( !$driver->canSendNow() && !$dryRun )
            {
                if ( $mayQueue )
                    self::enqueue( $batch, $name );
                $all[$name] = array( array( 'ok' => true, 'queued' => true, 'status' => 0, 'attempts' => 0, 'error' => '', 'dry_run' => false,
                                            'request' => array( 'method' => 'QUEUE', 'url' => '', 'headers' => array(), 'body' => null, 'label' => 'queued for the cron part' ) ) );
                continue;
            }
            $started = microtime( true );
            try
            {
                $results = $driver->send( $batch, $http );
            }
            catch ( Throwable $e )
            {
                $results = array( array( 'ok' => false, 'status' => 0, 'attempts' => 0, 'error' => get_class( $e ) . ': ' . $e->getMessage(),
                                         'dry_run' => $dryRun, 'request' => array( 'method' => '', 'url' => '', 'headers' => array(), 'body' => null, 'label' => 'driver error' ) ) );
            }
            $ms = (int)round( ( microtime( true ) - $started ) * 1000 );
            $failed = 0;
            foreach ( $results as $result )
            {
                if ( !$result['ok'] )
                    $failed++;
                self::log( sprintf( '%s %s %s %s -> %s%s', $dryRun ? 'DRY' : ( $result['ok'] ? 'OK' : 'FAIL' ), $name,
                    $result['request']['method'], $result['request']['url'],
                    $dryRun ? 'not sent' : ( $result['status'] . ' in ' . $result['attempts'] . ' attempt(s)' ),
                    $result['error'] !== '' ? ' (' . $result['error'] . ')' : '' ) );
            }
            if ( !$dryRun )
                self::recordStatus( $name, $driver->type(), $batch, $results, $ms );
            // a failed send of a driver that could retry later is queued once more
            if ( $failed && !$dryRun && $mayQueue && self::general( 'QueueFailures', 'enabled' ) === 'enabled' )
                self::enqueue( $batch, $name, true );
            $all[$name] = $results;
        }
        return $all;
    }

    // ── Queue (cron part exp_proxy_purge) ────────────────────────────────

    public static function storageDir()
    {
        $dir = class_exists( 'eZSys' ) ? eZSys::varDirectory() : 'var';
        return rtrim( $dir, '/' ) . '/exp_proxy_purge';
    }

    private static function ensureDir( $dir )
    {
        if ( is_dir( $dir ) )
            return true;
        return class_exists( 'eZDir' ) ? eZDir::mkdir( $dir, false, true ) : @mkdir( $dir, 0775, true );
    }

    /** Writes a batch to the queue, for one driver ($driver) or all (null). */
    public static function enqueue( expProxyPurgeBatch $batch, $driver = null, $retry = false )
    {
        $dir = self::storageDir() . '/queue';
        if ( !self::ensureDir( $dir ) )
        {
            self::log( 'FAIL queue: cannot create ' . $dir );
            return false;
        }
        $data = array( 'created' => time(), 'driver' => $driver, 'retry' => (bool)$retry, 'batch' => $batch->toArray() );
        $file = $dir . '/' . sprintf( '%.6f', microtime( true ) ) . '-' . bin2hex( random_bytes( 4 ) ) . '.json';
        $ok = file_put_contents( $file . '.tmp', json_encode( $data, JSON_UNESCAPED_SLASHES ) ) !== false && rename( $file . '.tmp', $file );
        self::log( ( $ok ? 'QUEUED ' : 'FAIL queue ' ) . ( $driver !== null ? $driver : 'all drivers' ) . ': ' . $batch->summary() );
        return $ok;
    }

    /** The queued entries, oldest first. */
    public static function queueFiles()
    {
        $files = glob( self::storageDir() . '/queue/*.json' );
        if ( !$files )
            return array();
        sort( $files );
        return $files;
    }

    /**
     * Sends the queue: every entry is merged per driver (so a hundred publishes of the same page make
     * one purge), sent, and removed. An entry older than MaxQueueAge seconds is dropped with a log line.
     *
     * @return array counts: entries, sent, failed, dropped
     */
    public static function processQueue( $dryRun = false, $limit = 1000 )
    {
        $files = array_slice( self::queueFiles(), 0, max( 1, (int)$limit ) );
        $maxAge = (int)self::general( 'MaxQueueAge', 86400 );
        $perDriver = array();
        $done = array();
        $dropped = 0;
        foreach ( $files as $file )
        {
            $data = json_decode( (string)@file_get_contents( $file ), true );
            if ( !is_array( $data ) || !isset( $data['batch'] ) || $maxAge > 0 && isset( $data['created'] ) && time() - (int)$data['created'] > $maxAge )
            {
                $dropped++;
                self::log( 'DROPPED queue entry ' . basename( $file ) . ( is_array( $data ) ? ' (older than MaxQueueAge)' : ' (unreadable)' ) );
                $done[] = $file;
                continue;
            }
            $key = isset( $data['driver'] ) && $data['driver'] !== null ? (string)$data['driver'] : '*';
            if ( !isset( $perDriver[$key] ) )
                $perDriver[$key] = new expProxyPurgeBatch();
            $perDriver[$key]->merge( expProxyPurgeBatch::fromArray( (array)$data['batch'] ) );
            $done[] = $file;
        }
        $sent = 0;
        $failed = 0;
        foreach ( $perDriver as $key => $batch )
        {
            $results = self::dispatch( $batch, $dryRun, $key === '*' ? null : array( $key ), false );
            foreach ( $results as $name => $list )
            {
                foreach ( $list as $result )
                    $result['ok'] ? $sent++ : $failed++;
            }
        }
        if ( !$dryRun )
        {
            foreach ( $done as $file )
                @unlink( $file );
        }
        return array( 'entries' => count( $files ), 'sent' => $sent, 'failed' => $failed, 'dropped' => $dropped );
    }

    // ── Log and status ───────────────────────────────────────────────────

    public static function log( $line )
    {
        $file = (string)self::general( 'LogFile', 'exp_proxy_purge.log' );
        if ( $file === '' || $file === 'disabled' )
            return;
        if ( class_exists( 'eZLog' ) )
            eZLog::write( $line, basename( $file ) );
    }

    private static function statusFile()
    {
        return self::storageDir() . '/status.json';
    }

    /** Keeps the last sends for the status page (StatusEntries, default 30). */
    private static function recordStatus( $driver, $type, expProxyPurgeBatch $batch, array $results, $ms )
    {
        $dir = self::storageDir();
        if ( !self::ensureDir( $dir ) )
            return;
        $entries = self::status();
        $ok = 0;
        foreach ( $results as $result )
            $ok += $result['ok'] ? 1 : 0;
        $requests = array();
        foreach ( array_slice( $results, 0, 10 ) as $result )
            $requests[] = array( 'method' => $result['request']['method'], 'url' => $result['request']['url'],
                                 'status' => $result['status'], 'ok' => $result['ok'], 'error' => $result['error'] );
        array_unshift( $entries, array( 'time' => time(), 'driver' => $driver, 'type' => $type, 'summary' => $batch->summary(),
            'requests' => count( $results ), 'ok' => $ok, 'ms' => $ms, 'sapi' => self::isWebRequest() ? 'web' : 'cli', 'detail' => $requests ) );
        $entries = array_slice( $entries, 0, max( 1, (int)self::general( 'StatusEntries', 30 ) ) );
        $tmp = self::statusFile() . '.' . getmypid() . '.tmp';
        if ( @file_put_contents( $tmp, json_encode( $entries, JSON_UNESCAPED_SLASHES ) ) !== false )
            @rename( $tmp, self::statusFile() );
    }

    /** The last sends, newest first. */
    public static function status()
    {
        $data = is_file( self::statusFile() ) ? json_decode( (string)@file_get_contents( self::statusFile() ), true ) : null;
        return is_array( $data ) ? $data : array();
    }

    /** The last lines of the log. */
    public static function logTail( $lines = 30 )
    {
        $file = (string)self::general( 'LogFile', 'exp_proxy_purge.log' );
        // eZLog::write() writes to var/log of the installation
        $path = 'var/log/' . basename( $file );
        if ( !is_file( $path ) )
            return array();
        $all = file( $path, FILE_IGNORE_NEW_LINES );
        return is_array( $all ) ? array_slice( $all, -max( 1, (int)$lines ) ) : array();
    }

    /** Forgets this request's batch without sending it (a persistent worker between requests, the tests). */
    public static function reset()
    {
        self::$batch = null;
        self::$flushRegistered = false;
    }
}

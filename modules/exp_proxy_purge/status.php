<?php
/**
 * exp_proxy_purge/status: the drivers and their checks, the queue, the last sends and the log.
 * Answers GET (and HEAD) only; it never sends a purge.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_proxy_purge
 */

$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
if ( $method !== 'GET' && $method !== 'HEAD' )
{
    header( 'Allow: GET, HEAD' );
    return $Module->handleError( eZError::KERNEL_ACCESS_DENIED, 'kernel' );
}

$drivers = array();
foreach ( expProxyPurge::drivers() as $name => $driver )
{
    $drivers[] = array(
        'name' => $name,
        'type' => $driver->type(),
        'class' => get_class( $driver ),
        'settings' => $driver->describe(),
        'problems' => $driver->check(),
        'sends_now' => $driver->canSendNow(),
    );
}

$entries = array();
foreach ( expProxyPurge::status() as $entry )
{
    $entry['date'] = date( 'Y-m-d H:i:s', (int)$entry['time'] );
    $entries[] = $entry;
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'enabled', expProxyPurge::isEnabled() );
$tpl->setVariable( 'change_purges', expProxyPurge::changePurges() );
$tpl->setVariable( 'tag_header', expProxyPurge::tagHeader() );
$tpl->setVariable( 'site_urls', expProxyPurge::siteUrls() );
$tpl->setVariable( 'drivers', $drivers );
$tpl->setVariable( 'queue_count', count( expProxyPurge::queueFiles() ) );
$tpl->setVariable( 'entries', $entries );
$tpl->setVariable( 'log_lines', expProxyPurge::logTail( 25 ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:exp_proxy_purge/status.tpl' );
$Result['path'] = array(
    array( 'url' => false, 'text' => ezpI18n::tr( 'exp_proxy_purge', 'Proxy purge' ) ),
    array( 'url' => false, 'text' => ezpI18n::tr( 'exp_proxy_purge', 'Status' ) ),
);

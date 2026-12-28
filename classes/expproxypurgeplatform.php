<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_proxy_purge
 */

/**
 * Purges the pages of an Exponential Platform that shows the layouts made here, read from the same database, when a
 * layout or a layout rule changes (events of the extension explayouts). exp_proxy_purge.ini [PlatformSettings]
 * LayoutTags=enabled switches it on.
 *
 * The tags are the ones Exponential Platform Layouts puts on its pages (se7enxweb/layouts-core): ngl-layout-<uuid> on a
 * page with the layout, ngl-origin-layout-<uuid> on a block of the layout loaded on its own (ESI, Ajax), ngl-rules on
 * every page whose layout the rules select, and ngl-all on everything with a layout or block.
 */
class expProxyPurgePlatform
{
    /** The namespace the Platform uses for the uuid of a layout whose identifier is not one (its UuidFactory) */
    const LAYOUT_NAMESPACE = '65787000-0000-5000-8000-000000000000';

    private static function setting( $name )
    {
        $ini = eZINI::instance( 'exp_proxy_purge.ini' );
        return $ini->hasVariable( 'PlatformSettings', $name ) ? trim( (string)$ini->variable( 'PlatformSettings', $name ) ) : '';
    }

    public static function isEnabled()
    {
        return expProxyPurge::isEnabled() && self::setting( 'LayoutTags' ) === 'enabled';
    }

    /**
     * The uuid the Platform gives the layout with this identifier: the identifier itself when it is a uuid, with or
     * without dashes, else a version 5 uuid made from it.
     */
    public static function layoutUuid( $identifier )
    {
        $identifier = (string)$identifier;
        if ( preg_match( '/^[0-9a-f]{32}$/iD', $identifier ) )
            return self::dashed( strtolower( $identifier ) );
        if ( preg_match( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $identifier ) )
            return strtolower( $identifier );
        $hash = substr( sha1( hex2bin( str_replace( '-', '', self::LAYOUT_NAMESPACE ) ) . $identifier ), 0, 32 );
        $hash[12] = '5';
        $hash[16] = dechex( hexdec( $hash[16] ) & 3 | 8 );
        return self::dashed( $hash );
    }

    private static function dashed( $hex )
    {
        return implode( '-', array( substr( $hex, 0, 8 ), substr( $hex, 8, 4 ), substr( $hex, 12, 4 ), substr( $hex, 16, 4 ), substr( $hex, 20 ) ) );
    }

    /**
     * The tags of a layout change.
     *
     * @param string $action published, updated, unpublished or deleted
     * @param string[] $linkedIdentifiers the layouts showing a zone of this one
     * @return string[]
     */
    public static function tagsForLayout( $action, $identifier, $shared, array $linkedIdentifiers )
    {
        $uuid = self::layoutUuid( $identifier );
        $tags = array( 'ngl-layout-' . $uuid, 'ngl-origin-layout-' . $uuid );
        foreach ( $linkedIdentifiers as $linked )
            $tags[] = 'ngl-layout-' . self::layoutUuid( $linked );
        // the links to a shared layout are removed before it is: which pages showed it is not known any more
        if ( $shared && $action === 'deleted' )
            $tags[] = 'ngl-all';
        return array_values( array_unique( $tags ) );
    }

    /** explayouts/layout/change: a published layout changed. */
    public static function onLayoutChange( $action = '', $identifier = '', $shared = false, $linkedIdentifiers = array() )
    {
        if ( (string)$identifier !== '' && self::isEnabled() )
            self::purge( self::tagsForLayout( (string)$action, $identifier, (bool)$shared, (array)$linkedIdentifiers ) );
    }

    /** explayouts/rule/change: any page may get another layout, also one that has none now. */
    public static function onRuleChange( $ruleID = 0 )
    {
        if ( self::isEnabled() )
            self::purge( array( 'ngl-rules' ) );
    }

    private static function purge( array $tags )
    {
        $prefix = self::setting( 'TagPrefix' );
        $batch = new expProxyPurgeBatch();
        foreach ( $tags as $tag )
            $batch->addTag( $prefix . $tag );
        expProxyPurge::add( $batch );
    }
}

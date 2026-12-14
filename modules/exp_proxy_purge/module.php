<?php
/**
 * exp_proxy_purge module: the status page (GET only; it changes nothing).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_proxy_purge
 */
$Module = array( 'name' => 'exp_proxy_purge', 'variable_params' => false );

$ViewList = array();
$ViewList['status'] = array(
    'script' => 'status.php',
    'functions' => array( 'status' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'params' => array() );

$FunctionList = array();
$FunctionList['status'] = array();

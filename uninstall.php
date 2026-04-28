<?php
/**
 * Admin panel for recruiters Uninstall.
 *
 * @package APFR\Uninstaller
 */

defined( 'ABSPATH' ) || exit;

/**
 * If uninstall not called from WordPress, then exit.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

define( 'APFR_PLUGIN_FILE', __FILE__ );

require_once 'inc/class-autoloader.php';
require_once 'vendor/autoload.php';

use APFR\Admin_Panel_For_Recruiters;

/**
 * Delete plugin options and data.
 */
delete_option( Admin_Panel_For_Recruiters::$plugin_prefix_lowercase . '_' . Admin_Panel_For_Recruiters::$plugin_option_name );

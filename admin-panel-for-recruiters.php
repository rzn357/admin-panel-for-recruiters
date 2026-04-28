<?php
/**
 * Plugin Name: Admin panel for recruiters
 * Description: This plugin creates a new user role named 'Recruiter' and manages its capabilities, so that users with this role can view/edit/delete only posts and only from a specific category in the admin panel.
 * Version: 1.0.0
 * Author: Nazar356
 *
 * Text Domain: admin-panel-for-recruiters
 * Domain Path: /languages
 *
 * @package APFR
 */

defined( 'ABSPATH' ) || exit;
define( 'APFR_PLUGIN_FILE', __FILE__ );

require_once 'inc/class-autoloader.php';
require_once 'vendor/autoload.php';

use APFR\Autoloader;
use APFR\Admin_Panel_For_Recruiters;

// Init classes autoloader.
new Autoloader();

// Run plugin.
$GLOBALS[ Admin_Panel_For_Recruiters::$plugin_prefix_lowercase ] = new Admin_Panel_For_Recruiters(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

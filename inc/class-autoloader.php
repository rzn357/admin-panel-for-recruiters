<?php
/**
 * Classes Autoloader.
 *
 * @package APFR
 * @version 1.0.0
 */

namespace APFR;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader class.
 */
class Autoloader {

	/**
	 * Plugin main namespace.
	 *
	 * @var string
	 */
	private $plugin_namespace = 'APFR';

	/**
	 * Path to the inc directory.
	 *
	 * @var string
	 */
	private $inc_path = '';

	/**
	 * The Constructor.
	 */
	public function __construct() {

		spl_autoload_register( array( $this, 'autoload' ) );

		$this->inc_path = untrailingslashit( plugin_dir_path( \APFR_PLUGIN_FILE ) ) . '/inc';
	}

	/**
	 * Take a class name and turn it into a file name.
	 *
	 * @param  string $class_name - Class name.
	 * @param  int    $len        - Length of the main namespace.
	 * @return string
	 */
	private function get_file_path_from_class_name( $class_name, $len ) {
		$class_name = strtolower( $class_name );

		$relative_class      = substr( $class_name, $len );
		$relative_class_path = str_replace( '\\', '/', $relative_class );
		$relative_class_name = basename( $relative_class_path );

		if ( str_contains( $class_name, '\\abstracts\\' ) ) {
			$folder_path = '/abstracts/';
			$file_prefix = 'abstract';
		} elseif ( str_contains( $class_name, '\\interfaces\\' ) ) {
			$folder_path = '/interfaces/';
			$file_prefix = 'interface';
		} elseif ( str_contains( $class_name, '\\traits\\' ) ) {
			$folder_path = '/traits/';
			$file_prefix = 'trait';
		} else {
			$folder_path = dirname( $relative_class_path ) . '/';
			$folder_path = str_replace( '.', '', $folder_path );
			$folder_path = str_replace( '\\', '', $folder_path );
			$file_prefix = 'class';
		}

		return $folder_path . $file_prefix . '-' . str_replace( '_', '-', $relative_class_name ) . '.php';
	}

	/**
	 * Include a class file.
	 *
	 * @param  string $path File path.
	 * @return bool Successful or not.
	 */
	private function load_file( $path ) {
		if ( $path && is_readable( $path ) ) {
			include_once $path;
			return true;
		}
		return false;
	}

	/**
	 * Auto-load classes.
	 *
	 * @param string $class_name - Class name.
	 */
	public function autoload( $class_name ) {

		// Checking if a class belongs to our namespace.
		$len = strlen( $this->plugin_namespace );
		if ( strncmp( $this->plugin_namespace, $class_name, $len ) !== 0 ) {
			return;
		}

		$file_path = $this->get_file_path_from_class_name( $class_name, $len );

		$this->load_file( $this->inc_path . $file_path );
	}
}

new Autoloader();

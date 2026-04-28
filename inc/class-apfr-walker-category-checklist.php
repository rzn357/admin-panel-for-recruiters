<?php
/**
 * Custom walker class for category checklist.
 *
 * @package APFR\Classes
 */

namespace APFR;

defined( 'ABSPATH' ) || exit;

/**
 * Custom walker class for category checklist.
 *
 * Extends the default Walker_Category_Checklist to only display
 * categories that are in the allowed list for recruiters.
 */
class APFR_Walker_Category_Checklist extends \Walker_Category_Checklist {
	/**
	 * Array of allowed category IDs.
	 *
	 * @var array
	 */
	public $allowed = array();

	/**
	 * Start the list before the elements are added.
	 *
	 * @param string   $output      - Used to append additional content.
	 * @param \WP_Term $data_object - The current term object.
	 * @param int      $depth       - Depth of the term in reference to the parents.
	 * @param array    $args        - An array of arguments.
	 * @param int      $id          - ID of the current term.
	 * @return void
	 */
	public function start_el( &$output, $data_object, $depth = 0, $args = array(), $id = 0 ) {
		$term = $data_object;
		if ( ! in_array( $term->term_id, $this->allowed, true ) ) {
			// Skip rendering disallowed term.
			return;
		}
		parent::start_el( $output, $data_object, $depth, $args, $id );
	}
}

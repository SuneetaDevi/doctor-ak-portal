<?php
/**
 * What the lab-test SEO pages (Lab_Test_Pages, Lab_Pages,
 * Lab_Category_Pages) share — see Seo_Pages.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Seo_Pages
 *
 * All three are rendered by the [lab_tests] page's shortcode (it shows the
 * test / lab / category named by the request args), and an item that is no
 * longer bookable sends its URL to the lab-tests page.
 */
abstract class Lab_Seo_Pages extends Seo_Pages {

	const SHORTCODE           = 'lab_tests';
	const DIRECTORY_SHORTCODE = 'lab_tests';

	/**
	 * The [lab_tests] page is the lab-tests landing page, not a bare
	 * "profile" page — it must stay indexed and in the sitemap.
	 *
	 * @return int
	 */
	protected static function base_page_id() {
		return 0;
	}

	/**
	 * Lab and category pages sit under "Lab Test Pages (SEO)" in wp-admin.
	 *
	 * @return bool|string
	 */
	protected static function show_in_menu() {
		return Lab_Test_Pages::class === static::class ? true : 'edit.php?post_type=' . Lab_Test_Pages::POST_TYPE;
	}

	/**
	 * HTML list for the page text.
	 *
	 * @param string[] $items Plain-text items.
	 * @return string
	 */
	protected static function html_list( array $items ) {
		return $items ? '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ul>' : '';
	}
}

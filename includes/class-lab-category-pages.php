<?php
/**
 * One SEO page per lab-test category at /lab-tests/category/{slug}/ — see Seo_Pages.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Category_Pages
 *
 * Key: the category slug (Lab_Test_Categories). Public: every category
 * with at least one bookable test (Lab_Catalog::categories()).
 */
class Lab_Category_Pages extends Lab_Seo_Pages {

	const POST_TYPE     = 'dak_lab_category';
	const NAME          = 'lab_category';
	const REWRITE_SLUG  = 'lab-tests/category';
	const META_KEY      = '_dak_lab_category';
	const QUERY_ARG     = 'lab_category';
	const VERSION       = '1.0.0';
	const MENU_POSITION = 26;
	const MENU_ICON     = 'dashicons-category';

	/**
	 * A category's public URL: its own page when published, else the
	 * lab-tests page with ?lab_category=slug.
	 *
	 * @param string $slug Category slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $slug, array $args = array() ) {
		return static::link( sanitize_title( $slug ), $args );
	}

	/** @inheritDoc */
	protected static function labels() {
		return array(
			'name'     => __( 'Lab Test Category Pages', 'doctor-ak-portal' ),
			'singular' => __( 'Lab Test Category Page', 'doctor-ak-portal' ),
			'menu'     => __( 'Category Pages', 'doctor-ak-portal' ),
		);
	}

	/** @inheritDoc */
	protected static function public_keys() {
		return array_map( 'strval', array_keys( Lab_Catalog::categories() ) );
	}

	/** @inheritDoc */
	protected static function is_public( $key ) {
		return null !== Lab_Catalog::category( (string) $key );
	}

	/** @inheritDoc */
	protected static function request_args( $key ) {
		return array( self::QUERY_ARG => (string) $key );
	}

	/** @inheritDoc */
	protected static function key_from_old_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup.
		return isset( $_GET[ self::QUERY_ARG ] ) ? sanitize_title( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '';
	}

	/** @inheritDoc */
	protected static function source_label() {
		return __( 'the test categories and prices (Dashboard → Lab Tests)', 'doctor-ak-portal' );
	}

	/** @inheritDoc */
	protected static function yoast_defaults() {
		return array(
			'%%title%% Tests – Prices & Online Booking %%sep%% %%sitename%%',
			'Compare prices for %%dak_category_tests%% (%%title%%) at our partner labs, from %%dak_category_from%%. Book online with home sampling or a lab visit.',
		);
	}

	/** @inheritDoc */
	protected static function yoast_variables() {
		$fact = function ( $field, $fallback = '' ) {
			return function ( $key ) use ( $field, $fallback ) {
				$f     = self::facts( $key );
				$value = $f ? $f[ $field ] : '';

				return '' !== (string) $value ? $value : $fallback;
			};
		};

		return array(
			'dak_category_tests' => array( __( 'How many tests, e.g. "12 tests".', 'doctor-ak-portal' ), $fact( 'tests_label' ) ),
			'dak_category_from'  => array( __( 'Lowest price in the category, e.g. "Rs. 400".', 'doctor-ak-portal' ), $fact( 'from' ) ),
		);
	}

	/**
	 * What a category's page and Yoast variables say about it, or null.
	 *
	 * @param string $key Category slug.
	 * @return array|null
	 */
	public static function facts( $key ) {
		$category = Lab_Catalog::category( (string) $key );

		if ( ! $category ) {
			return null;
		}

		return array(
			'category'    => $category,
			/* translators: %d: number of tests. */
			'tests_label' => sprintf( _n( '%d test', '%d tests', $category['tests'], 'doctor-ak-portal' ), $category['tests'] ),
			'from'        => Lab_Catalog::money( $category['from'] ),
		);
	}

	/** @inheritDoc */
	protected static function build( $key ) {
		$f        = self::facts( $key );
		$category = $f['category'];
		$tests    = Lab_Catalog::tests( $category['slug'] );

		/* translators: 1: category, 2: e.g. "12 tests", 3: lowest price. */
		$sentence = sprintf( __( 'Compare prices for %2$s in %1$s at our partner labs, from %3$s, and book online.', 'doctor-ak-portal' ), $category['label'], $f['tests_label'], $f['from'] );

		$out   = array();
		/* translators: %s: category. */
		$out[] = '<h2>' . esc_html( sprintf( __( '%s tests', 'doctor-ak-portal' ), $category['label'] ) ) . '</h2>';
		$out[] = '<p>' . esc_html( $sentence ) . '</p>';
		$out[] = self::html_list(
			array_map(
				function ( $test ) {
					/* translators: 1: test name, 2: lowest price. */
					return sprintf( __( '%1$s — from %2$s', 'doctor-ak-portal' ), $test['name'], Lab_Catalog::money( $test['from'] ) );
				},
				array_values( $tests )
			)
		);

		return array(
			'title'        => $category['label'],
			'slug'         => $category['slug'],
			'content'      => implode( "\n\n", array_filter( $out ) ),
			'excerpt'      => wp_html_excerpt( $sentence, 300, '…' ),
			'thumbnail_id' => 0,
		);
	}
}

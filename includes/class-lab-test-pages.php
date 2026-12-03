<?php
/**
 * One SEO page per bookable lab test at /lab-tests/test/{slug}/ — see Seo_Pages.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Test_Pages
 *
 * Key: the test ID. Public: every test at least one active lab prices
 * (Lab_Catalog::tests()).
 */
class Lab_Test_Pages extends Lab_Seo_Pages {

	const POST_TYPE     = 'dak_lab_test';
	const NAME          = 'lab_test';
	const REWRITE_SLUG  = 'lab-tests/test';
	const META_KEY      = '_dak_lab_test_id';
	const QUERY_ARG     = 'lab_test';
	const VERSION       = '1.0.0';
	const MENU_POSITION = 24;
	const MENU_ICON     = 'dashicons-clipboard';

	/**
	 * A test's public URL: its own page when published, else the lab-tests
	 * page with ?lab_test=ID.
	 *
	 * @param int   $test_id Test ID.
	 * @param array $args    Extra query args.
	 * @return string
	 */
	public static function url( $test_id, array $args = array() ) {
		return static::link( (string) (int) $test_id, $args );
	}

	/** @inheritDoc */
	protected static function labels() {
		return array(
			'name'     => __( 'Lab Test Pages', 'doctor-ak-portal' ),
			'singular' => __( 'Lab Test Page', 'doctor-ak-portal' ),
			'menu'     => __( 'Lab Test Pages (SEO)', 'doctor-ak-portal' ),
		);
	}

	/** @inheritDoc */
	protected static function public_keys() {
		return array_map( 'strval', array_keys( Lab_Catalog::tests() ) );
	}

	/** @inheritDoc */
	protected static function is_public( $key ) {
		return null !== Lab_Catalog::test( (int) $key );
	}

	/** @inheritDoc */
	protected static function request_args( $key ) {
		return array( self::QUERY_ARG => (int) $key );
	}

	/** @inheritDoc */
	protected static function key_from_old_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup.
		$id = isset( $_GET[ self::QUERY_ARG ] ) ? absint( $_GET[ self::QUERY_ARG ] ) : 0;

		return $id > 0 ? (string) $id : '';
	}

	/** @inheritDoc */
	protected static function source_label() {
		return __( 'the test catalog and the partner labs\' prices (Dashboard → Lab Tests)', 'doctor-ak-portal' );
	}

	/** @inheritDoc */
	protected static function yoast_defaults() {
		return array(
			'%%title%% Test Price in %%dak_test_city%% – from %%dak_test_from%% %%sep%% %%sitename%%',
			'Book %%title%% online from %%dak_test_from%%. Compare %%dak_test_labs%%, see how to prepare and when the report is ready, and choose home sampling or a lab visit.',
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
			'dak_test_from'     => array( __( 'Lowest price, e.g. "Rs. 900".', 'doctor-ak-portal' ), $fact( 'from' ) ),
			'dak_test_labs'     => array( __( 'How many labs offer it, e.g. "3 partner labs".', 'doctor-ak-portal' ), $fact( 'labs_label', __( 'partner labs', 'doctor-ak-portal' ) ) ),
			'dak_test_city'     => array( __( 'Cities of the labs offering it, e.g. "Karachi".', 'doctor-ak-portal' ), $fact( 'city', __( 'Pakistan', 'doctor-ak-portal' ) ) ),
			'dak_test_category' => array( __( 'The test\'s category.', 'doctor-ak-portal' ), $fact( 'category' ) ),
			'dak_test_sample'   => array( __( 'Sample type, e.g. "Blood".', 'doctor-ak-portal' ), $fact( 'sample' ) ),
			'dak_test_discount' => array( __( 'Biggest discount, e.g. "up to 30% off" (empty when none).', 'doctor-ak-portal' ), $fact( 'discount' ) ),
		);
	}

	/**
	 * What a test's page and Yoast variables say about it, or null.
	 *
	 * @param string $key Test ID.
	 * @return array|null
	 */
	public static function facts( $key ) {
		$test = Lab_Catalog::test( (int) $key );

		if ( ! $test ) {
			return null;
		}

		return array(
			'test'       => $test,
			'from'       => Lab_Catalog::money( $test['from'] ),
			/* translators: %d: number of labs. */
			'labs_label' => sprintf( _n( '%d partner lab', '%d partner labs', $test['labs'], 'doctor-ak-portal' ), $test['labs'] ),
			'city'       => Lab_Catalog::cities_label( wp_list_pluck( $test['offers'], 'lab_id' ) ),
			'category'   => $test['category_label'],
			'sample'     => $test['sample_type_label'],
			/* translators: %d: discount percent. */
			'discount'   => $test['max_discount'] > 0 ? sprintf( __( 'up to %d%% off', 'doctor-ak-portal' ), $test['max_discount'] ) : '',
		);
	}

	/** @inheritDoc */
	protected static function build( $key ) {
		$f    = self::facts( $key );
		$test = $f['test'];
		$out  = array();

		/* translators: %s: test name. */
		$out[] = '<h2>' . esc_html( sprintf( __( 'About the %s test', 'doctor-ak-portal' ), $test['name'] ) ) . '</h2>';

		if ( '' !== $test['description'] ) {
			$out[] = '<p>' . esc_html( $test['description'] ) . '</p>';
		}

		if ( $test['aliases'] ) {
			/* translators: %s: other names. */
			$out[] = '<p>' . esc_html( sprintf( __( 'Also known as: %s.', 'doctor-ak-portal' ), implode( ', ', $test['aliases'] ) ) ) . '</p>';
		}

		$sentence = '' !== $f['city']
			/* translators: 1: test name, 2: lowest price, 3: e.g. "3 partner labs", 4: city. */
			? sprintf( __( 'Book the %1$s test online from %2$s at %3$s in %4$s.', 'doctor-ak-portal' ), $test['name'], $f['from'], $f['labs_label'], $f['city'] )
			/* translators: 1: test name, 2: lowest price, 3: e.g. "3 partner labs". */
			: sprintf( __( 'Book the %1$s test online from %2$s at %3$s.', 'doctor-ak-portal' ), $test['name'], $f['from'], $f['labs_label'] );

		if ( $test['home'] ) {
			$sentence .= ' ' . __( 'Home sample collection is available.', 'doctor-ak-portal' );
		}

		/* translators: %s: test name. */
		$out[] = '<h2>' . esc_html( sprintf( __( '%s price', 'doctor-ak-portal' ), $test['name'] ) ) . '</h2>';
		$out[] = '<p>' . esc_html( $sentence ) . '</p>';
		$out[] = self::html_list(
			array_map(
				function ( $offer ) {
					return $offer['lab_name'] . ' — ' . Lab_Catalog::money( $offer['price'] );
				},
				$test['offers']
			)
		);

		if ( '' !== $test['preparation'] ) {
			$out[] = '<h2>' . esc_html__( 'How to prepare', 'doctor-ak-portal' ) . '</h2>';
			$out[] = '<p>' . esc_html( $test['preparation'] ) . '</p>';
		}

		$facts = array_filter(
			array(
				/* translators: %s: sample type. */
				'' !== $test['sample_type_label'] ? sprintf( __( 'Sample: %s', 'doctor-ak-portal' ), $test['sample_type_label'] ) : '',
				/* translators: %s: e.g. "Same day". */
				'' !== $test['report_time'] ? sprintf( __( 'Report: %s', 'doctor-ak-portal' ), $test['report_time'] ) : '',
				/* translators: %s: category. */
				'' !== $test['category_label'] ? sprintf( __( 'Category: %s', 'doctor-ak-portal' ), $test['category_label'] ) : '',
			)
		);

		if ( $facts ) {
			$out[] = self::html_list( $facts );
		}

		return array(
			'title'        => $test['name'],
			'slug'         => '' !== $test['slug'] ? $test['slug'] : sanitize_title( $test['name'] ),
			'content'      => implode( "\n\n", array_filter( $out ) ),
			'excerpt'      => wp_html_excerpt( $sentence, 300, '…' ),
			'thumbnail_id' => 0,
		);
	}
}

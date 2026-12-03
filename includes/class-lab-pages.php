<?php
/**
 * One SEO page per bookable partner lab at /lab-tests/lab/{slug}/ — see Seo_Pages.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Pages
 *
 * Key: the lab ID. Public: every active lab with at least one priced test
 * (Lab_Catalog::labs()).
 */
class Lab_Pages extends Lab_Seo_Pages {

	const POST_TYPE     = 'dak_lab';
	const NAME          = 'lab';
	const REWRITE_SLUG  = 'lab-tests/lab';
	const META_KEY      = '_dak_lab_id';
	const QUERY_ARG     = 'partner_lab';
	const VERSION       = '1.0.0';
	const MENU_POSITION = 25;
	const MENU_ICON     = 'dashicons-building';

	/**
	 * A lab's public URL: its own page when published, else the lab-tests
	 * page with ?partner_lab=ID.
	 *
	 * @param int   $lab_id Lab ID.
	 * @param array $args   Extra query args.
	 * @return string
	 */
	public static function url( $lab_id, array $args = array() ) {
		return static::link( (string) (int) $lab_id, $args );
	}

	/** @inheritDoc */
	protected static function labels() {
		return array(
			'name'     => __( 'Lab Pages', 'doctor-ak-portal' ),
			'singular' => __( 'Lab Page', 'doctor-ak-portal' ),
			'menu'     => __( 'Lab Pages', 'doctor-ak-portal' ),
		);
	}

	/** @inheritDoc */
	protected static function public_keys() {
		return array_map( 'strval', array_keys( Lab_Catalog::labs() ) );
	}

	/** @inheritDoc */
	protected static function is_public( $key ) {
		return null !== Lab_Catalog::lab( (int) $key );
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
		return __( 'the lab\'s details and prices (Dashboard → Lab Tests → Partner labs)', 'doctor-ak-portal' );
	}

	/** @inheritDoc */
	protected static function yoast_defaults() {
		return array(
			'%%title%% – Lab Tests & Prices, %%dak_lab_place%% %%sep%% %%sitename%%',
			'Book lab tests at %%title%%, %%dak_lab_place%%: %%dak_lab_tests%% with online prices from %%dak_lab_from%%. Choose a lab visit or home sampling and get your report online.',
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
			'dak_lab_place'    => array( __( 'The lab\'s areas and city, e.g. "Clifton, Karachi".', 'doctor-ak-portal' ), $fact( 'place', __( 'Pakistan', 'doctor-ak-portal' ) ) ),
			'dak_lab_city'     => array( __( 'The lab\'s city.', 'doctor-ak-portal' ), $fact( 'city', __( 'Pakistan', 'doctor-ak-portal' ) ) ),
			'dak_lab_tests'    => array( __( 'How many tests it offers, e.g. "120 tests".', 'doctor-ak-portal' ), $fact( 'tests_label' ) ),
			'dak_lab_from'     => array( __( 'Its lowest test price, e.g. "Rs. 300".', 'doctor-ak-portal' ), $fact( 'from' ) ),
			'dak_lab_discount' => array( __( 'Its biggest discount, e.g. "up to 40% off" (empty when none).', 'doctor-ak-portal' ), $fact( 'discount' ) ),
		);
	}

	/**
	 * What a lab's page and Yoast variables say about it, or null.
	 *
	 * @param string $key Lab ID.
	 * @return array|null
	 */
	public static function facts( $key ) {
		$lab = Lab_Catalog::lab( (int) $key );

		if ( ! $lab ) {
			return null;
		}

		return array(
			'lab'         => $lab,
			'place'       => $lab['place'],
			'city'        => $lab['city'],
			/* translators: %d: number of tests. */
			'tests_label' => sprintf( _n( '%d test', '%d tests', $lab['tests'], 'doctor-ak-portal' ), $lab['tests'] ),
			'from'        => Lab_Catalog::money( $lab['from'] ),
			/* translators: %d: discount percent. */
			'discount'    => $lab['max_discount'] > 0 ? sprintf( __( 'up to %d%% off', 'doctor-ak-portal' ), $lab['max_discount'] ) : '',
		);
	}

	/** @inheritDoc */
	protected static function build( $key ) {
		$f   = self::facts( $key );
		$lab = $f['lab'];
		$out = array();

		/* translators: %s: lab name. */
		$out[] = '<h2>' . esc_html( sprintf( __( 'About %s', 'doctor-ak-portal' ), $lab['name'] ) ) . '</h2>';

		$sentence = '' !== $f['place']
			/* translators: 1: lab name, 2: "Area, City", 3: e.g. "120 tests", 4: lowest price. */
			? sprintf( __( '%1$s is a partner lab in %2$s offering %3$s, from %4$s.', 'doctor-ak-portal' ), $lab['name'], $f['place'], $f['tests_label'], $f['from'] )
			/* translators: 1: lab name, 2: e.g. "120 tests", 3: lowest price. */
			: sprintf( __( '%1$s is a partner lab offering %2$s, from %3$s.', 'doctor-ak-portal' ), $lab['name'], $f['tests_label'], $f['from'] );

		if ( $lab['home'] ) {
			$sentence .= ' ' . __( 'It collects samples at home.', 'doctor-ak-portal' );
		}

		$out[] = '<p>' . esc_html( $sentence ) . '</p>';

		if ( $lab['centres'] ) {
			$out[] = '<h2>' . esc_html__( 'Collection centres', 'doctor-ak-portal' ) . '</h2>';
			$out[] = self::html_list(
				array_map(
					function ( $centre ) {
						return implode( ' — ', array_filter( array( $centre['name'], implode( ', ', array_filter( array( $centre['address'], $centre['area'] ) ) ) ) ) );
					},
					$lab['centres']
				)
			);
		}

		$tests = array();

		foreach ( $lab['test_ids'] as $test_id ) {
			$test = Lab_Catalog::test( $test_id );

			foreach ( $test ? $test['offers'] : array() as $offer ) {
				if ( $offer['lab_id'] === $lab['id'] ) {
					$tests[ $test['name'] ] = $test['name'] . ' — ' . Lab_Catalog::money( $offer['price'] );
				}
			}
		}

		ksort( $tests, SORT_NATURAL | SORT_FLAG_CASE );

		/* translators: %s: lab name. */
		$out[] = '<h2>' . esc_html( sprintf( __( 'Tests and prices at %s', 'doctor-ak-portal' ), $lab['name'] ) ) . '</h2>';
		$out[] = self::html_list( array_values( $tests ) );

		return array(
			'title'        => $lab['name'],
			'slug'         => '' !== $lab['slug'] ? $lab['slug'] : sanitize_title( $lab['name'] ),
			'content'      => implode( "\n\n", array_filter( $out ) ),
			'excerpt'      => wp_html_excerpt( $sentence, 300, '…' ),
			'thumbnail_id' => (int) $lab['logo_id'],
		);
	}
}

<?php
/**
 * What patients can book right now: the public, read-only view of the lab
 * catalog the lab-test pages (landing, test, lab, category, all labs) and
 * their SEO pages are built from.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Catalog
 *
 * Bookable = an active test priced (price > 0, switched on) by an active
 * lab. Built from a handful of queries once per request. Prices shown here
 * are for display only — bookings always re-price on the server.
 */
class Lab_Catalog {

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $data = null;

	/**
	 * Forgets the cache (after admin changes in the same request).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$data = null;
	}

	/**
	 * Price as patients see it: "Rs. 1,760".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return 'Rs. ' . number_format_i18n( round( (float) $amount ) );
	}

	/**
	 * The SEO page classes for the lab-test pages.
	 *
	 * @return string[]
	 */
	public static function page_classes() {
		return array( Lab_Test_Pages::class, Lab_Pages::class, Lab_Category_Pages::class );
	}

	/**
	 * Called after staff change labs, tests, prices, packages or categories:
	 * brings the test / lab / category pages up to date — at the end of
	 * this request, or (big imports) in the background just after.
	 *
	 * @param bool $bulk Many items changed at once.
	 * @return void
	 */
	public static function changed( $bulk = false ) {
		self::flush();

		foreach ( self::page_classes() as $class ) {
			if ( $bulk ) {
				// WordPress drops a duplicate of an event already due within 10 minutes.
				wp_schedule_single_event( time(), $class::cron_hook() );
			} else {
				$class::queue_all();
			}
		}
	}

	/**
	 * Builds everything once.
	 *
	 * @return array { tests, labs, categories, packages, by_slug: { tests, labs } }
	 */
	private static function data() {
		if ( null !== self::$data ) {
			return self::$data;
		}

		$labs_all = array();

		foreach ( Labs::all( true ) as $lab ) {
			$labs_all[ $lab['id'] ] = $lab;
		}

		$tests_all = array();

		foreach ( Lab_Tests::all( true ) as $test ) {
			$tests_all[ $test['id'] ] = $test;
		}

		$offers_by_test = array();
		$offers_by_lab  = array();

		foreach ( Labs::active_offers() as $offer ) {
			if ( ! isset( $labs_all[ $offer['lab_id'] ], $tests_all[ $offer['test_id'] ] ) ) {
				continue;
			}

			$lab                      = $labs_all[ $offer['lab_id'] ];
			$offer['home_sampling']   = $offer['home_sampling'] && $lab['home_collection'];
			$offers_by_test[ $offer['test_id'] ][ $offer['lab_id'] ] = $offer;
			$offers_by_lab[ $offer['lab_id'] ][ $offer['test_id'] ]  = $offer;
		}

		$centres    = Labs::all_centres();
		$categories = Lab_Test_Categories::all();

		// Labs.
		$labs = array();

		foreach ( $labs_all as $lab_id => $lab ) {
			if ( empty( $offers_by_lab[ $lab_id ] ) ) {
				continue;
			}

			$offers = $offers_by_lab[ $lab_id ];
			$cats   = array();

			foreach ( array_keys( $offers ) as $test_id ) {
				$cat = $tests_all[ $test_id ]['category'];

				if ( '' !== $cat && isset( $categories[ $cat ] ) ) {
					$cats[ $cat ] = isset( $cats[ $cat ] ) ? $cats[ $cat ] + 1 : 1;
				}
			}

			$labs[ $lab_id ] = array_merge(
				$lab,
				array(
					// The same address as every other page (not the areas served at home).
					'place'        => Labs::place_label( $lab ),
					'area_label'   => Labs::area_label( $lab ),
					'tests'        => count( $offers ),
					'test_ids'     => array_keys( $offers ),
					'from'         => min( wp_list_pluck( $offers, 'price' ) ),
					'max_discount' => max( wp_list_pluck( $offers, 'discount_percent' ) ),
					'home'         => $lab['home_collection'],
					'centres'      => isset( $centres[ $lab_id ] ) ? $centres[ $lab_id ] : array(),
					'categories'   => $cats,
				)
			);
		}

		// Tests, each with its offers cheapest first.
		$tests = array();

		foreach ( $tests_all as $test_id => $test ) {
			if ( empty( $offers_by_test[ $test_id ] ) ) {
				continue;
			}

			$offers = array();

			foreach ( $offers_by_test[ $test_id ] as $lab_id => $offer ) {
				$offers[] = array_merge(
					$offer,
					array(
						'lab_name' => $labs[ $lab_id ]['name'],
						'lab_slug' => $labs[ $lab_id ]['slug'],
						'place'    => $labs[ $lab_id ]['place'],
						'logo_url' => $labs[ $lab_id ]['logo_url'],
						'home_fee' => (float) $labs[ $lab_id ]['home_collection_fee'],
					)
				);
			}

			usort(
				$offers,
				function ( $a, $b ) {
					return $a['price'] === $b['price'] ? strcasecmp( $a['lab_name'], $b['lab_name'] ) : ( $a['price'] < $b['price'] ? -1 : 1 );
				}
			);

			$prices = wp_list_pluck( $offers, 'price' );

			$tests[ $test_id ] = array_merge(
				$test,
				array(
					'aliases'      => Lab_Tests::aliases( $test ),
					'offers'       => $offers,
					'from'         => min( $prices ),
					'to'           => max( $prices ),
					'labs'         => count( $offers ),
					'max_discount' => max( wp_list_pluck( $offers, 'discount_percent' ) ),
					'home'         => in_array( true, wp_list_pluck( $offers, 'home_sampling' ), true ),
				)
			);
		}

		uasort(
			$tests,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		// Categories that have bookable tests, in the admin's order.
		$cats = array();

		foreach ( $categories as $slug => $label ) {
			$ids = array();

			foreach ( $tests as $test_id => $test ) {
				if ( $slug === $test['category'] ) {
					$ids[] = $test_id;
				}
			}

			if ( $ids ) {
				$cats[ $slug ] = array(
					'slug'     => $slug,
					'label'    => $label,
					'tests'    => count( $ids ),
					'test_ids' => $ids,
					'from'     => min(
						array_map(
							function ( $id ) use ( $tests ) {
								return $tests[ $id ]['from'];
							},
							$ids
						)
					),
				);
			}
		}

		// Packages at bookable labs.
		$packages = array();

		foreach ( Lab_Packages::all( array( 'active_only' => true ) ) as $package ) {
			if ( ! isset( $labs[ $package['lab_id'] ] ) ) {
				continue;
			}

			$names = array();

			foreach ( $package['test_ids'] as $test_id ) {
				if ( isset( $tests_all[ $test_id ] ) ) {
					$names[] = $tests_all[ $test_id ]['name'];
				}
			}

			if ( count( $names ) < 2 ) {
				continue;
			}

			$package['lab_name']   = $labs[ $package['lab_id'] ]['name'];
			$package['lab_slug']   = $labs[ $package['lab_id'] ]['slug'];
			$package['test_names'] = $names;
			$packages[]            = $package;
		}

		$by_slug = array(
			'tests' => array(),
			'labs'  => array(),
		);

		foreach ( $tests as $test_id => $test ) {
			$by_slug['tests'][ $test['slug'] ] = $test_id;
		}

		foreach ( $labs as $lab_id => $lab ) {
			$by_slug['labs'][ $lab['slug'] ] = $lab_id;
		}

		self::$data = array(
			'tests'      => $tests,
			'labs'       => $labs,
			'categories' => $cats,
			'packages'   => $packages,
			'by_slug'    => $by_slug,
		);

		return self::$data;
	}

	/**
	 * Bookable tests, by name, test_id => test (+ aliases, offers, from, to, labs, max_discount, home).
	 *
	 * @param string $category Only this category slug ('' for all).
	 * @return array
	 */
	public static function tests( $category = '' ) {
		$tests = self::data()['tests'];

		if ( '' === $category ) {
			return $tests;
		}

		return array_filter(
			$tests,
			function ( $test ) use ( $category ) {
				return $category === $test['category'];
			}
		);
	}

	/**
	 * One bookable test, or null.
	 *
	 * @param int $id Test ID.
	 * @return array|null
	 */
	public static function test( $id ) {
		$tests = self::data()['tests'];

		return isset( $tests[ (int) $id ] ) ? $tests[ (int) $id ] : null;
	}

	/**
	 * One bookable test by slug, or null.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function test_by_slug( $slug ) {
		$map = self::data()['by_slug']['tests'];

		return isset( $map[ $slug ] ) ? self::test( $map[ $slug ] ) : null;
	}

	/**
	 * Bookable labs (active, with at least one priced test), lab_id => lab
	 * (+ place, tests, test_ids, from, max_discount, home, centres, categories).
	 *
	 * @return array
	 */
	public static function labs() {
		return self::data()['labs'];
	}

	/**
	 * One bookable lab, or null.
	 *
	 * @param int $id Lab ID.
	 * @return array|null
	 */
	public static function lab( $id ) {
		$labs = self::data()['labs'];

		return isset( $labs[ (int) $id ] ) ? $labs[ (int) $id ] : null;
	}

	/**
	 * One bookable lab by slug, or null.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function lab_by_slug( $slug ) {
		$map = self::data()['by_slug']['labs'];

		return isset( $map[ $slug ] ) ? self::lab( $map[ $slug ] ) : null;
	}

	/**
	 * Categories with bookable tests, slug => { slug, label, tests, test_ids, from }.
	 *
	 * @return array
	 */
	public static function categories() {
		return self::data()['categories'];
	}

	/**
	 * One category with bookable tests, or null.
	 *
	 * @param string $slug Category slug.
	 * @return array|null
	 */
	public static function category( $slug ) {
		$cats = self::data()['categories'];

		return isset( $cats[ $slug ] ) ? $cats[ $slug ] : null;
	}

	/**
	 * Active packages at bookable labs, cheapest first.
	 *
	 * @param array $args { lab_id?: int, test_id?: int (packages including it) }.
	 * @return array
	 */
	public static function packages( array $args = array() ) {
		$out = array();

		foreach ( self::data()['packages'] as $package ) {
			if ( ! empty( $args['lab_id'] ) && (int) $args['lab_id'] !== $package['lab_id'] ) {
				continue;
			}

			if ( ! empty( $args['test_id'] ) && ! in_array( (int) $args['test_id'], $package['test_ids'], true ) ) {
				continue;
			}

			$out[] = $package;
		}

		return $out;
	}

	/**
	 * Cities the bookable labs are in, e.g. "Karachi" or "Karachi and Lahore".
	 *
	 * @param int[] $lab_ids Only these labs (all when empty).
	 * @return string
	 */
	public static function cities_label( array $lab_ids = array() ) {
		$cities = array();

		foreach ( self::labs() as $lab_id => $lab ) {
			if ( ( ! $lab_ids || in_array( $lab_id, $lab_ids, true ) ) && '' !== $lab['city'] ) {
				$cities[ mb_strtolower( $lab['city'] ) ] = $lab['city'];
			}
		}

		return $cities ? wp_sprintf( '%l', array_values( $cities ) ) : '';
	}
}

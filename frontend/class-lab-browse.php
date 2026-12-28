<?php
/**
 * The lab-test browse pages: one test (compare labs), one lab (its tests
 * and prices), one category, and all partner labs. Shown by the [lab_tests]
 * shortcode — on their SEO pages (/lab-tests/test/{slug}/ …, see
 * Lab_Test_Pages and friends), on /lab-tests/labs/, or on the lab-tests page
 * with ?lab_test= / ?partner_lab= / ?lab_category= before the SEO pages exist.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Category_Pages;
use DoctorAKPortal\Includes\Lab_Pages;
use DoctorAKPortal\Includes\Lab_Test_Pages;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Browse
 */
class Lab_Browse {

	const VIEW_QUERY_VAR = 'dak_lab_view';

	/**
	 * Which browse view this request asks for, or null for the landing page.
	 *
	 * @return array|null { type: test|lab|category|labs|compare|checkout|booking, key }
	 */
	public static function request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only public lookups.
		if ( ! empty( $_GET[ Lab_Test_Pages::QUERY_ARG ] ) ) {
			return array( 'type' => 'test', 'key' => absint( $_GET[ Lab_Test_Pages::QUERY_ARG ] ) );
		}

		if ( ! empty( $_GET[ Lab_Pages::QUERY_ARG ] ) ) {
			return array( 'type' => 'lab', 'key' => absint( $_GET[ Lab_Pages::QUERY_ARG ] ) );
		}

		if ( ! empty( $_GET[ Lab_Category_Pages::QUERY_ARG ] ) ) {
			return array( 'type' => 'category', 'key' => sanitize_title( wp_unslash( $_GET[ Lab_Category_Pages::QUERY_ARG ] ) ) );
		}
		// phpcs:enable

		$view = get_query_var( self::VIEW_QUERY_VAR );

		if ( in_array( $view, array( 'labs', 'compare', 'checkout' ), true ) ) {
			return array( 'type' => $view, 'key' => '' );
		}

		if ( 'booking' === $view ) {
			return array( 'type' => 'booking', 'key' => sanitize_text_field( (string) get_query_var( Lab_Checkout::REF_QUERY_VAR ) ) );
		}

		return null;
	}

	/* ---------------------------------------------------------------------
	 * URLs
	 * ------------------------------------------------------------------- */

	/**
	 * The lab-tests landing page.
	 *
	 * @return string
	 */
	public static function landing_url() {
		return Lab_Tests_Page::public_url();
	}

	/**
	 * /lab-tests/labs/ (or ?dak_lab_view=labs without pretty permalinks).
	 *
	 * @return string
	 */
	public static function labs_url() {
		$landing = self::landing_url();

		if ( '' === $landing ) {
			return '';
		}

		return false === strpos( $landing, '?' ) && '' !== (string) get_option( 'permalink_structure' )
			? trailingslashit( $landing ) . 'labs/'
			: add_query_arg( self::VIEW_QUERY_VAR, 'labs', $landing );
	}

	/**
	 * Landing page with these tests (and lab) picked, at the booking step.
	 *
	 * @param int[] $test_ids Test IDs.
	 * @param int   $lab_id   Lab to preselect (0 for the cheapest).
	 * @return string
	 */
	public static function book_url( array $test_ids, $lab_id = 0 ) {
		$args = array( 'tests' => implode( ',', array_map( 'intval', $test_ids ) ) );

		if ( $lab_id > 0 ) {
			$args['lab'] = (int) $lab_id;
		}

		// Onto the tests list (the test already in the cart), so more can be
		// added before choosing a lab — not straight to the cart step.
		return add_query_arg( $args, self::landing_url() ) . '#dak-labs-picker';
	}

	/**
	 * The lab-tests page's path, e.g. "lab-tests" — for the /labs/ rewrite.
	 *
	 * @return string '' without the page or pretty permalinks.
	 */
	public static function landing_path() {
		$landing = self::landing_url();

		if ( '' === $landing || false !== strpos( $landing, '?' ) || '' === (string) get_option( 'permalink_structure' ) ) {
			return '';
		}

		$path = trim( (string) wp_parse_url( $landing, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}

		return $path;
	}

	/* ---------------------------------------------------------------------
	 * Titles for the document / SEO plugin (landing-page fallbacks and /labs/)
	 * ------------------------------------------------------------------- */

	/**
	 * Title, description and canonical for a browse view shown on the
	 * lab-tests page itself (not on its own SEO page), or null.
	 *
	 * @return array|null { title, description, canonical }
	 */
	public static function meta() {
		$request = self::request();

		if ( ! $request ) {
			return null;
		}

		if ( in_array( $request['type'], array( 'compare', 'checkout', 'booking' ), true ) ) {
			return Lab_Checkout::meta( $request['type'] );
		}

		$site_city = Lab_Catalog::cities_label();

		switch ( $request['type'] ) {
			case 'labs':
				return array(
					/* translators: %s: city list. */
					'title'       => '' !== $site_city ? sprintf( __( 'Partner Labs in %s — Compare Lab Test Prices', 'doctor-ak-portal' ), $site_city ) : __( 'Partner Labs — Compare Lab Test Prices', 'doctor-ak-portal' ),
					'description' => __( 'All our partner labs in one place: tests offered, prices and discounts, collection centres and home sampling. Pick a lab and book online.', 'doctor-ak-portal' ),
					'canonical'   => self::labs_url(),
				);

			case 'test':
				$f = Lab_Test_Pages::facts( $request['key'] );

				return $f ? array(
					/* translators: 1: test name, 2: lowest price. */
					'title'       => sprintf( __( '%1$s Test Price – from %2$s', 'doctor-ak-portal' ), $f['test']['name'], $f['from'] ),
					/* translators: 1: test name, 2: lowest price, 3: e.g. "3 partner labs". */
					'description' => sprintf( __( 'Book %1$s online from %2$s. Compare %3$s, see how to prepare and choose home sampling or a lab visit.', 'doctor-ak-portal' ), $f['test']['name'], $f['from'], $f['labs_label'] ),
					'canonical'   => Lab_Test_Pages::url( $request['key'] ),
				) : null;

			case 'lab':
				$f = Lab_Pages::facts( $request['key'] );

				return $f ? array(
					/* translators: %s: lab name. */
					'title'       => sprintf( __( '%s – Lab Tests & Prices', 'doctor-ak-portal' ), $f['lab']['name'] ),
					/* translators: 1: lab name, 2: e.g. "120 tests", 3: lowest price. */
					'description' => sprintf( __( 'Book lab tests at %1$s: %2$s with online prices from %3$s.', 'doctor-ak-portal' ), $f['lab']['name'], $f['tests_label'], $f['from'] ),
					'canonical'   => Lab_Pages::url( $request['key'] ),
				) : null;

			case 'category':
				$f = Lab_Category_Pages::facts( $request['key'] );

				return $f ? array(
					/* translators: %s: category. */
					'title'       => sprintf( __( '%s Tests – Prices & Online Booking', 'doctor-ak-portal' ), $f['category']['label'] ),
					/* translators: 1: category, 2: e.g. "12 tests", 3: lowest price. */
					'description' => sprintf( __( 'Compare prices for %2$s in %1$s at our partner labs, from %3$s.', 'doctor-ak-portal' ), $f['category']['label'], $f['tests_label'], $f['from'] ),
					'canonical'   => Lab_Category_Pages::url( $request['key'] ),
				) : null;
		}

		return null;
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------- */

	/**
	 * Renders the browse view this request asks for, or null for the landing page.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string|null
	 */
	public static function render( Template_Loader $loader ) {
		$request = self::request();

		if ( ! $request ) {
			return null;
		}

		switch ( $request['type'] ) {
			case 'test':
				return self::render_test( $loader, (int) $request['key'] );
			case 'lab':
				return self::render_lab( $loader, (int) $request['key'] );
			case 'category':
				return self::render_category( $loader, (string) $request['key'] );
			case 'compare':
				return Lab_Checkout::render_compare( $loader );
			case 'checkout':
				return Lab_Checkout::render_checkout( $loader );
			case 'booking':
				return Lab_Checkout::render_booking( $loader, (string) $request['key'] );
			default:
				return self::render_labs( $loader );
		}
	}

	/**
	 * Variables every browse template gets.
	 *
	 * @return array
	 */
	private static function common() {
		return array(
			'landing_url' => self::landing_url(),
			'labs_url'    => self::labs_url(),
			'phone'       => Clinic_Locations::website_contact()['phone'],
			'icons'       => self::icons(),
		);
	}

	/**
	 * One test: what it is, how to prepare, and every lab's price.
	 *
	 * @param Template_Loader $loader  Template loader.
	 * @param int             $test_id Test ID.
	 * @return string
	 */
	private static function render_test( Template_Loader $loader, $test_id ) {
		$test = Lab_Catalog::test( $test_id );

		if ( ! $test ) {
			return self::render_missing( $loader, __( 'This test isn’t available to book online right now.', 'doctor-ak-portal' ) );
		}

		$url = Lab_Test_Pages::url( $test['id'] );

		foreach ( $test['offers'] as $index => $offer ) {
			$test['offers'][ $index ]['lab_url']  = Lab_Pages::url( $offer['lab_id'] );
			$test['offers'][ $index ]['book_url'] = self::book_url( array( $test['id'] ), $offer['lab_id'] );
		}

		$related = array();

		if ( '' !== $test['category'] ) {
			foreach ( Lab_Catalog::tests( $test['category'] ) as $other ) {
				if ( $other['id'] !== $test['id'] && count( $related ) < 6 ) {
					$related[] = array(
						'name' => $other['name'],
						'from' => $other['from'],
						'url'  => Lab_Test_Pages::url( $other['id'] ),
					);
				}
			}
		}

		$category_url = '' !== $test['category'] && Lab_Catalog::category( $test['category'] ) ? Lab_Category_Pages::url( $test['category'] ) : '';
		$crumbs       = array( array( __( 'Lab tests', 'doctor-ak-portal' ), self::landing_url() ) );

		if ( '' !== $category_url ) {
			$crumbs[] = array( $test['category_label'], $category_url );
		}

		$crumbs[] = array( $test['name'], $url );

		$offers = array();

		foreach ( $test['offers'] as $offer ) {
			$offers[] = array_filter(
				array(
					'@type'         => 'Offer',
					'price'         => self::schema_price( $offer['price'] ),
					'priceCurrency' => 'PKR',
					'availability'  => 'https://schema.org/InStock',
					'url'           => $offer['lab_url'],
					'seller'        => array(
						'@type' => 'DiagnosticLab',
						'name'  => $offer['lab_name'],
						'url'   => $offer['lab_url'],
					),
				)
			);
		}

		$schema = array(
			array_filter(
				array(
					'@type'         => array( 'MedicalTest', 'Service' ),
					'@id'           => $url . '#test',
					'name'          => $test['name'],
					'alternateName' => $test['aliases'] ? $test['aliases'] : null,
					'description'   => '' !== $test['description'] ? $test['description'] : null,
					'url'           => $url,
					'category'      => '' !== $test['category_label'] ? $test['category_label'] : null,
					'offers'        => array(
						'@type'         => 'AggregateOffer',
						'priceCurrency' => 'PKR',
						'lowPrice'      => self::schema_price( $test['from'] ),
						'highPrice'     => self::schema_price( $test['to'] ),
						'offerCount'    => count( $offers ),
						'offers'        => $offers,
					),
				)
			),
			self::schema_breadcrumbs( $crumbs ),
		);

		return $loader->get_template(
			'directory/lab-test-detail.php',
			array_merge(
				self::common(),
				array(
					'test'         => $test,
					'category_url' => $category_url,
					'related'      => $related,
					'packages'     => self::packages_for_view( array( 'test_id' => $test['id'] ) ),
					'book_url'     => self::book_url( array( $test['id'] ) ),
					'crumbs_html'  => self::crumbs_html( $crumbs ),
					'schema_html'  => self::schema_html( $schema ),
				)
			)
		);
	}

	/**
	 * One lab: its details, centres, every test it offers with its price.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @param int             $lab_id Lab ID.
	 * @return string
	 */
	private static function render_lab( Template_Loader $loader, $lab_id ) {
		$lab = Lab_Catalog::lab( $lab_id );

		if ( ! $lab ) {
			return self::render_missing( $loader, __( 'This lab isn’t taking online bookings right now.', 'doctor-ak-portal' ) );
		}

		$url   = Lab_Pages::url( $lab['id'] );
		$rows  = array();
		$items = array();

		foreach ( $lab['test_ids'] as $test_id ) {
			$test = Lab_Catalog::test( $test_id );

			if ( ! $test ) {
				continue;
			}

			foreach ( $test['offers'] as $offer ) {
				if ( $offer['lab_id'] !== $lab['id'] ) {
					continue;
				}

				$rows[] = array(
					'id'               => $test['id'],
					'name'             => $test['name'],
					'aliases'          => $test['aliases'],
					'category'         => $test['category'],
					'category_label'   => $test['category_label'],
					'sample'           => $test['sample_type_label'],
					'report'           => $test['report_time'],
					'price'            => $offer['price'],
					'original_price'   => $offer['original_price'],
					'discount_percent' => $offer['discount_percent'],
					'home_sampling'    => $offer['home_sampling'],
					'url'              => Lab_Test_Pages::url( $test['id'] ),
					'book_url'         => self::book_url( array( $test['id'] ), $lab['id'] ),
				);

				$items[] = array_filter(
					array(
						'@type'       => 'Offer',
						'price'       => self::schema_price( $offer['price'] ),
						'priceCurrency' => 'PKR',
						'itemOffered' => array(
							'@type' => 'MedicalTest',
							'name'  => $test['name'],
							'url'   => Lab_Test_Pages::url( $test['id'] ),
						),
					)
				);
			}
		}

		usort(
			$rows,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		$categories = array();

		foreach ( $lab['categories'] as $slug => $count ) {
			$category = Lab_Catalog::category( $slug );

			if ( $category ) {
				$categories[ $slug ] = array(
					'label' => $category['label'],
					'count' => $count,
				);
			}
		}

		$crumbs = array(
			array( __( 'Lab tests', 'doctor-ak-portal' ), self::landing_url() ),
			array( __( 'Partner labs', 'doctor-ak-portal' ), self::labs_url() ),
			array( $lab['name'], $url ),
		);

		$address = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => '' !== $lab['address'] ? $lab['address'] : null,
				'addressLocality' => '' !== $lab['city'] ? $lab['city'] : null,
				'addressCountry'  => 'PK',
			)
		);

		$schema = array(
			array_filter(
				array(
					'@type'           => 'DiagnosticLab',
					'@id'             => $url . '#lab',
					'name'            => $lab['name'],
					'url'             => $url,
					'logo'            => '' !== $lab['logo_url'] ? $lab['logo_url'] : null,
					'image'           => '' !== $lab['logo_url'] ? $lab['logo_url'] : null,
					'telephone'       => '' !== $lab['phone'] ? $lab['phone'] : null,
					'address'         => $address,
					'areaServed'      => $lab['areas'] ? $lab['areas'] : null,
					'location'        => $lab['centres'] ? array_map(
						function ( $centre ) use ( $lab ) {
							return array_filter(
								array(
									'@type'     => 'Place',
									'name'      => $centre['name'],
									'telephone' => '' !== $centre['phone'] ? $centre['phone'] : null,
									'address'   => array_filter(
										array(
											'@type'           => 'PostalAddress',
											'streetAddress'   => '' !== $centre['address'] ? $centre['address'] : null,
											'addressLocality' => '' !== $lab['city'] ? $lab['city'] : null,
											'addressCountry'  => 'PK',
										)
									),
								)
							);
						},
						$lab['centres']
					) : null,
					'hasOfferCatalog' => array(
						'@type'           => 'OfferCatalog',
						/* translators: %s: lab name. */
						'name'            => sprintf( __( 'Lab tests at %s', 'doctor-ak-portal' ), $lab['name'] ),
						'itemListElement' => array_slice( $items, 0, 100 ),
					),
				)
			),
			self::schema_breadcrumbs( $crumbs ),
		);

		return $loader->get_template(
			'directory/lab-detail.php',
			array_merge(
				self::common(),
				array(
					'lab'          => $lab,
					'rows'         => $rows,
					'categories'   => $categories,
					'visit_hours'  => \DoctorAKPortal\Includes\Lab_Hours::summary_lines( \DoctorAKPortal\Includes\Lab_Hours::for_method( $lab, \DoctorAKPortal\Includes\Lab_Hours::VISIT ) ),
					'home_hours'   => \DoctorAKPortal\Includes\Lab_Hours::summary_lines( \DoctorAKPortal\Includes\Lab_Hours::for_method( $lab, \DoctorAKPortal\Includes\Lab_Hours::HOME ) ),
					'rating'       => self::rating_for( $lab['id'] ),
					'reviews'      => \DoctorAKPortal\Includes\Lab_Reviews::for_lab( $lab['id'], 5 ),
					'packages'     => self::packages_for_view( array( 'lab_id' => $lab['id'] ) ),
					'crumbs_html'  => self::crumbs_html( $crumbs ),
					'schema_html'  => self::schema_html( $schema ),
				)
			)
		);
	}

	/**
	 * One category: its tests, each with its lowest price.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @param string          $slug   Category slug.
	 * @return string
	 */
	private static function render_category( Template_Loader $loader, $slug ) {
		$category = Lab_Catalog::category( $slug );

		if ( ! $category ) {
			return self::render_missing( $loader, __( 'There are no tests to book in this category right now.', 'doctor-ak-portal' ) );
		}

		$url   = Lab_Category_Pages::url( $slug );
		$tests = array();

		foreach ( Lab_Catalog::tests( $slug ) as $test ) {
			$test['url']      = Lab_Test_Pages::url( $test['id'] );
			$test['book_url'] = self::book_url( array( $test['id'] ) );
			$tests[]          = $test;
		}

		$others = array();

		foreach ( Lab_Catalog::categories() as $other ) {
			$others[] = array(
				'label'   => $other['label'],
				'url'     => Lab_Category_Pages::url( $other['slug'] ),
				'current' => $other['slug'] === $slug,
			);
		}

		$crumbs = array(
			array( __( 'Lab tests', 'doctor-ak-portal' ), self::landing_url() ),
			array( $category['label'], $url ),
		);

		$schema = array(
			array(
				'@type'           => 'ItemList',
				'@id'             => $url . '#tests',
				/* translators: %s: category. */
				'name'            => sprintf( __( '%s tests', 'doctor-ak-portal' ), $category['label'] ),
				'numberOfItems'   => count( $tests ),
				'itemListElement' => array_map(
					function ( $test, $index ) {
						return array(
							'@type'    => 'ListItem',
							'position' => $index + 1,
							'name'     => $test['name'],
							'url'      => $test['url'],
						);
					},
					$tests,
					array_keys( $tests )
				),
			),
			self::schema_breadcrumbs( $crumbs ),
		);

		return $loader->get_template(
			'directory/lab-category.php',
			array_merge(
				self::common(),
				array(
					'category'    => $category,
					'tests'       => $tests,
					'others'      => $others,
					'crumbs_html' => self::crumbs_html( $crumbs ),
					'schema_html' => self::schema_html( $schema ),
				)
			)
		);
	}

	/**
	 * Every partner lab taking bookings.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	private static function render_labs( Template_Loader $loader ) {
		$labs = array();

		foreach ( Lab_Catalog::labs() as $lab ) {
			$lab['url'] = Lab_Pages::url( $lab['id'] );
			$labs[]     = $lab;
		}

		usort(
			$labs,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		$crumbs = array(
			array( __( 'Lab tests', 'doctor-ak-portal' ), self::landing_url() ),
			array( __( 'Partner labs', 'doctor-ak-portal' ), self::labs_url() ),
		);

		$schema = array(
			array(
				'@type'           => 'ItemList',
				'@id'             => self::labs_url() . '#labs',
				'name'            => __( 'Partner labs', 'doctor-ak-portal' ),
				'numberOfItems'   => count( $labs ),
				'itemListElement' => array_map(
					function ( $lab, $index ) {
						return array(
							'@type'    => 'ListItem',
							'position' => $index + 1,
							'name'     => $lab['name'],
							'url'      => $lab['url'],
						);
					},
					$labs,
					array_keys( $labs )
				),
			),
			self::schema_breadcrumbs( $crumbs ),
		);

		return $loader->get_template(
			'directory/lab-labs.php',
			array_merge(
				self::common(),
				array(
					'labs'        => $labs,
					'cities'      => Lab_Catalog::cities_label(),
					'crumbs_html' => self::crumbs_html( $crumbs ),
					'schema_html' => self::schema_html( $schema ),
				)
			)
		);
	}

	/**
	 * "Not available" page for a test / lab / category that isn't bookable.
	 *
	 * @param Template_Loader $loader  Template loader.
	 * @param string          $message Message.
	 * @return string
	 */
	private static function render_missing( Template_Loader $loader, $message ) {
		return $loader->get_template(
			'directory/lab-missing.php',
			array_merge(
				self::common(),
				array(
					'message'     => $message,
					'crumbs_html' => self::crumbs_html( array( array( __( 'Lab tests', 'doctor-ak-portal' ), self::landing_url() ) ) ),
				)
			)
		);
	}

	/**
	 * Packages shaped for the package cards (with lab URLs).
	 *
	 * @param array $args Lab_Catalog::packages() args.
	 * @return array
	 */
	public static function packages_for_view( array $args = array() ) {
		return array_map(
			function ( $package ) {
				$package['lab_url'] = Lab_Pages::url( $package['lab_id'] );

				return $package;
			},
			Lab_Catalog::packages( $args )
		);
	}

	/* ---------------------------------------------------------------------
	 * Breadcrumbs and structured data
	 * ------------------------------------------------------------------- */

	/**
	 * Breadcrumb trail: Home › … (the last item is the current page).
	 *
	 * @param array $crumbs List of array( label, url ).
	 * @return string HTML.
	 */
	public static function crumbs_html( array $crumbs ) {
		$items = array( '<li><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'doctor-ak-portal' ) . '</a></li>' );
		$last  = count( $crumbs ) - 1;

		foreach ( $crumbs as $index => $crumb ) {
			$items[] = $index === $last || '' === $crumb[1]
				? '<li><span aria-current="page">' . esc_html( $crumb[0] ) . '</span></li>'
				: '<li><a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a></li>';
		}

		return '<nav class="dak-labs-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'doctor-ak-portal' ) . '"><ol>' . implode( '', $items ) . '</ol></nav>';
	}

	/**
	 * schema.org BreadcrumbList for the same trail.
	 *
	 * @param array $crumbs List of array( label, url ).
	 * @return array
	 */
	private static function schema_breadcrumbs( array $crumbs ) {
		$items = array(
			array(
				'@type'    => 'ListItem',
				'position' => 1,
				'name'     => __( 'Home', 'doctor-ak-portal' ),
				'item'     => home_url( '/' ),
			),
		);

		foreach ( $crumbs as $index => $crumb ) {
			$items[] = array_filter(
				array(
					'@type'    => 'ListItem',
					'position' => $index + 2,
					'name'     => $crumb[0],
					'item'     => '' !== $crumb[1] ? $crumb[1] : null,
				)
			);
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}

	/**
	 * JSON-LD script tag for a list of schema.org nodes.
	 *
	 * @param array $nodes Nodes.
	 * @return string
	 */
	private static function schema_html( array $nodes ) {
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $nodes ),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);

		return $json ? '<script type="application/ld+json">' . $json . '</script>' : '';
	}

	/**
	 * Price for structured data ("1760" / "1760.50").
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function schema_price( $amount ) {
		$amount = round( (float) $amount, 2 );

		return floor( $amount ) === $amount ? (string) (int) $amount : number_format( $amount, 2, '.', '' );
	}

	/**
	 * Every partner lab that takes bookings (Lab_Catalog::labs(): active,
	 * with priced tests), shaped for the site header's Labs menu and the
	 * home page's labs strip — most tests first, then by name. Cached for
	 * the request (both can render on one page).
	 *
	 * @return array[] { id, name, initials, logo, place, city, city_key, tests, home, rating: { average, count }|null, url }
	 */
	public static function partner_labs() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$labs = Lab_Catalog::labs();

		if ( ! $labs ) {
			$cache = array();

			return $cache;
		}

		$ratings = \DoctorAKPortal\Includes\Lab_Reviews::summaries( array_keys( $labs ) );
		$cache   = array();

		foreach ( $labs as $lab ) {
			$id      = (int) $lab['id'];
			$cache[] = array(
				'id'       => $id,
				'name'     => (string) $lab['name'],
				'initials' => self::initials( $lab['name'] ),
				'logo'     => (string) $lab['logo_url'],
				'place'    => (string) $lab['place'],
				'city'     => (string) $lab['city'],
				'city_key' => \DoctorAKPortal\Includes\Lab_Geo::key( $lab['city'] ),
				'tests'    => (int) $lab['tests'],
				'home'     => ! empty( $lab['home'] ),
				'rating'   => isset( $ratings[ $id ] ) ? $ratings[ $id ] : null,
				'url'      => Lab_Pages::url( $id ),
			);
		}

		usort(
			$cache,
			function ( $a, $b ) {
				return $a['tests'] === $b['tests'] ? strcasecmp( $a['name'], $b['name'] ) : $b['tests'] - $a['tests'];
			}
		);

		return $cache;
	}

	/**
	 * A lab's published rating, or null without reviews.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array|null { average, count }
	 */
	public static function rating_for( $lab_id ) {
		$all = \DoctorAKPortal\Includes\Lab_Reviews::summaries( array( (int) $lab_id ) );

		return isset( $all[ (int) $lab_id ] ) ? $all[ (int) $lab_id ] : null;
	}

	/**
	 * Five stars as text-free markup (screen readers get the label).
	 *
	 * @param float  $average 0–5.
	 * @param string $label   Accessible label, e.g. "4.5 out of 5 stars".
	 * @return string HTML.
	 */
	public static function stars_html( $average, $label ) {
		$filled = (int) round( (float) $average );
		$html   = '<span class="dak-labs-stars" role="img" aria-label="' . esc_attr( $label ) . '">';

		for ( $i = 1; $i <= 5; $i++ ) {
			$html .= '<span class="' . ( $i <= $filled ? 'is-on' : '' ) . '" aria-hidden="true">★</span>';
		}

		return $html . '</span>';
	}

	/**
	 * Up to two initials for a lab without a logo ("Demo Lab — Clifton" → "DC").
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function initials( $name ) {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', (string) $name, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! $words ) {
			return '?';
		}

		$first = mb_substr( $words[0], 0, 1 );
		$last  = count( $words ) > 1 ? mb_substr( $words[ count( $words ) - 1 ], 0, 1 ) : '';

		return mb_strtoupper( $first . $last );
	}

	/**
	 * Inline icons the browse templates use.
	 *
	 * @return array name => SVG.
	 */
	public static function icons() {
		$svg   = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>';
		$paths = array(
			'flask'  => '<path d="M8 2.5h4M8.5 2.5v5L4.2 15a1.5 1.5 0 0 0 1.3 2.3h9a1.5 1.5 0 0 0 1.3-2.3L11.5 7.5v-5"/><path d="M6 12.5h8"/>',
			'home'   => '<path d="M3 9.5 10 3.5l7 6"/><path d="M5 8.2V16.5h10V8.2"/><path d="M8.3 16.5v-4.3h3.4v4.3"/>',
			'pin'    => '<path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/>',
			'file'   => '<path d="M11.5 2.5H6A1.5 1.5 0 0 0 4.5 4v12A1.5 1.5 0 0 0 6 17.5h8a1.5 1.5 0 0 0 1.5-1.5V6.5z"/><path d="M11.5 2.5v4h4"/><path d="M7.5 10.5h5M7.5 13.5h5"/>',
			'drop'   => '<path d="M10 2.8s5 5.6 5 9.2a5 5 0 0 1-10 0c0-3.6 5-9.2 5-9.2z"/>',
			'clock'  => '<circle cx="10" cy="10" r="7.2"/><path d="M10 6v4l3 2"/>',
			'alert'  => '<circle cx="10" cy="10" r="7.2"/><path d="M10 6.5v4"/><path d="M10 13.5h.01"/>',
			'phone'  => '<path d="M5 3.5h2.3l1 3.3-1.6 1.4a9 9 0 0 0 4.1 4.1l1.4-1.6 3.3 1v2.3c0 .8-.7 1.4-1.5 1.3C8.7 15 5 11.3 4.2 6c-.1-.8.5-1.5 1.3-1.5z"/>',
			'search' => '<circle cx="8.5" cy="8.5" r="5.5"/><path d="M16.5 16.5l-3.6-3.6"/>',
			'arrow'  => '<path d="M3.5 10h12"/><path d="M11 5.5l4.5 4.5-4.5 4.5"/>',
			'tag'    => '<path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2"/>',
			'check'  => '<path d="M4.5 10.5l3.5 3.5 7.5-8"/>',
			'box'    => '<path d="M3 6.5 10 3l7 3.5v7L10 17l-7-3.5z"/><path d="M3 6.5 10 10l7-3.5M10 10v7"/>',
			'cart'   => '<path d="M2.5 3.5h2l1.8 9h9l1.7-6.5H5.4"/><circle cx="7.5" cy="16" r="1.2"/><circle cx="14" cy="16" r="1.2"/>',
			'x'      => '<path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/>',
			'cal'    => '<rect x="3" y="4.5" width="14" height="12.5" rx="1.8"/><path d="M3 8.5h14M7 2.8v3.2M13 2.8v3.2"/>',
			'wallet' => '<rect x="2.5" y="5" width="15" height="11" rx="1.8"/><path d="M2.5 8.5h15"/><circle cx="14.2" cy="12" r="1"/>',
			'user'   => '<circle cx="10" cy="7" r="3.2"/><path d="M3.8 17c.8-3.2 3.2-5 6.2-5s5.4 1.8 6.2 5"/>',
			'lock'   => '<rect x="4" y="8.5" width="12" height="8.5" rx="1.8"/><path d="M7 8.5V6a3 3 0 0 1 6 0v2.5"/>',
			'route'  => '<circle cx="5" cy="15" r="2"/><circle cx="15" cy="5" r="2"/><path d="M7 15h5.5a2.5 2.5 0 0 0 0-5h-5a2.5 2.5 0 0 1 0-5H13"/>',
			'star'   => '<path d="M10 2.8l2.2 4.5 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L2.8 8l5-.7z"/>',
			'gps'    => '<circle cx="10" cy="10" r="3"/><path d="M10 2v2.5M10 15.5V18M2 10h2.5M15.5 10H18"/><circle cx="10" cy="10" r="6.2"/>',
		);

		return array_map(
			function ( $path ) use ( $svg ) {
				return sprintf( $svg, $path );
			},
			$paths
		);
	}
}

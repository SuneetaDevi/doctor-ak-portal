<?php
/**
 * The public "Book a lab test" page ([lab_tests]) and the lab-test
 * promotions elsewhere on the site.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Category_Pages;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Pages;
use DoctorAKPortal\Includes\Lab_Test_Pages;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Tests_Page
 *
 * Anyone can browse the tests partner labs offer, with prices, and add
 * tests or a package to the cart (Lab_Cart, kept in a cookie for visitors
 * and on the account once logged in). The page compares the labs for
 * exactly what's in the cart and settles on one; booking itself — where,
 * when and contact details — happens at /lab-tests/checkout/
 * (Lab_Checkout), which needs a logged-in account. A booking is a normal
 * lab order (no doctor or visit behind it), handled by staff in
 * Dashboard → Lab Tests and followed by the patient in their own Lab Tests
 * tab. The page is always linked; until labs have priced tests it says
 * booking is coming soon.
 *
 * Also registers the /lab-tests/ rewrite rules for the labs list, checkout
 * and booking confirmation pages.
 */
class Lab_Tests_Page {

	const SHORTCODE_TAG = 'lab_tests';

	/**
	 * Template loader.
	 *
	 * @var Template_Loader
	 */
	private $template_loader;

	/**
	 * Sets up collaborators.
	 *
	 * @param Template_Loader $template_loader Template loader.
	 */
	public function __construct( Template_Loader $template_loader ) {
		$this->template_loader = $template_loader;
	}

	/**
	 * Registers the shortcode (on init).
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );

		// /lab-tests/labs/, /lab-tests/compare/, /lab-tests/checkout/ and
		// /lab-tests/booking/LT-2026-000123/ — shown by the same page.
		foreach ( self::rewrite_rules() as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * The page's own sub-URLs, regex => query.
	 *
	 * @return array
	 */
	private static function rewrite_rules() {
		$path = Lab_Browse::landing_path();

		if ( '' === $path ) {
			return array();
		}

		$base = preg_quote( $path, '#' );
		$page = 'index.php?pagename=' . $path . '&' . Lab_Browse::VIEW_QUERY_VAR . '=';

		return array(
			$base . '/labs/?$'                          => $page . 'labs',
			$base . '/compare/?$'                       => $page . 'compare',
			$base . '/checkout/?$'                      => $page . 'checkout',
			$base . '/booking/(LT-[0-9]{4}-[0-9]{6,10})/?$' => $page . 'booking&' . Lab_Checkout::REF_QUERY_VAR . '=$matches[1]',
		);
	}

	/**
	 * Adds the view query var. Hooked to 'query_vars'.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public function add_query_var( $vars ) {
		$vars[] = Lab_Browse::VIEW_QUERY_VAR;
		$vars[] = Lab_Checkout::REF_QUERY_VAR;

		return $vars;
	}

	/**
	 * Self-repair: if WordPress's saved URL rules miss one of the page's rules
	 * (first run, or the page moved), rebuild them — at most hourly. Hooked
	 * to 'init' late, after every post type is registered.
	 *
	 * @return void
	 */
	public function maybe_flush_rules() {
		$wanted = self::rewrite_rules();
		$rules  = get_option( 'rewrite_rules' );

		if ( empty( $wanted ) || ! is_array( $rules ) || empty( $rules ) || ! array_diff_key( $wanted, $rules ) || get_transient( 'dak_lab_rules_flushed' ) ) {
			return;
		}

		set_transient( 'dak_lab_rules_flushed', 1, HOUR_IN_SECONDS );
		flush_rewrite_rules( false );
	}

	/**
	 * The page's URL ('' only if the page itself doesn't exist). Always
	 * linked, like Services — before labs are set up the page says booking
	 * is coming soon and gives the phone number.
	 *
	 * @return string
	 */
	public static function public_url() {
		return Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
	}

	/**
	 * Headline figures for promotions (home page, menu): how many tests and
	 * labs, the lowest price, whether any lab collects at home, and a few
	 * popular tests with their lowest price. Null when nothing is bookable.
	 *
	 * @return array|null { tests, labs, from, home, popular: [ { id, name, from, sample, report } ] }
	 */
	public static function promo() {
		static $promo = false;

		if ( false !== $promo ) {
			return $promo;
		}

		$catalog = self::catalog();

		if ( empty( $catalog['tests'] ) ) {
			$promo = null;

			return $promo;
		}

		$popular = array_values(
			array_filter(
				$catalog['tests'],
				function ( $test ) {
					return $test['popular'];
				}
			)
		);

		if ( count( $popular ) < 4 ) {
			foreach ( $catalog['tests'] as $test ) {
				if ( count( $popular ) < 4 && ! $test['popular'] ) {
					$popular[] = $test;
				}
			}
		}

		$promo = array(
			'tests'   => count( $catalog['tests'] ),
			'labs'    => count( $catalog['labs'] ),
			'from'    => min( wp_list_pluck( $catalog['tests'], 'from' ) ),
			'home'    => in_array( true, wp_list_pluck( $catalog['labs'], 'home' ), true ),
			'popular' => array_map(
				function ( $test ) {
					return array(
						'id'     => $test['id'],
						'name'   => $test['name'],
						'from'   => $test['from'],
						'sample' => $test['sample'],
						'report' => $test['report'],
					);
				},
				array_slice( $popular, 0, 4 )
			),
		);

		return $promo;
	}

	/**
	 * Bookable tests (active, priced by at least one active lab) and the
	 * labs, shaped for the page's script.
	 *
	 * @return array { tests: [ { id, name, sample, prep, report, keywords, prices: { lab_id: price }, from, labs, popular } ], labs: [ { id, name, place, home, homeFee } ] }
	 */
	public static function catalog() {
		static $catalog = null;

		if ( null !== $catalog ) {
			return $catalog;
		}

		$matrix  = Labs::price_matrix();
		$popular = array_slice( Lab_Orders::popular_test_ids( 6 ), 0, 6 );
		$labs    = array();
		$tests   = array();

		$centres = Labs::all_centres();

		foreach ( Labs::all( true ) as $lab ) {
			if ( empty( $matrix[ $lab['id'] ] ) ) {
				continue;
			}

			// Every area the lab has a branch in — its main address, then its
			// collection centres — for "type a city or area" and grouping.
			$branch_areas = array_filter( array( $lab['area'] ) );
			$search       = array( $lab['name'], $lab['city'], $lab['address'], $lab['area'] );

			foreach ( isset( $centres[ $lab['id'] ] ) ? $centres[ $lab['id'] ] : array() as $centre ) {
				$branch_areas[] = $centre['area'];
				$search[]       = $centre['name'] . ' ' . $centre['area'] . ' ' . $centre['address'];
			}

			$branch_areas = array_values( array_unique( array_filter( array_map( 'trim', $branch_areas ) ) ) );

			$labs[] = array(
				'id'      => $lab['id'],
				'name'    => $lab['name'],
				'place'   => Labs::place_label( $lab ),
				'area'    => '' !== $lab['area'] ? $lab['area'] : ( $branch_areas ? $branch_areas[0] : '' ),
				'areas'   => $branch_areas,
				'cityName' => $lab['city'],
				'search'  => mb_strtolower( implode( ' ', array_merge( $search, $lab['areas'] ) ) ),
				'home'    => $lab['home_collection'],
				'homeFee' => $lab['home_collection_fee'],
				'city'    => \DoctorAKPortal\Includes\Lab_Geo::key( $lab['city'] ),
			);
		}

		foreach ( Lab_Tests::all( true ) as $test ) {
			$prices = array();

			foreach ( $matrix as $lab_id => $lab_prices ) {
				if ( isset( $lab_prices[ $test['id'] ] ) ) {
					$prices[ $lab_id ] = $lab_prices[ $test['id'] ];
				}
			}

			if ( empty( $prices ) ) {
				continue; // No lab offers it yet.
			}

			$tests[] = array(
				'id'       => $test['id'],
				'name'     => $test['name'],
				'sample'   => $test['sample_type_label'],
				'prep'     => $test['preparation'],
				'report'   => $test['report_time'],
				'keywords' => $test['keywords'],
				'prices'   => $prices,
				'from'     => min( $prices ),
				'labs'     => count( $prices ),
				'popular'  => in_array( $test['id'], $popular, true ),
			);
		}

		$catalog = array(
			'tests' => $tests,
			'labs'  => $labs,
		);

		return $catalog;
	}

	/**
	 * Whether the current request is the [lab_tests] page.
	 *
	 * @return bool
	 */
	public static function is_current_page() {
		$post = is_singular() ? get_queried_object() : null;

		return $post instanceof \WP_Post && has_shortcode( $post->post_content, self::SHORTCODE_TAG );
	}

	/**
	 * Document / SEO-plugin title for the lab-tests page. The page otherwise
	 * shows whatever title the SEO plugin inherited (not one about lab tests).
	 *
	 * @param string $title Title about to be used.
	 * @return string
	 */
	public function filter_title( $title ) {
		if ( ! self::is_current_page() ) {
			return $title;
		}

		// /labs/, or a test / lab / category shown here before its own page exists.
		$meta = Lab_Browse::meta();
		$site = get_bloginfo( 'name' );
		$page = $meta ? $meta['title'] : __( 'Book Lab Tests Online — Compare Prices, Home Sampling', 'doctor-ak-portal' );

		return '' !== $site ? $page . ' | ' . $site : $page;
	}

	/**
	 * Meta / social description for the lab-tests page.
	 *
	 * @param string $description Description about to be used.
	 * @return string
	 */
	public function filter_description( $description ) {
		if ( ! self::is_current_page() ) {
			return $description;
		}

		$meta = Lab_Browse::meta();

		if ( $meta ) {
			return $meta['description'];
		}

		$cities = Lab_Catalog::cities_label();

		return '' !== $cities
			/* translators: %s: cities, e.g. "Karachi". */
			? sprintf( __( 'Book blood tests, health packages and scans with partner labs in %s. Compare prices and discounts, choose home sampling or a lab visit, and get your reports online.', 'doctor-ak-portal' ), $cities )
			: __( 'Book blood tests, health packages and scans with our partner labs. Compare prices and discounts, choose home sampling or a lab visit, and get your reports online.', 'doctor-ak-portal' );
	}

	/**
	 * Canonical URL for /labs/ and the ?lab_test= / ?partner_lab= /
	 * ?lab_category= fallbacks (otherwise the SEO plugin would point them
	 * all at the lab-tests page). Hooked to 'wpseo_canonical' and
	 * 'wpseo_opengraph_url'.
	 *
	 * @param string $url Canonical URL about to be used.
	 * @return string
	 */
	public function filter_canonical( $url ) {
		if ( ! self::is_current_page() ) {
			return $url;
		}

		$meta = Lab_Browse::meta();

		return $meta && '' !== $meta['canonical'] ? $meta['canonical'] : $url;
	}

	/**
	 * Whether this request shows lab-test content: the lab-tests page
	 * (any view) or a test / lab / category SEO page.
	 *
	 * @return bool
	 */
	public static function is_lab_request() {
		if ( self::is_current_page() ) {
			return true;
		}

		foreach ( Lab_Catalog::page_classes() as $class ) {
			if ( $class::is_entity_page() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueues the page's assets — only on lab-test pages.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! self::is_lab_request() ) {
			return;
		}

		wp_enqueue_style( 'doctor-ak-portal-auth', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-auth.css', array(), Assets::version( 'assets/css/doctor-ak-auth.css' ) );
		wp_enqueue_style( 'doctor-ak-portal-lab-tests', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-lab-tests.css', array( 'doctor-ak-portal-auth' ), Assets::version( 'assets/css/doctor-ak-lab-tests.css' ) );
		Lab_Checkout::enqueue_cart_script();
		wp_enqueue_script( 'doctor-ak-portal-lab-tests', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-lab-tests-page.js', array( Lab_Checkout::CART_SCRIPT ), Assets::version( 'assets/js/doctor-ak-lab-tests-page.js' ), true );

		wp_localize_script(
			'doctor-ak-portal-lab-tests',
			'dakLabsPage',
			array(
				'checkoutUrl' => Lab_Checkout::checkout_url(),
				'compareUrl'  => Lab_Checkout::compare_url(),
				'locCookie'   => \DoctorAKPortal\Includes\Lab_Geo::COOKIE,
				'secure'      => is_ssl(),
				// Custom package discount tiers (Lab_Bundles) — priced the same as the server.
				'bundles'     => \DoctorAKPortal\Includes\Lab_Bundles::script_data() + array( 'summary' => \DoctorAKPortal\Includes\Lab_Bundles::summary() ),
				'labels'      => array(
					// Custom package (the % sign follows each %d / %2$s percent).
					'bundleTitle'   => __( 'Your custom package', 'doctor-ak-portal' ),
					/* translators: %d: percent off (the % sign follows). */
					'bundleOn'      => __( 'Your custom package · %d% off', 'doctor-ak-portal' ),
					/* translators: 1: number of tests, 2: amount saved. */
					'bundleSaved'   => __( '%1$s tests at one lab — you save %2$s', 'doctor-ak-portal' ),
					/* translators: 1: number of tests, 2: percent off (the % sign follows). */
					'bundleNext1'   => __( 'Add %1$s more test to save %2$s%', 'doctor-ak-portal' ),
					/* translators: 1: number of tests, 2: percent off (the % sign follows). */
					'bundleNextN'   => __( 'Add %1$s more tests to save %2$s%', 'doctor-ak-portal' ),
					'bundleTop'     => __( 'You’ve unlocked the biggest discount.', 'doctor-ak-portal' ),
					'bundleSame'    => __( 'Only single tests booked at the same lab count.', 'doctor-ak-portal' ),
					/* translators: %d: percent off (the % sign follows). */
					'bundleTag'     => __( 'Custom package −%d%', 'doctor-ak-portal' ),
					/* translators: %d: number of tests. */
					'bundleStep'    => __( '%d tests', 'doctor-ak-portal' ),
					// "Build your own package" — only ever on when the patient chooses it.
					'customStart'   => __( 'Build your package', 'doctor-ak-portal' ),
					'customMore'    => __( 'Add more tests', 'doctor-ak-portal' ),
					'customIdle'    => __( 'Your choice of tests · one lab', 'doctor-ak-portal' ),
					'customBuilding0' => __( 'Building · pick your tests below', 'doctor-ak-portal' ),
					'customBuilding1' => __( 'Building · 1 test added', 'doctor-ak-portal' ),
					/* translators: %d: number of tests. */
					'customBuildingN' => __( 'Building · %d tests added', 'doctor-ak-portal' ),
					'customBar'     => __( 'Building your custom package', 'doctor-ak-portal' ),
					'customEmpty'   => __( 'Tap Add on the tests you need below, all from one lab.', 'doctor-ak-portal' ),
					'customAdded1'  => __( '1 test added.', 'doctor-ak-portal' ),
					/* translators: %d: number of tests. */
					'customAddedN'  => __( '%d tests added.', 'doctor-ak-portal' ),
					'customUnder'   => __( 'Until then the tests are priced separately.', 'doctor-ak-portal' ),
					/* translators: 1: number of tests, 2: percent off (the % sign follows). */
					'customReached' => __( '%1$s tests — %2$s% off unlocked.', 'doctor-ak-portal' ),
					'customOffer'   => __( 'Make it a custom package?', 'doctor-ak-portal' ),
					/* translators: %d: percent off (the % sign follows). */
					'percentOff'    => __( '%d% off', 'doctor-ak-portal' ),
					/* translators: 1: number of tests, 2: amount saved. */
					'customOfferText' => __( 'Book these %1$s tests together at one lab as your own package and save %2$s.', 'doctor-ak-portal' ),
					/* translators: %s: city, e.g. "Karachi". */
					'testsIn'      => __( 'Tests available in %s', 'doctor-ak-portal' ),
					'chooseTests'  => __( 'Choose your tests', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'compareN'     => __( 'Compare prices at %d labs', 'doctor-ak-portal' ),
					'compareOne'   => __( 'See the lab', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'labsCan'      => __( '%d labs nearby can do all of these.', 'doctor-ak-portal' ),
					'labCan'       => __( '1 lab nearby can do all of these.', 'doctor-ak-portal' ),
					/* translators: %s: comma-separated test names. */
					'notHere'      => __( 'Not available in your city: %s', 'doctor-ak-portal' ),
					'locating'     => __( 'Finding you…', 'doctor-ak-portal' ),
					'locateFailed' => __( 'We couldn’t get your location — please allow location access in your browser and try again.', 'doctor-ak-portal' ),
					'distancesOn'  => __( 'Distances are now from where you are.', 'doctor-ak-portal' ),
					/* translators: %s: km. */
					'kmAway'       => __( '%s km away', 'doctor-ak-portal' ),
					/* translators: 1: km, 2: area. */
					'kmFrom'       => __( '%1$s km from %2$s', 'doctor-ak-portal' ),
					'notAvailable' => __( 'Not available here', 'doctor-ak-portal' ),
					'oneLab'       => __( '1 lab', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'nLabs'        => __( '%d labs', 'doctor-ak-portal' ),
					'add'          => __( 'Add', 'doctor-ak-portal' ),
					'added'        => __( 'Added', 'doctor-ak-portal' ),
					/* translators: %d: number of tests. */
					'tests'        => __( '%d tests', 'doctor-ak-portal' ),
					'test'         => __( '1 test', 'doctor-ak-portal' ),
					/* translators: %d: number of items. */
					'items'        => __( '%d items', 'doctor-ak-portal' ),
					'item'         => __( '1 item', 'doctor-ak-portal' ),
					/* translators: %s: price. */
					'from'         => __( 'from %s', 'doctor-ak-portal' ),
					'lowest'       => __( 'Lowest price', 'doctor-ak-portal' ),
					/* translators: %s: home collection fee. */
					'homeFee'      => __( 'Home collection +%s', 'doctor-ak-portal' ),
					'homeFree'     => __( 'Free home collection', 'doctor-ak-portal' ),
					'labOnly'      => __( 'Lab visit only', 'doctor-ak-portal' ),
					/* translators: %s: comma-separated test names. */
					'missing'      => __( 'Doesn’t offer: %s', 'doctor-ak-portal' ),
					'noLab'        => __( 'No lab in your area offers all of these tests. Remove a test, or search other areas or cities in “Choose a lab”.', 'doctor-ak-portal' ),
					/* translators: %s: lab name. */
					'packageLab'   => __( 'Your package is with %s, so this booking is too.', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'packageChoose' => __( '%d labs offer your package — compare them to choose one.', 'doctor-ak-portal' ),
					/* translators: %s: price. */
					'packFrom'     => __( 'from %s', 'doctor-ak-portal' ),
					'packOneLab'   => __( 'Offered by 1 lab', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'packNLabs'    => __( 'Offered by %d labs', 'doctor-ak-portal' ),
					/* translators: %d: percent (the % sign follows). */
					'packSaveOne'  => __( 'Save %d% vs booking these tests separately', 'doctor-ak-portal' ),
					/* translators: %d: percent (the % sign follows). */
					'packSaveUpTo' => __( 'Save up to %d% vs booking these tests separately', 'doctor-ak-portal' ),
					/* translators: %s: test or package name. */
					'remove'       => __( 'Remove %s', 'doctor-ak-portal' ),
					'package'      => __( 'Package', 'doctor-ak-portal' ),
					'noMatch'      => __( 'No tests match your search.', 'doctor-ak-portal' ),
					'otherAreas'   => __( 'Other areas', 'doctor-ak-portal' ),
					// A lab already chosen: checkout directly.
					'checkoutNow'  => __( 'Checkout', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'checkoutN'    => __( 'Checkout · %d labs', 'doctor-ak-portal' ),
					'compareLabs'  => __( 'Compare lab prices', 'doctor-ak-portal' ),
					/* translators: %s: lab name. */
					'onlyLab'      => __( 'Only %s offers all your tests in this area — we’ve chosen it for you. Go straight to checkout.', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'multiLabs'    => __( 'Your tests are with %d labs — a separate sample collection (and payment) at each.', 'doctor-ak-portal' ),
					/* translators: %s: lab name. */
					'withLab'      => __( 'Booking with %s.', 'doctor-ak-portal' ),
					/* translators: %s: lab name. */
					'atLab'        => __( 'at %s', 'doctor-ak-portal' ),
					'totalLabel'   => __( 'Total', 'doctor-ak-portal' ),
					'fromLabel'    => __( 'From', 'doctor-ak-portal' ),
					'payAtLab'     => \DoctorAKPortal\Includes\Lab_Payments::is_available() ? __( 'Pay online or at collection', 'doctor-ak-portal' ) : __( 'Pay at collection', 'doctor-ak-portal' ),
					'payEach'      => \DoctorAKPortal\Includes\Lab_Payments::is_available() ? __( 'Pay online at once, or each lab at collection', 'doctor-ak-portal' ) : __( 'Pay each lab at collection', 'doctor-ak-portal' ),
					'compareHint'  => __( 'Lowest price nearby · compare labs next', 'doctor-ak-portal' ),
					'free'         => __( 'Free', 'doctor-ak-portal' ),
					'packOne'      => __( '1 health package matches — see it above.', 'doctor-ak-portal' ),
					/* translators: %d: number of health packages. */
					'packN'        => __( '%d health packages match — see them above.', 'doctor-ak-portal' ),
				),
			)
		);
	}
	/**
	 * Renders the page.
	 *
	 * @return string
	 */
	public function render() {
		// A test, lab, category or the all-labs list, rather than the landing page.
		$browse = Lab_Browse::render( $this->template_loader );

		if ( null !== $browse ) {
			return $browse;
		}

		$picked  = isset( $_GET['tests'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['tests'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preselection.
		$lab_pre = isset( $_GET['lab'] ) ? absint( $_GET['lab'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preselection.

		// Browse links: categories, each test's page, a few labs, packages.
		$categories = array();

		foreach ( Lab_Catalog::categories() as $category ) {
			$categories[] = array(
				'label' => $category['label'],
				'count' => $category['tests'],
				'url'   => Lab_Category_Pages::url( $category['slug'] ),
			);
		}

		$test_urls = array();

		foreach ( array_keys( Lab_Catalog::tests() ) as $test_id ) {
			$test_urls[ $test_id ] = Lab_Test_Pages::url( $test_id );
		}

		$labs = array();

		foreach ( Lab_Catalog::labs() as $lab ) {
			$lab['url']      = Lab_Pages::url( $lab['id'] );
			$lab['city_key'] = \DoctorAKPortal\Includes\Lab_Geo::key( $lab['city'] );
			$labs[]          = $lab;
		}

		usort(
			$labs,
			function ( $a, $b ) {
				return $b['tests'] - $a['tests'];
			}
		);

		// Packages for the cart (its script prices a package in the cart).
		$package_data = array();

		foreach ( Lab_Catalog::packages() as $package ) {
			$package_data[] = array(
				'id'     => $package['id'],
				'name'   => $package['name'],
				// Each lab offering it: lab_id => its price.
				'offers' => (object) wp_list_pluck( $package['offers'], 'price' ),
				'tests'  => $package['test_ids'],
			);
		}

		return $this->template_loader->get_template(
			'directory/lab-tests-page.php',
			array(
				'catalog'       => self::catalog(),
				'promo'         => self::promo(),
				'picked'        => array_values( array_filter( $picked ) ),
				'compare_url'   => Lab_Checkout::compare_url(),
				'cities'        => \DoctorAKPortal\Includes\Lab_Geo::cities(),
				'package_data'  => $package_data,
				'phone'         => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'picked_lab'    => $lab_pre,
				'categories'    => $categories,
				'test_urls'     => $test_urls,
				'labs'          => $labs, // The page script shows the chosen city's.
				'labs_total'    => count( $labs ),
				'labs_url'      => Lab_Browse::labs_url(),
				'packages'      => array_slice( Lab_Browse::packages_for_view(), 0, 24 ), // The page script shows six: the first ones, then the chosen city's.
				'icons'         => Lab_Browse::icons(),
			)
		);
	}
}

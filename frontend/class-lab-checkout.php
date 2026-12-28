<?php
/**
 * Lab-test comparison (/lab-tests/compare/), checkout (/lab-tests/checkout/)
 * and booking confirmation (/lab-tests/booking/LT-YYYY-NNNNNN/), all shown
 * by the [lab_tests] page.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Lab_Bookings;
use DoctorAKPortal\Includes\Lab_Cart;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Compare;
use DoctorAKPortal\Includes\Lab_Geo;
use DoctorAKPortal\Includes\Lab_Hours;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Payments;
use DoctorAKPortal\Includes\Lab_Review_Requests;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Checkout
 *
 * The booking steps after the landing page (location → tests → cart):
 *
 * - Compare: the labs in the patient's city that can take the whole cart,
 *   side by side — price, distance, rating, home collection, next free
 *   time (Lab_Compare). Choosing one goes to checkout with ?lab=ID, which
 *   puts that lab in the cart. Without a location yet, the page asks for it
 *   (?dak_city=&dak_area= sets the location cookie).
 * - Checkout: the chosen lab; lab visit or home collection; a day and a
 *   time slot from that lab's hours for that method (Lab_Hours); phone and
 *   notes. Without a chosen lab it sends the patient to compare. Booking
 *   needs an account: a visitor sees "Log in" / "Create an account", which
 *   bring them back with the cart intact (Lab_Cart).
 * - Confirmation: by booking number, only for the account that booked (and
 *   lab staff).
 *
 * The checkout form posts back to itself and is handled on
 * 'template_redirect' (nonce, login, rate limit, re-pricing — see
 * Lab_Bookings::place()). Sending the same form twice goes to the booking
 * it already made. All three pages are personal: never cached, never
 * indexed.
 */
class Lab_Checkout {

	const NONCE_ACTION  = 'doctor_ak_lab_checkout';
	const REF_QUERY_VAR = 'dak_lab_ref';
	const CART_SCRIPT   = 'doctor-ak-portal-lab-cart';

	/**
	 * Checkout problem to show, and the fields as they were sent.
	 *
	 * @var array
	 */
	private static $state = array(
		'error'  => '',
		'posted' => array(),
	);

	/* ---------------------------------------------------------------------
	 * URLs
	 * ------------------------------------------------------------------- */

	/**
	 * Whether the lab-tests page has pretty sub-URLs (/checkout/).
	 *
	 * @param string $landing Landing URL.
	 * @return bool
	 */
	private static function pretty( $landing ) {
		return false === strpos( $landing, '?' ) && '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * A sub-page of the lab-tests page: /lab-tests/{view}/.
	 *
	 * @param string $view 'compare' | 'checkout'.
	 * @return string
	 */
	private static function view_url( $view ) {
		$landing = Lab_Browse::landing_url();

		if ( '' === $landing ) {
			return '';
		}

		return self::pretty( $landing ) ? trailingslashit( $landing ) . $view . '/' : add_query_arg( Lab_Browse::VIEW_QUERY_VAR, $view, $landing );
	}

	/**
	 * /lab-tests/compare/.
	 *
	 * @return string
	 */
	public static function compare_url() {
		return self::view_url( 'compare' );
	}

	/**
	 * /lab-tests/checkout/.
	 *
	 * @return string
	 */
	public static function checkout_url() {
		return self::view_url( 'checkout' );
	}

	/**
	 * /lab-tests/booking/LT-2026-000123/.
	 *
	 * @param string $ref Booking number.
	 * @return string
	 */
	public static function booking_url( $ref ) {
		$landing = Lab_Browse::landing_url();

		if ( '' === $landing || ! Lab_Bookings::is_ref( $ref ) ) {
			return '';
		}

		return self::pretty( $landing )
			? trailingslashit( $landing ) . 'booking/' . $ref . '/'
			: add_query_arg(
				array(
					Lab_Browse::VIEW_QUERY_VAR => 'booking',
					self::REF_QUERY_VAR        => $ref,
				),
				$landing
			);
	}

	/**
	 * Whether this request is the compare, checkout or a confirmation page.
	 *
	 * @return bool
	 */
	public static function is_private_view() {
		$request = Lab_Browse::request();

		return $request && in_array( $request['type'], array( 'compare', 'checkout', 'booking' ), true ) && Lab_Tests_Page::is_current_page();
	}

	/**
	 * The cart script (header badge, mini cart, Add to cart buttons) — on
	 * every page once the lab-tests page exists. Safe to call repeatedly.
	 *
	 * @return bool Whether it's enqueued.
	 */
	public static function enqueue_cart_script() {
		if ( wp_script_is( self::CART_SCRIPT, 'enqueued' ) ) {
			return true;
		}

		$compare = self::compare_url();

		if ( '' === $compare ) {
			return false;
		}

		wp_enqueue_script( self::CART_SCRIPT, DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-lab-cart.js', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-lab-cart.js' ), true );

		wp_localize_script(
			self::CART_SCRIPT,
			'dakLabCart',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				// The cart's next step: choosing a lab — or, once one is
				// chosen, checkout itself.
				'checkoutUrl' => $compare,
				'payUrl'      => self::checkout_url(),
				'landingUrl'  => Lab_Browse::landing_url(),
				'cookie'      => Lab_Cart::COOKIE,
				'secure'      => is_ssl(),
				'maxTests'    => Lab_Cart::MAX_TESTS,
				'labels'      => array(
					'added'        => __( 'Added to your cart', 'doctor-ak-portal' ),
					'inCart'       => __( 'In cart', 'doctor-ak-portal' ),
					'checkout'     => __( 'Compare labs', 'doctor-ak-portal' ),
					'checkoutNow'  => __( 'Checkout', 'doctor-ak-portal' ),
					'addMore'      => __( 'Add more tests', 'doctor-ak-portal' ),
					'empty'        => __( 'Your cart is empty.', 'doctor-ak-portal' ),
					'loading'      => __( 'Loading…', 'doctor-ak-portal' ),
					'error'        => __( 'Couldn’t load your cart. Please try again.', 'doctor-ak-portal' ),
					'subtotal'     => __( 'Subtotal', 'doctor-ak-portal' ),
					'from'         => __( 'From', 'doctor-ak-portal' ),
					/* translators: %s: lab name. */
					'atLab'        => __( 'At %s', 'doctor-ak-portal' ),
					/* translators: %s: test or package name. */
					'remove'       => __( 'Remove %s', 'doctor-ak-portal' ),
					'close'        => __( 'Close', 'doctor-ak-portal' ),
					'switchLab'    => __( 'Your cart has tests from another lab, and one booking is with one lab. Switch your cart to this lab?', 'doctor-ak-portal' ),
					'onePackage'   => __( 'One booking can include one health package. Replace the package in your cart with this one?', 'doctor-ak-portal' ),
					'full'         => __( 'Your cart is full. Please book these tests first.', 'doctor-ak-portal' ),
					/* translators: %d: number of items. */
					'count'        => __( 'Lab test cart, %d items', 'doctor-ak-portal' ),
					'countOne'     => __( 'Lab test cart, 1 item', 'doctor-ak-portal' ),
				),
			)
		);

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Hooks
	 * ------------------------------------------------------------------- */

	/**
	 * 'template_redirect': no caching for these pages; the location form
	 * (compare), the lab choice and the checkout form (checkout).
	 *
	 * @return void
	 */
	public function handle_request() {
		if ( ! self::is_private_view() ) {
			return;
		}

		nocache_headers();

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		do_action( 'litespeed_control_set_nocache', 'lab checkout' ); // LiteSpeed Cache.

		$type = Lab_Browse::request()['type'];

		if ( 'compare' === $type ) {
			self::maybe_set_location();
			return;
		}

		if ( 'checkout' !== $type ) {
			return;
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['dak_lab_checkout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
			self::process();
			return;
		}

		$cart  = Lab_Cart::current();
		$quote = Lab_Cart::quote( $cart );

		// Chosen on the compare page: ?lab=ID (only a lab that can take the cart).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a lab for this browser's own cart; checked against the cart.
		$pick = isset( $_GET['lab'] ) ? absint( $_GET['lab'] ) : 0;

		if ( $pick ) {
			// Choosing one lab on the compare page puts the whole cart there.
			$cart['pins'] = array();
			$quote        = Lab_Cart::quote( $cart );

			if ( in_array( $pick, self::covering_ids( $quote ), true ) ) {
				$cart['lab'] = $pick;
				Lab_Cart::save( Lab_Cart::quote( $cart )['cart'] );
				wp_safe_redirect( self::checkout_url() );
			} else {
				wp_safe_redirect( self::compare_url() );
			}

			exit;
		}

		// No lab chosen yet (or it can't take the cart any more): compare first.
		if ( $quote['count'] && ! self::has_chosen_lab( $cart, $quote ) ) {
			wp_safe_redirect( self::compare_url() );
			exit;
		}

		if ( ! Lab_Cart::is_empty( $cart ) && Lab_Cart::encode( $quote['cart'] ) !== Lab_Cart::encode( $cart ) ) {
			Lab_Cart::save( $quote['cart'] );
		}
	}

	/**
	 * The labs that can take the whole cart.
	 *
	 * @param array $quote Lab_Cart::quote().
	 * @return int[]
	 */
	private static function covering_ids( array $quote ) {
		return array_map(
			function ( $choice ) {
				return (int) $choice['lab']['id'];
			},
			$quote['labs']
		);
	}

	/**
	 * Whether the patient has chosen a lab that can take the cart (a
	 * package chooses its own lab).
	 *
	 * @param array $cart  The cart as stored.
	 * @param array $quote Lab_Cart::quote().
	 * @return bool
	 */
	private static function has_chosen_lab( array $cart, array $quote ) {
		// A package comes with its lab; tests added from a lab's page stay
		// there (several labs is one booking with a collection at each).
		if ( $quote['package'] || ! empty( $quote['multi'] ) || ! empty( $quote['cart']['pins'] ) ) {
			return $quote['ready'];
		}

		return (int) $cart['lab'] > 0 && in_array( (int) $cart['lab'], self::covering_ids( $quote ), true );
	}

	/**
	 * A cart with several labs, one entry per lab for checkout: its tests
	 * (and package), subtotal, and the days and times for a lab visit or
	 * home collection there.
	 *
	 * @param array      $quote    Lab_Cart::quote() with groups.
	 * @param array|null $location Lab_Geo::current().
	 * @return array
	 */
	private static function group_view( array $quote, $location ) {
		$out = array();

		foreach ( $quote['groups'] as $group ) {
			$lab   = $group['lab'];
			$full  = Labs::find( $lab['id'] );
			$home  = $group['home'] && $full ? Lab_Hours::days( $full, Lab_Hours::HOME ) : array();
			$items = $group['package'] ? array( $group['package']['name'] ) : array();

			foreach ( $group['tests'] as $line ) {
				$items[] = $line['name'];
			}

			$out[] = array(
				'id'       => (int) $lab['id'],
				'name'     => $lab['name'],
				'place'    => Labs::place_label( $lab ),
				'items'    => $items,
				'lines'    => $group['tests'],
				'package'  => $group['package'],
				'subtotal' => (float) $group['subtotal'],
				'bundle'   => isset( $group['bundle'] ) ? $group['bundle'] : null,
				'methods'  => array(
					Lab_Hours::VISIT => array(
						'available' => true,
						'days'      => $full ? Lab_Hours::days( $full, Lab_Hours::VISIT ) : array(),
						'fee'       => 0.0,
					),
					Lab_Hours::HOME  => array(
						'available' => ! empty( $home ),
						'reason'    => ! $lab['home'] ? __( 'This lab doesn’t collect samples at home.', 'doctor-ak-portal' ) : ( ! $group['home'] ? __( 'Some of these tests can’t be sampled at home at this lab.', 'doctor-ak-portal' ) : __( 'No home-collection times in the coming days.', 'doctor-ak-portal' ) ),
						'days'      => $home,
						'fee'       => (float) $lab['home_collection_fee'],
						'serves'    => $location ? Lab_Geo::serves_area( $lab, $location['area'] ) : null,
					),
				),
			);
		}

		return $out;
	}

	/**
	 * Compare page, ?dak_city=&dak_area= (the location form without the page
	 * script): saves the location and comes back without the query.
	 *
	 * @return void
	 */
	private static function maybe_set_location() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public preference (city/area slugs), validated against the list.
		if ( ! isset( $_GET['dak_city'] ) ) {
			return;
		}

		$city = sanitize_title( wp_unslash( $_GET['dak_city'] ) );
		$area = isset( $_GET['dak_area'] ) ? sanitize_title( wp_unslash( $_GET['dak_area'] ) ) : '';
		// phpcs:enable

		$location = Lab_Geo::parse( $city . '~' . $area );

		if ( $location && ! headers_sent() ) {
			setcookie(
				Lab_Geo::COOKIE,
				$location['city'] . '~' . $location['area'],
				array(
					'expires'  => time() + 30 * DAY_IN_SECONDS,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => false, // The page script reads it (pages are cached).
					'samesite' => 'Lax',
				)
			);
		}

		$cart = Lab_Cart::current();

		// Nothing to compare yet: on to the tests for this location.
		wp_safe_redirect( Lab_Cart::is_empty( $cart ) ? Lab_Browse::landing_url() . '#dak-labs-picker' : self::compare_url() );
		exit;
	}

	/**
	 * Whether the signed-in user is clinic staff booking for a patient (Lab
	 * Tests access, and not a patient account themselves) — their checkout
	 * asks which patient the booking is for, and the order is that
	 * patient's, never their own.
	 *
	 * @return bool
	 */
	public static function staff_booking() {
		$user = wp_get_current_user();

		return $user->ID > 0 && ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) && Admin_Labs::can_manage();
	}

	/**
	 * Handles a submitted checkout. Redirects on success; otherwise leaves
	 * the problem in self::$state for the form.
	 *
	 * @return void
	 */
	private static function process() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			self::$state['error'] = __( 'Please log in to book.', 'doctor-ak-portal' );
			return;
		}

		$nonce = isset( $_POST['_dak_lab_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_dak_lab_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			self::$state['error'] = __( 'Your session has expired. Please check your booking and confirm again.', 'doctor-ak-portal' );
			return;
		}

		$posted = array(
			'lab_id'            => isset( $_POST['lab_id'] ) ? absint( $_POST['lab_id'] ) : 0,
			'collection'        => isset( $_POST['collection'] ) && 'home' === sanitize_key( wp_unslash( $_POST['collection'] ) ) ? 'home' : 'lab',
			'address'           => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
			'date'              => isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '',
			'slot'              => isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( $_POST['slot'] ) ) : '',
			'phone'             => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'notes'             => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			'expected_subtotal' => isset( $_POST['expected_subtotal'] ) ? sanitize_text_field( wp_unslash( $_POST['expected_subtotal'] ) ) : '',
			'token'             => isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '',
			'patient_id'        => isset( $_POST['patient_id'] ) ? absint( $_POST['patient_id'] ) : 0,
			'payment'           => isset( $_POST['payment'] ) ? sanitize_key( wp_unslash( $_POST['payment'] ) ) : 'collection',
			'schedule'          => array(),
		);

		// Several labs: how and when for each (schedule[lab_id][collection|date|slot]).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized below.
		foreach ( isset( $_POST['schedule'] ) && is_array( $_POST['schedule'] ) ? wp_unslash( $_POST['schedule'] ) : array() as $dak_lab_id => $dak_when ) {
			$dak_when = (array) $dak_when;

			$posted['schedule'][ absint( $dak_lab_id ) ] = array(
				'collection' => isset( $dak_when['collection'] ) && 'home' === sanitize_key( $dak_when['collection'] ) ? 'home' : 'lab',
				'date'       => isset( $dak_when['date'] ) ? sanitize_text_field( $dak_when['date'] ) : '',
				'slot'       => isset( $dak_when['slot'] ) ? sanitize_text_field( $dak_when['slot'] ) : '',
			);
		}

		self::$state['posted'] = $posted;

		// Clinic staff book for the patient they chose.
		$staff_id   = self::staff_booking() ? $user_id : 0;
		$patient_id = $user_id;

		if ( $staff_id ) {
			$patient = $posted['patient_id'] > 0 ? get_userdata( $posted['patient_id'] ) : null;

			if ( ! $patient || ! in_array( Roles::PATIENT_ROLE, (array) $patient->roles, true ) ) {
				self::$state['error'] = __( 'Please choose the patient this booking is for.', 'doctor-ak-portal' );
				return;
			}

			$patient_id = (int) $patient->ID;
		}

		// The same form sent twice (double click, Back then resubmit).
		$done = get_transient( 'dak_lab_done_' . $user_id );

		if ( is_array( $done ) && '' !== $posted['token'] && $done['token'] === $posted['token'] ) {
			wp_safe_redirect( self::booking_url( $done['ref'] ) );
			exit;
		}

		if ( Lab_Bookings::rate_limited( $user_id ) ) {
			self::$state['error'] = __( 'You’ve tried to book several times in a row. Please wait a few minutes and try again, or call us.', 'doctor-ak-portal' );
			return;
		}

		Lab_Bookings::count_attempt( $user_id );

		// How the patient pays: at collection, now (online), or later (online).
		$posted['payment'] = self::payment_choice( $posted['payment'], $staff_id );

		// Several labs: one order per lab, tied together as one booking.
		$quote = Lab_Cart::quote( Lab_Cart::current() );

		if ( ! empty( $quote['multi'] ) ) {
			self::process_multi( $quote, $posted, $user_id, $patient_id, $staff_id );
			return;
		}

		$order = Lab_Bookings::place( $patient_id, Lab_Cart::current(), $posted );

		if ( is_wp_error( $order ) ) {
			self::$state['error'] = $order->get_error_message();
			return;
		}

		Lab_Orders::set_payment_method( $order['id'], 'collection' === $posted['payment'] ? Lab_Orders::METHOD_COLLECTION : Lab_Orders::METHOD_LATER );
		$order = Lab_Orders::find( $order['id'] );

		if ( $staff_id ) {
			global $wpdb;

			$wpdb->update( Lab_Orders::table_name(), array( 'booked_by' => $staff_id, 'source' => \DoctorAKPortal\Includes\Lab_Group_Bookings::SOURCE_STAFF ), array( 'id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$order = Lab_Orders::find( $order['id'] );
		}

		set_transient(
			'dak_lab_done_' . $user_id,
			array(
				'token' => $posted['token'],
				'ref'   => $order['booking_ref'],
			),
			HOUR_IN_SECONDS
		);

		Lab_Cart::clear( $user_id );

		if ( $staff_id ) {
			// The patient is told it was booked for them; the lab gets its booking.
			\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_booked( array( $order ) );
		} else {
			Lab_Bookings::notify( $order );
		}

		self::redirect_after_booking( array( $order ), $posted['payment'], $order['booking_ref'] );
	}

	/**
	 * The payment choice to use: 'now' and 'later' need the online gateway;
	 * clinic staff booking for a patient can't pay online on their behalf
	 * ('now' becomes 'later' — the patient can pay from their portal).
	 *
	 * @param string $choice   Posted choice.
	 * @param int    $staff_id Staff member booking (0 = the patient).
	 * @return string 'collection', 'now' or 'later'.
	 */
	private static function payment_choice( $choice, $staff_id ) {
		if ( ! in_array( $choice, array( 'now', 'later' ), true ) || ! Lab_Payments::is_available() ) {
			return 'collection';
		}

		return $staff_id && 'now' === $choice ? 'later' : $choice;
	}

	/**
	 * After a booking is saved: on to the gateway for "Pay now", else the
	 * confirmation page. If the payment can't start (e.g. no valid mobile
	 * number), the booking stands unpaid and the page says so.
	 *
	 * @param array  $orders The booked orders.
	 * @param string $choice payment_choice().
	 * @param string $ref    Booking number for the confirmation page.
	 * @return void
	 */
	private static function redirect_after_booking( array $orders, $choice, $ref ) {
		if ( 'now' === $choice ) {
			$url = Lab_Payments::start( $orders );

			if ( ! is_wp_error( $url ) ) {
				wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the payment gateway's hosted page, built on the server (Swich_Payment::hosted_page_url()).
				exit;
			}

			set_transient( 'dak_lab_pay_error_' . get_current_user_id(), $url->get_error_message(), 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'dak_pay', 'unstarted', self::booking_url( $ref ) ) );
			exit;
		}

		wp_safe_redirect( self::booking_url( $ref ) );
		exit;
	}

	/**
	 * Books a cart with several labs: one order per lab (its own booking
	 * number, collection and payment), tied together as one booking
	 * (Lab_Group_Bookings). Prices come from the live catalogue; the price
	 * the patient saw must still stand.
	 *
	 * @param array $quote      Lab_Cart::quote() (multi).
	 * @param array $posted     Sanitized form values.
	 * @param int   $user_id    Signed-in account.
	 * @param int   $patient_id Who it's for.
	 * @param int   $staff_id   Staff booking for the patient, or 0.
	 * @return void Redirects on success; otherwise leaves the error in self::$state.
	 */
	private static function process_multi( array $quote, array $posted, $user_id, $patient_id, $staff_id ) {
		if ( ! $quote['ready'] ) {
			self::$state['error'] = __( 'Some tests in your cart can’t be booked at their lab any more. Please remove them or choose another lab.', 'doctor-ak-portal' );
			return;
		}

		if ( '' !== (string) $posted['expected_subtotal'] && abs( (float) $posted['expected_subtotal'] - $quote['subtotal'] ) > 0.009 ) {
			self::$state['error'] = __( 'Prices have changed since you opened this page. Please check the new total and confirm again.', 'doctor-ak-portal' );
			return;
		}

		$lines = array();

		foreach ( $quote['tests'] as $line ) {
			$lines[] = array(
				'test_id' => $line['id'],
				'lab_id'  => $line['lab_id'],
			);
		}

		$orders = \DoctorAKPortal\Includes\Lab_Group_Bookings::book(
			array(
				'patient_id' => $patient_id,
				'lines'      => $lines,
				'package_id' => $quote['package'] ? $quote['package']['id'] : 0,
				'package_lab_id' => $quote['package'] ? $quote['package']['lab_id'] : 0,
				'schedule'   => $posted['schedule'],
				'address'    => $posted['address'],
				'phone'      => $posted['phone'],
				'notes'      => $posted['notes'],
				'booked_by'  => $staff_id,
				'source'     => $staff_id ? \DoctorAKPortal\Includes\Lab_Group_Bookings::SOURCE_STAFF : Lab_Bookings::SOURCE_ONLINE,
				'payment_method' => 'collection' === $posted['payment'] ? Lab_Orders::METHOD_COLLECTION : Lab_Orders::METHOD_LATER,
				// Priced as the cart was (Lab_Cart::quote()): the custom-package
				// discount per lab, when the patient chose a custom package.
				'bundle'         => ! empty( $quote['custom'] ),
			)
		);

		if ( is_wp_error( $orders ) ) {
			self::$state['error'] = $orders->get_error_message();
			return;
		}

		$ref = $orders[0]['booking_ref'];

		set_transient(
			'dak_lab_done_' . $user_id,
			array(
				'token' => $posted['token'],
				'ref'   => $ref,
			),
			HOUR_IN_SECONDS
		);

		Lab_Cart::clear( $user_id );
		\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_booked( $orders );

		self::redirect_after_booking( $orders, $posted['payment'], $ref );
	}

	/**
	 * 'wp_robots': keeps these pages out of search engines.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function filter_robots( $robots ) {
		if ( self::is_private_view() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
			unset( $robots['max-image-preview'] );
		}

		return $robots;
	}

	/**
	 * 'wpseo_robots': the same for Yoast's own robots tag.
	 *
	 * @param string $robots Robots value.
	 * @return string
	 */
	public function filter_yoast_robots( $robots ) {
		return self::is_private_view() ? 'noindex, nofollow' : $robots;
	}

	/**
	 * AJAX (anyone): the cart in this browser, priced — for the header's
	 * mini cart. Until the patient picks a lab, prices are the lowest in
	 * their city ("From"). Read-only; holds no patient data.
	 *
	 * @return void
	 */
	public function ajax_summary() {
		$cart    = Lab_Cart::current();
		$quote   = Lab_Cart::quote( $cart );
		$summary = Lab_Cart::summary( $quote );

		if ( $quote['count'] && ! self::has_chosen_lab( $cart, $quote ) ) {
			// The quote priced the cart at the cheapest lab; that isn't the
			// patient's choice, so it mustn't go back into their cart.
			$summary['cart']['lab'] = 0;
			$summary['lab']         = '';
			$summary['from']        = true;
			$location         = Lab_Geo::current();
			$compare          = Lab_Compare::build( $cart, $location );
			$cheapest         = null;

			foreach ( $compare['rows'] as $row ) {
				if ( $row['covers'] && ( null === $cheapest || $row['subtotal'] < $cheapest ) ) {
					$cheapest = $row['subtotal'];
				}
			}

			$summary['subtotal'] = null !== $cheapest ? Lab_Catalog::money( $cheapest ) : $summary['subtotal'];

			foreach ( $summary['items'] as $i => $item ) {
				$summary['items'][ $i ]['meta']  = 'test' === $item['type'] ? '' : $item['meta'];
				$summary['items'][ $i ]['price'] = 'test' === $item['type'] ? '' : $item['price'];
			}
		}

		// A lab already chosen (or a package's): straight to checkout — the
		// labs were compared already. Otherwise, on to comparing them.
		$chosen                   = $quote['count'] && self::has_chosen_lab( $cart, $quote );
		$summary['checkoutUrl']   = $chosen ? self::checkout_url() : self::compare_url();
		$summary['checkoutLabel'] = $chosen ? __( 'Checkout', 'doctor-ak-portal' ) : __( 'Compare labs', 'doctor-ak-portal' );

		wp_send_json_success( $summary );
	}

	/* ---------------------------------------------------------------------
	 * Pages
	 * ------------------------------------------------------------------- */

	/**
	 * Title and description for the pages.
	 *
	 * @param string $type 'compare' | 'checkout' | 'booking'.
	 * @return array { title, description, canonical }
	 */
	public static function meta( $type ) {
		if ( 'compare' === $type ) {
			return array(
				'title'       => __( 'Compare Labs — Lab Tests', 'doctor-ak-portal' ),
				'description' => __( 'Compare partner labs near you for the tests in your cart — price, distance and patient ratings — and choose one.', 'doctor-ak-portal' ),
				'canonical'   => self::compare_url(),
			);
		}

		return 'checkout' === $type
			? array(
				'title'       => __( 'Checkout — Lab Tests', 'doctor-ak-portal' ),
				'description' => __( 'Choose a lab visit or home sample collection and a time, and confirm your booking.', 'doctor-ak-portal' ),
				'canonical'   => self::checkout_url(),
			)
			: array(
				'title'       => __( 'Your Lab Test Booking', 'doctor-ak-portal' ),
				'description' => __( 'Your lab test booking details.', 'doctor-ak-portal' ),
				'canonical'   => '',
			);
	}

	/**
	 * The lab comparison page.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function render_compare( Template_Loader $loader ) {
		$location = Lab_Geo::current();
		$cart     = Lab_Cart::current();
		$compare  = Lab_Compare::build( $cart, $location );

		return $loader->get_template(
			'directory/lab-compare.php',
			array(
				'location'     => $location,
				'cities'       => Lab_Geo::cities(),
				'compare'      => $compare,
				'quote'        => $compare['quote'],
				'compare_url'  => self::compare_url(),
				'checkout_url' => self::checkout_url(),
				'landing_url'  => Lab_Browse::landing_url(),
				'phone'        => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'icons'        => Lab_Browse::icons(),
				'crumbs'       => Lab_Browse::crumbs_html(
					array(
						array( __( 'Lab tests', 'doctor-ak-portal' ), Lab_Browse::landing_url() ),
						array( __( 'Compare labs', 'doctor-ak-portal' ), '' ),
					)
				),
			)
		);
	}

	/**
	 * The checkout page.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function render_checkout( Template_Loader $loader ) {
		$posted   = self::$state['posted'];
		$cart     = Lab_Cart::current();
		$quote    = Lab_Cart::quote( $cart );
		$user     = wp_get_current_user();
		$multi    = ! empty( $quote['multi'] ) && $quote['ready'];
		$lab      = $quote['lab'] && $quote['ready'] && ! $multi ? $quote['lab'] : null;
		$location = Lab_Geo::current();
		$methods  = array();
		$groups   = $multi ? self::group_view( $quote, $location ) : array();

		if ( $lab ) {
			$home_days = $quote['home'] ? Lab_Hours::days( $lab, Lab_Hours::HOME ) : array();

			$methods = array(
				Lab_Hours::VISIT => array(
					'available' => true,
					'days'      => Lab_Hours::days( $lab, Lab_Hours::VISIT ),
					'hours'     => Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::VISIT ) ),
					'fee'       => 0.0,
				),
				Lab_Hours::HOME  => array(
					'available' => ! empty( $home_days ),
					// Why not: the lab doesn't do it, or not for these tests.
					'reason'    => ! $lab['home']
						? __( 'This lab doesn’t collect samples at home.', 'doctor-ak-portal' )
						: ( ! $quote['home'] ? __( 'Some of your tests can’t be sampled at home at this lab.', 'doctor-ak-portal' ) : __( 'No home-collection times in the coming days.', 'doctor-ak-portal' ) ),
					'days'      => $home_days,
					'hours'     => $quote['home'] ? Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::HOME ) ) : array(),
					'fee'       => (float) $lab['home_collection_fee'],
					'serves'    => $location ? Lab_Geo::serves_area( $lab, $location['area'] ) : null,
				),
			);
		}

		$checkout_url = self::checkout_url();
		$login_url    = Page_Finder::url_for_shortcode( 'doctor_login' );
		$register_url = Page_Finder::url_for_shortcode( 'doctor_register' );
		$staff        = self::staff_booking();
		// Staff: the patient's details, filled in when they pick the patient — never their own.
		$saved_phone  = $user->ID && ! $staff ? (string) get_user_meta( $user->ID, 'doctor_ak_phone_number', true ) : '';
		$saved_addr   = $user->ID && ! $staff ? (string) get_user_meta( $user->ID, Lab_Orders::ADDRESS_META_KEY, true ) : '';

		// The day is picked from a calendar (the window and holidays come with it).
		if ( $user->ID && ( $lab || $multi ) ) {
			Lab_Hours::enqueue_calendar();
		}

		if ( $staff ) {
			// The searchable patient picker (as on the dashboard).
			wp_enqueue_style( 'doctor-ak-portal-searchable-select', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-searchable-select.css', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/css/doctor-ak-searchable-select.css' ) );
			wp_enqueue_script( 'doctor-ak-portal-searchable-select', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-searchable-select.js', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-searchable-select.js' ), true );
		}

		return $loader->get_template(
			'directory/lab-checkout.php',
			array(
				'quote'        => $quote,
				'lab'          => $lab,
				'rating'       => $lab ? Lab_Browse::rating_for( $lab['id'] ) : null,
				'methods'      => $methods,
				'location'     => $location,
				'guest'        => ! $user->ID,
				'user_name'    => $user->ID ? ( trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name ) : '',
				'user_email'   => $user->ID ? $user->user_email : '',
				'login_url'    => $login_url ? add_query_arg( 'redirect_to', rawurlencode( $checkout_url ), $login_url ) : '',
				'register_url' => $register_url ? add_query_arg( 'redirect_to', rawurlencode( $checkout_url ), $register_url ) : '',
				'landing_url'  => Lab_Browse::landing_url(),
				'compare_url'  => self::compare_url(),
				'checkout_url' => $checkout_url,
				'values'       => array(
					'collection' => isset( $posted['collection'] ) ? $posted['collection'] : 'lab',
					'address'    => isset( $posted['address'] ) ? $posted['address'] : $saved_addr,
					'date'       => isset( $posted['date'] ) ? $posted['date'] : '',
					'slot'       => isset( $posted['slot'] ) ? $posted['slot'] : '',
					'phone'      => isset( $posted['phone'] ) ? $posted['phone'] : $saved_phone,
					'notes'      => isset( $posted['notes'] ) ? $posted['notes'] : '',
					'patient_id' => isset( $posted['patient_id'] ) ? (int) $posted['patient_id'] : 0,
					'schedule'   => isset( $posted['schedule'] ) ? (array) $posted['schedule'] : array(),
					'payment'    => isset( $posted['payment'] ) ? $posted['payment'] : ( Lab_Payments::is_available() && ! $staff ? 'now' : 'collection' ),
				),
				// Pay now / Pay later need the online gateway (set up under Settings → Swich Payments).
				'online_payment' => Lab_Payments::is_available(),
				'multi'         => $multi,
				'groups'        => $groups,
				'staff_booking' => $staff,
				'patients'      => $staff ? \DoctorAKPortal\Includes\Appointments::patient_picker_options() : array(),
				'error'        => self::$state['error'],
				'token'        => wp_generate_password( 20, false ),
				'phone'        => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'icons'        => Lab_Browse::icons(),
				'crumbs'       => Lab_Browse::crumbs_html(
					array(
						array( __( 'Lab tests', 'doctor-ak-portal' ), Lab_Browse::landing_url() ),
						array( __( 'Compare labs', 'doctor-ak-portal' ), self::compare_url() ),
						array( __( 'Checkout', 'doctor-ak-portal' ), '' ),
					)
				),
			)
		);
	}

	/**
	 * A booking's confirmation page.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @param string          $ref    Booking number from the URL.
	 * @return string
	 */
	public static function render_booking( Template_Loader $loader, $ref ) {
		$user_id = get_current_user_id();
		$order   = $user_id ? Lab_Bookings::find_by_ref( $ref ) : null;
		$state   = 'ok';

		if ( ! $user_id ) {
			$state = 'login';
		} elseif ( ! $order || ( $order['patient_id'] !== $user_id && ! Admin_Labs::can_manage() ) ) {
			$state = 'missing';
			$order = null;
		}

		$lab         = $order ? Labs::find( $order['lab_id'] ) : null;
		$preparation = array();

		if ( $order ) {
			foreach ( Lab_Tests::find_many( wp_list_pluck( $order['items'], 'test_id' ) ) as $test ) {
				if ( '' !== $test['preparation'] ) {
					$preparation[] = array( $test['name'], $test['preparation'] );
				}
			}
		}

		$done      = $user_id ? get_transient( 'dak_lab_done_' . $user_id ) : false;
		$dashboard = Page_Finder::url_for_shortcode( 'patient_dashboard' );
		$login_url = Page_Finder::url_for_shortcode( 'doctor_login' );

		// Coming back from the payment gateway (Lab_Payments::handle_return()),
		// or a "Pay now" that couldn't start.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; the payment state itself comes from the database.
		$pay_result = isset( $_GET['dak_pay'] ) ? sanitize_key( wp_unslash( $_GET['dak_pay'] ) ) : '';
		$pay_result = in_array( $pay_result, array( 'paid', 'failed', 'pending', 'unstarted' ), true ) ? $pay_result : '';
		$pay_error  = '';

		if ( 'unstarted' === $pay_result && $user_id ) {
			$pay_error = (string) get_transient( 'dak_lab_pay_error_' . $user_id );
			delete_transient( 'dak_lab_pay_error_' . $user_id );
		}

		// What's still due online for this booking (every lab's part), for "Pay now".
		$to_pay = $order && $order['patient_id'] === $user_id ? Lab_Payments::orders_to_pay( $order['id'], $user_id, true ) : array();

		if ( $to_pay && Lab_Payments::is_available() ) {
			Lab_Payments::enqueue_script();
		}

		// Arrived from a "How was your lab test?" email: the review form
		// (works without logging in — the link's token is the credential).
		$review = Lab_Review_Requests::page_context( $ref );

		return $loader->get_template(
			'directory/lab-booking.php',
			array(
				'review'        => $review,
				'review_html'   => null !== $review
					? $loader->get_template(
						'directory/lab-review-request-panel.php',
						array(
							'review'    => $review,
							'login_url' => $login_url ? add_query_arg( 'redirect_to', rawurlencode( self::booking_url( $ref ) ), $login_url ) : '',
						)
					)
					: '',
				'state'         => $state,
				'order'         => $order,
				'lab'           => $lab,
				'centres'       => $lab ? Labs::centres_for_lab( $lab['id'] ) : array(),
				'preparation'   => $preparation,
				'just_booked'   => $order && is_array( $done ) && $done['ref'] === $order['booking_ref'],
				'when'          => $order ? Lab_Bookings::when_label( $order ) : '',
				'portal_url'    => $dashboard && $order && $order['patient_id'] === $user_id ? add_query_arg( 'tab', 'lab-tests', $dashboard ) : '',
				'login_url'     => $login_url ? add_query_arg( 'redirect_to', rawurlencode( self::booking_url( $ref ) ), $login_url ) : '',
				'landing_url'   => Lab_Browse::landing_url(),
				'pay_result'    => $pay_result,
				'pay_error'     => $pay_error,
				'can_pay'       => Lab_Payments::is_available() && ! empty( $to_pay ),
				'pay_amount'    => Lab_Payments::amount_for( $to_pay ),
				'pay_nonce'     => wp_create_nonce( Lab_Payments::NONCE_ACTION ),
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'phone'         => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'icons'         => Lab_Browse::icons(),
				'money'         => array( Lab_Catalog::class, 'money' ),
				// One booking with several labs: every lab's part.
				'parts'         => $order ? array_map(
					function ( $part ) {
						$part_lab           = Labs::find( $part['lab_id'] );
						$part['lab_name']   = $part_lab ? $part_lab['name'] : '';
						$part['lab_place']  = $part_lab ? Labs::place_label( $part_lab ) : '';
						$part['when_label'] = Lab_Bookings::when_label( $part );
						$part['url']        = self::booking_url( $part['booking_ref'] );

						return $part;
					},
					Lab_Orders::for_group( $order['group_ref'] )
				) : array(),
			)
		);
	}
}

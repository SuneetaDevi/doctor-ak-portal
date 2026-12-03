<?php
/**
 * Lab-test checkout (/lab-tests/checkout/) and booking confirmation
 * (/lab-tests/booking/LT-YYYY-NNNNNN/), both shown by the [lab_tests] page.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Lab_Bookings;
use DoctorAKPortal\Includes\Lab_Cart;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Checkout
 *
 * Checkout shows the cart priced by the server, the labs that can take it
 * (one lab per booking), lab visit or home collection, a day and time the
 * lab is open, a phone number and notes. Booking needs an account: a
 * visitor sees their cart with "Log in" / "Create an account", which bring
 * them back here with the cart intact (Lab_Cart).
 *
 * The form posts back to the checkout page itself and is handled on
 * 'template_redirect' (nonce, login, rate limit, re-pricing — see
 * Lab_Bookings::place()). A booking redirects to its confirmation page;
 * a problem re-shows the form with what was entered and the reason.
 * Sending the same form twice goes to the booking it already made.
 *
 * Both pages are personal: never cached, never indexed, and the
 * confirmation only shows to the account that booked (and lab staff).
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
	 * /lab-tests/checkout/.
	 *
	 * @return string
	 */
	public static function checkout_url() {
		$landing = Lab_Browse::landing_url();

		if ( '' === $landing ) {
			return '';
		}

		return self::pretty( $landing ) ? trailingslashit( $landing ) . 'checkout/' : add_query_arg( Lab_Browse::VIEW_QUERY_VAR, 'checkout', $landing );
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
	 * Whether this request is the checkout or a confirmation page.
	 *
	 * @return bool
	 */
	public static function is_private_view() {
		$request = Lab_Browse::request();

		return $request && in_array( $request['type'], array( 'checkout', 'booking' ), true ) && Lab_Tests_Page::is_current_page();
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

		$checkout = self::checkout_url();

		if ( '' === $checkout ) {
			return false;
		}

		wp_enqueue_script( self::CART_SCRIPT, DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-lab-cart.js', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-lab-cart.js' ), true );

		wp_localize_script(
			self::CART_SCRIPT,
			'dakLabCart',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'checkoutUrl' => $checkout,
				'landingUrl'  => Lab_Browse::landing_url(),
				'cookie'      => Lab_Cart::COOKIE,
				'secure'      => is_ssl(),
				'maxTests'    => Lab_Cart::MAX_TESTS,
				'labels'      => array(
					'added'        => __( 'Added to your cart', 'doctor-ak-portal' ),
					'inCart'       => __( 'In cart', 'doctor-ak-portal' ),
					'checkout'     => __( 'Checkout', 'doctor-ak-portal' ),
					'addMore'      => __( 'Add more tests', 'doctor-ak-portal' ),
					'empty'        => __( 'Your cart is empty.', 'doctor-ak-portal' ),
					'loading'      => __( 'Loading…', 'doctor-ak-portal' ),
					'error'        => __( 'Couldn’t load your cart. Please try again.', 'doctor-ak-portal' ),
					'subtotal'     => __( 'Subtotal', 'doctor-ak-portal' ),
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
	 * 'template_redirect': no caching for these pages, the cart tidied
	 * (items that can't be booked any more dropped, lab settled), and the
	 * checkout form handled.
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

		if ( 'checkout' !== Lab_Browse::request()['type'] ) {
			return;
		}

		$cart  = Lab_Cart::current();
		$quote = Lab_Cart::quote( $cart );

		if ( ! Lab_Cart::is_empty( $cart ) && Lab_Cart::encode( $quote['cart'] ) !== Lab_Cart::encode( $cart ) ) {
			Lab_Cart::save( $quote['cart'] );
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['dak_lab_checkout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
			self::process();
		}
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
			'time_window'       => isset( $_POST['time_window'] ) ? sanitize_key( wp_unslash( $_POST['time_window'] ) ) : '',
			'phone'             => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'notes'             => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			'expected_subtotal' => isset( $_POST['expected_subtotal'] ) ? sanitize_text_field( wp_unslash( $_POST['expected_subtotal'] ) ) : '',
			'token'             => isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '',
		);

		self::$state['posted'] = $posted;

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

		$order = Lab_Bookings::place( $user_id, Lab_Cart::current(), $posted );

		if ( is_wp_error( $order ) ) {
			self::$state['error'] = $order->get_error_message();
			return;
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
		Lab_Bookings::notify( $order );

		wp_safe_redirect( self::booking_url( $order['booking_ref'] ) );
		exit;
	}

	/**
	 * 'wp_robots': keeps both pages out of search engines.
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
	 * mini cart. Read-only; holds no patient data.
	 *
	 * @return void
	 */
	public function ajax_summary() {
		$summary                = Lab_Cart::summary( Lab_Cart::quote( Lab_Cart::current() ) );
		$summary['checkoutUrl'] = self::checkout_url();

		wp_send_json_success( $summary );
	}

	/* ---------------------------------------------------------------------
	 * Pages
	 * ------------------------------------------------------------------- */

	/**
	 * Title and description for the two pages.
	 *
	 * @param string $type 'checkout' | 'booking'.
	 * @return array { title, description, canonical }
	 */
	public static function meta( $type ) {
		return 'checkout' === $type
			? array(
				'title'       => __( 'Checkout — Lab Tests', 'doctor-ak-portal' ),
				'description' => __( 'Review your lab tests, choose a lab visit or home sample collection and a time, and confirm your booking.', 'doctor-ak-portal' ),
				'canonical'   => self::checkout_url(),
			)
			: array(
				'title'       => __( 'Your Lab Test Booking', 'doctor-ak-portal' ),
				'description' => __( 'Your lab test booking details.', 'doctor-ak-portal' ),
				'canonical'   => '',
			);
	}

	/**
	 * The checkout page.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function render_checkout( Template_Loader $loader ) {
		$posted = self::$state['posted'];
		$cart   = Lab_Cart::current();

		if ( ! empty( $posted['lab_id'] ) ) {
			$cart['lab'] = (int) $posted['lab_id'];
		}

		$quote = Lab_Cart::quote( $cart );
		$user  = wp_get_current_user();

		// Per lab: what it costs and when it's open (for switching labs on the page).
		$labs = array();

		foreach ( $quote['labs'] as $choice ) {
			$labs[ $choice['lab']['id'] ] = array(
				'id'       => $choice['lab']['id'],
				'name'     => $choice['lab']['name'],
				'place'    => $choice['lab']['place'],
				'logo_url' => $choice['lab']['logo_url'],
				'subtotal' => $choice['subtotal'],
				'home'     => $choice['home'],
				'homeFee'  => (float) $choice['lab']['home_collection_fee'],
				'days'     => Lab_Bookings::days_for_lab( $choice['lab'] ),
			);
		}

		$checkout_url = self::checkout_url();
		$login_url    = Page_Finder::url_for_shortcode( 'doctor_login' );
		$register_url = Page_Finder::url_for_shortcode( 'doctor_register' );
		$saved_phone  = $user->ID ? (string) get_user_meta( $user->ID, 'doctor_ak_phone_number', true ) : '';
		$saved_addr   = $user->ID ? (string) get_user_meta( $user->ID, Lab_Orders::ADDRESS_META_KEY, true ) : '';

		return $loader->get_template(
			'directory/lab-checkout.php',
			array(
				'quote'        => $quote,
				'labs'         => $labs,
				'windows'      => Lab_Orders::time_windows(),
				'guest'        => ! $user->ID,
				'user_name'    => $user->ID ? ( trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name ) : '',
				'user_email'   => $user->ID ? $user->user_email : '',
				'login_url'    => $login_url ? add_query_arg( 'redirect_to', rawurlencode( $checkout_url ), $login_url ) : '',
				'register_url' => $register_url ? add_query_arg( 'redirect_to', rawurlencode( $checkout_url ), $register_url ) : '',
				'landing_url'  => Lab_Browse::landing_url(),
				'checkout_url' => $checkout_url,
				'values'       => array(
					'collection'  => isset( $posted['collection'] ) ? $posted['collection'] : 'lab',
					'address'     => isset( $posted['address'] ) ? $posted['address'] : $saved_addr,
					'date'        => isset( $posted['date'] ) ? $posted['date'] : '',
					'time_window' => isset( $posted['time_window'] ) ? $posted['time_window'] : '',
					'phone'       => isset( $posted['phone'] ) ? $posted['phone'] : $saved_phone,
					'notes'       => isset( $posted['notes'] ) ? $posted['notes'] : '',
				),
				'error'        => self::$state['error'],
				'token'        => wp_generate_password( 20, false ),
				'phone'        => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'icons'        => Lab_Browse::icons(),
				'crumbs'       => Lab_Browse::crumbs_html(
					array(
						array( __( 'Lab tests', 'doctor-ak-portal' ), Lab_Browse::landing_url() ),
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

		return $loader->get_template(
			'directory/lab-booking.php',
			array(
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
				'phone'         => \DoctorAKPortal\Includes\Clinic_Locations::website_contact()['phone'],
				'icons'         => Lab_Browse::icons(),
				'money'         => array( Lab_Catalog::class, 'money' ),
			)
		);
	}
}

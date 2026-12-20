<?php
/**
 * Handles the login form.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Authentication;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Phone;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Whatsapp;
use DoctorAKPortal\Includes\Whatsapp_Codes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Login_Handler
 *
 * Backs the [doctor_login] shortcode. Authenticates via Authentication::login()
 * (a thin wrapper around wp_signon()) and, on success, tells the browser
 * which dashboard page to redirect to based on the user's role.
 */
class Login_Handler {

	/**
	 * Nonce action shared by this handler's AJAX endpoint.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'doctor_ak_login';

	/**
	 * Authentication service.
	 *
	 * @var Authentication
	 */
	private $authentication;

	/**
	 * Sets up collaborators.
	 *
	 * @param Authentication $authentication Authentication service.
	 */
	public function __construct( Authentication $authentication ) {
		$this->authentication = $authentication;
	}

	/**
	 * Enqueues login assets only on pages containing [doctor_login].
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_login_page() ) {
			return;
		}

		wp_enqueue_style(
			'doctor-ak-portal-auth',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-auth.css',
			array(),
			Assets::version( 'assets/css/doctor-ak-auth.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-account',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-account.css',
			array( 'doctor-ak-portal-auth' ),
			Assets::version( 'assets/css/doctor-ak-account.css' )
		);

		wp_enqueue_script(
			'doctor-ak-portal-password-toggle',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-password-toggle.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-password-toggle.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-login',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-login.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-login.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-login',
			'dakLogin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			)
		);

		// "Log in with a WhatsApp code" (only while WhatsApp codes work).
		if ( Whatsapp::can_send( 'login_code' ) ) {
			wp_enqueue_script(
				'doctor-ak-portal-whatsapp-login',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-whatsapp-login.js',
				array( 'doctor-ak-portal-login' ),
				Assets::version( 'assets/js/doctor-ak-whatsapp-login.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-whatsapp-login',
				'dakWhatsappLogin',
				array(
					'wait'         => Whatsapp_Codes::RESEND_WAIT,
					'enterPhone'   => __( 'Enter your WhatsApp number.', 'doctor-ak-portal' ),
					'enterCode'    => __( 'Enter the 6-digit code from WhatsApp.', 'doctor-ak-portal' ),
					'sendLabel'    => __( 'Send code', 'doctor-ak-portal' ),
					'loginLabel'   => __( 'Log in', 'doctor-ak-portal' ),
					'resendIn'     => __( 'Send a new code in %d s', 'doctor-ak-portal' ),
					'resend'       => __( 'Send a new code', 'doctor-ak-portal' ),
					'genericError' => __( 'We couldn’t sign you in just now. Please check your connection and try again.', 'doctor-ak-portal' ),
				)
			);
		}
	}

	/**
	 * The WhatsApp number posted by the code-login form, in E.164 form, or ''.
	 *
	 * @return string
	 */
	private function posted_whatsapp_number() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify the nonce first.
		$combined = Phone::sanitize_from_request(
			isset( $_POST['phone_country_code'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_country_code'] ) ) : '',
			isset( $_POST['phone_number'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_number'] ) ) : ''
		);
		// phpcs:enable

		return is_wp_error( $combined ) ? '' : Whatsapp::normalize( $combined );
	}

	/**
	 * Shared checks for the two code-login endpoints.
	 *
	 * @return void Sends a JSON error and exits when a check fails.
	 */
	private function guard_whatsapp_login() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You are already logged in.', 'doctor-ak-portal' ) ) );
		}

		if ( ! Whatsapp::can_send( 'login_code' ) ) {
			wp_send_json_error( array( 'message' => __( 'WhatsApp codes aren’t available right now. Please sign in with your password.', 'doctor-ak-portal' ) ) );
		}
	}

	/**
	 * AJAX: "Log in with a WhatsApp code", step 1 — sends a code when the
	 * number is a patient's verified number. The reply is the same either
	 * way, so it doesn't reveal whether an account has that number.
	 *
	 * @return void
	 */
	public function handle_whatsapp_send() {
		$this->guard_whatsapp_login();

		$phone = $this->posted_whatsapp_number();

		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Enter your WhatsApp number.', 'doctor-ak-portal' ), 'field' => 'phone_number' ) );
		}

		$throttle = Whatsapp_Codes::throttle( $phone );

		if ( is_wp_error( $throttle ) ) {
			wp_send_json_error( array( 'message' => $throttle->get_error_message() ) );
		}

		$user = Whatsapp_Codes::user_for_login( $phone );

		if ( $user ) {
			// A failed send is logged for the admin; the reply stays the same.
			Whatsapp_Codes::send( Whatsapp_Codes::PURPOSE_LOGIN, $phone, $user->ID );
		}

		wp_send_json_success(
			array(
				'message' => __( 'If this number is verified on a patient account, a 6-digit code is on its way on WhatsApp. It can take a minute and works for 10 minutes.', 'doctor-ak-portal' ),
			)
		);
	}

	/**
	 * AJAX: "Log in with a WhatsApp code", step 2 — checks the code and
	 * signs the patient in.
	 *
	 * @return void
	 */
	public function handle_whatsapp_login() {
		$this->guard_whatsapp_login();

		$phone       = $this->posted_whatsapp_number();
		$code        = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$remember    = ! empty( $_POST['remember'] );
		$redirect_to = isset( $_POST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_to'] ) ) : '';

		$user_id = Whatsapp_Codes::check( Whatsapp_Codes::PURPOSE_LOGIN, $phone, $code );

		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( array( 'message' => $user_id->get_error_message(), 'field' => 'code' ) );
		}

		// Still the same eligible account (not deactivated, number unchanged).
		$user = Whatsapp_Codes::user_for_login( $phone );

		if ( ! $user || (int) $user->ID !== (int) $user_id ) {
			wp_send_json_error( array( 'message' => __( 'That code is wrong or has expired. Check the latest WhatsApp message, or ask for a new code.', 'doctor-ak-portal' ), 'field' => 'code' ) );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );

		/** This action is documented in wp-includes/user.php */
		do_action( 'wp_login', $user->user_login, $user );

		wp_send_json_success(
			array(
				'message'  => __( 'Login successful. Redirecting…', 'doctor-ak-portal' ),
				'redirect' => $this->redirect_url_for_user( $user, $redirect_to ),
			)
		);
	}

	/**
	 * AJAX handler: authenticates the submitted credentials.
	 *
	 * @return void
	 */
	public function handle_login() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You are already logged in.', 'doctor-ak-portal' ) ) );
		}

		$login       = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
		$password    = isset( $_POST['password'] ) ? (string) $_POST['password'] : '';
		$remember    = ! empty( $_POST['remember'] );
		$redirect_to = isset( $_POST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_to'] ) ) : '';

		if ( '' === $login || '' === $password ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your username/email and password.', 'doctor-ak-portal' ) ) );
		}

		$user = $this->authentication->login( $login, $password, $remember );

		if ( is_wp_error( $user ) ) {
			// Pending/rejected doctor accounts get their real reason — the
			// visitor already proved they own these exact credentials, so
			// there's no privacy benefit to hiding it behind a generic
			// message the way we do for a wrong username/password.
			if ( in_array( $user->get_error_code(), array( 'account_pending', 'account_rejected' ), true ) ) {
				wp_send_json_error( array( 'message' => $user->get_error_message() ) );
			}

			// Deliberately generic: doesn't reveal whether the account exists.
			wp_send_json_error( array( 'message' => __( 'Invalid username/email or password.', 'doctor-ak-portal' ) ) );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Login successful. Redirecting…', 'doctor-ak-portal' ),
				'redirect' => $this->redirect_url_for_user( $user, $redirect_to ),
			)
		);
	}

	/**
	 * Determines which page to send a freshly logged-in user to: back to
	 * where they came from (a booking page mid-flow, most notably — see
	 * Booking_Page's 'loginUrl') when the login form carried a same-site
	 * `redirect_to`, otherwise their role's dashboard as before.
	 *
	 * @param \WP_User $user        Authenticated user.
	 * @param string   $redirect_to Requested redirect target, or ''.
	 * @return string Permalink, or an empty string if no matching page was found.
	 */
	private function redirect_url_for_user( \WP_User $user, $redirect_to = '' ) {
		if ( '' !== $redirect_to ) {
			// wp_validate_redirect() only accepts a URL on this same site
			// (same host), falling back to '' otherwise — never trust a
			// visitor-supplied redirect target as-is, however it got here.
			$validated = wp_validate_redirect( $redirect_to, '' );

			if ( '' !== $validated ) {
				return $validated;
			}
		}

		return $this->default_redirect_url_for_user( $user );
	}

	/**
	 * The dashboard page matching a user's role — the fallback when no (or
	 * no valid) `redirect_to` was requested.
	 *
	 * @param \WP_User $user Authenticated user.
	 * @return string Permalink, or an empty string if no matching page was found.
	 */
	private function default_redirect_url_for_user( \WP_User $user ) {
		if ( user_can( $user, 'manage_options' ) ) {
			return Page_Finder::url_for_shortcode( 'admin_dashboard' );
		}

		if ( in_array( Roles::RECEPTIONIST_ROLE, (array) $user->roles, true ) ) {
			// Receptionists share the same [admin_dashboard] page as full
			// Administrators — just with a cut-down, mostly read-only view
			// (see Admin_Dashboard::RECEPTIONIST_ALLOWED_SECTIONS).
			return Page_Finder::url_for_shortcode( 'admin_dashboard' );
		}

		if ( in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ) {
			return Page_Finder::url_for_shortcode( 'doctor_dashboard' );
		}

		if ( in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			return Page_Finder::url_for_shortcode( 'patient_dashboard' );
		}

		if ( in_array( Roles::LAB_ROLE, (array) $user->roles, true ) ) {
			return Page_Finder::url_for_shortcode( 'lab_portal' );
		}

		return '';
	}

	/**
	 * Checks whether the current request is for a page containing the
	 * login shortcode.
	 *
	 * @return bool
	 */
	private function is_login_page() {
		global $post;

		return ( $post instanceof \WP_Post ) && has_shortcode( $post->post_content, 'doctor_login' );
	}
}

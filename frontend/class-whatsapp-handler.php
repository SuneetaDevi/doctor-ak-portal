<?php
/**
 * Patient dashboard: verifying a WhatsApp number.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Whatsapp;
use DoctorAKPortal\Includes\Whatsapp_Codes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Handler
 *
 * Backs the patient Settings tab's "WhatsApp number" card: sends a 6-digit
 * code on WhatsApp to the account's phone number and, when it's typed back,
 * marks that number verified (which unlocks "Log in with a WhatsApp code").
 */
class Whatsapp_Handler {

	const NONCE_ACTION = 'doctor_ak_whatsapp_verify';

	/**
	 * Loads the card's script (called from Patient_Dashboard::enqueue_assets()).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! Whatsapp::can_send( 'login_code' ) ) {
			return;
		}

		wp_enqueue_script(
			'doctor-ak-portal-whatsapp-verify',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-whatsapp-verify.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-whatsapp-verify.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-whatsapp-verify',
			'dakWhatsappVerify',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
				'wait'         => Whatsapp_Codes::RESEND_WAIT,
				'genericError' => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
				'enterCode'    => __( 'Enter the 6-digit code from WhatsApp.', 'doctor-ak-portal' ),
				'resendIn'     => __( 'Send a new code in %d s', 'doctor-ak-portal' ),
				'resend'       => __( 'Send a new code', 'doctor-ak-portal' ),
			)
		);
	}

	/**
	 * The logged-in patient, or a JSON error.
	 *
	 * @return \WP_User
	 */
	private static function patient() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$user = wp_get_current_user();

		if ( ! $user->exists() || ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		return $user;
	}

	/**
	 * AJAX: sends a verification code to the account's phone number.
	 *
	 * @return void
	 */
	public function handle_send() {
		$user  = self::patient();
		$phone = Whatsapp_Codes::phone_for( $user->ID );

		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Add your phone number in your profile first.', 'doctor-ak-portal' ) ) );
		}

		if ( Whatsapp_Codes::is_verified( $user->ID ) ) {
			wp_send_json_success( array( 'message' => __( 'Your WhatsApp number is already verified.', 'doctor-ak-portal' ), 'verified' => true ) );
		}

		$throttle = Whatsapp_Codes::throttle( $phone );

		if ( is_wp_error( $throttle ) ) {
			wp_send_json_error( array( 'message' => $throttle->get_error_message() ) );
		}

		$sent = Whatsapp_Codes::send( Whatsapp_Codes::PURPOSE_VERIFY, $phone, $user->ID );

		if ( is_wp_error( $sent ) ) {
			wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				/* translators: %s: masked phone number. */
				'message' => sprintf( __( 'We sent a 6-digit code to WhatsApp on %s. It works for 10 minutes.', 'doctor-ak-portal' ), Whatsapp::mask( $phone ) ),
			)
		);
	}

	/**
	 * AJAX: checks the code and marks the number verified.
	 *
	 * @return void
	 */
	public function handle_check() {
		$user  = self::patient();
		$phone = Whatsapp_Codes::phone_for( $user->ID );
		$code  = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		$owner = Whatsapp_Codes::check( Whatsapp_Codes::PURPOSE_VERIFY, $phone, $code );

		if ( is_wp_error( $owner ) ) {
			wp_send_json_error( array( 'message' => $owner->get_error_message() ) );
		}

		if ( (int) $owner !== (int) $user->ID ) {
			wp_send_json_error( array( 'message' => __( 'That code is wrong or has expired. Check the latest WhatsApp message, or ask for a new code.', 'doctor-ak-portal' ) ) );
		}

		Whatsapp_Codes::mark_verified( $user->ID, $phone );

		wp_send_json_success(
			array(
				'message'  => __( 'Your WhatsApp number is verified. You can now log in with a WhatsApp code.', 'doctor-ak-portal' ),
				'verified' => true,
			)
		);
	}
}

<?php
/**
 * One-time codes sent on WhatsApp: phone verification and code login.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Codes
 *
 * A 6-digit code, sent with the authentication template, that
 * - verifies a patient's phone number (Settings → WhatsApp number), and
 * - lets a patient with a verified number log in without a password.
 *
 * Codes are kept hashed (never in plain text), expire after CODE_TTL, allow
 * MAX_TRIES guesses, and a new one can be asked for after RESEND_WAIT.
 * Requests are limited per number and per IP address.
 *
 * "Verified" is stored as the verified number itself (user meta
 * META_VERIFIED) and compared with the account's current phone number, so
 * changing the phone anywhere on the site un-verifies it automatically.
 */
class Whatsapp_Codes {

	const PURPOSE_VERIFY = 'verify';
	const PURPOSE_LOGIN  = 'login';

	const META_VERIFIED = 'doctor_ak_whatsapp_verified';
	const META_OPT_OUT  = 'doctor_ak_notify_whatsapp';

	const CODE_TTL     = 600;
	const MAX_TRIES    = 5;
	const RESEND_WAIT  = 60;
	const NUMBER_LIMIT = 5;  // Codes per number per hour.
	const IP_LIMIT     = 15; // Codes per IP address per hour.

	/**
	 * An account's current phone number in E.164 form, or ''.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function phone_for( $user_id ) {
		return Whatsapp::normalize( (string) get_user_meta( (int) $user_id, 'doctor_ak_phone_number', true ) );
	}

	/**
	 * Whether the account's current phone number is verified.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_verified( $user_id ) {
		$phone = self::phone_for( $user_id );

		return '' !== $phone && hash_equals( $phone, (string) get_user_meta( (int) $user_id, self::META_VERIFIED, true ) );
	}

	/**
	 * Marks the account's current phone number verified.
	 *
	 * @param int    $user_id User ID.
	 * @param string $e164    The number the code was sent to.
	 * @return void
	 */
	public static function mark_verified( $user_id, $e164 ) {
		update_user_meta( (int) $user_id, self::META_VERIFIED, $e164 );
	}

	/**
	 * Whether a patient should be offered phone verification: WhatsApp codes
	 * work, they have a phone number and it isn't verified yet.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function needs_verification( $user_id ) {
		return Whatsapp::can_send( 'login_code' ) && '' !== self::phone_for( $user_id ) && ! self::is_verified( $user_id );
	}

	/**
	 * The one patient account that can log in with a code sent to this
	 * number: a patient, not deactivated, whose current phone is this
	 * verified number. When two accounts share a verified number neither
	 * can — they use their passwords.
	 *
	 * @param string $e164 E.164 number.
	 * @return \WP_User|null
	 */
	public static function user_for_login( $e164 ) {
		if ( '' === $e164 ) {
			return null;
		}

		$users = get_users(
			array(
				'role'       => Roles::PATIENT_ROLE,
				'meta_key'   => self::META_VERIFIED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $e164, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 3,
			)
		);

		$matches = array();

		foreach ( $users as $user ) {
			if ( self::is_verified( $user->ID ) && 'yes' !== get_user_meta( $user->ID, 'doctor_ak_account_disabled', true ) ) {
				$matches[] = $user;
			}
		}

		return 1 === count( $matches ) ? $matches[0] : null;
	}

	/**
	 * The visitor's IP address (for rate limits only; never stored).
	 *
	 * @return string
	 */
	private static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Checks and counts a code request for a number: the resend wait and
	 * the hourly limits. Call it before looking the number up, so the reply
	 * is the same whether or not an account has it.
	 *
	 * @param string $e164 E.164 number.
	 * @return true|\WP_Error
	 */
	public static function throttle( $e164 ) {
		$number_key = 'dak_wa_rl_n_' . md5( $e164 );
		$ip_key     = 'dak_wa_rl_ip_' . md5( self::ip() );
		$wait_key   = 'dak_wa_wait_' . md5( $e164 );
		$last       = (int) get_transient( $wait_key );

		if ( $last > 0 && time() - $last < self::RESEND_WAIT ) {
			$seconds = self::RESEND_WAIT - ( time() - $last );

			return new \WP_Error(
				'dak_wa_wait',
				/* translators: %d: seconds. */
				sprintf( _n( 'Please wait %d second before asking for a new code.', 'Please wait %d seconds before asking for a new code.', $seconds, 'doctor-ak-portal' ), $seconds ),
				array( 'wait' => $seconds )
			);
		}

		$number_count = (int) get_transient( $number_key );
		$ip_count     = (int) get_transient( $ip_key );

		if ( $number_count >= self::NUMBER_LIMIT || $ip_count >= self::IP_LIMIT ) {
			return new \WP_Error( 'dak_wa_limit', __( 'Too many codes have been requested. Please try again in an hour, or use your password.', 'doctor-ak-portal' ) );
		}

		set_transient( $number_key, $number_count + 1, HOUR_IN_SECONDS );
		set_transient( $ip_key, $ip_count + 1, HOUR_IN_SECONDS );
		set_transient( $wait_key, time(), self::RESEND_WAIT );

		return true;
	}

	/**
	 * Transient key holding a number's current code.
	 *
	 * @param string $purpose PURPOSE_* constant.
	 * @param string $e164    E.164 number.
	 * @return string
	 */
	private static function key( $purpose, $e164 ) {
		return 'dak_wa_code_' . md5( $purpose . '|' . $e164 );
	}

	/**
	 * A code's hash.
	 *
	 * @param string $purpose PURPOSE_* constant.
	 * @param string $e164    E.164 number.
	 * @param string $code    The code.
	 * @return string
	 */
	private static function hash( $purpose, $e164, $code ) {
		return hash_hmac( 'sha256', $purpose . '|' . $e164 . '|' . $code, wp_salt( 'auth' ) );
	}

	/**
	 * Creates a code and sends it on WhatsApp (straight away, not queued —
	 * someone is waiting for it). Replaces any earlier code for the number.
	 *
	 * @param string $purpose PURPOSE_* constant.
	 * @param string $e164    E.164 number.
	 * @param int    $user_id Account the code is for.
	 * @return true|\WP_Error
	 */
	public static function send( $purpose, $e164, $user_id ) {
		if ( ! Whatsapp::can_send( 'login_code' ) ) {
			return new \WP_Error( 'dak_wa_unavailable', __( 'WhatsApp codes aren’t available right now. Please try again later.', 'doctor-ak-portal' ) );
		}

		$code     = sprintf( '%06d', random_int( 0, 999999 ) );
		$template = Whatsapp::template_name( 'login_code' );
		$result   = Whatsapp::send_template( $e164, $template, array( $code ), $code );

		if ( is_wp_error( $result ) ) {
			Whatsapp_Queue::log( $e164, 'login_code', $template, 'failed', '', $result->get_error_message() );

			return new \WP_Error( 'dak_wa_send', __( 'We couldn’t send the code on WhatsApp. Please check the number and try again in a few minutes.', 'doctor-ak-portal' ) );
		}

		Whatsapp_Queue::log( $e164, 'login_code', $template, 'sent', $result );

		set_transient(
			self::key( $purpose, $e164 ),
			array(
				'hash'    => self::hash( $purpose, $e164, $code ),
				'user_id' => (int) $user_id,
				'expires' => time() + self::CODE_TTL,
				'tries'   => 0,
			),
			self::CODE_TTL
		);

		return true;
	}

	/**
	 * Checks a code. A right code is used up; a wrong one counts as a try.
	 *
	 * @param string $purpose PURPOSE_* constant.
	 * @param string $e164    E.164 number.
	 * @param string $code    What was typed.
	 * @return int|\WP_Error The account ID the code was sent for.
	 */
	public static function check( $purpose, $e164, $code ) {
		$code   = preg_replace( '/\D/', '', (string) $code );
		$key    = self::key( $purpose, $e164 );
		$stored = get_transient( $key );
		$wrong  = new \WP_Error( 'dak_wa_wrong', __( 'That code is wrong or has expired. Check the latest WhatsApp message, or ask for a new code.', 'doctor-ak-portal' ) );

		if ( '' === $e164 || 6 !== strlen( $code ) || ! is_array( $stored ) || (int) $stored['expires'] < time() ) {
			return $wrong;
		}

		if ( ! hash_equals( (string) $stored['hash'], self::hash( $purpose, $e164, $code ) ) ) {
			$stored['tries'] = (int) $stored['tries'] + 1;

			if ( $stored['tries'] >= self::MAX_TRIES ) {
				delete_transient( $key );

				return new \WP_Error( 'dak_wa_tries', __( 'Too many wrong codes. Please ask for a new one.', 'doctor-ak-portal' ) );
			}

			set_transient( $key, $stored, max( 1, (int) $stored['expires'] - time() ) );

			return $wrong;
		}

		delete_transient( $key );

		return (int) $stored['user_id'];
	}

	/**
	 * Whether the patient wants WhatsApp messages (default yes).
	 *
	 * @param int $user_id User ID; 0 for a guest (always yes).
	 * @return bool
	 */
	public static function wants_messages( $user_id ) {
		return Notifications::user_wants( (int) $user_id, 'whatsapp' );
	}
}

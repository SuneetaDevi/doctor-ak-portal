<?php
/**
 * WhatsApp Cloud API: settings, connection and sending.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp
 *
 * Talks to Meta's WhatsApp Cloud API for the clinic's own number. The number
 * stays in the WhatsApp Business app on the clinic's phone ("coexistence"):
 * the site connects to it once through Meta's Embedded Signup popup (see
 * Admin\Whatsapp_Settings), which gives a business token, the number's
 * phone number ID and its WhatsApp Business Account (WABA) ID. For testing,
 * those three can also be typed in by hand (Meta's free test number).
 *
 * The site only sends approved message templates (appointment updates,
 * reminders, lab bookings, login codes — see Whatsapp_Notifications and
 * Whatsapp_Codes). It never reads or stores chats.
 *
 * Secrets can also be set as DOCTOR_AK_WA_APP_SECRET / DOCTOR_AK_WA_TOKEN
 * constants in wp-config.php, which take precedence over the saved options.
 */
class Whatsapp {

	const GRAPH_VERSION = 'v27.0';

	const OPTION_ENABLED         = 'doctor_ak_wa_enabled';
	const OPTION_APP_ID          = 'doctor_ak_wa_app_id';
	const OPTION_APP_SECRET      = 'doctor_ak_wa_app_secret';
	const OPTION_CONFIG_ID       = 'doctor_ak_wa_config_id';
	const OPTION_VERIFY_TOKEN    = 'doctor_ak_wa_verify_token';
	const OPTION_TOKEN           = 'doctor_ak_wa_token';
	const OPTION_PHONE_NUMBER_ID = 'doctor_ak_wa_phone_number_id';
	const OPTION_WABA_ID         = 'doctor_ak_wa_waba_id';
	const OPTION_LANGUAGE        = 'doctor_ak_wa_language';
	const OPTION_TEMPLATES       = 'doctor_ak_wa_templates';
	const OPTION_TOGGLES         = 'doctor_ak_wa_toggles';
	const OPTION_STATUS          = 'doctor_ak_wa_status';

	/** Admin-ajax action Meta's webhooks are sent to (see Whatsapp_Webhook). */
	const WEBHOOK_ACTION = 'doctor_ak_whatsapp_webhook';

	/**
	 * Message types the site sends, with their default template names and
	 * the number of body variables each template must have.
	 *
	 * @return array type => { label, template, params }
	 */
	public static function message_types() {
		return array(
			'booking'     => array(
				'label'    => __( 'Appointment booked', 'doctor-ak-portal' ),
				'template' => 'dak_appointment_booked',
				'params'   => 5,
			),
			'paid'        => array(
				'label'    => __( 'Payment received', 'doctor-ak-portal' ),
				'template' => 'dak_appointment_paid',
				'params'   => 4,
			),
			'rescheduled' => array(
				'label'    => __( 'Appointment rescheduled', 'doctor-ak-portal' ),
				'template' => 'dak_appointment_rescheduled',
				'params'   => 4,
			),
			'cancelled'   => array(
				'label'    => __( 'Appointment cancelled', 'doctor-ak-portal' ),
				'template' => 'dak_appointment_cancelled',
				'params'   => 3,
			),
			'reminder'    => array(
				'label'    => __( 'Day-before reminder', 'doctor-ak-portal' ),
				'template' => 'dak_appointment_reminder',
				'params'   => 4,
			),
			'lab_booking' => array(
				'label'    => __( 'Lab booking confirmed', 'doctor-ak-portal' ),
				'template' => 'dak_lab_booking',
				'params'   => 2,
			),
			'login_code'  => array(
				'label'    => __( 'Verification and login codes', 'doctor-ak-portal' ),
				'template' => 'dak_login_code',
				'params'   => 1,
			),
		);
	}

	/**
	 * A setting: the wp-config.php constant when defined, else the option.
	 *
	 * @param string $option   Option name.
	 * @param string $constant Constant name, or ''.
	 * @return string
	 */
	private static function setting( $option, $constant = '' ) {
		if ( '' !== $constant && defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}

		return trim( (string) get_option( $option, '' ) );
	}

	/** @return string */
	public static function app_id() {
		return self::setting( self::OPTION_APP_ID, 'DOCTOR_AK_WA_APP_ID' );
	}

	/** @return string */
	public static function app_secret() {
		return self::setting( self::OPTION_APP_SECRET, 'DOCTOR_AK_WA_APP_SECRET' );
	}

	/** @return string */
	public static function config_id() {
		return self::setting( self::OPTION_CONFIG_ID, 'DOCTOR_AK_WA_CONFIG_ID' );
	}

	/** @return string */
	public static function token() {
		return self::setting( self::OPTION_TOKEN, 'DOCTOR_AK_WA_TOKEN' );
	}

	/** @return string */
	public static function phone_number_id() {
		return self::setting( self::OPTION_PHONE_NUMBER_ID );
	}

	/** @return string */
	public static function waba_id() {
		return self::setting( self::OPTION_WABA_ID );
	}

	/**
	 * Template language code, as the templates were created in Meta
	 * (e.g. 'en' or 'en_US').
	 *
	 * @return string
	 */
	public static function language() {
		$language = self::setting( self::OPTION_LANGUAGE );

		return '' !== $language ? $language : 'en';
	}

	/**
	 * The token Meta's webhook verification request must echo back —
	 * generated on first use.
	 *
	 * @return string
	 */
	public static function verify_token() {
		$token = (string) get_option( self::OPTION_VERIFY_TOKEN, '' );

		if ( '' === $token ) {
			$token = wp_generate_password( 32, false );
			update_option( self::OPTION_VERIFY_TOKEN, $token, false );
		}

		return $token;
	}

	/** @return string The callback URL to enter in the Meta app's WhatsApp → Configuration. */
	public static function webhook_url() {
		return admin_url( 'admin-ajax.php?action=' . self::WEBHOOK_ACTION );
	}

	/** @return string */
	public static function graph_version() {
		return (string) apply_filters( 'doctor_ak_whatsapp_graph_version', self::GRAPH_VERSION );
	}

	/**
	 * Template name used for a message type.
	 *
	 * @param string $type Key from message_types().
	 * @return string
	 */
	public static function template_name( $type ) {
		$types = self::message_types();
		$saved = get_option( self::OPTION_TEMPLATES, array() );

		if ( is_array( $saved ) && ! empty( $saved[ $type ] ) ) {
			return (string) $saved[ $type ];
		}

		return isset( $types[ $type ] ) ? $types[ $type ]['template'] : '';
	}

	/**
	 * Whether a message type is switched on (default on).
	 *
	 * @param string $type Key from message_types().
	 * @return bool
	 */
	public static function type_enabled( $type ) {
		$toggles = get_option( self::OPTION_TOGGLES, array() );

		return ! is_array( $toggles ) || ! isset( $toggles[ $type ] ) || '1' === (string) $toggles[ $type ];
	}

	/** @return bool A token and phone number ID are saved. */
	public static function is_configured() {
		return '' !== self::token() && '' !== self::phone_number_id();
	}

	/** @return bool Sending is switched on, set up, and Meta hasn't reported the number disconnected. */
	public static function is_active() {
		if ( '1' !== (string) get_option( self::OPTION_ENABLED, '0' ) || ! self::is_configured() ) {
			return false;
		}

		$status = self::status();

		return empty( $status['disconnected'] );
	}

	/**
	 * Whether a message type can be sent right now.
	 *
	 * @param string $type Key from message_types().
	 * @return bool
	 */
	public static function can_send( $type ) {
		return self::is_active() && self::type_enabled( $type ) && '' !== self::template_name( $type );
	}

	/**
	 * The stored connection status.
	 *
	 * @return array { display_number, verified_name, quality, platform, is_on_biz_app, connected_at, checked_at, disconnected, disconnect_reason, disconnected_at, error, token_expires (Unix time; 0 never; -1 unknown) }
	 */
	public static function status() {
		$status = get_option( self::OPTION_STATUS, array() );

		return wp_parse_args(
			is_array( $status ) ? $status : array(),
			array(
				'display_number'    => '',
				'verified_name'     => '',
				'quality'           => '',
				'platform'          => '',
				'is_on_biz_app'     => false,
				'connected_at'      => '',
				'checked_at'        => '',
				'disconnected'      => false,
				'disconnect_reason' => '',
				'disconnected_at'   => '',
				'error'             => '',
				'token_expires'     => -1,
			)
		);
	}

	/**
	 * Whether the access token runs out within a week (or already has).
	 *
	 * @return bool
	 */
	public static function token_expiring() {
		$expires = (int) self::status()['token_expires'];

		return $expires > 0 && $expires < time() + 7 * DAY_IN_SECONDS;
	}

	/**
	 * When the saved token expires, from Meta's debug_token (needs the
	 * App ID and App secret).
	 *
	 * @return int Unix time; 0 = never; -1 = unknown.
	 */
	private static function token_expiry() {
		if ( '' === self::app_id() || '' === self::app_secret() ) {
			return -1;
		}

		$debug = self::graph( 'GET', 'debug_token', null, self::app_id() . '|' . self::app_secret(), array( 'input_token' => self::token() ) );

		if ( is_wp_error( $debug ) || ! isset( $debug['data'] ) || ! is_array( $debug['data'] ) ) {
			return -1;
		}

		if ( isset( $debug['data']['is_valid'] ) && ! $debug['data']['is_valid'] ) {
			return 1; // Already expired or revoked.
		}

		return isset( $debug['data']['expires_at'] ) ? (int) $debug['data']['expires_at'] : -1;
	}

	/**
	 * Hourly job: re-checks the connection once a day (quality, token
	 * expiry, whether Meta still knows the number).
	 *
	 * @return void
	 */
	public static function daily_check() {
		if ( ! self::is_configured() || get_transient( 'doctor_ak_wa_daily_check' ) ) {
			return;
		}

		set_transient( 'doctor_ak_wa_daily_check', 1, DAY_IN_SECONDS );
		self::refresh_status();
	}

	/**
	 * Saves part of the connection status.
	 *
	 * @param array $changes Keys to change.
	 * @return array The new status.
	 */
	private static function update_status( array $changes ) {
		$status = array_merge( self::status(), $changes );
		update_option( self::OPTION_STATUS, $status, false );

		return $status;
	}

	/**
	 * A phone number in E.164 form ('+923001234567'), or '' when it can't
	 * be read as one. Accepts what the site stores ('+92…', a legacy
	 * '0300…', '0092…', '92300…', or '+920300…' with the trunk zero kept).
	 *
	 * @param string $phone Stored or typed number.
	 * @return string
	 */
	public static function normalize( $phone ) {
		$raw = trim( (string) $phone );

		if ( '' === $raw ) {
			return '';
		}

		$digits = preg_replace( '/\D/', '', $raw );

		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$raw    = '+' . $digits;
		}

		if ( '+' !== substr( $raw, 0, 1 ) && ! ( 12 === strlen( $digits ) && 0 === strpos( $digits, '92' ) ) ) {
			$parts  = Phone::split( $raw );
			$digits = $parts['dial_code'] . $parts['number'];
		}

		// Pakistan: "+92 0300…" — drop the trunk zero.
		if ( 13 === strlen( $digits ) && 0 === strpos( $digits, '920' ) ) {
			$digits = '92' . substr( $digits, 3 );
		}

		$length = strlen( $digits );

		return ( $length >= 8 && $length <= 15 ) ? '+' . $digits : '';
	}

	/**
	 * A number for lists and logs with the middle hidden: '+92 300 ***4567'.
	 *
	 * @param string $e164 E.164 number.
	 * @return string
	 */
	public static function mask( $e164 ) {
		$digits = preg_replace( '/\D/', '', (string) $e164 );

		if ( strlen( $digits ) < 8 ) {
			return '';
		}

		return '+' . substr( $digits, 0, 2 ) . ' ' . substr( $digits, 2, 3 ) . ' ***' . substr( $digits, -4 );
	}

	/**
	 * A Graph API call.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after the version, e.g. '123/messages'.
	 * @param array|null $body   JSON body, or null.
	 * @param string     $token  Bearer token; null for the saved one, '' for none.
	 * @param array      $query  Query arguments.
	 * @return array|\WP_Error Decoded response, or an error with data { status, code }.
	 */
	public static function graph( $method, $path, $body = null, $token = null, array $query = array() ) {
		$token = null === $token ? self::token() : (string) $token;
		$url   = 'https://graph.facebook.com/' . self::graph_version() . '/' . ltrim( $path, '/' );

		if ( ! empty( $query ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', $query ), $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		);

		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'dak_wa_http', $response->get_error_message(), array( 'status' => 0, 'code' => 0 ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : array();

		if ( $status < 200 || $status >= 300 || isset( $data['error'] ) ) {
			$error   = isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
			$message = '';

			if ( ! empty( $error['error_user_msg'] ) ) {
				$message = (string) $error['error_user_msg'];
			} elseif ( ! empty( $error['message'] ) ) {
				$message = (string) $error['message'];
			} else {
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'Meta returned HTTP %d.', 'doctor-ak-portal' ), $status );
			}

			if ( ! empty( $error['error_data']['details'] ) ) {
				$message .= ' ' . (string) $error['error_data']['details'];
			}

			return new \WP_Error(
				'dak_wa_api',
				$message,
				array(
					'status' => $status,
					'code'   => isset( $error['code'] ) ? (int) $error['code'] : 0,
				)
			);
		}

		return $data;
	}

	/**
	 * Template variables can't contain new lines, tabs or more than four
	 * spaces in a row.
	 *
	 * @param string $text Value.
	 * @return string
	 */
	public static function clean_param( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );

		return '' !== $text ? mb_substr( $text, 0, 900 ) : '-';
	}

	/**
	 * Sends a template message.
	 *
	 * @param string      $to         E.164 number.
	 * @param string      $template   Template name.
	 * @param string[]    $params     Body variables, in order.
	 * @param string|null $code       For authentication templates: the code for the "Copy code" button.
	 * @param string|null $language   Language code; null for the saved one.
	 * @return string|\WP_Error Meta's message ID.
	 */
	public static function send_template( $to, $template, array $params = array(), $code = null, $language = null ) {
		if ( ! self::is_configured() ) {
			return new \WP_Error( 'dak_wa_not_configured', __( 'WhatsApp isn’t connected yet.', 'doctor-ak-portal' ) );
		}

		$components = array();

		if ( ! empty( $params ) ) {
			$parameters = array();

			foreach ( $params as $param ) {
				$parameters[] = array(
					'type' => 'text',
					'text' => self::clean_param( $param ),
				);
			}

			$components[] = array(
				'type'       => 'body',
				'parameters' => $parameters,
			);
		}

		if ( null !== $code ) {
			$components[] = array(
				'type'       => 'button',
				'sub_type'   => 'url',
				'index'      => '0',
				'parameters' => array(
					array(
						'type' => 'text',
						'text' => (string) $code,
					),
				),
			);
		}

		$payload = array(
			'name'     => (string) $template,
			'language' => array( 'code' => null !== $language ? (string) $language : self::language() ),
		);

		if ( ! empty( $components ) ) {
			$payload['components'] = $components;
		}

		$result = self::graph(
			'POST',
			rawurlencode( self::phone_number_id() ) . '/messages',
			array(
				'messaging_product' => 'whatsapp',
				'recipient_type'    => 'individual',
				'to'                => ltrim( (string) $to, '+' ),
				'type'              => 'template',
				'template'          => $payload,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['messages'][0]['id'] ) ? (string) $result['messages'][0]['id'] : '';
	}

	/**
	 * Finishes Embedded Signup: swaps the popup's one-time code for the
	 * business token, saves the number's IDs, subscribes this app to the
	 * account's webhooks and reads the number's details.
	 *
	 * The number stays registered in the WhatsApp Business app, so it is
	 * not re-registered here. Chat history and contacts are not synced —
	 * the site doesn't need them.
	 *
	 * @param string $code            Code from FB.login().
	 * @param string $phone_number_id From the popup's finish message.
	 * @param string $waba_id         From the popup's finish message.
	 * @return array|\WP_Error { status: array, warning: string }
	 */
	public static function complete_signup( $code, $phone_number_id, $waba_id ) {
		$code            = trim( (string) $code );
		$phone_number_id = preg_replace( '/\D/', '', (string) $phone_number_id );
		$waba_id         = preg_replace( '/\D/', '', (string) $waba_id );

		if ( '' === self::app_id() || '' === self::app_secret() ) {
			return new \WP_Error( 'dak_wa_app', __( 'Save the App ID and App secret first.', 'doctor-ak-portal' ) );
		}

		if ( '' === $code ) {
			return new \WP_Error( 'dak_wa_code', __( 'Meta didn’t return a sign-in code. Please try again.', 'doctor-ak-portal' ) );
		}

		$exchange = self::graph(
			'GET',
			'oauth/access_token',
			null,
			'',
			array(
				'client_id'     => self::app_id(),
				'client_secret' => self::app_secret(),
				'code'          => $code,
			)
		);

		if ( is_wp_error( $exchange ) ) {
			return $exchange;
		}

		$token = isset( $exchange['access_token'] ) ? (string) $exchange['access_token'] : '';

		if ( '' === $token ) {
			return new \WP_Error( 'dak_wa_token', __( 'Meta didn’t return an access token. Please try again.', 'doctor-ak-portal' ) );
		}

		// The popup's message can be missed (closed early, blocked); look the
		// number up from the account instead.
		if ( '' === $phone_number_id && '' !== $waba_id ) {
			$numbers = self::graph( 'GET', $waba_id . '/phone_numbers', null, $token );

			if ( ! is_wp_error( $numbers ) && ! empty( $numbers['data'][0]['id'] ) ) {
				$phone_number_id = preg_replace( '/\D/', '', (string) $numbers['data'][0]['id'] );
			}
		}

		if ( '' === $phone_number_id || '' === $waba_id ) {
			return new \WP_Error( 'dak_wa_ids', __( 'Meta didn’t send the number’s details. Please try again, or enter the Phone number ID and WhatsApp Business Account ID by hand below.', 'doctor-ak-portal' ) );
		}

		update_option( self::OPTION_TOKEN, $token, false );
		update_option( self::OPTION_PHONE_NUMBER_ID, $phone_number_id, false );
		update_option( self::OPTION_WABA_ID, $waba_id, false );

		$warning   = '';
		$subscribe = self::graph( 'POST', $waba_id . '/subscribed_apps', null, $token );

		if ( is_wp_error( $subscribe ) ) {
			/* translators: %s: error from Meta. */
			$warning = sprintf( __( 'Connected, but the webhook subscription failed (%s). Delivery updates and disconnect alerts won’t arrive until it’s fixed — use “Check connection” to retry.', 'doctor-ak-portal' ), $subscribe->get_error_message() );
		}

		self::update_status(
			array(
				'connected_at'      => current_time( 'mysql' ),
				'disconnected'      => false,
				'disconnect_reason' => '',
				'disconnected_at'   => '',
			)
		);

		$status = self::refresh_status();

		return array(
			'status'  => is_wp_error( $status ) ? self::status() : $status,
			'warning' => $warning,
		);
	}

	/**
	 * Re-reads the number's details from Meta (and re-subscribes the app to
	 * the account's webhooks, which is harmless when already subscribed).
	 *
	 * @return array|\WP_Error The new status.
	 */
	public static function refresh_status() {
		if ( ! self::is_configured() ) {
			return new \WP_Error( 'dak_wa_not_configured', __( 'WhatsApp isn’t connected yet.', 'doctor-ak-portal' ) );
		}

		$id      = rawurlencode( self::phone_number_id() );
		$details = self::graph( 'GET', $id, null, null, array( 'fields' => 'display_phone_number,verified_name,quality_rating,platform_type,is_on_biz_app' ) );

		// Older or test numbers may not know the coexistence fields.
		if ( is_wp_error( $details ) ) {
			$details = self::graph( 'GET', $id, null, null, array( 'fields' => 'display_phone_number,verified_name,quality_rating' ) );
		}

		if ( is_wp_error( $details ) ) {
			self::update_status(
				array(
					'checked_at' => current_time( 'mysql' ),
					'error'      => $details->get_error_message(),
				)
			);

			return $details;
		}

		if ( '' !== self::waba_id() ) {
			self::graph( 'POST', rawurlencode( self::waba_id() ) . '/subscribed_apps' );
		}

		return self::update_status(
			array(
				'token_expires'     => self::token_expiry(),
				'display_number'    => isset( $details['display_phone_number'] ) ? (string) $details['display_phone_number'] : '',
				'verified_name'     => isset( $details['verified_name'] ) ? (string) $details['verified_name'] : '',
				'quality'           => isset( $details['quality_rating'] ) ? (string) $details['quality_rating'] : '',
				'platform'          => isset( $details['platform_type'] ) ? (string) $details['platform_type'] : '',
				'is_on_biz_app'     => ! empty( $details['is_on_biz_app'] ),
				'checked_at'        => current_time( 'mysql' ),
				'disconnected'      => false,
				'disconnect_reason' => '',
				'error'             => '',
			)
		);
	}

	/**
	 * Forgets the connection (token and IDs). The Meta side is untouched —
	 * remove the app in WhatsApp Business → Linked devices / Meta Business
	 * settings to disconnect there too.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_PHONE_NUMBER_ID );
		delete_option( self::OPTION_WABA_ID );
		delete_option( self::OPTION_STATUS );
	}

	/**
	 * Meta reported the number disconnected from the API (the phone's
	 * WhatsApp Business app unused for ~14 days, the business removed the
	 * connection, the number changed…). Sending stops, and administrators
	 * get one email and a notice in wp-admin.
	 *
	 * @param string $reason Meta's reason or event name.
	 * @return void
	 */
	public static function mark_disconnected( $reason ) {
		$was_connected = empty( self::status()['disconnected'] );

		self::update_status(
			array(
				'disconnected'      => true,
				'disconnect_reason' => sanitize_text_field( (string) $reason ),
				'disconnected_at'   => current_time( 'mysql' ),
			)
		);

		if ( ! $was_connected ) {
			return;
		}

		$settings_url = admin_url( 'options-general.php?page=doctor-ak-whatsapp-settings' );

		foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ) as $admin ) {
			Email_Template::send(
				$admin->user_email,
				__( 'WhatsApp messages have stopped', 'doctor-ak-portal' ),
				array(
					'eyebrow'     => __( 'WhatsApp disconnected', 'doctor-ak-portal' ),
					'heading'     => __( 'The website can’t send WhatsApp messages right now', 'doctor-ak-portal' ),
					'paragraphs'  => array(
						__( 'Meta says the clinic’s WhatsApp number is no longer connected to the website, so appointment messages and login codes aren’t being sent.', 'doctor-ak-portal' ),
						__( 'This usually happens when the WhatsApp Business app on the clinic phone hasn’t been opened for about 14 days. Open WhatsApp Business on that phone, then connect the number again from the WhatsApp settings page.', 'doctor-ak-portal' ),
					),
					'details'     => array(
						array( __( 'Reason from Meta', 'doctor-ak-portal' ), '' !== (string) $reason ? (string) $reason : __( 'Not given', 'doctor-ak-portal' ) ),
					),
					'button'      => array(
						'label' => __( 'Open WhatsApp settings', 'doctor-ak-portal' ),
						'url'   => $settings_url,
					),
					'footer_note' => __( 'Sent to the site’s administrators.', 'doctor-ak-portal' ),
				)
			);
		}
	}

	/**
	 * Meta reported the number connected again.
	 *
	 * @return void
	 */
	public static function mark_reconnected() {
		self::update_status(
			array(
				'disconnected'      => false,
				'disconnect_reason' => '',
			)
		);
	}

	/**
	 * 'admin_notices': tells administrators when WhatsApp is disconnected.
	 *
	 * @return void
	 */
	public static function render_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) || '1' !== (string) get_option( self::OPTION_ENABLED, '0' ) ) {
			return;
		}

		$status = self::status();

		if ( empty( $status['disconnected'] ) ) {
			if ( self::is_configured() && self::token_expiring() ) {
				printf(
					'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
					esc_html__( 'The WhatsApp access token is about to expire.', 'doctor-ak-portal' ),
					esc_html__( 'Connect the number again, or paste a System User token, so messages don’t stop.', 'doctor-ak-portal' ),
					esc_url( admin_url( 'options-general.php?page=doctor-ak-whatsapp-settings' ) ),
					esc_html__( 'WhatsApp settings', 'doctor-ak-portal' )
				);
			}

			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'WhatsApp messages have stopped.', 'doctor-ak-portal' ),
			esc_html__( 'Open WhatsApp Business on the clinic phone, then connect the number again.', 'doctor-ak-portal' ),
			esc_url( admin_url( 'options-general.php?page=doctor-ak-whatsapp-settings' ) ),
			esc_html__( 'WhatsApp settings', 'doctor-ak-portal' )
		);
	}
}

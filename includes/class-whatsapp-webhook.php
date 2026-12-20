<?php
/**
 * Receives Meta's WhatsApp webhooks.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Webhook
 *
 * Callback URL: admin-ajax.php?action=doctor_ak_whatsapp_webhook (shown on
 * Settings → WhatsApp). Handles:
 * - Meta's GET verification (hub.mode / hub.verify_token / hub.challenge);
 * - POSTed events, accepted only with a valid X-Hub-Signature-256 (HMAC
 *   SHA-256 of the raw body with the app secret):
 *   - message statuses (sent / delivered / read / failed) → the log;
 *   - account_update: the number disconnected (PARTNER_REMOVED,
 *     ACCOUNT_OFFBOARDED…) → sending stops and admins are told; reconnected.
 *
 * Incoming chats, messages sent from the phone (echoes) and history are
 * ignored and not stored.
 */
class Whatsapp_Webhook {

	/**
	 * Admin-ajax callback (logged in or not).
	 *
	 * @return void
	 */
	public static function handle() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		nocache_headers();

		if ( 'POST' === $method ) {
			self::receive( (string) file_get_contents( 'php://input' ), isset( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ) : '' );
		} else {
			self::verify();
		}
	}

	/**
	 * Meta's subscription check. PHP turns "hub.mode" into "hub_mode".
	 *
	 * @return void
	 */
	private static function verify() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Meta's request; checked against the verify token.
		$mode      = isset( $_GET['hub_mode'] ) ? sanitize_text_field( wp_unslash( $_GET['hub_mode'] ) ) : '';
		$token     = isset( $_GET['hub_verify_token'] ) ? sanitize_text_field( wp_unslash( $_GET['hub_verify_token'] ) ) : '';
		$challenge = isset( $_GET['hub_challenge'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', wp_unslash( $_GET['hub_challenge'] ) ) : '';
		// phpcs:enable

		if ( 'subscribe' === $mode && '' !== $token && hash_equals( Whatsapp::verify_token(), $token ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo $challenge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- limited to [A-Za-z0-9_-] above.
			exit;
		}

		status_header( 403 );
		exit;
	}

	/**
	 * A POSTed event.
	 *
	 * @param string $raw       Raw request body.
	 * @param string $signature X-Hub-Signature-256 header.
	 * @return void
	 */
	private static function receive( $raw, $signature ) {
		if ( ! self::signature_ok( $raw, $signature ) ) {
			status_header( 401 );
			exit;
		}

		$payload = json_decode( $raw, true );

		if ( is_array( $payload ) ) {
			self::process( $payload );
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo 'OK';
		exit;
	}

	/**
	 * Whether the body was signed with our app secret.
	 *
	 * @param string $raw       Raw body.
	 * @param string $signature Header value ('sha256=…').
	 * @return bool
	 */
	public static function signature_ok( $raw, $signature ) {
		$secret = Whatsapp::app_secret();

		if ( '' === $secret || 0 !== strpos( $signature, 'sha256=' ) ) {
			return false;
		}

		return hash_equals( hash_hmac( 'sha256', $raw, $secret ), substr( $signature, 7 ) );
	}

	/**
	 * Handles a verified payload.
	 *
	 * @param array $payload Decoded body.
	 * @return void
	 */
	public static function process( array $payload ) {
		if ( ! isset( $payload['entry'] ) || ! is_array( $payload['entry'] ) ) {
			return;
		}

		$our_waba  = Whatsapp::waba_id();
		$our_phone = Whatsapp::phone_number_id();

		foreach ( $payload['entry'] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['changes'] ) || ! is_array( $entry['changes'] ) ) {
				continue;
			}

			// Only our own WhatsApp Business Account.
			if ( '' !== $our_waba && isset( $entry['id'] ) && (string) $entry['id'] !== $our_waba ) {
				continue;
			}

			foreach ( $entry['changes'] as $change ) {
				$field = isset( $change['field'] ) ? (string) $change['field'] : '';
				$value = isset( $change['value'] ) && is_array( $change['value'] ) ? $change['value'] : array();

				if ( 'messages' === $field ) {
					// Only statuses for messages sent from our number.
					if ( '' !== $our_phone && isset( $value['metadata']['phone_number_id'] ) && (string) $value['metadata']['phone_number_id'] !== $our_phone ) {
						continue;
					}

					self::statuses( isset( $value['statuses'] ) && is_array( $value['statuses'] ) ? $value['statuses'] : array() );
				} elseif ( 'account_update' === $field ) {
					self::account_update( $value );
				}
			}
		}
	}

	/**
	 * Delivery updates.
	 *
	 * @param array $statuses value.statuses[].
	 * @return void
	 */
	private static function statuses( array $statuses ) {
		foreach ( $statuses as $status ) {
			if ( ! is_array( $status ) || empty( $status['id'] ) || empty( $status['status'] ) ) {
				continue;
			}

			$error = '';

			if ( ! empty( $status['errors'][0] ) && is_array( $status['errors'][0] ) ) {
				$first = $status['errors'][0];
				$error = trim(
					( isset( $first['code'] ) ? '#' . (int) $first['code'] . ' ' : '' )
					. ( isset( $first['title'] ) ? (string) $first['title'] : '' )
					. ( ! empty( $first['error_data']['details'] ) ? ' — ' . (string) $first['error_data']['details'] : '' )
				);
			}

			Whatsapp_Queue::apply_status( (string) $status['id'], (string) $status['status'], sanitize_text_field( $error ) );
		}
	}

	/**
	 * Account events: disconnection and reconnection.
	 *
	 * @param array $value change.value.
	 * @return void
	 */
	private static function account_update( array $value ) {
		$event = isset( $value['event'] ) ? strtoupper( (string) $value['event'] ) : '';

		if ( in_array( $event, array( 'PARTNER_REMOVED', 'ACCOUNT_OFFBOARDED' ), true ) ) {
			$reason = isset( $value['disconnection_info']['reason'] ) ? (string) $value['disconnection_info']['reason'] : $event;

			Whatsapp::mark_disconnected( $reason );
			return;
		}

		if ( in_array( $event, array( 'ACCOUNT_RECONNECTED', 'PARTNER_ADDED' ), true ) ) {
			Whatsapp::mark_reconnected();
		}
	}
}

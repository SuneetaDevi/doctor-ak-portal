<?php
/**
 * Sends the plugin's emails in the background instead of during the
 * request that triggered them.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Mail_Queue
 *
 * A slow or failing SMTP server used to hold every save that sends a
 * notification (appointment booked/paid/cancelled, patient added, …) for
 * 10–20 seconds, because wp_mail() ran inside the request. Email_Template
 * now hands each message to enqueue(): the rendered message is stored
 * (attachments copied to a private uploads folder, since callers delete
 * their temp files straight away) and a background job sends it — Action
 * Scheduler when available, otherwise a single WP-Cron event that is
 * triggered right away with a non-blocking request.
 *
 * Failures never block anyone: each one is written to the PHP error log
 * and kept in the doctor_ak_mail_failures option (last 50), and the send is
 * retried up to MAX_ATTEMPTS times.
 */
class Mail_Queue {

	const HOOK          = 'doctor_ak_send_queued_mail';
	const OPTION_PREFIX = 'doctor_ak_mail_q_';
	const FAILURES      = 'doctor_ak_mail_failures';
	const MAX_ATTEMPTS  = 3;
	const RETRY_DELAY   = 300; // Seconds before a failed send is retried.

	/**
	 * Whether a cron spawn has been requested for this request already.
	 *
	 * @var bool
	 */
	private static $spawn_requested = false;

	/**
	 * Whether messages should go out right now instead of being queued:
	 * already inside a background job (cron / CLI), or switched off with the
	 * DOCTOR_AK_SYNC_MAIL constant or the 'doctor_ak_queue_emails' filter.
	 *
	 * @return bool
	 */
	public static function send_synchronously() {
		if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}

		if ( defined( 'DOCTOR_AK_SYNC_MAIL' ) && DOCTOR_AK_SYNC_MAIL ) {
			return true;
		}

		return ! apply_filters( 'doctor_ak_queue_emails', true );
	}

	/**
	 * Stores a rendered message and schedules its background send.
	 *
	 * @param string   $to          Recipient.
	 * @param string   $subject     Subject.
	 * @param string   $html        HTML body.
	 * @param string   $text        Plain-text alternative.
	 * @param string[] $headers     Headers.
	 * @param string[] $attachments File paths (copied — the caller may delete its own).
	 * @return bool False when it couldn't be queued (the caller then sends it directly).
	 */
	public static function enqueue( $to, $subject, $html, $text, array $headers, array $attachments = array() ) {
		$id     = str_replace( '-', '', wp_generate_uuid4() );
		$copies = self::copy_attachments( $id, $attachments );

		if ( false === $copies ) {
			return false;
		}

		$payload = array(
			'to'          => $to,
			'subject'     => $subject,
			'html'        => $html,
			'text'        => $text,
			'headers'     => $headers,
			'attachments' => $copies,
			'attempts'    => 0,
			'queued_at'   => time(),
		);

		if ( ! add_option( self::OPTION_PREFIX . $id, $payload, '', 'no' ) ) {
			self::delete_files( $copies );
			return false;
		}

		if ( ! self::schedule( $id, 0 ) ) {
			delete_option( self::OPTION_PREFIX . $id );
			self::delete_files( $copies );
			return false;
		}

		return true;
	}

	/** Background hook for WordPress's own "set your password" email. */
	const NEW_USER_HOOK = 'doctor_ak_send_new_user_notification';

	/**
	 * WordPress's own new-account email (wp_new_user_notification()) also
	 * talks to SMTP inline — send it from the background job instead.
	 *
	 * @param int $user_id New user's ID.
	 * @return void
	 */
	public static function new_user_notification( $user_id ) {
		$user_id = (int) $user_id;

		if ( self::send_synchronously() || ! self::schedule_hook( self::NEW_USER_HOOK, array( $user_id ) ) ) {
			wp_new_user_notification( $user_id, null, 'user' );
		}
	}

	/**
	 * Background job for new_user_notification().
	 *
	 * @param int $user_id New user's ID.
	 * @return void
	 */
	public static function process_new_user_notification( $user_id ) {
		if ( get_userdata( (int) $user_id ) ) {
			wp_new_user_notification( (int) $user_id, null, 'user' );
		}
	}

	/**
	 * Background job: sends one queued message.
	 *
	 * @param string $id Queue item ID.
	 * @return void
	 */
	public static function process( $id ) {
		$id      = preg_replace( '/[^a-f0-9]/', '', (string) $id );
		$payload = '' !== $id ? get_option( self::OPTION_PREFIX . $id ) : false;

		if ( ! is_array( $payload ) ) {
			return;
		}

		$attachments = array_values( array_filter( (array) $payload['attachments'], 'file_exists' ) );
		$sent        = Email_Template::deliver_now( $payload['to'], $payload['subject'], $payload['html'], $payload['text'], (array) $payload['headers'], $attachments );

		if ( $sent ) {
			delete_option( self::OPTION_PREFIX . $id );
			self::delete_files( (array) $payload['attachments'] );
			return;
		}

		$payload['attempts'] = (int) $payload['attempts'] + 1;

		if ( $payload['attempts'] >= self::MAX_ATTEMPTS ) {
			self::record_failure( $payload['to'], $payload['subject'], sprintf( 'Gave up after %d attempts.', $payload['attempts'] ) );
			delete_option( self::OPTION_PREFIX . $id );
			self::delete_files( (array) $payload['attachments'] );
			return;
		}

		update_option( self::OPTION_PREFIX . $id, $payload, 'no' );
		self::schedule( $id, self::RETRY_DELAY * $payload['attempts'] );
	}

	/**
	 * 'wp_mail_failed' listener: logs every failed send (queued or not).
	 *
	 * @param \WP_Error $error Error from wp_mail().
	 * @return void
	 */
	public static function log_failure( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}

		$data    = (array) $error->get_error_data();
		$to      = isset( $data['to'] ) ? implode( ', ', (array) $data['to'] ) : '';
		$subject = isset( $data['subject'] ) ? (string) $data['subject'] : '';

		self::record_failure( $to, $subject, $error->get_error_message() );
	}

	/**
	 * The most recent send failures, newest first.
	 *
	 * @return array[] { time, to, subject, error }
	 */
	public static function recent_failures() {
		$failures = get_option( self::FAILURES, array() );

		return is_array( $failures ) ? $failures : array();
	}

	/**
	 * Adds a failure to the log (error_log + the last 50 in an option).
	 *
	 * @param string $to      Recipient(s).
	 * @param string $subject Subject.
	 * @param string $message What went wrong.
	 * @return void
	 */
	private static function record_failure( $to, $subject, $message ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: failed emails must be visible in the server log.
		error_log( sprintf( '[Doctor AK Portal] Email to %s failed (%s): %s', $to, $subject, $message ) );

		$failures = self::recent_failures();
		array_unshift(
			$failures,
			array(
				'time'    => current_time( 'mysql' ),
				'to'      => $to,
				'subject' => $subject,
				'error'   => $message,
			)
		);

		update_option( self::FAILURES, array_slice( $failures, 0, 50 ), 'no' );
	}

	/**
	 * Schedules the send job.
	 *
	 * @param string $id    Queue item ID.
	 * @param int    $delay Seconds from now.
	 * @return bool
	 */
	private static function schedule( $id, $delay ) {
		return self::schedule_hook( self::HOOK, array( $id ), $delay );
	}

	/**
	 * Schedules a background job: Action Scheduler when available,
	 * otherwise WP-Cron (spawned at the end of this request). Also used by
	 * Whatsapp_Queue.
	 *
	 * @param string $hook  Action hook.
	 * @param array  $args  Arguments.
	 * @param int    $delay Seconds from now.
	 * @return bool
	 */
	public static function schedule_hook( $hook, array $args, $delay = 0 ) {
		if ( function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' ) ) {
			$action_id = $delay > 0
				? as_schedule_single_action( time() + $delay, $hook, $args, 'doctor-ak-portal' )
				: as_enqueue_async_action( $hook, $args, 'doctor-ak-portal' );

			return (bool) $action_id;
		}

		$scheduled = wp_schedule_single_event( time() + $delay, $hook, $args );

		if ( false === $scheduled || is_wp_error( $scheduled ) ) {
			return false;
		}

		// Kick WP-Cron off at the end of this request (non-blocking), so the
		// email goes out within seconds instead of on some later page view.
		if ( 0 === $delay && ! self::$spawn_requested && function_exists( 'spawn_cron' ) ) {
			self::$spawn_requested = true;
			add_action( 'shutdown', array( __CLASS__, 'spawn' ) );
		}

		return true;
	}

	/**
	 * 'shutdown' callback: triggers WP-Cron without waiting for it.
	 *
	 * @return void
	 */
	public static function spawn() {
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
			spawn_cron();
		}
	}

	/**
	 * Copies attachments into a private folder for the background send.
	 *
	 * @param string   $id    Queue item ID.
	 * @param string[] $files File paths.
	 * @return string[]|false Copied paths, or false if a copy failed.
	 */
	private static function copy_attachments( $id, array $files ) {
		$files = array_values( array_filter( $files, 'is_string' ) );

		if ( empty( $files ) ) {
			return array();
		}

		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}

		$dir = trailingslashit( $uploads['basedir'] ) . 'doctor-ak-mail-queue';

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		// Keep the folder private on Apache/LiteSpeed.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// One folder per message, so attachments keep their own file names.
		$dir .= '/' . $id;

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$copies = array();

		foreach ( $files as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}

			$target = $dir . '/' . sanitize_file_name( basename( $file ) );

			if ( ! copy( $file, $target ) ) {
				self::delete_files( $copies );
				return false;
			}

			$copies[] = $target;
		}

		return $copies;
	}

	/**
	 * Deletes queued attachment copies.
	 *
	 * @param string[] $files Paths.
	 * @return void
	 */
	private static function delete_files( array $files ) {
		$dirs = array();

		foreach ( $files as $file ) {
			if ( is_string( $file ) && file_exists( $file ) ) {
				wp_delete_file( $file );
				$dirs[ dirname( $file ) ] = true;
			}
		}

		foreach ( array_keys( $dirs ) as $dir ) {
			if ( 'doctor-ak-mail-queue' === basename( dirname( $dir ) ) && is_dir( $dir ) ) {
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- only removes the now-empty per-message folder.
			}
		}
	}
}

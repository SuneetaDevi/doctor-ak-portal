<?php
/**
 * Sends WhatsApp messages in the background, and keeps a short log.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Queue
 *
 * Same approach as Mail_Queue: the message is stored as an option and a
 * background job sends it, retrying a failed send up to MAX_ATTEMPTS times
 * (only for errors that can pass — a wrong number or template isn't
 * retried).
 *
 * The log (dak_whatsapp_log) keeps only the number, the message type and
 * template, the delivery status and the time — never the message text —
 * and rows older than LOG_DAYS are deleted.
 */
class Whatsapp_Queue {

	const HOOK          = 'doctor_ak_send_queued_whatsapp';
	const OPTION_PREFIX = 'doctor_ak_wa_q_';
	const MAX_ATTEMPTS  = 3;
	const RETRY_DELAY   = 300;
	const LOG_DAYS      = 90;
	const TABLE         = 'dak_whatsapp_log';

	/** Meta error codes worth retrying (throttling, temporary outages). */
	const RETRY_CODES = array( 1, 2, 4, 17, 341, 80007, 130429, 131000, 131016, 131056, 133004 );

	/** @return string */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Queues a template message.
	 *
	 * @param string   $type     Key from Whatsapp::message_types().
	 * @param string   $to       E.164 number.
	 * @param string[] $params   Body variables.
	 * @return bool
	 */
	public static function enqueue( $type, $to, array $params ) {
		$to = Whatsapp::normalize( $to );

		if ( '' === $to || ! Whatsapp::can_send( $type ) ) {
			return false;
		}

		$template = Whatsapp::template_name( $type );
		$log_id   = self::log( $to, $type, $template, 'queued' );
		$id       = str_replace( '-', '', wp_generate_uuid4() );
		$payload  = array(
			'type'      => $type,
			'to'        => $to,
			'template'  => $template,
			'params'    => array_values( array_map( 'strval', $params ) ),
			'log_id'    => $log_id,
			'attempts'  => 0,
			'queued_at' => time(),
		);

		if ( Mail_Queue::send_synchronously() ) {
			self::deliver( $payload, false );
			return true;
		}

		if ( ! add_option( self::OPTION_PREFIX . $id, $payload, '', 'no' ) ) {
			self::deliver( $payload, false );
			return true;
		}

		if ( ! Mail_Queue::schedule_hook( self::HOOK, array( $id ) ) ) {
			delete_option( self::OPTION_PREFIX . $id );
			self::deliver( $payload, false );
		}

		return true;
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

		$result = self::deliver( $payload, true );

		if ( ! is_wp_error( $result ) ) {
			delete_option( self::OPTION_PREFIX . $id );
			return;
		}

		$payload['attempts'] = (int) $payload['attempts'] + 1;

		if ( $payload['attempts'] >= self::MAX_ATTEMPTS || ! self::is_retryable( $result ) ) {
			delete_option( self::OPTION_PREFIX . $id );
			self::update_log( (int) $payload['log_id'], array( 'status' => 'failed', 'error' => $result->get_error_message() ) );
			return;
		}

		update_option( self::OPTION_PREFIX . $id, $payload, 'no' );
		Mail_Queue::schedule_hook( self::HOOK, array( $id ), self::RETRY_DELAY * $payload['attempts'] );
	}

	/**
	 * Sends a payload now.
	 *
	 * @param array $payload   Queue payload.
	 * @param bool  $can_retry Whether the caller retries a failure (the background job); otherwise it's logged as failed now.
	 * @return true|\WP_Error|null Null when a send that won't be retried failed — already logged.
	 */
	private static function deliver( array $payload, $can_retry ) {
		$result = Whatsapp::send_template( $payload['to'], $payload['template'], (array) $payload['params'] );

		if ( is_wp_error( $result ) ) {
			if ( ! $can_retry ) {
				self::update_log( (int) $payload['log_id'], array( 'status' => 'failed', 'error' => $result->get_error_message() ) );
				return null;
			}

			return $result;
		}

		self::update_log(
			(int) $payload['log_id'],
			array(
				'status' => 'sent',
				'wamid'  => (string) $result,
				'error'  => '',
			)
		);

		return true;
	}

	/**
	 * Whether a failed send may work if tried again.
	 *
	 * @param \WP_Error $error Error from Whatsapp::graph().
	 * @return bool
	 */
	private static function is_retryable( \WP_Error $error ) {
		if ( 'dak_wa_http' === $error->get_error_code() ) {
			return true;
		}

		$data = (array) $error->get_error_data();

		if ( isset( $data['status'] ) && (int) $data['status'] >= 500 ) {
			return true;
		}

		return isset( $data['code'] ) && in_array( (int) $data['code'], self::RETRY_CODES, true );
	}

	/**
	 * Adds a log row.
	 *
	 * @param string $to       E.164 number.
	 * @param string $type     Message type.
	 * @param string $template Template name.
	 * @param string $status   'queued', 'sent', 'failed'…
	 * @param string $wamid    Meta's message ID.
	 * @param string $error    Error text.
	 * @return int Row ID (0 if the table isn't there).
	 */
	public static function log( $to, $type, $template, $status, $wamid = '', $error = '' ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table_name(),
			array(
				'wamid'      => substr( (string) $wamid, 0, 128 ),
				'recipient'  => substr( (string) $to, 0, 20 ),
				'type'       => substr( (string) $type, 0, 30 ),
				'template'   => substr( (string) $template, 0, 100 ),
				'status'     => substr( (string) $status, 0, 20 ),
				'error'      => substr( (string) $error, 0, 255 ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Updates a log row.
	 *
	 * @param int   $log_id  Row ID.
	 * @param array $changes Columns: status, wamid, error.
	 * @return void
	 */
	private static function update_log( $log_id, array $changes ) {
		global $wpdb;

		if ( $log_id <= 0 ) {
			return;
		}

		$data = array( 'updated_at' => current_time( 'mysql', true ) );

		foreach ( array( 'status' => 20, 'wamid' => 128, 'error' => 255 ) as $column => $length ) {
			if ( isset( $changes[ $column ] ) ) {
				$data[ $column ] = substr( (string) $changes[ $column ], 0, $length );
			}
		}

		$wpdb->update( self::table_name(), $data, array( 'id' => $log_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * A delivery update from Meta's webhook. Only moves a message forward
	 * (sent → delivered → read); "failed" always wins.
	 *
	 * @param string $wamid  Meta's message ID.
	 * @param string $status 'sent', 'delivered', 'read', 'played' or 'failed'.
	 * @param string $error  Error text for failures.
	 * @return bool Whether a row was changed.
	 */
	public static function apply_status( $wamid, $status, $error = '' ) {
		global $wpdb;

		$rank = array(
			'queued'    => 0,
			'sent'      => 1,
			'delivered' => 2,
			'read'      => 3,
			'played'    => 3,
			'failed'    => 4,
		);

		$status = sanitize_key( (string) $status );

		if ( '' === (string) $wamid || ! isset( $rank[ $status ] ) ) {
			return false;
		}

		$table = self::table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE wamid = %s ORDER BY id DESC LIMIT 1", (string) $wamid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is ours.

		if ( ! $row ) {
			return false;
		}

		$current = isset( $rank[ $row['status'] ] ) ? $rank[ $row['status'] ] : 0;

		if ( $rank[ $status ] <= $current ) {
			return false;
		}

		self::update_log(
			(int) $row['id'],
			array(
				'status' => $status,
				'error'  => 'failed' === $status ? (string) $error : '',
			)
		);

		return true;
	}

	/**
	 * The most recent log rows, newest first.
	 *
	 * @param int $limit Rows.
	 * @return array[]
	 */
	public static function recent( $limit = 50 ) {
		global $wpdb;

		$table = self::table_name();

		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return array();
		}

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is ours.

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Hourly job: deletes log rows older than LOG_DAYS (at most once a day).
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;

		if ( get_transient( 'doctor_ak_wa_log_purged' ) ) {
			return;
		}

		set_transient( 'doctor_ak_wa_log_purged', 1, DAY_IN_SECONDS );

		$table  = self::table_name();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::LOG_DAYS * DAY_IN_SECONDS );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name is ours.
	}
}

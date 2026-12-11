<?php
/**
 * Changes a lab's own staff propose to its details, hours and prices —
 * waiting for an administrator before they go live.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Change_Requests
 *
 * Lab staff edit their lab in the lab portal; nothing changes on the
 * website until an administrator approves it in Dashboard → Labs (the same
 * idea as doctors' profile changes). Each lab has at most one pending
 * request: sending another replaces it.
 *
 * The payload is already validated: { fields: Labs::sanitize_from_request()
 * minus what only admins set (platform share, active), prices: test_id =>
 * { price, original_price, home_sampling, active } }.
 */
class Lab_Change_Requests {

	const TABLE = 'dak_lab_change_requests';

	const STATUS_PENDING    = 'pending';
	const STATUS_APPROVED   = 'approved';
	const STATUS_REJECTED   = 'rejected';
	const STATUS_SUPERSEDED = 'superseded';

	/** Fields only administrators set. */
	const ADMIN_ONLY = array( 'share_percent', 'active' );

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Validates the lab portal's form into a payload.
	 *
	 * @param array $lab    The lab (Labs::find()).
	 * @param array $posted Raw request.
	 * @return array|\WP_Error { fields, prices }.
	 */
	public static function payload_from_request( array $lab, array $posted ) {
		// What only admins set is kept as it is.
		$posted['share_percent'] = $lab['share_percent'];
		$posted['active']        = $lab['active'] ? '1' : '';

		$fields = Labs::sanitize_from_request( $posted );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		foreach ( self::ADMIN_ONLY as $key ) {
			unset( $fields[ $key ] );
		}

		$prices = Labs::sanitize_prices( isset( $posted['prices'] ) ? $posted['prices'] : array() );

		foreach ( $prices as $test_id => $row ) {
			unset( $prices[ $test_id ]['share_percent'] ); // Admin-only, kept on approval.
		}

		return array(
			'fields' => $fields,
			'prices' => $prices,
		);
	}

	/**
	 * Saves a request (replacing the lab's pending one).
	 *
	 * @param int   $lab_id  Lab ID.
	 * @param int   $user_id Staff member sending it.
	 * @param array $payload payload_from_request().
	 * @return int|\WP_Error Request ID.
	 */
	public static function submit( $lab_id, $user_id, array $payload ) {
		global $wpdb;

		if ( ! self::summary( Labs::find( (int) $lab_id ), $payload ) ) {
			return new \WP_Error( 'doctor_ak_lab_change_nothing', __( 'Nothing has changed — there’s nothing to send for approval.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		$wpdb->update( self::table_name(), array( 'status' => self::STATUS_SUPERSEDED, 'reviewed_at' => $now ), array( 'lab_id' => (int) $lab_id, 'status' => self::STATUS_PENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'lab_id'     => (int) $lab_id,
				'user_id'    => (int) $user_id,
				'payload'    => wp_json_encode( $payload ),
				'status'     => self::STATUS_PENDING,
				'created_at' => $now,
			)
		);

		return (int) $wpdb->insert_id ?: new \WP_Error( 'doctor_ak_lab_change_failed', __( 'Your changes could not be sent. Please try again.', 'doctor-ak-portal' ) );
	}

	/**
	 * One request.
	 *
	 * @param int $id Request ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * A lab's pending request, or null.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array|null
	 */
	public static function pending_for_lab( $lab_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE lab_id = %d AND status = %s ORDER BY id DESC LIMIT 1', (int) $lab_id, self::STATUS_PENDING ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * The lab's latest reviewed request (to tell staff what happened), or null.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array|null
	 */
	public static function last_reviewed_for_lab( $lab_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE lab_id = %d AND status IN ( %s, %s ) ORDER BY id DESC LIMIT 1', (int) $lab_id, self::STATUS_APPROVED, self::STATUS_REJECTED ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Every pending request, oldest first.
	 *
	 * @return array
	 */
	public static function all_pending() {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE status = %s ORDER BY id ASC', self::STATUS_PENDING ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * How many requests wait for review (sidebar badge).
	 *
	 * @return int
	 */
	public static function pending_count() {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table_name() . ' WHERE status = %s', self::STATUS_PENDING ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Applies a pending request to the lab.
	 *
	 * @param int $id          Request ID.
	 * @param int $reviewer_id Administrator.
	 * @return true|\WP_Error
	 */
	public static function approve( $id, $reviewer_id ) {
		global $wpdb;

		$request = self::find( $id );

		if ( ! $request || self::STATUS_PENDING !== $request['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_change_gone', __( 'That request has already been handled.', 'doctor-ak-portal' ) );
		}

		$lab = Labs::find( $request['lab_id'] );

		if ( ! $lab ) {
			return new \WP_Error( 'doctor_ak_lab_not_found', __( 'That lab could not be found.', 'doctor-ak-portal' ) );
		}

		$fields = array_diff_key( (array) $request['payload']['fields'], array_flip( self::ADMIN_ONLY ) );

		Labs::update( $lab['id'], $fields );
		Labs::apply_price_changes( $lab['id'], (array) $request['payload']['prices'] );
		Lab_Catalog::changed();

		$wpdb->update( self::table_name(), array( 'status' => self::STATUS_APPROVED, 'reviewed_at' => current_time( 'mysql' ), 'reviewed_by' => (int) $reviewer_id ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		self::tell_staff( $lab, __( 'Your changes to the lab’s details, hours and prices were approved and are now live.', 'doctor-ak-portal' ) );

		return true;
	}

	/**
	 * Rejects a pending request.
	 *
	 * @param int    $id          Request ID.
	 * @param int    $reviewer_id Administrator.
	 * @param string $note        Why (shown to the lab).
	 * @return true|\WP_Error
	 */
	public static function reject( $id, $reviewer_id, $note ) {
		global $wpdb;

		$request = self::find( $id );

		if ( ! $request || self::STATUS_PENDING !== $request['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_change_gone', __( 'That request has already been handled.', 'doctor-ak-portal' ) );
		}

		$note = mb_substr( trim( sanitize_textarea_field( (string) $note ) ), 0, 500 );

		$wpdb->update( self::table_name(), array( 'status' => self::STATUS_REJECTED, 'admin_note' => $note, 'reviewed_at' => current_time( 'mysql' ), 'reviewed_by' => (int) $reviewer_id ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$lab = Labs::find( $request['lab_id'] );

		if ( $lab ) {
			self::tell_staff(
				$lab,
				'' !== $note
					/* translators: %s: the administrator's note. */
					? sprintf( __( 'Your changes to the lab were not approved: %s', 'doctor-ak-portal' ), $note )
					: __( 'Your changes to the lab were not approved. Please contact us for details.', 'doctor-ak-portal' )
			);
		}

		return true;
	}

	/**
	 * In-app notification to every staff login of a lab.
	 *
	 * @param array  $lab     Lab.
	 * @param string $message Message.
	 * @return void
	 */
	private static function tell_staff( array $lab, $message ) {
		foreach ( Lab_Staff::active_ids_for_lab( $lab['id'] ) as $user_id ) {
			Notification_Center::record_for( $user_id, Notification_Center::TYPE_LAB, $message, 0 );
		}
	}

	/**
	 * What a request would change, in words — for the admin's review and
	 * the lab's own "waiting for approval" note. Empty when nothing changes.
	 *
	 * @param array|null $lab     The lab now (Labs::find()).
	 * @param array      $payload { fields, prices }.
	 * @return string[] Lines.
	 */
	public static function summary( $lab, array $payload ) {
		if ( ! $lab ) {
			return array();
		}

		$lines  = array();
		$fields = isset( $payload['fields'] ) ? (array) $payload['fields'] : array();
		$labels = array(
			'name'                => __( 'Name', 'doctor-ak-portal' ),
			'phone'               => __( 'Phone', 'doctor-ak-portal' ),
			'address'             => __( 'Address', 'doctor-ak-portal' ),
			'city'                => __( 'City', 'doctor-ak-portal' ),
			'area'                => __( 'Area', 'doctor-ak-portal' ),
			'areas'               => __( 'Areas served', 'doctor-ak-portal' ),
			'home_collection_fee' => __( 'Home collection fee', 'doctor-ak-portal' ),
			'blocked_dates'       => __( 'Closed dates', 'doctor-ak-portal' ),
			'slot_minutes'        => __( 'Slot length (minutes)', 'doctor-ak-portal' ),
		);
		$now    = array(
			'name'                => $lab['name'],
			'phone'               => $lab['phone'],
			'address'             => $lab['address'],
			'city'                => $lab['city'],
			'area'                => $lab['area'],
			'areas'               => implode( ', ', $lab['areas'] ),
			'home_collection_fee' => (string) (float) $lab['home_collection_fee'],
			'blocked_dates'       => implode( ',', $lab['blocked_dates'] ),
			'slot_minutes'        => (string) $lab['slot_minutes'],
		);

		foreach ( $labels as $key => $label ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}

			$new = 'home_collection_fee' === $key ? (string) (float) $fields[ $key ] : (string) $fields[ $key ];

			if ( $new !== $now[ $key ] ) {
				$lines[] = sprintf( '%1$s: %2$s → %3$s', $label, '' !== $now[ $key ] ? $now[ $key ] : '—', '' !== $new ? $new : '—' );
			}
		}

		if ( array_key_exists( 'home_collection', $fields ) && (bool) $fields['home_collection'] !== (bool) $lab['home_collection'] ) {
			$lines[] = $fields['home_collection'] ? __( 'Starts home sample collection', 'doctor-ak-portal' ) : __( 'Stops home sample collection', 'doctor-ak-portal' );
		}

		if ( array_key_exists( 'latitude', $fields ) && ( null === $fields['latitude'] ? null !== $lab['latitude'] : abs( (float) $fields['latitude'] - (float) $lab['latitude'] ) > 0.000001 || abs( (float) $fields['longitude'] - (float) $lab['longitude'] ) > 0.000001 ) ) {
			$lines[] = __( 'Map point moved', 'doctor-ak-portal' );
		}

		foreach ( array( 'visit_hours' => array( Lab_Hours::VISIT, __( 'Walk-in hours', 'doctor-ak-portal' ) ), 'home_hours' => array( Lab_Hours::HOME, __( 'Home-collection hours', 'doctor-ak-portal' ) ) ) as $key => $info ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}

			$new_lines = Lab_Hours::summary_lines( (array) Lab_Hours::decode( $fields[ $key ] ) );
			$old_lines = Lab_Hours::summary_lines( (array) $lab[ $key ] );

			if ( $new_lines !== $old_lines ) {
				$lines[] = sprintf( '%1$s: %2$s → %3$s', $info[1], $old_lines ? implode( '; ', $old_lines ) : __( 'none', 'doctor-ak-portal' ), $new_lines ? implode( '; ', $new_lines ) : __( 'none', 'doctor-ak-portal' ) );
			}
		}

		// Prices.
		$current = Labs::price_rows_for_lab( $lab['id'] );
		$prices  = isset( $payload['prices'] ) ? (array) $payload['prices'] : array();
		$names   = array();

		foreach ( Lab_Tests::find_many( array_merge( array_keys( $current ), array_keys( $prices ) ) ) as $test ) {
			$names[ $test['id'] ] = $test['name'];
		}

		$name = function ( $id ) use ( $names ) {
			return isset( $names[ $id ] ) ? $names[ $id ] : '#' . $id;
		};

		foreach ( $prices as $test_id => $row ) {
			if ( ! isset( $current[ $test_id ] ) ) {
				/* translators: 1: test name, 2: price. */
				$lines[] = sprintf( __( 'Adds %1$s at %2$s', 'doctor-ak-portal' ), $name( $test_id ), Lab_Catalog::money( $row['price'] ) );
				continue;
			}

			$old = $current[ $test_id ];

			if ( abs( (float) $old['price'] - (float) $row['price'] ) > 0.001 ) {
				/* translators: 1: test name, 2: old price, 3: new price. */
				$lines[] = sprintf( __( '%1$s: %2$s → %3$s', 'doctor-ak-portal' ), $name( $test_id ), Lab_Catalog::money( $old['price'] ), Lab_Catalog::money( $row['price'] ) );
			}

			if ( abs( (float) $old['original_price'] - (float) $row['original_price'] ) > 0.001 ) {
				/* translators: 1: test name, 2: old "was" price, 3: new "was" price. */
				$lines[] = sprintf( __( '%1$s “was” price: %2$s → %3$s', 'doctor-ak-portal' ), $name( $test_id ), $old['original_price'] > 0 ? Lab_Catalog::money( $old['original_price'] ) : '—', $row['original_price'] > 0 ? Lab_Catalog::money( $row['original_price'] ) : '—' );
			}

			if ( (bool) $old['active'] !== (bool) $row['active'] ) {
				/* translators: %s: test name. */
				$lines[] = sprintf( $row['active'] ? __( '%s switched on', 'doctor-ak-portal' ) : __( '%s switched off', 'doctor-ak-portal' ), $name( $test_id ) );
			}

			if ( (bool) $old['home_sampling'] !== (bool) $row['home_sampling'] ) {
				/* translators: %s: test name. */
				$lines[] = sprintf( $row['home_sampling'] ? __( '%s: home sampling on', 'doctor-ak-portal' ) : __( '%s: home sampling off', 'doctor-ak-portal' ), $name( $test_id ) );
			}
		}

		foreach ( array_diff( array_keys( $current ), array_keys( $prices ) ) as $test_id ) {
			/* translators: %s: test name. */
			$lines[] = sprintf( __( 'Removes %s', 'doctor-ak-portal' ), $name( $test_id ) );
		}

		return $lines;
	}

	/**
	 * Casts a raw row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$payload = json_decode( (string) $row['payload'], true );

		return array(
			'id'          => (int) $row['id'],
			'lab_id'      => (int) $row['lab_id'],
			'user_id'     => (int) $row['user_id'],
			'payload'     => is_array( $payload ) ? $payload : array( 'fields' => array(), 'prices' => array() ),
			'status'      => (string) $row['status'],
			'admin_note'  => isset( $row['admin_note'] ) ? (string) $row['admin_note'] : '',
			'created_at'  => (string) $row['created_at'],
			'reviewed_at' => isset( $row['reviewed_at'] ) ? (string) $row['reviewed_at'] : '',
		);
	}
}

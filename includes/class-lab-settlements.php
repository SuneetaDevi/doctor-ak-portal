<?php
/**
 * Lab settlement records — one row per lab per settled period, capturing
 * the Lab_Ledger totals at the time and letting an admin record that the
 * payment to the lab (or from the lab) actually happened.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Settlements
 *
 * Works like the doctors' Settlement_Manager: a record-keeping action only
 * (no gateway payout). Creating a settlement locks the period's unsettled
 * Lab_Ledger rows to it straight away, so they stop counting toward the
 * lab's outstanding balance and can't be settled twice; the admin then
 * marks it Paid (we paid the lab) or Received (the lab paid us).
 */
class Lab_Settlements {

	/**
	 * Base table name (without the WordPress table prefix).
	 *
	 * @var string
	 */
	const TABLE = 'dak_lab_settlements';

	const DIRECTION_PAYABLE_TO_LAB     = 'payable_to_lab';
	const DIRECTION_RECEIVABLE_FROM_LAB = 'receivable_from_lab';
	const DIRECTION_SETTLED            = 'settled';

	const STATUS_PENDING  = 'pending';
	const STATUS_PAID     = 'paid';
	const STATUS_RECEIVED = 'received';

	/**
	 * Returns the fully prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates a settlement for a lab's unsettled ledger rows in a period,
	 * and locks those rows to it.
	 *
	 * @param int    $lab_id       Lab ID.
	 * @param string $period_start 'Y-m-d'.
	 * @param string $period_end   'Y-m-d'.
	 * @param string $notes        Optional admin note.
	 * @param int    $admin_id     User creating it.
	 * @return int|\WP_Error New settlement ID.
	 */
	public static function create( $lab_id, $period_start, $period_end, $notes = '', $admin_id = 0 ) {
		global $wpdb;

		$ids = Lab_Ledger::unsettled_ids_for_lab( $lab_id, $period_start, $period_end );

		if ( empty( $ids ) ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_nothing', __( 'This lab has no outstanding, unsettled bookings in that period.', 'doctor-ak-portal' ) );
		}

		$filters = array(
			'lab_id'    => (int) $lab_id,
			'date_from' => $period_start,
			'date_to'   => $period_end,
		);
		$all     = Lab_Ledger::balances( $filters );
		$figures = isset( $all[ (int) $lab_id ] ) ? $all[ (int) $lab_id ] : array( 'gross' => 0, 'platform_share' => 0, 'lab_share' => 0, 'held_by_platform' => 0, 'held_by_lab' => 0, 'balance' => 0 );
		$balance = (float) $figures['balance'];

		if ( $balance > 0.0 ) {
			$direction = self::DIRECTION_PAYABLE_TO_LAB;
		} elseif ( $balance < 0.0 ) {
			$direction = self::DIRECTION_RECEIVABLE_FROM_LAB;
		} else {
			$direction = self::DIRECTION_SETTLED;
		}

		$now = current_time( 'mysql' );

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'lab_id'           => (int) $lab_id,
				'period_start'     => $period_start,
				'period_end'       => $period_end,
				'gross'            => number_format( (float) $figures['gross'], 2, '.', '' ),
				'platform_share'   => number_format( (float) $figures['platform_share'], 2, '.', '' ),
				'lab_share'        => number_format( (float) $figures['lab_share'], 2, '.', '' ),
				'held_by_platform' => number_format( (float) $figures['held_by_platform'], 2, '.', '' ),
				'held_by_lab'      => number_format( (float) $figures['held_by_lab'], 2, '.', '' ),
				'closing_balance'  => number_format( $balance, 2, '.', '' ),
				'direction'        => $direction,
				'status'           => self::STATUS_PENDING,
				'settled_amount'   => '0.00',
				'notes'            => sanitize_textarea_field( $notes ),
				'created_by'       => (int) $admin_id,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_not_created', __( 'The settlement could not be created. Please try again.', 'doctor-ak-portal' ) );
		}

		$settlement_id = (int) $wpdb->insert_id;

		Lab_Ledger::mark_settled( $ids, $settlement_id );

		return $settlement_id;
	}

	/**
	 * Marks a settlement Paid (we paid the lab).
	 *
	 * @param int $settlement_id Settlement ID.
	 * @param int $admin_id      User marking it.
	 * @return true|\WP_Error
	 */
	public static function mark_paid( $settlement_id, $admin_id ) {
		return self::resolve( $settlement_id, $admin_id, self::STATUS_PAID, array( self::DIRECTION_PAYABLE_TO_LAB, self::DIRECTION_SETTLED ) );
	}

	/**
	 * Marks a settlement Received (the lab paid us).
	 *
	 * @param int $settlement_id Settlement ID.
	 * @param int $admin_id      User marking it.
	 * @return true|\WP_Error
	 */
	public static function mark_received( $settlement_id, $admin_id ) {
		return self::resolve( $settlement_id, $admin_id, self::STATUS_RECEIVED, array( self::DIRECTION_RECEIVABLE_FROM_LAB, self::DIRECTION_SETTLED ) );
	}

	/**
	 * Shared implementation for mark_paid()/mark_received(). Only a pending
	 * settlement changes, so two clicks at once can't both go through.
	 *
	 * @param int    $settlement_id      Settlement ID.
	 * @param int    $admin_id           User marking it.
	 * @param string $status             self::STATUS_PAID or self::STATUS_RECEIVED.
	 * @param array  $allowed_directions Directions this status is valid for.
	 * @return true|\WP_Error
	 */
	private static function resolve( $settlement_id, $admin_id, $status, array $allowed_directions ) {
		global $wpdb;

		$settlement = self::find( $settlement_id );

		if ( ! $settlement ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_not_found', __( 'That settlement could not be found.', 'doctor-ak-portal' ) );
		}

		if ( self::STATUS_PENDING !== $settlement['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_not_pending', __( 'That settlement has already been resolved.', 'doctor-ak-portal' ) );
		}

		if ( ! in_array( $settlement['direction'], $allowed_directions, true ) ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_wrong_direction', __( 'This settlement direction does not match that action.', 'doctor-ak-portal' ) );
		}

		$now     = current_time( 'mysql' );
		$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . self::table_name() . ' SET status = %s, settled_amount = %s, settled_at = %s, settled_by = %d, updated_at = %s WHERE id = %d AND status = %s', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				$status,
				number_format( abs( $settlement['closing_balance'] ), 2, '.', '' ),
				$now,
				(int) $admin_id,
				$now,
				(int) $settlement_id,
				self::STATUS_PENDING
			)
		);

		if ( ! $updated ) {
			return new \WP_Error( 'doctor_ak_lab_settlement_not_updated', __( 'The settlement could not be updated. Please refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		return true;
	}

	/**
	 * One settlement.
	 *
	 * @param int $settlement_id Settlement ID.
	 * @return array|null
	 */
	public static function find( $settlement_id ) {
		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $settlement_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			ARRAY_A
		);

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Settlements, newest first — one lab's, or every lab's.
	 *
	 * @param int $lab_id Lab ID, or 0 for all.
	 * @return array
	 */
	public static function all( $lab_id = 0 ) {
		global $wpdb;

		$sql = $lab_id > 0
			? $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE lab_id = %d ORDER BY period_end DESC, id DESC LIMIT 500', (int) $lab_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			: 'SELECT * FROM ' . self::table_name() . ' ORDER BY period_end DESC, id DESC LIMIT 500';

		return array_map( array( __CLASS__, 'decode' ), (array) $wpdb->get_results( $sql, ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared above or a literal.
	}

	/**
	 * Casts a raw row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		return array(
			'id'               => (int) $row['id'],
			'lab_id'           => (int) $row['lab_id'],
			'period_start'     => (string) $row['period_start'],
			'period_end'       => (string) $row['period_end'],
			'gross'            => (float) $row['gross'],
			'platform_share'   => (float) $row['platform_share'],
			'lab_share'        => (float) $row['lab_share'],
			'held_by_platform' => (float) $row['held_by_platform'],
			'held_by_lab'      => (float) $row['held_by_lab'],
			'closing_balance'  => (float) $row['closing_balance'],
			'direction'        => (string) $row['direction'],
			'status'           => (string) $row['status'],
			'settled_amount'   => (float) $row['settled_amount'],
			'settled_at'       => $row['settled_at'] ? (string) $row['settled_at'] : '',
			'settled_by'       => (int) $row['settled_by'],
			'notes'            => (string) $row['notes'],
			'created_at'       => (string) $row['created_at'],
		);
	}
}

<?php
/**
 * Lab revenue ledger — the lab side of Billing. One row when a lab booking
 * is paid, one more (the same figures, negative) if that payment is
 * refunded, so Billing can show what each lab is owed or owes and settle it.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Ledger
 *
 * The figures are the booking's own, snapshotted when it was booked:
 * gross = the booking's total, platform_share = Lab_Orders' share_amount,
 * lab_share = the rest (the home-collection fee included).
 *
 * Who holds the money decides the direction of the balance:
 * - collected by the platform (paid online, or paid at our desk when Lab
 *   Tests staff booked it): the platform owes the lab its lab_share;
 * - collected by the lab (cash at collection): the lab owes the platform
 *   its platform_share.
 *
 * `balance` stores that per row: positive = payable to the lab, negative =
 * receivable from the lab. A lab's outstanding balance is the sum over its
 * rows not yet in a settlement (settlement_id = 0) — the same model as the
 * doctors' Revenue_Ledger / Settlement_Manager.
 */
class Lab_Ledger {

	/**
	 * Base table name (without the WordPress table prefix).
	 *
	 * @var string
	 */
	const TABLE = 'dak_lab_ledger';

	const ENTRY_PAYMENT = 'payment';
	const ENTRY_REFUND  = 'refund';

	const BY_PLATFORM = 'platform';
	const BY_LAB      = 'lab';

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
	 * Who holds a paid booking's money.
	 *
	 * Paid online: the platform (the gateway pays us). Marked "Already paid"
	 * when Lab Tests staff booked it: the platform (taken at our desk — it's
	 * the only case where the payment time is the booking time). Anything
	 * else marked paid (cash at collection, by the lab or by staff): the lab.
	 *
	 * @param array $order Decoded order (Lab_Orders::find()).
	 * @return string self::BY_PLATFORM or self::BY_LAB.
	 */
	public static function collected_by( array $order ) {
		if ( Lab_Orders::METHOD_ONLINE === $order['payment_method'] ) {
			return self::BY_PLATFORM;
		}

		if ( Lab_Group_Bookings::SOURCE_STAFF === $order['source'] && '' !== $order['paid_at'] && $order['paid_at'] === $order['booked_at'] ) {
			return self::BY_PLATFORM;
		}

		return self::BY_LAB;
	}

	/**
	 * Hook: a lab booking became paid (doctor_ak_lab_order_paid).
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function on_paid( $order_id ) {
		self::post_payment( (int) $order_id );
	}

	/**
	 * Hook: a lab booking's payment was refunded (doctor_ak_lab_order_refunded).
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function on_refunded( $order_id ) {
		self::post_refund( (int) $order_id );
	}

	/**
	 * Records a booking's payment. Safe to call twice: the table's unique
	 * key (order_id, entry_type) keeps one payment row per booking.
	 *
	 * @param int  $order_id     Order ID.
	 * @param bool $allow_refund Also post a booking that has since been refunded (backfill only).
	 * @return bool Whether a row was added.
	 */
	public static function post_payment( $order_id, $allow_refund = false ) {
		$order = Lab_Orders::find( $order_id );

		if ( ! $order || $order['lab_id'] <= 0 || $order['total'] <= 0 ) {
			return false;
		}

		$statuses = $allow_refund ? array( Lab_Orders::PAYMENT_PAID, Lab_Orders::PAYMENT_REFUNDED ) : array( Lab_Orders::PAYMENT_PAID );

		if ( ! in_array( $order['payment_status'], $statuses, true ) ) {
			return false;
		}

		$by       = self::collected_by( $order );
		$platform = min( $order['share_amount'], $order['total'] );
		$lab      = $order['total'] - $platform;

		return self::insert(
			array(
				'order_id'       => $order['id'],
				'lab_id'         => $order['lab_id'],
				'entry_type'     => self::ENTRY_PAYMENT,
				'collected_by'   => $by,
				'gross'          => $order['total'],
				'platform_share' => $platform,
				'lab_share'      => $lab,
				'balance'        => self::BY_PLATFORM === $by ? $lab : -$platform,
				'txn_date'       => '' !== $order['paid_at'] ? $order['paid_at'] : current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Reverses a booking's payment row (the whole booking — a lab refund is
	 * always the booking's full total). Nothing to reverse: nothing happens.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $date     When it was refunded ('Y-m-d H:i:s'), default now.
	 * @return bool Whether a row was added.
	 */
	public static function post_refund( $order_id, $date = '' ) {
		global $wpdb;

		$payment = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE order_id = %d AND entry_type = %s', (int) $order_id, self::ENTRY_PAYMENT ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			ARRAY_A
		);

		if ( ! $payment ) {
			return false;
		}

		return self::insert(
			array(
				'order_id'       => (int) $payment['order_id'],
				'lab_id'         => (int) $payment['lab_id'],
				'entry_type'     => self::ENTRY_REFUND,
				'collected_by'   => $payment['collected_by'],
				'gross'          => -(float) $payment['gross'],
				'platform_share' => -(float) $payment['platform_share'],
				'lab_share'      => -(float) $payment['lab_share'],
				'balance'        => -(float) $payment['balance'],
				'txn_date'       => '' !== $date ? $date : current_time( 'mysql' ),
			)
		);
	}

	/**
	 * INSERT IGNORE one row (the unique key makes a repeat a no-op).
	 *
	 * @param array $row Column => value.
	 * @return bool Whether a row was added.
	 */
	private static function insert( array $row ) {
		global $wpdb;

		$added = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table_name() . ' (order_id, lab_id, entry_type, collected_by, gross, platform_share, lab_share, balance, txn_date, settlement_id, created_at) VALUES (%d, %d, %s, %s, %s, %s, %s, %s, %s, 0, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				(int) $row['order_id'],
				(int) $row['lab_id'],
				$row['entry_type'],
				$row['collected_by'],
				self::money( $row['gross'] ),
				self::money( $row['platform_share'] ),
				self::money( $row['lab_share'] ),
				self::money( $row['balance'] ),
				$row['txn_date'],
				current_time( 'mysql' )
			)
		);

		return (bool) $added;
	}

	/**
	 * A DECIMAL(12,2) value.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function money( $amount ) {
		return number_format( round( (float) $amount, 2 ), 2, '.', '' );
	}

	/**
	 * WHERE clause + params for the shared filters.
	 *
	 * @param array $filters { @type int lab_id, @type string date_from, @type string date_to }.
	 * @param bool  $unsettled_only Only rows not yet in a settlement.
	 * @return array [ string $where_sql, array $params ].
	 */
	private static function where( array $filters, $unsettled_only = false ) {
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['lab_id'] ) ) {
			$where[]  = 'lab_id = %d';
			$params[] = (int) $filters['lab_id'];
		}

		if ( ! empty( $filters['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'] ) ) {
			$where[]  = 'txn_date >= %s';
			$params[] = $filters['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $filters['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'] ) ) {
			$where[]  = 'txn_date <= %s';
			$params[] = $filters['date_to'] . ' 23:59:59';
		}

		if ( $unsettled_only ) {
			$where[] = 'settlement_id = 0';
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Runs a SELECT built from where() (prepared only when it has params).
	 *
	 * @param string $sql    SQL with %d/%s placeholders.
	 * @param array  $params Params.
	 * @return array Rows.
	 */
	private static function select( $sql, array $params ) {
		global $wpdb;

		$sql = $params ? $wpdb->prepare( $sql, $params ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from placeholders only.

		return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- see above.
	}

	/**
	 * Outstanding (unsettled) balance per lab, for Billing's Labs table.
	 *
	 * @param array $filters See where().
	 * @return array lab_id => {
	 *     @type int   lab_id
	 *     @type int   bookings          Paid bookings (refunded ones not counted).
	 *     @type float gross
	 *     @type float platform_share
	 *     @type float lab_share
	 *     @type float held_by_platform  Lab's share of the money the platform holds — owed to the lab.
	 *     @type float held_by_lab       Platform's share of the money the lab holds — owed to the platform.
	 *     @type float balance           held_by_platform − held_by_lab: positive = payable to the lab.
	 * }
	 */
	public static function balances( array $filters = array() ) {
		list( $where, $params ) = self::where( $filters, true );

		$rows = self::select(
			'SELECT lab_id,'
			. " SUM(CASE WHEN entry_type = 'payment' THEN 1 ELSE -1 END) AS bookings,"
			. ' SUM(gross) AS gross, SUM(platform_share) AS platform_share, SUM(lab_share) AS lab_share,'
			. " SUM(CASE WHEN collected_by = 'platform' THEN lab_share ELSE 0 END) AS held_by_platform,"
			. " SUM(CASE WHEN collected_by = 'lab' THEN platform_share ELSE 0 END) AS held_by_lab,"
			. ' SUM(balance) AS balance'
			. ' FROM ' . self::table_name() . " WHERE {$where} GROUP BY lab_id",
			$params
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row['lab_id'] ] = array(
				'lab_id'           => (int) $row['lab_id'],
				'bookings'         => max( 0, (int) $row['bookings'] ),
				'gross'            => round( (float) $row['gross'], 2 ),
				'platform_share'   => round( (float) $row['platform_share'], 2 ),
				'lab_share'        => round( (float) $row['lab_share'], 2 ),
				'held_by_platform' => round( (float) $row['held_by_platform'], 2 ),
				'held_by_lab'      => round( (float) $row['held_by_lab'], 2 ),
				'balance'          => round( (float) $row['balance'], 2 ),
			);
		}

		return $out;
	}

	/**
	 * Totals for the Labs summary cards: everything in the period (settled
	 * or not), plus what's still outstanding.
	 *
	 * @param array $filters See where().
	 * @return array {
	 *     @type float gross            Paid bookings, before refunds.
	 *     @type int   bookings         Paid bookings (refunded ones not counted).
	 *     @type float refunds          Refunded (a positive number).
	 *     @type float platform_share   Net of refunds.
	 *     @type float lab_share        Net of refunds.
	 *     @type float collected_platform Net money the platform collected (online / desk).
	 *     @type float collected_lab    Net money the labs collected (cash).
	 *     @type float payable          Sum of labs' outstanding balances owed to them.
	 *     @type float receivable       Sum of labs' outstanding balances they owe (a positive number).
	 *     @type float net              payable − receivable.
	 * }
	 */
	public static function summary( array $filters = array() ) {
		list( $where, $params ) = self::where( $filters );

		$rows = self::select(
			'SELECT'
			. " SUM(CASE WHEN entry_type = 'payment' THEN gross ELSE 0 END) AS gross,"
			. " SUM(CASE WHEN entry_type = 'payment' THEN 1 ELSE -1 END) AS bookings,"
			. " SUM(CASE WHEN entry_type = 'refund' THEN -gross ELSE 0 END) AS refunds,"
			. ' SUM(platform_share) AS platform_share, SUM(lab_share) AS lab_share,'
			. " SUM(CASE WHEN collected_by = 'platform' THEN gross ELSE 0 END) AS collected_platform,"
			. " SUM(CASE WHEN collected_by = 'lab' THEN gross ELSE 0 END) AS collected_lab"
			. ' FROM ' . self::table_name() . " WHERE {$where}",
			$params
		);

		$row     = $rows ? $rows[0] : array();
		$summary = array(
			'gross'              => round( (float) ( $row['gross'] ?? 0 ), 2 ),
			'bookings'           => max( 0, (int) ( $row['bookings'] ?? 0 ) ),
			'refunds'            => round( (float) ( $row['refunds'] ?? 0 ), 2 ),
			'platform_share'     => round( (float) ( $row['platform_share'] ?? 0 ), 2 ),
			'lab_share'          => round( (float) ( $row['lab_share'] ?? 0 ), 2 ),
			'collected_platform' => round( (float) ( $row['collected_platform'] ?? 0 ), 2 ),
			'collected_lab'      => round( (float) ( $row['collected_lab'] ?? 0 ), 2 ),
			'payable'            => 0.0,
			'receivable'         => 0.0,
			'net'                => 0.0,
		);

		// Per lab, so one lab owing us doesn't hide what we owe another.
		foreach ( self::balances( $filters ) as $balance ) {
			if ( $balance['balance'] > 0 ) {
				$summary['payable'] += $balance['balance'];
			} else {
				$summary['receivable'] += abs( $balance['balance'] );
			}
		}

		$summary['payable']    = round( $summary['payable'], 2 );
		$summary['receivable'] = round( $summary['receivable'], 2 );
		$summary['net']        = round( $summary['payable'] - $summary['receivable'], 2 );

		return $summary;
	}

	/**
	 * Ledger rows with their booking's details, oldest first — for the
	 * "View bookings" panel and the lab statement.
	 *
	 * @param array $filters        See where().
	 * @param bool  $unsettled_only Only rows not yet in a settlement.
	 * @param int   $limit          Most rows.
	 * @return array List of {
	 *     id, order_id, lab_id, entry_type, collected_by, gross, platform_share,
	 *     lab_share, balance, txn_date, settlement_id, ref, patient_name,
	 *     refund_reason, refunded_by_name (refund rows only, else '')
	 * }.
	 */
	public static function entries( array $filters, $unsettled_only = false, $limit = 5000 ) {
		list( $where, $params ) = self::where( $filters, $unsettled_only );

		$params[] = max( 1, (int) $limit );
		$rows     = self::select( 'SELECT * FROM ' . self::table_name() . " WHERE {$where} ORDER BY txn_date ASC, id ASC LIMIT %d", $params );
		$names    = array();

		return array_map(
			function ( $row ) use ( &$names ) {
				$order      = Lab_Orders::find( (int) $row['order_id'] );
				$patient_id = $order ? $order['patient_id'] : 0;

				if ( ! isset( $names[ $patient_id ] ) ) {
					$user                 = $patient_id ? get_userdata( $patient_id ) : false;
					$name                 = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
					$names[ $patient_id ] = '' !== $name ? $name : ( $user ? $user->display_name : __( 'Patient', 'doctor-ak-portal' ) );
				}

				// A refund row: the booking's saved reason and who refunded / recorded it.
				$is_refund = self::ENTRY_REFUND === $row['entry_type'] && $order;
				$by_user   = $is_refund && $order['refunded_by'] > 0 ? get_userdata( $order['refunded_by'] ) : false;
				$by_name   = $by_user ? trim( $by_user->first_name . ' ' . $by_user->last_name ) : '';
				$by_name   = '' !== $by_name ? $by_name : ( $by_user ? $by_user->display_name : '' );

				return array(
					'refund_reason'    => $is_refund ? $order['refund_reason'] : '',
					'refunded_by_name' => $by_name,
					'id'             => (int) $row['id'],
					'order_id'       => (int) $row['order_id'],
					'lab_id'         => (int) $row['lab_id'],
					'entry_type'     => (string) $row['entry_type'],
					'collected_by'   => (string) $row['collected_by'],
					'gross'          => (float) $row['gross'],
					'platform_share' => (float) $row['platform_share'],
					'lab_share'      => (float) $row['lab_share'],
					'balance'        => (float) $row['balance'],
					'txn_date'       => (string) $row['txn_date'],
					'settlement_id'  => (int) $row['settlement_id'],
					'ref'            => $order && '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', (int) $row['order_id'] ),
					'patient_id'     => $patient_id,
					'patient_name'   => $names[ $patient_id ],
				);
			},
			$rows
		);
	}

	/**
	 * IDs of a lab's rows not yet in a settlement, within a period.
	 *
	 * @param int    $lab_id       Lab ID.
	 * @param string $period_start 'Y-m-d'.
	 * @param string $period_end   'Y-m-d'.
	 * @return int[]
	 */
	public static function unsettled_ids_for_lab( $lab_id, $period_start, $period_end ) {
		list( $where, $params ) = self::where(
			array(
				'lab_id'    => (int) $lab_id,
				'date_from' => $period_start,
				'date_to'   => $period_end,
			),
			true
		);

		return array_map( 'intval', wp_list_pluck( self::select( 'SELECT id FROM ' . self::table_name() . " WHERE {$where}", $params ), 'id' ) );
	}

	/**
	 * Locks rows to a settlement (only rows still unsettled).
	 *
	 * @param int[] $ids           Ledger row IDs.
	 * @param int   $settlement_id Lab_Settlements ID.
	 * @return void
	 */
	public static function mark_settled( array $ids, $settlement_id ) {
		global $wpdb;

		$ids = array_filter( array_map( 'intval', $ids ) );

		if ( empty( $ids ) ) {
			return;
		}

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . self::table_name() . ' SET settlement_id = %d WHERE settlement_id = 0 AND id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and %d placeholders.
				array_merge( array( (int) $settlement_id ), $ids )
			)
		);
	}

	/**
	 * Paid (or since refunded) bookings with no ledger row yet — bookings
	 * paid before labs were connected to Billing. Read-only: shows what
	 * backfill() would add.
	 *
	 * @return array { @type int[] order_ids, @type int count, @type float gross }
	 */
	public static function backfill_preview() {
		global $wpdb;

		$orders = Lab_Orders::table_name();
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT o.id, o.total FROM {$orders} o LEFT JOIN " . self::table_name() . " l ON l.order_id = o.id AND l.entry_type = %s WHERE o.payment_status IN (%s, %s) AND o.total > 0 AND o.lab_id > 0 AND l.id IS NULL ORDER BY o.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
				self::ENTRY_PAYMENT,
				Lab_Orders::PAYMENT_PAID,
				Lab_Orders::PAYMENT_REFUNDED
			),
			ARRAY_A
		);

		return array(
			'order_ids' => array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) ),
			'count'     => count( (array) $rows ),
			'gross'     => round( array_sum( array_map( 'floatval', wp_list_pluck( (array) $rows, 'total' ) ) ), 2 ),
		);
	}

	/**
	 * Adds the bookings backfill_preview() lists: a payment row dated when
	 * each was paid, and for a refunded one its refund row (dated when the
	 * booking was last updated — the refund). Only adds ledger rows; the
	 * bookings themselves aren't changed. Safe to run twice.
	 *
	 * @return array { @type int added, @type float gross }
	 */
	public static function backfill() {
		$preview = self::backfill_preview();
		$added   = 0;
		$gross   = 0.0;

		foreach ( $preview['order_ids'] as $order_id ) {
			$order = Lab_Orders::find( $order_id );

			if ( ! $order || ! self::post_payment( $order_id, true ) ) {
				continue;
			}

			++$added;
			$gross += $order['total'];

			if ( Lab_Orders::PAYMENT_REFUNDED === $order['payment_status'] ) {
				self::post_refund( $order_id, self::updated_at( $order_id ) );
			}
		}

		return array(
			'added' => $added,
			'gross' => round( $gross, 2 ),
		);
	}

	/**
	 * An order's updated_at (not in the decoded order).
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private static function updated_at( $order_id ) {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT updated_at FROM ' . Lab_Orders::table_name() . ' WHERE id = %d', (int) $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name.

		return $value ? (string) $value : current_time( 'mysql' );
	}
}

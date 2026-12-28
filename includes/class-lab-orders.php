<?php
/**
 * Lab tests a doctor suggested at a visit, and the patient's booking of them.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Orders
 *
 * One order per encounter, holding the tests the doctor suggested
 * (dak_lab_order_items — each snapshots the test's name, and its price once
 * booked). The lifecycle:
 *
 *   suggested → booked → collected → ready
 *                  ↘ (patient cancels: back to suggested)
 *   any open status → cancelled (staff)
 *
 * The doctor can change the tests only while the order is "suggested". The
 * patient books it from their portal (a partner lab, at the lab or home
 * collection, a day and a time window) and pays at collection; staff mark
 * the sample collected and upload the results, which also land in the
 * encounter's Reports.
 */
class Lab_Orders {

	const TABLE       = 'dak_lab_orders';
	const ITEMS_TABLE = 'dak_lab_order_items';

	const STATUS_SUGGESTED = 'suggested';
	const STATUS_BOOKED    = 'booked';
	const STATUS_COLLECTED = 'collected';
	const STATUS_READY     = 'ready';
	const STATUS_CANCELLED = 'cancelled';

	// Payment, kept apart from the sample status above.
	const PAYMENT_UNPAID   = 'unpaid';
	const PAYMENT_PAID     = 'paid';
	const PAYMENT_FAILED   = 'failed';   // Last online attempt failed; still payable.
	const PAYMENT_REFUNDED = 'refunded';

	// How the patient chose to pay / how it was paid.
	const METHOD_COLLECTION = 'collection'; // Pay at collection (cash at the lab / to the collector).
	const METHOD_LATER      = 'later';      // Booked unpaid, to pay online later.
	const METHOD_ONLINE     = 'online';     // Paid through the gateway.
	const METHOD_CASH       = 'cash';       // Staff recorded a cash payment.

	/**
	 * The most days ahead the booking-window setting may allow (see
	 * Lab_Hours::book_ahead_days(), default 7).
	 *
	 * @var int
	 */
	const BOOK_AHEAD_DAYS = 60;

	/**
	 * User meta remembering the patient's last home-collection address.
	 *
	 * @var string
	 */
	const ADDRESS_META_KEY = 'doctor_ak_lab_collection_address';

	/**
	 * Orders table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Items table name.
	 *
	 * @return string
	 */
	public static function items_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::ITEMS_TABLE;
	}

	/**
	 * Statuses, slug => label.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			self::STATUS_SUGGESTED => __( 'To book', 'doctor-ak-portal' ),
			self::STATUS_BOOKED    => __( 'Booked', 'doctor-ak-portal' ),
			self::STATUS_COLLECTED => __( 'Sample collected', 'doctor-ak-portal' ),
			self::STATUS_READY     => __( 'Results ready', 'doctor-ak-portal' ),
			self::STATUS_CANCELLED => __( 'Cancelled', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Payment statuses, slug => label.
	 *
	 * @return array
	 */
	public static function payment_statuses() {
		return array(
			self::PAYMENT_UNPAID   => __( 'Unpaid', 'doctor-ak-portal' ),
			self::PAYMENT_PAID     => __( 'Paid', 'doctor-ak-portal' ),
			self::PAYMENT_FAILED   => __( 'Payment failed', 'doctor-ak-portal' ),
			self::PAYMENT_REFUNDED => __( 'Refunded', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Payment methods, slug => label.
	 *
	 * @return array
	 */
	public static function payment_methods() {
		return array(
			self::METHOD_COLLECTION => __( 'Pay at collection', 'doctor-ak-portal' ),
			self::METHOD_LATER      => __( 'Pay later (online)', 'doctor-ak-portal' ),
			self::METHOD_ONLINE     => __( 'Online', 'doctor-ak-portal' ),
			self::METHOD_CASH       => __( 'Cash', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Whether an order can be paid online now: booked (or further), has an
	 * amount, and isn't paid or refunded.
	 *
	 * @param array $order Decoded order.
	 * @return bool
	 */
	public static function is_payable( array $order ) {
		return $order['total'] > 0
			&& in_array( $order['status'], array( self::STATUS_BOOKED, self::STATUS_COLLECTED, self::STATUS_READY ), true )
			&& in_array( $order['payment_status'], array( self::PAYMENT_UNPAID, self::PAYMENT_FAILED ), true );
	}

	/**
	 * Collection time windows, slug => label.
	 *
	 * @return array
	 */
	public static function time_windows() {
		return array(
			'morning'   => __( 'Morning (8 am – 12 pm)', 'doctor-ak-portal' ),
			'afternoon' => __( 'Afternoon (12 – 4 pm)', 'doctor-ak-portal' ),
			'evening'   => __( 'Evening (4 – 8 pm)', 'doctor-ak-portal' ),
		);
	}

	/**
	 * The encounter's order (not cancelled), or null.
	 *
	 * @param int $encounter_id Encounter ID.
	 * @return array|null Decoded order with items.
	 */
	public static function for_encounter( $encounter_id ) {
		global $wpdb;

		$id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE encounter_id = %d AND status <> %s ORDER BY id DESC LIMIT 1', (int) $encounter_id, self::STATUS_CANCELLED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		return $id > 0 ? self::find( $id ) : null;
	}

	/**
	 * Every order (not cancelled) from an encounter, oldest first — more
	 * than one once the patient booked its tests with several labs.
	 *
	 * @param int $encounter_id Encounter ID.
	 * @return array Decoded orders with items.
	 */
	public static function all_for_encounter( $encounter_id ) {
		global $wpdb;

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE encounter_id = %d AND status <> %s ORDER BY id ASC', (int) $encounter_id, self::STATUS_CANCELLED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		return array_values( array_filter( array_map( array( __CLASS__, 'find' ), (array) $ids ) ) );
	}

	/**
	 * Sets (or clears, with 0) the lab chosen for a suggested test.
	 *
	 * @param int $item_id      Item ID.
	 * @param int $encounter_id The encounter it must belong to.
	 * @param int $lab_id       Lab (0 = the patient chooses).
	 * @return true|\WP_Error
	 */
	public static function set_item_lab( $item_id, $encounter_id, $lab_id ) {
		global $wpdb;

		$order = self::for_encounter( $encounter_id );

		if ( ! $order || ! in_array( (int) $item_id, wp_list_pluck( $order['items'], 'id' ), true ) ) {
			return new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'That test could not be found.', 'doctor-ak-portal' ) );
		}

		if ( self::STATUS_SUGGESTED !== $order['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_locked', __( 'The patient has already booked these tests, so they can’t be changed here.', 'doctor-ak-portal' ) );
		}

		$wpdb->update( self::items_table_name(), array( 'lab_id' => max( 0, (int) $lab_id ) ), array( 'id' => (int) $item_id, 'order_id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::touch( $order['id'] );

		return true;
	}

	/**
	 * Adds a suggested test to an encounter's order, creating the order on
	 * the first one. A test already on the order isn't added twice.
	 *
	 * @param array  $encounter Decoded encounter row.
	 * @param array  $test      Decoded Lab_Tests row.
	 * @param string $note      Doctor's note for the patient (optional).
	 * @param int    $lab_id    The lab the doctor chose for it (0 = the patient chooses).
	 * @return array|\WP_Error { order_id, created (bool: the order is new) }.
	 */
	public static function suggest_test( array $encounter, array $test, $note = '', $lab_id = 0 ) {
		global $wpdb;

		$order   = self::for_encounter( $encounter['id'] );
		$created = false;

		if ( $order && self::STATUS_SUGGESTED !== $order['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_locked', __( 'The patient has already booked these tests, so they can’t be changed here.', 'doctor-ak-portal' ) );
		}

		if ( ! $order ) {
			$now = current_time( 'mysql' );

			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table_name(),
				array(
					'patient_id'     => (int) $encounter['patient_id'],
					'doctor_id'      => (int) $encounter['doctor_id'],
					'encounter_id'   => (int) $encounter['id'],
					'appointment_id' => (int) $encounter['appointment_id'],
					'status'         => self::STATUS_SUGGESTED,
					'created_at'     => $now,
					'updated_at'     => $now,
				)
			);

			$order_id = (int) $wpdb->insert_id;
			$created  = true;
		} else {
			$order_id = $order['id'];

			foreach ( $order['items'] as $item ) {
				if ( $item['test_id'] === (int) $test['id'] ) {
					// Already suggested: picking a lab for it again just changes the lab.
					if ( (int) $lab_id > 0 && (int) $lab_id !== $item['lab_id'] ) {
						$wpdb->update( self::items_table_name(), array( 'lab_id' => (int) $lab_id ), array( 'id' => $item['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						self::touch( $order_id );
					}

					return array( 'order_id' => $order_id, 'created' => false );
				}
			}
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::items_table_name(),
			array(
				'order_id'  => $order_id,
				'test_id'   => (int) $test['id'],
				'test_name' => $test['name'],
				'price'     => 0,
				'note'      => mb_substr( (string) $note, 0, 255 ),
				'lab_id'    => max( 0, (int) $lab_id ),
			)
		);

		self::touch( $order_id );

		return array( 'order_id' => $order_id, 'created' => $created );
	}

	/**
	 * A patient's own order — tests they picked themselves on the website's
	 * "Book a lab test" page, with no doctor or visit behind it. Created as
	 * "to book"; Lab_Tests_Page books it straight away.
	 *
	 * @param int   $patient_id Patient user ID.
	 * @param int[] $test_ids   Chosen tests.
	 * @return int|\WP_Error New order ID.
	 */
	public static function create_for_patient( $patient_id, array $test_ids ) {
		global $wpdb;

		$tests = array_filter(
			Lab_Tests::find_many( $test_ids ),
			function ( $test ) {
				return $test['active'];
			}
		);

		if ( (int) $patient_id <= 0 || empty( $tests ) ) {
			return new \WP_Error( 'doctor_ak_lab_no_tests', __( 'Please choose at least one test.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'patient_id' => (int) $patient_id,
				'status'     => self::STATUS_SUGGESTED,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		$order_id = (int) $wpdb->insert_id;

		foreach ( $tests as $test ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::items_table_name(),
				array(
					'order_id'  => $order_id,
					'test_id'   => $test['id'],
					'test_name' => $test['name'],
					'price'     => 0,
					'note'      => '',
				)
			);
		}

		return $order_id;
	}

	/**
	 * Deletes an order and its items (a self-booking that couldn't be booked).
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function delete( $order_id ) {
		global $wpdb;

		$wpdb->delete( self::items_table_name(), array( 'order_id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table_name(), array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Removes a suggested test; an order left with none is deleted.
	 *
	 * @param int $item_id      Item ID.
	 * @param int $encounter_id The encounter it must belong to.
	 * @return true|\WP_Error
	 */
	public static function remove_test( $item_id, $encounter_id ) {
		global $wpdb;

		$order = self::for_encounter( $encounter_id );

		if ( ! $order ) {
			return true;
		}

		if ( self::STATUS_SUGGESTED !== $order['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_locked', __( 'The patient has already booked these tests, so they can’t be changed here.', 'doctor-ak-portal' ) );
		}

		$wpdb->delete( self::items_table_name(), array( 'id' => (int) $item_id, 'order_id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( empty( self::items( $order['id'] ) ) ) {
			$wpdb->delete( self::table_name(), array( 'id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			self::touch( $order['id'] );
		}

		return true;
	}

	/**
	 * The patient books a suggested order.
	 *
	 * @param int   $order_id   Order ID.
	 * @param int   $patient_id Must own the order.
	 * @param array $args { lab_id, collection 'lab'|'home', date 'Y-m-d', slot 'HH:MM', address, notes }.
	 * @return true|\WP_Error
	 */
	public static function book( $order_id, $patient_id, array $args ) {
		global $wpdb;

		$order = self::find( $order_id );

		if ( ! $order || (int) $patient_id <= 0 || $order['patient_id'] !== (int) $patient_id ) {
			return new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'These lab tests could not be found.', 'doctor-ak-portal' ) );
		}

		if ( self::STATUS_SUGGESTED !== $order['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_booked', __( 'These lab tests are already booked.', 'doctor-ak-portal' ) );
		}

		$lab_id = isset( $args['lab_id'] ) ? (int) $args['lab_id'] : 0;
		$quote  = null;

		foreach ( Labs::quotes_for_tests( wp_list_pluck( $order['items'], 'test_id' ) ) as $candidate ) {
			if ( $candidate['lab']['id'] === $lab_id ) {
				$quote = $candidate;
				break;
			}
		}

		if ( ! $quote || ! $quote['covers_all'] ) {
			return new \WP_Error( 'doctor_ak_lab_unavailable', __( 'Please choose a lab that offers all of these tests.', 'doctor-ak-portal' ) );
		}

		$collection = isset( $args['collection'] ) && 'home' === $args['collection'] ? 'home' : 'lab';
		$address    = isset( $args['address'] ) ? mb_substr( trim( (string) $args['address'] ), 0, 255 ) : '';

		if ( 'home' === $collection ) {
			if ( ! $quote['lab']['home_collection'] ) {
				return new \WP_Error( 'doctor_ak_lab_no_home', __( 'This lab doesn’t collect samples at home. Please choose “Visit the lab”.', 'doctor-ak-portal' ) );
			}

			if ( '' === $address ) {
				return new \WP_Error( 'doctor_ak_lab_address_required', __( 'Please enter the address for home sample collection.', 'doctor-ak-portal' ) );
			}
		}

		// A day and a slot within the lab's hours for this way of giving the sample.
		$date  = isset( $args['date'] ) ? (string) $args['date'] : '';
		$slot  = Lab_Hours::clean_time( isset( $args['slot'] ) ? $args['slot'] : '' );
		$check = Lab_Hours::check( $quote['lab'], $collection, $date, $slot );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		// A doctor's suggestion booked at one lab is a custom package too (Lab_Bundles).
		$quote['prices']   = Lab_Bundles::apply( $quote['prices'] )['prices'];
		$quote['subtotal'] = array_sum( $quote['prices'] );

		$length = Lab_Hours::slot_length( $quote['lab'] );
		$share  = Lab_Bookings::shares( $quote['lab'], $quote['prices'] );

		// Snapshot each test's price (and the platform's share of it) at this lab.
		foreach ( $order['items'] as $item ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::items_table_name(),
				array(
					'price'        => $quote['prices'][ $item['test_id'] ],
					'share_amount' => isset( $share['tests'][ $item['test_id'] ] ) ? $share['tests'][ $item['test_id'] ] : 0,
				),
				array( 'id' => $item['id'] )
			);
		}

		$home_fee = 'home' === $collection ? (float) $quote['lab']['home_collection_fee'] : 0.0;
		$now      = current_time( 'mysql' );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'lab_id'         => $lab_id,
				'status'         => self::STATUS_BOOKED,
				'collection'     => $collection,
				'preferred_date' => $date,
				'time_window'    => Lab_Hours::window_for( $slot ),
				'slot_time'      => $slot . '-' . Lab_Hours::time_value( Lab_Hours::minutes( $slot ) + $length ),
				'address'        => 'home' === $collection ? $address : '',
				'patient_notes'  => isset( $args['notes'] ) ? mb_substr( trim( (string) $args['notes'] ), 0, 500 ) : '',
				'home_fee'       => $home_fee,
				'total'          => $quote['subtotal'] + $home_fee,
				'share_amount'   => $share['total'],
				'booked_at'      => $now,
				'payment_method' => self::METHOD_COLLECTION,
				'updated_at'     => $now,
			),
			array( 'id' => $order['id'] )
		);

		if ( 'home' === $collection ) {
			update_user_meta( (int) $patient_id, self::ADDRESS_META_KEY, $address );
		}

		return true;
	}

	/**
	 * The patient cancels a booking that hasn't been collected yet — the
	 * tests go back to "to book", so they can choose again.
	 *
	 * @param int $order_id   Order ID.
	 * @param int $patient_id Must own the order.
	 * @return true|\WP_Error
	 */
	public static function cancel_booking( $order_id, $patient_id ) {
		global $wpdb;

		$order = self::find( $order_id );

		if ( ! $order || (int) $patient_id <= 0 || $order['patient_id'] !== (int) $patient_id ) {
			return new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'These lab tests could not be found.', 'doctor-ak-portal' ) );
		}

		if ( self::STATUS_BOOKED !== $order['status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_not_cancellable', __( 'The sample has already been collected, so this booking can’t be cancelled here. Please call us.', 'doctor-ak-portal' ) );
		}

		// Paid: the money has to be refunded by staff, so the booking isn't
		// silently reset to "to book" here.
		if ( self::PAYMENT_PAID === $order['payment_status'] ) {
			return new \WP_Error( 'doctor_ak_lab_order_paid', __( 'This booking is already paid, so it can’t be cancelled here. Please call us and we’ll cancel it and arrange your refund.', 'doctor-ak-portal' ) );
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'lab_id'         => 0,
				'status'         => self::STATUS_SUGGESTED,
				'collection'     => '',
				'preferred_date' => null,
				'time_window'    => '',
				'slot_time'      => '',
				'address'        => '',
				'home_fee'       => 0,
				'total'          => 0,
				'share_amount'   => 0,
				'booked_at'      => null,
				'payment_status' => self::PAYMENT_UNPAID,
				'payment_method' => '',
				// One lab's part of a multi-lab booking comes out of the group: it's to book again on its own.
				'group_ref'      => '',
				'updated_at'     => current_time( 'mysql' ),
			),
			array( 'id' => $order['id'] )
		);

		$wpdb->update( self::items_table_name(), array( 'price' => 0, 'share_amount' => 0 ), array( 'order_id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Staff move an order along: "collected" (from booked) or "cancelled"
	 * (from any status but ready).
	 *
	 * @param int    $order_id Order ID.
	 * @param string $status   self::STATUS_COLLECTED or self::STATUS_CANCELLED.
	 * @return true|\WP_Error
	 */
	public static function set_status( $order_id, $status ) {
		global $wpdb;

		$order = self::find( $order_id );

		if ( ! $order ) {
			return new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'That lab order could not be found.', 'doctor-ak-portal' ) );
		}

		$now    = current_time( 'mysql' );
		$fields = array( 'updated_at' => $now );

		if ( self::STATUS_COLLECTED === $status && self::STATUS_BOOKED === $order['status'] ) {
			$fields['status']       = self::STATUS_COLLECTED;
			$fields['collected_at'] = $now;
		} elseif ( self::STATUS_CANCELLED === $status && self::STATUS_READY !== $order['status'] && self::STATUS_CANCELLED !== $order['status'] ) {
			$fields['status'] = self::STATUS_CANCELLED;
		} else {
			return new \WP_Error( 'doctor_ak_lab_status_invalid', __( 'That change isn’t possible for this order.', 'doctor-ak-portal' ) );
		}

		$wpdb->update( self::table_name(), $fields, array( 'id' => $order['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Records a payment: cash taken at collection (staff "Mark paid") or an
	 * online payment confirmed by the gateway. Safe to call twice — only an
	 * unpaid / failed order changes, so a repeated gateway callback (even two
	 * at once) does nothing the second time.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $method   self::METHOD_CASH or self::METHOD_ONLINE.
	 * @param string $ref      Gateway reference (online), or ''.
	 * @return bool Whether this call marked it paid.
	 */
	public static function mark_paid( $order_id, $method = self::METHOD_CASH, $ref = '' ) {
		global $wpdb;

		$now    = current_time( 'mysql' );
		$method = self::METHOD_ONLINE === $method ? self::METHOD_ONLINE : self::METHOD_CASH;

		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . self::table_name() . ' SET is_paid = 1, payment_status = %s, payment_method = %s, paid_at = %s, payment_ref = %s, updated_at = %s WHERE id = %d AND payment_status IN (%s, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				self::PAYMENT_PAID,
				$method,
				$now,
				mb_substr( (string) $ref, 0, 64 ),
				$now,
				(int) $order_id,
				self::PAYMENT_UNPAID,
				self::PAYMENT_FAILED
			)
		);

		if ( $changed ) {
			/**
			 * Fires once when a lab order becomes paid.
			 *
			 * @param int    $order_id Order ID.
			 * @param string $method   'cash' or 'online'.
			 */
			do_action( 'doctor_ak_lab_order_paid', (int) $order_id, $method );
		}

		return (bool) $changed;
	}

	/**
	 * A failed online attempt: shown as "Payment failed" (still payable).
	 * Never overrides an order that's already paid.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function mark_payment_failed( $order_id ) {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET payment_status = %s, updated_at = %s WHERE id = %d AND payment_status = %s', self::PAYMENT_FAILED, current_time( 'mysql' ), (int) $order_id, self::PAYMENT_UNPAID ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);
	}

	/**
	 * A refunded payment (online through the gateway, or cash handed back —
	 * see mark_cash_refunded()).
	 *
	 * Saves why and who (refund_reason / refunded_by / refunded_at). Only a
	 * paid order changes.
	 *
	 * @param int    $order_id    Order ID.
	 * @param string $reason      Why ('' if none given).
	 * @param int    $refunded_by Staff user who refunded / recorded it (0 = unknown).
	 * @return bool Whether this call marked it refunded.
	 */
	public static function mark_refunded( $order_id, $reason = '', $refunded_by = 0 ) {
		global $wpdb;

		$now     = current_time( 'mysql' );
		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET payment_status = %s, is_paid = 0, refund_reason = %s, refunded_by = %d, refunded_at = %s, updated_at = %s WHERE id = %d AND payment_status = %s', self::PAYMENT_REFUNDED, mb_substr( trim( (string) $reason ), 0, 255 ), (int) $refunded_by, $now, $now, (int) $order_id, self::PAYMENT_PAID ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		if ( $changed ) {
			/**
			 * Fires once when a paid lab order is refunded.
			 *
			 * @param int $order_id Order ID.
			 */
			do_action( 'doctor_ak_lab_order_refunded', (int) $order_id );
		}

		return (bool) $changed;
	}

	/**
	 * Whether staff can record a cash refund: a cancelled booking that was
	 * paid in cash (at collection, or "Already paid" at our desk). Online
	 * payments are refunded through the gateway instead (Lab_Payments).
	 *
	 * @param array $order Decoded order.
	 * @return bool
	 */
	public static function can_refund_cash( array $order ) {
		return self::STATUS_CANCELLED === $order['status']
			&& self::PAYMENT_PAID === $order['payment_status']
			&& self::METHOD_ONLINE !== $order['payment_method']
			&& $order['total'] > 0;
	}

	/**
	 * Records that a cancelled cash booking's money was handed back to the
	 * patient — why, and who recorded it. Nothing is sent anywhere: the
	 * booking becomes "Refunded" and Billing's lab ledger reverses it (the
	 * doctor_ak_lab_order_refunded hook in mark_refunded()), so it drops off
	 * the lab's balance.
	 *
	 * @param int    $order_id    Order ID.
	 * @param string $reason      Why (required).
	 * @param int    $recorded_by Staff user recording it.
	 * @return true|\WP_Error
	 */
	public static function mark_cash_refunded( $order_id, $reason, $recorded_by ) {
		$order  = self::find( $order_id );
		$reason = trim( (string) $reason );

		if ( ! $order || ! self::can_refund_cash( $order ) ) {
			return new \WP_Error( 'doctor_ak_lab_cash_refund_invalid', __( 'Only a cancelled booking that was paid in cash can be marked as cash refunded.', 'doctor-ak-portal' ) );
		}

		if ( '' === $reason ) {
			return new \WP_Error( 'doctor_ak_lab_cash_refund_reason', __( 'Please give a reason for the cash refund.', 'doctor-ak-portal' ) );
		}

		if ( ! self::mark_refunded( $order['id'], $reason, $recorded_by ) ) {
			return new \WP_Error( 'doctor_ak_lab_cash_refund_done', __( 'This booking has already been refunded.', 'doctor-ak-portal' ) );
		}

		return true;
	}

	/**
	 * Who recorded a booking's refund and when, as one line ("Refunded
	 * 15 Dec 2026, 11:00 AM by Sara Ahmed"), or '' if it isn't refunded.
	 *
	 * @param array $order Decoded order.
	 * @return string
	 */
	public static function refund_line( array $order ) {
		if ( self::PAYMENT_REFUNDED !== $order['payment_status'] ) {
			return '';
		}

		$when = '' !== $order['refunded_at'] ? Dashboard_Format::datetime( $order['refunded_at'] ) : '';
		$user = $order['refunded_by'] > 0 ? get_userdata( $order['refunded_by'] ) : false;
		$name = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
		$name = '' !== $name ? $name : ( $user ? $user->display_name : '' );

		if ( '' !== $when && '' !== $name ) {
			/* translators: 1: date and time, 2: staff name. */
			return sprintf( __( 'Refunded %1$s by %2$s', 'doctor-ak-portal' ), $when, $name );
		}

		if ( '' !== $when ) {
			/* translators: %s: date and time. */
			return sprintf( __( 'Refunded %s', 'doctor-ak-portal' ), $when );
		}

		return '';
	}

	/**
	 * Records how the patient chose to pay at booking. Only an unpaid order
	 * changes.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $method   self::METHOD_COLLECTION or self::METHOD_LATER.
	 * @return void
	 */
	public static function set_payment_method( $order_id, $method ) {
		global $wpdb;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'payment_method' => self::METHOD_LATER === $method ? self::METHOD_LATER : self::METHOD_COLLECTION,
				'updated_at'     => current_time( 'mysql' ),
			),
			array(
				'id'             => (int) $order_id,
				'payment_status' => self::PAYMENT_UNPAID,
			)
		);
	}

	/**
	 * Staff attach the results file: the order becomes "ready", and the file
	 * is also added to the encounter's Reports so the doctor sees it there.
	 *
	 * @param int $order_id      Order ID.
	 * @param int $attachment_id Uploaded file's attachment ID.
	 * @param int $uploaded_by   Staff user ID.
	 * @return true|\WP_Error
	 */
	public static function attach_results( $order_id, $attachment_id, $uploaded_by ) {
		global $wpdb;

		$order = self::find( $order_id );

		if ( ! $order || ! in_array( $order['status'], array( self::STATUS_BOOKED, self::STATUS_COLLECTED, self::STATUS_READY ), true ) ) {
			return new \WP_Error( 'doctor_ak_lab_status_invalid', __( 'Results can only be added once the tests are booked.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'status'               => self::STATUS_READY,
				'report_attachment_id' => (int) $attachment_id,
				'collected_at'         => $order['collected_at'] ? $order['collected_at'] : $now,
				'ready_at'             => $now,
				'updated_at'           => $now,
			),
			array( 'id' => $order['id'] )
		);

		if ( $order['encounter_id'] > 0 ) {
			Encounter_Reports::add( $order['encounter_id'], (int) $attachment_id, (int) $uploaded_by );
		}

		return true;
	}

	/**
	 * One order with its items.
	 *
	 * @param int $id Order ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * An order's items.
	 *
	 * @param int $order_id Order ID.
	 * @return array List of { id, test_id, test_name, price, note }.
	 */
	public static function items( $order_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::items_table_name() . ' WHERE order_id = %d ORDER BY id ASC', (int) $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map(
			function ( $row ) {
				return array(
					'id'           => (int) $row['id'],
					'test_id'      => (int) $row['test_id'],
					'test_name'    => (string) $row['test_name'],
					'price'        => (float) $row['price'],
					'share_amount' => isset( $row['share_amount'] ) ? (float) $row['share_amount'] : 0.0,
					'note'         => (string) $row['note'],
					// The lab the doctor (or staff) chose for this test; 0 = the patient chooses.
					'lab_id'       => isset( $row['lab_id'] ) ? (int) $row['lab_id'] : 0,
				);
			},
			(array) $rows
		);
	}

	/**
	 * How many orders (not cancelled) each multi-lab booking has.
	 *
	 * @param string[] $group_refs Group references.
	 * @return array group_ref => count.
	 */
	public static function group_sizes( array $group_refs ) {
		global $wpdb;

		$group_refs = array_values( array_unique( array_filter( array_map( 'strval', $group_refs ) ) ) );

		if ( empty( $group_refs ) ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT group_ref, COUNT(*) AS total FROM ' . self::table_name() . ' WHERE status <> %s AND group_ref IN (' . implode( ',', array_fill( 0, count( $group_refs ), '%s' ) ) . ') GROUP BY group_ref', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and placeholders.
				array_merge( array( self::STATUS_CANCELLED ), $group_refs )
			),
			ARRAY_A
		);

		$sizes = array();

		foreach ( (array) $rows as $row ) {
			$sizes[ (string) $row['group_ref'] ] = (int) $row['total'];
		}

		return $sizes;
	}

	/**
	 * The orders (not cancelled) of one booking made with several labs, in
	 * the order they were made.
	 *
	 * @param string $group_ref The group's booking number.
	 * @return array
	 */
	public static function for_group( $group_ref ) {
		global $wpdb;

		if ( '' === (string) $group_ref ) {
			return array();
		}

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE group_ref = %s AND status <> %s ORDER BY id ASC', (string) $group_ref, self::STATUS_CANCELLED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		return array_values( array_filter( array_map( array( __CLASS__, 'find' ), (array) $ids ) ) );
	}

	/**
	 * A patient's orders, newest first (cancelled ones last).
	 *
	 * @param int $patient_id Patient user ID.
	 * @return array
	 */
	public static function for_patient( $patient_id ) {
		global $wpdb;

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE patient_id = %d ORDER BY (status = %s) ASC, id DESC', (int) $patient_id, self::STATUS_CANCELLED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		return array_values( array_filter( array_map( array( __CLASS__, 'find' ), (array) $ids ) ) );
	}

	/**
	 * How many of a patient's orders still need booking (for the menu badge).
	 *
	 * @param int $patient_id Patient user ID.
	 * @return int
	 */
	public static function to_book_count( $patient_id ) {
		global $wpdb;

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table_name() . ' WHERE patient_id = %d AND status = %s', (int) $patient_id, self::STATUS_SUGGESTED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);
	}

	/**
	 * The tests doctors suggest most, for one-tap chips in the encounter.
	 *
	 * @param int $limit How many.
	 * @return int[] Test IDs, most suggested first.
	 */
	public static function popular_test_ids( $limit = 8 ) {
		global $wpdb;

		return array_map(
			'intval',
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( 'SELECT test_id FROM ' . self::items_table_name() . ' WHERE test_id > 0 GROUP BY test_id ORDER BY COUNT(*) DESC, test_id ASC LIMIT %d', (int) $limit ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			)
		);
	}

	/**
	 * Order counts by status, slug => count (every status present).
	 *
	 * @param int $lab_id Only this lab's orders (0 = every lab).
	 * @return array
	 */
	public static function status_counts( $lab_id = 0 ) {
		global $wpdb;

		$counts = array_fill_keys( array_keys( self::statuses() ), 0 );
		$where  = $lab_id > 0 ? $wpdb->prepare( ' WHERE lab_id = %d', (int) $lab_id ) : '';
		$rows   = $wpdb->get_results( 'SELECT status, COUNT(*) AS total FROM ' . self::table_name() . $where . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * Orders for the staff list.
	 *
	 * @param array $args { status ('' = all), search (patient name/phone), lab_id (0 = all), page, per_page }.
	 * @return array { rows, total }.
	 */
	public static function admin_query( array $args ) {
		global $wpdb;

		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$where    = array( '1=1' );
		$params   = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'o.status = %s';
			$params[] = $args['status'];
		}

		// Paid / unpaid (unpaid includes a failed online attempt).
		if ( ! empty( $args['payment'] ) && 'paid' === $args['payment'] ) {
			$where[]  = 'o.payment_status = %s';
			$params[] = self::PAYMENT_PAID;
		} elseif ( ! empty( $args['payment'] ) && 'unpaid' === $args['payment'] ) {
			$where[]  = 'o.payment_status IN (%s, %s) AND o.total > 0';
			$params[] = self::PAYMENT_UNPAID;
			$params[] = self::PAYMENT_FAILED;
		}

		// One lab's orders (the lab portal; the Labs tab's "Bookings" link).
		if ( ! empty( $args['lab_id'] ) ) {
			$where[]  = 'o.lab_id = %d';
			$params[] = (int) $args['lab_id'];
		}

		// Every word typed must match something about the booking: the
		// patient's name (any part — "ajeet k" finds "Ajeet Kumar"), email,
		// phone (with or without dashes/spaces), P number ("P-041", "P041",
		// "41"), the booking's own phone, or its booking number.
		$words = ! empty( $args['search'] ) ? preg_split( '/\s+/', trim( (string) $args['search'] ) ) : array();

		foreach ( array_slice( array_filter( $words, 'strlen' ), 0, 6 ) as $word ) {
			$like   = '%' . $wpdb->esc_like( $word ) . '%';
			$digits = preg_replace( '/\D+/', '', $word );
			$match  = array(
				'u.display_name LIKE %s',
				'u.user_email LIKE %s',
				'o.booking_ref LIKE %s',
				'o.group_ref LIKE %s',
				'o.phone LIKE %s',
				'EXISTS ( SELECT 1 FROM ' . $wpdb->usermeta . " m WHERE m.user_id = o.patient_id AND m.meta_key IN ( 'first_name', 'last_name', 'doctor_ak_phone_number' ) AND m.meta_value LIKE %s )",
			);
			$values = array( $like, $like, $like, $like, $like, $like );

			// Phone numbers as typed differently from how they were saved.
			if ( strlen( $digits ) >= 4 ) {
				$digit_like = '%' . $wpdb->esc_like( $digits ) . '%';
				$match[]    = "REPLACE( REPLACE( o.phone, '-', '' ), ' ', '' ) LIKE %s";
				$match[]    = 'EXISTS ( SELECT 1 FROM ' . $wpdb->usermeta . " m2 WHERE m2.user_id = o.patient_id AND m2.meta_key = 'doctor_ak_phone_number' AND REPLACE( REPLACE( m2.meta_value, '-', '' ), ' ', '' ) LIKE %s )";
				$values[]   = $digit_like;
				$values[]   = $digit_like;
			}

			// P number: "P-041", "p41" or just "41" (see Appointments::patient_number()).
			if ( preg_match( '/^(?:p-?)?0*(\d{1,9})$/i', $word, $m ) ) {
				$match[]  = 'o.patient_id = %d';
				$values[] = (int) $m[1];
			}

			$where[] = '( ' . implode( ' OR ', $match ) . ' )';
			$params  = array_merge( $params, $values );
		}

		$from = ' FROM ' . self::table_name() . ' o LEFT JOIN ' . $wpdb->users . ' u ON u.ID = o.patient_id WHERE ' . implode( ' AND ', $where );

		// Soonest collection first for live work; newest first otherwise.
		$order_by = ' ORDER BY ( o.preferred_date IS NULL ) ASC, o.preferred_date ASC, o.id DESC';

		if ( empty( $args['status'] ) || in_array( $args['status'], array( self::STATUS_READY, self::STATUS_CANCELLED, self::STATUS_SUGGESTED ), true ) ) {
			$order_by = ' ORDER BY o.id DESC';
		}

		$count_sql = 'SELECT COUNT(*)' . $from;
		$rows_sql  = 'SELECT o.id' . $from . $order_by . ' LIMIT %d OFFSET %d';

		$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$ids   = $wpdb->get_col( $wpdb->prepare( $rows_sql, array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

		return array(
			'rows'  => array_values( array_filter( array_map( array( __CLASS__, 'find' ), (array) $ids ) ) ),
			'total' => $total,
		);
	}

	/**
	 * Bumps updated_at.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private static function touch( $order_id ) {
		global $wpdb;

		$wpdb->update( self::table_name(), array( 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A raw row's payment status (rows without the 1.6.0 column fall back
	 * to is_paid).
	 *
	 * @param array $row Raw row.
	 * @return string
	 */
	private static function raw_payment_status( array $row ) {
		if ( isset( $row['payment_status'] ) && '' !== (string) $row['payment_status'] ) {
			return (string) $row['payment_status'];
		}

		return ! empty( $row['is_paid'] ) ? self::PAYMENT_PAID : self::PAYMENT_UNPAID;
	}

	/**
	 * Casts a raw row and attaches its items.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$statuses = self::statuses();
		$windows  = self::time_windows();
		$report   = (int) $row['report_attachment_id'];
		$slot     = isset( $row['slot_time'] ) ? (string) $row['slot_time'] : '';
		$slot_lbl = '';

		// Booked to a slot ("09:00-10:00"): say that rather than the window.
		if ( preg_match( '/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', $slot, $m ) ) {
			$slot_lbl = Lab_Hours::slot_label( $m[1], Lab_Hours::minutes( $m[2] ) - Lab_Hours::minutes( $m[1] ) );
		}

		return array(
			'id'                => (int) $row['id'],
			'patient_id'        => (int) $row['patient_id'],
			'doctor_id'         => (int) $row['doctor_id'],
			'encounter_id'      => (int) $row['encounter_id'],
			'appointment_id'    => (int) $row['appointment_id'],
			'lab_id'            => (int) $row['lab_id'],
			'status'            => (string) $row['status'],
			'status_label'      => isset( $statuses[ $row['status'] ] ) ? $statuses[ $row['status'] ] : (string) $row['status'],
			'collection'        => (string) $row['collection'],
			'preferred_date'    => $row['preferred_date'] ? (string) $row['preferred_date'] : '',
			'time_window'       => (string) $row['time_window'],
			'time_window_label' => '' !== $slot_lbl ? $slot_lbl : ( isset( $windows[ $row['time_window'] ] ) ? $windows[ $row['time_window'] ] : '' ),
			'slot_time'         => $slot,
			'address'           => (string) $row['address'],
			'patient_notes'     => (string) $row['patient_notes'],
			'home_fee'          => (float) $row['home_fee'],
			'total'             => (float) $row['total'],
			'is_paid'           => ! empty( $row['is_paid'] ),
			// Payment, apart from the sample status (see payment_statuses()).
			'payment_status'    => self::raw_payment_status( $row ),
			'payment_status_label' => self::payment_statuses()[ self::raw_payment_status( $row ) ] ?? self::raw_payment_status( $row ),
			'payment_method'    => isset( $row['payment_method'] ) ? (string) $row['payment_method'] : '',
			'payment_method_label' => isset( $row['payment_method'], self::payment_methods()[ $row['payment_method'] ] ) ? self::payment_methods()[ $row['payment_method'] ] : '',
			'paid_at'           => ! empty( $row['paid_at'] ) ? (string) $row['paid_at'] : '',
			'payment_ref'       => isset( $row['payment_ref'] ) ? (string) $row['payment_ref'] : '',
			// A refund: why, who refunded / recorded it, and when (1.10.0).
			'refund_reason'     => isset( $row['refund_reason'] ) ? (string) $row['refund_reason'] : '',
			'refunded_by'       => isset( $row['refunded_by'] ) ? (int) $row['refunded_by'] : 0,
			'refunded_at'       => ! empty( $row['refunded_at'] ) ? (string) $row['refunded_at'] : '',
			'report_attachment_id' => $report,
			'report_url'        => $report > 0 ? (string) wp_get_attachment_url( $report ) : '',
			'booked_at'         => $row['booked_at'] ? (string) $row['booked_at'] : '',
			'collected_at'      => $row['collected_at'] ? (string) $row['collected_at'] : '',
			'ready_at'          => $row['ready_at'] ? (string) $row['ready_at'] : '',
			'booking_ref'       => isset( $row['booking_ref'] ) ? (string) $row['booking_ref'] : '',
			'source'            => isset( $row['source'] ) ? (string) $row['source'] : '',
			'phone'             => isset( $row['phone'] ) ? (string) $row['phone'] : '',
			'package_id'        => isset( $row['package_id'] ) ? (int) $row['package_id'] : 0,
			'package_name'      => isset( $row['package_name'] ) ? (string) $row['package_name'] : '',
			'package_price'     => isset( $row['package_price'] ) ? (float) $row['package_price'] : 0.0,
			// The platform's share of the tests; the lab keeps the rest (home fee included).
			'share_amount'      => isset( $row['share_amount'] ) ? (float) $row['share_amount'] : 0.0,
			'lab_amount'        => max( 0, (float) $row['total'] - ( isset( $row['share_amount'] ) ? (float) $row['share_amount'] : 0.0 ) ),
			// One booking split across labs: every part carries the first part's booking number.
			'group_ref'         => isset( $row['group_ref'] ) ? (string) $row['group_ref'] : '',
			// The staff member who booked it for the patient (0 = the patient / a doctor's suggestion).
			'booked_by'         => isset( $row['booked_by'] ) ? (int) $row['booked_by'] : 0,
			'created_at'        => (string) $row['created_at'],
			'items'             => self::items( (int) $row['id'] ),
		);
	}
}

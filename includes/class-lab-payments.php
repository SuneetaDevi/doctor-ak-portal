<?php
/**
 * Online payment for lab-test bookings (Pay now / Pay later), through the
 * site's Swich gateway.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Payments
 *
 * The same Swich flow as paid appointments (see Swich_Payment): the patient
 * is sent to Swich's hosted page; Swich then calls our one callback URL
 * server-to-server with a signed result (the source of truth), and sends the
 * browser back to doctor_ak_lab_pay_return, which double-checks with the
 * Inquire API in case the callback hasn't arrived yet.
 *
 * Each attempt is a row in dak_lab_payments: a transaction ID starting with
 * "DAKL" (so the shared callback knows it's ours), the order(s) it pays and
 * the amount — always worked out here from the orders in the database,
 * never taken from the browser. A callback only marks orders paid when its
 * signature is valid (checked in Swich_Payment::handle_callback()) and its
 * amount matches the stored one; receiving it twice changes nothing.
 *
 * One attempt can pay several orders: a booking with several labs is paid
 * together at checkout (and can be from the portal), each lab's order is
 * marked paid.
 */
class Lab_Payments {

	const TABLE        = 'dak_lab_payments';
	const TXN_PREFIX   = 'DAKL';
	const NONCE_ACTION = 'doctor_ak_lab_pay';

	const STATUS_PENDING  = 'pending';
	const STATUS_PAID     = 'paid';
	const STATUS_FAILED   = 'failed';
	const STATUS_REVIEW   = 'review'; // Gateway said success but the amount didn't match — not applied.
	const STATUS_REFUNDED = 'refunded';

	/**
	 * Gateway statuses that mean "did not go through".
	 */
	const FAILED_STATUSES = array( 'failed', 'failure', 'cancelled', 'canceled', 'declined', 'expired', 'rejected', 'error' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Whether patients can pay online (the gateway is set up).
	 *
	 * @return bool
	 */
	public static function is_available() {
		return Swich_Payment::is_configured();
	}

	/**
	 * The "Pay now" button script (doctor-ak-lab-pay.js).
	 *
	 * @return void
	 */
	public static function enqueue_script() {
		wp_enqueue_script( 'doctor-ak-portal-lab-pay', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-lab-pay.js', array(), Assets::version( 'assets/js/doctor-ak-lab-pay.js' ), true );
	}

	/**
	 * Whether a gateway transaction ID is a lab payment.
	 *
	 * @param string $txn_id Transaction ID.
	 * @return bool
	 */
	public static function owns( $txn_id ) {
		return 0 === strpos( (string) $txn_id, self::TXN_PREFIX );
	}

	/**
	 * 1.6.0 upgrade: orders already marked paid were paid in cash; booked,
	 * unpaid orders were "pay at collection". Only rows still at the new
	 * columns' defaults change, so running it again does nothing.
	 *
	 * @return void
	 */
	public static function backfill_order_payment_columns() {
		global $wpdb;

		$table = Lab_Orders::table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name; one-off upgrade.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET payment_status = %s, payment_method = %s, paid_at = updated_at WHERE is_paid = 1 AND payment_status = %s", Lab_Orders::PAYMENT_PAID, Lab_Orders::METHOD_CASH, Lab_Orders::PAYMENT_UNPAID ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET payment_method = %s WHERE is_paid = 0 AND payment_method = '' AND status <> %s", Lab_Orders::METHOD_COLLECTION, Lab_Orders::STATUS_SUGGESTED ) );
		// phpcs:enable
	}

	/* ---------------------------------------------------------------------
	 * Which orders a payment covers
	 * ------------------------------------------------------------------- */

	/**
	 * The orders one "Pay now" covers for a patient: the order itself, or —
	 * for a booking with several labs — every unpaid part of that booking.
	 *
	 * @param int  $order_id      Order ID.
	 * @param int  $patient_id    Must own the order(s).
	 * @param bool $whole_booking Include the booking's other labs.
	 * @return array Payable orders (may be empty).
	 */
	public static function orders_to_pay( $order_id, $patient_id, $whole_booking = true ) {
		$order = Lab_Orders::find( $order_id );

		if ( ! $order || (int) $patient_id <= 0 || $order['patient_id'] !== (int) $patient_id ) {
			return array();
		}

		$orders = $whole_booking && '' !== $order['group_ref'] ? Lab_Orders::for_group( $order['group_ref'] ) : array( $order );

		return array_values(
			array_filter(
				$orders,
				function ( $candidate ) use ( $patient_id ) {
					return $candidate['patient_id'] === (int) $patient_id && Lab_Orders::is_payable( $candidate );
				}
			)
		);
	}

	/**
	 * Total due for orders (from the database).
	 *
	 * @param array $orders Decoded orders.
	 * @return float
	 */
	public static function amount_for( array $orders ) {
		$total = 0.0;

		foreach ( $orders as $order ) {
			$total += (float) $order['total'];
		}

		return round( $total, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Starting a payment
	 * ------------------------------------------------------------------- */

	/**
	 * Starts an online payment for orders: records the attempt and returns
	 * the gateway's hosted page URL to send the patient to.
	 *
	 * @param array  $orders Payable orders of one patient (orders_to_pay()).
	 * @param string $phone  Mobile number to use, '' for the order's / account's.
	 * @return string|\WP_Error URL.
	 */
	public static function start( array $orders, $phone = '' ) {
		global $wpdb;

		if ( ! self::is_available() ) {
			return new \WP_Error( 'doctor_ak_lab_pay_unavailable', __( 'Online payment isn’t available right now. You can pay at collection.', 'doctor-ak-portal' ) );
		}

		$orders = array_values(
			array_filter(
				$orders,
				function ( $order ) {
					return Lab_Orders::is_payable( $order );
				}
			)
		);

		if ( empty( $orders ) ) {
			return new \WP_Error( 'doctor_ak_lab_pay_nothing', __( 'There’s nothing left to pay for this booking.', 'doctor-ak-portal' ) );
		}

		$patient_id = $orders[0]['patient_id'];
		$amount     = self::amount_for( $orders );

		if ( $amount <= 0 ) {
			return new \WP_Error( 'doctor_ak_lab_pay_nothing', __( 'There’s nothing left to pay for this booking.', 'doctor-ak-portal' ) );
		}

		// An earlier attempt for the same orders that may have gone through
		// (the patient came back without the redirect): ask the gateway first,
		// so nobody pays twice.
		$recheck = self::recheck_recent( $orders );

		if ( true === $recheck ) {
			return new \WP_Error( 'doctor_ak_lab_pay_done', __( 'This booking has just been paid — thank you. Please refresh the page.', 'doctor-ak-portal' ) );
		}

		$user  = get_userdata( $patient_id );
		$phone = '' !== (string) $phone ? $phone : ( '' !== $orders[0]['phone'] ? $orders[0]['phone'] : (string) get_user_meta( $patient_id, 'doctor_ak_phone_number', true ) );
		$name  = $user ? trim( $user->first_name . ' ' . $user->last_name ) : '';
		$name  = '' !== $name ? $name : ( $user ? $user->display_name : '' );
		$ids   = array_map( 'intval', wp_list_pluck( $orders, 'id' ) );
		$ref   = '' !== $orders[0]['group_ref'] ? $orders[0]['group_ref'] : $orders[0]['booking_ref'];
		$txn   = self::TXN_PREFIX . $ids[0] . '-' . strtoupper( substr( wp_generate_password( 10, false ), 0, 8 ) );
		$bill  = Swich_Payment::new_bill_reference( $ids[0] );
		$now   = current_time( 'mysql' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'txn_id'         => $txn,
				'order_ids'      => implode( ',', $ids ),
				'patient_id'     => $patient_id,
				'amount'         => $amount,
				'status'         => self::STATUS_PENDING,
				'gateway'        => 'swich',
				'bill_reference' => $bill,
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);

		$url = Swich_Payment::hosted_page_url(
			array(
				'txn_id'         => $txn,
				'item'           => 'LabTests',
				'amount'         => $amount,
				/* translators: %s: booking number. */
				'description'    => sprintf( __( 'Lab tests booking %s', 'doctor-ak-portal' ), $ref ),
				'name'           => $name,
				'email'          => $user ? $user->user_email : '',
				'msisdn'         => $phone,
				'bill_reference' => $bill,
				'return_url'     => add_query_arg(
					array(
						'action' => 'doctor_ak_lab_pay_return',
						't'      => $txn,
					),
					admin_url( 'admin-ajax.php' )
				),
			)
		);

		if ( is_wp_error( $url ) ) {
			$wpdb->update( self::table_name(), array( 'status' => self::STATUS_FAILED, 'note' => mb_substr( $url->get_error_message(), 0, 255 ), 'updated_at' => $now ), array( 'txn_id' => $txn ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return $url;
	}

	/**
	 * Re-asks the gateway about the latest pending attempt (last hour) for
	 * any of these orders, and applies what it says.
	 *
	 * @param array $orders Orders.
	 * @return bool True when that attempt turns out to be paid.
	 */
	private static function recheck_recent( array $orders ) {
		global $wpdb;

		foreach ( $orders as $order ) {
			$txn = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT txn_id FROM ' . self::table_name() . ' WHERE status = %s AND FIND_IN_SET(%d, order_ids) AND created_at >= %s ORDER BY id DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
					self::STATUS_PENDING,
					(int) $order['id'],
					gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - HOUR_IN_SECONDS ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with created_at (site time).
				)
			);

			if ( $txn && self::STATUS_PAID === self::inquire_and_apply( $txn ) ) {
				return true;
			}
		}

		return false;
	}

	/* ---------------------------------------------------------------------
	 * Gateway results
	 * ------------------------------------------------------------------- */

	/**
	 * A payment attempt by transaction ID.
	 *
	 * @param string $txn_id Transaction ID.
	 * @return array|null
	 */
	public static function find_by_txn( $txn_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE txn_id = %s', (string) $txn_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! $row ) {
			return null;
		}

		$row['amount']    = (float) $row['amount'];
		$row['order_ids'] = array_filter( array_map( 'intval', explode( ',', (string) $row['order_ids'] ) ) );

		return $row;
	}

	/**
	 * Applies a gateway result to an attempt (from the signed callback, or
	 * the Inquire API). Safe to receive any number of times: a paid attempt
	 * is never changed again, and orders are only marked paid once.
	 *
	 * @param string      $txn_id           Our transaction ID.
	 * @param string      $status           Gateway status ('success', 'failed', …).
	 * @param string      $gateway_order_id Gateway's order ID ('' if unknown).
	 * @param string|null $amount           Amount the gateway reports (null = not given).
	 * @return string The attempt's status afterwards (STATUS_*), or '' if unknown.
	 */
	public static function apply_result( $txn_id, $status, $gateway_order_id = '', $amount = null ) {
		global $wpdb;

		$payment = self::find_by_txn( $txn_id );

		if ( ! $payment ) {
			self::log( sprintf( 'Lab payment callback for unknown transaction %s.', $txn_id ) );
			return '';
		}

		if ( in_array( $payment['status'], array( self::STATUS_PAID, self::STATUS_REFUNDED ), true ) ) {
			return $payment['status']; // Already done — a repeated callback.
		}

		$status = strtolower( trim( (string) $status ) );
		$now    = current_time( 'mysql' );
		$extra  = '' !== (string) $gateway_order_id ? array( 'gateway_order_id' => mb_substr( (string) $gateway_order_id, 0, 64 ) ) : array();

		if ( 'success' === $status ) {
			// Never trust an amount we didn't set: it must equal the stored one.
			if ( null !== $amount && '' !== (string) $amount && abs( (float) $amount - $payment['amount'] ) > 0.009 ) {
				$wpdb->update( self::table_name(), array_merge( $extra, array( 'status' => self::STATUS_REVIEW, 'note' => mb_substr( sprintf( 'Amount mismatch: gateway %s, expected %s', $amount, number_format( $payment['amount'], 2, '.', '' ) ), 0, 255 ), 'updated_at' => $now ) ), array( 'id' => $payment['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::log( sprintf( 'Lab payment %s: amount mismatch (gateway %s, expected %s) — not applied.', $txn_id, $amount, $payment['amount'] ) );

				return self::STATUS_REVIEW;
			}

			// Claim the attempt: only the first of two simultaneous callbacks gets a row back.
			$claimed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET status = %s, updated_at = %s WHERE id = %d AND status IN (%s, %s)', self::STATUS_PAID, $now, (int) $payment['id'], self::STATUS_PENDING, self::STATUS_FAILED ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			);

			if ( $extra ) {
				$wpdb->update( self::table_name(), $extra, array( 'id' => $payment['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}

			if ( ! $claimed ) {
				return self::STATUS_PAID;
			}

			$paid_orders  = array();
			$already_paid = array();

			foreach ( $payment['order_ids'] as $order_id ) {
				if ( Lab_Orders::mark_paid( $order_id, Lab_Orders::METHOD_ONLINE, $txn_id ) ) {
					$paid_orders[] = $order_id;
				} else {
					$already_paid[] = $order_id;
				}
			}

			// Paid meanwhile another way (cash, another attempt): flag it for a refund.
			if ( $already_paid ) {
				$wpdb->update( self::table_name(), array( 'note' => mb_substr( 'Some orders were already paid: ' . implode( ',', $already_paid ) . ' — check for a double payment.', 0, 255 ) ), array( 'id' => $payment['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::log( sprintf( 'Lab payment %s: orders %s were already paid — possible double payment.', $txn_id, implode( ',', $already_paid ) ) );
			}

			if ( $paid_orders ) {
				self::notify_paid( $paid_orders, $payment );
			}

			return self::STATUS_PAID;
		}

		if ( in_array( $status, self::FAILED_STATUSES, true ) ) {
			$wpdb->update( self::table_name(), array_merge( $extra, array( 'status' => self::STATUS_FAILED, 'updated_at' => $now ) ), array( 'id' => $payment['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			foreach ( $payment['order_ids'] as $order_id ) {
				Lab_Orders::mark_payment_failed( $order_id );
			}

			return self::STATUS_FAILED;
		}

		// Anything else (pending / processing): leave it.
		return $payment['status'];
	}

	/**
	 * Asks the gateway about an attempt and applies the answer.
	 *
	 * @param string $txn_id Transaction ID.
	 * @return string The attempt's status afterwards.
	 */
	public static function inquire_and_apply( $txn_id ) {
		$payment = self::find_by_txn( $txn_id );

		if ( ! $payment || self::STATUS_PENDING !== $payment['status'] ) {
			return $payment ? $payment['status'] : '';
		}

		$inquiry = Swich_Payment::inquire( $txn_id );

		if ( is_wp_error( $inquiry ) || ! isset( $inquiry['transaction']['transactionStatus'] ) ) {
			return $payment['status'];
		}

		$transaction = $inquiry['transaction'];
		$amount      = null;

		foreach ( array( 'amount', 'Amount', 'transactionAmount' ) as $key ) {
			if ( isset( $transaction[ $key ] ) && is_numeric( $transaction[ $key ] ) ) {
				$amount = (string) $transaction[ $key ];
				break;
			}
		}

		$gateway_order = '';

		foreach ( array( 'orderId', 'OrderId', 'orderID' ) as $key ) {
			if ( ! empty( $transaction[ $key ] ) ) {
				$gateway_order = (string) $transaction[ $key ];
				break;
			}
		}

		return self::apply_result( $txn_id, (string) $transaction['transactionStatus'], $gateway_order, $amount );
	}

	/* ---------------------------------------------------------------------
	 * Endpoints
	 * ------------------------------------------------------------------- */

	/**
	 * AJAX (logged-in) doctor_ak_lab_pay: a patient's "Pay now" for a
	 * booked order (and the rest of its booking). Returns the gateway URL.
	 *
	 * @return void
	 */
	public static function ajax_start() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$user_id  = get_current_user_id();
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$whole    = ! isset( $_POST['scope'] ) || 'order' !== sanitize_key( wp_unslash( $_POST['scope'] ) );
		$orders   = self::orders_to_pay( $order_id, $user_id, $whole );

		if ( empty( $orders ) ) {
			wp_send_json_error( array( 'message' => __( 'This booking can’t be paid online — it may already be paid. Please refresh the page.', 'doctor-ak-portal' ) ), 400 );
		}

		$url = self::start( $orders );

		if ( is_wp_error( $url ) ) {
			wp_send_json_error( array( 'message' => $url->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'url' => $url ) );
	}

	/**
	 * AJAX (anyone) doctor_ak_lab_pay_return: where Swich sends the browser
	 * back after paying. Confirms with the gateway (the callback may not be
	 * in yet), then shows the booking page with the result.
	 *
	 * @return void
	 */
	public static function handle_return() {
		// Swich may HTML-encode the redirect ("&amp;"), see Swich_Payment::return_query_params().
		$query = array();
		parse_str( str_replace( '&amp;', '&', isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '' ), $query ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value read below is sanitized.

		$txn     = isset( $query['t'] ) ? sanitize_text_field( (string) $query['t'] ) : '';
		$payment = self::owns( $txn ) ? self::find_by_txn( $txn ) : null;

		if ( ! $payment ) {
			wp_safe_redirect( \DoctorAKPortal\Frontend\Lab_Browse::landing_url() );
			exit;
		}

		$status = self::STATUS_PENDING === $payment['status'] ? self::inquire_and_apply( $txn ) : $payment['status'];
		$order  = Lab_Orders::find( (int) reset( $payment['order_ids'] ) );
		$result = self::STATUS_PAID === $status ? 'paid' : ( self::STATUS_FAILED === $status ? 'failed' : 'pending' );
		$url    = $order && '' !== $order['booking_ref'] ? \DoctorAKPortal\Frontend\Lab_Checkout::booking_url( $order['booking_ref'] ) : home_url( '/' );

		wp_safe_redirect( add_query_arg( 'dak_pay', $result, $url ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Refunds
	 * ------------------------------------------------------------------- */

	/**
	 * The paid online attempt that paid an order, or null.
	 *
	 * @param int $order_id Order ID.
	 * @return array|null
	 */
	public static function paid_attempt_for( $order_id ) {
		global $wpdb;

		$txn = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT txn_id FROM ' . self::table_name() . ' WHERE status IN (%s, %s) AND FIND_IN_SET(%d, order_ids) ORDER BY id DESC LIMIT 1', self::STATUS_PAID, self::STATUS_REFUNDED, (int) $order_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);

		return $txn ? self::find_by_txn( $txn ) : null;
	}

	/**
	 * Whether staff can refund an order online: cancelled, paid online, and
	 * the gateway order is known.
	 *
	 * @param array $order Decoded order.
	 * @return bool
	 */
	public static function can_refund( array $order ) {
		return Lab_Orders::STATUS_CANCELLED === $order['status']
			&& Lab_Orders::PAYMENT_PAID === $order['payment_status']
			&& Lab_Orders::METHOD_ONLINE === $order['payment_method']
			&& $order['total'] > 0;
	}

	/**
	 * Refunds one cancelled order's online payment through the gateway (a
	 * partial refund when the attempt paid several labs' orders).
	 *
	 * @param int    $order_id Order ID.
	 * @param string $reason   Reason given to the gateway.
	 * @return true|\WP_Error
	 */
	public static function refund_order( $order_id, $reason ) {
		global $wpdb;

		$order   = Lab_Orders::find( $order_id );
		$payment = $order ? self::paid_attempt_for( $order['id'] ) : null;

		if ( ! $order || ! self::can_refund( $order ) || ! $payment ) {
			return new \WP_Error( 'doctor_ak_lab_refund_invalid', __( 'Only a cancelled booking that was paid online can be refunded here.', 'doctor-ak-portal' ) );
		}

		if ( '' === (string) $payment['gateway_order_id'] ) {
			return new \WP_Error( 'doctor_ak_lab_refund_no_ref', __( 'The payment gateway’s reference for this payment is missing, so it can’t be refunded automatically. Please refund it from the Swich dashboard.', 'doctor-ak-portal' ) );
		}

		$amount = min( (float) $order['total'], $payment['amount'] - (float) $payment['refund_amount'] );

		if ( $amount <= 0 ) {
			return new \WP_Error( 'doctor_ak_lab_refund_done', __( 'This payment has already been refunded.', 'doctor-ak-portal' ) );
		}

		$result = Swich_Payment::refund( $payment['gateway_order_id'], '' !== trim( (string) $reason ) ? $reason : 'Lab booking cancelled', $amount );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$refunded = (float) $payment['refund_amount'] + $amount;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'refund_amount' => $refunded,
				'status'        => $refunded >= $payment['amount'] - 0.009 ? self::STATUS_REFUNDED : self::STATUS_PAID,
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => $payment['id'] )
		);

		Lab_Orders::mark_refunded( $order['id'], (string) $reason, get_current_user_id() );

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Notifications
	 * ------------------------------------------------------------------- */

	/**
	 * Tells the patient their online payment went through (portal bell and
	 * email), once per attempt.
	 *
	 * @param int[] $order_ids Orders just marked paid.
	 * @param array $payment   The attempt.
	 * @return void
	 */
	private static function notify_paid( array $order_ids, array $payment ) {
		$orders  = array_values( array_filter( array_map( array( Lab_Orders::class, 'find' ), $order_ids ) ) );
		$patient = $orders ? get_userdata( $orders[0]['patient_id'] ) : null;

		if ( ! $patient ) {
			return;
		}

		$ref   = '' !== $orders[0]['group_ref'] ? $orders[0]['group_ref'] : $orders[0]['booking_ref'];
		$money = Lab_Catalog::money( $payment['amount'] );

		Notification_Center::record_for(
			$patient->ID,
			Notification_Center::TYPE_LAB,
			/* translators: 1: amount, 2: booking number. */
			sprintf( __( 'Payment received: %1$s for lab booking %2$s. Thank you!', 'doctor-ak-portal' ), $money, $ref ),
			0
		);

		foreach ( $orders as $order ) {
			foreach ( Lab_Staff::active_ids_for_lab( (int) $order['lab_id'] ) as $lab_user_id ) {
				Notification_Center::record_for(
					$lab_user_id,
					Notification_Center::TYPE_LAB,
					/* translators: 1: booking number, 2: amount. */
					sprintf( __( 'Booking %1$s was paid online (%2$s) — nothing to collect.', 'doctor-ak-portal' ), $order['booking_ref'], Lab_Catalog::money( $order['total'] ) ),
					0
				);
			}
		}

		if ( ! Notifications::user_wants( $patient->ID, 'booking' ) ) {
			return;
		}

		$link = \DoctorAKPortal\Frontend\Lab_Checkout::booking_url( $orders[0]['booking_ref'] );

		Lab_Group_Bookings::email_patient(
			$patient,
			/* translators: 1: site name, 2: booking number. */
			sprintf( __( '[%1$s] Payment received — %2$s', 'doctor-ak-portal' ), Lab_Group_Bookings::site_name(), $ref ),
			array(
				'eyebrow'       => __( 'Payment received', 'doctor-ak-portal' ),
				'heading'       => __( 'Thanks — your lab tests are paid', 'doctor-ak-portal' ),
				'paragraphs'    => array( __( 'We’ve received your online payment. There’s nothing to pay at collection.', 'doctor-ak-portal' ) ),
				'details'       => array(
					array( __( 'Booking number', 'doctor-ak-portal' ), $ref ),
					array( __( 'Amount paid', 'doctor-ak-portal' ), $money ),
					array( __( 'Payment reference', 'doctor-ak-portal' ), $payment['txn_id'] ),
				),
				'details_title' => __( 'Your payment', 'doctor-ak-portal' ),
				'button'        => '' !== $link ? array( 'label' => __( 'View your booking', 'doctor-ak-portal' ), 'url' => $link ) : array(),
			)
		);
	}

	/**
	 * Logs a payment problem.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private static function log( $message ) {
		error_log( 'Doctor AK Portal: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- payment audit trail.
	}
}

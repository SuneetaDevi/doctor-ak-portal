<?php
/**
 * AJAX handlers behind Billing → Labs: create a lab settlement and mark it
 * Paid/Received, a lab's bookings for the "View bookings" panel, the lab
 * statement PDF, and adding bookings paid before labs were connected to
 * Billing. Same audience as the doctors' Billing (Settlement_Handler).
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Dashboard_Format;
use DoctorAKPortal\Includes\Lab_Ledger;
use DoctorAKPortal\Includes\Lab_Settlements;
use DoctorAKPortal\Includes\Lab_Statement_Pdf;
use DoctorAKPortal\Includes\Labs;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lab_Billing_Handler {

	/**
	 * Nonce action for the statement link (a GET, like the doctors' one).
	 *
	 * @var string
	 */
	const STATEMENT_NONCE_ACTION = 'doctor_ak_admin_lab_statement_download';

	/**
	 * The "Statement" link for one lab.
	 *
	 * @param int    $lab_id    Lab ID.
	 * @param string $date_from 'Y-m-d' or ''.
	 * @param string $date_to   'Y-m-d' or ''.
	 * @return string
	 */
	public static function statement_download_url( $lab_id, $date_from = '', $date_to = '' ) {
		return add_query_arg(
			array(
				'action'    => 'doctor_ak_admin_lab_statement_download',
				'lab_id'    => (int) $lab_id,
				'date_from' => $date_from,
				'date_to'   => $date_to,
				'nonce'     => wp_create_nonce( self::STATEMENT_NONCE_ACTION ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Nonce + Billing permission, or stops with a JSON error.
	 *
	 * @return void
	 */
	private function guard() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! Admin_Dashboard::staff_can( 'billing' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}
	}

	/**
	 * A 'Y-m-d' date from the request, or ''.
	 *
	 * @param array  $source $_POST or $_GET.
	 * @param string $key    Field.
	 * @return string
	 */
	private static function date_from_request( array $source, $key ) {
		$value = isset( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : '';

		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * AJAX: creates a settlement for a lab's outstanding bookings in a period.
	 *
	 * @return void
	 */
	public function handle_create() {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$lab_id = isset( $_POST['lab_id'] ) ? absint( wp_unslash( $_POST['lab_id'] ) ) : 0;
		$start  = self::date_from_request( $_POST, 'period_start' );
		$end    = self::date_from_request( $_POST, 'period_end' );
		$notes  = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		// phpcs:enable

		if ( ! $lab_id || ! Labs::find( $lab_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That lab could not be found.', 'doctor-ak-portal' ) ) );
		}

		if ( '' === $start || '' === $end || $start > $end ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a valid date range.', 'doctor-ak-portal' ) ) );
		}

		$result = Lab_Settlements::create( $lab_id, $start, $end, $notes, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Settlement created.', 'doctor-ak-portal' ), 'settlement_id' => $result ) );
	}

	/**
	 * AJAX: marks a lab settlement Paid (we paid the lab).
	 *
	 * @return void
	 */
	public function handle_mark_paid() {
		$this->resolve( 'mark_paid' );
	}

	/**
	 * AJAX: marks a lab settlement Received (the lab paid us).
	 *
	 * @return void
	 */
	public function handle_mark_received() {
		$this->resolve( 'mark_received' );
	}

	/**
	 * Shared implementation for handle_mark_paid()/handle_mark_received().
	 *
	 * @param string $method Lab_Settlements method: 'mark_paid' or 'mark_received'.
	 * @return void
	 */
	private function resolve( $method ) {
		$this->guard();

		$settlement_id = isset( $_POST['settlement_id'] ) ? absint( wp_unslash( $_POST['settlement_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$result        = Lab_Settlements::$method( $settlement_id, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Settlement updated.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * AJAX: one lab's outstanding (unsettled) bookings in the period, for
	 * the "View bookings" panel.
	 *
	 * @return void
	 */
	public function handle_details() {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$lab_id = isset( $_POST['lab_id'] ) ? absint( wp_unslash( $_POST['lab_id'] ) ) : 0;
		$from   = self::date_from_request( $_POST, 'date_from' );
		$to     = self::date_from_request( $_POST, 'date_to' );
		// phpcs:enable

		if ( ! $lab_id || ! Labs::find( $lab_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That lab could not be found.', 'doctor-ak-portal' ) ) );
		}

		$items = array_map(
			function ( $entry ) {
				return array(
					'ref'      => $entry['ref'],
					'patient'  => $entry['patient_name'],
					'date'     => Dashboard_Format::date( $entry['txn_date'], $entry['txn_date'] ),
					'refund'   => Lab_Ledger::ENTRY_REFUND === $entry['entry_type'],
					// "Reason: … · by Sara Ahmed" on a refund row, else ''.
					'note'     => implode(
						' · ',
						array_filter(
							array(
								/* translators: %s: refund reason. */
								'' !== $entry['refund_reason'] ? sprintf( __( 'Reason: %s', 'doctor-ak-portal' ), $entry['refund_reason'] ) : '',
								/* translators: %s: staff name. */
								'' !== $entry['refunded_by_name'] ? sprintf( __( 'by %s', 'doctor-ak-portal' ), $entry['refunded_by_name'] ) : '',
							)
						)
					),
					'via'      => Lab_Ledger::BY_PLATFORM === $entry['collected_by'] ? __( 'Paid to the platform', 'doctor-ak-portal' ) : __( 'Paid to the lab', 'doctor-ak-portal' ),
					'gross'    => $entry['gross'],
					'platform' => $entry['platform_share'],
					'lab'      => $entry['lab_share'],
					'balance'  => $entry['balance'],
				);
			},
			Lab_Ledger::entries(
				array(
					'lab_id'    => $lab_id,
					'date_from' => $from,
					'date_to'   => $to,
				),
				true,
				500
			)
		);

		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * AJAX: adds bookings paid before labs were connected to Billing (the
	 * count the page showed comes from Lab_Ledger::backfill_preview()).
	 *
	 * @return void
	 */
	public function handle_backfill() {
		$this->guard();

		$result = Lab_Ledger::backfill();

		wp_send_json_success(
			array(
				/* translators: 1: number of bookings, 2: amount. */
				'message' => sprintf( _n( '%1$d booking (%2$s) added to Billing.', '%1$d bookings (%2$s) added to Billing.', $result['added'], 'doctor-ak-portal' ), $result['added'], Dashboard_Format::money( $result['gross'] ) ),
			)
		);
	}

	/**
	 * AJAX (GET): streams one lab's statement PDF for a period.
	 *
	 * @return void
	 */
	public function handle_download_statement() {
		if ( ! Admin_Dashboard::staff_can( 'billing' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}

		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::STATEMENT_NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		$lab_id = isset( $_GET['lab_id'] ) ? absint( wp_unslash( $_GET['lab_id'] ) ) : 0;
		$lab    = $lab_id ? Labs::find( $lab_id ) : null;

		if ( ! $lab ) {
			wp_die( esc_html__( 'That lab could not be found.', 'doctor-ak-portal' ) );
		}

		$from    = self::date_from_request( $_GET, 'date_from' );
		$to      = self::date_from_request( $_GET, 'date_to' );
		$filters = array(
			'lab_id'    => $lab_id,
			'date_from' => $from,
			'date_to'   => $to,
		);

		$period = '' !== $from || '' !== $to ? trim( $from . ' – ' . $to, ' –' ) : __( 'All time', 'doctor-ak-portal' );
		$bytes  = Lab_Statement_Pdf::build( $lab, Lab_Ledger::entries( $filters ), Lab_Ledger::balances( $filters ), $period );
		$number = sprintf( 'LSTMT-%04d-%s', $lab_id, gmdate( 'Ymd' ) );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $number . '.pdf"' );
		header( 'Content-Length: ' . strlen( $bytes ) );

		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw PDF bytes.

		exit;
	}
}

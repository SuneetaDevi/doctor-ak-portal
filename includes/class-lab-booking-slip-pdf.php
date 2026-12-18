<?php
/**
 * A lab-test booking's printable slip (PDF).
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Booking_Slip_Pdf
 *
 * The same stationery as the appointment slip (Pdf_Builder): booking number
 * and patient number at the top; the day, time and how the sample is given
 * large; patient, lab and (when a doctor suggested the tests) doctor; the
 * tests with their prices, the total and payment status; and how to
 * prepare. Printed from the booking confirmation page, the patient's Lab
 * Tests tab, Admin → Lab Tests → Orders and the lab portal.
 *
 * Who may print it (handle_print()): the patient it belongs to, clinic staff
 * with Lab Tests access, and staff of the lab doing the tests.
 */
class Lab_Booking_Slip_Pdf extends Pdf_Document {

	const AJAX_ACTION = 'doctor_ak_lab_slip';

	/**
	 * The slip's URL for an order (opens the PDF in a new tab).
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function url( $order_id ) {
		return add_query_arg(
			array(
				'action' => self::AJAX_ACTION,
				'order'  => (int) $order_id,
				'nonce'  => wp_create_nonce( self::AJAX_ACTION . '_' . (int) $order_id ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Whether an order has a slip to print (booked, collected, ready or a
	 * cancelled booking — not tests still to be booked).
	 *
	 * @param array $order Decoded order.
	 * @return bool
	 */
	public static function has_slip( array $order ) {
		return Lab_Orders::STATUS_SUGGESTED !== $order['status'] && $order['lab_id'] > 0;
	}

	/**
	 * Whether the current user may print this order's slip.
	 *
	 * @param array $order Decoded order.
	 * @return bool
	 */
	public static function can_print( array $order ) {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return false;
		}

		if ( $order['patient_id'] === $user_id ) {
			return true;
		}

		if ( class_exists( '\DoctorAKPortal\Frontend\Admin_Labs' ) && \DoctorAKPortal\Frontend\Admin_Labs::can_manage() ) {
			return true;
		}

		$lab = Lab_Staff::lab_for_user( $user_id );

		return $lab && (int) $lab['id'] === (int) $order['lab_id'];
	}

	/**
	 * AJAX (GET, logged in) doctor_ak_lab_slip: streams the slip as a PDF.
	 *
	 * @return void
	 */
	public static function handle_print() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$nonce    = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::AJAX_ACTION . '_' . $order_id ) ) {
			wp_die( esc_html__( 'This link has expired. Please go back, refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		$order = $order_id ? Lab_Orders::find( $order_id ) : null;

		if ( ! $order || ! self::has_slip( $order ) || ! self::can_print( $order ) ) {
			wp_die( esc_html__( 'This booking could not be found.', 'doctor-ak-portal' ) );
		}

		$bytes = self::build( $order );
		$name  = '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', $order['id'] );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $name ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $bytes ) );

		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw PDF bytes.
		exit;
	}

	/**
	 * Builds the slip.
	 *
	 * @param array $order Decoded order (Lab_Orders::find()).
	 * @return string Raw PDF bytes.
	 */
	public static function build( array $order ) {
		$ref     = '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', $order['id'] );
		$lab     = Labs::find( $order['lab_id'] );
		$patient = get_userdata( $order['patient_id'] );
		$name    = $patient ? trim( $patient->first_name . ' ' . $patient->last_name ) : '';
		$name    = '' !== $name ? $name : ( $patient ? $patient->display_name : __( 'Patient', 'doctor-ak-portal' ) );
		$phone   = '' !== $order['phone'] ? $order['phone'] : ( $patient ? (string) get_user_meta( $patient->ID, 'doctor_ak_phone_number', true ) : '' );
		$is_home = 'home' === $order['collection'];
		$day     = $order['preferred_date'] ? strtotime( $order['preferred_date'] . ' 00:00:00' ) : false;

		$pdf = new Pdf_Builder( __( 'Lab Booking Slip', 'doctor-ak-portal' ), $ref );

		$meta = array( array( __( 'Booking no.', 'doctor-ak-portal' ), $ref ) );

		if ( '' !== $order['group_ref'] && $order['group_ref'] !== $order['booking_ref'] ) {
			$meta[] = array( __( 'Part of', 'doctor-ak-portal' ), $order['group_ref'] );
		}

		$pdf->header(
			array_merge(
				$meta,
				Pdf_Builder::patient_number_row( (int) $order['patient_id'] ),
				array( array( __( 'Issued', 'doctor-ak-portal' ), date_i18n( 'd M Y' ) ) )
			)
		);

		$pdf->facts(
			array(
				array( __( 'Date', 'doctor-ak-portal' ), false !== $day ? date_i18n( 'D, d M Y', $day ) : '—' ),
				array( __( 'Time', 'doctor-ak-portal' ), '' !== $order['time_window_label'] ? $order['time_window_label'] : '—' ),
				array( __( 'Sample', 'doctor-ak-portal' ), $is_home ? __( 'Home collection', 'doctor-ak-portal' ) : __( 'Lab visit', 'doctor-ak-portal' ) ),
			)
		);

		$lab_lines = array( array( 'text' => $lab ? $lab['name'] : __( 'Lab', 'doctor-ak-portal' ), 'style' => 'strong' ) );

		if ( $is_home ) {
			$lab_lines[] = array( 'text' => __( 'Sample collected at:', 'doctor-ak-portal' ), 'style' => 'muted' );
			$lab_lines[] = array( 'text' => '' !== $order['address'] ? $order['address'] : '—', 'style' => 'body' );
		} elseif ( $lab ) {
			$place = Labs::place_label( $lab );

			if ( '' !== $place ) {
				$lab_lines[] = array( 'text' => $place, 'style' => 'body' );
			}
		}

		if ( $lab && '' !== (string) $lab['phone'] ) {
			$lab_lines[] = array( 'text' => $lab['phone'], 'style' => 'muted' );
		}

		$columns = array(
			array(
				'label' => __( 'Patient', 'doctor-ak-portal' ),
				'lines' => Pdf_Builder::patient_lines( $name, (int) $order['patient_id'], '', $phone ),
			),
			array(
				'label' => __( 'Lab', 'doctor-ak-portal' ),
				'lines' => $lab_lines,
			),
		);

		// Tests a doctor suggested at a visit: who asked for them.
		$doctor = $order['doctor_id'] > 0 ? get_userdata( $order['doctor_id'] ) : false;

		if ( $doctor ) {
			$doctor_name = trim( $doctor->first_name . ' ' . $doctor->last_name );
			$columns[]   = array(
				'label' => __( 'Suggested by', 'doctor-ak-portal' ),
				'lines' => Pdf_Builder::doctor_lines( (int) $doctor->ID, '' !== $doctor_name ? $doctor_name : $doctor->display_name ),
			);
		}

		$pdf->people( $columns );

		$pdf->section( __( 'Booking details', 'doctor-ak-portal' ), 60 );

		$payment = $order['payment_status_label'];

		if ( Lab_Orders::PAYMENT_PAID === $order['payment_status'] ) {
			$payment .= ' · ' . ( Lab_Orders::METHOD_ONLINE === $order['payment_method'] ? __( 'online', 'doctor-ak-portal' ) : __( 'at collection', 'doctor-ak-portal' ) );
		} elseif ( $order['total'] > 0 && Lab_Orders::PAYMENT_REFUNDED !== $order['payment_status'] ) {
			$payment .= ' · ' . __( 'pay at collection (or online from the patient portal)', 'doctor-ak-portal' );
		}

		$pdf->details(
			array(
				array( __( 'Booking status', 'doctor-ak-portal' ), $order['status_label'], 'strong' ),
				array( __( 'Payment', 'doctor-ak-portal' ), $payment ),
				array( __( 'Payment reference', 'doctor-ak-portal' ), Lab_Orders::METHOD_ONLINE === $order['payment_method'] ? $order['payment_ref'] : '' ),
				array( __( 'Health package', 'doctor-ak-portal' ), $order['package_name'] ),
				array( __( 'Notes for the lab', 'doctor-ak-portal' ), $order['patient_notes'] ),
			)
		);

		// The tests and what each costs (a package's tests are in its price).
		$rows = array();

		if ( '' !== $order['package_name'] ) {
			$rows[] = array(
				'cells' => array(
					array( 'text' => $order['package_name'], 'sub' => __( 'Health package', 'doctor-ak-portal' ) ),
					Dashboard_Format::money( $order['package_price'] ),
				),
			);
		}

		foreach ( $order['items'] as $item ) {
			$in_package = '' !== $order['package_name'] && $item['price'] <= 0;

			$rows[] = array(
				'cells' => array(
					array( 'text' => $item['test_name'], 'sub' => $in_package ? __( 'In the package', 'doctor-ak-portal' ) : '' ),
					$in_package ? '—' : Dashboard_Format::money( $item['price'] ),
				),
			);
		}

		if ( $order['home_fee'] > 0 ) {
			$rows[] = array(
				'cells' => array(
					array( 'text' => __( 'Home collection fee', 'doctor-ak-portal' ), 'sub' => '' ),
					Dashboard_Format::money( $order['home_fee'] ),
				),
			);
		}

		$pdf->space( 4 );
		$pdf->table(
			array(
				array( 'label' => __( 'Test', 'doctor-ak-portal' ), 'width' => null ),
				array( 'label' => __( 'Amount', 'doctor-ak-portal' ), 'width' => 120, 'align' => 'right' ),
			),
			$rows
		);

		$paid = Lab_Orders::PAYMENT_PAID === $order['payment_status'];

		$pdf->totals(
			array(
				array( __( 'Total', 'doctor-ak-portal' ), Dashboard_Format::money( $order['total'] ), 'strong' ),
				array( __( 'Amount paid', 'doctor-ak-portal' ), Dashboard_Format::money( $paid ? $order['total'] : 0 ) ),
				array( __( 'Balance due', 'doctor-ak-portal' ), Dashboard_Format::money( $paid || Lab_Orders::PAYMENT_REFUNDED === $order['payment_status'] ? 0 : $order['total'] ) ),
			)
		);

		// How to prepare (from the catalog), once per test.
		$prep = array();

		foreach ( Lab_Tests::find_many( wp_list_pluck( $order['items'], 'test_id' ) ) as $test ) {
			if ( '' !== trim( (string) $test['preparation'] ) ) {
				$prep[] = $test['name'] . ': ' . $test['preparation'];
			}
		}

		if ( $prep ) {
			$pdf->section( __( 'Before your tests', 'doctor-ak-portal' ) );

			foreach ( $prep as $line ) {
				$pdf->list_item( '•', $line );
			}
		}

		$pdf->section( __( 'On the day', 'doctor-ak-portal' ) );
		$pdf->paragraph(
			$is_home
				? __( 'Please be at the address above at the booked time. The lab may call you to confirm. Results will be in your patient portal as soon as they are ready.', 'doctor-ak-portal' )
				: __( 'Please bring this slip (or your booking number) to the lab at the booked time. Results will be in your patient portal as soon as they are ready.', 'doctor-ak-portal' )
		);

		return $pdf->render();
	}
}

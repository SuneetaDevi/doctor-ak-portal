<?php
/**
 * Builds one lab's statement for a period — every paid booking (and
 * refund) with the platform's and the lab's share, who collected the
 * money, and what's owed either way — for Billing → Labs' "Statement".
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Statement_Pdf
 *
 * Same stationery as the doctors' statement (Pdf_Builder). The bookings
 * list is the whole period (settled or not); "Still outstanding" is only
 * what no settlement covers yet, the same figure Billing shows.
 */
class Lab_Statement_Pdf extends Pdf_Document {

	/**
	 * Money with a refund shown as "– PKR 2,500".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function signed_money( $amount ) {
		return $amount < 0 ? '– ' . Dashboard_Format::money( abs( $amount ) ) : Dashboard_Format::money( $amount );
	}

	/**
	 * Builds the PDF.
	 *
	 * @param array  $lab          Labs::find().
	 * @param array  $entries      Lab_Ledger::entries() for the lab and period.
	 * @param array  $balances     Lab_Ledger::balances() for the lab and period (unsettled).
	 * @param string $period_label e.g. '2026-11-01 – 2026-11-30', or 'All time'.
	 * @return string Raw PDF bytes.
	 */
	public static function build( array $lab, array $entries, array $balances, $period_label ) {
		$number = sprintf( 'LSTMT-%04d-%s', $lab['id'], gmdate( 'Ym' ) );
		$period = preg_replace_callback(
			'/\d{4}-\d{2}-\d{2}/',
			function ( $match ) {
				return Dashboard_Format::date( $match[0], $match[0] );
			},
			(string) $period_label
		);

		$pdf = new Pdf_Builder( __( 'Lab Statement', 'doctor-ak-portal' ), $number );

		$pdf->header(
			array(
				array( __( 'Statement no.', 'doctor-ak-portal' ), $number ),
				array( __( 'Period', 'doctor-ak-portal' ), $period ),
				array( __( 'Issued', 'doctor-ak-portal' ), date_i18n( 'd M Y' ) ),
			)
		);

		$totals = array(
			'bookings'      => 0,
			'gross'         => 0.0,
			'refunds'       => 0.0,
			'platform'      => 0.0,
			'lab'           => 0.0,
			'owed_to_lab'   => 0.0,
			'owed_by_lab'   => 0.0,
		);

		foreach ( $entries as $entry ) {
			$is_refund = Lab_Ledger::ENTRY_REFUND === $entry['entry_type'];

			$totals['bookings'] += $is_refund ? -1 : 1;
			$totals['gross']    += $is_refund ? 0 : $entry['gross'];
			$totals['refunds']  += $is_refund ? abs( $entry['gross'] ) : 0;
			$totals['platform'] += $entry['platform_share'];
			$totals['lab']      += $entry['lab_share'];

			if ( Lab_Ledger::BY_PLATFORM === $entry['collected_by'] ) {
				$totals['owed_to_lab'] += $entry['lab_share'];
			} else {
				$totals['owed_by_lab'] += $entry['platform_share'];
			}
		}

		$lab_lines = array( array( 'text' => $lab['name'], 'style' => 'strong' ) );
		$place     = Labs::place_label( $lab );

		if ( '' !== $place ) {
			$lab_lines[] = array( 'text' => $place, 'style' => 'body' );
		}

		if ( '' !== (string) $lab['phone'] ) {
			$lab_lines[] = array( 'text' => $lab['phone'], 'style' => 'muted' );
		}

		$bookings = max( 0, $totals['bookings'] );

		$pdf->people(
			array(
				array(
					'label' => __( 'Lab', 'doctor-ak-portal' ),
					'lines' => $lab_lines,
				),
				array(
					'label' => __( 'Statement period', 'doctor-ak-portal' ),
					'lines' => array(
						array( 'text' => $period, 'style' => 'strong' ),
						/* translators: %d: number of bookings. */
						array( 'text' => sprintf( _n( '%d paid booking', '%d paid bookings', $bookings, 'doctor-ak-portal' ), $bookings ), 'style' => 'muted' ),
					),
				),
			)
		);

		$pdf->section( __( 'Bookings', 'doctor-ak-portal' ), 60 );

		$rows = array();

		foreach ( $entries as $entry ) {
			$is_refund = Lab_Ledger::ENTRY_REFUND === $entry['entry_type'];
			$rows[]    = array(
				'cells' => array(
					Dashboard_Format::date( $entry['txn_date'], $entry['txn_date'] ),
					array(
						'text' => $entry['ref'],
						'sub'  => implode(
							' · ',
							array_filter(
								array(
									$entry['patient_name'],
									$is_refund ? ( '' !== $entry['refund_reason'] ? sprintf( /* translators: %s: refund reason. */ __( 'Refund: %s', 'doctor-ak-portal' ), $entry['refund_reason'] ) : __( 'Refund', 'doctor-ak-portal' ) ) : '',
								)
							)
						),
					),
					Lab_Ledger::BY_PLATFORM === $entry['collected_by'] ? __( 'Platform', 'doctor-ak-portal' ) : __( 'Lab', 'doctor-ak-portal' ),
					self::signed_money( $entry['gross'] ),
					self::signed_money( $entry['platform_share'] ),
					self::signed_money( $entry['lab_share'] ),
				),
			);
		}

		if ( empty( $rows ) ) {
			$pdf->paragraph( __( 'No paid bookings in this period.', 'doctor-ak-portal' ), 'muted' );
		} else {
			$pdf->table(
				array(
					array( 'label' => __( 'Date', 'doctor-ak-portal' ), 'width' => 64 ),
					array( 'label' => __( 'Booking', 'doctor-ak-portal' ), 'width' => null ),
					array( 'label' => __( 'Paid to', 'doctor-ak-portal' ), 'width' => 62 ),
					array( 'label' => __( 'Total', 'doctor-ak-portal' ), 'width' => 76, 'align' => 'right' ),
					array( 'label' => __( 'Platform', 'doctor-ak-portal' ), 'width' => 76, 'align' => 'right' ),
					array( 'label' => __( 'Lab', 'doctor-ak-portal' ), 'width' => 76, 'align' => 'right' ),
				),
				$rows
			);
		}

		$summary = array( array( __( 'Gross collected', 'doctor-ak-portal' ), Dashboard_Format::money( $totals['gross'] ) ) );

		if ( $totals['refunds'] > 0 ) {
			$summary[] = array( __( 'Refunded', 'doctor-ak-portal' ), self::signed_money( -$totals['refunds'] ) );
		}

		$summary[] = array( __( 'Platform share', 'doctor-ak-portal' ), self::signed_money( $totals['platform'] ) );
		$summary[] = array( __( 'Lab share', 'doctor-ak-portal' ), self::signed_money( $totals['lab'] ) );
		$summary[] = array( __( 'Paid to platform: owed to lab', 'doctor-ak-portal' ), self::signed_money( $totals['owed_to_lab'] ), 'muted' );
		$summary[] = array( __( 'Paid to lab: owed to platform', 'doctor-ak-portal' ), self::signed_money( $totals['owed_by_lab'] ), 'muted' );

		$outstanding = isset( $balances[ (int) $lab['id'] ] ) ? $balances[ (int) $lab['id'] ]['balance'] : 0.0;

		if ( $outstanding > 0.009 ) {
			$label = __( 'Outstanding: payable to lab', 'doctor-ak-portal' );
		} elseif ( $outstanding < -0.009 ) {
			$label = __( 'Outstanding: payable by lab', 'doctor-ak-portal' );
		} else {
			$label = __( 'Outstanding', 'doctor-ak-portal' );
		}

		$summary[] = array( $label, Dashboard_Format::money( abs( $outstanding ) ), 'strong' );

		$pdf->totals( $summary );

		$pdf->paragraph( __( 'Paid to platform: the patient paid online or at our desk, so we hold the money and owe the lab its share. Paid to lab: the patient paid the lab, so the lab owes the platform its share. Outstanding is what no settlement covers yet.', 'doctor-ak-portal' ), 'muted' );

		return $pdf->render();
	}
}

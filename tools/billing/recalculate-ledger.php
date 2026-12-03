<?php
/**
 * Revenue ledger recalculation — DRY RUN BY DEFAULT.
 *
 * Re-works out the doctor/clinic split of already-posted revenue ledger rows
 * with the current rules (Revenue_Ledger::recalculated_breakdown() — the
 * same calculation new payments use) and prints, row by row, what is stored
 * now and what it would become, plus the before/after totals the Billing
 * screen shows. Nothing is written unless `mode=apply` is passed, and even
 * then a row that is already part of a settlement is never changed.
 *
 * Run it with WP-CLI from the WordPress root — on staging first:
 *
 *   wp eval-file wp-content/plugins/doctor-ak-portal/tools/billing/recalculate-ledger.php doctor=3273 from=2026-12-01 to=2026-12-01 clinic=loc:15
 *
 * Arguments (all optional):
 *   doctor=<user id>        Only this doctor's rows. Default: every doctor.
 *   from=YYYY-MM-DD         Visit date from. Default: no lower bound.
 *   to=YYYY-MM-DD           Visit date to. Default: no upper bound.
 *   clinic=loc:<id>|-1|<id> One physical clinic (loc:<clinic_location_id>, as in the Billing
 *                           screen's URL), -1 for video consultations only, or one Clinics row ID.
 *                           Default: every clinic and video.
 *   fee=keep|current        keep (default): keep each row's stored platform fee.
 *                           current: work it out again — today's video fee settings for a video
 *                           appointment's own charge, and none on extra charges added at the visit.
 *   mode=dry-run|apply      dry-run (default): print only. apply: write the new amounts to the
 *                           unsettled rows that change, after saving a JSON backup of their old
 *                           values to the uploads folder.
 *
 * @package DoctorAKPortal\Tools
 */

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Clinics;
use DoctorAKPortal\Includes\Encounter_Bill_Items;
use DoctorAKPortal\Includes\Revenue_Calculator;
use DoctorAKPortal\Includes\Revenue_Ledger;
use DoctorAKPortal\Includes\Revenue_Split;
use DoctorAKPortal\Includes\Services;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit; // Command line only — never reachable from the web.
}

$dak_args = array(
	'doctor' => 0,
	'from'   => '',
	'to'     => '',
	'clinic' => '',
	'fee'    => 'keep',
	'mode'   => 'dry-run',
);

foreach ( (array) $args as $dak_arg ) {
	$dak_parts = explode( '=', (string) $dak_arg, 2 );

	if ( 2 !== count( $dak_parts ) || ! array_key_exists( $dak_parts[0], $dak_args ) ) {
		WP_CLI::error( sprintf( 'Unknown argument "%s". Expected key=value with key one of: %s.', $dak_arg, implode( ', ', array_keys( $dak_args ) ) ) );
	}

	$dak_args[ $dak_parts[0] ] = trim( $dak_parts[1] );
}

if ( ! in_array( $dak_args['fee'], array( 'keep', 'current' ), true ) ) {
	WP_CLI::error( 'fee must be keep or current.' );
}

if ( ! in_array( $dak_args['mode'], array( 'dry-run', 'apply' ), true ) ) {
	WP_CLI::error( 'mode must be dry-run or apply.' );
}

foreach ( array( 'from', 'to' ) as $dak_key ) {
	if ( '' !== $dak_args[ $dak_key ] && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dak_args[ $dak_key ] ) ) {
		WP_CLI::error( sprintf( '%s must be YYYY-MM-DD.', $dak_key ) );
	}
}

// Same clinic filter shapes the Billing screen passes to the ledger.
$dak_clinic_filter = '';

if ( '-1' === $dak_args['clinic'] ) {
	$dak_clinic_filter = -1;
} elseif ( preg_match( '/^loc:(\d+)$/', $dak_args['clinic'], $dak_m ) ) {
	$dak_clinic_filter = wp_list_pluck( Clinics::get_by_clinic_location( (int) $dak_m[1] ), 'id' );

	if ( empty( $dak_clinic_filter ) ) {
		WP_CLI::error( sprintf( 'No clinic rows at clinic location %d.', (int) $dak_m[1] ) );
	}
} elseif ( ctype_digit( $dak_args['clinic'] ) ) {
	$dak_clinic_filter = (int) $dak_args['clinic'];
} elseif ( '' !== $dak_args['clinic'] ) {
	WP_CLI::error( 'clinic must be loc:<id>, -1 or a clinic row ID.' );
}

$dak_doctor_id = (int) $dak_args['doctor'];
$dak_keep_fee  = 'keep' === $dak_args['fee'];
$dak_apply     = 'apply' === $dak_args['mode'];

$dak_money = function ( $n ) {
	return number_format( (float) $n, 2 );
};

$dak_clinic_label = function ( $clinic_id ) {
	static $names = array();

	if ( 0 === (int) $clinic_id ) {
		return 'Video';
	}

	if ( ! isset( $names[ $clinic_id ] ) ) {
		$clinic               = Clinics::find( (int) $clinic_id );
		$names[ $clinic_id ] = $clinic ? $clinic['name'] . ' (loc:' . (int) $clinic['clinic_location_id'] . ')' : 'Clinic #' . (int) $clinic_id;
	}

	return $names[ $clinic_id ];
};

WP_CLI::line( str_repeat( '=', 100 ) );
WP_CLI::line( sprintf( 'Revenue ledger recalculation — %s', $dak_apply ? 'APPLY (writes unsettled rows)' : 'DRY RUN (nothing is written)' ) );
WP_CLI::line( sprintf( 'Scope: doctor=%s  from=%s  to=%s  clinic=%s  fee=%s', $dak_doctor_id ? $dak_doctor_id : 'all', '' !== $dak_args['from'] ? $dak_args['from'] : '—', '' !== $dak_args['to'] ? $dak_args['to'] : '—', '' !== $dak_args['clinic'] ? $dak_args['clinic'] : 'all', $dak_args['fee'] ) );

$dak_fee = Revenue_Calculator::video_platform_fee_settings();
WP_CLI::line( sprintf( 'Video platform fee settings today: %s%% + PKR %s flat', $dak_money( $dak_fee['percent'] ), $dak_money( $dak_fee['flat'] ) ) );

// The doctor's own settings, so every "correct share" below can be checked by hand.
if ( $dak_doctor_id > 0 ) {
	$dak_split = Revenue_Split::get_for_doctor( $dak_doctor_id );
	WP_CLI::line( sprintf( 'Doctor %d: model=%s  default share=%s%%  video share=%s%%', $dak_doctor_id, $dak_split['payment_model'], $dak_money( $dak_split['doctor_share_percent'] ), $dak_money( Revenue_Split::video_share_percent( $dak_doctor_id ) ) ) );

	foreach ( Services::get_for_doctor( $dak_doctor_id ) as $dak_service ) {
		$dak_overrides = array();

		foreach ( $dak_service['clinic_shares'] as $dak_loc => $dak_pct ) {
			$dak_overrides[] = 'loc:' . $dak_loc . '=' . $dak_money( $dak_pct ) . '%';
		}

		WP_CLI::line(
			sprintf(
				'  service #%d %-28s %-6s PKR %-10s share=%-8s clinic overrides: %s',
				$dak_service['id'],
				'"' . $dak_service['name'] . '"',
				$dak_service['type'],
				$dak_money( $dak_service['charge'] ),
				null === $dak_service['doctor_share_percent'] ? '(default)' : $dak_money( $dak_service['doctor_share_percent'] ) . '%',
				$dak_overrides ? implode( ', ', $dak_overrides ) : 'none'
			)
		);
	}
}

WP_CLI::line( str_repeat( '=', 100 ) );

$dak_rows = Revenue_Ledger::all_flat_for_admin(
	array(
		'doctor_id' => $dak_doctor_id,
		'clinic_id' => $dak_clinic_filter,
		'date_from' => $dak_args['from'],
		'date_to'   => $dak_args['to'],
		'number'    => 1000000,
	)
);

// Oldest first reads more naturally in a report.
$dak_rows = array_reverse( $dak_rows );

$dak_totals = array(
	'before' => array( 'gross' => 0.0, 'fee' => 0.0, 'doctor' => 0.0, 'clinic' => 0.0, 'outstanding' => 0.0 ),
	'after'  => array( 'gross' => 0.0, 'fee' => 0.0, 'doctor' => 0.0, 'clinic' => 0.0, 'outstanding' => 0.0 ),
);
$dak_visits  = array();
$dak_changes = array();
$dak_counts  = array( 'changed' => 0, 'unchanged' => 0, 'settled' => 0, 'skipped' => 0, 'missing' => 0 );

foreach ( $dak_rows as $dak_row ) {
	$dak_is_refund = Revenue_Ledger::TRANSACTION_REFUND === $dak_row['transaction_type'];
	$dak_settled   = $dak_row['settlement_id'] > 0;
	$dak_new       = $dak_settled ? null : Revenue_Ledger::recalculated_breakdown( $dak_row, $dak_keep_fee );
	$dak_note      = '';

	// What the row would hold afterwards: its new split, or unchanged.
	$dak_after = array(
		'share_percent' => $dak_row['share_percent'],
		'platform_fee'  => $dak_row['platform_fee'],
		'doctor_amount' => $dak_row['doctor_amount'],
		'clinic_amount' => $dak_row['clinic_amount'],
		'net_amount'    => $dak_row['net_amount'],
		'direction'     => $dak_row['direction'],
	);

	if ( $dak_settled ) {
		$dak_note = 'SKIP — already settled (#' . $dak_row['settlement_id'] . '), never changed';
		++$dak_counts['settled'];
	} elseif ( null === $dak_new ) {
		$dak_note = 'SKIP — refund/reversal row, mirrors its original';
		++$dak_counts['skipped'];
	} elseif ( is_wp_error( $dak_new ) ) {
		$dak_note = 'SKIP — ' . $dak_new->get_error_message();
		++$dak_counts['missing'];
	} else {
		$dak_after = array(
			'share_percent' => round( $dak_new['share_percent'], 2 ),
			'platform_fee'  => round( $dak_new['platform_fee'], 2 ),
			'doctor_amount' => round( $dak_new['doctor_amount'], 2 ),
			'clinic_amount' => round( $dak_new['clinic_amount'], 2 ),
			'net_amount'    => round( $dak_new['net_amount'], 2 ),
			'direction'     => $dak_new['direction'],
		);

		$dak_changed = false;

		foreach ( $dak_after as $dak_key => $dak_value ) {
			if ( 'direction' === $dak_key ? $dak_value !== $dak_row[ $dak_key ] : abs( $dak_value - $dak_row[ $dak_key ] ) >= 0.005 ) {
				$dak_changed = true;
			}
		}

		if ( $dak_changed ) {
			$dak_note                       = 'CHANGE';
			$dak_changes[ $dak_row['id'] ] = array(
				'before' => $dak_row,
				'after'  => $dak_after,
			);
			++$dak_counts['changed'];
		} else {
			$dak_note = 'ok — already correct';
			++$dak_counts['unchanged'];
		}
	}

	// Totals, the way the Billing screen adds them up: the cards count
	// every non-refund row; "outstanding" is the net of the unsettled ones.
	foreach ( array( 'before' => $dak_row, 'after' => $dak_after ) as $dak_side => $dak_values ) {
		if ( ! $dak_is_refund ) {
			$dak_totals[ $dak_side ]['gross']  += $dak_row['gross_amount'];
			$dak_totals[ $dak_side ]['fee']    += $dak_values['platform_fee'];
			$dak_totals[ $dak_side ]['doctor'] += $dak_values['doctor_amount'];
			$dak_totals[ $dak_side ]['clinic'] += $dak_values['clinic_amount'];
		}

		if ( ! $dak_settled ) {
			$dak_totals[ $dak_side ]['outstanding'] += $dak_values['net_amount'];
		}
	}

	if ( ! $dak_is_refund ) {
		$dak_visits[ Revenue_Ledger::visit_key( $dak_row ) ] = true;
	}

	// What the row was billed for — the facts the share is worked out from.
	$dak_context = '';

	if ( preg_match( '/^ENC-(\d+)-EXTRA$/', (string) $dak_row['reference'], $dak_m ) ) {
		$dak_lines = Revenue_Split::bill_item_lines( $dak_row['doctor_id'], Encounter_Bill_Items::for_encounter( (int) $dak_m[1] ) );
		$dak_bits  = array();

		foreach ( $dak_lines as $dak_line ) {
			$dak_bits[] = sprintf( '"%s" %s -> %s', $dak_line['description'], $dak_money( $dak_line['amount'] ), $dak_line['service_id'] > 0 ? 'service #' . $dak_line['service_id'] : 'no matching service (doctor default)' );
		}

		$dak_context = ( $dak_row['appointment_id'] > 0 ? 'extra charges on APT-' . $dak_row['appointment_id'] : 'walk-in bill' ) . ': ' . ( $dak_bits ? implode( '; ', $dak_bits ) : 'no bill items left' );
	} elseif ( $dak_row['appointment_id'] > 0 ) {
		$dak_appointment = Appointments::find( $dak_row['appointment_id'] );

		if ( $dak_appointment ) {
			$dak_context = sprintf(
				'appointment: type=%s payment=%s services=[%s] charge now=%s discount=%s%%',
				$dak_appointment['type'],
				$dak_appointment['payment_mode'],
				implode( ',', array_map( 'intval', (array) $dak_appointment['service_ids'] ) ),
				$dak_money( $dak_appointment['charge'] ),
				(int) $dak_appointment['discount_percent']
			);
		}
	}

	WP_CLI::line(
		sprintf(
			'#%-6d %s  %-18s %-40s %-22s gross %12s  %s',
			$dak_row['id'],
			$dak_row['transaction_date'],
			$dak_row['reference'],
			$dak_clinic_label( $dak_row['clinic_id'] ),
			mb_strimwidth( (string) $dak_row['description'], 0, 22, '…' ),
			$dak_money( $dak_row['gross_amount'] ),
			$dak_row['is_legacy'] ? '[legacy]' : ''
		)
	);

	if ( '' !== $dak_context ) {
		WP_CLI::line( '        ' . $dak_context );
	}

	WP_CLI::line(
		sprintf(
			'        share %s%% -> %s%%   fee %s -> %s   doctor %s -> %s   clinic %s -> %s   net %s -> %s (%s -> %s)   %s',
			$dak_money( $dak_row['share_percent'] ),
			$dak_money( $dak_after['share_percent'] ),
			$dak_money( $dak_row['platform_fee'] ),
			$dak_money( $dak_after['platform_fee'] ),
			$dak_money( $dak_row['doctor_amount'] ),
			$dak_money( $dak_after['doctor_amount'] ),
			$dak_money( $dak_row['clinic_amount'] ),
			$dak_money( $dak_after['clinic_amount'] ),
			$dak_money( $dak_row['net_amount'] ),
			$dak_money( $dak_after['net_amount'] ),
			$dak_row['direction'],
			$dak_after['direction'],
			$dak_note
		)
	);
}

$dak_direction = function ( $balance ) {
	if ( $balance > 0.01 ) {
		return 'Payable to doctor';
	}

	return $balance < -0.01 ? 'Receivable from doctor' : 'Nothing due';
};

WP_CLI::line( str_repeat( '=', 100 ) );
WP_CLI::line( sprintf( 'Rows: %d (%d visits) — %d change, %d already correct, %d settled (left alone), %d refund/reversal, %d source missing', count( $dak_rows ), count( $dak_visits ), $dak_counts['changed'], $dak_counts['unchanged'], $dak_counts['settled'], $dak_counts['skipped'], $dak_counts['missing'] ) );
WP_CLI::line( sprintf( '%-34s %16s %16s', '', 'BEFORE', 'AFTER' ) );

foreach ( array( 'gross' => 'Gross collected', 'fee' => 'Platform / gateway fees', 'doctor' => "Doctors' total share", 'clinic' => 'Clinic share' ) as $dak_key => $dak_label ) {
	WP_CLI::line( sprintf( '%-34s %16s %16s', $dak_label, $dak_money( $dak_totals['before'][ $dak_key ] ), $dak_money( $dak_totals['after'][ $dak_key ] ) ) );
}

WP_CLI::line( sprintf( '%-34s %16s %16s', 'Outstanding (unsettled)', $dak_money( abs( $dak_totals['before']['outstanding'] ) ), $dak_money( abs( $dak_totals['after']['outstanding'] ) ) ) );
WP_CLI::line( sprintf( '%-34s %16s %16s', '', $dak_direction( $dak_totals['before']['outstanding'] ), $dak_direction( $dak_totals['after']['outstanding'] ) ) );

if ( ! $dak_apply ) {
	WP_CLI::success( 'Dry run only — nothing was written. Re-run with mode=apply to write the changes above.' );
	return;
}

if ( empty( $dak_changes ) ) {
	WP_CLI::success( 'Nothing to change.' );
	return;
}

// A backup of every row about to change, so it can be put back by hand.
$dak_upload = wp_upload_dir();
$dak_backup = trailingslashit( $dak_upload['basedir'] ) . 'dak-ledger-recalc-backup-' . gmdate( 'Ymd-His' ) . '.json';

if ( false === file_put_contents( $dak_backup, wp_json_encode( array_values( wp_list_pluck( $dak_changes, 'before' ) ), JSON_PRETTY_PRINT ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI tool writing its own backup file.
	WP_CLI::error( 'Could not write the backup file — nothing was changed.' );
}

WP_CLI::line( 'Backup of the old values: ' . $dak_backup );

global $wpdb;

$dak_written = 0;

foreach ( $dak_changes as $dak_id => $dak_change ) {
	// settlement_id = 0 and status = posted in the WHERE too: a row settled
	// or reversed since this run started is still never touched.
	$dak_result = $wpdb->update(
		Revenue_Ledger::table_name(),
		array(
			'share_percent' => number_format( $dak_change['after']['share_percent'], 2, '.', '' ),
			'platform_fee'  => number_format( $dak_change['after']['platform_fee'], 2, '.', '' ),
			'doctor_amount' => number_format( $dak_change['after']['doctor_amount'], 2, '.', '' ),
			'clinic_amount' => number_format( $dak_change['after']['clinic_amount'], 2, '.', '' ),
			'net_amount'    => number_format( $dak_change['after']['net_amount'], 2, '.', '' ),
			'direction'     => $dak_change['after']['direction'],
			'updated_at'    => current_time( 'mysql' ),
		),
		array(
			'id'            => (int) $dak_id,
			'settlement_id' => 0,
			'status'        => Revenue_Ledger::STATUS_POSTED,
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
		array( '%d', '%d', '%s' )
	);

	$dak_written += (int) $dak_result;
}

WP_CLI::success( sprintf( 'Updated %d of %d rows.', $dak_written, count( $dak_changes ) ) );

<?php
/**
 * DRY RUN: patient accounts that are probably the same person — same phone
 * number (digits only, last 10) and a similar name (e.g. "Aamash Altaf"
 * P-3524 / P-3737). Doesn't merge.
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/duplicate-patients.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Roles;

global $wpdb;

dak_cleanup_header( 'Likely duplicate patients (same phone + similar name; report only)' );

$patients = get_users(
	array(
		'role'   => Roles::PATIENT_ROLE,
		'number' => -1,
		'fields' => array( 'ID', 'display_name', 'user_email', 'user_registered' ),
	)
);

$appt_counts = array();
$rows        = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"SELECT pm.meta_value AS patient_id, COUNT(*) AS n FROM {$wpdb->postmeta} pm
		 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish'
		 GROUP BY pm.meta_value",
		'doctor_ak_appointment_patient_id',
		'dak_appointment'
	)
);

foreach ( $rows as $row ) {
	$appt_counts[ (int) $row->patient_id ] = (int) $row->n;
}

$by_phone = array();

foreach ( $patients as $patient ) {
	$digits = preg_replace( '/\D+/', '', (string) get_user_meta( $patient->ID, 'doctor_ak_phone_number', true ) );

	if ( strlen( $digits ) < 7 ) {
		continue;
	}

	$name = trim( get_user_meta( $patient->ID, 'first_name', true ) . ' ' . get_user_meta( $patient->ID, 'last_name', true ) );

	$patient->name                       = '' !== $name ? $name : $patient->display_name;
	$patient->norm                       = trim( preg_replace( '/[^a-z ]+/', '', strtolower( $patient->name ) ) );
	$by_phone[ substr( $digits, -10 ) ][] = $patient;
}

$found = 0;

foreach ( $by_phone as $phone => $list ) {
	if ( count( $list ) < 2 ) {
		continue;
	}

	// Within one phone number, keep only names that match another name
	// closely — families often share a phone, and those aren't duplicates.
	$keep = array();
	$n    = count( $list );

	for ( $i = 0; $i < $n; $i++ ) {
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$a = $list[ $i ]->norm;
			$b = $list[ $j ]->norm;
			similar_text( $a, $b, $percent );

			if ( '' !== $a && ( $a === $b || $percent >= 80 || levenshtein( $a, $b ) <= 2 ) ) {
				$keep[ $i ] = $list[ $i ];
				$keep[ $j ] = $list[ $j ];
			}
		}
	}

	if ( count( $keep ) < 2 ) {
		continue;
	}

	++$found;
	dak_cleanup_out( 'Phone …' . $phone . ':' );

	foreach ( $keep as $p ) {
		dak_cleanup_out( sprintf( '    %-8s %-30s %-32s appts:%-3d registered:%s', Appointments::patient_number( $p->ID ), $p->name, $p->user_email, isset( $appt_counts[ $p->ID ] ) ? $appt_counts[ $p->ID ] : 0, substr( $p->user_registered, 0, 10 ) ) );
	}
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d likely duplicate group(s) among %d patients. Nothing merged.', $found, count( $patients ) ) );

<?php
/**
 * DRY RUN: doctor accounts that look like duplicates (same normalised name),
 * with appointment counts so the one to keep is obvious. Doesn't merge.
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/duplicate-doctors.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Pmdc;
use DoctorAKPortal\Includes\Roles;

dak_cleanup_header( 'Duplicate doctors by normalised name (report only — no merge)' );

$doctors = get_users(
	array(
		'role'   => Roles::DOCTOR_ROLE,
		'number' => -1,
	)
);
$counts  = dak_cleanup_appointment_counts_by_doctor();
$groups  = array();

foreach ( $doctors as $doctor ) {
	$name = trim( get_metadata_raw( 'user', $doctor->ID, 'first_name', true ) . ' ' . get_metadata_raw( 'user', $doctor->ID, 'last_name', true ) );
	$name = '' !== $name ? $name : $doctor->display_name;
	$key  = dak_cleanup_norm( $name );

	if ( '' !== $key ) {
		$groups[ $key ][] = array( $doctor, $name );
	}
}

$found = 0;

foreach ( $groups as $key => $members ) {
	if ( count( $members ) < 2 ) {
		continue;
	}

	++$found;
	dak_cleanup_out( 'Group "' . $key . '":' );

	foreach ( $members as $member ) {
		list( $doctor, $name ) = $member;

		dak_cleanup_out(
			sprintf(
				'    #%-6d %-32s %-30s PMDC:%-10s %s appts:%d registered:%s',
				$doctor->ID,
				$name,
				$doctor->user_email,
				(string) get_user_meta( $doctor->ID, Pmdc::META_NUMBER, true ),
				'yes' === get_user_meta( $doctor->ID, 'doctor_ak_account_disabled', true ) ? '[DEACTIVATED]' : '[active]',
				isset( $counts[ $doctor->ID ] ) ? $counts[ $doctor->ID ] : 0,
				substr( $doctor->user_registered, 0, 10 )
			)
		);
	}
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d duplicate group(s) among %d doctors. Nothing merged.', $found, count( $doctors ) ) );

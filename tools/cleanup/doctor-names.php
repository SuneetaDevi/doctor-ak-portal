<?php
/**
 * DRY RUN: doctor names with title prefixes ("Dr.", "Prof Dr", …) or a PMDC
 * number typed into the name. Prints the stored value and what it would
 * become; also where a PMDC number would be moved to the PMDC field.
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/doctor-names.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Doctor_Name;
use DoctorAKPortal\Includes\Pmdc;
use DoctorAKPortal\Includes\Roles;

dak_cleanup_header( 'Doctor names: strip titles, move PMDC numbers to the PMDC field' );

$doctors = get_users(
	array(
		'role'   => Roles::DOCTOR_ROLE,
		'fields' => array( 'ID', 'display_name' ),
		'number' => -1,
	)
);

$changes = 0;

foreach ( $doctors as $doctor ) {
	$fields = array(
		'first_name'   => (string) get_metadata_raw( 'user', $doctor->ID, 'first_name', true ),
		'last_name'    => (string) get_metadata_raw( 'user', $doctor->ID, 'last_name', true ),
		'nickname'     => (string) get_metadata_raw( 'user', $doctor->ID, 'nickname', true ),
		'display_name' => (string) $doctor->display_name,
	);

	$lines = array();
	$pmdc  = '';

	foreach ( $fields as $key => $value ) {
		$split = Doctor_Name::extract_pmdc( $value );
		$new   = 'last_name' === $key ? $split['name'] : Doctor_Name::strip_title( $split['name'] );

		if ( '' !== $split['pmdc'] && '' === $pmdc ) {
			$pmdc = $split['pmdc'];
		}

		if ( $new !== $value ) {
			$lines[] = sprintf( '    %-12s "%s"  →  "%s"', $key, $value, $new );
		}
	}

	if ( '' !== $pmdc ) {
		$current = (string) get_metadata_raw( 'user', $doctor->ID, Pmdc::META_NUMBER, true );
		$lines[] = '' === $current
			? sprintf( '    %-12s (empty)  →  "%s"', 'PMDC field', $pmdc )
			: sprintf( '    %-12s already "%s" — name has "%s"; left as is (check by hand)', 'PMDC field', $current, $pmdc );
	}

	if ( $lines ) {
		++$changes;
		dak_cleanup_out( 'Doctor #' . $doctor->ID );
		array_map( 'dak_cleanup_out', $lines );
	}
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d of %d doctor accounts would change.', $changes, count( $doctors ) ) );
dak_cleanup_out( 'Note: names already DISPLAY cleaned (Doctor_Name filter), and are cleaned on the next save.' );

<?php
/**
 * DRY RUN: master clinic locations that look like duplicates
 * ("Hilal-e-Ahmer" / "Hilal e Ahmer", "Aga Khan" / "Agha Khan"), with the
 * doctors and session rows attached to each, so you can pick the one to keep.
 *
 * Matches: same normalised name in the same city, or names within 2
 * letters of each other (typos) in the same city.
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/duplicate-clinics.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Clinics;

global $wpdb;

dak_cleanup_header( 'Duplicate clinic locations (report only — no merge)' );

$loc_table    = Clinic_Locations::table_name();
$clinic_table = Clinics::table_name();

$locations = $wpdb->get_results( "SELECT id, country, city, area, name, address, phone FROM {$loc_table} ORDER BY city, name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$sessions  = $wpdb->get_results( "SELECT id, doctor_id, clinic_location_id, name FROM {$clinic_table} WHERE type = 'physical'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$attached = array();

foreach ( $sessions as $row ) {
	$attached[ (int) $row->clinic_location_id ][] = $row;
}

// Union-find over locations in the same city.
$parent = array();
$find   = function ( $id ) use ( &$parent, &$find ) {
	return $parent[ $id ] === $id ? $id : ( $parent[ $id ] = $find( $parent[ $id ] ) );
};

$by_city = array();

foreach ( $locations as $loc ) {
	$parent[ (int) $loc->id ]          = (int) $loc->id;
	$loc->norm                         = dak_cleanup_norm( $loc->name );
	$by_city[ strtolower( trim( $loc->city ) ) ][] = $loc;
}

foreach ( $by_city as $list ) {
	$n = count( $list );

	for ( $i = 0; $i < $n; $i++ ) {
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$a = $list[ $i ]->norm;
			$b = $list[ $j ]->norm;

			if ( '' === $a || '' === $b ) {
				continue;
			}

			$same = $a === $b
				|| ( strlen( $a ) > 5 && levenshtein( $a, $b ) <= 2 )
				|| ( strlen( $a ) > 8 && strlen( $b ) > 8 && ( 0 === strpos( $a, $b ) || 0 === strpos( $b, $a ) ) );

			if ( $same ) {
				$parent[ $find( (int) $list[ $i ]->id ) ] = $find( (int) $list[ $j ]->id );
			}
		}
	}
}

$groups = array();

foreach ( $locations as $loc ) {
	$groups[ $find( (int) $loc->id ) ][] = $loc;
}

$found = 0;

foreach ( $groups as $members ) {
	if ( count( $members ) < 2 ) {
		continue;
	}

	++$found;
	dak_cleanup_out( 'Group (' . $members[0]->city . '):' );

	foreach ( $members as $loc ) {
		$rows = isset( $attached[ (int) $loc->id ] ) ? $attached[ (int) $loc->id ] : array();

		dak_cleanup_out( sprintf( '    Location #%-5d "%s" — %s | area: %s | phone: %s | %d doctor session row(s)', $loc->id, $loc->name, '' !== $loc->address ? $loc->address : '(no address)', '' !== $loc->area ? $loc->area : '-', '' !== $loc->phone ? $loc->phone : '-', count( $rows ) ) );

		foreach ( $rows as $row ) {
			dak_cleanup_out( sprintf( '        session row #%d — %s', $row->id, dak_cleanup_doctor_name( $row->doctor_id ) ) );
		}
	}
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d likely duplicate group(s) among %d clinic locations. Nothing merged.', $found, count( $locations ) ) );

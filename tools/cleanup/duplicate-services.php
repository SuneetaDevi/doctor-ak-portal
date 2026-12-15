<?php
/**
 * DRY RUN: duplicate services per doctor (same name ignoring case/spaces,
 * e.g. "ENDOSCOPY" 35,000 vs "Endoscopy" 31,500), and services with no
 * price ("reports" with charge 0 and no per-clinic charge).
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/duplicate-services.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Services;

global $wpdb;

dak_cleanup_header( 'Duplicate services per doctor + clinic, and services with no price' );

$table    = Services::table_name();
$services = $wpdb->get_results( "SELECT id, doctor_id, type, name, charge, active, clinic_charges FROM {$table} ORDER BY doctor_id, name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$groups   = array();
$no_price = array();

foreach ( $services as $service ) {
	// clinic_charges maps clinic location ID → this doctor's price there.
	$charges    = array_filter( array_map( 'floatval', (array) json_decode( (string) $service->clinic_charges, true ) ) );
	$clinic_ids = array_map( 'intval', array_keys( (array) json_decode( (string) $service->clinic_charges, true ) ) );
	sort( $clinic_ids );

	$service->clinics = $clinic_ids ? implode( ',', $clinic_ids ) : 'all';
	$service->charges = $charges;

	// Same doctor, same visit type, same normalised name. Clinic overlap
	// is shown per row — a different clinic list is still worth a look.
	$key              = $service->doctor_id . '|' . $service->type . '|' . strtolower( preg_replace( '/[^a-z0-9]+/i', '', $service->name ) );
	$groups[ $key ][] = $service;

	if ( (float) $service->charge <= 0 && ! $charges ) {
		$no_price[] = $service;
	}
}

$found = 0;

dak_cleanup_out( '--- Duplicate names for the same doctor ---' );

foreach ( $groups as $members ) {
	if ( count( $members ) < 2 ) {
		continue;
	}

	++$found;
	dak_cleanup_out( dak_cleanup_doctor_name( $members[0]->doctor_id ) . ' — ' . $members[0]->type . ':' );

	foreach ( $members as $s ) {
		dak_cleanup_out( sprintf( '    service #%-6d "%s"  Rs %s  clinics:%s  clinic prices:%s  %s', $s->id, $s->name, number_format( (float) $s->charge ), $s->clinics, $s->charges ? implode( '/', array_map( 'number_format', $s->charges ) ) : '-', $s->active ? 'active' : 'inactive' ) );
	}
}

dak_cleanup_out( sprintf( '%d duplicate group(s).', $found ) );
dak_cleanup_out();
dak_cleanup_out( '--- Services with no price (charge 0, no per-clinic charge) ---' );

foreach ( $no_price as $s ) {
	dak_cleanup_out( sprintf( '    service #%-6d "%s" — %s (%s, %s)', $s->id, $s->name, dak_cleanup_doctor_name( $s->doctor_id ), $s->type, $s->active ? 'active' : 'inactive' ) );
}

dak_cleanup_out( sprintf( '%d service(s) with no price. Nothing changed.', count( $no_price ) ) );

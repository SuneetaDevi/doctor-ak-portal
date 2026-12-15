<?php
/**
 * DRY RUN: master clinic locations with no latitude/longitude (they can't
 * show on maps or "near me" sorting). Lists them with their address so the
 * coordinates can be filled in. Doesn't geocode or write anything.
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/clinics-missing-coordinates.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Clinics;

global $wpdb;

dak_cleanup_header( 'Clinic locations missing coordinates' );

$loc_table    = Clinic_Locations::table_name();
$clinic_table = Clinics::table_name();

$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"SELECT l.id, l.city, l.area, l.name, l.address,
	        COUNT(DISTINCT c.doctor_id) AS doctors
	 FROM {$loc_table} l
	 LEFT JOIN {$clinic_table} c ON c.clinic_location_id = l.id AND c.type = 'physical'
	 WHERE l.latitude IS NULL OR l.longitude IS NULL OR (l.latitude = 0 AND l.longitude = 0)
	 GROUP BY l.id
	 ORDER BY doctors DESC, l.city, l.name" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
);

$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$loc_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

foreach ( $rows as $row ) {
	$address = implode( ', ', array_filter( array_map( 'trim', array( $row->address, $row->area, $row->city ) ) ) );

	dak_cleanup_out( sprintf( '    #%-5d %-40s %-50s doctors:%d', $row->id, $row->name, '' !== $address ? $address : '(no address)', $row->doctors ) );
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d of %d clinic locations have no coordinates (sorted by doctors attached). Nothing changed.', count( $rows ), $total ) );

<?php
/**
 * DRY RUN: active doctors offering video consultations with no video price
 * set (their video consultation shows as "Free").
 *
 * wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/doctors-without-video-price.php
 *
 * @package DoctorAKPortal
 */

require __DIR__ . '/_bootstrap.php';

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Clinics;
use DoctorAKPortal\Includes\Video_Pricing;

global $wpdb;

dak_cleanup_header( 'Active doctors with no video consultation price ("Free")' );

$clinic_table = Clinics::table_name();
$with_video   = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT doctor_id FROM {$clinic_table} WHERE type = 'video'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$counts       = dak_cleanup_appointment_counts_by_doctor();
$found        = 0;
$doctors      = Appointments::active_doctor_options();

foreach ( $doctors as $doctor_id => $name ) {
	$pricing = Video_Pricing::effective_price_for_doctor( $doctor_id );

	if ( (float) $pricing['base_price'] > 0 ) {
		continue;
	}

	++$found;
	dak_cleanup_out( sprintf( '    %-44s video sessions:%-3s appts:%d', dak_cleanup_doctor_name( $doctor_id ), in_array( (int) $doctor_id, $with_video, true ) ? 'yes' : 'no', isset( $counts[ $doctor_id ] ) ? $counts[ $doctor_id ] : 0 ) );
}

dak_cleanup_out();
dak_cleanup_out( sprintf( '%d of %d active doctors have no video price. Nothing changed.', $found, count( $doctors ) ) );
dak_cleanup_out( '"video sessions: yes" = bookable for video right now at the "Free" price — fix those first.' );

// ---------------------------------------------------------------------------
// Homepage "up to N% off" check (#19): the homepage figure is the biggest
// video discount running now (price set, not expired) among active doctors
// with a video clinic. List those, then look for a hard-coded "50%" in page
// / Elementor content, which the plugin doesn't control.
// ---------------------------------------------------------------------------

dak_cleanup_out();
dak_cleanup_out( '--- Video discounts running now (what the homepage "up to N% off" uses) ---' );

$best = 0;

foreach ( $doctors as $doctor_id => $name ) {
	$percent = Video_Pricing::active_discount_percent( $doctor_id );

	if ( $percent <= 0 ) {
		continue;
	}

	$has_video = in_array( (int) $doctor_id, $with_video, true );
	$best      = $has_video ? max( $best, $percent ) : $best;
	$pricing   = Video_Pricing::effective_price_for_doctor( $doctor_id );

	dak_cleanup_out( sprintf( '    %-44s %3d%%  Rs %s → Rs %s  ends:%s  video clinic:%s', dak_cleanup_doctor_name( $doctor_id ), $percent, number_format( (float) $pricing['base_price'] ), number_format( (float) $pricing['final_price'] ), '' !== $pricing['discount_ends_at'] ? $pricing['discount_ends_at'] : 'never', $has_video ? 'yes' : 'no (not counted)' ) );
}

dak_cleanup_out( sprintf( 'Homepage should say: %s', $best > 0 ? 'up to ' . $best . '% off' : 'no video offer (slide hidden)' ) );
dak_cleanup_out();
dak_cleanup_out( '--- Hard-coded "50%" in published page content / Elementor data ---' );

$hits = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"SELECT p.ID, p.post_title, p.post_type, 'content' AS src FROM {$wpdb->posts} p
	 WHERE p.post_status = 'publish' AND p.post_type IN ('page','post','elementor_library','wp_block','wp_template_part') AND p.post_content LIKE '%50\\%%'
	 UNION
	 SELECT p.ID, p.post_title, p.post_type, pm.meta_key AS src FROM {$wpdb->postmeta} pm
	 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
	 WHERE pm.meta_key = '_elementor_data' AND p.post_status = 'publish' AND pm.meta_value LIKE '%50\\%%'"
);

foreach ( $hits as $hit ) {
	dak_cleanup_out( sprintf( '    #%-6d %-10s %-40s (in %s)', $hit->ID, $hit->post_type, $hit->post_title, $hit->src ) );
}

dak_cleanup_out( sprintf( '%d published item(s) contain "50%%". Nothing changed.', count( $hits ) ) );

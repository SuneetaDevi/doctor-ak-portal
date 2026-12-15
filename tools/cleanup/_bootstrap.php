<?php
/**
 * Shared helpers for the data-cleanup DRY-RUN reports in this folder.
 *
 * Every script here only READS (SELECT queries / get_* calls) and prints
 * what it would change. None of them writes to the database.
 *
 * Run with WP-CLI from the WordPress root, e.g.:
 *   wp eval-file wp-content/plugins/doctor-ak-portal/tools/cleanup/duplicate-doctors.php
 *
 * @package DoctorAKPortal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Never reachable over the web: WordPress must already be loaded.
}

if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	exit( "Run this report with WP-CLI (wp eval-file …).\n" );
}

if ( ! function_exists( 'dak_cleanup_out' ) ) {
	/**
	 * Prints one line.
	 *
	 * @param string $line Line.
	 * @return void
	 */
	function dak_cleanup_out( $line = '' ) {
		echo $line . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- CLI output.
	}

	/**
	 * Prints a report heading with the dry-run banner.
	 *
	 * @param string $title Title.
	 * @return void
	 */
	function dak_cleanup_header( $title ) {
		dak_cleanup_out( str_repeat( '=', 78 ) );
		dak_cleanup_out( 'DRY RUN — ' . $title );
		dak_cleanup_out( 'Nothing is changed. Review the list, then ask before applying anything.' );
		dak_cleanup_out( 'Site: ' . home_url() . '   Run at: ' . current_time( 'mysql' ) );
		dak_cleanup_out( str_repeat( '=', 78 ) );
	}

	/**
	 * Normalises a name for duplicate matching: lowercase, no titles,
	 * no punctuation, single spaces, "agha" → "aga", "-e-" joins removed.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	function dak_cleanup_norm( $name ) {
		$name = \DoctorAKPortal\Includes\Doctor_Name::clean( (string) $name );
		$name = strtolower( remove_accents( $name ) );
		$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
		$name = preg_replace( '/\bagha\b/', 'aga', $name );
		$name = preg_replace( '/\s+e\s+/', ' ', ' ' . $name . ' ' ); // "hilal e ahmer" → "hilal ahmer".
		$name = preg_replace( '/\b(hospital|clinic|centre|center|the|medical|complex)\b/', ' ', $name );

		return trim( preg_replace( '/\s+/', ' ', $name ) );
	}

	/**
	 * Appointment counts per doctor ID (published = not deleted).
	 *
	 * @return array doctor ID => count.
	 */
	function dak_cleanup_appointment_counts_by_doctor() {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT pm.meta_value AS doctor_id, COUNT(*) AS n
				 FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish'
				 GROUP BY pm.meta_value",
				'doctor_ak_appointment_doctor_id',
				'dak_appointment'
			)
		);

		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ (int) $row->doctor_id ] = (int) $row->n;
		}

		return $counts;
	}

	/**
	 * Doctor name for a user ID.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	function dak_cleanup_doctor_name( $user_id ) {
		$user = get_userdata( (int) $user_id );

		if ( ! $user ) {
			return '#' . (int) $user_id . ' (missing user)';
		}

		$name = trim( $user->first_name . ' ' . $user->last_name );

		return ( '' !== $name ? $name : $user->display_name ) . ' (#' . $user->ID . ')';
	}
}

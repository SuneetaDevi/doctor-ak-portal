<?php
/**
 * Browser-tab titles and robots rules for the dashboard pages.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Titles
 *
 * SEO plugins (Yoast) give every page the site's homepage-style title, so
 * every admin tab read "Dr. Ajeet Kumar Lohana (Gastroenterologist in
 * Karachi)" and staff couldn't tell their tabs apart. On the dashboard
 * pages (admin, doctor, patient, lab portal) the title becomes
 * "<Section> – Doctor AK Portal", and the pages are marked noindex/nofollow
 * (meta robots, Yoast robots and an X-Robots-Tag header) — they're private
 * app screens, never search results.
 */
class Dashboard_Titles {

	const BRAND = 'Doctor AK Portal';

	/**
	 * Section/tab labels for the doctor, patient and lab dashboards' ?tab=.
	 *
	 * @var array
	 */
	const TAB_LABELS = array(
		'overview'      => 'Dashboard',
		'dashboard'     => 'Dashboard',
		'appointments'  => 'Appointments',
		'patients'      => 'Patients',
		'clinics'       => 'Clinics',
		'services'      => 'Services',
		'earnings'      => 'Earnings',
		'notifications' => 'Notifications',
		'profile'       => 'Profile',
		'reviews'       => 'Reviews',
		'encounters'    => 'Encounters',
		'labs'          => 'Lab Tests',
		'lab-tests'     => 'Lab Tests',
		'bookings'      => 'Bookings',
		'payouts'       => 'Payouts',
		'video-pricing' => 'Video Pricing',
		'settings'      => 'Settings',
	);

	/**
	 * Which dashboard shortcode the current page holds, or ''.
	 *
	 * @return string
	 */
	private static function current_dashboard() {
		global $post;

		if ( ! ( $post instanceof \WP_Post ) || ! is_singular() ) {
			return '';
		}

		foreach ( array( 'admin_dashboard', 'doctor_dashboard', 'patient_dashboard', 'lab_portal' ) as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				return $tag;
			}
		}

		return '';
	}

	/**
	 * The section name for the current dashboard view, or '' when this
	 * isn't a dashboard page.
	 *
	 * @return string
	 */
	public static function section_label() {
		$dashboard = self::current_dashboard();

		if ( '' === $dashboard ) {
			return '';
		}

		if ( 'admin_dashboard' === $dashboard ) {
			$section = is_user_logged_in() ? Admin_Dashboard::requested_section() : 'dashboard';
			$labels  = array_merge( ...array_values( Admin_Dashboard::NAV_GROUPS ) );
			$labels['encounter'] = 'Encounter';

			$label = isset( $labels[ $section ] ) ? $labels[ $section ] : 'Dashboard';

			// "Add patient" / "Edit doctor" style forms say so.
			$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state.

			if ( 'form' === $view ) {
				$editing = ! empty( $_GET['user_id'] ) || ! empty( $_GET['service_id'] ) || ! empty( $_GET['clinic_id'] ) || ! empty( $_GET['blog_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
				$label   = ( $editing ? __( 'Edit', 'doctor-ak-portal' ) : __( 'Add', 'doctor-ak-portal' ) ) . ' · ' . $label;
			}

			return $label;
		}

		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
		$label = '' !== $tab && isset( self::TAB_LABELS[ $tab ] ) ? self::TAB_LABELS[ $tab ] : ( '' !== $tab ? ucwords( str_replace( '-', ' ', $tab ) ) : 'Dashboard' );

		if ( 'lab_portal' === $dashboard ) {
			return 'Dashboard' === $label ? __( 'Lab Portal', 'doctor-ak-portal' ) : $label . ' · ' . __( 'Lab Portal', 'doctor-ak-portal' );
		}

		return $label;
	}

	/**
	 * 'pre_get_document_title' / 'wpseo_title' / Yoast social titles.
	 *
	 * @param string $title Title as built so far.
	 * @return string
	 */
	public function filter_title( $title ) {
		$label = self::section_label();

		if ( '' === $label ) {
			return $title;
		}

		/* translators: 1: dashboard section, 2: portal name. */
		return sprintf( __( '%1$s – %2$s', 'doctor-ak-portal' ), $label, self::BRAND );
	}

	/**
	 * 'wp_robots': noindex, nofollow on dashboard pages.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function filter_robots( $robots ) {
		if ( '' === self::current_dashboard() ) {
			return $robots;
		}

		unset( $robots['index'], $robots['follow'], $robots['max-image-preview'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;

		return $robots;
	}

	/**
	 * 'wpseo_robots': Yoast's own robots meta string.
	 *
	 * @param string $robots Yoast robots value.
	 * @return string
	 */
	public function filter_yoast_robots( $robots ) {
		return '' === self::current_dashboard() ? $robots : 'noindex, nofollow';
	}

	/**
	 * 'template_redirect': an X-Robots-Tag header as well, for crawlers that
	 * only look at headers.
	 *
	 * @return void
	 */
	public function send_noindex_header() {
		if ( '' !== self::current_dashboard() && ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}
}

<?php
/**
 * Backs the [patient_dashboard] shortcode.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Encounter_Prescriptions;
use DoctorAKPortal\Includes\Encounter_Problems;
use DoctorAKPortal\Includes\Encounters;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Notifications;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Phone;
use DoctorAKPortal\Includes\Role_Permissions;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Template_Loader;
use DoctorAKPortal\Includes\Whatsapp;
use DoctorAKPortal\Includes\Whatsapp_Codes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Patient_Dashboard
 *
 * Gates access (must be logged in and hold the Patient role), then
 * assembles real, computed data. Appointments and notifications render
 * through action hooks so a future booking module can populate them.
 */
class Patient_Dashboard {

	/**
	 * Shortcode tag this controller backs.
	 *
	 * @var string
	 */
	const SHORTCODE_TAG = 'patient_dashboard';

	/**
	 * Nonce action for the dashboard's Pay Now / Cancel AJAX actions.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'doctor_ak_patient_dashboard';

	/**
	 * Template loader.
	 *
	 * @var Template_Loader
	 */
	private $template_loader;

	/**
	 * Sets up collaborators.
	 *
	 * @param Template_Loader $template_loader Template loader.
	 */
	public function __construct( Template_Loader $template_loader ) {
		$this->template_loader = $template_loader;
	}

	/**
	 * Enqueues dashboard assets only on pages containing [patient_dashboard].
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_dashboard_page() ) {
			return;
		}

		Assets::enqueue_ui_feedback();

		wp_enqueue_style(
			'doctor-ak-portal-auth',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-auth.css',
			array(),
			Assets::version( 'assets/css/doctor-ak-auth.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-dashboard.css',
			array( 'doctor-ak-portal-auth' ),
			Assets::version( 'assets/css/doctor-ak-dashboard.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-patient-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-patient-dashboard.css',
			array( 'doctor-ak-portal-dashboard' ),
			Assets::version( 'assets/css/doctor-ak-patient-dashboard.css' )
		);

		// The "Book Appointment" FAB and the Reschedule Appointment modal
		// both use the .dak-modal overlay/dialog styling.
		wp_enqueue_style(
			'doctor-ak-portal-booking-modal',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-booking-modal.css',
			array( 'doctor-ak-portal-dashboard' ),
			Assets::version( 'assets/css/doctor-ak-booking-modal.css' )
		);

		wp_enqueue_script(
			'doctor-ak-portal-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-dashboard.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-dashboard.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-patient-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-patient-dashboard.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-patient-dashboard.js' ),
			true
		);

		// The video call modal itself is built by JS on first use (see the
		// file's own docblock) — nothing to localize, just needs to be on
		// the page wherever a [data-join-video-call] "Join Call" button
		// can appear.
		wp_enqueue_script(
			'doctor-ak-portal-video-call',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-video-call.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-video-call.js' ),
			true
		);

		// Floating "Join call" card shown on every tab while a video
		// consultation's join window is open (patient-call-dock.php).
		wp_enqueue_script(
			'doctor-ak-portal-call-dock',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-call-dock.js',
			array( 'doctor-ak-portal-video-call' ),
			Assets::version( 'assets/js/doctor-ak-call-dock.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-live-filters',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-live-filters.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-live-filters.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-list-search',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-list-search.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-list-search.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-dashboard-search',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-dashboard-search.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-dashboard-search.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-patient-dashboard',
			'dakPatientDashboard',
			array(
				'ajaxUrl'                       => admin_url( 'admin-ajax.php' ),
				'nonce'                          => wp_create_nonce( self::NONCE_ACTION ),
				'confirmCancelRefundEligible'    => __( "Cancel this appointment? You're within the refund window, so you'll be eligible for a refund. This cannot be undone.", 'doctor-ak-portal' ),
				'confirmCancelNoRefund'          => __( "Cancel this appointment? This is after the doctor's refund window, so no refund will apply. This cannot be undone.", 'doctor-ak-portal' ),
				'genericError'                   => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
			)
		);

		// "Reports" shared with an appointment before the consultation.
		Appointment_Reports_Handler::enqueue();

		// Settings → "WhatsApp number" (only while WhatsApp codes work).
		Whatsapp_Handler::enqueue();

		wp_enqueue_script(
			'doctor-ak-portal-appointment-reschedule',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-appointment-reschedule.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-appointment-reschedule.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-appointment-reschedule',
			'dakAppointmentReschedule',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'action'   => 'doctor_ak_patient_reschedule_appointment',
				'genericError' => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
			)
		);

		wp_enqueue_script(
			'doctor-ak-portal-request-refund',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-request-refund.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-request-refund.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-request-refund',
			'dakRequestRefund',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
				'genericError' => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
			)
		);

		wp_enqueue_script(
			'doctor-ak-portal-notifications',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-notifications.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-notifications.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-notifications',
			'dakNotifications',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Notification_Handler::NONCE_ACTION ),
			)
		);

		wp_enqueue_script(
			'doctor-ak-portal-notification-preferences',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-notification-preferences.js',
			array( 'doctor-ak-portal-notifications' ),
			Assets::version( 'assets/js/doctor-ak-notification-preferences.js' ),
			true
		);

		// Lab tests tab: booking suggested tests, cancelling a booking, paying online.
		if ( 'lab-tests' === self::requested_tab() ) {
			if ( \DoctorAKPortal\Includes\Lab_Payments::is_available() ) {
				\DoctorAKPortal\Includes\Lab_Payments::enqueue_script();
			}

			// Booking suggested tests: the day is picked from a calendar.
			\DoctorAKPortal\Includes\Lab_Hours::enqueue_calendar();

			wp_enqueue_script(
				'doctor-ak-portal-patient-labs',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-patient-labs.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-patient-labs.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-patient-labs',
				'dakPatientLabs',
				array(
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'nonce'         => wp_create_nonce( Patient_Lab_Handler::NONCE_ACTION ),
					'genericError'  => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					'confirmCancel' => __( 'Cancel this booking? You can book again any time.', 'doctor-ak-portal' ),
					'booking'       => __( 'Booking…', 'doctor-ak-portal' ),
					'sending'       => __( 'Sending…', 'doctor-ak-portal' ),
					'pickRating'    => __( 'Please choose 1 to 5 stars.', 'doctor-ak-portal' ),
					'noTimes'       => __( 'No free times in the coming days for this option.', 'doctor-ak-portal' ),
					// Tests split across several labs.
					'split'         => array(
						'noLab'    => __( 'Not available online', 'doctor-ak-portal' ),
						'visit'    => __( 'Visit the lab', 'doctor-ak-portal' ),
						'home'     => __( 'Home collection', 'doctor-ak-portal' ),
						'homeFree' => __( 'Free home collection', 'doctor-ak-portal' ),
						'noHome'   => __( 'No home collection', 'doctor-ak-portal' ),
						'day'      => __( 'Day', 'doctor-ak-portal' ),
						'time'     => __( 'Time', 'doctor-ak-portal' ),
						'noDays'   => __( 'No free times in the coming days for this option.', 'doctor-ak-portal' ),
						'payOne'   => __( 'Pay at collection', 'doctor-ak-portal' ),
						'payEach'  => __( 'Pay each lab at collection', 'doctor-ak-portal' ),
						'labs'     => __( 'labs', 'doctor-ak-portal' ),
						/* translators: %d: percent off (the % sign follows). */
						'bundle'   => __( 'Custom package −%d%', 'doctor-ak-portal' ),
					),
					// Custom package discount (Lab_Bundles): each lab's tests, priced as booking charges them.
					'bundles'       => \DoctorAKPortal\Includes\Lab_Bundles::script_data(),
				)
			);
		}

		// The Profile tab renders the same form as the standalone
		// [doctor_profile] page (see Profile_Handler), so it needs its
		// assets too — but only when that tab is actually showing.
		if ( 'profile' === self::requested_tab() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_style(
				'doctor-ak-portal-profile',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-profile.css',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/css/doctor-ak-profile.css' )
			);

			wp_enqueue_script(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-registration.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-registration.js' ),
				true
			);

			wp_enqueue_script(
				'doctor-ak-portal-profile',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-profile.js',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/js/doctor-ak-profile.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-profile',
				'dakProfile',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( Profile_Handler::NONCE_ACTION ),
				)
			);
		}
	}

	/**
	 * Reads the current 'tab' query var: 'dashboard' (default), 'profile',
	 * 'appointments', 'settings', 'medical-history', or 'payments'.
	 *
	 * @return string
	 */
	private static function requested_tab() {
		if ( ! isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			return 'dashboard';
		}

		$tab = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

		if ( ! in_array( $tab, array( 'profile', 'appointments', 'notifications', 'settings', 'medical-history', 'payments', 'lab-tests' ), true ) ) {
			return 'dashboard';
		}

		// An admin can turn a tab off entirely (Settings → Roles &
		// Permissions) — a direct/bookmarked link to it then falls back to
		// the Dashboard tab exactly like an unrecognized slug would.
		if ( ! Role_Permissions::is_tab_allowed( Roles::PATIENT_ROLE, $tab ) ) {
			return 'dashboard';
		}

		return $tab;
	}

	/**
	 * A tab's nav URL, or '' if the dashboard URL isn't resolvable or an
	 * admin has turned that tab off for patients (Settings → Roles &
	 * Permissions) — the template only renders a nav link when this is
	 * non-empty, so a disallowed tab's link simply doesn't appear.
	 *
	 * @param string $dashboard_url Base dashboard URL, or ''.
	 * @param string $tab           Tab slug.
	 * @return string
	 */
	private static function tab_url( $dashboard_url, $tab ) {
		if ( '' === $dashboard_url || ! Role_Permissions::is_tab_allowed( Roles::PATIENT_ROLE, $tab ) ) {
			return '';
		}

		return add_query_arg( 'tab', $tab, $dashboard_url );
	}

	/**
	 * Renders the Settings tab: Appearance (theme toggle) plus this
	 * patient's own notification email preferences.
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_settings_tab( \WP_User $user ) {
		$notify_preferences = Notifications::user_preferences( $user->ID );
		$whatsapp_number    = null;

		if ( Whatsapp::can_send( 'login_code' ) ) {
			$whatsapp_number = array(
				'display'     => Phone::format_display( (string) get_user_meta( $user->ID, 'doctor_ak_phone_number', true ) ),
				'verified'    => Whatsapp_Codes::is_verified( $user->ID ),
				'profile_url' => self::tab_url( Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ), 'profile' ),
			);
		}

		return $this->template_loader->get_template(
			'dashboard/partials/dashboard-settings-tab.php',
			array(
				'notify_booking'        => $notify_preferences['booking'],
				'notify_paid'           => $notify_preferences['paid'],
				'notify_cancelled'      => $notify_preferences['cancelled'],
				'notify_announcements'  => $notify_preferences['announcements'],
				'notify_review_request' => $notify_preferences['review_request'],
				'notify_whatsapp'       => Whatsapp::is_active() ? $notify_preferences['whatsapp'] : null,
				'whatsapp_number'       => $whatsapp_number,
			)
		);
	}

	/**
	 * Renders the Notifications tab: every notification recorded for this
	 * patient, via Notification_Center::for_user().
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_notifications_tab( \WP_User $user ) {
		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		return $this->template_loader->get_template(
			'dashboard/partials/notifications-list.php',
			Notification_Center::list_view_data( $user->ID, true ) + array(
				'appointments_url'    => self::tab_url( $dashboard_url, 'appointments' ),
				'filter_field_name'   => 'tab',
				'filter_field_value'  => 'notifications',
			)
		);
	}

	/**
	 * Reads the current 'status' query var for the Appointments tab's filter.
	 *
	 * @return string
	 */
	private static function requested_appointments_status() {
		if ( ! isset( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			return '';
		}

		$status = sanitize_key( wp_unslash( $_GET['status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

		return array_key_exists( $status, Appointments::status_options() ) ? $status : '';
	}

	/**
	 * Reads the current 'date' query var for the Appointments tab's filter.
	 *
	 * @return string
	 */
	private static function requested_appointments_date() {
		if ( ! isset( $_GET['date'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			return '';
		}

		return sanitize_text_field( wp_unslash( $_GET['date'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Reads the current 'range' query var for the Appointments tab's
	 * All/Upcoming/Past quick filter — defaults to 'upcoming' only on first
	 * load (no `range` in the request at all); once explicitly submitted
	 * (including '' for "All"), that choice sticks.
	 *
	 * @return string
	 */
	private static function requested_appointments_range() {
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

		return array_key_exists( $range, Appointments::range_options() ) ? $range : 'upcoming';
	}

	/**
	 * Reads the current 'search' query var for the Appointments tab's
	 * doctor/service name filter.
	 *
	 * @return string
	 */
	private static function requested_appointments_search() {
		return isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Renders the Appointments tab: every appointment this patient has ever
	 * booked, filterable by date, status, and range (All/Upcoming/Past).
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_appointments_tab( \WP_User $user ) {
		$date   = self::requested_appointments_date();
		$status = self::requested_appointments_status();
		$range  = self::requested_appointments_range();
		$search = self::requested_appointments_search();

		list( $query_date_from, $query_date_to ) = Appointments::apply_range_filter( $range, '', '' );

		$rows = Appointments::all_for_admin(
			array(
				'patient_id' => $user->ID,
				'date'       => $date,
				'status'     => $status,
				'date_from'  => $query_date_from,
				'date_to'    => $query_date_to,
				'sort'       => 'upcoming' === $range ? 'asc' : 'desc',
			)
		);

		if ( '' !== $search ) {
			$needle = mb_strtolower( $search );
			$rows   = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $needle ) {
						$haystack = mb_strtolower( $row['doctor_name'] . ' ' . $row['service_name'] );

						return false !== mb_strpos( $haystack, $needle );
					}
				)
			);
		}

		return $this->template_loader->get_template(
			'dashboard/partials/patient-appointments-list.php',
			array(
				'rows'            => $rows,
				'status_options'  => Appointments::status_options(),
				'range_options'   => Appointments::range_options(),
				'selected_date'   => $date,
				'selected_status' => $status,
				'selected_range'  => $range,
				'selected_search' => $search,
			)
		);
	}

	/**
	 * Renders the Profile tab's form content, sharing the exact same markup,
	 * data and AJAX handlers as the standalone [doctor_profile] page instead
	 * of duplicating them (mirrors Doctor_Dashboard::render_profile_form()).
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_profile_form( \WP_User $user ) {
		return $this->template_loader->get_template( 'profile/profile-form.php', Profile_Handler::build_form_context( $user ) );
	}

	/**
	 * Renders the shortcode: an access-denied state, or the full dashboard.
	 *
	 * @return string
	 */
	public function render() {
		if ( ! is_user_logged_in() ) {
			return $this->template_loader->get_template(
				'dashboard/access-denied.php',
				array(
					'reason'    => 'logged_out',
					'login_url' => Page_Finder::url_for_shortcode( 'doctor_login' ),
				)
			);
		}

		$user = wp_get_current_user();

		if ( ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			return $this->template_loader->get_template(
				'dashboard/access-denied.php',
				array(
					'reason'        => 'wrong_role',
					'dashboard_url' => Page_Finder::url_for_shortcode( 'doctor_dashboard' ),
				)
			);
		}

		return $this->template_loader->get_template( 'dashboard/patient-dashboard.php', $this->prepare_data( $user ) );
	}

	/**
	 * AJAX: re-renders the Appointments tab for a new set of filters,
	 * without a full page reload. Reuses render_appointments_tab() unchanged
	 * by populating $_GET from the posted filters first, so the returned
	 * markup is byte-for-byte what a normal page load with the same query
	 * args would have produced.
	 *
	 * @return void
	 */
	public function handle_filter_appointments() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user = wp_get_current_user();

		if ( ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		foreach ( array( 'date', 'status', 'range', 'search' ) as $key ) {
			$_GET[ $key ] = isset( $_POST[ $key ] ) ? $_POST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce already verified above; render_appointments_tab() sanitizes each value itself, same as it does for a real $_GET.
		}

		wp_send_json_success( array( 'html' => $this->render_appointments_tab( $user ) ) );
	}

	/**
	 * AJAX: the dashboard topbar's live search box — this patient's own
	 * doctors (from their appointment history) and appointments matching
	 * the typed query. Mirrors Doctor_Dashboard::handle_search()'s shape/
	 * pattern (see assets/js/doctor-ak-dashboard-search.js, which is fully
	 * generic across all three dashboards).
	 *
	 * @return void
	 */
	public function handle_search() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user = wp_get_current_user();

		if ( ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';

		if ( mb_strlen( $query ) < 2 ) {
			wp_send_json_success(
				array(
					'doctors'      => array(),
					'appointments' => array(),
				)
			);
		}

		$needle              = mb_strtolower( $query );
		$dashboard_url       = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$appointments_url    = self::tab_url( $dashboard_url, 'appointments' );
		$doctor_profile_url  = Page_Finder::url_for_shortcode( 'doctor_profile_view' );

		$appointment_rows = Appointments::all_for_admin( array( 'patient_id' => $user->ID ) );

		$doctor_results  = array();
		$seen_doctor_ids = array();

		foreach ( $appointment_rows as $row ) {
			if ( in_array( $row['doctor_id'], $seen_doctor_ids, true ) ) {
				continue;
			}

			if ( false === mb_strpos( mb_strtolower( $row['doctor_name'] ), $needle ) ) {
				continue;
			}

			$seen_doctor_ids[] = $row['doctor_id'];

			$doctor_results[] = array(
				'label'    => sprintf( /* translators: %s: doctor name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $row['doctor_name'] ),
				'sublabel' => $row['clinic_label'],
				'url'      => $doctor_profile_url ? esc_url_raw( \DoctorAKPortal\Includes\Doctor_Pages::url( $row['doctor_id'] ) ) : '',
			);

			if ( count( $doctor_results ) >= 5 ) {
				break;
			}
		}

		$appointment_results = array();

		foreach ( $appointment_rows as $row ) {
			$haystack = mb_strtolower( $row['doctor_name'] . ' ' . $row['service_name'] );

			if ( false === mb_strpos( $haystack, $needle ) ) {
				continue;
			}

			$appointment_results[] = array(
				'label'    => sprintf( /* translators: %s: doctor name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $row['doctor_name'] ),
				'sublabel' => $row['date'] . ' · ' . $row['time'],
				'url'      => $appointments_url ? esc_url_raw( $appointments_url . '#dak-appointment-' . $row['id'] ) : '',
			);

			if ( count( $appointment_results ) >= 5 ) {
				break;
			}
		}

		wp_send_json_success(
			array(
				'doctors'      => $doctor_results,
				'appointments' => $appointment_results,
			)
		);
	}

	/**
	 * Gathers the data the dashboard template needs, computed from real
	 * user meta rather than placeholder values.
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return array
	 */
	private function prepare_data( \WP_User $user ) {
		$phone_number       = get_user_meta( $user->ID, 'doctor_ak_phone_number', true );
		$profile_picture_id = (int) get_user_meta( $user->ID, 'doctor_ak_profile_picture_id', true );

		$completion_checks = array(
			array(
				'is_complete' => '' !== trim( (string) $user->first_name ) && '' !== trim( (string) $user->last_name ),
				'label'       => __( 'Add your full name', 'doctor-ak-portal' ),
			),
			array(
				'is_complete' => is_email( $user->user_email ),
				'label'       => __( 'Add a valid email address', 'doctor-ak-portal' ),
			),
			array(
				'is_complete' => '' !== $phone_number,
				'label'       => __( 'Add your phone number', 'doctor-ak-portal' ),
			),
			array(
				'is_complete' => $profile_picture_id > 0,
				'label'       => __( 'Upload a profile photo', 'doctor-ak-portal' ),
				// Optional — counts toward the Profile page's completion
				// score, but isn't something the clinic needs to book or
				// contact a patient, so the dashboard home never nags for it.
				'optional'    => true,
			),
		);

		$missing_profile_items  = array();
		$required_profile_items = array();
		$complete_count         = 0;

		foreach ( $completion_checks as $check ) {
			if ( $check['is_complete'] ) {
				++$complete_count;
			} else {
				$missing_profile_items[] = $check['label'];

				if ( empty( $check['optional'] ) ) {
					$required_profile_items[] = $check['label'];
				}
			}
		}

		$profile_completion = (int) round( ( $complete_count / count( $completion_checks ) ) * 100 );
		$active_tab          = self::requested_tab();
		$dashboard_url        = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$booking_page_url     = Page_Finder::url_for_shortcode( 'book_appointment' );
		$dashboard_data       = Appointments::patient_dashboard_data( $user->ID );

		$appointment_groups_html = array();

		// How many reports were shared with each appointment (one query).
		$report_counts = Appointment_Reports_Handler::counts( array_column( array_merge( array(), ...array_values( $dashboard_data['groups'] ) ), 'id' ) );

		foreach ( $dashboard_data['groups'] as $group_key => $rows ) {
			$appointment_groups_html[ $group_key ] = array_map(
				function ( $row ) use ( $report_counts ) {
					$row['report_count'] = isset( $report_counts[ $row['id'] ] ) ? $report_counts[ $row['id'] ] : 0;

					return $this->template_loader->get_template( 'dashboard/partials/patient-appointment-row.php', array( 'appointment' => $row ) );
				},
				$rows
			);
		}

		return array(
			'user'                  => $user,
			'avatar_url'            => self::avatar_url( $user->ID ),
			'profile_completion'    => $profile_completion,
			'missing_profile_items' => $missing_profile_items,
			'required_profile_items' => $required_profile_items,
			'phone_number'          => $phone_number,
			'next_appointment'      => $dashboard_data['next_appointment'],
			// Floating "Join call" card, on every tab (patient-call-dock.php).
			'video_calls'           => Appointments::upcoming_video_calls_for_patient( $user->ID ),
			'unpaid_count'          => $dashboard_data['unpaid_count'],
			'unpaid_total'          => $dashboard_data['unpaid_total'],
			'appointment_groups'    => $appointment_groups_html,
			'total_upcoming_count'  => $dashboard_data['total_upcoming_count'],
			'recent_activity'       => Appointments::recent_activity_for_patient( $user->ID ),
			'booking_url'           => $booking_page_url,
			'profile_url'           => self::tab_url( $dashboard_url, 'profile' ),
			'directory_url'         => Page_Finder::url_for_shortcode( 'doctors_directory' ),
			'logout_url'            => wp_logout_url( Page_Finder::url_for_shortcode( 'doctor_login' ) ),
			'contact_url'           => self::contact_url(),
			'active_tab'            => $active_tab,
			'dashboard_url'         => $dashboard_url,
			'settings_url'          => self::tab_url( $dashboard_url, 'settings' ),
			'medical_history_url'   => self::tab_url( $dashboard_url, 'medical-history' ),
			'lab_tests_url'         => self::tab_url( $dashboard_url, 'lab-tests' ),
			// Suggested tests not booked yet — the menu badge and home nudge.
			'lab_to_book_count'     => Lab_Orders::to_book_count( $user->ID ),
			'lab_tests_tab_html'    => 'lab-tests' === $active_tab ? $this->template_loader->get_template( 'dashboard/partials/patient-lab-tests.php', Patient_Lab_Handler::view_model( $user->ID ) ) : '',
			'payments_url'          => self::tab_url( $dashboard_url, 'payments' ),
			'appointments_url'      => self::tab_url( $dashboard_url, 'appointments' ),
			'notifications_url'     => self::tab_url( $dashboard_url, 'notifications' ),
			'unread_notifications_count' => Notification_Center::unread_count( $user->ID ),
			'profile_tab_html'      => 'profile' === $active_tab ? $this->render_profile_form( $user ) : '',
			'settings_tab_html'     => 'settings' === $active_tab ? $this->render_settings_tab( $user ) : '',
			'payments_tab_html'     => 'payments' === $active_tab ? $this->render_payments_tab( $user ) : '',
			'appointments_tab_html' => 'appointments' === $active_tab ? $this->render_appointments_tab( $user ) : '',
			'notifications_tab_html' => 'notifications' === $active_tab ? $this->render_notifications_tab( $user ) : '',
			'medical_history_tab_html' => 'medical-history' === $active_tab ? $this->render_medical_history_tab( $user ) : '',
		);
	}

	/**
	 * Renders the Medical History tab: this patient's own closed clinical
	 * Encounters (see the Encounters class) — Medical History and
	 * Encounters are the same record, this is just its read-only,
	 * patient-facing view. A visit with no problem/prescription on file is
	 * shown honestly as such, never a fabricated summary.
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_medical_history_tab( \WP_User $user ) {
		// Medical History is just the patient-facing, read-only view of
		// their own clinical Encounters (see the Encounters class) — the
		// same problems/prescriptions a doctor records during the visit,
		// not a separate record. Every visit is listed: one the doctor
		// hasn't closed yet is still shown (marked "In progress", since its
		// notes may still change) rather than hiding the patient's record
		// until someone remembers to close it.
		$encounters = array_map(
			function ( $encounter ) {
				$encounter['problems']              = Encounter_Problems::for_encounter( $encounter['id'] );
				$encounter['prescriptions']          = Encounter_Prescriptions::for_encounter( $encounter['id'] );
				$encounter['prescription_pdf_url']   = Encounter_Handler::prescription_pdf_download_url( $encounter['id'] );
				$encounter['bill_pdf_url']           = Encounter_Handler::bill_pdf_download_url( $encounter['id'] );

				return $encounter;
			},
			Encounters::all_flat_for_admin(
				array(
					'patient_id' => $user->ID,
				)
			)
		);

		return $this->template_loader->get_template(
			'dashboard/partials/patient-medical-history.php',
			array(
				'encounters'      => $encounters,
				'history_pdf_url' => Encounter_Handler::medical_history_pdf_download_url(),
			)
		);
	}

	/**
	 * Renders the Payments tab: every appointment the patient has actually
	 * paid for, via Appointments::payment_history_for_patient().
	 *
	 * @param \WP_User $user Currently logged-in patient.
	 * @return string
	 */
	private function render_payments_tab( \WP_User $user ) {
		$history = Appointments::payment_history_for_patient( $user->ID );

		return $this->template_loader->get_template(
			'dashboard/partials/patient-payments-tab.php',
			array(
				'rows'       => $history['rows'],
				'total_paid' => $history['total_paid'],
				'booking_url' => Page_Finder::url_for_shortcode( 'book_appointment' ),
			)
		);
	}

	/**
	 * Best-effort "Contact Us" page URL for the sidebar's Contact Support
	 * button — checks for a page at the common 'contact'/'contact-us'
	 * slugs (no dedicated shortcode exists for this in the plugin), falling
	 * back to the site's home page rather than a dead link.
	 *
	 * @return string
	 */
	private static function contact_url() {
		foreach ( array( 'contact', 'contact-us' ) as $slug ) {
			$page = get_page_by_path( $slug );

			if ( $page instanceof \WP_Post ) {
				return get_permalink( $page );
			}
		}

		return home_url( '/' );
	}

	/**
	 * Resolves the patient's uploaded profile picture, or '' if none set.
	 *
	 * @param int $user_id Patient's user ID.
	 * @return string
	 */
	private static function avatar_url( $user_id ) {
		$picture_id = (int) get_user_meta( $user_id, 'doctor_ak_profile_picture_id', true );

		if ( $picture_id > 0 ) {
			$url = wp_get_attachment_image_url( $picture_id, 'thumbnail' );

			if ( $url ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Checks whether the current request is for a page containing the
	 * patient dashboard shortcode.
	 *
	 * @return bool
	 */
	private function is_dashboard_page() {
		global $post;

		return ( $post instanceof \WP_Post ) && has_shortcode( $post->post_content, self::SHORTCODE_TAG );
	}
}

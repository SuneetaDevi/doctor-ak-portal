<?php
/**
 * Backs the [admin_dashboard] shortcode.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Appointment_Outcome;
use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Blogs;
use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Clinics;
use DoctorAKPortal\Includes\Doctor_Awards;
use DoctorAKPortal\Includes\Doctor_Change_Requests;
use DoctorAKPortal\Includes\Doctor_Keywords;
use DoctorAKPortal\Includes\Doctor_Reviews;
use DoctorAKPortal\Includes\Encounter_Return;
use DoctorAKPortal\Includes\Encounters;
use DoctorAKPortal\Includes\Google_Reviews;
use DoctorAKPortal\Includes\Home_Testimonials;
use DoctorAKPortal\Includes\Home_Videos;
use DoctorAKPortal\Includes\Locations;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Notifications;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Patient_Age;
use DoctorAKPortal\Includes\Revenue_Ledger;
use DoctorAKPortal\Includes\Revenue_Split;
use DoctorAKPortal\Includes\Role_Permissions;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Service_Categories;
use DoctorAKPortal\Includes\Service_Requests;
use DoctorAKPortal\Includes\Services;
use DoctorAKPortal\Includes\Settlement_Manager;
use DoctorAKPortal\Includes\Specializations;
use DoctorAKPortal\Includes\Template_Loader;
use DoctorAKPortal\Includes\Video_Pricing;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Dashboard
 *
 * Gates access to WordPress Administrators ('manage_options') and, with a
 * cut-down view, the Receptionist role (see is_receptionist(),
 * RECEPTIONIST_ALLOWED_SECTIONS): full management of Doctor and Patient
 * accounts, Services, Doctor Sessions/clinic locations, and Appointments
 * (create/edit/cancel/reschedule/mark paid). Everything else (Doctor
 * Requests, Receptionist staff-account management, Billing/Revenue,
 * Encounters, Video Consultation pricing, Roles & Permissions, Locations)
 * stays Administrator-only.
 */
class Admin_Dashboard {

	/**
	 * Shortcode tag this controller backs.
	 *
	 * @var string
	 */
	const SHORTCODE_TAG = 'admin_dashboard';

	/**
	 * Nonce action shared by the admin user-management AJAX endpoints.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'doctor_ak_admin_users';

	/**
	 * Sidebar structure: group label => ordered list of section slug => label.
	 * The 'doctors' and 'patients' sections are the only ones backed by real
	 * CRUD today; every other slug renders a placeholder.
	 *
	 * @var array
	 */
	const NAV_GROUPS = array(
		'Main'   => array(
			'dashboard'   => 'Dashboard',
			'appointments' => 'Appointments',
			'billing'     => 'Billing',
			'encounters'  => 'Encounters',
			'notifications' => 'Notifications',
		),
		'Users'  => array(
			'all-users'   => 'All Users',
			'doctor-requests' => 'Doctor Requests',
			'doctor-changes'  => 'Profile Changes',
			'patients'    => 'Patients',
			'crm'         => 'CRM',
			'doctors'     => 'Doctors',
			'reviews'     => 'Reviews',
			'receptionist' => 'Receptionist',
		),
		'Clinic'  => array(
			'clinic'             => 'Clinic',
			'services'           => 'Services',
			'service-requests'   => 'Service Requests',
			'lab-tests'          => 'Lab Tests',
			'labs'               => 'Labs',
			'video-consultation' => 'Video Consultation',
			'doctor-sessions'    => 'Doctor Sessions',
		),
		'Content' => array(
			'blogs'           => 'Blogs',
			'videos'          => 'Videos',
			'symptom-checker' => 'Symptom mappings',
		),
		'Account' => array(
			'role-permissions' => 'Roles & Permissions',
			'locations'        => 'Locations',
			'settings'         => 'Settings',
		),
	);

	/**
	 * Section slugs a logged-in Receptionist gets by default (each can be
	 * switched off in Roles & Permissions). Role_Permissions::
	 * RECEPTIONIST_OPT_IN lists the further sections an admin can switch ON
	 * for receptionists (Video Consultation, Billing, Doctor Requests,
	 * Reviews, Blogs, Locations); everything else (the Receptionist
	 * staff-account tab, All Users, Symptom mappings, Roles & Permissions)
	 * stays administrator-only no matter what. See receptionist_can_access().
	 * Enforced server-side in
	 * requested_section() so a receptionist can't reach a disallowed section
	 * just by typing the URL — the sidebar only ever links to allowed ones,
	 * but that alone isn't a security boundary.
	 *
	 * @var array
	 */
	const RECEPTIONIST_ALLOWED_SECTIONS = array( 'dashboard', 'appointments', 'patients', 'crm', 'doctors', 'clinic', 'services','service-requests', 'lab-tests', 'labs', 'doctor-sessions', 'settings', 'encounter', 'encounters', 'notifications', 'videos' );

	/**
	 * Section slugs that exist and are reachable, but deliberately have no
	 * sidebar link — reached only by navigating there directly (e.g. the
	 * clinical Encounter detail screen, opened via "Open Encounter"/"Check
	 * In" on an appointment row, not a permanent nav item). Kept separate
	 * from NAV_GROUPS (which drives the sidebar) but still needs to pass
	 * requested_section()'s validation.
	 *
	 * @var array
	 */
	const HIDDEN_SECTIONS = array( 'encounter' );

	/**
	 * Whether a logged-in Receptionist may access a given section — one of
	 * their default sections not switched off, or an opt-in section an admin
	 * has switched on, via Roles & Permissions.
	 *
	 * @param string $slug Section slug.
	 * @return bool
	 */
	private static function receptionist_can_access( $slug ) {
		return ( in_array( $slug, self::RECEPTIONIST_ALLOWED_SECTIONS, true ) || Role_Permissions::is_receptionist_opt_in( $slug ) )
			&& Role_Permissions::is_tab_allowed( Roles::RECEPTIONIST_ROLE, $slug );
	}

	/**
	 * For a section's server-side actions (AJAX/admin-post): an
	 * Administrator, or a Receptionist who has been given that section in
	 * Roles & Permissions. The same rule the dashboard uses to show it, so
	 * a page that's visible also works, and one that isn't can't be used.
	 *
	 * @param string $slug Section slug.
	 * @return bool
	 */
	public static function staff_can( $slug ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		return self::is_receptionist() && self::receptionist_can_access( $slug );
	}

	/**
	 * Whether a full Administrator (`manage_options`) may access a given
	 * section, per the Roles & Permissions "Admin" column
	 * (Role_Permissions::admin_tabs()). 'dashboard' and 'role-permissions'
	 * are always allowed — see Role_Permissions::is_tab_allowed()'s
	 * docblock for why that safety ceiling exists.
	 *
	 * @param string $slug Section slug.
	 * @return bool
	 */
	private static function admin_can_access( $slug ) {
		return Role_Permissions::is_tab_allowed( Role_Permissions::ADMIN_KEY, $slug );
	}

	/**
	 * Whichever of receptionist_can_access()/admin_can_access() applies to
	 * the current viewer — for overview shortcuts that link into another
	 * section, so a shortcut only appears when its destination would
	 * actually let this viewer in (same check requested_section() applies
	 * on arrival).
	 *
	 * @param string $slug Section slug.
	 * @return bool
	 */
	private static function current_user_can_access_section( $slug ) {
		if ( self::is_receptionist() ) {
			return self::receptionist_can_access( $slug );
		}

		return current_user_can( 'manage_options' ) && self::admin_can_access( $slug );
	}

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
	 * Enqueues dashboard assets only on pages containing [admin_dashboard].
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
			'doctor-ak-portal-booking-modal',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-booking-modal.css',
			array( 'doctor-ak-portal-dashboard' ),
			Assets::version( 'assets/css/doctor-ak-booking-modal.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-registration',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
			array( 'doctor-ak-portal-auth' ),
			Assets::version( 'assets/css/doctor-ak-registration.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-patient-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-patient-dashboard.css',
			array( 'doctor-ak-portal-dashboard' ),
			Assets::version( 'assets/css/doctor-ak-patient-dashboard.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-admin-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-admin-dashboard.css',
			array( 'doctor-ak-portal-booking-modal', 'doctor-ak-portal-registration', 'doctor-ak-portal-patient-dashboard' ),
			Assets::version( 'assets/css/doctor-ak-admin-dashboard.css' )
		);

		// The Add/Edit Doctor form's Weekly Hours section (see
		// doctor-ak-onboarding-sessions.js) reuses the same session-grid
		// markup/styles as the standalone Doctor Sessions form, so that
		// stylesheet is needed here too.
		wp_enqueue_style(
			'doctor-ak-portal-clinics',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-clinics.css',
			array( 'doctor-ak-portal-registration' ),
			Assets::version( 'assets/css/doctor-ak-clinics.css' )
		);

		// Searchable doctor/patient dropdowns (see
		// doctor-ak-searchable-select.js) — every dashboard section that
		// lists doctors or patients in a <select> reuses this same
		// progressive enhancement, so it's loaded unconditionally here
		// rather than duplicated per section below.
		wp_enqueue_style(
			'doctor-ak-portal-searchable-select',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-searchable-select.css',
			array( 'doctor-ak-portal-auth' ),
			Assets::version( 'assets/css/doctor-ak-searchable-select.css' )
		);

		wp_enqueue_script(
			'doctor-ak-portal-searchable-select',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-searchable-select.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-searchable-select.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-dashboard.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-dashboard.js' ),
			true
		);

		// The video call modal itself is built by JS on first use (see the
		// file's own docblock) — nothing to localize, just needs to be on
		// the page wherever a [data-join-video-call] "Join Call" button can
		// appear (Dashboard overview's "Latest Appointments" and the
		// Appointments section's table both have one).
		wp_enqueue_script(
			'doctor-ak-portal-video-call',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-video-call.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-video-call.js' ),
			true
		);

		// Used by the admin "Add/Edit Service" modal's Description field and
		// the "Add/Edit Doctor" form's Other Expertise field — enqueued
		// unconditionally (like the awards editor just below) rather than
		// gated to one section, since it's needed on more than one screen.
		wp_enqueue_script(
			'doctor-ak-portal-rich-text-editor',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-rich-text-editor.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-rich-text-editor.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-awards-editor',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-awards-editor.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-awards-editor.js' ),
			true
		);

		// Add/Edit Doctor form onboarding sections — Weekly Hours (per
		// clinic picked in "Align to Clinics") and the Services repeater.
		// Both no-op on any page without their target elements. Depend on
		// 'doctor-ak-portal-admin-dashboard' since that's the handle
		// dakAdminUsers (sessionDays/sessionPeriods/serviceCategories) is
		// localized onto below, and both read it at DOMContentLoaded.
		wp_enqueue_script(
			'doctor-ak-portal-onboarding-sessions',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-onboarding-sessions.js',
			array( 'doctor-ak-portal-admin-dashboard' ),
			Assets::version( 'assets/js/doctor-ak-onboarding-sessions.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-services-editor',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-services-editor.js',
			array( 'doctor-ak-portal-admin-dashboard' ),
			Assets::version( 'assets/js/doctor-ak-services-editor.js' ),
			true
		);

		// Collapsible steps (with live summaries) on the Add/Edit Doctor
		// form. No-op on any page without them.
		wp_enqueue_script(
			'doctor-ak-portal-doctor-form-sections',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-doctor-form-sections.js',
			array( 'doctor-ak-portal-onboarding-sessions', 'doctor-ak-portal-services-editor' ),
			Assets::version( 'assets/js/doctor-ak-doctor-form-sections.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-admin-appointments-chart',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-appointments-chart.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-admin-appointments-chart.js' ),
			true
		);

		// Registration.js defines and exposes the shared tag-style
		// window.DoctorAKPortal.initMultiSelect() enhancer the Add/Edit
		// Doctor/Patient form's specialization field reuses (same one the
		// registration form and the doctor's own profile-edit page use) —
		// every other init function it runs on load is a safe no-op here
		// since none of its target elements exist on this page.
		wp_enqueue_script(
			'doctor-ak-portal-registration',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-registration.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-registration.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-city-area-select',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-city-area-select.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-city-area-select.js' ),
			true
		);

		wp_enqueue_script(
			'doctor-ak-portal-admin-dashboard',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-dashboard.js',
			array( 'doctor-ak-portal-awards-editor', 'doctor-ak-portal-registration', 'doctor-ak-portal-city-area-select' ),
			Assets::version( 'assets/js/doctor-ak-admin-dashboard.js' ),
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
			'doctor-ak-portal-admin-dashboard',
			'dakAdminUsers',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( self::NONCE_ACTION ),
				'confirmDelete'  => __( 'Permanently delete this account? This cannot be undone.', 'doctor-ak-portal' ),
				'confirmDisable' => __( 'Deactivate this account? They will not be able to log in until reactivated.', 'doctor-ak-portal' ),
				'confirmEnable'  => __( 'Reactivate this account?', 'doctor-ak-portal' ),
				'genericError'   => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
				'locations'      => Locations::get_all(),
				// For the Add/Edit Doctor form's onboarding sections — the
				// Weekly Hours grid generated per clinic picked in "Align to
				// Clinics" (see doctor-ak-onboarding-sessions.js), and the
				// Services repeater's Category options (see
				// doctor-ak-services-editor.js). Passed as JS data since both
				// are built dynamically, not server-rendered per row.
				'sessionDays'    => Clinics::session_days(),
				'sessionPeriods' => Clinics::session_periods(),
				'serviceCategories' => Service_Categories::get_all(),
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

		if ( 'doctor-sessions' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_style(
				'doctor-ak-portal-clinics',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-clinics.css',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/css/doctor-ak-clinics.css' )
			);

			wp_enqueue_script(
				'doctor-ak-portal-city-area-select',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-city-area-select.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-city-area-select.js' ),
				true
			);

			wp_enqueue_script(
				'doctor-ak-portal-admin-sessions',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-sessions.js',
				array( 'doctor-ak-portal-city-area-select' ),
				Assets::version( 'assets/js/doctor-ak-admin-sessions.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-sessions',
				'dakAdminSessions',
				array(
					'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
					'nonce'           => wp_create_nonce( self::NONCE_ACTION ),
					'locations'       => Locations::get_all(),
					'clinicLocations' => Clinic_Locations::get_all(),
				)
			);

			if ( self::is_session_form_view() ) {
				wp_enqueue_script(
					'doctor-ak-portal-admin-session-form',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-session-form.js',
					array( 'doctor-ak-portal-admin-sessions', 'doctor-ak-portal-city-area-select' ),
					Assets::version( 'assets/js/doctor-ak-admin-session-form.js' ),
					true
				);
			}
		}

		if ( 'clinic' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_script(
				'doctor-ak-portal-city-area-select',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-city-area-select.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-city-area-select.js' ),
				true
			);

			wp_enqueue_script(
				'doctor-ak-portal-admin-clinic-locations',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-clinic-locations.js',
				array( 'doctor-ak-portal-city-area-select' ),
				Assets::version( 'assets/js/doctor-ak-admin-clinic-locations.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-clinic-locations',
				'dakAdminClinicLocations',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
					'locations' => Locations::get_all(),
				)
			);
		}

		if ( 'role-permissions' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-role-permissions',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-role-permissions.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-role-permissions.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-role-permissions',
				'dakRolePermissions',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( Role_Permissions_Handler::NONCE_ACTION ),
				)
			);
		}

		if ( 'locations' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-locations',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-locations.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-locations.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-locations',
				'dakLocations',
				array(
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'nonce'            => wp_create_nonce( Locations_Handler::NONCE_ACTION ),
					'defaultCountries' => Locations::default_seed_data(),
				)
			);
		}

		if ( 'settings' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-clinic-branding',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-clinic-branding.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-clinic-branding.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-clinic-branding',
				'dakClinicBranding',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( Clinic_Branding_Handler::NONCE_ACTION ),
				)
			);

			// Only a full admin gets the combined "Save Settings" button
			// (Clinic Branding + Home Videos + Home Testimonials +
			// Notification Preferences) — a receptionist has no Clinic
			// Branding/Home Videos/Home Testimonials section on their
			// cut-down Settings view (see prepare_data()'s 'settings'
			// branch), so keeps the Notification Preferences card's own
			// standalone save button.
			if ( ! self::is_receptionist() ) {
				wp_enqueue_script(
					'doctor-ak-portal-admin-home-videos',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-home-videos.js',
					array(),
					Assets::version( 'assets/js/doctor-ak-admin-home-videos.js' ),
					true
				);

				wp_localize_script(
					'doctor-ak-portal-admin-home-videos',
					'dakHomeVideos',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( Home_Videos_Handler::NONCE_ACTION ),
						'rows'    => Home_Videos::get_all(),
					)
				);

				wp_enqueue_script(
					'doctor-ak-portal-admin-home-testimonials',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-home-testimonials.js',
					array(),
					Assets::version( 'assets/js/doctor-ak-admin-home-testimonials.js' ),
					true
				);

				wp_localize_script(
					'doctor-ak-portal-admin-home-testimonials',
					'dakHomeTestimonials',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( Home_Testimonials_Handler::NONCE_ACTION ),
						'rows'    => Home_Testimonials::get_all(),
					)
				);

				wp_enqueue_script(
					'doctor-ak-portal-admin-google-reviews',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-google-reviews.js',
					array(),
					Assets::version( 'assets/js/doctor-ak-admin-google-reviews.js' ),
					true
				);

				wp_localize_script(
					'doctor-ak-portal-admin-google-reviews',
					'dakGoogleReviews',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( Google_Reviews_Handler::NONCE_ACTION ),
					)
				);

				wp_enqueue_script(
					'doctor-ak-portal-admin-settings-save',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-settings-save.js',
					array( 'doctor-ak-portal-admin-clinic-branding', 'doctor-ak-portal-admin-home-videos', 'doctor-ak-portal-admin-home-testimonials', 'doctor-ak-portal-notification-preferences' ),
					Assets::version( 'assets/js/doctor-ak-admin-settings-save.js' ),
					true
				);
			}
		}

		if ( 'billing' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-billing',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-billing.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-billing.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-billing',
				'dakAdminBilling',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);
		}

		if ( 'services' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_style(
				'doctor-ak-portal-clinics',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-clinics.css',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/css/doctor-ak-clinics.css' )
			);

			wp_enqueue_script(
				'doctor-ak-portal-admin-services',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-services.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-services.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-services',
				'dakAdminServices',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);

			if ( self::is_service_form_view() ) {
				wp_enqueue_script(
					'doctor-ak-portal-admin-service-form',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-service-form.js',
					array( 'doctor-ak-portal-admin-services' ),
					Assets::version( 'assets/js/doctor-ak-admin-service-form.js' ),
					true
				);
			}

			if ( self::is_categories_view() ) {
				wp_enqueue_script(
					'doctor-ak-portal-admin-service-categories',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-service-categories.js',
					array(),
					Assets::version( 'assets/js/doctor-ak-admin-service-categories.js' ),
					true
				);

				wp_localize_script(
					'doctor-ak-portal-admin-service-categories',
					'dakAdminServiceCategories',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
					)
				);
			}
		}

		if ( 'service-requests' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-service-requests',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-service-requests.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-service-requests.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-service-requests',
				'dakAdminServiceRequests',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);
		}

		// Videos (home page + Videos page): the upload/title/remove editor.
		if ( 'videos' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-home-videos',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-home-videos.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-home-videos.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-home-videos',
				'dakHomeVideos',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( Home_Videos_Handler::NONCE_ACTION ),
					'rows'      => Home_Videos::get_all(),
					'maxVideos' => Home_Videos::MAX_VIDEOS,
				)
			);
		}

		// Symptom mappings for "Find a doctor by symptoms" (administrators
		// only — not in RECEPTIONIST_ALLOWED_SECTIONS).
		if ( 'symptom-checker' === self::requested_section() && current_user_can( 'manage_options' ) ) {
			Symptom_Mappings_Handler::enqueue_screen_assets();
		}

		// Reviews (admins, or receptionists given it): copy/share a doctor's review link.
		if ( Admin_Reviews::SECTION === self::requested_section() && Admin_Reviews::can_manage() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-reviews',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-reviews.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-reviews.js' ),
				true
			);
		}

		// CRM (administrators and receptionists; access re-checked by Crm_Handler).
		if ( 'crm' === self::requested_section() ) {
			Crm_Handler::enqueue_screen_assets();
		}

		if ( 'blogs' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-blogs',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-blogs.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-blogs.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-blogs',
				'dakAdminBlogs',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);

			if ( self::is_blog_form_view() ) {
				wp_enqueue_script(
					'doctor-ak-portal-admin-blog-form',
					DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-blog-form.js',
					array( 'doctor-ak-portal-admin-blogs' ),
					Assets::version( 'assets/js/doctor-ak-admin-blog-form.js' ),
					true
				);
			}
		}


		if ( 'video-consultation' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_style(
				'doctor-ak-portal-clinics',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-clinics.css',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/css/doctor-ak-clinics.css' )
			);

			wp_enqueue_script(
				'doctor-ak-portal-admin-video-pricing',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-video-pricing.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-video-pricing.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-video-pricing',
				'dakAdminVideoPricing',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);
		}

		if ( in_array( self::requested_section(), array( 'doctor-requests', 'dashboard' ), true ) ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-doctor-requests',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-doctor-requests.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-doctor-requests.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-doctor-requests',
				'dakAdminDoctorRequests',
				array(
					'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
					'nonce'          => wp_create_nonce( self::NONCE_ACTION ),
					'confirmApprove' => __( 'Approve this doctor? They will be able to log in immediately.', 'doctor-ak-portal' ),
					'confirmReject'  => __( 'Reject this registration? They will not be able to log in.', 'doctor-ak-portal' ),
					/* translators: 1: PMDC number, 2: doctor's name. */
					'confirmPmdc'    => __( 'Confirm you have checked PMDC number %1$s on pmdc.pk, and that it belongs to Dr. %2$s with a valid licence.', 'doctor-ak-portal' ),
					'genericError'   => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
				)
			);
		}

		if ( 'appointments' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-registration',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-registration.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-registration.css' )
			);

			wp_enqueue_style(
				'doctor-ak-portal-clinics',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-clinics.css',
				array( 'doctor-ak-portal-registration' ),
				Assets::version( 'assets/css/doctor-ak-clinics.css' )
			);

			// Only the slot-card styles are reused here (see the "Add/Edit
			// Appointment" modal's date/time picker, which mirrors the public
			// booking page's slot grid instead of a free-text time field).
			wp_enqueue_style(
				'doctor-ak-portal-booking-page',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-booking-page.css',
				array( 'doctor-ak-portal-auth' ),
				Assets::version( 'assets/css/doctor-ak-booking-page.css' )
			);

			// "Reports" shared with an appointment before the consultation.
			Appointment_Reports_Handler::enqueue();

			wp_enqueue_script(
				'doctor-ak-portal-admin-appointments',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-appointments.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-appointments.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-appointments',
				'dakAdminAppointments',
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'nonce'      => wp_create_nonce( self::NONCE_ACTION ),
					// For the doctor_ak_available_slots AJAX action, which the
					// slot picker reuses from the public booking page (see
					// Booking_Handler::handle_get_available_slots()).
					'slotsNonce' => wp_create_nonce( Booking_Handler::NONCE_ACTION ),
					// "Today" in the site's scheduling timezone — the
					// Reschedule dialog's earliest date (the browser's own
					// clock/UTC date can be a day off).
					'today'      => Appointments::scheduling_now( 'Y-m-d' ),
				)
			);
		}

		// Dashboard overview's "Latest appointments" widget only needs the
		// standalone Mark Paid action (see doctor-ak-admin-appointments.js),
		// not the full Add/Edit/View/Refund modal machinery the Appointments
		// section above enqueues its extra CSS for.
		if ( 'dashboard' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-appointments',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-appointments.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-appointments.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-appointments',
				'dakAdminAppointments',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				)
			);
		}

		// The "Check In" action appears on both the Appointments table and
		// the Dashboard overview's "Latest appointments" widget.
		if ( in_array( self::requested_section(), array( 'appointments', 'dashboard' ), true ) ) {
			wp_enqueue_script(
				'doctor-ak-portal-check-in',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-check-in.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-check-in.js' ),
				true
			);

			$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

			wp_localize_script(
				'doctor-ak-portal-check-in',
				'dakCheckIn',
				array(
					'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
					'nonce'          => wp_create_nonce( Encounter_Handler::NONCE_ACTION ),
					'confirmMessage' => __( 'Check this patient in and open their encounter?', 'doctor-ak-portal' ),
					'genericError'   => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					'encounterUrl'   => $dashboard_url ? add_query_arg( 'section', 'encounter', $dashboard_url ) : '',
					// "Mark no-show" in the More menu (Appointment_Outcome).
					'outcomeNonce'      => wp_create_nonce( Appointment_Outcome::NONCE_ACTION ),
					/* translators: %s: patient name. */
					'noShowConfirm'     => __( 'Mark %s as a no-show for this appointment? It won’t be auto-completed and no review email is sent. You can undo this.', 'doctor-ak-portal' ),
					'undoNoShowConfirm' => __( 'Remove the no-show mark from this appointment?', 'doctor-ak-portal' ),
				)
			);
		}

		// Lab Tests → Orders: staff's "Book lab test" dialog; the date lists
		// (clinic holidays, a lab's closed days) and the price import screen.
		if ( Admin_Labs::SECTION === self::requested_section() && Admin_Labs::can_manage() ) {
			Admin_Labs::enqueue_booking();
			Admin_Labs::enqueue_package_form();
			wp_enqueue_script( 'doctor-ak-portal-date-list', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-date-list.js', array(), Assets::version( 'assets/js/doctor-ak-date-list.js' ), true );
		}

		if ( 'encounter' === self::requested_section() ) {
			wp_enqueue_style(
				'doctor-ak-portal-encounter',
				DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-encounter.css',
				array( 'doctor-ak-portal-dashboard' ),
				Assets::version( 'assets/css/doctor-ak-encounter.css' )
			);

			// Reports the patient shared before the visit (Encounter screen).
			Appointment_Reports_Handler::enqueue();

			// The Lab tests card's "Choose a lab" dialog.
			Admin_Labs::enqueue_lab_picker();

			wp_enqueue_script(
				'doctor-ak-portal-encounter',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-encounter.js',
				array( Admin_Labs::PICKER_SCRIPT ),
				Assets::version( 'assets/js/doctor-ak-encounter.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-encounter',
				'dakEncounter',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'nonce'        => wp_create_nonce( Encounter_Handler::NONCE_ACTION ),
					'genericError' => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					'confirmCloseMessage' => __( 'Close this encounter and check the patient out? This cannot be undone.', 'doctor-ak-portal' ),
				)
			);
		}

		if ( 'encounters' === self::requested_section() ) {
			wp_enqueue_script(
				'doctor-ak-portal-admin-encounters',
				DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-encounters.js',
				array(),
				Assets::version( 'assets/js/doctor-ak-admin-encounters.js' ),
				true
			);

			wp_localize_script(
				'doctor-ak-portal-admin-encounters',
				'dakAdminEncounters',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'nonce'        => wp_create_nonce( Encounter_Handler::NONCE_ACTION ),
					'confirmDelete' => __( 'Delete this encounter? This removes its problems, prescriptions, bill items, and reports, and cannot be undone.', 'doctor-ak-portal' ),
					'genericError' => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					'doctorsByClinicLocation' => $this->doctors_by_clinic_location(),
					'noDoctorsMessage' => __( 'No doctors practice at this clinic yet.', 'doctor-ak-portal' ),
					'encounterUrl' => Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ) ? add_query_arg( 'section', 'encounter', Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ) ) : '',
				)
			);
		}
	}

	/**
	 * The "Symptom mappings" section (drawn by
	 * doctor-ak-symptom-mappings-admin.js).
	 *
	 * @return string
	 */
	private function symptom_checker_section_html() {
		return Symptom_Mappings_Handler::screen_html( $this->template_loader );
	}

	/**
	 * Reads the current 'section' query var, validated against the sidebar's
	 * known section slugs. Defaults to 'dashboard'.
	 *
	 * @return string
	 */
	public static function requested_section() {
		if ( ! isset( $_GET['section'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$section = 'dashboard';
		} else {
			$section = sanitize_key( wp_unslash( $_GET['section'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$section = ( array_key_exists( $section, self::all_sections() ) || in_array( $section, self::HIDDEN_SECTIONS, true ) ) ? $section : 'dashboard';
		}

		if ( self::is_receptionist() && ! self::receptionist_can_access( $section ) ) {
			return 'dashboard';
		}

		if ( current_user_can( 'manage_options' ) && ! self::admin_can_access( $section ) ) {
			return 'dashboard';
		}

		return $section;
	}

	/**
	 * Whether the current user is logged in as a Receptionist (and not also
	 * a full Administrator — `manage_options` always wins/sees everything).
	 *
	 * @return bool
	 */
	private static function is_receptionist() {
		if ( current_user_can( 'manage_options' ) ) {
			return false;
		}

		return in_array( Roles::RECEPTIONIST_ROLE, (array) wp_get_current_user()->roles, true );
	}

	/**
	 * The logged-in receptionist's assigned clinic locations (see
	 * Clinic_Locations::RECEPTIONIST_META_KEY) — empty array means
	 * unassigned/front-desk-for-all, same convention used everywhere else
	 * this meta is read (e.g. Notification_Center::receptionist_ids_for_clinic_location()).
	 * Only meaningful when is_receptionist() is true; call sites are
	 * expected to check that first.
	 *
	 * @return int[]
	 */
	private static function receptionist_assigned_clinic_location_ids() {
		return array_map( 'intval', (array) get_user_meta( get_current_user_id(), Clinic_Locations::RECEPTIONIST_META_KEY, true ) );
	}

	/**
	 * Every service name on an appointment (all its services, plus the name
	 * saved on the booking), lowercased — for the Procedure filter.
	 *
	 * @param array $row Row from Appointments::all_for_admin().
	 * @return string[]
	 */
	private static function appointment_service_names( array $row ) {
		static $names_by_id = array();

		$ids   = array_filter( array_merge( (array) $row['service_ids'], array( (int) $row['service_id'] ) ) );
		$names = array();

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $service_id ) {
			if ( ! array_key_exists( $service_id, $names_by_id ) ) {
				$service                    = Services::find( $service_id );
				$names_by_id[ $service_id ] = $service ? mb_strtolower( trim( (string) $service['name'] ) ) : '';
			}

			if ( '' !== $names_by_id[ $service_id ] ) {
				$names[] = $names_by_id[ $service_id ];
			}
		}

		// The name saved on the appointment itself (older bookings, or a
		// service since renamed/deleted).
		if ( '' !== trim( (string) $row['service_name'] ) ) {
			$names[] = mb_strtolower( trim( (string) $row['service_name'] ) );
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Every service category on an appointment (from all its services) —
	 * for the Category filter. A service with no category, or one whose
	 * category was since deleted, counts as the catch-all category, the same
	 * way the public services directory groups it.
	 *
	 * @param array $row Row from Appointments::all_for_admin().
	 * @return string[] Category slugs.
	 */
	private static function appointment_service_categories( array $row ) {
		static $category_by_id = array();

		$known = Service_Categories::get_all();
		$ids   = array_filter( array_merge( (array) $row['service_ids'], array( (int) $row['service_id'] ) ) );
		$slugs = array();

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $service_id ) {
			if ( ! array_key_exists( $service_id, $category_by_id ) ) {
				$service = Services::find( $service_id );

				if ( ! $service ) {
					$category_by_id[ $service_id ] = '';
				} else {
					$slug                          = (string) $service['category'];
					$category_by_id[ $service_id ] = isset( $known[ $slug ] ) ? $slug : Service_Categories::fallback_slug();
				}
			}

			if ( '' !== $category_by_id[ $service_id ] ) {
				$slugs[] = $category_by_id[ $service_id ];
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Resolves an appointment's Clinic_Locations ID from its Clinics row ID
	 * (0 for a video consultation, which has no physical location) — shared
	 * by every place that scopes a receptionist's view down to their
	 * assigned clinics (overview_data(), the 'appointments' section, and the
	 * 'encounters' section).
	 *
	 * @param int $clinic_id Clinics table row ID, or 0/empty for video.
	 * @return int
	 */
	private static function clinic_location_id_for_clinic( $clinic_id ) {
		if ( empty( $clinic_id ) ) {
			return 0;
		}

		$clinic = Clinics::find( $clinic_id );

		return $clinic ? (int) $clinic['clinic_location_id'] : 0;
	}

	/**
	 * Whether a receptionist scoped to specific clinics should see a row at
	 * a given Clinics row ID — a video consultation (clinic_id 0, no
	 * physical clinic) always passes, regardless of what's assigned, same
	 * as a receptionist with no clinics assigned at all (front-desk for
	 * everything). Only a physical-clinic row is actually checked against
	 * the assigned list. Centralizes the one gotcha every clinic_location_id_
	 * for_clinic() call site (overview_data(), 'appointments', 'encounters')
	 * needs to get right: clinic_location_id_for_clinic(0) resolves to 0,
	 * which is never a real Clinic_Locations ID, so a naive
	 * `in_array( 0, $assigned, true )` check would wrongly filter every
	 * video appointment out.
	 *
	 * @param int   $clinic_id                    Clinics table row ID, or 0/empty for video.
	 * @param int[] $assigned_clinic_location_ids Receptionist's assigned Clinic_Locations IDs (already known non-empty by callers).
	 * @return bool
	 */
	private static function receptionist_can_see_clinic( $clinic_id, array $assigned_clinic_location_ids ) {
		if ( empty( $clinic_id ) ) {
			return true;
		}

		return in_array( self::clinic_location_id_for_clinic( $clinic_id ), $assigned_clinic_location_ids, true );
	}

	/**
	 * Flattens NAV_GROUPS into a single section slug => label map.
	 *
	 * @return array
	 */
	private static function all_sections() {
		return array_merge( ...array_values( self::NAV_GROUPS ) );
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

		$user             = wp_get_current_user();
		$is_receptionist  = in_array( Roles::RECEPTIONIST_ROLE, (array) $user->roles, true );

		if ( ! current_user_can( 'manage_options' ) && ! $is_receptionist ) {
			$fallback_shortcode = in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ? 'doctor_dashboard' : 'patient_dashboard';

			return $this->template_loader->get_template(
				'dashboard/access-denied.php',
				array(
					'reason'        => 'wrong_role',
					'dashboard_url' => Page_Finder::url_for_shortcode( $fallback_shortcode ),
				)
			);
		}

		return $this->template_loader->get_template( 'dashboard/admin-dashboard.php', $this->prepare_data() );
	}

	/**
	 * Maps each search group key to the nav section slug that gates it (see
	 * receptionist_can_access()/admin_can_access()), for handle_search()'s
	 * per-group visibility check. The 'admin' group has no section of its
	 * own (there's no in-dashboard Administrators list) — it's gated purely
	 * on 'manage_options' in search_group_allowed() below, so it's absent
	 * from this map on purpose.
	 *
	 * @var array
	 */
	const SEARCH_GROUP_SECTIONS = array(
		'doctors'          => 'doctors',
		'patients'         => 'patients',
		'appointments'     => 'appointments',
		'receptionist'     => 'receptionist',
		'services'         => 'services',
		'doctor_sessions'  => 'doctor-sessions',
		'clinic_locations' => 'clinic',
		'doctor_requests'  => 'doctor-requests',
		'encounters'       => 'encounters',
	);

	/**
	 * Whether the current user (full Administrator or Receptionist) may see
	 * results for a given search group — the same section-level gating
	 * requested_section() already enforces for full page navigation
	 * (RECEPTIONIST_ALLOWED_SECTIONS ceiling + Role_Permissions toggle for a
	 * Receptionist; Role_Permissions toggle alone for a full Administrator),
	 * so a tab an admin has switched off for a role disappears from that
	 * role's search results too, not just its sidebar.
	 *
	 * @param string $group_key One of the SEARCH_GROUP_SECTIONS keys, or 'admin'.
	 * @return bool
	 */
	private static function search_group_allowed( $group_key ) {
		if ( 'admin' === $group_key ) {
			return current_user_can( 'manage_options' );
		}

		if ( ! isset( self::SEARCH_GROUP_SECTIONS[ $group_key ] ) ) {
			return false;
		}

		$slug = self::SEARCH_GROUP_SECTIONS[ $group_key ];

		if ( self::is_receptionist() ) {
			return self::receptionist_can_access( $slug );
		}

		return self::admin_can_access( $slug );
	}

	/**
	 * AJAX: the topbar search box — up to 5 matches per group (Doctors,
	 * Patients, Receptionists, Admins, Appointments, Services, Doctor
	 * Sessions, Clinic Locations, Doctor Requests, Encounters) whose
	 * name/email/etc. contains the query, for a click-to-jump dropdown.
	 * Every group is gated by search_group_allowed() so a Receptionist only
	 * ever gets back groups they already have section access to — a group
	 * they can't see is simply absent from the response, same as an empty
	 * one (see the JS's renderResults()).
	 *
	 * @return void
	 */
	public function handle_search() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! self::is_receptionist() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';

		if ( mb_strlen( $query ) < 2 ) {
			wp_send_json_success( array() );
		}

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$section_url   = function ( $slug ) use ( $dashboard_url ) {
			return $dashboard_url ? add_query_arg( 'section', $slug, $dashboard_url ) : '';
		};

		$results = array();

		foreach ( array_keys( self::SEARCH_GROUP_SECTIONS ) as $group_key ) {
			if ( ! self::search_group_allowed( $group_key ) ) {
				continue;
			}

			switch ( $group_key ) {
				case 'doctors':
					$results[ $group_key ] = self::search_users_for_dropdown( Roles::DOCTOR_ROLE, $query, $section_url( 'doctors' ) );
					break;
				case 'patients':
					$results[ $group_key ] = self::search_users_for_dropdown( Roles::PATIENT_ROLE, $query, $section_url( 'patients' ) );
					break;
				case 'receptionist':
					$results[ $group_key ] = self::search_users_for_dropdown( Roles::RECEPTIONIST_ROLE, $query, $section_url( 'receptionist' ) );
					break;
				case 'appointments':
					$results[ $group_key ] = self::search_appointments_for_dropdown( $query, $section_url( 'appointments' ) );
					break;
				case 'services':
					$results[ $group_key ] = self::search_services_for_dropdown( $query, $section_url( 'services' ) );
					break;
				case 'doctor_sessions':
					$results[ $group_key ] = self::search_clinics_for_dropdown( $query, $section_url( 'doctor-sessions' ) );
					break;
				case 'clinic_locations':
					$results[ $group_key ] = self::search_clinic_locations_for_dropdown( $query, $section_url( 'clinic' ) );
					break;
				case 'doctor_requests':
					$results[ $group_key ] = self::search_doctor_requests_for_dropdown( $query, $section_url( 'doctor-requests' ) );
					break;
				case 'encounters':
					$results[ $group_key ] = self::search_encounters_for_dropdown( $query, $section_url( 'encounters' ) );
					break;
			}
		}

		if ( self::search_group_allowed( 'admin' ) ) {
			$results['admin'] = self::search_admins_for_dropdown( $query );
		}

		wp_send_json_success( $results );
	}

	/**
	 * The user ID in a typed P number ("P-041", "P041", "p - 41"), or 0
	 * when the text isn't one.
	 *
	 * @param string $query Search text.
	 * @return int
	 */
	private static function patient_id_from_number( $query ) {
		return preg_match( '/^\s*p\s*-?\s*0*(\d+)\s*$/i', (string) $query, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Up to 5 users of a role matching a search, shaped for handle_search()'s
	 * dropdown response.
	 *
	 * @param string $role        Role slug.
	 * @param string $query       Search text.
	 * @param string $section_url Section URL the result links into.
	 * @return array
	 */
	private static function search_users_for_dropdown( $role, $query, $section_url ) {
		$users = get_users(
			array(
				'role'           => $role,
				'search'         => '*' . $query . '*',
				'search_columns' => array( 'display_name', 'user_email' ),
				'number'         => 5,
				'orderby'        => 'display_name',
			)
		);

		// A patient's P number ("P-041", "P041", "p-41") finds that patient.
		if ( Roles::PATIENT_ROLE === $role ) {
			$by_number = self::patient_id_from_number( $query );
			$match     = $by_number > 0 ? get_userdata( $by_number ) : false;

			if ( $match && in_array( Roles::PATIENT_ROLE, (array) $match->roles, true ) ) {
				$users = array_merge(
					array( $match ),
					array_filter(
						$users,
						function ( $user ) use ( $by_number ) {
							return (int) $user->ID !== $by_number;
						}
					)
				);
			}
		}

		return array_map(
			function ( $user ) use ( $section_url, $role ) {
				return array(
					'label'    => $user->display_name,
					'sublabel' => Roles::PATIENT_ROLE === $role ? Appointments::patient_number( $user->ID ) . ' · ' . $user->user_email : $user->user_email,
					'url'      => $section_url ? esc_url_raw( $section_url . '#dak-user-' . $user->ID ) : '',
				);
			},
			$users
		);
	}

	/**
	 * Up to 5 appointments whose patient/doctor/guest name contains the
	 * query, shaped for handle_search()'s dropdown response. Scans the same
	 * (already capped-at-200) recent-appointments set the Appointments
	 * section itself loads, so this stays cheap without a dedicated query.
	 *
	 * @param string $query         Search term.
	 * @param string $appointments_url Base URL of the Appointments section ('' if unresolvable).
	 * @return array
	 */
	private static function search_appointments_for_dropdown( $query, $appointments_url ) {
		$needle  = mb_strtolower( $query );
		$results = array();

		foreach ( Appointments::all_for_admin() as $row ) {
			if ( ! self::appointment_matches_search( $row, $needle ) ) {
				continue;
			}

			$results[] = array(
				'label'    => sprintf(
					/* translators: 1: patient name, 2: doctor name. */
					__( '%1$s with Dr. %2$s', 'doctor-ak-portal' ),
					$row['patient_name'],
					$row['doctor_name']
				),
				'sublabel' => $row['date'] . ' · ' . $row['time'],
				'url'      => $appointments_url ? esc_url_raw( $appointments_url . '#dak-appointment-' . $row['id'] ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Encounters search: everything the Appointments search matches on the
	 * encounter's appointment (patient, doctor, phone, APT number), plus the
	 * ENC number — and the patient/doctor recorded on the encounter itself
	 * when its appointment has since been deleted.
	 *
	 * @param array  $encounter Encounter row with its 'appointment'.
	 * @param string $needle    Lower-case search text.
	 * @return bool
	 */
	private static function encounter_matches_search( array $encounter, $needle ) {
		if ( false !== mb_strpos( sprintf( 'enc-%04d', $encounter['id'] ), $needle ) ) {
			return true;
		}

		$appointment = isset( $encounter['appointment'] ) && is_array( $encounter['appointment'] ) ? $encounter['appointment'] : array();

		if ( ! empty( $appointment ) && self::appointment_matches_search( $appointment, $needle ) ) {
			return true;
		}

		$names = array();

		foreach ( array( 'patient_id', 'doctor_id' ) as $key ) {
			$user = ! empty( $encounter[ $key ] ) ? get_userdata( (int) $encounter[ $key ] ) : false;

			if ( $user ) {
				$names[] = $user->display_name . ' ' . $user->first_name . ' ' . $user->last_name;
			}
		}

		return false !== mb_strpos( mb_strtolower( implode( ' ', $names ) ), $needle );
	}

	/**
	 * Whether an appointment row matches a search term: patient, doctor or
	 * guest name, the APT-0123 reference, or the patient's phone. Phone
	 * matching ignores spaces/dashes and a leading 0 or +92, so
	 * "0300 1234567", "03001234567" and "+923001234567" all find the same
	 * patient.
	 *
	 * @param array  $row    Row from Appointments::all_for_admin().
	 * @param string $needle Lower-cased search term.
	 * @return bool
	 */
	private static function appointment_matches_search( array $row, $needle ) {
		$haystack = mb_strtolower( $row['patient_name'] . ' ' . $row['doctor_name'] . ' ' . $row['guest_name'] . ' ' . sprintf( 'apt-%04d', $row['id'] ) . ' ' . $row['patient_phone'] );

		if ( false !== mb_strpos( $haystack, $needle ) ) {
			return true;
		}

		$needle_digits = preg_replace( '/^(?:92|0)+/', '', preg_replace( '/\D+/', '', $needle ) );
		$phone_digits  = preg_replace( '/\D+/', '', (string) $row['patient_phone'] );

		return strlen( $needle_digits ) >= 4 && '' !== $phone_digits && false !== strpos( $phone_digits, $needle_digits );
	}

	/**
	 * Up to 5 services across every doctor whose name/category/doctor name
	 * contains the query, shaped for handle_search()'s dropdown response.
	 *
	 * @param string $query        Search term.
	 * @param string $services_url Base URL of the Services section ('' if unresolvable).
	 * @return array
	 */
	private static function search_services_for_dropdown( $query, $services_url ) {
		$needle  = mb_strtolower( $query );
		$results = array();

		foreach ( Services::all_flat_for_admin( array( 'number' => 200 ) ) as $service ) {
			$haystack = mb_strtolower( $service['name'] . ' ' . $service['category_label'] . ' ' . $service['doctor']['name'] );

			if ( false === mb_strpos( $haystack, $needle ) ) {
				continue;
			}

			$results[] = array(
				'label'    => $service['name'],
				'sublabel' => sprintf( /* translators: %s: doctor name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $service['doctor']['name'] ),
				'url'      => $services_url ? esc_url_raw( $services_url . '#dak-service-' . $service['id'] ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Up to 5 clinics ("Doctor Sessions") across every doctor whose
	 * name/city/doctor name contains the query, shaped for handle_search()'s
	 * dropdown response.
	 *
	 * @param string $query               Search term.
	 * @param string $doctor_sessions_url Base URL of the Doctor Sessions section ('' if unresolvable).
	 * @return array
	 */
	private static function search_clinics_for_dropdown( $query, $doctor_sessions_url ) {
		$needle  = mb_strtolower( $query );
		$results = array();

		foreach ( Clinics::all_flat_for_admin( array( 'number' => 200 ) ) as $clinic ) {
			$haystack = mb_strtolower( $clinic['name'] . ' ' . $clinic['city_label'] . ' ' . $clinic['doctor']['name'] );

			if ( false === mb_strpos( $haystack, $needle ) ) {
				continue;
			}

			$results[] = array(
				'label'    => $clinic['name'],
				'sublabel' => sprintf( /* translators: %s: doctor name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $clinic['doctor']['name'] ),
				'url'      => $doctor_sessions_url ? esc_url_raw( $doctor_sessions_url . '#dak-clinic-' . $clinic['id'] ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Up to 5 clinic locations whose name/address/city contains the query,
	 * shaped for handle_search()'s dropdown response.
	 *
	 * @param string $query      Search term.
	 * @param string $clinic_url Base URL of the Clinic section ('' if unresolvable).
	 * @return array
	 */
	private static function search_clinic_locations_for_dropdown( $query, $clinic_url ) {
		$needle  = mb_strtolower( $query );
		$results = array();

		foreach ( Clinic_Locations::get_all() as $location ) {
			$haystack = mb_strtolower( $location['name'] . ' ' . $location['address'] . ' ' . $location['city_label'] );

			if ( false === mb_strpos( $haystack, $needle ) ) {
				continue;
			}

			$results[] = array(
				'label'    => $location['name'],
				'sublabel' => '' !== $location['address'] ? $location['address'] : $location['city_label'],
				'url'      => $clinic_url ? esc_url_raw( $clinic_url . '#dak-clinic-location-' . $location['id'] ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Up to 5 pending doctor registrations whose name/email contains the
	 * query, shaped for handle_search()'s dropdown response. Mirrors the
	 * 'pending' filter Doctor_Requests_Handler enforces before approving/
	 * rejecting a request.
	 *
	 * @param string $query              Search term.
	 * @param string $doctor_requests_url Base URL of the Doctor Requests section ('' if unresolvable).
	 * @return array
	 */
	private static function search_doctor_requests_for_dropdown( $query, $doctor_requests_url ) {
		$doctors = get_users(
			array(
				'role'           => Roles::DOCTOR_ROLE,
				'search'         => '*' . $query . '*',
				'search_columns' => array( 'display_name', 'user_email' ),
				'number'         => 50,
				'orderby'        => 'display_name',
			)
		);

		$results = array();

		foreach ( $doctors as $doctor ) {
			if ( 'pending' !== get_user_meta( $doctor->ID, 'doctor_ak_registration_status', true ) ) {
				continue;
			}

			$results[] = array(
				'label'    => $doctor->display_name,
				'sublabel' => $doctor->user_email,
				'url'      => $doctor_requests_url ? esc_url_raw( $doctor_requests_url . '#dak-doctor-request-' . $doctor->ID ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Up to 5 encounters across every doctor whose patient/doctor name
	 * contains the query, shaped for handle_search()'s dropdown response.
	 *
	 * @param string $query          Search term.
	 * @param string $encounters_url Base URL of the Encounters section ('' if unresolvable).
	 * @return array
	 */
	private static function search_encounters_for_dropdown( $query, $encounters_url ) {
		$needle  = mb_strtolower( $query );
		$results = array();

		foreach ( Encounters::all_flat_for_admin( array( 'number' => 200 ) ) as $encounter ) {
			$appointment = isset( $encounter['appointment'] ) ? $encounter['appointment'] : array();
			$patient_name = isset( $appointment['patient_name'] ) ? $appointment['patient_name'] : '';
			$doctor_name  = isset( $appointment['doctor_name'] ) ? $appointment['doctor_name'] : '';

			$haystack = mb_strtolower( $patient_name . ' ' . $doctor_name );

			if ( false === mb_strpos( $haystack, $needle ) ) {
				continue;
			}

			$results[] = array(
				'label'    => '' !== $patient_name ? $patient_name : __( 'Unknown patient', 'doctor-ak-portal' ),
				'sublabel' => '' !== $doctor_name ? sprintf( /* translators: %s: doctor name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $doctor_name ) : '',
				'url'      => $encounters_url ? esc_url_raw( $encounters_url . '#dak-encounter-' . $encounter['id'] ) : '',
			);

			if ( count( $results ) >= 5 ) {
				break;
			}
		}

		return $results;
	}

	/**
	 * Up to 5 full Administrators whose name/email contains the query,
	 * shaped for handle_search()'s dropdown response. Links to the WP core
	 * user-edit screen since there's no in-dashboard Administrators list to
	 * deep-link into.
	 *
	 * @param string $query Search term.
	 * @return array
	 */
	private static function search_admins_for_dropdown( $query ) {
		$admins = get_users(
			array(
				'role'           => 'administrator',
				'search'         => '*' . $query . '*',
				'search_columns' => array( 'display_name', 'user_email' ),
				'number'         => 5,
				'orderby'        => 'display_name',
			)
		);

		return array_map(
			function ( $user ) {
				return array(
					'label'    => $user->display_name,
					'sublabel' => $user->user_email,
					'url'      => esc_url_raw( admin_url( 'user-edit.php?user_id=' . $user->ID ) ),
				);
			},
			$admins
		);
	}

	/**
	 * AJAX: re-renders the Appointments section for a new set of filters,
	 * without a full page reload. Reuses section_content_html() unchanged by
	 * populating $_GET from the posted filters first, so the returned markup
	 * is byte-for-byte what a normal page load with the same query args
	 * would have produced.
	 *
	 * @return void
	 */
	public function handle_filter_appointments() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! self::is_receptionist() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		foreach ( array( 'patient_id', 'date_from', 'date_to', 'doctor_id', 'payment_status', 'range', 'search', 'sort', 'clinic', 'visit', 'category', 'status', 'specialty' ) as $key ) {
			$_GET[ $key ] = isset( $_POST[ $key ] ) ? $_POST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce already verified above; section_content_html() sanitizes each value itself, same as it does for a real $_GET.
		}

		wp_send_json_success( array( 'html' => $this->section_content_html( 'appointments' ) ) );
	}

	/**
	 * AJAX: re-renders the Encounters section for a new set of filters —
	 * same approach as handle_filter_appointments().
	 *
	 * @return void
	 */
	public function handle_filter_encounters() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! self::is_receptionist() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		foreach ( array( 'patient_id', 'date_from', 'date_to', 'doctor_id', 'status', 'search', 'sort', 'clinic', 'visit', 'service', 'payment_status' ) as $key ) {
			$_GET[ $key ] = isset( $_POST[ $key ] ) ? $_POST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce verified above; section_content_html() sanitizes each value.
		}

		wp_send_json_success( array( 'html' => $this->section_content_html( 'encounters' ) ) );
	}

	/**
	 * AJAX: re-renders the Doctors/Patients/Receptionists table for a new
	 * set of filters, without a full page reload. Same $_GET-populating
	 * approach as handle_filter_appointments().
	 *
	 * @return void
	 */
	public function handle_filter_users() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';

		if ( ! in_array( $section, array( 'doctors', 'patients', 'receptionist', 'all-users' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid section.', 'doctor-ak-portal' ) ), 400 );
		}

		$is_receptionist = self::is_receptionist();

		if ( ! current_user_can( 'manage_options' ) && ! ( $is_receptionist && self::receptionist_can_access( $section ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( current_user_can( 'manage_options' ) && ! self::admin_can_access( $section ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( 'all-users' === $section ) {
			foreach ( array( 'role', 'search' ) as $key ) {
				$_GET[ $key ] = isset( $_POST[ $key ] ) ? $_POST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce already verified above; all_users_section_html() sanitizes each value itself, same as it does for a real $_GET.
			}

			wp_send_json_success( array( 'html' => $this->all_users_section_html() ) );
		}

		foreach ( array( 'status', 'specialization', 'clinic_location_id', 'search', 'sort', 'sessions' ) as $key ) {
			$_GET[ $key ] = isset( $_POST[ $key ] ) ? $_POST[ $key ] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce already verified above; users_section_html() sanitizes each value itself, same as it does for a real $_GET.
		}

		wp_send_json_success( array( 'html' => $this->users_section_html( $section ) ) );
	}

	/**
	 * Gathers the data the admin dashboard template needs: the sidebar's nav
	 * structure plus whichever content the active section requires.
	 *
	 * @return array
	 */
	private function prepare_data() {
		$section       = self::requested_section();
		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$all_sections  = self::all_sections();

		$unread_notifications_count = Notification_Center::unread_count( get_current_user_id() );
		$pending_doctors_count      = self::pending_doctors_count();
		$is_receptionist            = self::is_receptionist();

		$nav_groups = array();

		foreach ( self::NAV_GROUPS as $group_label => $items ) {
			$group_items = array();

			foreach ( $items as $slug => $label ) {
				if ( $is_receptionist && ! self::receptionist_can_access( $slug ) ) {
					continue;
				}

				if ( current_user_can( 'manage_options' ) && ! self::admin_can_access( $slug ) ) {
					continue;
				}

				$badge = 0;

				if ( 'notifications' === $slug ) {
					$badge = $unread_notifications_count;
				} elseif ( 'doctor-requests' === $slug ) {
					$badge = $pending_doctors_count;
				} elseif ( Admin_Doctor_Changes::SECTION === $slug ) {
					// Doctors' clinic/session/service/price changes awaiting approval.
					$badge = Doctor_Change_Requests::pending_count();
				} elseif ( 'service-requests' === $slug ) {
					$badge = Service_Requests::pending_count();
				} elseif ( Admin_Reviews::SECTION === $slug ) {
					// Reviews from a review link waiting for approval.
					$counts = Doctor_Reviews::status_counts();
					$badge  = $counts[ Doctor_Reviews::STATUS_PENDING ];
				} elseif ( Admin_Labs::SECTION === $slug ) {
					// Booked lab tests waiting for their sample.
					$badge = Admin_Labs::badge_count();
				} elseif ( Admin_Lab_Directory::SECTION === $slug ) {
					// Labs' own changes waiting for approval.
					$badge = Admin_Lab_Directory::badge_count();
				}

				$group_items[] = array(
					'slug'      => $slug,
					'label'     => $label,
					'url'       => $dashboard_url ? add_query_arg( 'section', $slug, $dashboard_url ) : '',
					'is_active' => $slug === $section,
					'badge'     => $badge,
				);
			}

			if ( empty( $group_items ) ) {
				continue;
			}

			$nav_groups[] = array(
				'label' => $group_label,
				'items' => $group_items,
			);
		}

		$is_users_section  = in_array( $section, array( 'doctors', 'patients', 'receptionist' ), true );
		// Receptionists get full Add/Edit access to the Doctors/Patients
		// tables (see RECEPTIONIST_ALLOWED_SECTIONS) but the 'receptionist'
		// staff-account tab itself stays administrator-only — it's not in
		// RECEPTIONIST_ALLOWED_SECTIONS so requested_section() already
		// redirects a receptionist away from it before this point, but the
		// explicit check here is defense-in-depth against a form view being
		// reached some other way.
		$is_user_form_view = $is_users_section && self::is_user_form_view()
			&& ( ! $is_receptionist || in_array( $section, array( 'doctors', 'patients' ), true ) );

		$modal_html = '';

		if ( 'encounters' === $section ) {
			$modal_html = $this->add_encounter_modal_html();
		} elseif ( 'video-consultation' === $section ) {
			$modal_html = $this->video_pricing_modal_html();
		} elseif ( 'appointments' === $section ) {
			$modal_html = $this->appointment_modal_html();
		} elseif ( 'clinic' === $section ) {
			$modal_html = $this->clinic_location_modal_html();
		} elseif ( 'doctors' === $section && ! $is_user_form_view ) {
			// Shared "Doctor details" dialog shell — printed outside the
			// live-filter target so filtering never destroys it; each row
			// carries its own <template> that fills it.
			$modal_html = $this->template_loader->get_template( 'modal/admin-doctor-view-modal.php', array() );
		}

		if ( $is_user_form_view ) {
			$content_html = $this->user_form_screen_html( $section );
		} elseif ( $is_users_section ) {
			$content_html = $this->users_section_html( $section );
		} elseif ( 'all-users' === $section ) {
			$content_html = $this->all_users_section_html();
		} else {
			$content_html = $this->section_content_html( $section );
		}

		return array(
			'section'           => $section,
			'section_label'     => isset( $all_sections[ $section ] ) ? $all_sections[ $section ] : $section,
			'nav_groups'        => $nav_groups,
			'dashboard_url'     => $dashboard_url,
			'logout_url'        => wp_logout_url( Page_Finder::url_for_shortcode( 'doctor_login' ) ),
			'current_user'      => wp_get_current_user(),
			'avatar_url'        => self::avatar_url( get_current_user_id() ),
			'profile_url'       => admin_url( 'profile.php' ),
			'content_html'      => $content_html,
			'modal_html'        => $modal_html,
			'role'              => $is_users_section ? $this->role_for_section( $section ) : '',
			'is_users_section'  => $is_users_section,
			'is_user_form_view' => $is_user_form_view,
			'is_receptionist'   => $is_receptionist,
			'unread_notifications_count' => $unread_notifications_count,
			'notifications_url'          => $dashboard_url ? add_query_arg( 'section', 'notifications', $dashboard_url ) : '',
		);
	}

	/**
	 * A user's display name, preferring first+last name over the WordPress
	 * display_name (which may just be their username) — same fallback
	 * row_data() uses for the accounts table.
	 *
	 * @param \WP_User $user User.
	 * @return string
	 */
	private static function display_name( \WP_User $user ) {
		$name = trim( $user->first_name . ' ' . $user->last_name );

		return '' !== $name ? $name : $user->display_name;
	}

	/**
	 * Whether the current request wants the full-screen Add/Edit Doctor or
	 * Patient form instead of the accounts table (`?view=form`, optionally
	 * with `&user_id=X` to edit; without it, it's the "Add" form).
	 *
	 * @return bool
	 */
	private static function is_user_form_view() {
		return isset( $_GET['view'] ) && 'form' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Whether the current request wants the full-screen Add/Edit Service
	 * form instead of the Services table (`?view=form`, optionally with
	 * `&service_id=X` to edit; without it, it's the "Add" form). Mirrors
	 * is_user_form_view()/is_session_form_view() for the 'services' section.
	 *
	 * @return bool
	 */
	private static function is_service_form_view() {
		return isset( $_GET['view'] ) && 'form' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Whether the current request wants the Services section's "Categories"
	 * tab instead of the Services table (`?view=categories`). Mirrors
	 * is_service_form_view() for the same 'services' section.
	 *
	 * @return bool
	 */
	private static function is_categories_view() {
		return isset( $_GET['view'] ) && 'categories' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Whether the current request wants the full-screen Add/Edit Blog Post
	 * form instead of the Blogs table (`?view=form`, optionally with
	 * `&blog_id=X` to edit). Mirrors is_service_form_view() for the 'blogs' section.
	 *
	 * @return bool
	 */
	private static function is_blog_form_view() {
		return isset( $_GET['view'] ) && 'form' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Whether the current request wants the full-screen Add/Edit Session
	 * form instead of the Doctor Sessions table (`?view=form`, optionally
	 * with `&clinic_id=X` to edit; without it, it's the "Add" form). Mirrors
	 * is_user_form_view() for the 'doctor-sessions'/'clinic' section.
	 *
	 * @return bool
	 */
	private static function is_session_form_view() {
		return isset( $_GET['view'] ) && 'form' === sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
	}

	/**
	 * Renders the full-screen Add/Edit Session form (replaces the Doctor
	 * Sessions table content area when `?view=form` is present) — a
	 * Country/City/Area-aware clinic form plus a Morning/Afternoon/Evening
	 * weekly sessions grid, submitted to the same
	 * Clinic_Handler::handle_admin_save_clinic() AJAX endpoint the old modal
	 * used, just rendered in-page instead of a popup so there's room to work.
	 *
	 * @param string $section 'doctor-sessions' or 'clinic'.
	 * @return string
	 */
	private function session_form_screen_html( $section ) {
		$clinic_id = isset( $_GET['clinic_id'] ) ? absint( wp_unslash( $_GET['clinic_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$editing   = $clinic_id > 0 ? Clinics::find( $clinic_id ) : null;

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

		return $this->template_loader->get_template(
			'dashboard/partials/admin-session-form-screen.php',
			array(
				'session_days'     => Clinics::session_days(),
				'session_periods'  => Clinics::session_periods(),
				'doctor_options'   => $this->doctor_options(),
				'clinic_locations' => Clinic_Locations::get_all(),
				'list_url'         => $dashboard_url ? add_query_arg( 'section', $section, $dashboard_url ) : '',
				'editing_clinic'   => $editing,
			)
		);
	}

	/**
	 * Maps a Users section slug to the WordPress role it manages.
	 *
	 * @param string $section 'doctors', 'patients', or 'receptionist'.
	 * @return string
	 */
	private function role_for_section( $section ) {
		if ( 'patients' === $section ) {
			return Roles::PATIENT_ROLE;
		}

		if ( 'receptionist' === $section ) {
			return Roles::RECEPTIONIST_ROLE;
		}

		return Roles::DOCTOR_ROLE;
	}

	/**
	 * Renders the appropriate content for a non-Users section: the real
	 * stats overview for 'dashboard', or an honest placeholder for every
	 * other section that doesn't have a real feature behind it yet.
	 *
	 * @param string $section Active section slug.
	 * @return string
	 */
	private function section_content_html( $section ) {
		if ( 'dashboard' === $section ) {
			return $this->template_loader->get_template( 'dashboard/partials/admin-overview.php', $this->overview_data() );
		}

		if ( 'notifications' === $section ) {
			$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
			$unread_count  = Notification_Center::unread_count( get_current_user_id() );

			return $this->template_loader->get_template(
				'dashboard/partials/notifications-list.php',
				Notification_Center::list_view_data( get_current_user_id(), true ) + array(
					'appointments_url'    => $dashboard_url ? add_query_arg( 'section', 'appointments', $dashboard_url ) : '',
					'filter_field_name'   => 'section',
					'filter_field_value'  => 'notifications',
					'page_title'          => __( 'Notifications', 'doctor-ak-portal' ),
					'page_subtitle'       => sprintf(
						/* translators: %d: unread notification count. */
						_n( '%d unread · Clinic-wide activity', '%d unread · Clinic-wide activity', $unread_count, 'doctor-ak-portal' ),
						$unread_count
					),
				)
			);
		}

		if ( 'doctor-requests' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-doctor-requests.php',
				array( 'pending_doctors' => $this->pending_doctors() )
			);
		}

		if ( 'appointments' === $section ) {
			$patient_id = isset( $_GET['patient_id'] ) ? absint( wp_unslash( $_GET['patient_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$date_from  = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$date_to    = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$doctor_id  = isset( $_GET['doctor_id'] ) ? absint( wp_unslash( $_GET['doctor_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$payment_status = isset( $_GET['payment_status'] ) ? sanitize_key( wp_unslash( $_GET['payment_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$search    = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			// Clinic (a shared Clinic_Locations entry, since each doctor has
			// their own Clinics row for the same place), visit type, and
			// service category (Dashboard → Services → Categories).
			$clinic_filter   = isset( $_GET['clinic'] ) ? absint( wp_unslash( $_GET['clinic'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$visit_filter    = isset( $_GET['visit'] ) ? sanitize_key( wp_unslash( $_GET['visit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$visit_filter    = in_array( $visit_filter, array( 'clinic', 'video' ), true ) ? $visit_filter : '';
			$category_filter = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			// Defaults to 'upcoming' only on first load (no `range` in the
			// request at all) — once a range is explicitly submitted
			// (including '' for "All"), that choice sticks.
			$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$range = array_key_exists( $range, Appointments::range_options() ) ? $range : 'upcoming';

			// Booking status (Booked, Checked in, Completed, …) and the
			// doctor's specialty.
			$status_filter    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$status_options   = Appointments::status_options();
			$status_filter    = isset( $status_options[ $status_filter ] ) ? $status_filter : '';
			$specialty_filter = isset( $_GET['specialty'] ) ? sanitize_key( wp_unslash( $_GET['specialty'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

			// Ordering: an explicit Newest/Oldest choice wins; otherwise
			// ("Default") Upcoming lists soonest first and All/Past newest
			// first — the same rule as the doctor and patient Appointments tabs.
			// Doctor / Specialty (A–Z) keep that date order within each name.
			$sort_choice = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$sort_choice = in_array( $sort_choice, array( 'asc', 'desc', 'doctor', 'specialty' ), true ) ? $sort_choice : '';
			$sort        = in_array( $sort_choice, array( 'asc', 'desc' ), true ) ? $sort_choice : ( 'upcoming' === $range ? 'asc' : 'desc' );

			// Query bounds only — $date_from/$date_to themselves stay as
			// whatever the admin actually typed, so the From/To fields don't
			// appear to have a value the admin never entered.
			list( $query_date_from, $query_date_to ) = Appointments::apply_range_filter( $range, $date_from, $date_to );

			$payment_status_options = array(
				Appointments::PAYMENT_STATUS_PENDING => __( 'Pending', 'doctor-ak-portal' ),
				Appointments::PAYMENT_STATUS_PAID    => __( 'Paid', 'doctor-ak-portal' ),
			);
			$payment_status = array_key_exists( $payment_status, $payment_status_options ) ? $payment_status : '';

			$patient      = $patient_id > 0 ? get_userdata( $patient_id ) : false;
			$patient_name = '';

			if ( $patient ) {
				$patient_name = trim( $patient->first_name . ' ' . $patient->last_name );
				$patient_name = '' !== $patient_name ? $patient_name : $patient->display_name;
			}

			$dashboard_url     = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
			$appointments_url  = $dashboard_url ? add_query_arg( 'section', 'appointments', $dashboard_url ) : '';

			// Filter dropdown: active doctors only (the one shared rule, see
			// Appointments::active_doctor_options()), plus the doctor already
			// filtered on so the chip still has a name.
			$doctors = self::doctor_filter_options( $doctor_id );

			$appointments = Appointments::all_for_admin(
				array(
					'patient_id'     => $patient_id,
					'date_from'      => $query_date_from,
					'date_to'        => $query_date_to,
					'doctor_id'      => $doctor_id,
					'payment_status' => $payment_status,
					'sort'           => $sort,
				)
			);

			// A receptionist assigned to specific clinics only sees
			// appointments at those clinics (matches Notification_Center's
			// existing receptionist_ids_for_clinic_location() scoping) — one
			// with no clinics assigned is front-desk for all of them,
			// including video consultations, and sees everything.
			$assigned_clinic_location_ids = self::is_receptionist() ? self::receptionist_assigned_clinic_location_ids() : array();

			if ( ! empty( $assigned_clinic_location_ids ) ) {
				$appointments = array_values(
					array_filter(
						$appointments,
						function ( $row ) use ( $assigned_clinic_location_ids ) {
							return self::receptionist_can_see_clinic( $row['clinic_id'] ?? 0, $assigned_clinic_location_ids );
						}
					)
				);
			}

			if ( '' !== $search ) {
				$needle       = mb_strtolower( $search );
				$appointments = array_values(
					array_filter(
						$appointments,
						function ( $row ) use ( $needle ) {
							return self::appointment_matches_search( $row, $needle );
						}
					)
				);
			}

			// Clinic / visit type / procedure options. A receptionist scoped
			// to specific clinics is only offered those clinics.
			$clinic_options = array();

			foreach ( Clinic_Locations::get_all() as $location ) {
				if ( empty( $assigned_clinic_location_ids ) || in_array( (int) $location['id'], $assigned_clinic_location_ids, true ) ) {
					$clinic_options[ (int) $location['id'] ] = $location['name'];
				}
			}

			$clinic_filter = isset( $clinic_options[ $clinic_filter ] ) ? $clinic_filter : 0;

			// Categories that at least one service uses, in the admin's own
			// order. The catch-all is always offered, since services with no
			// (or a deleted) category land there.
			$categories_in_use = Services::count_by_category();
			$category_options  = array();

			foreach ( Service_Categories::get_all() as $category_slug => $category_label ) {
				if ( isset( $categories_in_use[ $category_slug ] ) || Service_Categories::fallback_slug() === $category_slug ) {
					$category_options[ $category_slug ] = $category_label;
				}
			}

			$category_filter = isset( $category_options[ $category_filter ] ) ? $category_filter : '';

			if ( $clinic_filter > 0 || '' !== $visit_filter || '' !== $category_filter ) {
				$appointments = array_values(
					array_filter(
						$appointments,
						function ( $row ) use ( $clinic_filter, $visit_filter, $category_filter ) {
							if ( '' !== $visit_filter && ( 'video' === $visit_filter ) !== ( 'video' === $row['type'] ) ) {
								return false;
							}

							if ( $clinic_filter > 0 && self::clinic_location_id_for_clinic( $row['clinic_id'] ) !== $clinic_filter ) {
								return false;
							}

							return '' === $category_filter || in_array( $category_filter, self::appointment_service_categories( $row ), true );
						}
					)
				);
			}

			// Specialty options: the specialties of the doctors in the
			// Doctor filter, alphabetical.
			$specialty_options = array();

			foreach ( $doctors as $dak_doctor_option ) {
				$specialty_options += self::doctor_specialties( $dak_doctor_option->ID );
			}

			asort( $specialty_options, SORT_NATURAL | SORT_FLAG_CASE );

			$specialty_filter = isset( $specialty_options[ $specialty_filter ] ) ? $specialty_filter : '';

			if ( '' !== $status_filter || '' !== $specialty_filter ) {
				$appointments = array_values(
					array_filter(
						$appointments,
						function ( $row ) use ( $status_filter, $specialty_filter ) {
							if ( '' !== $status_filter && $status_filter !== $row['status'] ) {
								return false;
							}

							return '' === $specialty_filter || array_key_exists( $specialty_filter, self::doctor_specialties( $row['doctor_id'] ) );
						}
					)
				);
			}

			// Doctor / Specialty A–Z. The list is already in date order, so
			// the original position breaks ties and keeps that order.
			if ( 'doctor' === $sort_choice || 'specialty' === $sort_choice ) {
				$dak_keys = array();

				foreach ( $appointments as $dak_index => $dak_row ) {
					if ( 'doctor' === $sort_choice ) {
						$dak_key = (string) $dak_row['doctor_name'];
					} else {
						$dak_specialties = self::doctor_specialties( $dak_row['doctor_id'] );
						// Doctors with no specialty go last.
						$dak_key = ! empty( $dak_specialties ) ? reset( $dak_specialties ) : "\u{10FFFF}";
					}

					$dak_keys[ $dak_index ] = $dak_key;
				}

				$dak_order = array_keys( $appointments );

				usort(
					$dak_order,
					function ( $a, $b ) use ( $dak_keys ) {
						$cmp = strnatcasecmp( $dak_keys[ $a ], $dak_keys[ $b ] );

						return 0 !== $cmp ? $cmp : $a - $b;
					}
				);

				$appointments = array_map(
					function ( $index ) use ( $appointments ) {
						return $appointments[ $index ];
					},
					$dak_order
				);
			}

			return $this->template_loader->get_template(
				'dashboard/partials/admin-appointments.php',
				array(
					'appointments'      => $appointments,
					'filtered_patient'  => $patient_name,
					'appointments_url'  => $appointments_url,
					'doctors'                => $doctors,
					'payment_status_options' => $payment_status_options,
					'range_options'          => Appointments::range_options(),
					'is_receptionist'        => self::is_receptionist(),
					'clinic_options'         => $clinic_options,
					'category_options'       => $category_options,
					'status_options'         => $status_options,
					'specialty_options'      => $specialty_options,
					// Patient names link to that patient's row in Patients.
					'patients_url'           => $dashboard_url ? add_query_arg( 'section', 'patients', $dashboard_url ) : '',
					'filters'           => array(
						'patient_id'     => $patient_id,
						'date_from'      => $date_from,
						'date_to'        => $date_to,
						'doctor_id'      => $doctor_id,
						'payment_status' => $payment_status,
						'range'          => $range,
						'search'         => $search,
						'sort'           => $sort_choice,
						'clinic'         => $clinic_filter,
						'visit'          => $visit_filter,
						'category'       => $category_filter,
						'status'         => $status_filter,
						'specialty'      => $specialty_filter,
					),
				)
			);
		}

		if ( 'encounters' === $section ) {
			// Same filters as the Appointments list, applied to each
			// encounter's appointment (patient, phone, visit type, clinic,
			// procedure, payment) plus the encounter's own status and
			// check-in date.
			$date_from  = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$date_to    = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$doctor_id  = isset( $_GET['doctor_id'] ) ? absint( wp_unslash( $_GET['doctor_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$patient_id = isset( $_GET['patient_id'] ) ? absint( wp_unslash( $_GET['patient_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$status     = in_array( $status, array( Encounters::STATUS_OPEN, Encounters::STATUS_CLOSED ), true ) ? $status : '';
			$search     = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

			$clinic_filter  = isset( $_GET['clinic'] ) ? absint( wp_unslash( $_GET['clinic'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$visit_filter   = isset( $_GET['visit'] ) ? sanitize_key( wp_unslash( $_GET['visit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$visit_filter   = in_array( $visit_filter, array( 'clinic', 'video' ), true ) ? $visit_filter : '';
			$service_filter = isset( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$payment_status = isset( $_GET['payment_status'] ) ? sanitize_key( wp_unslash( $_GET['payment_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$sort           = isset( $_GET['sort'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['sort'] ) ) ? 'asc' : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

			$payment_status_options = array(
				Appointments::PAYMENT_STATUS_PENDING => __( 'Pending', 'doctor-ak-portal' ),
				Appointments::PAYMENT_STATUS_PAID    => __( 'Paid', 'doctor-ak-portal' ),
			);
			$payment_status = array_key_exists( $payment_status, $payment_status_options ) ? $payment_status : '';

			$dashboard_url    = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
			$encounters_url   = $dashboard_url ? add_query_arg( 'section', 'encounters', $dashboard_url ) : '';
			$encounter_url    = $dashboard_url ? add_query_arg( 'section', 'encounter', $dashboard_url ) : '';
			$filtered_patient = $patient_id > 0 ? get_userdata( $patient_id ) : false;

			// Filter dropdown: active doctors only (the one shared rule, see
			// Appointments::active_doctor_options()), plus the doctor already
			// filtered on so the chip still has a name.
			$doctors = self::doctor_filter_options( $doctor_id );

			$encounter_rows = array_map(
				function ( $encounter ) {
					$encounter['bill_pdf_url']         = Encounter_Handler::bill_pdf_download_url( $encounter['id'] );
					$encounter['prescription_pdf_url'] = Encounter_Handler::prescription_pdf_download_url( $encounter['id'] );

					return $encounter;
				},
				Encounters::all_flat_for_admin(
					array(
						'date_from'  => $date_from,
						'date_to'    => $date_to,
						'doctor_id'  => $doctor_id,
						'patient_id' => $patient_id,
						'status'     => $status,
						'number'     => 10000,
					)
				)
			);

			// Same clinic scoping as the Appointments list — a receptionist
			// assigned to specific clinics only sees encounters from
			// appointments at those clinics.
			$assigned_clinic_location_ids = self::is_receptionist() ? self::receptionist_assigned_clinic_location_ids() : array();

			if ( ! empty( $assigned_clinic_location_ids ) ) {
				$encounter_rows = array_values(
					array_filter(
						$encounter_rows,
						function ( $encounter ) use ( $assigned_clinic_location_ids ) {
							return self::receptionist_can_see_clinic( $encounter['appointment']['clinic_id'] ?? 0, $assigned_clinic_location_ids );
						}
					)
				);
			}

			// Clinic and procedure options, exactly as on Appointments.
			$clinic_options = array();

			foreach ( Clinic_Locations::get_all() as $location ) {
				if ( empty( $assigned_clinic_location_ids ) || in_array( (int) $location['id'], $assigned_clinic_location_ids, true ) ) {
					$clinic_options[ (int) $location['id'] ] = $location['name'];
				}
			}

			$clinic_filter   = isset( $clinic_options[ $clinic_filter ] ) ? $clinic_filter : 0;
			$service_options = array();

			foreach ( Services::all_flat_for_admin( array( 'number' => 2000 ) ) as $service_row ) {
				$service_name = trim( (string) $service_row['name'] );

				if ( '' !== $service_name ) {
					$service_options[ mb_strtolower( $service_name ) ] = $service_name;
				}
			}

			natcasesort( $service_options );

			$needle = mb_strtolower( $search );

			$encounter_rows = array_values(
				array_filter(
					$encounter_rows,
					function ( $encounter ) use ( $needle, $clinic_filter, $visit_filter, $service_filter, $payment_status ) {
						$appointment = isset( $encounter['appointment'] ) && is_array( $encounter['appointment'] ) ? $encounter['appointment'] : array();

						if ( '' !== $needle && ! self::encounter_matches_search( $encounter, $needle ) ) {
							return false;
						}

						// Filters that come from the appointment can't match an
						// encounter whose appointment no longer exists.
						if ( empty( $appointment ) ) {
							return '' === $visit_filter && 0 === $clinic_filter && '' === $service_filter && '' === $payment_status;
						}

						if ( '' !== $visit_filter && ( 'video' === $visit_filter ) !== ( 'video' === $appointment['type'] ) ) {
							return false;
						}

						if ( $clinic_filter > 0 && self::clinic_location_id_for_clinic( $appointment['clinic_id'] ) !== $clinic_filter ) {
							return false;
						}

						if ( '' !== $payment_status && $payment_status !== $appointment['payment_status'] ) {
							return false;
						}

						return '' === $service_filter || in_array( mb_strtolower( $service_filter ), self::appointment_service_names( $appointment ), true );
					}
				)
			);

			// Newest first by default (the query's order); oldest first on request.
			if ( 'asc' === $sort ) {
				$encounter_rows = array_reverse( $encounter_rows );
			}

			// 50 a page — every filter above has already run on the server.
			$page            = self::current_page();
			$encounter_total = count( $encounter_rows );
			$pagination      = self::pagination_meta( $encounter_total, $page );
			$encounter_rows  = array_slice( $encounter_rows, ( $pagination['page'] - 1 ) * self::PER_PAGE, self::PER_PAGE );

			return $this->template_loader->get_template(
				'dashboard/partials/admin-encounters.php',
				array(
					'pagination'             => $pagination,
					'page_base_url'          => $encounters_url ? add_query_arg(
						array_filter(
							array(
								'date_from'      => $date_from,
								'date_to'        => $date_to,
								'doctor_id'      => $doctor_id > 0 ? $doctor_id : '',
								'patient_id'     => $patient_id > 0 ? $patient_id : '',
								'status'         => $status,
								'search'         => $search,
								'clinic'         => $clinic_filter > 0 ? $clinic_filter : '',
								'visit'          => $visit_filter,
								'service'        => $service_filter,
								'payment_status' => $payment_status,
								'sort'           => 'asc' === $sort ? 'asc' : '',
							)
						),
						$encounters_url
					) : '',
					'encounters'             => $encounter_rows,
					'encounters_url'         => $encounters_url,
					'encounter_url'          => $encounter_url,
					'doctors'                => $doctors,
					'filtered_patient'       => $filtered_patient ? self::display_name( $filtered_patient ) : '',
					'clinic_options'         => $clinic_options,
					'service_options'        => $service_options,
					'payment_status_options' => $payment_status_options,
					'filters'                => array(
						'date_from'      => $date_from,
						'date_to'        => $date_to,
						'doctor_id'      => $doctor_id,
						'patient_id'     => $patient_id,
						'status'         => $status,
						'search'         => $search,
						'clinic'         => $clinic_filter,
						'visit'          => $visit_filter,
						'service'        => $service_filter,
						'payment_status' => $payment_status,
						'sort'           => $sort,
					),
				)
			);
		}

		if ( 'billing' === $section ) {
			$doctor_id       = isset( $_GET['doctor_id'] ) ? absint( wp_unslash( $_GET['doctor_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$clinic_filter   = isset( $_GET['clinic_id'] ) ? sanitize_text_field( wp_unslash( $_GET['clinic_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission; re-validated against $clinic_location_groups below before use.
			$date_from       = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$date_to         = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$view            = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'doctor'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$view            = in_array( $view, array( 'doctor', 'clinic', 'lab' ), true ) ? $view : 'doctor';

			$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
			$billing_url   = $dashboard_url ? add_query_arg( 'section', 'billing', $dashboard_url ) : '';

			// Billing → Labs: each lab's share of paid lab bookings, what's
			// owed either way, and lab settlements (Lab_Ledger / Lab_Settlements).
			if ( 'lab' === $view ) {
				$lab_id      = isset( $_GET['lab_id'] ) ? absint( wp_unslash( $_GET['lab_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
				$lab_options = array();

				foreach ( \DoctorAKPortal\Includes\Labs::all() as $dak_lab ) {
					$lab_options[ $dak_lab['id'] ] = $dak_lab['name'];
				}

				$lab_id      = isset( $lab_options[ $lab_id ] ) ? $lab_id : 0;
				$lab_filters = array(
					'lab_id'    => $lab_id,
					'date_from' => $date_from,
					'date_to'   => $date_to,
				);

				// Labs A–Z; a lab deleted since keeps its rows under its number.
				$lab_balances = array();

				foreach ( \DoctorAKPortal\Includes\Lab_Ledger::balances( $lab_filters ) as $dak_lab_id => $dak_balance ) {
					/* translators: %d: lab ID. */
					$dak_balance['lab_name']     = isset( $lab_options[ $dak_lab_id ] ) ? $lab_options[ $dak_lab_id ] : sprintf( __( 'Lab #%d', 'doctor-ak-portal' ), $dak_lab_id );
					$lab_balances[ $dak_lab_id ] = $dak_balance;
				}

				uasort(
					$lab_balances,
					function ( $a, $b ) {
						return strcasecmp( $a['lab_name'], $b['lab_name'] );
					}
				);

				// A new settlement's period starts at the lab's oldest unsettled booking.
				$oldest = $lab_id > 0 ? \DoctorAKPortal\Includes\Lab_Ledger::entries( array( 'lab_id' => $lab_id ), true, 1 ) : array();

				return $this->template_loader->get_template(
					'dashboard/partials/admin-billing-labs.php',
					array(
						'lab_options'    => $lab_options,
						'lab_balances'   => $lab_balances,
						'lab_summary'    => \DoctorAKPortal\Includes\Lab_Ledger::summary( $lab_filters ),
						'doctor_summary' => Revenue_Ledger::summary(
							array(
								'date_from' => $date_from,
								'date_to'   => $date_to,
							)
						),
						'settlements'    => $lab_id > 0 ? \DoctorAKPortal\Includes\Lab_Settlements::all( $lab_id ) : array(),
						'outstanding'    => $lab_id > 0 ? ( isset( $lab_balances[ $lab_id ] ) ? $lab_balances[ $lab_id ] : array( 'bookings' => 0, 'held_by_platform' => 0.0, 'held_by_lab' => 0.0, 'balance' => 0.0 ) ) : null,
						'oldest_date'    => $oldest ? substr( $oldest[0]['txn_date'], 0, 10 ) : '',
						'backfill'       => \DoctorAKPortal\Includes\Lab_Ledger::backfill_preview(),
						'billing_url'    => $billing_url,
						'filters'        => array(
							'lab_id'    => $lab_id,
							'date_from' => $date_from,
							'date_to'   => $date_to,
						),
					)
				);
			}

			$doctor_options    = $this->doctor_options();
			$clinics_by_doctor = Clinics::get_for_doctors( array_keys( $doctor_options ) );

			// The Clinic filter picks one physical clinic, not one doctor's
			// visiting slot at it — the Doctor filter next to it already
			// covers "by doctor". The same physical clinic (Clinic_Locations)
			// has a separate Clinics row, and so a separate clinic_id, per
			// doctor who practises there, so each filter option here groups
			// every one of those rows under a single key: 'loc:<clinic_location_id>'
			// when the clinic is linked to a shared Clinic_Locations entry, or
			// 'row:<id>' for an older/standalone clinic that isn't (treated as
			// its own single-doctor "location" rather than merged with
			// unrelated ones that also happen to have no location link).
			$clinic_names_by_id     = array();
			$clinic_location_groups = array();

			foreach ( $clinics_by_doctor as $dak_doctor_clinics ) {
				foreach ( $dak_doctor_clinics as $dak_clinic ) {
					$clinic_names_by_id[ $dak_clinic['id'] ] = $dak_clinic['name'];

					if ( 'physical' !== $dak_clinic['type'] ) {
						continue;
					}

					$dak_location_key = $dak_clinic['clinic_location_id'] > 0
						? 'loc:' . $dak_clinic['clinic_location_id']
						: 'row:' . $dak_clinic['id'];

					if ( ! isset( $clinic_location_groups[ $dak_location_key ] ) ) {
						$clinic_location_groups[ $dak_location_key ] = array(
							'label'      => $dak_clinic['name'],
							'clinic_ids' => array(),
						);
					}

					$clinic_location_groups[ $dak_location_key ]['clinic_ids'][] = $dak_clinic['id'];
				}
			}

			uasort(
				$clinic_location_groups,
				function ( $a, $b ) {
					return strcasecmp( $a['label'], $b['label'] );
				}
			);

			// Resolve the requested filter to the actual Clinics row IDs
			// Revenue_Ledger needs — every doctor's row at the chosen
			// physical clinic, so nobody's revenue there goes missing just
			// because a different doctor's row happened to be the one this
			// dropdown's value pointed at.
			$clinic_id_filter = '';

			if ( '-1' === $clinic_filter ) {
				$clinic_id_filter = -1;
			} elseif ( isset( $clinic_location_groups[ $clinic_filter ] ) ) {
				$clinic_id_filter = $clinic_location_groups[ $clinic_filter ]['clinic_ids'];
			} else {
				// Invalid/tampered value (or one from before this filter
				// became clinic-wide) — same as "All clinics".
				$clinic_filter = '';
			}

			$ledger_filters = array(
				'doctor_id' => $doctor_id,
				'clinic_id' => $clinic_id_filter,
				'date_from' => $date_from,
				'date_to'   => $date_to,
			);

			// Same filters as the summary cards above, including the Clinic
			// filter — so choosing a clinic (with any doctor or "All doctors")
			// lists only that clinic's records, not every clinic's.
			$balances = Revenue_Ledger::balances_by_doctor_and_clinic( $ledger_filters );

			foreach ( $balances as &$dak_balance_row ) {
				if ( 0 === $dak_balance_row['clinic_id'] ) {
					$dak_balance_row['clinic_name'] = __( 'Video Consultation', 'doctor-ak-portal' );
				} else {
					$dak_balance_row['clinic_name'] = isset( $clinic_names_by_id[ $dak_balance_row['clinic_id'] ] ) ? $clinic_names_by_id[ $dak_balance_row['clinic_id'] ] : __( 'Clinic', 'doctor-ak-portal' );
				}
				$dak_balance_row['doctor_name'] = isset( $doctor_options[ $dak_balance_row['doctor_id'] ] ) ? $doctor_options[ $dak_balance_row['doctor_id'] ]['name'] : __( 'Unknown doctor', 'doctor-ak-portal' );
			}
			unset( $dak_balance_row );

			return $this->template_loader->get_template(
				'dashboard/partials/admin-billing.php',
				array(
					'balances'               => $balances,
					'summary'                => Revenue_Ledger::summary( $ledger_filters ),
					'doctor_options'         => $doctor_options,
					'clinics_by_doctor'      => $clinics_by_doctor,
					'clinic_location_groups' => $clinic_location_groups,
					'settlements'            => Settlement_Manager::all_flat_for_admin( $doctor_id > 0 ? array( 'doctor_id' => $doctor_id ) : array() ),
					'outstanding'            => $doctor_id > 0 ? Revenue_Ledger::outstanding_for_doctor( $doctor_id, $date_from, $date_to ) : null,
					'billing_url'            => $billing_url,
					'view'                   => $view,
					'filters'                => array(
						'doctor_id' => $doctor_id,
						'clinic_id' => $clinic_filter,
						'date_from' => $date_from,
						'date_to'   => $date_to,
					),
				)
			);
		}

		if ( 'doctor-sessions' === $section ) {
			if ( self::is_session_form_view() ) {
				return $this->session_form_screen_html( $section );
			}

			$doctor_id       = isset( $_GET['doctor_id'] ) ? absint( wp_unslash( $_GET['doctor_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$filtered_doctor = $doctor_id > 0 ? get_user_by( 'id', $doctor_id ) : false;

			return $this->template_loader->get_template(
				'dashboard/partials/admin-doctor-sessions.php',
				array(
					'clinics'          => Clinics::all_flat_for_admin( array( 'doctor_id' => $doctor_id ) ),
					'section_url'      => add_query_arg( 'section', $section, Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ) ),
					'filtered_doctor'  => $filtered_doctor ? self::display_name( $filtered_doctor ) : '',
				)
			);
		}

		if ( 'clinic' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-clinic-locations.php',
				array(
					'clinic_locations' => Clinic_Locations::get_all(),
					'duplicate_groups' => Clinic_Locations::duplicate_groups(),
					'clinic_doctors'   => $this->clinic_doctors(),
				)
			);
		}

		if ( 'services' === $section ) {
			if ( self::is_service_form_view() ) {
				return $this->service_form_screen_html( $section );
			}

			$section_url = add_query_arg( 'section', $section, Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ) );

			if ( self::is_categories_view() ) {
				return $this->template_loader->get_template(
					'dashboard/partials/admin-service-categories.php',
					array(
						'category_rows'      => Service_Categories::get_rows(),
						'category_counts'    => Services::count_by_category(),
						'services_list_url'  => $section_url,
						'categories_url'     => add_query_arg( 'view', 'categories', $section_url ),
					)
				);
			}

			$doctor_id       = isset( $_GET['doctor_id'] ) ? absint( wp_unslash( $_GET['doctor_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$filtered_doctor = $doctor_id > 0 ? get_user_by( 'id', $doctor_id ) : false;

			return $this->template_loader->get_template(
				'dashboard/partials/admin-services.php',
				array(
					'services'         => Services::all_flat_for_admin( array( 'doctor_id' => $doctor_id ) ),
					'section_url'      => $section_url,
					'categories_url'   => add_query_arg( 'view', 'categories', $section_url ),
					'filtered_doctor'  => $filtered_doctor ? self::display_name( $filtered_doctor ) : '',
				)
			);
		}

		if ( 'service-requests' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-service-requests.php',
				array( 'requests' => Service_Requests::all_flat_for_admin() )
			);
		}

		if ( 'blogs' === $section ) {
			if ( self::is_blog_form_view() ) {
				return $this->blog_form_screen_html( $section );
			}

			return $this->template_loader->get_template(
				'dashboard/partials/admin-blogs.php',
				array(
					'blogs'       => Blogs::all_flat_for_admin(),
					'section_url' => add_query_arg( 'section', $section, Page_Finder::url_for_shortcode( self::SHORTCODE_TAG ) ),
				)
			);
		}

		if ( 'videos' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-videos.php',
				array(
					'videos_page_url' => Page_Finder::url_for_shortcode( 'videos_gallery' ),
					'home_limit'      => Home_Videos::HOME_LIMIT,
					'max_videos'      => Home_Videos::MAX_VIDEOS,
				)
			);
		}

		if ( 'symptom-checker' === $section && current_user_can( 'manage_options' ) ) {
			return $this->symptom_checker_section_html();
		}

		if ( Admin_Labs::SECTION === $section && Admin_Labs::can_manage() ) {
			return Admin_Labs::section_html( $this->template_loader );
		}

		if ( Admin_Lab_Directory::SECTION === $section && Admin_Lab_Directory::can_view() ) {
			return Admin_Lab_Directory::section_html( $this->template_loader );
		}

		if ( Admin_Reviews::SECTION === $section && Admin_Reviews::can_manage() ) {
			return Admin_Reviews::section_html( $this->template_loader );
		}

		if ( Admin_Doctor_Changes::SECTION === $section && Admin_Doctor_Changes::can_manage() ) {
			return Admin_Doctor_Changes::section_html( $this->template_loader );
		}

		if ( 'crm' === $section ) {
			return Crm_Handler::screen_html( $this->template_loader );
		}

		if ( 'video-consultation' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-video-consultation.php',
				array( 'pricing_rows' => Video_Pricing::all_flat_for_admin() )
			);
		}

		if ( 'encounter' === $section ) {
			$encounter_id = isset( $_GET['encounter_id'] ) ? absint( wp_unslash( $_GET['encounter_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$encounter    = $encounter_id > 0 ? Encounters::find( $encounter_id ) : null;

			if ( empty( $encounter )
				|| ( self::is_receptionist() && ! current_user_can( 'doctor_ak_manage_appointments' ) )
			) {
				$encounter_id = 0;
			}

			$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

			// Back to whichever list the encounter was opened from (with its
			// filters and row), not always Appointments — see Encounter_Return.
			$back = Encounter_Return::back_link(
				function ( $list ) use ( $dashboard_url ) {
					return $dashboard_url ? add_query_arg( 'section', $list, $dashboard_url ) : '';
				},
				$encounter ? $encounter : array()
			);

			// Reuses the doctor dashboard's own encounter template verbatim —
			// the screen (and its JS, see Doctor_Dashboard::enqueue_assets())
			// is identical for both audiences, just reached via a different
			// dashboard shell/URL scheme ('tab' vs 'section').
			return $this->template_loader->get_template(
				'dashboard/partials/doctor-encounter.php',
				array(
					'encounter_id'     => $encounter_id,
					'appointments_url' => $dashboard_url ? add_query_arg( 'section', 'appointments', $dashboard_url ) : '',
					'back_url'         => $back['url'],
					'back_label'       => $back['label'],
					'is_closed'        => $encounter && Encounters::STATUS_CLOSED === $encounter['status'],
				)
			);
		}

		if ( 'settings' === $section ) {
			$notify_preferences = Notifications::user_preferences( get_current_user_id() );
			$settings_tab_html  = $this->template_loader->get_template(
				'dashboard/partials/dashboard-settings-tab.php',
				array(
					'notify_booking'       => $notify_preferences['booking'],
					'notify_paid'          => $notify_preferences['paid'],
					'notify_cancelled'     => $notify_preferences['cancelled'],
					'notify_announcements' => $notify_preferences['announcements'],
					// A full admin gets one combined "Save Settings" button
					// covering this plus Clinic Branding (see
					// admin-settings-section.php) instead of this section's
					// own button; a receptionist has no Clinic Branding
					// section to combine with, so keeps its own button.
					'show_save_button' => self::is_receptionist(),
				)
			);

			// Receptionists get the same cut-down Settings view as the
			// Doctor/Patient dashboards (Appearance + their own Notification
			// preferences) — Clinic Branding is global site config and stays
			// Administrator-only, same as everything else RECEPTIONIST_ALLOWED_SECTIONS
			// doesn't carve an exception for.
			if ( self::is_receptionist() ) {
				return '<div class="dak-dashboard-greeting"><h1>' . esc_html__( 'Settings', 'doctor-ak-portal' ) . '</h1><p>' . esc_html__( 'Appearance and your own notification preferences', 'doctor-ak-portal' ) . '</p></div><section class="dak-dashboard-card dak-dashboard-profile-form">' . $settings_tab_html . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $settings_tab_html is dashboard-settings-tab.php output, which escapes its own output; the surrounding markup is static/escaped inline.
			}

			return $this->template_loader->get_template(
				'dashboard/partials/admin-settings-section.php',
				array(
					'settings_tab_html' => $settings_tab_html,
					'clinic_name'       => get_option( Site_Footer::OPTION_CLINIC_NAME, '' ),
					'clinic_phone'      => get_option( Site_Footer::OPTION_CLINIC_PHONE, '' ),
					'clinic_logo_url'   => Site_Footer::bundled_logo_url(),
					'google_place_id'   => Google_Reviews::get_place_id(),
					'google_api_key'    => Google_Reviews::get_api_key(),
				)
			);
		}

		if ( 'role-permissions' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-role-permissions.php',
				array(
					'admin_tabs'        => Role_Permissions::admin_tabs(),
					'doctor_tabs'       => Role_Permissions::doctor_tabs(),
					'patient_tabs'      => Role_Permissions::patient_tabs(),
					'receptionist_tabs' => Role_Permissions::receptionist_tabs(),
					'saved'             => Role_Permissions::get_all(),
				)
			);
		}

		if ( 'locations' === $section ) {
			return $this->template_loader->get_template(
				'dashboard/partials/admin-locations.php',
				array(
					'countries'       => Locations::get_all(),
					'country_names'   => Locations::all_country_names(),
					'city_names'      => Locations::suggested_city_names(),
					'area_names'      => Locations::suggested_area_names(),
				)
			);
		}

		$all_sections = self::all_sections();

		return $this->template_loader->get_template(
			'dashboard/partials/admin-placeholder.php',
			array(
				'section_label' => isset( $all_sections[ $section ] ) ? $all_sections[ $section ] : $section,
			)
		);
	}


	/**
	 * Renders the "Add/Edit Clinic" modal (shared single instance, populated
	 * client-side from the clicked row's data) for the "Clinic" section's
	 * master Clinic_Locations list.
	 *
	 * @return string
	 */
	private function clinic_location_modal_html() {
		return $this->template_loader->get_template( 'modal/admin-clinic-location-modal.php', array() )
			. $this->template_loader->get_template( 'modal/admin-clinic-doctors-modal.php', array() );
	}

	/**
	 * The doctors at each clinic (anyone with a clinic schedule aligned to
	 * it), for the Clinic table's "Doctors" column and the clinic's dialog:
	 * name, photo, specialties, status, and links to open them — the Doctors
	 * list with their details open, and their public profile.
	 *
	 * @return array<int, array[]> Clinic-location ID => doctors, by name.
	 */
	private function clinic_doctors() {
		$ids_by_location = Clinic_Locations::doctor_ids_by_location();
		$all_ids         = array();

		foreach ( $ids_by_location as $ids ) {
			$all_ids = array_merge( $all_ids, $ids );
		}

		$all_ids = array_values( array_unique( $all_ids ) );

		if ( empty( $all_ids ) ) {
			return array();
		}

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$doctors_url   = $dashboard_url ? add_query_arg( 'section', 'doctors', $dashboard_url ) : '';
		$requests_url  = $dashboard_url ? add_query_arg( 'section', 'doctor-requests', $dashboard_url ) : '';
		$all_specs     = Specializations::get_all();
		$by_id         = array();

		foreach ( get_users( array( 'include' => $all_ids, 'role' => Roles::DOCTOR_ROLE ) ) as $user ) {
			$status   = (string) get_user_meta( $user->ID, 'doctor_ak_registration_status', true );
			$approved = '' === $status || 'approved' === $status;
			$disabled = 'yes' === get_user_meta( $user->ID, 'doctor_ak_account_disabled', true );
			$name     = self::display_name( $user );
			$specs    = array();

			foreach ( (array) get_user_meta( $user->ID, 'doctor_ak_specializations', true ) as $slug ) {
				if ( '' !== (string) $slug ) {
					$specs[] = isset( $all_specs[ $slug ] ) ? $all_specs[ $slug ] : $slug;
				}
			}

			$by_id[ $user->ID ] = array(
				'id'          => (int) $user->ID,
				'name'        => sprintf( 'Dr. %s', $name ),
				'plain_name'  => $name,
				'avatar_url'  => self::avatar_url( $user->ID ),
				'specialties' => $specs,
				'is_disabled' => $disabled,
				'is_pending'  => ! $approved,
				// The Doctors list only holds approved doctors; others are
				// under Doctor Requests.
				'admin_url'   => $approved
					? ( $doctors_url ? add_query_arg( array( 'search' => $name, 'view_doctor' => $user->ID ), $doctors_url ) : '' )
					: $requests_url,
				'public_url'  => $approved && ! $disabled ? \DoctorAKPortal\Includes\Doctor_Pages::url( $user->ID ) : '',
			);
		}

		$out = array();

		foreach ( $ids_by_location as $location_id => $ids ) {
			$doctors = array();

			foreach ( $ids as $id ) {
				if ( isset( $by_id[ $id ] ) ) {
					$doctors[] = $by_id[ $id ];
				}
			}

			usort(
				$doctors,
				function ( $a, $b ) {
					return strcasecmp( $a['plain_name'], $b['plain_name'] );
				}
			);

			$out[ $location_id ] = $doctors;
		}

		return $out;
	}

	/**
	 * Renders the full-screen Add/Edit Service form (replaces the Services
	 * table content area when `?view=form` is present) — same fields the old
	 * modal had, just rendered in-page instead of a popup. Mirrors
	 * user_form_screen_html()/session_form_screen_html()'s own pattern.
	 *
	 * @param string $section Always 'services'.
	 * @return string
	 */
	private function service_form_screen_html( $section ) {
		$service_id = isset( $_GET['service_id'] ) ? absint( wp_unslash( $_GET['service_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$editing    = $service_id > 0 ? Services::find( $service_id ) : null;

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

		return $this->template_loader->get_template(
			'dashboard/partials/admin-service-form-screen.php',
			array(
				'doctor_options'   => $this->doctor_options(),
				'categories'       => Service_Categories::get_all(),
				'clinic_locations' => Clinic_Locations::get_all(),
				'list_url'         => $dashboard_url ? add_query_arg( 'section', $section, $dashboard_url ) : '',
				'editing_service'  => $editing,
			)
		);
	}

	/**
	 * Renders the full-screen Add/Edit Blog Post form (replaces the Blogs
	 * table content area when `?view=form` is present). Mirrors
	 * service_form_screen_html()'s own pattern.
	 *
	 * @param string $section Always 'blogs'.
	 * @return string
	 */
	private function blog_form_screen_html( $section ) {
		$blog_id = isset( $_GET['blog_id'] ) ? absint( wp_unslash( $_GET['blog_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$editing = $blog_id > 0 ? Blogs::find( $blog_id ) : null;

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

		return $this->template_loader->get_template(
			'dashboard/partials/admin-blog-form-screen.php',
			array(
				'status_options' => Blogs::status_options(),
				'list_url'       => $dashboard_url ? add_query_arg( 'section', $section, $dashboard_url ) : '',
				'editing_blog'   => $editing,
			)
		);
	}

	/**
	 * Renders the "Add Encounter" modal on the Encounters list — lets an
	 * admin/receptionist open a walk-in encounter without a pre-existing
	 * appointment: picks a Clinic first, then a Doctor (filtered to that
	 * clinic, client-side from doctors_by_clinic_location()), then a
	 * registered Patient. Submitting creates a same-moment clinic
	 * appointment behind the scenes and immediately checks it in — see
	 * Encounter_Handler::handle_create_encounter().
	 *
	 * @return string
	 */
	private function add_encounter_modal_html() {
		return $this->template_loader->get_template(
			'modal/admin-add-encounter-modal.php',
			array(
				'clinic_locations' => Clinic_Locations::get_all(),
				'patient_options'  => Appointments::patient_picker_options(),
			)
		);
	}

	/**
	 * Every clinic-location mapped to the doctors who practice there — i.e.
	 * every doctor with a physical Clinics row aligned to that
	 * Clinic_Locations record (see Clinics::decode_row()'s
	 * clinic_location_id). Localized to the Encounters list's "Add
	 * Encounter" modal JS so picking a clinic filters the Doctor <select>
	 * instantly, client-side, matching the established by-doctor-map
	 * localization pattern used elsewhere (e.g. Booking_Page::clinics_by_doctor()).
	 *
	 * @return array clinic_location_id => [ { id, name }, ... ]
	 */
	private function doctors_by_clinic_location() {
		$doctor_options  = $this->doctor_options();
		$doctors_clinics = Clinics::get_for_doctors( array_keys( $doctor_options ) );
		$map             = array();

		foreach ( $doctors_clinics as $doctor_id => $clinics ) {
			if ( ! empty( $doctor_options[ $doctor_id ]['is_disabled'] ) ) {
				continue;
			}

			foreach ( $clinics as $clinic ) {
				if ( Clinics::TYPE_PHYSICAL !== $clinic['type'] || (int) $clinic['clinic_location_id'] <= 0 ) {
					continue;
				}

				$location_id = (int) $clinic['clinic_location_id'];

				if ( ! isset( $map[ $location_id ] ) ) {
					$map[ $location_id ] = array();
				}

				$map[ $location_id ][] = array(
					'id'   => $doctor_id,
					'name' => $doctor_options[ $doctor_id ]['name'],
				);
			}
		}

		return $map;
	}

	/**
	 * Renders the "Edit Video Pricing" modal (shared single instance,
	 * populated client-side from the clicked row's data).
	 *
	 * @return string
	 */
	private function video_pricing_modal_html() {
		return $this->template_loader->get_template(
			'modal/admin-video-pricing-modal.php',
			array(
				'doctor_options' => $this->doctor_options(),
			)
		);
	}

	/**
	 * Renders the "Add/Edit Appointment" modal (shared single instance,
	 * populated client-side from the clicked row's data).
	 *
	 * @return string
	 */
	private function appointment_modal_html() {
		return $this->template_loader->get_template(
			'modal/admin-appointment-modal.php',
			array(
				'doctor_options'  => $this->doctor_options(),
				'patient_options' => Appointments::patient_picker_options(),
				'status_options'  => Appointments::status_options(),
				'services'        => $this->services_by_doctor_and_type(),
				'clinics'         => $this->physical_clinics_by_doctor(),
			)
		);
	}

	/**
	 * Every doctor's physical clinics, for the Appointments modal's Clinic
	 * picker: [doctor_id] => [{id, name, place, location_id}, ...].
	 * `location_id` is the shared Clinic_Locations id that services' per-
	 * clinic prices are keyed by (see Services::decode_row()).
	 *
	 * @return array
	 */
	private function physical_clinics_by_doctor() {
		$map = array();

		foreach ( Clinics::get_for_doctors( array_keys( $this->doctor_options() ) ) as $doctor_id => $clinics ) {
			foreach ( $clinics as $clinic ) {
				if ( Clinics::TYPE_PHYSICAL !== $clinic['type'] ) {
					continue;
				}

				$map[ $doctor_id ][] = array(
					'id'          => (int) $clinic['id'],
					'name'        => $clinic['name'],
					'place'       => implode( ', ', array_filter( array( $clinic['area_label'], $clinic['city_label'] ) ) ),
					'location_id' => isset( $clinic['clinic_location_id'] ) ? (int) $clinic['clinic_location_id'] : 0,
				);
			}
		}

		return $map;
	}

	/**
	 * Every doctor's services, shaped for the Appointments modal's JS to
	 * filter client-side as [doctor_id][type] => [{id, name, charge}, ...].
	 * Same shape Booking_Page builds for the patient-facing booking page.
	 *
	 * @return array
	 */
	private function services_by_doctor_and_type() {
		$map        = array();
		$categories = Service_Categories::get_all();
		$fallback   = isset( $categories[ Service_Categories::fallback_slug() ] ) ? $categories[ Service_Categories::fallback_slug() ] : '';

		foreach ( array_keys( $this->doctor_options() ) as $doctor_id ) {
			foreach ( array( 'clinic', 'video' ) as $type ) {
				$services = Services::get_for_doctor( $doctor_id, $type );

				if ( empty( $services ) ) {
					continue;
				}

				if ( ! isset( $map[ $doctor_id ] ) ) {
					$map[ $doctor_id ] = array();
				}

				$map[ $doctor_id ][ $type ] = array_map(
					function ( $service ) use ( $categories, $fallback ) {
						return array(
							'id'             => $service['id'],
							'name'           => $service['name'],
							// Category name, shown beside the service. No (or a
							// deleted) category reads as the catch-all, same as
							// the Appointments Category filter.
							'category'       => isset( $categories[ $service['category'] ] ) ? $categories[ $service['category'] ] : $fallback,
							'charge'         => $service['charge'],
							// Clinic_Locations id => price at that clinic; empty
							// means offered at every clinic at the flat charge.
							'clinic_charges' => isset( $service['clinic_charges'] ) ? (object) $service['clinic_charges'] : (object) array(),
						);
					},
					$services
				);
			}
		}

		return $map;
	}

	/**
	 * Doctor user ID => { name, is_disabled }, for every admin doctor-picker
	 * <select> (Add/Edit Session, Service, Video Pricing, Appointment) — a
	 * deactivated doctor still appears (so existing records referencing them
	 * stay legible) but is rendered disabled with a "(deactivated)" suffix,
	 * see e.g. admin-session-form-screen.php.
	 *
	 * @return array
	 */
	private function doctor_options() {
		static $cached = null;

		if ( null !== $cached ) {
			return $cached;
		}

		$query = new \WP_User_Query(
			array(
				'role'    => Roles::DOCTOR_ROLE,
				'orderby' => 'display_name',
			)
		);

		$options = array();

		foreach ( $query->get_results() as $doctor ) {
			// Pending/rejected registrations were never doctors on the site.
			if ( ! Appointments::is_public_registration_status( get_user_meta( $doctor->ID, 'doctor_ak_registration_status', true ) ) ) {
				continue;
			}

			$display_name = trim( $doctor->first_name . ' ' . $doctor->last_name );

			$options[ $doctor->ID ] = array(
				'name'        => '' !== $display_name ? $display_name : \DoctorAKPortal\Includes\Doctor_Name::clean( $doctor->display_name ),
				'is_disabled' => 'yes' === get_user_meta( $doctor->ID, 'doctor_ak_account_disabled', true ),
			);
		}

		$cached = $options;

		return $options;
	}

	/**
	 * A doctor's specialties (user meta doctor_ak_specializations), as
	 * slug => label in the order the doctor chose them. Cached per request.
	 *
	 * @param int $doctor_id Doctor user ID.
	 * @return array
	 */
	private static function doctor_specialties( $doctor_id ) {
		static $cache = array();

		$doctor_id = (int) $doctor_id;

		if ( ! isset( $cache[ $doctor_id ] ) ) {
			$all   = Specializations::get_all();
			$found = array();

			foreach ( (array) get_user_meta( $doctor_id, 'doctor_ak_specializations', true ) as $slug ) {
				if ( is_string( $slug ) && isset( $all[ $slug ] ) ) {
					$found[ $slug ] = $all[ $slug ];
				}
			}

			$cache[ $doctor_id ] = $found;
		}

		return $cache[ $doctor_id ];
	}

	/**
	 * Doctor dropdown for list filters (Appointments, Encounters): active
	 * doctors only, plus a doctor that's already being filtered on.
	 *
	 * @param int $selected_id Currently filtered doctor, 0 for none.
	 * @return object[] { ID, display_name }
	 */
	private static function doctor_filter_options( $selected_id = 0 ) {
		$options = Appointments::active_doctor_options();

		if ( $selected_id > 0 && ! isset( $options[ $selected_id ] ) ) {
			$user = get_userdata( $selected_id );

			if ( $user && in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ) {
				$options[ $selected_id ] = $user->display_name . ' ' . __( '(deactivated)', 'doctor-ak-portal' );
			}
		}

		$rows = array();

		foreach ( $options as $id => $name ) {
			$rows[] = (object) array(
				'ID'           => (int) $id,
				'display_name' => $name,
			);
		}

		return $rows;
	}

	/**
	 * Gathers the real counts the Dashboard overview can honestly show.
	 *
	 * @return array
	 */
	private function overview_data() {
		$user_counts   = count_users();
		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$today         = current_time( 'Y-m-d' );
		$is_receptionist = self::is_receptionist();

		$upcoming = Appointments::all_for_admin( array( 'date_from' => Appointments::scheduling_now( 'Y-m-d' ) ) );

		// Only bookings still ahead: not cancelled/finished, and not a slot
		// earlier today that has already passed.
		$upcoming = array_values(
			array_filter(
				$upcoming,
				function ( $row ) {
					return ! in_array( $row['status'], array( 'cancelled', 'completed', 'checked_in' ), true )
						&& ! Appointments::is_past_slot( $row['date'], $row['time'] );
				}
			)
		);

		// Same clinic scoping as the Appointments list itself — otherwise
		// this widget could surface a receptionist appointments at clinics
		// they're not assigned to, which then look like they've vanished
		// once they click "View all" into the (correctly scoped) list.
		if ( $is_receptionist ) {
			$assigned_clinic_location_ids = self::receptionist_assigned_clinic_location_ids();

			if ( ! empty( $assigned_clinic_location_ids ) ) {
				$upcoming = array_values(
					array_filter(
						$upcoming,
						function ( $row ) use ( $assigned_clinic_location_ids ) {
							return self::receptionist_can_see_clinic( $row['clinic_id'] ?? 0, $assigned_clinic_location_ids );
						}
					)
				);
			}
		}

		// all_for_admin() sorts furthest-future-first; the dashboard widget
		// wants soonest-first instead.
		$latest_appointments = array_slice( array_reverse( $upcoming ), 0, 6 );

		return array(
			// Active doctors (the shared rule) — same number as the Doctors
			// page, the homepage and Video Consultation.
			'total_doctors'        => count( Appointments::active_doctor_ids() ),
			'total_patients'       => isset( $user_counts['avail_roles'][ Roles::PATIENT_ROLE ] ) ? (int) $user_counts['avail_roles'][ Roles::PATIENT_ROLE ] : 0,
			'total_clinics'        => Clinics::total_count(),
			'total_appointments'   => Appointments::total_count(),
			'appointments_today'   => count( Appointments::all_for_admin( array( 'date' => $today ) ) ),
			// Hospital revenue figures are admin-only (see admin-overview.php,
			// which hides the revenue stat card/chart entirely for a
			// receptionist) — skip computing them for a receptionist viewer.
			'total_revenue'        => $is_receptionist ? 0.0 : Appointments::revenue_summary()['total'],
			'revenue_this_month'   => $is_receptionist ? 0.0 : Appointments::revenue_summary()['this_month'],
			'pending_doctors_count' => self::pending_doctors_count(),
			'pending_doctors'      => array_slice( $this->pending_doctors(), 0, 3 ),
			'latest_appointments'  => $latest_appointments,
			'revenue_chart'        => $is_receptionist ? array() : Appointments::revenue_by_day( 14 ),
			'appointments_chart_html' => $this->appointments_chart_html( 'day' ),
			'clinic_name'          => get_option( Site_Footer::OPTION_CLINIC_NAME, 'Main Clinic' ),
			'clinic_address'       => get_option( Site_Footer::OPTION_CLINIC_ADDRESS, '' ),
			// Each shortcut is only handed to the template when its
			// destination section would actually admit this viewer — e.g. a
			// Receptionist never gets a "Review requests" link into the
			// Administrator-only Doctor Requests section.
			'appointments_url'     => ( $dashboard_url && self::current_user_can_access_section( 'appointments' ) ) ? add_query_arg( 'section', 'appointments', $dashboard_url ) : '',
			'doctor_requests_url'  => ( $dashboard_url && self::current_user_can_access_section( 'doctor-requests' ) ) ? add_query_arg( 'section', 'doctor-requests', $dashboard_url ) : '',
			'can_review_doctor_requests' => self::current_user_can_access_section( 'doctor-requests' ),
			'is_receptionist'      => $is_receptionist,
		);
	}

	/**
	 * Renders the Dashboard overview's "Appointments" clustered bar chart —
	 * appointment counts per status, bucketed by day/week/month — shared by
	 * the initial page render and the AJAX period-toggle handler so both
	 * stay in sync. A receptionist assigned to specific clinics only counts
	 * appointments at those clinics, same scoping as the Appointments list
	 * (see receptionist_assigned_clinic_location_ids()).
	 *
	 * @param string $period 'day', 'week', or 'month'. Anything else falls back to 'day'.
	 * @return string
	 */
	private function appointments_chart_html( $period ) {
		$period               = in_array( $period, array( 'day', 'week', 'month' ), true ) ? $period : 'day';
		$clinic_location_ids  = self::is_receptionist() ? self::receptionist_assigned_clinic_location_ids() : array();

		return $this->template_loader->get_template(
			'dashboard/partials/admin-appointments-chart.php',
			array(
				'chart_rows'    => Appointments::status_counts_by_period( $period, 0, $clinic_location_ids ),
				'statuses'      => Appointments::status_options(),
				'status_colors' => self::appointments_chart_status_colors(),
				'period'        => $period,
			)
		);
	}

	/**
	 * Fixed status => CSS custom-property mapping for the clustered bar
	 * chart's series — reuses the app's existing status/tint tokens (the
	 * same ones the status pills already use elsewhere) rather than
	 * inventing new colors, so "Paid" is the same green everywhere.
	 *
	 * @return array Status slug => CSS custom-property name (without var()).
	 */
	private static function appointments_chart_status_colors() {
		return array(
			Appointments::STATUS_CONFIRMED       => '--dak-tint-info-text',
			Appointments::STATUS_PENDING_PAYMENT => '--dak-tint-amber-text',
			Appointments::STATUS_PAID            => '--dak-tint-success-text',
			Appointments::STATUS_CHECKED_IN      => '--dak-secondary',
			Appointments::STATUS_CANCELLED       => '--dak-tint-danger-text',
			Appointments::STATUS_COMPLETED       => '--dak-tint-purple-text',
			Appointments::STATUS_RESCHEDULED     => '--dak-primary',
		);
	}

	/**
	 * AJAX: re-renders the Dashboard overview's "Appointments" chart for a
	 * new Day/Week/Month period, without a full page reload.
	 *
	 * @return void
	 */
	public function handle_appointments_chart() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! self::is_receptionist() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$period = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : 'day';

		wp_send_json_success( array( 'html' => $this->appointments_chart_html( $period ) ) );
	}

	/**
	 * Doctor accounts still awaiting admin approval, most recently
	 * registered first (see Registration_Handler::handle_register()).
	 *
	 * @return array Row view-models, see row_data().
	 */
	private function pending_doctors() {
		$query = new \WP_User_Query(
			array(
				'role'       => Roles::DOCTOR_ROLE,
				'meta_key'   => 'doctor_ak_registration_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 'pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'    => 'registered',
				'order'      => 'DESC',
			)
		);

		$results           = $query->get_results();
		$clinics_by_doctor = Clinics::get_for_doctors( wp_list_pluck( $results, 'ID' ) );

		return array_map(
			function ( $user ) use ( $clinics_by_doctor ) {
				return $this->row_data( $user, $clinics_by_doctor );
			},
			$results
		);
	}

	/**
	 * Count of doctor accounts awaiting admin approval, for the sidebar's
	 * "Doctor Requests" badge.
	 *
	 * @return int
	 */
	private static function pending_doctors_count() {
		$query = new \WP_User_Query(
			array(
				'role'        => Roles::DOCTOR_ROLE,
				'meta_key'    => 'doctor_ak_registration_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => 'pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'      => 'ID',
				'count_total' => true,
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Role labels for the "All Users" directory's Role column/filter — every
	 * role a user account in this plugin can have, including WordPress's own
	 * "administrator" (there's no separate custom admin role — see
	 * Role_Permissions::ADMIN_KEY's docblock).
	 *
	 * @return array Role slug => label.
	 */
	private static function all_users_role_labels() {
		return array(
			'administrator'          => __( 'Administrator', 'doctor-ak-portal' ),
			Roles::DOCTOR_ROLE       => __( 'Doctor', 'doctor-ak-portal' ),
			Roles::PATIENT_ROLE      => __( 'Patient', 'doctor-ak-portal' ),
			Roles::RECEPTIONIST_ROLE => __( 'Receptionist', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Renders the "All Users" directory — every account across every role
	 * (Administrator/Doctor/Patient/Receptionist) in one searchable,
	 * role-filterable list, so an admin can see everyone's name, phone, ID,
	 * email, and role(s) at once instead of checking each role's own tab
	 * separately.
	 *
	 * @return string
	 */
	private function all_users_section_html() {
		$role_labels = self::all_users_role_labels();

		$role = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$role = isset( $role_labels[ $role ] ) ? $role : '';

		// Searched and paged in the database, 50 accounts a page.
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$page   = self::current_page();
		$roles  = '' !== $role ? array( $role ) : array_keys( $role_labels );
		$args   = array(
			'role__in'    => $roles,
			'orderby'     => 'display_name',
			'order'       => 'ASC',
			'number'      => self::PER_PAGE,
			'paged'       => $page,
			'count_total' => true,
		);

		if ( '' !== trim( $search ) ) {
			$args['include'] = self::user_ids_matching_search( $roles, trim( $search ) );
		}

		$query = new \WP_User_Query( $args );

		$users = array_map(
			function ( $user ) use ( $role_labels ) {
				$display_name = trim( $user->first_name . ' ' . $user->last_name );
				$display_name = '' !== $display_name ? $display_name : $user->display_name;

				$roles = array_values(
					array_map(
						function ( $role_slug ) use ( $role_labels ) {
							return $role_labels[ $role_slug ];
						},
						array_intersect( array_keys( $role_labels ), (array) $user->roles )
					)
				);

				// Edit/Deactivate/Delete only exist for Doctor/Patient/
				// Receptionist accounts today (see Admin_User_Handler's
				// handle_delete_user()/handle_toggle_status(), which never
				// allow an Administrator as a target — same safety rule
				// applied here so those actions simply don't render for one).
				$manageable_role = '';

				foreach ( array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE, Roles::RECEPTIONIST_ROLE ) as $candidate_role ) {
					if ( in_array( $candidate_role, (array) $user->roles, true ) ) {
						$manageable_role = $candidate_role;
						break;
					}
				}

				return array(
					'id'               => $user->ID,
					'name'             => $display_name,
					'email'            => $user->user_email,
					'phone'            => get_user_meta( $user->ID, 'doctor_ak_phone_number', true ),
					'roles'            => $roles,
					'manageable_role'  => $manageable_role,
					'is_disabled'      => 'yes' === get_user_meta( $user->ID, 'doctor_ak_account_disabled', true ),
				);
			},
			$query->get_results()
		);

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$section_url   = $dashboard_url ? add_query_arg( 'section', 'all-users', $dashboard_url ) : '';

		// Edit/Delete/Deactivate for a row link into that account's own
		// role-specific section (Doctors/Patients/Receptionist already have
		// full Add/Edit/Deactivate/Delete screens — see users_section_html()/
		// user_form_screen_html()) rather than duplicating those forms here.
		$manageable_section_urls = array(
			Roles::DOCTOR_ROLE       => $dashboard_url ? add_query_arg( 'section', 'doctors', $dashboard_url ) : '',
			Roles::PATIENT_ROLE      => $dashboard_url ? add_query_arg( 'section', 'patients', $dashboard_url ) : '',
			Roles::RECEPTIONIST_ROLE => $dashboard_url ? add_query_arg( 'section', 'receptionist', $dashboard_url ) : '',
		);

		return $this->template_loader->get_template(
			'dashboard/partials/admin-all-users.php',
			array(
				'users'                   => $users,
				'section_url'             => $section_url,
				'pagination'              => self::pagination_meta( (int) $query->get_total(), $page ),
				'page_base_url'           => $section_url ? add_query_arg( array_filter( array( 'role' => $role, 'search' => $search ) ), $section_url ) : '',
				'role_labels'             => $role_labels,
				'manageable_section_urls' => $manageable_section_urls,
				'filters'                 => array(
					'role'   => $role,
					'search' => $search,
				),
			)
		);
	}

	/** Rows per page on the long admin lists (see templates/dashboard/partials/pagination.php). */
	const PER_PAGE = 50;

	/**
	 * The requested list page (?paged=N), 1 when absent.
	 *
	 * @return int
	 */
	private static function current_page() {
		return isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
	}

	/**
	 * Page numbers for a list of $total rows.
	 *
	 * @param int $total Matching rows.
	 * @param int $page  Requested page (clamped to the last page).
	 * @return array { total, per_page, page, pages }
	 */
	private static function pagination_meta( $total, $page ) {
		$pages = max( 1, (int) ceil( (int) $total / self::PER_PAGE ) );

		return array(
			'total'    => (int) $total,
			'per_page' => self::PER_PAGE,
			'page'     => min( max( 1, (int) $page ), $pages ),
			'pages'    => $pages,
		);
	}

	/**
	 * User IDs (in the given roles) matching a search across name, email,
	 * username, first/last name and phone — or the patient a typed P number
	 * ("P-041") points at. Used to page users in the database.
	 *
	 * @param string[] $roles  Roles to search in.
	 * @param string   $search Search text.
	 * @return int[] Matching IDs (array( 0 ) when nothing matches, so `include` finds none).
	 */
	private static function user_ids_matching_search( array $roles, $search ) {
		$by_number = self::patient_id_from_number( $search );

		if ( $by_number > 0 ) {
			return array( $by_number );
		}

		$by_columns = get_users(
			array(
				'role__in'       => $roles,
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'display_name', 'user_email', 'user_login', 'user_nicename' ),
				'fields'         => 'ID',
				'number'         => -1,
			)
		);

		$by_meta = get_users(
			array(
				'role__in'   => $roles,
				'fields'     => 'ID',
				'number'     => -1,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => 'first_name', 'value' => $search, 'compare' => 'LIKE' ),
					array( 'key' => 'last_name', 'value' => $search, 'compare' => 'LIKE' ),
					array( 'key' => 'doctor_ak_phone_number', 'value' => $search, 'compare' => 'LIKE' ),
				),
			)
		);

		$ids = array_values( array_unique( array_map( 'intval', array_merge( $by_columns, $by_meta ) ) ) );

		return empty( $ids ) ? array( 0 ) : $ids;
	}

	/**
	 * WP_User_Query arguments for one page of the Patients list, with its
	 * search, account-status and clinic filters applied in the database.
	 *
	 * @param string $role Role to list (patients, or archived patients).
	 * @param int    $page Page number.
	 * @return array
	 */
	private static function patients_query_args( $role, $page ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
		$search    = isset( $_GET['search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['search'] ) ) ) : '';
		$status    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$clinic_id = isset( $_GET['clinic_location_id'] ) ? absint( wp_unslash( $_GET['clinic_location_id'] ) ) : 0;
		// phpcs:enable

		$args = array(
			'role'        => $role,
			'orderby'     => 'registered',
			'order'       => 'DESC',
			'number'      => self::PER_PAGE,
			'paged'       => max( 1, (int) $page ),
			'count_total' => true,
		);

		if ( '' !== $search ) {
			$args['include'] = self::user_ids_matching_search( array( $role ), $search );
		}

		$meta = array();

		if ( 'disabled' === $status ) {
			$meta[] = array( 'key' => 'doctor_ak_account_disabled', 'value' => 'yes' );
		} elseif ( 'active' === $status ) {
			$meta[] = array(
				'relation' => 'OR',
				array( 'key' => 'doctor_ak_account_disabled', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'doctor_ak_account_disabled', 'value' => 'yes', 'compare' => '!=' ),
			);
		}

		if ( $clinic_id > 0 ) {
			$meta[] = array( 'key' => Clinic_Locations::PATIENT_META_KEY, 'value' => $clinic_id );
		}

		if ( ! empty( $meta ) ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		return $args;
	}

	/**
	 * Renders the Doctors/Patients accounts table.
	 *
	 * @param string $section 'doctors' or 'patients'.
	 * @return string
	 */
	private function users_section_html( $section ) {
		$role = $this->role_for_section( $section );

		// Patients → "Archived (deleted)" lists soft-deleted patients instead.
		if ( 'patients' === $section && isset( $_GET['status'] ) && 'archived' === sanitize_key( wp_unslash( $_GET['status'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state.
			$role = Roles::ARCHIVED_PATIENT_ROLE;
		}

		// Patients (the long list) are searched, filtered and paged in the
		// database — only the 50 rows on screen are built. Doctors and
		// receptionists (short lists, sortable by computed values like
		// rating) are filtered here and then paged the same way.
		$page     = self::current_page();
		$db_paged = 'patients' === $section;
		$total    = 0;

		if ( $db_paged ) {
			$query   = new \WP_User_Query( self::patients_query_args( $role, $page ) );
			$results = $query->get_results();
			$total   = (int) $query->get_total();
		} else {
			$query   = new \WP_User_Query(
				array(
					'role'    => $role,
					'orderby' => 'display_name',
				)
			);
			$results = $query->get_results();
		}

		if ( 'doctors' === $section ) {
			// Pending/rejected registrations live in the "Doctor Requests"
			// tab, not the main roster — a pending doctor isn't "Active"
			// yet, and a rejected one was never accepted.
			$results = array_values(
				array_filter(
					$results,
					function ( $user ) {
						$status = get_user_meta( $user->ID, 'doctor_ak_registration_status', true );

						return '' === $status || 'approved' === $status;
					}
				)
			);
		}

		$clinics_by_doctor = 'doctors' === $section ? Clinics::get_for_doctors( wp_list_pluck( $results, 'ID' ) ) : array();

		$users = array_map(
			function ( $user ) use ( $clinics_by_doctor ) {
				return $this->row_data( $user, $clinics_by_doctor );
			},
			$results
		);

		$is_doctors_section = 'doctors' === $section;

		if ( $is_doctors_section ) {
			// What the Doctors list can be sorted by (and shows under each
			// name): rating, experience and when they joined.
			$ratings        = Doctor_Reviews::averages_for_doctors( wp_list_pluck( $results, 'ID' ) );
			$registered_ats = wp_list_pluck( $results, 'user_registered', 'ID' );

			foreach ( $users as &$dak_doctor_row ) {
				$dak_doctor_id                     = (int) $dak_doctor_row['id'];
				$dak_doctor_row['rating_average']  = isset( $ratings[ $dak_doctor_id ] ) ? $ratings[ $dak_doctor_id ]['average'] : 0.0;
				$dak_doctor_row['rating_count']    = isset( $ratings[ $dak_doctor_id ] ) ? $ratings[ $dak_doctor_id ]['count'] : 0;
				$dak_doctor_row['experience_years'] = is_numeric( $dak_doctor_row['years_experience'] ) ? (float) $dak_doctor_row['years_experience'] : null;
				$dak_doctor_row['registered_at']   = isset( $registered_ats[ $dak_doctor_id ] ) ? (string) $registered_ats[ $dak_doctor_id ] : '';
			}
			unset( $dak_doctor_row );
		}

		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$status = in_array( $status, 'patients' === $section ? array( 'active', 'disabled', 'archived' ) : array( 'active', 'disabled', 'all' ), true ) ? $status : '';

		// The Doctors list opens on active doctors — the same count as the
		// Dashboard, homepage and Video Consultation (see
		// Appointments::active_doctor_options()); "All statuses" adds the
		// deactivated ones back.
		if ( $is_doctors_section && '' === $status ) {
			$status = 'active';
		}

		$specialization = '';

		if ( $is_doctors_section ) {
			$specialization = isset( $_GET['specialization'] ) ? sanitize_key( wp_unslash( $_GET['specialization'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$specialization = Specializations::is_valid( $specialization ) ? $specialization : '';
		}

		$is_patients_section = 'patients' === $section;
		$clinic_location_id  = 0;

		if ( $is_patients_section ) {
			$clinic_location_id = isset( $_GET['clinic_location_id'] ) ? absint( wp_unslash( $_GET['clinic_location_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		}

		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.

		if ( '' !== $search && ! $db_paged ) {
			$needle     = mb_strtolower( $search );
			$by_number  = 'patients' === $section ? self::patient_id_from_number( $search ) : 0;
			$users      = array_values(
				array_filter(
					$users,
					function ( $row ) use ( $needle, $by_number, $section ) {
						// "P-041" / "P041" / "p-41" — that one patient.
						if ( $by_number > 0 ) {
							return (int) $row['id'] === $by_number;
						}

						$haystack = mb_strtolower( $row['name'] . ' ' . $row['email'] . ' ' . ( isset( $row['phone'] ) ? $row['phone'] : '' ) );

						if ( 'patients' === $section ) {
							$haystack .= ' ' . mb_strtolower( Appointments::patient_number( $row['id'] ) );
						}

						return false !== mb_strpos( $haystack, $needle );
					}
				)
			);
		}

		if ( '' !== $status && 'archived' !== $status && 'all' !== $status && ! $db_paged ) {
			$users = array_values(
				array_filter(
					$users,
					function ( $row ) use ( $status ) {
						return ( 'disabled' === $status ) === $row['is_disabled'];
					}
				)
			);
		}

		if ( '' !== $specialization ) {
			$users = array_values(
				array_filter(
					$users,
					function ( $row ) use ( $specialization ) {
						return in_array( $specialization, $row['specializations'], true );
					}
				)
			);
		}

		if ( $clinic_location_id > 0 && ! $db_paged ) {
			$users = array_values(
				array_filter(
					$users,
					function ( $row ) use ( $clinic_location_id ) {
						return $clinic_location_id === $row['clinic_location_id'];
					}
				)
			);
		}

		// Doctors → "Session hours": who can't be booked online because no
		// weekly session is set at any of their clinics (or for video).
		$sessions_filter     = '';
		$no_sessions_count   = 0;

		if ( $is_doctors_section ) {
			$sessions_filter = isset( $_GET['sessions'] ) ? sanitize_key( wp_unslash( $_GET['sessions'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$sessions_filter = in_array( $sessions_filter, array( 'none', 'set' ), true ) ? $sessions_filter : '';

			foreach ( $users as &$dak_doctor_row ) {
				$dak_doctor_row['has_sessions'] = Clinics::clinics_have_sessions( isset( $clinics_by_doctor[ (int) $dak_doctor_row['id'] ] ) ? $clinics_by_doctor[ (int) $dak_doctor_row['id'] ] : array() );
				$no_sessions_count             += $dak_doctor_row['has_sessions'] ? 0 : 1;
			}
			unset( $dak_doctor_row );

			if ( '' !== $sessions_filter ) {
				$users = array_values(
					array_filter(
						$users,
						function ( $row ) use ( $sessions_filter ) {
							return ( 'set' === $sessions_filter ) === $row['has_sessions'];
						}
					)
				);
			}
		}

		$sort = '';

		if ( $is_doctors_section ) {
			$sort  = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
			$sort  = array_key_exists( $sort, self::doctor_sort_options() ) ? $sort : 'name_asc';
			$users = self::sort_doctor_rows( $users, $sort );
		}

		if ( ! $db_paged ) {
			$total = count( $users );
			$users = array_slice( $users, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		}

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );
		$section_url   = $dashboard_url ? add_query_arg( 'section', $section, $dashboard_url ) : '';
		$page_base_url = $section_url ? add_query_arg(
			array_filter(
				array(
					'search'             => $search,
					'status'             => $is_doctors_section && 'active' === $status ? '' : $status,
					'specialization'     => $specialization,
					'clinic_location_id' => $clinic_location_id > 0 ? $clinic_location_id : '',
					'sort'               => 'name_asc' !== $sort ? $sort : '',
					'sessions'           => $sessions_filter,
				)
			),
			$section_url
		) : '';

		// The Doctors directory has its own semantic-table partial; Patients
		// and Receptionists keep the shared row template.
		return $this->template_loader->get_template(
			$is_doctors_section ? 'dashboard/partials/admin-doctors-table.php' : 'dashboard/partials/admin-user-table.php',
			array(
				'users'              => $users,
				'section'            => $section,
				'appointments_url'   => $dashboard_url ? add_query_arg( 'section', 'appointments', $dashboard_url ) : '',
				// Encounters is now in RECEPTIONIST_ALLOWED_SECTIONS too (a
				// receptionist can view/manage encounters at their own
				// clinic), so the Patients table's "Encounter" action shows
				// for them the same as for a full admin — gated by the same
				// section-access check requested_section() itself uses.
				'encounters_url'     => ( $dashboard_url && ( current_user_can( 'manage_options' ) || self::receptionist_can_access( 'encounters' ) ) ) ? add_query_arg( 'section', 'encounters', $dashboard_url ) : '',
				// The Patients table's "Book Appointment" action — takes the
				// admin/receptionist straight to the booking page with this
				// patient already selected in its staff patient picker (see
				// Booking_Page::render()'s `patient_id` handling), instead of
				// having to search for them again from scratch.
				'booking_url'        => Page_Finder::url_for_shortcode( 'book_appointment' ),
				'services_url'       => $dashboard_url ? add_query_arg( 'section', 'services', $dashboard_url ) : '',
				'doctor_sessions_url' => $dashboard_url ? add_query_arg( 'section', 'doctor-sessions', $dashboard_url ) : '',
				'section_url'        => $section_url,
				'specializations'    => $is_doctors_section ? Specializations::get_all() : array(),
				'clinic_locations'   => $is_patients_section ? Clinic_Locations::get_all() : array(),
				'sort_options'       => $is_doctors_section ? self::doctor_sort_options() : array(),
				'no_sessions_count'  => $no_sessions_count,
				'pagination'         => self::pagination_meta( $total, $page ),
				'page_base_url'      => $page_base_url,
				'filters'            => array(
					'sessions'           => $sessions_filter,
					'status'             => $status,
					'specialization'     => $specialization,
					'clinic_location_id' => $clinic_location_id,
					'search'             => $search,
					'sort'               => $sort,
				),
				// A receptionist has full Add/Edit/Deactivate/Delete access
				// to the Doctors/Patients tables. Only a real administrator
				// reaches the 'receptionist' staff-account section at all
				// (see RECEPTIONIST_ALLOWED_SECTIONS) — the section-slug
				// check below is defense-in-depth in case that section is
				// ever reached some other way.
				'read_only'          => self::is_receptionist() && ! in_array( $section, array( 'doctors', 'patients' ), true ),
			)
		);
	}

	/**
	 * Renders the full-screen Add/Edit Doctor or Patient form (replaces the
	 * accounts table content area when `?view=form` is present) — same
	 * fields the old modal had, just rendered in-page instead of a popup.
	 *
	 * @param string $section 'doctors' or 'patients'.
	 * @return string
	 */
	private function user_form_screen_html( $section ) {
		$role    = $this->role_for_section( $section );
		$user_id = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation state, not a form submission.
		$user    = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;
		$editing = ( $user && in_array( $role, (array) $user->roles, true ) ) ? $this->row_data( $user ) : null;

		// The onboarding form's Clinics/Weekly Hours/Services steps need
		// this doctor's actual existing rows to pre-fill from — otherwise
		// editing an existing doctor shows those sections empty even though
		// clinics/sessions/services are already set up for them.
		$editing_clinics       = array();
		$editing_services      = array();
		$editing_video_clinic  = null;

		if ( $editing && Roles::DOCTOR_ROLE === $role ) {
			$doctor_clinics = Clinics::get_for_doctor( $user->ID );

			$editing_clinics = array_values(
				array_filter(
					$doctor_clinics,
					function ( $clinic ) {
						return Clinics::TYPE_PHYSICAL === $clinic['type'] && $clinic['clinic_location_id'] > 0;
					}
				)
			);

			// A doctor has at most one video-consultation "clinic" row — see
			// doctor-ak-onboarding-sessions.js's single video sessions card.
			$existing_video_clinics = array_values(
				array_filter(
					$doctor_clinics,
					function ( $clinic ) {
						return Clinics::TYPE_VIDEO === $clinic['type'];
					}
				)
			);

			$editing_video_clinic = ! empty( $existing_video_clinics ) ? $existing_video_clinics[0] : null;

			$editing_services = Services::get_for_doctor( $user->ID );
		}

		$dashboard_url = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

		return $this->template_loader->get_template(
			'dashboard/partials/admin-user-form-screen.php',
			array(
				'role'             => $role,
				'specializations'  => Specializations::get_all(),
				'service_categories' => Service_Categories::get_all(),
				'keywords'         => Doctor_Keywords::get_all(),
				'section'          => $section,
				'list_url'         => $dashboard_url ? add_query_arg( 'section', $section, $dashboard_url ) : '',
				'editing_user'     => $editing,
				'clinic_locations' => Clinic_Locations::get_all(),
				'editing_clinics'  => $editing_clinics,
				'editing_video_clinic' => $editing_video_clinic,
				'editing_services' => $editing_services,
				// The Services step's default "Video Consultation" row edits
				// the doctor's video fee (Video_Pricing, not a Services row).
				'editing_video_price' => $editing && Roles::DOCTOR_ROLE === $role ? \DoctorAKPortal\Includes\Video_Pricing::get_for_doctor( $user->ID )['price'] : '',
			)
		);
	}

	/**
	 * The Doctors list's "Sort by" choices, key => label.
	 *
	 * @return array
	 */
	private static function doctor_sort_options() {
		return array(
			'name_asc'        => __( 'Name (A–Z)', 'doctor-ak-portal' ),
			'name_desc'       => __( 'Name (Z–A)', 'doctor-ak-portal' ),
			'rating_desc'     => __( 'Highest rated', 'doctor-ak-portal' ),
			'reviews_desc'    => __( 'Most reviews', 'doctor-ak-portal' ),
			'experience_desc' => __( 'Most experienced', 'doctor-ak-portal' ),
			'experience_asc'  => __( 'Least experienced', 'doctor-ak-portal' ),
			'newest'          => __( 'Newest joined', 'doctor-ak-portal' ),
			'oldest'          => __( 'Oldest joined', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Sorts the Doctors list. Doctors with nothing to sort by (no reviews,
	 * no experience entered) always go last, whichever direction is chosen,
	 * and ties fall back to the name so the order never jumps around.
	 *
	 * @param array  $rows Doctor rows with rating_average, rating_count, experience_years, registered_at.
	 * @param string $sort A key of doctor_sort_options().
	 * @return array
	 */
	private static function sort_doctor_rows( array $rows, $sort ) {
		usort(
			$rows,
			function ( $a, $b ) use ( $sort ) {
				$by_name = strcasecmp( $a['name'], $b['name'] );

				switch ( $sort ) {
					case 'name_desc':
						return -$by_name;

					case 'rating_desc':
						$cmp = self::compare_known( $a['rating_count'] > 0 ? $a['rating_average'] : null, $b['rating_count'] > 0 ? $b['rating_average'] : null, true );
						$cmp = 0 !== $cmp ? $cmp : $b['rating_count'] - $a['rating_count'];
						break;

					case 'reviews_desc':
						$cmp = self::compare_known( $a['rating_count'] > 0 ? $a['rating_count'] : null, $b['rating_count'] > 0 ? $b['rating_count'] : null, true );
						break;

					case 'experience_desc':
					case 'experience_asc':
						$cmp = self::compare_known( $a['experience_years'], $b['experience_years'], 'experience_desc' === $sort );
						break;

					case 'newest':
					case 'oldest':
						$cmp = 'newest' === $sort ? strcmp( $b['registered_at'], $a['registered_at'] ) : strcmp( $a['registered_at'], $b['registered_at'] );
						break;

					default:
						return $by_name;
				}

				return 0 !== $cmp ? $cmp : $by_name;
			}
		);

		return $rows;
	}

	/**
	 * Compares two optional numbers for usort(), with a missing value (null)
	 * always after a present one.
	 *
	 * @param float|int|null $a          First value.
	 * @param float|int|null $b          Second value.
	 * @param bool           $descending Largest first.
	 * @return int
	 */
	private static function compare_known( $a, $b, $descending ) {
		if ( null === $a || null === $b ) {
			return ( null === $a ) - ( null === $b );
		}

		if ( $a == $b ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- int/float mix.
			return 0;
		}

		return ( $a < $b ) === $descending ? 1 : -1;
	}

	/**
	 * Builds a single user row's view-model for the table.
	 *
	 * @param \WP_User   $user              Doctor or patient user.
	 * @param array|null $clinics_by_doctor Optional pre-fetched doctor_id => clinics map (see Clinics::get_for_doctors()) — pass this when building many rows at once so each row doesn't run its own clinics query. Falls back to a single-doctor query when omitted (fine for one-off lookups like the Add/Edit Doctor form).
	 * @return array
	 */
	private function row_data( \WP_User $user, $clinics_by_doctor = null ) {
		$specialization_slugs  = (array) get_user_meta( $user->ID, 'doctor_ak_specializations', true );
		$all_specializations   = Specializations::get_all();
		$specialization_labels = array_map(
			function ( $slug ) use ( $all_specializations ) {
				return isset( $all_specializations[ $slug ] ) ? $all_specializations[ $slug ] : $slug;
			},
			$specialization_slugs
		);

		$display_name = trim( $user->first_name . ' ' . $user->last_name );
		$display_name = '' !== $display_name ? $display_name : $user->display_name;

		$location                        = '';
		$clinic_labels                   = array();
		$physical_clinic_labels          = array();
		$clinic_location_id              = 0;
		$clinic_location_label           = '';
		$receptionist_clinic_location_ids = array();

		if ( in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			$clinic_location_id = (int) get_user_meta( $user->ID, Clinic_Locations::PATIENT_META_KEY, true );

			if ( $clinic_location_id > 0 ) {
				$clinic_location = Clinic_Locations::find( $clinic_location_id );

				if ( $clinic_location ) {
					$clinic_location_label = \DoctorAKPortal\Includes\Clinic_Locations::option_label( $clinic_location );
				}
			}
		}

		if ( in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ) {
			$doctor_clinics = null !== $clinics_by_doctor
				? ( isset( $clinics_by_doctor[ $user->ID ] ) ? $clinics_by_doctor[ $user->ID ] : array() )
				: Clinics::get_for_doctor( $user->ID );
			$clinic_count   = count( $doctor_clinics );

			if ( $clinic_count > 0 ) {
				/* translators: %d: number of clinics. */
				$location = sprintf( _n( '%d clinic', '%d clinics', $clinic_count, 'doctor-ak-portal' ), $clinic_count );
			}

			$clinic_labels = array_values(
				array_unique(
					array_map(
						function ( $clinic ) {
							return Clinics::TYPE_VIDEO === $clinic['type'] ? __( 'Video Consultation', 'doctor-ak-portal' ) : $clinic['name'];
						},
						$doctor_clinics
					)
				)
			);

			// Physical clinics only — the Doctors directory shows video once,
			// as a visit option from video_consultation_allowed below, rather
			// than also listing it as if it were a clinic.
			foreach ( $doctor_clinics as $clinic ) {
				if ( Clinics::TYPE_PHYSICAL === $clinic['type'] && '' !== $clinic['name'] ) {
					$physical_clinic_labels[] = $clinic['name'];
				}
			}

			$physical_clinic_labels = array_values( array_unique( $physical_clinic_labels ) );
		}

		if ( in_array( Roles::RECEPTIONIST_ROLE, (array) $user->roles, true ) ) {
			$receptionist_clinic_location_ids = array_map( 'intval', (array) get_user_meta( $user->ID, Clinic_Locations::RECEPTIONIST_META_KEY, true ) );

			if ( empty( $receptionist_clinic_location_ids ) ) {
				$clinic_labels = array( __( 'All clinics', 'doctor-ak-portal' ) );
			} else {
				$clinic_labels = array_values(
					array_filter(
						array_map(
							function ( $clinic_location_lookup_id ) {
								$clinic_location = Clinic_Locations::find( $clinic_location_lookup_id );

								return $clinic_location ? $clinic_location['name'] : '';
							},
							$receptionist_clinic_location_ids
						)
					)
				);
			}
		}

		return array(
			'id'                          => $user->ID,
			'first_name'                  => $user->first_name,
			'last_name'                   => $user->last_name,
			'name'                        => $display_name,
			'email'                       => $user->user_email,
			'location'                    => $location,
			'phone'                       => get_user_meta( $user->ID, 'doctor_ak_phone_number', true ),
			'date_of_birth'               => get_user_meta( $user->ID, Patient_Age::META_KEY, true ),
			'specializations'             => $specialization_slugs,
			'specialization_label'        => implode( ', ', $specialization_labels ),
			'specialization_labels'       => $specialization_labels,
			'keywords'                    => (array) get_user_meta( $user->ID, 'doctor_ak_keywords', true ),
			'clinic_labels'               => $clinic_labels,
			'physical_clinic_labels'      => $physical_clinic_labels,
			'receptionist_clinic_location_ids' => $receptionist_clinic_location_ids,
			'clinic_location_id'          => $clinic_location_id,
			'clinic_location_label'       => $clinic_location_label,
			'is_disabled'                 => 'yes' === get_user_meta( $user->ID, 'doctor_ak_account_disabled', true ),
			'is_discharged'               => 'yes' === get_user_meta( $user->ID, 'doctor_ak_patient_discharged', true ),
			'years_experience'            => get_user_meta( $user->ID, 'doctor_ak_years_experience', true ),
			'gender'                      => get_user_meta( $user->ID, 'doctor_ak_gender', true ),
			'qualification'               => get_user_meta( $user->ID, 'doctor_ak_qualification', true ),
			'pmdc'                        => \DoctorAKPortal\Includes\Pmdc::for_doctor( $user->ID ),
			'country'                     => get_user_meta( $user->ID, 'doctor_ak_country', true ),
			'city'                        => get_user_meta( $user->ID, 'doctor_ak_city', true ),
			'area'                        => get_user_meta( $user->ID, 'doctor_ak_area', true ),
			'short_description'           => get_user_meta( $user->ID, 'doctor_ak_short_description', true ),
			'expertise'                   => get_user_meta( $user->ID, 'doctor_ak_expertise', true ),
			'video_consultation_allowed'  => '0' !== get_user_meta( $user->ID, Clinics::VIDEO_CONSULTATION_ALLOWED_META_KEY, true ),
			'awards'                      => Doctor_Awards::get_for_doctor( $user->ID ),
			'avatar_url'                  => self::avatar_url( $user->ID ),
			'registered_date'             => mysql2date( get_option( 'date_format' ), $user->user_registered ),
			'payment_model'               => Revenue_Split::get_for_doctor( $user->ID )['payment_model'],
			'doctor_share_percent'        => Revenue_Split::get_for_doctor( $user->ID )['doctor_share_percent'],
			'video_share_percent'         => Revenue_Split::video_share_percent( $user->ID ),
		);
	}

	/**
	 * Resolves a user's uploaded profile picture, or '' if none set.
	 *
	 * @param int $user_id User ID.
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
	 * admin dashboard shortcode.
	 *
	 * @return bool
	 */
	private function is_dashboard_page() {
		global $post;

		return ( $post instanceof \WP_Post ) && has_shortcode( $post->post_content, self::SHORTCODE_TAG );
	}
}

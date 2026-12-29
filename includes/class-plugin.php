<?php
/**
 * The core plugin class.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

use DoctorAKPortal\Admin\Footer_Settings;
use DoctorAKPortal\Admin\Locations_Settings;
use DoctorAKPortal\Admin\Role_Permissions_Settings;
use DoctorAKPortal\Admin\Notification_Settings;
use DoctorAKPortal\Admin\Swich_Settings;
use DoctorAKPortal\Admin\Whatsapp_Settings;
use DoctorAKPortal\Frontend\Admin_Dashboard;
use DoctorAKPortal\Frontend\Policy_Pages;
use DoctorAKPortal\Frontend\Public_Pages;
use DoctorAKPortal\Frontend\Social_Share;
use DoctorAKPortal\Frontend\Admin_User_Handler;
use DoctorAKPortal\Frontend\Appointment_Handler;
use DoctorAKPortal\Frontend\Booking_Handler;
use DoctorAKPortal\Frontend\Booking_Page;
use DoctorAKPortal\Frontend\Booking_Trigger;
use DoctorAKPortal\Frontend\Blog_Handler;
use DoctorAKPortal\Frontend\Blog_Single;
use DoctorAKPortal\Frontend\Blogs_Directory;
use DoctorAKPortal\Frontend\Doctor_Review_Handler;
use DoctorAKPortal\Frontend\Admin_Reviews;
use DoctorAKPortal\Frontend\Admin_Doctor_Changes;
use DoctorAKPortal\Frontend\Clinic_Profile_View;
use DoctorAKPortal\Frontend\Clinics_Directory;
use DoctorAKPortal\Frontend\Clinic_Handler;
use DoctorAKPortal\Frontend\Doctor_Appointment_Handler;
use DoctorAKPortal\Frontend\Clinic_Branding_Handler;
use DoctorAKPortal\Frontend\Locations_Handler;
use DoctorAKPortal\Frontend\Role_Permissions_Handler;
use DoctorAKPortal\Frontend\Doctor_Patient_Handler;
use DoctorAKPortal\Frontend\Doctor_Dashboard;
use DoctorAKPortal\Frontend\Doctor_Profile_View;
use DoctorAKPortal\Frontend\Doctor_Requests_Handler;
use DoctorAKPortal\Frontend\Doctors_Directory;
use DoctorAKPortal\Frontend\Encounter_Handler;
use DoctorAKPortal\Frontend\Appointment_Reports_Handler;
use DoctorAKPortal\Frontend\Featured_Doctors;
use DoctorAKPortal\Frontend\Forgot_Password_Handler;
use DoctorAKPortal\Frontend\Google_Reviews_Handler;
use DoctorAKPortal\Frontend\Home_Page;
use DoctorAKPortal\Frontend\Home_Testimonials_Handler;
use DoctorAKPortal\Frontend\Home_Videos_Handler;
use DoctorAKPortal\Frontend\Videos_Gallery;
use DoctorAKPortal\Frontend\Symptom_Checker;
use DoctorAKPortal\Frontend\Symptom_Mappings_Handler;
use DoctorAKPortal\Frontend\Crm_Handler;
use DoctorAKPortal\Frontend\Login_Handler;
use DoctorAKPortal\Frontend\Whatsapp_Handler;
use DoctorAKPortal\Frontend\Notification_Handler;
use DoctorAKPortal\Frontend\Patient_Appointment_Handler;
use DoctorAKPortal\Frontend\Patient_Dashboard;
use DoctorAKPortal\Frontend\Profile_Handler;
use DoctorAKPortal\Frontend\Registration_Handler;
use DoctorAKPortal\Frontend\Clinic_Location_Handler;
use DoctorAKPortal\Frontend\Dashboard_Layout;
use DoctorAKPortal\Frontend\Service_Category_Handler;
use DoctorAKPortal\Frontend\Service_Handler;
use DoctorAKPortal\Frontend\Service_Profile_View;
use DoctorAKPortal\Frontend\Service_Request_Handler;
use DoctorAKPortal\Frontend\Services_Directory;
use DoctorAKPortal\Frontend\Settlement_Handler;
use DoctorAKPortal\Frontend\Shortcodes;
use DoctorAKPortal\Frontend\Site_Footer;
use DoctorAKPortal\Frontend\Site_Header;
use DoctorAKPortal\Frontend\Video_Pricing_Handler;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 *
 * Orchestrates the plugin by loading dependencies and wiring hooks through
 * the Loader. Admin and public hook registration are populated in later
 * development phases (roles, authentication, shortcodes, dashboards).
 */
class Plugin {

	/**
	 * The hook loader responsible for registering actions and filters.
	 *
	 * @var Loader
	 */
	protected $loader;

	/**
	 * Unique plugin identifier, used as the text domain.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Current plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Sets plugin metadata and loads the hook loader.
	 */
	public function __construct() {
		$this->version     = defined( 'DOCTOR_AK_PORTAL_VERSION' ) ? DOCTOR_AK_PORTAL_VERSION : '1.0.0';
		$this->plugin_name = 'doctor-ak-portal';

		$this->loader = new Loader();

		Db_Installer::maybe_upgrade();
		Roles::maybe_upgrade();

		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Loads the plugin text domain for translation.
	 *
	 * @return void
	 */
	private function set_locale() {
		$this->loader->add_action( 'plugins_loaded', $this, 'load_plugin_textdomain' );
	}

	/**
	 * Callback that loads the plugin text domain.
	 *
	 * @return void
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'doctor-ak-portal',
			false,
			dirname( DOCTOR_AK_PORTAL_BASENAME ) . '/languages/'
		);
	}

	/**
	 * Registers hooks for admin-facing functionality.
	 *
	 * Populated in later phases (admin settings, role management, etc.).
	 *
	 * @return void
	 */
	private function define_admin_hooks() {
		$swich_settings = new Swich_Settings();
		$this->loader->add_action( 'admin_menu', $swich_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $swich_settings, 'register_settings' );

		$notification_settings = new Notification_Settings();
		$this->loader->add_action( 'admin_menu', $notification_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $notification_settings, 'register_settings' );

		$footer_settings = new Footer_Settings();
		$this->loader->add_action( 'admin_menu', $footer_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $footer_settings, 'register_settings' );

		$locations_settings = new Locations_Settings();
		$this->loader->add_action( 'admin_menu', $locations_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $locations_settings, 'register_settings' );
		$this->loader->add_action( 'admin_enqueue_scripts', $locations_settings, 'enqueue_assets' );

		$role_permissions_settings = new Role_Permissions_Settings();
		$this->loader->add_action( 'admin_menu', $role_permissions_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $role_permissions_settings, 'register_settings' );

		// Settings → WhatsApp: connect the clinic number (Embedded Signup),
		// message switches, test send, log; and the "disconnected" notice.
		$whatsapp_settings = new Whatsapp_Settings();
		$this->loader->add_action( 'admin_menu', $whatsapp_settings, 'register_menu' );
		$this->loader->add_action( 'admin_init', $whatsapp_settings, 'register_settings' );
		$this->loader->add_action( 'admin_enqueue_scripts', $whatsapp_settings, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_' . Whatsapp_Settings::AJAX_CONNECT, $whatsapp_settings, 'handle_connect' );
		$this->loader->add_action( 'admin_post_doctor_ak_whatsapp_admin', $whatsapp_settings, 'handle_action' );
		$this->loader->add_action( 'admin_notices', 'DoctorAKPortal\Includes\Whatsapp', 'render_admin_notice' );
	}

	/**
	 * Registers hooks for public-facing functionality.
	 *
	 * @return void
	 */
	private function define_public_hooks() {
		$site_header = new Site_Header( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $site_header, 'enqueue_assets' );
		$this->loader->add_action( 'wp_body_open', $site_header, 'render' );
		$this->loader->add_filter( 'body_class', $site_header, 'add_body_class' );
		// Priority 1 — as early as possible in <head>, so this wins if the
		// active theme's own viewport tag (if any) is missing or broken;
		// see render_viewport_meta()'s own docblock for why this exists.
		$this->loader->add_action( 'wp_head', $site_header, 'render_viewport_meta', 1 );

		$doctor_dashboard  = new Doctor_Dashboard( new Template_Loader() );
		$patient_dashboard = new Patient_Dashboard( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $doctor_dashboard, 'enqueue_assets' );
		$this->loader->add_action( 'wp_enqueue_scripts', $patient_dashboard, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_appointments_filter', $doctor_dashboard, 'handle_filter_appointments' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_appointments_filter', $patient_dashboard, 'handle_filter_appointments' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_dashboard_search', $doctor_dashboard, 'handle_search' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_dashboard_search', $patient_dashboard, 'handle_search' );

		$profile_handler = new Profile_Handler( new Template_Loader(), new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $profile_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_profile_upload_picture', $profile_handler, 'handle_upload_profile_picture' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_profile_update', $profile_handler, 'handle_update_profile' );

		$dashboard_layout = new Dashboard_Layout();
		$this->loader->add_filter( 'template_include', $dashboard_layout, 'template_include' );
		$this->loader->add_action( 'wp_enqueue_scripts', $dashboard_layout, 'enqueue_assets', 100 );

		$clinic_handler = new Clinic_Handler();
		$this->loader->add_action( 'wp_enqueue_scripts', $clinic_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_clinic_save', $clinic_handler, 'handle_save_clinic' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_clinic_delete', $clinic_handler, 'handle_delete_clinic' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_save', $clinic_handler, 'handle_admin_save_clinic' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_delete', $clinic_handler, 'handle_admin_delete_clinic' );

		$doctors_directory   = new Doctors_Directory( new Template_Loader() );
		$doctor_profile_view = new Doctor_Profile_View( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $doctors_directory, 'enqueue_assets' );
		$this->loader->add_action( 'wp_enqueue_scripts', $doctor_profile_view, 'enqueue_assets' );

		$site_footer = new Site_Footer( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $site_footer, 'enqueue_assets' );
		$this->loader->add_action( 'wp_footer', $site_footer, 'render' );

		// Terms / Privacy / Cancellation: one shared policy template (no theme
		// header/footer duplicates) and its own stylesheet — see Policy_Pages.
		$policy_pages = new Policy_Pages( new Template_Loader() );
		$this->loader->add_filter( 'template_include', $policy_pages, 'template_include', 20 );
		$this->loader->add_filter( 'body_class', $policy_pages, 'add_body_class' );
		$this->loader->add_action( 'wp_enqueue_scripts', $policy_pages, 'enqueue_assets', 100 );

		$featured_doctors = new Featured_Doctors( new Template_Loader(), $doctors_directory );
		$this->loader->add_action( 'wp_enqueue_scripts', $featured_doctors, 'enqueue_assets' );

		$home_page = new Home_Page( new Template_Loader(), $doctors_directory );
		$this->loader->add_action( 'wp_enqueue_scripts', $home_page, 'enqueue_assets' );

		$services_directory   = new Services_Directory( new Template_Loader() );
		$service_profile_view = new Service_Profile_View( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $services_directory, 'enqueue_assets' );
		$this->loader->add_action( 'wp_enqueue_scripts', $service_profile_view, 'enqueue_assets' );

		$service_request_handler = new Service_Request_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_service_request_submit', $service_request_handler, 'handle_submit' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_service_request_submit', $service_request_handler, 'handle_submit' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_request_status', $service_request_handler, 'handle_admin_update_status' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_request_delete', $service_request_handler, 'handle_admin_delete' );

		$review_handler = new Doctor_Review_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_submit_review', $review_handler, 'handle_submit' );

		$blogs_directory = new Blogs_Directory( new Template_Loader() );
		$blog_single      = new Blog_Single( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $blogs_directory, 'enqueue_assets' );
		$this->loader->add_action( 'wp_enqueue_scripts', $blog_single, 'enqueue_assets' );

		$blog_handler = new Blog_Handler( new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_blog_save', $blog_handler, 'handle_admin_save_blog' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_blog_delete', $blog_handler, 'handle_admin_delete_blog' );

		$clinics_directory   = new Clinics_Directory( new Template_Loader() );
		$clinic_profile_view = new Clinic_Profile_View( new Template_Loader(), $doctors_directory );
		$this->loader->add_action( 'wp_enqueue_scripts', $clinics_directory, 'enqueue_assets' );
		$this->loader->add_action( 'wp_enqueue_scripts', $clinic_profile_view, 'enqueue_assets' );
		$this->loader->add_action( 'template_redirect', $clinic_profile_view, 'maybe_not_found_status' );

		// Home / Clinics / Clinic detail: shared public stylesheet + script,
		// body classes and descriptive titles — see Public_Pages.
		$public_pages = new Public_Pages();
		$this->loader->add_filter( 'body_class', $public_pages, 'add_body_class' );
		$this->loader->add_action( 'wp_enqueue_scripts', $public_pages, 'enqueue_assets', 100 );
		$this->loader->add_filter( 'pre_get_document_title', $public_pages, 'filter_title', 99 );
		$this->loader->add_filter( 'wpseo_title', $public_pages, 'filter_title', 99 );
		$this->loader->add_filter( 'wpseo_opengraph_title', $public_pages, 'filter_title', 99 );
		$this->loader->add_filter( 'wpseo_twitter_title', $public_pages, 'filter_title', 99 );

		// Dashboard pages: "<Section> – Doctor AK Portal" tab titles (not the
		// SEO plugin's homepage title) and noindex — see Dashboard_Titles.
		$dashboard_titles = new \DoctorAKPortal\Frontend\Dashboard_Titles();
		foreach ( array( 'pre_get_document_title', 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title' ) as $dak_title_hook ) {
			$this->loader->add_filter( $dak_title_hook, $dashboard_titles, 'filter_title', 100 );
		}
		$this->loader->add_filter( 'wp_robots', $dashboard_titles, 'filter_robots', 100 );
		$this->loader->add_filter( 'wpseo_robots', $dashboard_titles, 'filter_yoast_robots', 100 );
		$this->loader->add_action( 'template_redirect', $dashboard_titles, 'send_noindex_header' );

		// Link previews (WhatsApp, Facebook, X…) show the site logo on every page
		// instead of the SEO plugin's default photo — see Social_Share.
		$social_share = new Social_Share();
		$this->loader->add_filter( 'wpseo_frontend_presentation', $social_share, 'filter_presentation', 99 );
		$this->loader->add_filter( 'wpseo_twitter_image', $social_share, 'filter_twitter_image', 99 );
		$this->loader->add_filter( 'wpseo_twitter_card_type', $social_share, 'filter_twitter_card_type', 99 );
		$this->loader->add_action( 'wp_head', $social_share, 'render_fallback_tags', 5 );

		$booking_page = new Booking_Page( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $booking_page, 'enqueue_assets' );

		$booking_trigger = new Booking_Trigger();
		$this->loader->add_action( 'wp_enqueue_scripts', $booking_trigger, 'enqueue_assets' );

		$booking_handler = new Booking_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_book_appointment', $booking_handler, 'handle_book_appointment' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_book_appointment', $booking_handler, 'handle_book_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_available_slots', $booking_handler, 'handle_get_available_slots' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_available_slots', $booking_handler, 'handle_get_available_slots' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_month_availability', $booking_handler, 'handle_get_month_availability' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_month_availability', $booking_handler, 'handle_get_month_availability' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_booking_rules', $booking_handler, 'handle_get_booking_rules' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_booking_rules', $booking_handler, 'handle_get_booking_rules' );

		$appointments = new Appointments();
		$this->loader->add_action( 'init', $appointments, 'register_post_type' );
		$this->loader->add_action( 'doctor_ak_patient_dashboard_appointments', 'DoctorAKPortal\\Includes\\Appointments', 'render_patient_dashboard_appointments' );
		$this->loader->add_action( 'doctor_ak_doctor_dashboard_appointments', 'DoctorAKPortal\\Includes\\Appointments', 'render_doctor_dashboard_appointments' );
		$this->loader->add_action( 'doctor_ak_doctor_dashboard_recent_patients', 'DoctorAKPortal\\Includes\\Appointments', 'render_doctor_dashboard_recent_patients' );
		$this->loader->add_filter( 'doctor_ak_doctor_dashboard_today_appointments_count', 'DoctorAKPortal\\Includes\\Appointments', 'filter_today_appointments_count', 10, 2 );
		$this->loader->add_filter( 'doctor_ak_doctor_dashboard_video_consults_count', 'DoctorAKPortal\\Includes\\Appointments', 'filter_video_consults_count', 10, 2 );

		$this->loader->add_filter( 'doctor_ak_appointment_requires_payment', 'DoctorAKPortal\\Includes\\Swich_Payment', 'requires_payment', 10, 2 );
		$this->loader->add_action( 'wp_ajax_doctor_ak_swich_callback', 'DoctorAKPortal\\Includes\\Swich_Payment', 'handle_callback' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_swich_callback', 'DoctorAKPortal\\Includes\\Swich_Payment', 'handle_callback' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_swich_return', 'DoctorAKPortal\\Includes\\Swich_Payment', 'handle_return' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_swich_return', 'DoctorAKPortal\\Includes\\Swich_Payment', 'handle_return' );

		$notifications = new Notifications();
		// Doctor names without "Dr."/"Prof" titles or PMDC numbers — the site
		// adds "Dr." itself (see Doctor_Name).
		$this->loader->add_filter( 'get_user_metadata', 'DoctorAKPortal\\Includes\\Doctor_Name', 'filter_meta', 10, 4 );
		$this->loader->add_filter( 'insert_user_meta', 'DoctorAKPortal\\Includes\\Doctor_Name', 'filter_insert_meta', 10, 4 );
		$this->loader->add_filter( 'wp_pre_insert_user_data', 'DoctorAKPortal\\Includes\\Doctor_Name', 'filter_insert_data', 10, 4 );

		// Notification emails are sent in the background (see Mail_Queue).
		$this->loader->add_action( Mail_Queue::HOOK, 'DoctorAKPortal\\Includes\\Mail_Queue', 'process' );
		$this->loader->add_action( 'wp_mail_failed', 'DoctorAKPortal\\Includes\\Mail_Queue', 'log_failure' );
		$this->loader->add_action( Mail_Queue::NEW_USER_HOOK, 'DoctorAKPortal\\Includes\\Mail_Queue', 'process_new_user_notification' );
		$this->loader->add_action( 'doctor_ak_appointment_created', $notifications, 'notify_created', 10, 2 );
		$this->loader->add_action( 'doctor_ak_appointment_cancelled', $notifications, 'notify_cancelled' );
		$this->loader->add_action( 'doctor_ak_appointment_rescheduled', $notifications, 'notify_rescheduled' );
		$this->loader->add_action( 'doctor_ak_appointment_paid', $notifications, 'notify_paid' );
		$this->loader->add_action( 'doctor_ak_appointment_refund_requested', $notifications, 'notify_refund_requested' );
		$this->loader->add_action( 'doctor_ak_appointment_refund_processed', $notifications, 'notify_refund_processed' );
		$this->loader->add_action( 'doctor_ak_doctor_registered', $notifications, 'notify_doctor_registered' );
		$this->loader->add_action( 'doctor_ak_doctor_registered', $notifications, 'notify_doctor_registration_received' );
		$this->loader->add_action( 'doctor_ak_doctor_approved', $notifications, 'notify_doctor_approved' );
		$this->loader->add_action( 'doctor_ak_patient_added', $notifications, 'notify_patient_added' );
		$this->loader->add_action( 'doctor_ak_service_created', $notifications, 'notify_new_service', 10, 3 );
		$this->loader->add_action( 'doctor_ak_appointment_reminder_sent', $notifications, 'notify_manual_reminder' );
		$this->loader->add_action( 'transition_post_status', $notifications, 'notify_new_blog_post', 10, 3 );
		$this->loader->add_action( Notifications::CRON_HOOK, $notifications, 'send_reminders' );
		$this->loader->add_filter( 'cron_schedules', 'DoctorAKPortal\\Includes\\Notifications', 'add_cron_interval' );
		$this->loader->add_action( Notifications::VIDEO_LINK_CRON_HOOK, $notifications, 'send_video_link_emails' );

		// WhatsApp: patient messages next to the emails (each switchable on
		// Settings → WhatsApp), sent in the background; Meta's webhook
		// (delivery updates, disconnect alerts); the patient's number check;
		// the message log is trimmed to 90 days.
		$this->loader->add_action( 'doctor_ak_appointment_created', 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'on_created', 20, 1 );
		$this->loader->add_action( 'doctor_ak_appointment_paid', 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'on_paid', 20 );
		$this->loader->add_action( 'doctor_ak_appointment_rescheduled', 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'on_rescheduled', 20 );
		$this->loader->add_action( 'doctor_ak_appointment_cancelled', 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'on_cancelled', 20 );
		$this->loader->add_action( 'doctor_ak_lab_booking_sms', 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'on_lab_booking', 10, 3 );
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\Includes\Whatsapp_Notifications', 'send_reminders', 15 );
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\Includes\Whatsapp_Queue', 'purge', 40 );
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\Includes\Whatsapp', 'daily_check', 41 );
		$this->loader->add_action( Whatsapp_Queue::HOOK, 'DoctorAKPortal\Includes\Whatsapp_Queue', 'process' );
		$this->loader->add_action( 'wp_ajax_' . Whatsapp::WEBHOOK_ACTION, 'DoctorAKPortal\Includes\Whatsapp_Webhook', 'handle' );
		$this->loader->add_action( 'wp_ajax_nopriv_' . Whatsapp::WEBHOOK_ACTION, 'DoctorAKPortal\Includes\Whatsapp_Webhook', 'handle' );
		$whatsapp_handler = new Whatsapp_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_whatsapp_verify_send', $whatsapp_handler, 'handle_send' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_whatsapp_verify_check', $whatsapp_handler, 'handle_check' );

		// "How was your appointment?" — scheduled when an appointment is
		// completed, sent by its own single event (the hourly cron sweeps up
		// anything a lost event missed); the email links land on the doctor's
		// profile review form (template_redirect strips the token from the
		// URL first) and only the form's own POST saves a review.
		$this->loader->add_action( 'doctor_ak_appointment_completed', 'DoctorAKPortal\Includes\Review_Requests', 'on_completed', 20 );
		$this->loader->add_action( Review_Requests::CRON_HOOK, 'DoctorAKPortal\Includes\Review_Requests', 'send_scheduled' );
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\Includes\Review_Requests', 'sweep', 20 );

		// Services with no price: hidden from patients (Services::is_priced())
		// and reported to admins — hourly, and right after a service is saved.
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\\Includes\\Unpriced_Services', 'check', 30 );
		$this->loader->add_action( 'shutdown', 'DoctorAKPortal\\Includes\\Unpriced_Services', 'process_queue', 10 );
		$this->loader->add_action( 'template_redirect', 'DoctorAKPortal\Includes\Review_Requests', 'handle_landing', 1 );
		$this->loader->add_action( 'admin_post_' . Review_Requests::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Review_Requests', 'handle_submit' );
		$this->loader->add_action( 'admin_post_nopriv_' . Review_Requests::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Review_Requests', 'handle_submit' );

		// "How was your lab test?" — the hourly job emails patients whose lab
		// results were uploaded (or whose sample was collected a week ago with
		// no results here); the links land on the booking's page, where the
		// form's own POST saves the review.
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\Includes\Lab_Review_Requests', 'sweep', 25 );
		$this->loader->add_action( 'template_redirect', 'DoctorAKPortal\Includes\Lab_Review_Requests', 'handle_landing', 1 );
		$this->loader->add_action( 'admin_post_' . Lab_Review_Requests::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Lab_Review_Requests', 'handle_submit' );
		$this->loader->add_action( 'admin_post_nopriv_' . Lab_Review_Requests::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Lab_Review_Requests', 'handle_submit' );

		// A doctor's shareable review link (Dashboard → Reviews): anyone can
		// send a review from it, saved as 'pending' until an admin publishes it.
		$this->loader->add_action( 'admin_post_' . Review_Links::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Review_Links', 'handle_submit' );
		$this->loader->add_action( 'admin_post_nopriv_' . Review_Links::SUBMIT_ACTION, 'DoctorAKPortal\Includes\Review_Links', 'handle_submit' );
		$this->loader->add_action( 'admin_post_' . Admin_Reviews::MODERATE_ACTION, 'DoctorAKPortal\Frontend\Admin_Reviews', 'handle_moderate' );
		$this->loader->add_action( 'admin_post_' . Admin_Reviews::RESET_ACTION, 'DoctorAKPortal\Frontend\Admin_Reviews', 'handle_reset_link' );

		// Dashboard → Profile Changes: a doctor's own clinic/session/service/
		// video-price changes wait here for an admin's approval before they
		// reach the website (see Doctor_Change_Requests). In-app + email
		// notice to admins on submission, and to the doctor on the outcome.
		$this->loader->add_action( 'admin_post_' . Admin_Doctor_Changes::REVIEW_ACTION, 'DoctorAKPortal\Frontend\Admin_Doctor_Changes', 'handle_review' );
		$this->loader->add_action( 'admin_post_' . Admin_Doctor_Changes::WITHDRAW_ACTION, 'DoctorAKPortal\Frontend\Admin_Doctor_Changes', 'handle_withdraw' );
		$this->loader->add_action( Doctor_Change_Requests::HOOK_SUBMITTED, 'DoctorAKPortal\Includes\Notification_Center', 'notify_change_request_submitted' );
		$this->loader->add_action( Doctor_Change_Requests::HOOK_REVIEWED, 'DoctorAKPortal\Includes\Notification_Center', 'notify_change_request_reviewed' );
		$this->loader->add_action( Doctor_Change_Requests::HOOK_SUBMITTED, $notifications, 'notify_change_request_submitted' );
		$this->loader->add_action( Doctor_Change_Requests::HOOK_REVIEWED, $notifications, 'notify_change_request_reviewed' );

		// Dashboard → Lab Tests: orders, results, partner labs, test catalog.
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::ORDER_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_order_action' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::UPLOAD_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_upload_results' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::LAB_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_save_lab' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::TEST_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_save_test' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::PACKAGE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_save_package' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::PACKAGE_DUPLICATE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_duplicate_package' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::PACKAGE_ACTIVE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_package_active' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::PACKAGE_MIGRATE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_migrate_packages' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CATEGORIES_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_save_categories' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_EXPORT_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_export' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_UPLOAD_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_upload' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_APPLY_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_apply' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::DEMO_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_demo' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::LAB_DELETE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_delete_lab' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::REVIEW_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_review_status' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::SETTINGS_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_booking_settings' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_MAP_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_map' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_SKIPPED_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_skipped' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Labs::CSV_TEMPLATE_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_prices_template' );
		// Staff book lab tests for a patient ("Book lab test", Patients → "Book lab").
		$this->loader->add_action( 'wp_ajax_' . \DoctorAKPortal\Frontend\Admin_Labs::BOOK_AJAX_ACTION, 'DoctorAKPortal\Frontend\Admin_Labs', 'handle_book_ajax' );

		// Dashboard → Labs: lab-portal logins and labs' changes for approval.
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Lab_Directory::STAFF_ACTION, 'DoctorAKPortal\Frontend\Admin_Lab_Directory', 'handle_staff' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Admin_Lab_Directory::REVIEW_ACTION, 'DoctorAKPortal\Frontend\Admin_Lab_Directory', 'handle_review' );

		// The lab portal ([lab_portal]) — partner labs' own dashboard.
		$lab_portal = new \DoctorAKPortal\Frontend\Lab_Portal( new Template_Loader() );
		$this->loader->add_action( 'init', $lab_portal, 'register' );
		$this->loader->add_action( 'wp_enqueue_scripts', $lab_portal, 'enqueue_assets' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Lab_Portal::ORDER_ACTION, 'DoctorAKPortal\Frontend\Lab_Portal', 'handle_order_action' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Lab_Portal::UPLOAD_ACTION, 'DoctorAKPortal\Frontend\Lab_Portal', 'handle_upload_results' );
		$this->loader->add_action( 'admin_post_' . \DoctorAKPortal\Frontend\Lab_Portal::CHANGES_ACTION, 'DoctorAKPortal\Frontend\Lab_Portal', 'handle_submit_changes' );

		// Self-healing: installs that were activated before this cron event
		// existed only get it scheduled on Activator::activate(), which
		// doesn't re-run on a plugin code update — so make sure it's there
		// on every request too, not just fresh activations. wp_next_scheduled()
		// makes this a no-op once it's actually scheduled.
		$this->loader->add_action( 'init', 'DoctorAKPortal\\Includes\\Notifications', 'ensure_video_link_cron_scheduled' );

		// Self-healing: an already-active install never re-runs
		// Activator::activate(), so a page added to Page_Installer::PAGES
		// after the site was first activated (e.g. the new Home page) would
		// otherwise never get created. Page_Installer::maybe_install() is a
		// no-op once it has already run for the current PAGES version.
		$this->loader->add_action( 'init', 'DoctorAKPortal\\Includes\\Page_Installer', 'maybe_install' );

		// In-app "Notifications" tab (doctor/patient/admin dashboards) — the
		// same lifecycle events as above, written to the notifications table
		// instead of emailed.
		$this->loader->add_action( 'doctor_ak_appointment_created', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_created', 10, 2 );
		$this->loader->add_action( 'doctor_ak_appointment_cancelled', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_cancelled' );
		$this->loader->add_action( 'doctor_ak_appointment_rescheduled', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_rescheduled' );
		$this->loader->add_action( 'doctor_ak_appointment_paid', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_paid' );
		$this->loader->add_action( 'doctor_ak_appointment_completed', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_completed' );
		$this->loader->add_action( 'doctor_ak_appointment_refund_requested', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_refund_requested' );
		$this->loader->add_action( 'doctor_ak_appointment_refund_processed', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_refund_processed' );
		$this->loader->add_action( 'doctor_ak_doctor_registered', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_doctor_registered' );
		$this->loader->add_action( 'doctor_ak_doctor_approved', 'DoctorAKPortal\\Includes\\Notification_Center', 'notify_doctor_approved' );

		$notification_handler = new Notification_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_notification_mark_read', $notification_handler, 'handle_mark_read' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_notification_mark_all_read', $notification_handler, 'handle_mark_all_read' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_notification_preferences_save', $notification_handler, 'handle_save_preferences' );

		// Revenue ledger — posts a doctor+clinic-wise transaction the moment
		// an appointment becomes paid, and reverses it if that payment is
		// later refunded. See includes/class-revenue-ledger.php.
		$this->loader->add_action( 'doctor_ak_appointment_paid', 'DoctorAKPortal\\Includes\\Revenue_Ledger', 'post_for_appointment' );
		$this->loader->add_action( 'doctor_ak_appointment_refund_processed', 'DoctorAKPortal\\Includes\\Revenue_Ledger', 'reverse_for_appointment' );

		// Any extra charges a doctor added during an encounter (on top of
		// the appointment's own charge) also need to land in billing —
		// posted the moment the encounter is closed. See
		// Encounters::close() and Revenue_Ledger::post_for_encounter_extra().
		$this->loader->add_action( 'doctor_ak_encounter_closed', 'DoctorAKPortal\\Includes\\Revenue_Ledger', 'post_for_encounter_extra', 10, 2 );

		$settlement_handler = new Settlement_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_create_settlement', $settlement_handler, 'handle_create' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_settlement_mark_paid', $settlement_handler, 'handle_mark_paid' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_settlement_mark_received', $settlement_handler, 'handle_mark_received' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_get_doctor_clinic_details', $settlement_handler, 'handle_get_doctor_clinic_details' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_statement_download', $settlement_handler, 'handle_download_statement' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_video_recalc_preview', $settlement_handler, 'handle_video_recalc_preview' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_video_recalc_apply', $settlement_handler, 'handle_video_recalc_apply' );

		// Billing → Labs: lab settlements, a lab's bookings, its statement PDF,
		// and adding bookings paid before labs were connected to Billing.
		$lab_billing_handler = new \DoctorAKPortal\Frontend\Lab_Billing_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_settlement_create', $lab_billing_handler, 'handle_create' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_settlement_mark_paid', $lab_billing_handler, 'handle_mark_paid' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_settlement_mark_received', $lab_billing_handler, 'handle_mark_received' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_billing_details', $lab_billing_handler, 'handle_details' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_ledger_backfill', $lab_billing_handler, 'handle_backfill' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_lab_statement_download', $lab_billing_handler, 'handle_download_statement' );

		$admin_dashboard = new Admin_Dashboard( new Template_Loader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $admin_dashboard, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointments_filter', $admin_dashboard, 'handle_filter_appointments' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_encounters_filter', $admin_dashboard, 'handle_filter_encounters' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointments_chart', $admin_dashboard, 'handle_appointments_chart' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_users_filter', $admin_dashboard, 'handle_filter_users' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_dashboard_search', $admin_dashboard, 'handle_search' );

		$admin_user_handler = new Admin_User_Handler( new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_save_user', $admin_user_handler, 'handle_save_user' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_delete_user', $admin_user_handler, 'handle_delete_user' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_restore_user', $admin_user_handler, 'handle_restore_user' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_toggle_status', $admin_user_handler, 'handle_toggle_status' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_toggle_discharge', $admin_user_handler, 'handle_toggle_discharge' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_upload_profile_picture', $admin_user_handler, 'handle_upload_profile_picture' );

		$doctor_requests_handler = new Doctor_Requests_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_approve_doctor', $doctor_requests_handler, 'handle_approve' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_reject_doctor', $doctor_requests_handler, 'handle_reject' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_verify_pmdc', $doctor_requests_handler, 'handle_verify_pmdc' );

		$service_handler = new Service_Handler( new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $service_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_service_save', $service_handler, 'handle_save_service' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_service_delete', $service_handler, 'handle_delete_service' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_save', $service_handler, 'handle_admin_save_service' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_delete', $service_handler, 'handle_admin_delete_service' );

		$service_category_handler = new Service_Category_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_category_save', $service_category_handler, 'handle_admin_save' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_service_category_delete', $service_category_handler, 'handle_admin_delete' );

		$clinic_location_handler = new Clinic_Location_Handler( new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_location_save', $clinic_location_handler, 'handle_admin_save' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_location_delete', $clinic_location_handler, 'handle_admin_delete' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_location_merge', $clinic_location_handler, 'handle_admin_merge' );

		$video_pricing_handler = new Video_Pricing_Handler();
		$this->loader->add_action( 'wp_enqueue_scripts', $video_pricing_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_video_pricing_save', $video_pricing_handler, 'handle_save_price' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_video_pricing_save', $video_pricing_handler, 'handle_admin_save_price' );

		$appointment_handler = new Appointment_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_save', $appointment_handler, 'handle_admin_save_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_reschedule', $appointment_handler, 'handle_admin_reschedule_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_delete', $appointment_handler, 'handle_admin_delete_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_cancel', $appointment_handler, 'handle_admin_cancel_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_encounter_note_save', $appointment_handler, 'handle_admin_save_encounter_note' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_print', $appointment_handler, 'handle_print' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_invoice_download', $appointment_handler, 'handle_download_invoice' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_process_refund', $appointment_handler, 'handle_admin_process_refund' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_mark_paid', $appointment_handler, 'handle_mark_paid' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_pay_now', $appointment_handler, 'handle_pay_now' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_appointment_send_reminder', $appointment_handler, 'handle_send_reminder' );

		$patient_appointment_handler = new Patient_Appointment_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_cancel_appointment', $patient_appointment_handler, 'handle_cancel_appointment' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_pay_now', $patient_appointment_handler, 'handle_pay_now' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_reschedule_appointment', $patient_appointment_handler, 'handle_reschedule' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_request_refund', $patient_appointment_handler, 'handle_request_refund' );

		$doctor_appointment_handler = new Doctor_Appointment_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_mark_completed', $doctor_appointment_handler, 'handle_mark_completed' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_mark_paid', $doctor_appointment_handler, 'handle_mark_paid' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_pay_now', $doctor_appointment_handler, 'handle_pay_now' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_reschedule_appointment', $doctor_appointment_handler, 'handle_reschedule' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_cancel_appointment', $doctor_appointment_handler, 'handle_cancel_appointment' );

		$encounter_handler = new Encounter_Handler( new Encounter_Report_Uploader() );
		$this->loader->add_action( 'wp_ajax_doctor_ak_check_in', $encounter_handler, 'handle_check_in' );
		// "No-show" on the Appointments lists (the CRM marks it through Crm_Handler).
		$this->loader->add_action( 'wp_ajax_' . Appointment_Outcome::AJAX_ACTION, 'DoctorAKPortal\\Includes\\Appointment_Outcome', 'handle_ajax' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_create_encounter', $encounter_handler, 'handle_create_encounter' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_close_encounter', $encounter_handler, 'handle_close_encounter' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_get_encounter', $encounter_handler, 'handle_get_encounter' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_add_encounter_problem', $encounter_handler, 'handle_add_problem' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter_problem', $encounter_handler, 'handle_delete_problem' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_add_encounter_prescription', $encounter_handler, 'handle_add_prescription' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter_prescription', $encounter_handler, 'handle_delete_prescription' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_add_encounter_lab_test', $encounter_handler, 'handle_add_lab_test' );

		// Lab tests: the patient books what the doctor suggested (logged in only).
		$patient_lab_handler = new \DoctorAKPortal\Frontend\Patient_Lab_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_lab_book', $patient_lab_handler, 'handle_book' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_lab_cancel', $patient_lab_handler, 'handle_cancel' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_patient_lab_review', $patient_lab_handler, 'handle_review' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter_lab_test', $encounter_handler, 'handle_delete_lab_test' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_set_encounter_lab_test_lab', $encounter_handler, 'handle_set_lab_test_lab' );

		// Lab tests a doctor suggested: the patient is told once, with
		// everything, when the visit is closed.
		$this->loader->add_action( 'doctor_ak_encounter_closed', 'DoctorAKPortal\Includes\Lab_Group_Bookings', 'on_encounter_closed', 10, 1 );
		$this->loader->add_action( 'wp_ajax_doctor_ak_add_encounter_bill_item', $encounter_handler, 'handle_add_bill_item' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter_bill_item', $encounter_handler, 'handle_delete_bill_item' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_upload_encounter_report', $encounter_handler, 'handle_upload_report' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter_report', $encounter_handler, 'handle_delete_report' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_delete_encounter', $encounter_handler, 'handle_delete_encounter' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_prescription_pdf_download', $encounter_handler, 'handle_download_prescription_pdf' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_encounter_bill_pdf_download', $encounter_handler, 'handle_download_bill_pdf' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_medical_history_pdf_download', $encounter_handler, 'handle_download_medical_history_pdf' );

		// Reports shared with an appointment before the consultation
		// (patient, doctor and staff dashboards). Logged-in users only.
		$appointment_reports_handler = new Appointment_Reports_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_appointment_reports_list', $appointment_reports_handler, 'handle_list' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_appointment_reports_upload', $appointment_reports_handler, 'handle_upload' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_appointment_reports_delete', $appointment_reports_handler, 'handle_delete' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_appointment_report_view', $appointment_reports_handler, 'handle_view' );

		$role_permissions_handler = new Role_Permissions_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_role_permissions_save', $role_permissions_handler, 'handle_save' );

		$locations_handler = new Locations_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_locations_save', $locations_handler, 'handle_save' );
		// Country → City dropdowns: every country, each one's cities on demand.
		$this->loader->add_action( 'wp_ajax_doctor_ak_location_cities', $locations_handler, 'handle_cities' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_location_cities', $locations_handler, 'handle_cities' );
		$this->loader->add_action( 'wp_enqueue_scripts', $locations_handler, 'localize_dropdown_script', 999 );
		$this->loader->add_action( 'admin_enqueue_scripts', $locations_handler, 'localize_dropdown_script', 999 );
		$this->loader->add_action( 'wp_print_footer_scripts', $locations_handler, 'localize_dropdown_script', 1 );

		$clinic_branding_handler = new Clinic_Branding_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_branding_save', $clinic_branding_handler, 'handle_save' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_clinic_branding_upload_logo', $clinic_branding_handler, 'handle_upload_logo' );

		$home_videos_handler = new Home_Videos_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_home_video_upload', $home_videos_handler, 'handle_upload_video' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_home_video_poster_upload', $home_videos_handler, 'handle_upload_poster' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_home_videos_save', $home_videos_handler, 'handle_save' );

		// Public Videos page — every video staff manage from the dashboard's
		// Videos section (the home page shows the first few).
		$videos_gallery = new Videos_Gallery( new Template_Loader() );
		$this->loader->add_action( 'init', $videos_gallery, 'register' );
		$this->loader->add_action( 'wp_enqueue_scripts', $videos_gallery, 'enqueue_assets' );

		// Public "Find a doctor by symptoms" page (patients see it only once
		// reviewed mappings and the approved notice are in place and it's
		// switched on — see Symptom_Mappings) and the "Symptom mappings"
		// screen's endpoint (logged-in staff only; no nopriv action).
		// Public "Book a lab test" page ([lab_tests]) and its test / lab / category views.
		$lab_tests_page = new \DoctorAKPortal\Frontend\Lab_Tests_Page( new Template_Loader() );
		$this->loader->add_action( 'init', $lab_tests_page, 'register' );
		$this->loader->add_action( 'wp_enqueue_scripts', $lab_tests_page, 'enqueue_assets' );
		$this->loader->add_filter( 'query_vars', $lab_tests_page, 'add_query_var' );
		$this->loader->add_action( 'init', $lab_tests_page, 'maybe_flush_rules', 100 );
		$this->loader->add_filter( 'wpseo_canonical', $lab_tests_page, 'filter_canonical', 99 );
		$this->loader->add_filter( 'wpseo_opengraph_url', $lab_tests_page, 'filter_canonical', 99 );
		foreach ( array( 'pre_get_document_title', 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title' ) as $lab_title_hook ) {
			$this->loader->add_filter( $lab_title_hook, $lab_tests_page, 'filter_title', 99 );
		}
		foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $lab_desc_hook ) {
			$this->loader->add_filter( $lab_desc_hook, $lab_tests_page, 'filter_description', 99 );
		}

		// Lab-test cart and checkout: the cart is a cookie of IDs (kept on the
		// account too, and carried through logging in); checkout and the
		// booking confirmation are private, uncached, unindexed views of the
		// same page. The mini cart's summary is read-only, so guests get it too.
		$lab_checkout = new \DoctorAKPortal\Frontend\Lab_Checkout();
		$this->loader->add_action( 'template_redirect', $lab_checkout, 'handle_request', 5 );
		$this->loader->add_filter( 'wp_robots', $lab_checkout, 'filter_robots', 99 );
		$this->loader->add_filter( 'wpseo_robots', $lab_checkout, 'filter_yoast_robots', 99 );
		$this->loader->add_action( 'wp_ajax_doctor_ak_lab_cart', $lab_checkout, 'ajax_summary' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_lab_cart', $lab_checkout, 'ajax_summary' );
		$this->loader->add_action( 'wp_login', 'DoctorAKPortal\Includes\Lab_Cart', 'on_login', 10, 2 );
		$this->loader->add_action( 'wp_logout', 'DoctorAKPortal\Includes\Lab_Cart', 'on_logout' );
		$this->loader->add_action( 'init', 'DoctorAKPortal\Includes\Lab_Cart', 'sync_account', 20 );

		// Lab tests: online payment (Pay now / Pay later) through the Swich
		// gateway. The gateway's server-to-server callback comes in through
		// the shared doctor_ak_swich_callback (Swich_Payment routes "DAKL…"
		// transactions to Lab_Payments); the return page is open to anyone.
		$this->loader->add_action( 'wp_ajax_doctor_ak_lab_pay', 'DoctorAKPortal\Includes\Lab_Payments', 'ajax_start' );
		// A lab booking's printable slip (PDF): the patient, Lab Tests staff, the lab's own staff.
		$this->loader->add_action( 'wp_ajax_' . \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::AJAX_ACTION, 'DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf', 'handle_print' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_lab_pay_return', 'DoctorAKPortal\Includes\Lab_Payments', 'handle_return' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_lab_pay_return', 'DoctorAKPortal\Includes\Lab_Payments', 'handle_return' );

		// Billing's lab ledger: a row when a lab booking is paid (cash, desk
		// or online), reversed when it's refunded. See Lab_Ledger.
		$this->loader->add_action( 'doctor_ak_lab_order_paid', 'DoctorAKPortal\Includes\Lab_Ledger', 'on_paid', 10, 1 );
		$this->loader->add_action( 'doctor_ak_lab_order_refunded', 'DoctorAKPortal\Includes\Lab_Ledger', 'on_refunded', 10, 1 );

		$symptom_checker = new Symptom_Checker( new Template_Loader() );
		$this->loader->add_action( 'init', $symptom_checker, 'register' );
		$this->loader->add_action( 'wp_enqueue_scripts', $symptom_checker, 'enqueue_assets' );

		$symptom_mappings_handler = new Symptom_Mappings_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_symptom_mappings', $symptom_mappings_handler, 'handle' );

		// CRM: one endpoint (logged-in staff and doctors only; no nopriv),
		// and people kept in step with bookings, visits, accounts and
		// service requests as they happen. Runs after the email/ledger
		// hooks so nothing it does can hold those up.
		$crm_handler = new Crm_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_crm', $crm_handler, 'handle' );

		foreach ( array( 'created', 'paid', 'completed', 'cancelled', 'rescheduled', 'checked_in', 'refund_requested', 'refund_processed' ) as $crm_event ) {
			$this->loader->add_action( 'doctor_ak_appointment_' . $crm_event, 'DoctorAKPortal\Includes\Crm', 'on_appointment', 50 );
		}

		$this->loader->add_action( 'doctor_ak_patient_added', 'DoctorAKPortal\Includes\Crm', 'on_patient_added', 50 );
		$this->loader->add_action( 'doctor_ak_service_request_created', 'DoctorAKPortal\Includes\Crm', 'on_service_request', 50 );
		$this->loader->add_action( 'doctor_ak_encounter_checked_in', 'DoctorAKPortal\Includes\Crm', 'on_encounter', 50 );

		// CRM email: group emails are sent in the background by a WP-Cron
		// event, every email the plugin sends shows in the recipient's CRM
		// history, and the public unsubscribe link (no login needed).
		$this->loader->add_action( Crm_Email::QUEUE_HOOK, 'DoctorAKPortal\Includes\Crm_Email', 'run_queue' );
		$this->loader->add_action( 'doctor_ak_email_sent', 'DoctorAKPortal\Includes\Crm_Email', 'on_email_sent', 10, 3 );
		$this->loader->add_action( 'init', 'DoctorAKPortal\Includes\Crm_Email', 'handle_unsubscribe', 20 );

		// Reviews show in the patient's CRM history; a low one gets a call-back task.
		$this->loader->add_action( 'doctor_ak_review_saved', 'DoctorAKPortal\Includes\Crm', 'on_review_saved', 50, 5 );

		$home_testimonials_handler = new Home_Testimonials_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_home_testimonials_save', $home_testimonials_handler, 'handle_save' );

		$google_reviews_handler = new Google_Reviews_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_admin_google_reviews_save', $google_reviews_handler, 'handle_save' );

		$doctor_patient_handler = new Doctor_Patient_Handler();
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_add_patient', $doctor_patient_handler, 'handle_add_patient' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_doctor_edit_patient', $doctor_patient_handler, 'handle_edit_patient' );

		// Reuses the existing hourly reminder cron (Notifications::CRON_HOOK)
		// rather than scheduling a second event just for this.
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\\Includes\\Appointments', 'auto_complete_past_appointments' );
		// Then the CRM stages that depend on the clock (new leads past their
		// days, bookings whose time has passed).
		$this->loader->add_action( Notifications::CRON_HOOK, 'DoctorAKPortal\\Includes\\Crm', 'refresh_due' );
		// Days a signed-in patient opens the portal (high-priority KPI).
		$this->loader->add_action( 'template_redirect', 'DoctorAKPortal\\Includes\\Crm', 'note_portal_visit', 99 );

		$shortcodes = new Shortcodes( $doctor_dashboard, $patient_dashboard, $profile_handler, $doctors_directory, $doctor_profile_view, $admin_dashboard, $booking_page, $featured_doctors, $services_directory, $service_profile_view, $home_page, $blogs_directory, $blog_single, $clinics_directory, $clinic_profile_view );
		$this->loader->add_action( 'init', $shortcodes, 'register' );

		$specialization_requests = new Specialization_Request();
		$this->loader->add_action( 'init', $specialization_requests, 'register_post_type' );

		$registration_handler = new Registration_Handler( new Authentication(), new Profile_Picture_Uploader() );
		$this->loader->add_action( 'wp_enqueue_scripts', $registration_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_register', $registration_handler, 'handle_register' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_register', $registration_handler, 'handle_register' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_upload_profile_picture', $registration_handler, 'handle_profile_picture_upload' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_upload_profile_picture', $registration_handler, 'handle_profile_picture_upload' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_specialization_request', $registration_handler, 'handle_specialization_request' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_specialization_request', $registration_handler, 'handle_specialization_request' );

		$login_handler = new Login_Handler( new Authentication() );
		$this->loader->add_action( 'wp_enqueue_scripts', $login_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_login', $login_handler, 'handle_login' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_login', $login_handler, 'handle_login' );
		// "Log in with a WhatsApp code" (patients with a verified number).
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_whatsapp_login_send', $login_handler, 'handle_whatsapp_send' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_whatsapp_login_check', $login_handler, 'handle_whatsapp_login' );

		$forgot_password_handler = new Forgot_Password_Handler();
		$this->loader->add_action( 'wp_enqueue_scripts', $forgot_password_handler, 'enqueue_assets' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_request_password_reset', $forgot_password_handler, 'handle_request_reset' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_request_password_reset', $forgot_password_handler, 'handle_request_reset' );
		$this->loader->add_action( 'wp_ajax_doctor_ak_reset_password', $forgot_password_handler, 'handle_reset_password' );
		$this->loader->add_action( 'wp_ajax_nopriv_doctor_ak_reset_password', $forgot_password_handler, 'handle_reset_password' );

		$this->loader->add_action( 'save_post', 'DoctorAKPortal\\Includes\\Page_Finder', 'flush_cache' );

		$this->define_seo_page_hooks();
	}

	/**
	 * Automatic SEO pages — one WordPress post per doctor (/doctor/…),
	 * service (/service/…) and clinic (/clinic/…), kept in sync with the
	 * plugin's data. See Seo_Pages and its subclasses.
	 *
	 * @return void
	 */
	private function define_seo_page_hooks() {
		foreach ( Seo_Pages::classes() as $pages ) {
			$this->loader->add_action( 'init', $pages, 'register_post_type' );
			$this->loader->add_action( 'init', $pages, 'maybe_upgrade', 99 );
			$this->loader->add_action( $pages::cron_hook(), $pages, 'sync_all' );

			// Doctors first: when a doctor's page appears or goes, they queue the
			// service and clinic re-syncs that run just after.
			$this->loader->add_action( 'shutdown', $pages, 'process_queue', Doctor_Pages::class === $pages ? 0 : 5 );

			// Front end: show the normal profile on these URLs; redirect old links.
			$this->loader->add_action( 'wp', $pages, 'setup_request', 1 );
			$this->loader->add_filter( 'the_content', $pages, 'render_content', 9999 );
			$this->loader->add_action( 'template_redirect', $pages, 'redirect_old_links', 5 );
			$this->loader->add_action( 'template_redirect', $pages, 'redirect_missing', 11 );

			// Yoast SEO.
			$this->loader->add_action( 'wpseo_register_extra_replacements', $pages, 'register_yoast_variables' );
			$this->loader->add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', $pages, 'exclude_base_page_from_sitemap' );
			$this->loader->add_filter( 'wpseo_robots', $pages, 'noindex_base_page' );

			// wp-admin: explanation on the edit screen and the "Sync now" button.
			$this->loader->add_action( 'edit_form_after_title', $pages, 'edit_screen_notice' );
			$this->loader->add_filter( 'views_edit-' . $pages::POST_TYPE, $pages, 'list_sync_button' );
			$this->loader->add_action( 'admin_post_' . $pages::sync_action(), $pages, 'handle_sync_now' );
			$this->loader->add_action( 'admin_notices', $pages, 'sync_notice' );
		}

		// Shared by all three types: no author, no manual delete.
		$this->loader->add_filter( 'wp_insert_post_data', 'DoctorAKPortal\\Includes\\Seo_Pages', 'no_author' );
		$this->loader->add_filter( 'map_meta_cap', 'DoctorAKPortal\\Includes\\Seo_Pages', 'prevent_delete', 10, 4 );

		// Doctor pages follow the doctor's own data.
		$doctors = 'DoctorAKPortal\\Includes\\Doctor_Pages';
		$this->loader->add_action( 'added_user_meta', $doctors, 'on_user_meta_change', 10, 3 );
		$this->loader->add_action( 'updated_user_meta', $doctors, 'on_user_meta_change', 10, 3 );
		$this->loader->add_action( 'deleted_user_meta', $doctors, 'on_user_meta_change', 10, 3 );
		$this->loader->add_action( 'profile_update', $doctors, 'queue' );
		$this->loader->add_action( 'set_user_role', $doctors, 'queue' );
		$this->loader->add_action( 'delete_user', $doctors, 'on_delete_user' );

		// Merged duplicate clinics: old clinic URLs lead to the kept clinic.
		$this->loader->add_action( 'doctor_ak_clinic_locations_merged', 'DoctorAKPortal\\Includes\\Clinic_Pages', 'on_merge', 10, 2 );
	}

	/**
	 * Runs the loader to execute all registered hooks with WordPress.
	 *
	 * @return void
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * Gets the plugin name/text domain identifier.
	 *
	 * @return string
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Gets the loader instance.
	 *
	 * @return Loader
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Gets the current plugin version.
	 *
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}
}

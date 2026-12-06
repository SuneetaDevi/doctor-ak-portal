<?php
/**
 * Serves every page this plugin owns — the three dashboards
 * (Admin/Receptionist, Doctor, Patient) and the public-facing pages (Home,
 * Doctors/Services directories, doctor/service profile, booking, login/
 * register/forgot-password, profile) — inside a bare page template: no
 * active theme header.php/footer.php. Without this, the theme's own nav
 * (often pointing at nothing, since the site owner never built real pages
 * for it) would render alongside/on top of this plugin's own header,
 * producing a second, non-functional "navbar" on every page but the ones
 * this filter already covered.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Roles;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Layout
 */
class Dashboard_Layout {

	/**
	 * The three dashboard shortcode tags, in the order dashboard_shortcode_on_page()
	 * checks them.
	 *
	 * @var array
	 */
	const DASHBOARD_SHORTCODES = array( 'admin_dashboard', 'doctor_dashboard', 'patient_dashboard', 'lab_portal' );

	/**
	 * Every public-facing (non-dashboard) shortcode this plugin owns a whole
	 * page for. Deliberately excludes 'featured_doctors' — that one is meant
	 * to be embedded inside an otherwise normal theme page, not to occupy a
	 * whole page of its own.
	 *
	 * @var array
	 */
	const PUBLIC_SHORTCODES = array(
		'dak_home',
		'doctors_directory',
		'doctor_profile_view',
		'services_directory',
		'service_profile_view',
		'blogs_directory',
		'blog_single',
		'videos_gallery',
		'symptom_checker',
		'clinics_directory',
		'clinic_profile_view',
		'book_appointment',
		'lab_tests',
		'doctor_register',
		'doctor_login',
		'doctor_forgot_password',
		'doctor_profile',
	);

	/**
	 * Swaps in a header/footer-free template for any page containing the
	 * admin, doctor, or patient dashboard shortcode. wp_head()/wp_footer()
	 * still fire (see templates/dashboard/dashboard-canvas.php), so enqueued
	 * assets, the admin bar, and other plugins keep working — only the
	 * active theme's own header.php/footer.php markup is skipped.
	 *
	 * Also where two "wrong page" cases get sent to the right place with a
	 * real redirect instead of an in-page "access denied" state — a
	 * logged-out visitor straight to the login page, and a logged-in user
	 * with a recognized role who lands on a dashboard that isn't theirs
	 * (e.g. a Receptionist opening the Patient dashboard URL directly, or
	 * a bookmarked/typed link) straight to their own. This filter runs
	 * early enough (before any theme output) that a real redirect is still
	 * possible, unlike each dashboard controller's own render(), which by
	 * the time it runs is just generating shortcode content mid-page.
	 *
	 * @param string $template Template path WordPress was about to load.
	 * @return string
	 */
	public function template_include( $template ) {
		$shortcode = $this->dashboard_shortcode_on_page();

		if ( '' !== $shortcode ) {
			if ( ! is_user_logged_in() ) {
				$this->redirect( Page_Finder::url_for_shortcode( 'doctor_login' ) );
			} else {
				$this->maybe_redirect_to_own_dashboard( $shortcode );
			}

			return DOCTOR_AK_PORTAL_PATH . 'templates/dashboard/dashboard-canvas.php';
		}

		if ( $this->public_shortcode_on_page() ) {
			return DOCTOR_AK_PORTAL_PATH . 'templates/dashboard/dashboard-canvas.php';
		}

		return $template;
	}

	/**
	 * If a logged-in user with a recognized role (Administrator/
	 * Receptionist/Doctor/Patient) is on a dashboard page that isn't
	 * theirs, redirects them to the one that is. Left alone (falls through
	 * to that dashboard's own "access denied" state) when the visitor
	 * holds none of those roles — there's no "their own dashboard" to send
	 * them to.
	 *
	 * @param string $current_shortcode Shortcode tag on the current page, see dashboard_shortcode_on_page().
	 * @return void
	 */
	private function maybe_redirect_to_own_dashboard( $current_shortcode ) {
		$own_shortcode = self::dashboard_shortcode_for_user( wp_get_current_user() );

		if ( '' === $own_shortcode || $own_shortcode === $current_shortcode ) {
			return;
		}

		$this->redirect( Page_Finder::url_for_shortcode( $own_shortcode ) );
	}

	/**
	 * Redirects to the given URL and stops the request — a no-op (falling
	 * through to whichever "access denied" state the caller would
	 * otherwise show) if the URL couldn't be resolved, e.g. the target
	 * page doesn't exist yet.
	 *
	 * @param string $url Destination URL, or '' to do nothing.
	 * @return void
	 */
	private function redirect( $url ) {
		if ( '' === $url ) {
			return;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Resolves which dashboard shortcode a given user actually belongs on,
	 * by role — Administrators and Receptionists share the admin
	 * dashboard (see Admin_Dashboard::RECEPTIONIST_ALLOWED_SECTIONS),
	 * Doctors and Patients each have their own. Empty string if the user
	 * holds none of the four recognized roles.
	 *
	 * @param \WP_User $user
	 * @return string
	 */
	public static function dashboard_shortcode_for_user( \WP_User $user ) {
		if ( user_can( $user, 'manage_options' ) || in_array( Roles::RECEPTIONIST_ROLE, (array) $user->roles, true ) ) {
			return 'admin_dashboard';
		}

		if ( in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ) {
			return 'doctor_dashboard';
		}

		if ( in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			return 'patient_dashboard';
		}

		// Partner labs' staff: their own portal.
		if ( in_array( Roles::LAB_ROLE, (array) $user->roles, true ) ) {
			return 'lab_portal';
		}

		return '';
	}

	/**
	 * Checks whether the current request is for a page containing any of
	 * the three dashboard shortcodes, returning whichever one it found.
	 *
	 * @return string Shortcode tag, or '' if the page has none of them.
	 */
	private function dashboard_shortcode_on_page() {
		global $post;

		if ( ! ( $post instanceof \WP_Post ) ) {
			return '';
		}

		foreach ( self::DASHBOARD_SHORTCODES as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return $shortcode;
			}
		}

		return '';
	}

	/**
	 * Loads the shared dashboard design system (tokens, shell, lists,
	 * filters, forms, dialogs — see assets/css/doctor-ak-dashboard-ui.css)
	 * and its small behaviour layer on any of the three dashboard pages.
	 * Hooked late (priority 100) so it lands after every per-dashboard
	 * stylesheet each controller enqueues for itself, which is what lets it
	 * act as the single source of truth for the shared look without
	 * touching those controllers' own enqueue order.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( '' === $this->dashboard_shortcode_on_page() ) {
			return;
		}

		wp_enqueue_style(
			'doctor-ak-portal-dashboard-ui',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-dashboard-ui.css',
			array(),
			Assets::version( 'assets/css/doctor-ak-dashboard-ui.css' )
		);

		wp_enqueue_script(
			'doctor-ak-portal-dashboard-ui',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-dashboard-ui.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-dashboard-ui.js' ),
			true
		);
	}

	/**
	 * Where the dashboard sidebar's "Help & support" entry points — the
	 * site's Contact page at the common 'contact'/'contact-us' slugs (no
	 * dedicated shortcode exists for it), falling back to the home page
	 * rather than a dead link. Shared by all three dashboards (see
	 * templates/dashboard/partials/sidebar-footer.php).
	 *
	 * @return string
	 */
	public static function support_url() {
		foreach ( array( 'contact', 'contact-us' ) as $slug ) {
			$page = get_page_by_path( $slug );

			if ( $page instanceof \WP_Post ) {
				return get_permalink( $page );
			}
		}

		return home_url( '/' );
	}

	/**
	 * Checks whether the current request is for a page containing any of
	 * this plugin's public-facing shortcodes (see PUBLIC_SHORTCODES).
	 *
	 * @return bool
	 */
	private function public_shortcode_on_page() {
		global $post;

		// A doctor/service/clinic SEO page shows that item's normal profile.
		if ( null !== \DoctorAKPortal\Includes\Seo_Pages::current_class() ) {
			return true;
		}

		if ( ! ( $post instanceof \WP_Post ) ) {
			return false;
		}

		foreach ( self::PUBLIC_SHORTCODES as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return true;
			}
		}

		return false;
	}
}

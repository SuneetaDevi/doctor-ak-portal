<?php
/**
 * The lab portal ([lab_portal]) — a partner lab's own dashboard.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Encounter_Report_Uploader;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Change_Requests;
use DoctorAKPortal\Includes\Lab_Hours;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Reviews;
use DoctorAKPortal\Includes\Lab_Staff;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Portal
 *
 * For lab staff (Roles::LAB_ROLE), and only about their own lab (Lab_Staff):
 *
 * - Bookings: the lab's bookings by status — who, phone, tests, when,
 *   lab visit or home address, notes from the patient; mark the sample
 *   collected, record payment, upload results (the patient and doctor are
 *   told). Never the doctors' clinical notes.
 * - Lab details & prices: their details, hours, home collection and price
 *   list — changes are sent for an administrator's approval
 *   (Lab_Change_Requests); nothing changes on the website until then.
 * - Reviews: what patients said.
 * - Payouts: completed bookings by month — total, the platform's share,
 *   the lab's share.
 * - Notifications.
 *
 * Every action is a normal form post (admin-post.php) checked for a nonce,
 * the lab staff role and that the booking belongs to their lab.
 */
class Lab_Portal {

	const SHORTCODE_TAG   = 'lab_portal';
	const NONCE_ACTION    = 'doctor_ak_lab_portal';
	const ORDER_ACTION    = 'doctor_ak_lab_portal_order';
	const UPLOAD_ACTION   = 'doctor_ak_lab_portal_upload';
	const CHANGES_ACTION  = 'doctor_ak_lab_portal_changes';
	const PER_PAGE        = 20;

	/**
	 * Template loader.
	 *
	 * @var Template_Loader
	 */
	private $template_loader;

	/**
	 * Constructor.
	 *
	 * @param Template_Loader $template_loader Template loader.
	 */
	public function __construct( Template_Loader $template_loader ) {
		$this->template_loader = $template_loader;
	}

	/**
	 * Registers the shortcode. Hooked to 'init'.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );
	}

	/**
	 * The portal's URL (with a tab).
	 *
	 * @param string $tab  Tab slug ('' for the default).
	 * @param array  $args More query args.
	 * @return string
	 */
	public static function url( $tab = '', array $args = array() ) {
		$base = Page_Finder::url_for_shortcode( self::SHORTCODE_TAG );

		if ( '' === $base ) {
			return '';
		}

		return add_query_arg( array_filter( array_merge( array( 'tab' => $tab ), $args ), 'strlen' ), $base );
	}

	/**
	 * Whether this page has the portal.
	 *
	 * @return bool
	 */
	private static function is_portal_page() {
		global $post;

		return $post instanceof \WP_Post && has_shortcode( $post->post_content, self::SHORTCODE_TAG );
	}

	/**
	 * Assets on the portal page.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! self::is_portal_page() ) {
			return;
		}

		Assets::enqueue_ui_feedback();

		wp_enqueue_style( 'doctor-ak-portal-auth', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-auth.css', array(), Assets::version( 'assets/css/doctor-ak-auth.css' ) );
		wp_enqueue_style( 'doctor-ak-portal-dashboard', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-dashboard.css', array( 'doctor-ak-portal-auth' ), Assets::version( 'assets/css/doctor-ak-dashboard.css' ) );
		wp_enqueue_script( 'doctor-ak-portal-dashboard', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-dashboard.js', array(), Assets::version( 'assets/js/doctor-ak-dashboard.js' ), true );
		wp_enqueue_script( 'doctor-ak-portal-notifications', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-notifications.js', array(), Assets::version( 'assets/js/doctor-ak-notifications.js' ), true );
		// The lab's closed dates (Profile), picked from a calendar.
		wp_enqueue_script( 'doctor-ak-portal-date-list', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-date-list.js', array(), Assets::version( 'assets/js/doctor-ak-date-list.js' ), true );
		wp_localize_script(
			'doctor-ak-portal-notifications',
			'dakNotifications',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Notification_Handler::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Which tab is open.
	 *
	 * @return string
	 */
	private static function requested_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation.

		return in_array( $tab, array( 'bookings', 'profile', 'reviews', 'payouts', 'notifications' ), true ) ? $tab : 'bookings';
	}

	/**
	 * Renders the shortcode.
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

		if ( ! Lab_Staff::is_lab_staff( $user ) ) {
			return $this->template_loader->get_template(
				'dashboard/access-denied.php',
				array(
					'reason'        => 'wrong_role',
					'dashboard_url' => Page_Finder::url_for_shortcode( Dashboard_Layout::dashboard_shortcode_for_user( $user ) ),
				)
			);
		}

		$lab = Lab_Staff::lab_for_user( $user->ID );
		$tab = self::requested_tab();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notices after a redirect.
		$notice = isset( $_GET['lp_notice'] ) ? sanitize_key( wp_unslash( $_GET['lp_notice'] ) ) : '';
		$error  = isset( $_GET['lp_error'] ) ? sanitize_text_field( wp_unslash( $_GET['lp_error'] ) ) : '';
		// phpcs:enable

		$data = array(
			'user'                       => $user,
			'lab'                        => $lab,
			'active_tab'                 => $tab,
			'notice'                     => $notice,
			'error'                      => $error,
			'urls'                       => array(
				'bookings'      => self::url(),
				'profile'       => self::url( 'profile' ),
				'reviews'       => self::url( 'reviews' ),
				'payouts'       => self::url( 'payouts' ),
				'notifications' => self::url( 'notifications' ),
			),
			'post_url'                   => admin_url( 'admin-post.php' ),
			'nonce'                      => wp_create_nonce( self::NONCE_ACTION ),
			'actions'                    => array(
				'order'   => self::ORDER_ACTION,
				'upload'  => self::UPLOAD_ACTION,
				'changes' => self::CHANGES_ACTION,
			),
			'logout_url'                 => wp_logout_url( Page_Finder::url_for_shortcode( 'doctor_login' ) ),
			'unread_notifications_count' => Notification_Center::unread_count( $user->ID ),
			'counts'                     => $lab ? Lab_Orders::status_counts( $lab['id'] ) : array(),
			'tab_html'                   => $lab ? $this->tab_html( $tab, $lab, $user ) : '',
		);

		return $this->template_loader->get_template( 'dashboard/lab-portal.php', $data );
	}

	/**
	 * The open tab's content.
	 *
	 * @param string   $tab  Tab.
	 * @param array    $lab  The staff member's lab.
	 * @param \WP_User $user Staff member.
	 * @return string
	 */
	private function tab_html( $tab, array $lab, \WP_User $user ) {
		$common = array(
			'lab'      => $lab,
			'post_url' => admin_url( 'admin-post.php' ),
			'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
			'actions'  => array(
				'order'   => self::ORDER_ACTION,
				'upload'  => self::UPLOAD_ACTION,
				'changes' => self::CHANGES_ACTION,
			),
		);

		if ( 'notifications' === $tab ) {
			return $this->template_loader->get_template(
				'dashboard/partials/notifications-list.php',
				Notification_Center::list_view_data( $user->ID, false ) + array(
					'appointments_url'   => '',
					'filter_field_name'  => 'tab',
					'filter_field_value' => 'notifications',
				)
			);
		}

		if ( 'reviews' === $tab ) {
			$summary = Lab_Reviews::summaries( array( $lab['id'] ) );

			return $this->template_loader->get_template(
				'dashboard/partials/lab-portal-reviews.php',
				$common + array(
					'rating'  => isset( $summary[ $lab['id'] ] ) ? $summary[ $lab['id'] ] : null,
					'reviews' => Lab_Reviews::for_lab( $lab['id'], 100 ),
				)
			);
		}

		if ( 'payouts' === $tab ) {
			return $this->template_loader->get_template( 'dashboard/partials/lab-portal-payouts.php', $common + self::payouts( $lab['id'] ) );
		}

		if ( 'profile' === $tab ) {
			$pending = Lab_Change_Requests::pending_for_lab( $lab['id'] );
			$last    = Lab_Change_Requests::last_reviewed_for_lab( $lab['id'] );

			return $this->template_loader->get_template(
				'dashboard/partials/lab-portal-profile.php',
				$common + array(
					'pending'         => $pending,
					'pending_summary' => $pending ? Lab_Change_Requests::summary( $lab, $pending['payload'] ) : array(),
					'last_reviewed'   => $last && ( ! $pending || $last['id'] > $pending['id'] ) ? $last : null,
					'prices'          => Labs::price_rows_for_lab( $lab['id'] ),
					'tests'           => Lab_Tests::all( true ),
					'days'            => Labs::days(),
				)
			);
		}

		// Bookings.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : Lab_Orders::STATUS_BOOKED;
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
		$page   = isset( $_GET['lpage'] ) ? max( 1, absint( $_GET['lpage'] ) ) : 1;
		// phpcs:enable

		$status = in_array( $status, array( 'booked', 'collected', 'ready', 'cancelled', 'all' ), true ) ? $status : Lab_Orders::STATUS_BOOKED;
		$result = Lab_Orders::admin_query(
			array(
				'status'   => 'all' === $status ? '' : $status,
				'search'   => $search,
				'lab_id'   => $lab['id'],
				'page'     => $page,
				'per_page' => self::PER_PAGE,
			)
		);

		return $this->template_loader->get_template(
			'dashboard/partials/lab-portal-bookings.php',
			$common + array(
				'status' => $status,
				'search' => $search,
				'page'   => $page,
				'pages'  => max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) ),
				'counts' => Lab_Orders::status_counts( $lab['id'] ),
				'orders' => array_map( array( __CLASS__, 'order_view' ), array_filter( $result['rows'], function ( $order ) {
					// Doctor suggestions not booked yet aren't the lab's business.
					return Lab_Orders::STATUS_SUGGESTED !== $order['status'];
				} ) ),
				'url'    => self::url(),
			)
		);
	}

	/**
	 * What the lab sees of a booking: who and how to reach them, the tests,
	 * when and where, and the patient's own notes — not the doctor's notes.
	 *
	 * @param array $order Lab_Orders::find().
	 * @return array
	 */
	public static function order_view( array $order ) {
		$patient = get_userdata( $order['patient_id'] );
		$items   = array();

		foreach ( $order['items'] as $item ) {
			$items[] = array(
				'name'  => $item['test_name'],
				'price' => $item['price'],
				// The only note shown is "In <package>" — doctors' notes stay private.
				'note'  => '' !== $order['package_name'] && $item['note'] === $order['package_name'] ? $item['note'] : '',
			);
		}

		return array(
			'id'            => $order['id'],
			'ref'           => '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', $order['id'] ),
			'status'        => $order['status'],
			'status_label'  => $order['status_label'],
			'patient_name'  => $patient ? ( trim( $patient->first_name . ' ' . $patient->last_name ) ?: $patient->display_name ) : __( 'Patient', 'doctor-ak-portal' ),
			'phone'         => '' !== $order['phone'] ? $order['phone'] : ( $patient ? (string) get_user_meta( $patient->ID, 'doctor_ak_phone_number', true ) : '' ),
			'items'         => $items,
			'package_name'  => $order['package_name'],
			'package_price' => $order['package_price'],
			'when'          => trim( ( $order['preferred_date'] ? date_i18n( 'D, j M Y', strtotime( $order['preferred_date'] ) ) : '' ) . ( '' !== $order['time_window_label'] ? ' · ' . $order['time_window_label'] : '' ), ' ·' ),
			'collection'    => $order['collection'],
			'address'       => 'home' === $order['collection'] ? $order['address'] : '',
			'notes'         => $order['patient_notes'],
			'total'         => $order['total'],
			'home_fee'      => $order['home_fee'],
			'is_paid'       => $order['is_paid'],
			'paid_online'   => $order['is_paid'] && Lab_Orders::METHOD_ONLINE === $order['payment_method'],
			'slip_url'      => \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::has_slip( $order ) ? \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::url( $order['id'] ) : '',
			'report_url'    => $order['report_url'],
		);
	}

	/**
	 * Completed bookings (sample collected or results ready) for a month.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array { month 'Y-m', months: [ 'Y-m' => label ], rows, totals: { count, total, share, lab } }.
	 */
	private static function payouts( $lab_id ) {
		global $wpdb;

		$month = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : current_time( 'Y-m' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$month = preg_match( '/^\d{4}-\d{2}$/', $month ) ? $month : current_time( 'Y-m' );
		$from  = $month . '-01';
		$to    = gmdate( 'Y-m-t', strtotime( $from . ' 00:00:00 UTC' ) );

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT id FROM ' . Lab_Orders::table_name() . ' WHERE lab_id = %d AND status IN ( %s, %s ) AND preferred_date BETWEEN %s AND %s ORDER BY preferred_date ASC, id ASC LIMIT 1000', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				(int) $lab_id,
				Lab_Orders::STATUS_COLLECTED,
				Lab_Orders::STATUS_READY,
				$from,
				$to
			)
		);

		$rows   = array();
		// online_lab: paid online or at the clinic's desk — the clinic holds it
		// and owes the lab its share. cash_share: paid to the lab — the lab owes
		// the clinic the platform share. Same rule as Billing (Lab_Ledger::collected_by()).
		$totals = array( 'count' => 0, 'total' => 0.0, 'share' => 0.0, 'lab' => 0.0, 'unpaid' => 0, 'online_lab' => 0.0, 'cash_share' => 0.0 );

		foreach ( (array) $ids as $id ) {
			$order = Lab_Orders::find( (int) $id );

			if ( ! $order ) {
				continue;
			}

			$held = $order['is_paid'] && \DoctorAKPortal\Includes\Lab_Ledger::BY_PLATFORM === \DoctorAKPortal\Includes\Lab_Ledger::collected_by( $order );

			$rows[] = array(
				'ref'     => '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', $order['id'] ),
				'date'    => $order['preferred_date'] ? date_i18n( 'j M', strtotime( $order['preferred_date'] ) ) : '',
				'total'   => $order['total'],
				'share'   => $order['share_amount'],
				'lab'     => $order['lab_amount'],
				'is_paid' => $order['is_paid'],
				'online'  => $order['is_paid'] && Lab_Orders::METHOD_ONLINE === $order['payment_method'],
				// Paid to the clinic (online or at its desk), not to the lab.
				'held'    => $held,
			);

			++$totals['count'];
			$totals['total']  += $order['total'];
			$totals['share']  += $order['share_amount'];
			$totals['lab']    += $order['lab_amount'];
			$totals['unpaid'] += $order['is_paid'] ? 0 : 1;

			if ( $held ) {
				$totals['online_lab'] += $order['lab_amount'];
			} elseif ( $order['is_paid'] ) {
				$totals['cash_share'] += $order['share_amount'];
			}
		}

		$months = array();

		for ( $i = 0; $i < 12; $i++ ) {
			$time                              = strtotime( current_time( 'Y-m' ) . '-01 00:00:00 UTC -' . $i . ' months' );
			$months[ gmdate( 'Y-m', $time ) ] = date_i18n( 'F Y', $time );
		}

		return array(
			'month'  => $month,
			'months' => $months,
			'rows'   => $rows,
			'totals' => $totals,
		);
	}

	/* ---------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------- */

	/**
	 * Nonce + lab staff; returns their lab or stops.
	 *
	 * @return array The lab.
	 */
	private static function guard() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please go back and try again.', 'doctor-ak-portal' ) );
		}

		$lab = Lab_Staff::is_lab_staff() ? Lab_Staff::lab_for_user( get_current_user_id() ) : null;

		if ( ! $lab ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}

		return $lab;
	}

	/**
	 * A booking of this lab from the request, or stops.
	 *
	 * @param array $lab The staff member's lab.
	 * @return array Lab_Orders::find().
	 */
	private static function own_order( array $lab ) {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$order    = $order_id ? Lab_Orders::find( $order_id ) : null;

		if ( ! $order || (int) $order['lab_id'] !== (int) $lab['id'] ) {
			self::back( '', '', new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'That booking could not be found.', 'doctor-ak-portal' ) ) );
		}

		return $order;
	}

	/**
	 * Back to the portal.
	 *
	 * @param string         $tab    Tab.
	 * @param string         $notice Notice slug.
	 * @param \WP_Error|null $error  Error instead.
	 * @return void
	 */
	private static function back( $tab, $notice, $error = null ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$args = array(
			'status' => isset( $_POST['return_status'] ) ? sanitize_key( wp_unslash( $_POST['return_status'] ) ) : '',
			'search' => isset( $_POST['return_search'] ) ? sanitize_text_field( wp_unslash( $_POST['return_search'] ) ) : '',
		);
		// phpcs:enable

		if ( $error instanceof \WP_Error ) {
			$args['lp_error'] = $error->get_error_message();
		} else {
			$args['lp_notice'] = $notice;
		}

		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	/**
	 * POST: sample collected / payment recorded.
	 *
	 * @return void
	 */
	public static function handle_order_action() {
		$lab   = self::guard();
		$order = self::own_order( $lab );
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().

		if ( 'paid' === $do ) {
			Lab_Orders::mark_paid( $order['id'] );
			self::back( '', 'paid' );
		}

		if ( 'collected' === $do ) {
			$result = Lab_Orders::set_status( $order['id'], Lab_Orders::STATUS_COLLECTED );
			self::back( '', 'collected', is_wp_error( $result ) ? $result : null );
		}

		self::back( '', '' );
	}

	/**
	 * POST (multipart): attaches the results; the patient and doctor are told.
	 *
	 * @return void
	 */
	public static function handle_upload_results() {
		$lab   = self::guard();
		$order = self::own_order( $lab );

		if ( in_array( $order['status'], array( Lab_Orders::STATUS_SUGGESTED, Lab_Orders::STATUS_CANCELLED ), true ) ) {
			self::back( '', '', new \WP_Error( 'doctor_ak_lab_order_closed', __( 'Results can’t be added to this booking.', 'doctor-ak-portal' ) ) );
		}

		$file = isset( $_FILES['results'] ) && is_array( $_FILES['results'] ) ? $_FILES['results'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by the uploader.
		$id   = ( new Encounter_Report_Uploader() )->upload( $file, $order['patient_id'] );

		if ( is_wp_error( $id ) ) {
			self::back( '', '', $id );
		}

		$result = Lab_Orders::attach_results( $order['id'], $id, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			self::back( '', '', $result );
		}

		Notification_Center::notify_lab_event( Lab_Orders::find( $order['id'] ), 'ready' );

		self::back( '', 'uploaded' );
	}

	/**
	 * POST: proposes changes to the lab's details, hours and prices — for an
	 * administrator to approve.
	 *
	 * @return void
	 */
	public static function handle_submit_changes() {
		$lab     = self::guard();
		$payload = Lab_Change_Requests::payload_from_request( $lab, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified in guard(); validated by payload_from_request().

		if ( is_wp_error( $payload ) ) {
			self::back( 'profile', '', $payload );
		}

		$result = Lab_Change_Requests::submit( $lab['id'], get_current_user_id(), $payload );

		if ( is_wp_error( $result ) ) {
			self::back( 'profile', '', $result );
		}

		self::back( 'profile', 'changes_sent' );
	}
}

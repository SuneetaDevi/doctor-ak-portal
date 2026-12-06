<?php
/**
 * Dashboard → Labs: every partner lab with its contact details, hours and
 * activity; their lab-portal logins; and their staff's changes waiting for
 * approval.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Lab_Change_Requests;
use DoctorAKPortal\Includes\Lab_Hours;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Reviews;
use DoctorAKPortal\Includes\Lab_Staff;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Lab_Directory
 *
 * Anyone with the Labs section (admins, and receptionists unless switched
 * off) sees the directory. Lab logins (add, disable, remove) and approving
 * or rejecting a lab's changes are for administrators only.
 */
class Admin_Lab_Directory {

	const SECTION        = 'labs';
	const NONCE_ACTION   = 'doctor_ak_admin_lab_directory';
	const STAFF_ACTION   = 'doctor_ak_lab_staff';
	const REVIEW_ACTION  = 'doctor_ak_lab_change_review';

	/**
	 * Whether the current user may see the section.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return Admin_Dashboard::staff_can( self::SECTION );
	}

	/**
	 * Whether the current user may manage logins and approve changes.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The section's URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function section_url( array $args = array() ) {
		$base = Page_Finder::url_for_shortcode( 'admin_dashboard' );

		return $base ? add_query_arg( array_merge( array( 'section' => self::SECTION ), $args ), $base ) : '';
	}

	/**
	 * Sidebar badge: lab changes waiting for approval (admins only).
	 *
	 * @return int
	 */
	public static function badge_count() {
		return self::can_manage() ? Lab_Change_Requests::pending_count() : 0;
	}

	/**
	 * Renders the section.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function section_html( Template_Loader $loader ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notices and search.
		$notice = isset( $_GET['ld_notice'] ) ? sanitize_key( wp_unslash( $_GET['ld_notice'] ) ) : '';
		$error  = isset( $_GET['ld_error'] ) ? sanitize_text_field( wp_unslash( $_GET['ld_error'] ) ) : '';
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
		$open   = isset( $_GET['lab'] ) ? absint( $_GET['lab'] ) : 0;
		// phpcs:enable

		$manage   = self::can_manage();
		$reviews  = Lab_Reviews::summaries();
		$staff    = $manage ? Lab_Staff::counts() : array();
		$pending  = $manage ? Lab_Change_Requests::all_pending() : array();
		$labs     = array();
		$by_id    = array();

		foreach ( Labs::all() as $lab ) {
			$by_id[ $lab['id'] ] = $lab;

			if ( '' !== $search && false === mb_stripos( $lab['name'] . ' ' . $lab['city'] . ' ' . implode( ' ', $lab['areas'] ) . ' ' . $lab['phone'], $search ) ) {
				continue;
			}

			$counts = Lab_Orders::status_counts( $lab['id'] );

			$labs[] = array(
				'lab'          => $lab,
				'centres'      => Labs::centres_for_lab( $lab['id'] ),
				'visit_hours'  => Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::VISIT ) ),
				'home_hours'   => Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::HOME ) ),
				'tests'        => count( Labs::prices_for_lab( $lab['id'] ) ),
				'to_collect'   => $counts[ Lab_Orders::STATUS_BOOKED ],
				'bookings'     => $counts[ Lab_Orders::STATUS_BOOKED ] + $counts[ Lab_Orders::STATUS_COLLECTED ] + $counts[ Lab_Orders::STATUS_READY ],
				'rating'       => isset( $reviews[ $lab['id'] ] ) ? $reviews[ $lab['id'] ] : null,
				'staff_count'  => isset( $staff[ $lab['id'] ] ) ? $staff[ $lab['id'] ] : 0,
				'staff'        => $manage && $open === $lab['id'] ? Lab_Staff::for_lab( $lab['id'] ) : array(),
				'pending'      => $manage && null !== Lab_Change_Requests::pending_for_lab( $lab['id'] ),
				'edit_url'     => Admin_Labs::section_url( array( 'view' => 'lab', 'id' => $lab['id'] ) ),
				'bookings_url' => Admin_Labs::section_url( array( 'status' => 'all', 'lab' => $lab['id'] ) ),
				'page_url'     => \DoctorAKPortal\Includes\Lab_Pages::url( $lab['id'] ),
			);
		}

		$requests = array();

		foreach ( $pending as $request ) {
			$lab    = isset( $by_id[ $request['lab_id'] ] ) ? $by_id[ $request['lab_id'] ] : null;
			$sender = get_userdata( $request['user_id'] );

			$requests[] = array(
				'id'       => $request['id'],
				'lab_name' => $lab ? $lab['name'] : '',
				'sender'   => $sender ? ( trim( $sender->first_name . ' ' . $sender->last_name ) ?: $sender->display_name ) : '',
				'date'     => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $request['created_at'] ) ),
				'summary'  => Lab_Change_Requests::summary( $lab, $request['payload'] ),
			);
		}

		return $loader->get_template(
			'dashboard/partials/admin-lab-directory.php',
			array(
				'labs'        => $labs,
				'requests'    => $requests,
				'manage'      => $manage,
				'open'        => $open,
				'search'      => $search,
				'notice'      => $notice,
				'error'       => $error,
				'section_url' => self::section_url(),
				'post_url'    => admin_url( 'admin-post.php' ),
				'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
				'actions'     => array(
					'staff'  => self::STAFF_ACTION,
					'review' => self::REVIEW_ACTION,
				),
				'portal_url'  => Page_Finder::url_for_shortcode( Lab_Portal::SHORTCODE_TAG ),
				'add_lab_url' => Admin_Labs::section_url( array( 'view' => 'lab' ) ),
			)
		);
	}

	/**
	 * Nonce + administrator.
	 *
	 * @return void
	 */
	private static function guard() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please go back and try again.', 'doctor-ak-portal' ) );
		}

		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}
	}

	/**
	 * Back to the section.
	 *
	 * @param array          $args   Query args.
	 * @param string         $notice Notice slug.
	 * @param \WP_Error|null $error  Error instead.
	 * @return void
	 */
	private static function back( array $args, $notice, $error = null ) {
		if ( $error instanceof \WP_Error ) {
			$args['ld_error'] = $error->get_error_message();
		} else {
			$args['ld_notice'] = $notice;
		}

		wp_safe_redirect( self::section_url( $args ) . ( ! empty( $args['lab'] ) ? '#dak-lab-' . (int) $args['lab'] : '' ) );
		exit;
	}

	/**
	 * POST: add / disable / enable / remove a lab login.
	 *
	 * @return void
	 */
	public static function handle_staff() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$lab_id  = isset( $_POST['lab_id'] ) ? absint( $_POST['lab_id'] ) : 0;
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		// phpcs:enable

		$args = array( 'lab' => $lab_id );

		// Only accounts of this lab can be changed from its row.
		if ( 'add' !== $do && ( ! Lab_Staff::is_lab_staff( $user_id ) || (int) get_user_meta( $user_id, Lab_Staff::LAB_META, true ) !== $lab_id ) ) {
			self::back( $args, '', new \WP_Error( 'doctor_ak_lab_staff_not_found', __( 'That login could not be found.', 'doctor-ak-portal' ) ) );
		}

		switch ( $do ) {
			case 'add':
				$result = Lab_Staff::create( $lab_id, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard(); sanitized in create().
				self::back( $args, 'staff_added', is_wp_error( $result ) ? $result : null );
				break;
			case 'disable':
			case 'enable':
				Lab_Staff::set_disabled( $user_id, 'disable' === $do );
				self::back( $args, 'disable' === $do ? 'staff_disabled' : 'staff_enabled' );
				break;
			case 'remove':
				Lab_Staff::remove( $user_id );
				self::back( $args, 'staff_removed' );
				break;
		}

		self::back( $args, '' );
	}

	/**
	 * POST: approve or reject a lab's changes.
	 *
	 * @return void
	 */
	public static function handle_review() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id   = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		// phpcs:enable

		$result = 'approve' === $do
			? Lab_Change_Requests::approve( $id, get_current_user_id() )
			: Lab_Change_Requests::reject( $id, get_current_user_id(), $note );

		self::back( array(), 'approve' === $do ? 'change_approved' : 'change_rejected', is_wp_error( $result ) ? $result : null );
	}
}

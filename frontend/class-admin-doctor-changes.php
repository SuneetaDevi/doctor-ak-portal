<?php
/**
 * Dashboard → Profile Changes: clinic, session, service and video-price
 * changes doctors have submitted, for an administrator to approve or reject.
 * Also handles a doctor withdrawing one of their own pending changes.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Doctor_Change_Requests;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Role_Permissions;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Doctor_Changes
 *
 * Administrators, and receptionists given "Profile Changes" in Roles &
 * Permissions (off by default). Approving applies the change to the live
 * clinics/services/pricing at that moment; rejecting leaves everything as
 * it was and tells the doctor why.
 */
class Admin_Doctor_Changes {

	const SECTION         = 'doctor-changes';
	const REVIEW_ACTION   = 'doctor_ak_doctor_change_review';
	const WITHDRAW_ACTION = 'doctor_ak_doctor_change_withdraw';
	const NONCE_ACTION    = 'doctor_ak_admin_doctor_changes';
	const DOCTOR_NONCE    = 'doctor_ak_doctor_change_withdraw';

	/**
	 * Whether the current user may review changes.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		if ( current_user_can( 'manage_options' ) ) {
			return Role_Permissions::is_tab_allowed( Role_Permissions::ADMIN_KEY, self::SECTION );
		}

		return Admin_Dashboard::staff_can( self::SECTION );
	}

	/**
	 * The section's own URL, optionally with extra query args.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function section_url( array $args = array() ) {
		$dashboard_url = Page_Finder::url_for_shortcode( Admin_Dashboard::SHORTCODE_TAG );
		$base          = $dashboard_url ? $dashboard_url : home_url( '/' );

		return add_query_arg( array_merge( array( 'section' => self::SECTION ), $args ), $base );
	}

	/**
	 * Display name for a user: first + last, else display_name.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function user_name( $user_id ) {
		$user = get_userdata( (int) $user_id );

		if ( ! $user ) {
			return '';
		}

		$name = trim( $user->first_name . ' ' . $user->last_name );

		return '' !== $name ? $name : $user->display_name;
	}

	/**
	 * Renders the section.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function section_html( Template_Loader $loader ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters and notices.
		$status    = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : Doctor_Change_Requests::STATUS_PENDING;
		$doctor_id = isset( $_GET['doctor_id'] ) ? absint( $_GET['doctor_id'] ) : 0;
		$notice    = isset( $_GET['changes_notice'] ) ? sanitize_key( wp_unslash( $_GET['changes_notice'] ) ) : '';
		// phpcs:enable

		$error = '';

		if ( 'error' === $notice ) {
			$error = (string) get_transient( self::error_key() );
			delete_transient( self::error_key() );
		}

		$statuses = Doctor_Change_Requests::statuses();
		$status   = 'all' === $status ? '' : ( array_key_exists( $status, $statuses ) ? $status : Doctor_Change_Requests::STATUS_PENDING );

		$rows = array();

		foreach ( Doctor_Change_Requests::admin_query(
			array(
				'status'    => $status,
				'doctor_id' => $doctor_id,
			)
		) as $request ) {
			$request['doctor_name']   = self::user_name( $request['doctor_id'] );
			$request['reviewer_name'] = $request['reviewed_by'] > 0 ? self::user_name( $request['reviewed_by'] ) : '';
			$request['title']         = Doctor_Change_Requests::title( $request );
			$request['diff']          = Doctor_Change_Requests::diff_rows( $request );
			$rows[]                   = $request;
		}

		$doctors = array();

		foreach ( get_users(
			array(
				'role'    => Roles::DOCTOR_ROLE,
				'orderby' => 'display_name',
			)
		) as $user ) {
			$doctors[ $user->ID ] = self::user_name( $user->ID );
		}

		natcasesort( $doctors );

		$filter_args = array_filter(
			array(
				'status'    => '' === $status ? 'all' : ( Doctor_Change_Requests::STATUS_PENDING === $status ? '' : $status ),
				'doctor_id' => $doctor_id,
			)
		);

		return $loader->get_template(
			'dashboard/partials/admin-doctor-changes.php',
			array(
				'rows'        => $rows,
				'counts'      => Doctor_Change_Requests::status_counts(),
				'statuses'    => $statuses,
				'doctors'     => $doctors,
				'filters'     => array(
					'status'    => $status,
					'doctor_id' => $doctor_id,
				),
				'filter_args' => $filter_args,
				'notice'      => $notice,
				'error'       => $error,
				'section_url' => self::section_url(),
				'return_url'  => self::section_url( $filter_args ),
				'action_url'  => admin_url( 'admin-post.php' ),
				'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Transient holding the current reviewer's last approve/reject error.
	 *
	 * @return string
	 */
	private static function error_key() {
		return 'dak_change_review_error_' . get_current_user_id();
	}

	/**
	 * Redirects to a posted return URL (if it's ours) with extra args.
	 *
	 * @param string $fallback Where to go when no valid return URL was posted.
	 * @param array  $args     Extra query args.
	 * @param array  $strip    Query args to drop from the return URL first.
	 * @return void
	 */
	private static function back( $fallback, array $args, array $strip ) {
		$return = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the caller.
		$return = '' !== $return ? wp_validate_redirect( $return, $fallback ) : $fallback;

		wp_safe_redirect( add_query_arg( $args, remove_query_arg( $strip, $return ) ), 303 );
		exit;
	}

	/**
	 * admin-post: approve or reject one request.
	 *
	 * @return void
	 */
	public static function handle_review() {
		if ( ! self::can_manage() || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'doctor-ak-portal' ), '', array( 'response' => 403 ) );
		}

		$request_id = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;
		$decision   = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$note       = isset( $_POST['admin_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ) ) : '';
		$strip      = array( 'changes_notice' );

		if ( 'approve' === $decision ) {
			$result = Doctor_Change_Requests::approve( $request_id, get_current_user_id() );
		} elseif ( 'reject' === $decision ) {
			$result = Doctor_Change_Requests::reject( $request_id, get_current_user_id(), $note );
		} else {
			$result = new \WP_Error( 'doctor_ak_change_decision', __( 'Unknown action.', 'doctor-ak-portal' ) );
		}

		if ( is_wp_error( $result ) ) {
			// Shown once on the next page load (kept out of the URL).
			set_transient( self::error_key(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			self::back( self::section_url(), array( 'changes_notice' => 'error' ), $strip );
		}

		self::back( self::section_url(), array( 'changes_notice' => 'approve' === $decision ? 'approved' : 'rejected' ), $strip );
	}

	/**
	 * admin-post: a doctor withdraws one of their own pending changes.
	 *
	 * @return void
	 */
	public static function handle_withdraw() {
		$user = wp_get_current_user();

		if ( ! $user->exists() || ! in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true )
			|| ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::DOCTOR_NONCE ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'doctor-ak-portal' ), '', array( 'response' => 403 ) );
		}

		$request_id = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;
		$withdrawn  = Doctor_Change_Requests::withdraw( $request_id, $user->ID );
		$fallback   = Page_Finder::url_for_shortcode( Doctor_Dashboard::SHORTCODE_TAG );

		self::back( $fallback ? $fallback : home_url( '/' ), array( 'change_notice' => $withdrawn ? 'withdrawn' : 'withdraw_failed' ), array( 'change_notice' ) );
	}

	/**
	 * What a doctor's tab needs to show their pending changes of one kind:
	 * the pending list, recently reviewed ones (so they see the outcome and
	 * any rejection reason), which live items have a change waiting, and
	 * the withdraw form's details.
	 *
	 * @param int    $doctor_id  Doctor's user ID.
	 * @param string $kind       Doctor_Change_Requests::KIND_*.
	 * @param string $return_url The tab's own URL.
	 * @return array
	 */
	public static function doctor_tab_context( $doctor_id, $kind, $return_url ) {
		$pending   = Doctor_Change_Requests::pending_for_doctor( $doctor_id, $kind );
		$by_target = array();

		foreach ( $pending as $key => $request ) {
			$pending[ $key ]['title'] = Doctor_Change_Requests::title( $request );
			$pending[ $key ]['diff']  = Doctor_Change_Requests::diff_rows( $request );

			if ( $request['target_id'] > 0 ) {
				$by_target[ $request['target_id'] ] = $request;
			}
		}

		$recent = array();

		foreach ( Doctor_Change_Requests::recent_reviewed_for_doctor( $doctor_id, $kind ) as $request ) {
			$request['title'] = Doctor_Change_Requests::title( $request );
			$recent[]         = $request;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice.
		$notice = isset( $_GET['change_notice'] ) ? sanitize_key( wp_unslash( $_GET['change_notice'] ) ) : '';

		return array(
			'change_pending'    => $pending,
			'change_by_target'  => $by_target,
			'change_recent'     => $recent,
			'change_notice'     => $notice,
			'change_action_url' => admin_url( 'admin-post.php' ),
			'change_nonce'      => wp_create_nonce( self::DOCTOR_NONCE ),
			'change_return_url' => $return_url,
		);
	}
}

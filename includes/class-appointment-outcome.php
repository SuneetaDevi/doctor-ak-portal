<?php
/**
 * "Came" / "No-show" on an appointment, marked by a person.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Appointment_Outcome
 *
 * Nothing here is guessed. A no-show is only ever marked by the doctor,
 * a receptionist or an admin, from the CRM or the Appointments list. The
 * old automatic "possible no-show" could flag a regular patient because of
 * one old booking.
 *
 * - "No-show" can be marked once the appointment time has started, and not
 *   if the patient was checked in for it. A no-show appointment is skipped
 *   by the hourly auto-complete and gets no review email.
 * - "Came" records a visit nobody checked in (the patient was seen but the
 *   check-in was skipped). The CRM then counts them as Converted.
 * - Either mark can be undone. The appointment's own status isn't changed.
 *
 * Stored as post meta on the appointment, with who marked it and when.
 */
class Appointment_Outcome {

	const META    = 'doctor_ak_appointment_outcome';
	const META_BY = 'doctor_ak_appointment_outcome_by';
	const META_AT = 'doctor_ak_appointment_outcome_at';

	const ATTENDED = 'attended';
	const NO_SHOW  = 'no_show';

	const AJAX_ACTION  = 'doctor_ak_appointment_outcome';
	const NONCE_ACTION = 'doctor_ak_appointment_outcome';

	/**
	 * The mark on an appointment: 'attended', 'no_show' or ''.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return string
	 */
	public static function get( $appointment_id ) {
		$value = (string) get_post_meta( (int) $appointment_id, self::META, true );

		return in_array( $value, array( self::ATTENDED, self::NO_SHOW ), true ) ? $value : '';
	}

	/**
	 * Marked as a no-show (and not checked in since).
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return bool
	 */
	public static function is_no_show( $appointment_id ) {
		return self::NO_SHOW === self::get( $appointment_id );
	}

	/**
	 * A visit the system recorded: checked in (an encounter or the Checked in
	 * status), or completed by the doctor / at the end of the encounter. The
	 * hourly auto-complete doesn't count, because that patient may not have come.
	 *
	 * @param array $appointment Appointments::find() row.
	 * @return bool
	 */
	public static function checked_in( array $appointment ) {
		$id = (int) $appointment['id'];

		return Appointments::STATUS_CHECKED_IN === $appointment['status']
			|| ( Appointments::STATUS_COMPLETED === $appointment['status'] && 'auto' !== get_post_meta( $id, Review_Requests::META_COMPLETED_VIA, true ) )
			|| (bool) Encounters::find_by_appointment( $id );
	}

	/**
	 * The patient came: checked in, or marked "Came" by a person.
	 *
	 * @param array $appointment Appointments::find() row.
	 * @return bool
	 */
	public static function attended( array $appointment ) {
		return self::ATTENDED === self::get( (int) $appointment['id'] ) || self::checked_in( $appointment );
	}

	/**
	 * Who marked it and when.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return array { by: name or '', at: 'Y-m-d H:i:s' or '' }
	 */
	public static function marked( $appointment_id ) {
		$user = get_userdata( (int) get_post_meta( (int) $appointment_id, self::META_BY, true ) );

		return array(
			'by' => $user ? $user->display_name : '',
			'at' => (string) get_post_meta( (int) $appointment_id, self::META_AT, true ),
		);
	}

	/**
	 * The appointment's start as a local timestamp, or false.
	 *
	 * @param array $appointment Appointments::find() row.
	 * @return int|false
	 */
	private static function start( array $appointment ) {
		return strtotime( $appointment['date'] . ' ' . ( $appointment['time'] ? $appointment['time'] : '00:00' ) );
	}

	/**
	 * Whether "No-show" can be offered for the appointment now: not
	 * cancelled, its time has started, not checked in, not already marked.
	 *
	 * @param array $appointment Appointments::find() row (or a list row with id, date, time, status).
	 * @return bool
	 */
	public static function can_mark_no_show( array $appointment ) {
		$start = self::start( $appointment );

		return Appointments::STATUS_CANCELLED !== $appointment['status']
			&& false !== $start
			&& $start <= current_time( 'timestamp' ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with stored local date/time.
			&& ! self::is_no_show( (int) $appointment['id'] )
			&& ! self::checked_in( $appointment );
	}

	/**
	 * Who may mark an appointment: admins, staff who manage appointments
	 * (receptionists), and the appointment's own doctor.
	 *
	 * @param int $doctor_id The appointment's doctor.
	 * @return bool
	 */
	public static function can_manage( $doctor_id ) {
		return current_user_can( 'manage_options' )
			|| current_user_can( 'doctor_ak_manage_appointments' )
			|| ( (int) $doctor_id > 0 && (int) $doctor_id === get_current_user_id() );
	}

	/**
	 * Marks (or clears) an appointment's outcome. Permission is checked by
	 * the caller (can_manage(), or the CRM handler).
	 *
	 * @param int    $appointment_id Appointment post ID.
	 * @param string $outcome        'attended', 'no_show' or '' (undo).
	 * @param int    $user_id        Who is marking it.
	 * @return true|\WP_Error
	 */
	public static function set( $appointment_id, $outcome, $user_id ) {
		$appointment = Appointments::find( (int) $appointment_id );

		if ( empty( $appointment ) ) {
			return new \WP_Error( 'doctor_ak_outcome_missing', __( 'That appointment could not be found.', 'doctor-ak-portal' ) );
		}

		if ( ! in_array( $outcome, array( '', self::ATTENDED, self::NO_SHOW ), true ) ) {
			return new \WP_Error( 'doctor_ak_outcome_value', __( 'Choose Came or No-show.', 'doctor-ak-portal' ) );
		}

		if ( Appointments::STATUS_CANCELLED === $appointment['status'] && '' !== $outcome ) {
			return new \WP_Error( 'doctor_ak_outcome_cancelled', __( 'This appointment was cancelled.', 'doctor-ak-portal' ) );
		}

		$start = self::start( $appointment );

		if ( '' !== $outcome && ( false === $start || $start > current_time( 'timestamp' ) ) ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with stored local date/time.
			return new \WP_Error( 'doctor_ak_outcome_early', __( 'You can mark this once the appointment time has started.', 'doctor-ak-portal' ) );
		}

		if ( self::NO_SHOW === $outcome && self::checked_in( $appointment ) ) {
			return new \WP_Error( 'doctor_ak_outcome_visited', __( 'This patient was checked in for this appointment, so it can’t be a no-show.', 'doctor-ak-portal' ) );
		}

		$previous = self::get( $appointment['id'] );

		if ( $previous === $outcome ) {
			return true;
		}

		if ( '' === $outcome ) {
			delete_post_meta( $appointment['id'], self::META );
			delete_post_meta( $appointment['id'], self::META_BY );
			delete_post_meta( $appointment['id'], self::META_AT );
		} else {
			update_post_meta( $appointment['id'], self::META, $outcome );
			update_post_meta( $appointment['id'], self::META_BY, (int) $user_id );
			update_post_meta( $appointment['id'], self::META_AT, current_time( 'mysql' ) );
		}

		// The CRM: refresh the person's stage and note it in their history.
		$contact_id = Crm::sync_appointment( $appointment['id'] );

		if ( $contact_id ) {
			$when  = false !== $start ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $start ) : $appointment['date'];
			$texts = array(
				/* translators: %s: appointment date and time. */
				self::NO_SHOW  => __( 'Marked as a no-show for the appointment on %s.', 'doctor-ak-portal' ),
				/* translators: %s: appointment date and time. */
				self::ATTENDED => __( 'Marked as came for the appointment on %s.', 'doctor-ak-portal' ),
				/* translators: %s: appointment date and time. */
				''             => self::NO_SHOW === $previous ? __( 'No-show mark removed for the appointment on %s.', 'doctor-ak-portal' ) : __( '“Came” mark removed for the appointment on %s.', 'doctor-ak-portal' ),
			);

			Crm::log( $contact_id, (int) $user_id, 'outcome', sprintf( $texts[ $outcome ], $when ) );
		}

		/**
		 * After an appointment is marked came / no-show, or the mark removed.
		 *
		 * @param int    $appointment_id Appointment post ID.
		 * @param string $outcome        'attended', 'no_show' or ''.
		 * @param int    $user_id        Who marked it.
		 */
		do_action( 'doctor_ak_appointment_outcome', (int) $appointment['id'], $outcome, (int) $user_id );

		return true;
	}

	/**
	 * AJAX (Appointments lists): mark or clear a no-show.
	 *
	 * @return void
	 */
	public static function handle_ajax() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$appointment_id = isset( $_POST['appointment_id'] ) ? absint( wp_unslash( $_POST['appointment_id'] ) ) : 0;
		$outcome        = isset( $_POST['outcome'] ) ? sanitize_key( wp_unslash( $_POST['outcome'] ) ) : '';
		$appointment    = $appointment_id ? Appointments::find( $appointment_id ) : array();

		if ( empty( $appointment ) ) {
			wp_send_json_error( array( 'message' => __( 'That appointment could not be found.', 'doctor-ak-portal' ) ) );
		}

		if ( ! self::can_manage( (int) $appointment['doctor_id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$result = self::set( $appointment_id, $outcome, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => self::NO_SHOW === $outcome ? __( 'Marked as a no-show.', 'doctor-ak-portal' ) : __( 'Mark removed.', 'doctor-ak-portal' ) ) );
	}
}

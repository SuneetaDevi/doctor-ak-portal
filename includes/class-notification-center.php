<?php
/**
 * In-app notifications (the "Notifications" tab on the doctor, patient, and
 * admin dashboards) — distinct from includes/class-notifications.php, which
 * sends the *email* versions of these same events.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Notification_Center
 *
 * Hooked to the exact same appointment-lifecycle actions
 * includes/class-notifications.php already listens to for emails
 * ('doctor_ak_appointment_created', '_cancelled', '_paid', '_completed') —
 * each one writes one row per relevant recipient (the patient, the doctor,
 * and every administrator), so every dashboard's Notifications tab reflects
 * real events, never fabricated ones.
 */
class Notification_Center {

	const TABLE = 'dak_notifications';

	const TYPE_BOOKED             = 'booked';
	const TYPE_CANCELLED          = 'cancelled';
	const TYPE_PAID               = 'paid';
	const TYPE_COMPLETED          = 'completed';
	const TYPE_DOCTOR_REGISTERED  = 'doctor_registered';
	const TYPE_DOCTOR_APPROVED    = 'doctor_approved';
	const TYPE_REFUND_REQUESTED   = 'refund_requested';
	const TYPE_REFUND_PROCESSED   = 'refund_processed';
	const TYPE_RESCHEDULED        = 'rescheduled';
	const TYPE_REMINDER           = 'reminder';
	const TYPE_LAB                = 'lab';
	const TYPE_PROFILE_CHANGE     = 'profile_change';

	/**
	 * Returns the fully prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Hook callback: a new appointment was created.
	 *
	 * @param int   $appointment_id New appointment's post ID.
	 * @param array $data           Raw data passed to Appointments::create() (unused, kept for hook signature).
	 * @return void
	 */
	public static function notify_created( $appointment_id, $data ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		$has_pending_charge = (float) $appt['charge'] > 0 && ! $appt['is_paid'];

		if ( $appt['patient_id'] > 0 ) {
			self::record(
				$appt['patient_id'],
				self::TYPE_BOOKED,
				$has_pending_charge
					? sprintf(
						/* translators: %s: doctor's display name. */
						__( 'Your appointment with Dr. %s is scheduled — pay from your dashboard to confirm.', 'doctor-ak-portal' ),
						$appt['doctor_name']
					)
					: sprintf(
						/* translators: %s: doctor's display name. */
						__( 'Your appointment with Dr. %s has been booked.', 'doctor-ak-portal' ),
						$appt['doctor_name']
					),
				$appointment_id
			);
		}

		self::record(
			$appt['doctor_id'],
			self::TYPE_BOOKED,
			$has_pending_charge
				? sprintf(
					/* translators: %s: patient's display name. */
					__( 'New appointment with %s — payment pending.', 'doctor-ak-portal' ),
					$appt['patient_name']
				)
				: sprintf(
					/* translators: %s: patient's display name. */
					__( 'New appointment booked with %s.', 'doctor-ak-portal' ),
					$appt['patient_name']
				),
			$appointment_id
		);

		// Neutral wording: staff may have booked it for the patient (the list
		// shows who added it — see for_user()'s added_by).
		$admin_message = sprintf(
			/* translators: 1: patient's display name, 2: doctor's display name. */
			__( 'New appointment: %1$s with Dr. %2$s.', 'doctor-ak-portal' ),
			$appt['patient_name'],
			$appt['doctor_name']
		);

		self::notify_admins( $admin_message, self::TYPE_BOOKED, $appointment_id );
		self::notify_receptionists_for_appointment( $admin_message, self::TYPE_BOOKED, $appointment_id, $appt );
	}

	/**
	 * Admin/receptionist-triggered: sends the patient a one-off reminder
	 * about an upcoming appointment (and its pending payment, if any) — used
	 * by the Appointments list's bulk "Send reminder" action, not tied to a
	 * lifecycle hook like the notify_*() methods above.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return bool True if a reminder was recorded, false if there's no patient to notify.
	 */
	public static function notify_reminder( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) || empty( $appt['patient_id'] ) ) {
			return false;
		}

		$has_pending_charge = (float) $appt['charge'] > 0 && ! $appt['is_paid'];

		self::record(
			$appt['patient_id'],
			self::TYPE_REMINDER,
			$has_pending_charge
				? sprintf(
					/* translators: 1: doctor's display name, 2: appointment date/time. */
					__( 'Reminder: your appointment with Dr. %1$s is on %2$s — payment is still pending.', 'doctor-ak-portal' ),
					$appt['doctor_name'],
					$appt['datetime_label']
				)
				: sprintf(
					/* translators: 1: doctor's display name, 2: appointment date/time. */
					__( 'Reminder: your appointment with Dr. %1$s is on %2$s.', 'doctor-ak-portal' ),
					$appt['doctor_name'],
					$appt['datetime_label']
				),
			$appointment_id
		);

		/**
		 * Fires after a manual reminder is recorded in-app — Notifications
		 * listens here to also email the patient (see
		 * Notifications::notify_manual_reminder()), since this class only
		 * ever handles the in-app side (see this file's own docblock).
		 *
		 * @param int $appointment_id Appointment post ID.
		 */
		do_action( 'doctor_ak_appointment_reminder_sent', $appointment_id );

		return true;
	}

	/**
	 * Hook callback: an appointment was cancelled.
	 *
	 * @param int $appointment_id Cancelled appointment's post ID.
	 * @return void
	 */
	public static function notify_cancelled( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		if ( $appt['patient_id'] > 0 ) {
			self::record(
				$appt['patient_id'],
				self::TYPE_CANCELLED,
				sprintf(
					/* translators: %s: doctor's display name. */
					__( 'Your appointment with Dr. %s has been cancelled.', 'doctor-ak-portal' ),
					$appt['doctor_name']
				),
				$appointment_id
			);
		}

		self::record(
			$appt['doctor_id'],
			self::TYPE_CANCELLED,
			sprintf(
				/* translators: %s: patient's display name. */
				__( 'Your appointment with %s has been cancelled.', 'doctor-ak-portal' ),
				$appt['patient_name']
			),
			$appointment_id
		);

		$admin_message = sprintf(
			/* translators: 1: patient's display name, 2: doctor's display name. */
			__( '%1$s cancelled their appointment with Dr. %2$s.', 'doctor-ak-portal' ),
			$appt['patient_name'],
			$appt['doctor_name']
		);

		self::notify_admins( $admin_message, self::TYPE_CANCELLED, $appointment_id );
		self::notify_receptionists_for_appointment( $admin_message, self::TYPE_CANCELLED, $appointment_id, $appt );
	}

	/**
	 * Hook callback: an appointment was rescheduled to a new date/time.
	 *
	 * @param int $appointment_id Rescheduled appointment's post ID.
	 * @return void
	 */
	public static function notify_rescheduled( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		if ( $appt['patient_id'] > 0 ) {
			self::record(
				$appt['patient_id'],
				self::TYPE_RESCHEDULED,
				sprintf(
					/* translators: 1: doctor's display name, 2: date, 3: time. */
					__( 'Your appointment with Dr. %1$s has been rescheduled to %2$s at %3$s.', 'doctor-ak-portal' ),
					$appt['doctor_name'],
					$appt['date'],
					$appt['time']
				),
				$appointment_id
			);
		}

		self::record(
			$appt['doctor_id'],
			self::TYPE_RESCHEDULED,
			sprintf(
				/* translators: 1: patient's display name, 2: date, 3: time. */
				__( 'Your appointment with %1$s has been rescheduled to %2$s at %3$s.', 'doctor-ak-portal' ),
				$appt['patient_name'],
				$appt['date'],
				$appt['time']
			),
			$appointment_id
		);

		$admin_message = sprintf(
			/* translators: 1: patient's display name, 2: doctor's display name. */
			__( '%1$s\'s appointment with Dr. %2$s was rescheduled.', 'doctor-ak-portal' ),
			$appt['patient_name'],
			$appt['doctor_name']
		);

		self::notify_admins( $admin_message, self::TYPE_RESCHEDULED, $appointment_id );
		self::notify_receptionists_for_appointment( $admin_message, self::TYPE_RESCHEDULED, $appointment_id, $appt );
	}

	/**
	 * Hook callback: an appointment's online payment succeeded.
	 *
	 * @param int $appointment_id Paid appointment's post ID.
	 * @return void
	 */
	public static function notify_paid( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		if ( $appt['patient_id'] > 0 ) {
			self::record(
				$appt['patient_id'],
				self::TYPE_PAID,
				sprintf(
					/* translators: %s: doctor's display name. */
					__( 'Payment received for your appointment with Dr. %s.', 'doctor-ak-portal' ),
					$appt['doctor_name']
				),
				$appointment_id
			);
		}

		self::record(
			$appt['doctor_id'],
			self::TYPE_PAID,
			sprintf(
				/* translators: %s: patient's display name. */
				__( '%s has paid for their appointment.', 'doctor-ak-portal' ),
				$appt['patient_name']
			),
			$appointment_id
		);

		$admin_message = sprintf(
			/* translators: 1: patient's display name, 2: doctor's display name. */
			__( '%1$s paid for their appointment with Dr. %2$s.', 'doctor-ak-portal' ),
			$appt['patient_name'],
			$appt['doctor_name']
		);

		self::notify_admins( $admin_message, self::TYPE_PAID, $appointment_id );
		self::notify_receptionists_for_appointment( $admin_message, self::TYPE_PAID, $appointment_id, $appt );
	}

	/**
	 * Hook callback: an appointment was marked completed (manually by the
	 * doctor, or automatically — see Appointments::mark_completed()/
	 * auto_complete_past_appointments()).
	 *
	 * @param int $appointment_id Completed appointment's post ID.
	 * @return void
	 */
	public static function notify_completed( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		if ( $appt['patient_id'] > 0 ) {
			self::record(
				$appt['patient_id'],
				self::TYPE_COMPLETED,
				sprintf(
					/* translators: %s: doctor's display name. */
					__( 'Your appointment with Dr. %s is complete.', 'doctor-ak-portal' ),
					$appt['doctor_name']
				),
				$appointment_id
			);
		}

		$admin_message = sprintf(
			/* translators: 1: patient's display name, 2: doctor's display name. */
			__( '%1$s\'s appointment with Dr. %2$s is complete.', 'doctor-ak-portal' ),
			$appt['patient_name'],
			$appt['doctor_name']
		);

		self::notify_admins( $admin_message, self::TYPE_COMPLETED, $appointment_id );
		self::notify_receptionists_for_appointment( $admin_message, self::TYPE_COMPLETED, $appointment_id, $appt );
	}

	/**
	 * Lab tests (see Lab_Orders): the patient when a doctor suggests tests
	 * and when results are ready (the doctor too), and staff — every admin
	 * and receptionist — when a patient books.
	 *
	 * @param array  $order Lab_Orders::find() row.
	 * @param string $event 'suggested', 'booked' or 'ready'.
	 * @return void
	 */
	public static function notify_lab_event( array $order, $event ) {
		$doctor      = get_userdata( $order['doctor_id'] );
		$doctor_name = $doctor ? self::doctor_display_name( $doctor ) : '';
		$patient     = get_userdata( $order['patient_id'] );
		$count       = count( $order['items'] );

		if ( 'suggested' === $event && $order['patient_id'] > 0 ) {
			self::record(
				$order['patient_id'],
				self::TYPE_LAB,
				sprintf(
					/* translators: %s: doctor's display name. */
					__( 'Dr. %s suggested lab tests for you. Open “Lab tests” to book them in one tap.', 'doctor-ak-portal' ),
					$doctor_name
				),
				$order['appointment_id']
			);
		} elseif ( 'booked' === $event ) {
			$lab     = Labs::find( $order['lab_id'] );
			$message = sprintf(
				/* translators: 1: patient's name, 2: number of tests, 3: lab name, 4: "home collection" or "lab visit", 5: date. */
				_n( '%1$s booked %2$d lab test at %3$s (%4$s, %5$s).', '%1$s booked %2$d lab tests at %3$s (%4$s, %5$s).', $count, 'doctor-ak-portal' ),
				$patient ? ( trim( $patient->first_name . ' ' . $patient->last_name ) ?: $patient->display_name ) : __( 'A patient', 'doctor-ak-portal' ),
				$count,
				$lab ? $lab['name'] : '',
				'home' === $order['collection'] ? __( 'home collection', 'doctor-ak-portal' ) : __( 'lab visit', 'doctor-ak-portal' ),
				$order['preferred_date'] ? date_i18n( 'j M', strtotime( $order['preferred_date'] ) ) : ''
			);

			foreach ( array_unique( array_merge( self::admin_user_ids(), self::receptionist_ids_for_clinic_location( 0 ) ) ) as $staff_id ) {
				self::record( $staff_id, self::TYPE_LAB, $message, $order['appointment_id'] );
			}

			// The lab's own logins (their lab portal).
			foreach ( Lab_Staff::active_ids_for_lab( (int) $order['lab_id'] ) as $lab_user_id ) {
				self::record( $lab_user_id, self::TYPE_LAB, $message, 0 );
			}
		} elseif ( 'ready' === $event ) {
			if ( $order['patient_id'] > 0 ) {
				self::record( $order['patient_id'], self::TYPE_LAB, __( 'Your lab results are ready. Open “Lab tests” to view them.', 'doctor-ak-portal' ), $order['appointment_id'] );
			}

			if ( $order['doctor_id'] > 0 ) {
				self::record(
					$order['doctor_id'],
					self::TYPE_LAB,
					sprintf(
						/* translators: %s: patient's name. */
						__( 'Lab results for %s are ready — they’re in the visit’s Reports.', 'doctor-ak-portal' ),
						$patient ? ( trim( $patient->first_name . ' ' . $patient->last_name ) ?: $patient->display_name ) : __( 'your patient', 'doctor-ak-portal' )
					),
					$order['appointment_id']
				);
			}
		}
	}

	/**
	 * Hook callback: a new doctor account was created and is awaiting admin
	 * approval (see Registration_Handler::handle_register()).
	 *
	 * @param int $doctor_id New doctor's user ID.
	 * @return void
	 */
	public static function notify_doctor_registered( $doctor_id ) {
		$doctor = get_userdata( $doctor_id );

		if ( ! $doctor ) {
			return;
		}

		self::notify_admins(
			sprintf(
				/* translators: %s: doctor's display name. */
				__( 'Dr. %s has registered and is awaiting your approval.', 'doctor-ak-portal' ),
				self::doctor_display_name( $doctor )
			),
			self::TYPE_DOCTOR_REGISTERED,
			0
		);
	}

	/**
	 * Hook callback: a pending doctor account was approved by an admin (see
	 * Doctor_Requests_Handler::handle_approve()).
	 *
	 * @param int $doctor_id Approved doctor's user ID.
	 * @return void
	 */
	public static function notify_doctor_approved( $doctor_id ) {
		self::record(
			$doctor_id,
			self::TYPE_DOCTOR_APPROVED,
			__( 'Your account has been approved. You can now log in.', 'doctor-ak-portal' ),
			0
		);
	}

	/**
	 * Hook callback: a doctor sent a clinic/session/service/video-price
	 * change for approval (see Doctor_Change_Requests::submit()) — notifies
	 * every admin.
	 *
	 * @param int $request_id Change request ID.
	 * @return void
	 */
	public static function notify_change_request_submitted( $request_id ) {
		$request = Doctor_Change_Requests::find( $request_id );
		$doctor  = $request ? get_userdata( $request['doctor_id'] ) : false;

		if ( ! $request || ! $doctor ) {
			return;
		}

		self::notify_admins(
			sprintf(
				/* translators: 1: doctor's display name, 2: e.g. "Edit clinic & sessions", 3: clinic/service name. */
				__( 'Dr. %1$s sent a change for approval: %2$s — %3$s.', 'doctor-ak-portal' ),
				self::doctor_display_name( $doctor ),
				Doctor_Change_Requests::title( $request ),
				$request['summary']
			),
			self::TYPE_PROFILE_CHANGE,
			0
		);
	}

	/**
	 * Hook callback: an admin approved or rejected a doctor's change —
	 * notifies that doctor.
	 *
	 * @param int $request_id Change request ID.
	 * @return void
	 */
	public static function notify_change_request_reviewed( $request_id ) {
		$request = Doctor_Change_Requests::find( $request_id );

		if ( ! $request ) {
			return;
		}

		if ( Doctor_Change_Requests::STATUS_APPROVED === $request['status'] ) {
			/* translators: 1: e.g. "Edit clinic & sessions", 2: clinic/service name. */
			$message = sprintf( __( 'Approved: %1$s — %2$s. It’s now live on the website.', 'doctor-ak-portal' ), Doctor_Change_Requests::title( $request ), $request['summary'] );
		} else {
			/* translators: 1: e.g. "Edit clinic & sessions", 2: clinic/service name. */
			$message = sprintf( __( 'Not approved: %1$s — %2$s.', 'doctor-ak-portal' ), Doctor_Change_Requests::title( $request ), $request['summary'] );

			if ( '' !== $request['admin_note'] ) {
				/* translators: %s: the admin's reason. */
				$message .= ' ' . sprintf( __( 'Reason: %s', 'doctor-ak-portal' ), $request['admin_note'] );
			}
		}

		self::record( $request['doctor_id'], self::TYPE_PROFILE_CHANGE, $message, 0 );
	}

	/**
	 * Hook callback: a patient requested a refund — notifies every admin.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function notify_refund_requested( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		self::notify_admins(
			sprintf(
				/* translators: 1: patient's display name, 2: doctor's display name, 3: amount. */
				__( '%1$s requested a refund of PKR%3$s for their appointment with Dr. %2$s.', 'doctor-ak-portal' ),
				$appt['patient_name'],
				$appt['doctor_name'],
				number_format( (float) $appt['refund_amount'], 0 )
			),
			self::TYPE_REFUND_REQUESTED,
			$appointment_id
		);
	}

	/**
	 * Hook callback: an admin processed a refund — notifies the patient.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function notify_refund_processed( $appointment_id ) {
		$appt = Appointments::notification_data( $appointment_id );

		if ( empty( $appt ) ) {
			return;
		}

		$patient_id = (int) get_post_meta( $appointment_id, 'doctor_ak_appointment_patient_id', true );

		if ( $patient_id > 0 ) {
			self::record(
				$patient_id,
				self::TYPE_REFUND_PROCESSED,
				sprintf(
					/* translators: 1: amount, 2: doctor's display name. */
					__( 'Your refund of PKR%1$s for your appointment with Dr. %2$s has been processed.', 'doctor-ak-portal' ),
					number_format( (float) $appt['refund_amount'], 0 ),
					$appt['doctor_name']
				),
				$appointment_id
			);
		}
	}

	/**
	 * A doctor user's display name, falling back to their WP display name.
	 *
	 * @param \WP_User $doctor Doctor user.
	 * @return string
	 */
	private static function doctor_display_name( \WP_User $doctor ) {
		$name = trim( $doctor->first_name . ' ' . $doctor->last_name );

		return '' !== $name ? $name : $doctor->display_name;
	}

	/**
	 * Records one notification for every administrator account.
	 *
	 * @param string $message        Notification text.
	 * @param string $type           One of the TYPE_* constants.
	 * @param int    $appointment_id Related appointment's post ID.
	 * @return void
	 */
	private static function notify_admins( $message, $type, $appointment_id ) {
		foreach ( self::admin_user_ids() as $admin_id ) {
			self::record( $admin_id, $type, $message, $appointment_id );
		}
	}

	/**
	 * Records one notification for every receptionist eligible to see this
	 * appointment's clinic — see receptionist_ids_for_clinic_location()'s
	 * docblock for what "eligible" means. Kept separate from notify_admins()
	 * (administrators see every appointment regardless of clinic): only the
	 * appointment lifecycle events call this, not the refund/doctor-
	 * registration ones notify_admins() also handles, since Billing/Revenue
	 * and Doctor Requests stay administrator-only (see
	 * Admin_Dashboard::RECEPTIONIST_ALLOWED_SECTIONS).
	 *
	 * @param string $message        Notification text (same one recorded for admins).
	 * @param string $type           One of the TYPE_* constants.
	 * @param int    $appointment_id Related appointment's post ID.
	 * @param array  $appt           Decoded appointment row, see Appointments::notification_data().
	 * @return void
	 */
	private static function notify_receptionists_for_appointment( $message, $type, $appointment_id, array $appt ) {
		$clinic_location_id = 0;

		if ( ! empty( $appt['clinic_id'] ) ) {
			$clinic              = Clinics::find( $appt['clinic_id'] );
			$clinic_location_id = $clinic ? (int) $clinic['clinic_location_id'] : 0;
		}

		foreach ( self::receptionist_ids_for_clinic_location( $clinic_location_id ) as $receptionist_id ) {
			self::record( $receptionist_id, $type, $message, $appointment_id );
		}
	}

	/**
	 * Every receptionist eligible to be notified about activity at a given
	 * clinic location. An account with no clinics assigned (see
	 * Clinic_Locations::RECEPTIONIST_META_KEY) is treated as front-desk for
	 * every clinic and is notified about all of them (including a video
	 * consultation, $clinic_location_id = 0, which has no physical clinic
	 * to match); one with specific clinics assigned only sees a match.
	 *
	 * @param int $clinic_location_id Clinic_Locations row ID, 0 for a video consultation.
	 * @return int[] User IDs.
	 */
	private static function receptionist_ids_for_clinic_location( $clinic_location_id ) {
		$receptionist_ids = get_users(
			array(
				'role'   => Roles::RECEPTIONIST_ROLE,
				'fields' => 'ID',
			)
		);

		return array_values(
			array_filter(
				array_map( 'intval', $receptionist_ids ),
				function ( $receptionist_id ) use ( $clinic_location_id ) {
					// A video consultation (0, no physical clinic) always
					// matches — only a real clinic gets checked against what's
					// assigned. Without this, `in_array( 0, $assigned, true )`
					// would always be false for a receptionist with specific
					// clinics assigned, silently excluding them from every
					// video-consultation notification despite the docblock
					// above promising otherwise.
					if ( 0 === (int) $clinic_location_id ) {
						return true;
					}

					$assigned = array_map( 'intval', (array) get_user_meta( $receptionist_id, Clinic_Locations::RECEPTIONIST_META_KEY, true ) );

					return empty( $assigned ) || in_array( (int) $clinic_location_id, $assigned, true );
				}
			)
		);
	}

	/**
	 * Every administrator's user ID.
	 *
	 * @return array
	 */
	private static function admin_user_ids() {
		static $ids = null;

		if ( null === $ids ) {
			$ids = get_users(
				array(
					'role'   => 'administrator',
					'fields' => 'ID',
				)
			);
		}

		return $ids;
	}

	/**
	 * Inserts one notification row.
	 *
	 * @param int    $recipient_id   User who should see this.
	 * @param string $type           One of the TYPE_* constants.
	 * @param string $message        Notification text.
	 * @param int    $appointment_id Related appointment's post ID.
	 * @return void
	 */
	public static function record_for( $recipient_id, $type, $message, $appointment_id ) {
		self::record( $recipient_id, $type, $message, $appointment_id );
	}

	/**
	 * Inserts one notification row (see record_for() for callers outside this class).
	 *
	 * @param int    $recipient_id   User who should see this.
	 * @param string $type           One of the TYPE_* constants.
	 * @param string $message        Notification text.
	 * @param int    $appointment_id Related appointment's post ID.
	 * @return void
	 */
	private static function record( $recipient_id, $type, $message, $appointment_id ) {
		global $wpdb;

		$wpdb->insert(
			self::table_name(),
			array(
				'recipient_id'   => (int) $recipient_id,
				'type'           => $type,
				'message'        => $message,
				'appointment_id' => (int) $appointment_id,
				'is_read'        => 0,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%s' )
		);
	}

	/**
	 * A user's notifications, most recent first.
	 *
	 * @param int    $user_id     Recipient's user ID.
	 * @param int    $limit       Max rows to return. Default 100.
	 * @param string $date_filter Optional 'YYYY-MM-DD' — only notifications from that day.
	 * @param array  $filters     Optional { doctor_id: int, service: string (service name) } — only
	 *                            notifications about appointments with that doctor / for that service.
	 * @return array List of `array( 'id', 'type', 'message', 'is_read', 'date', 'date_raw', 'appointment_id', 'added_by' )`.
	 */
	public static function for_user( $user_id, $limit = 100, $date_filter = '', array $filters = array() ) {
		global $wpdb;

		$table  = self::table_name();
		$where  = 'recipient_id = %d';
		$params = array( $user_id );

		if ( '' !== $date_filter ) {
			$where   .= ' AND DATE(created_at) = %s';
			$params[] = $date_filter;
		}

		// Doctor: the appointment's doctor.
		if ( ! empty( $filters['doctor_id'] ) ) {
			$where   .= " AND appointment_id > 0 AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} dm WHERE dm.post_id = appointment_id AND dm.meta_key = 'doctor_ak_appointment_doctor_id' AND dm.meta_value = %s )";
			$params[] = (string) (int) $filters['doctor_id'];
		}

		// Service: any of the appointment's services has this name.
		if ( ! empty( $filters['service'] ) ) {
			$where   .= " AND appointment_id > 0 AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} sm WHERE sm.post_id = appointment_id AND sm.meta_key = 'doctor_ak_appointment_service_name' AND sm.meta_value LIKE %s )";
			$params[] = '%' . $wpdb->esc_like( (string) $filters['service'] ) . '%';
		}

		$params[] = $limit;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, message, appointment_id, is_read, created_at FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is our own table_name(), $where is built from our own hardcoded fragments above, not user input.
				$params
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			function ( $row ) {
				$timestamp = strtotime( $row['created_at'] );
				$booked_by = self::TYPE_BOOKED === $row['type'] && (int) $row['appointment_id'] > 0 ? Appointments::booked_by( (int) $row['appointment_id'] ) : null;

				return array(
					'id'             => (int) $row['id'],
					'type'           => $row['type'],
					'message'        => $row['message'],
					'appointment_id' => (int) $row['appointment_id'],
					'is_read'        => '1' === $row['is_read'],
					'date'           => $timestamp ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : '',
					'date_raw'       => $timestamp ? date_i18n( 'Y-m-d', $timestamp ) : '',
					// New-appointment notifications: who added it (patient, admin, receptionist…).
					'added_by'       => $booked_by ? $booked_by['label'] : '',
					'added_by_role'  => $booked_by ? $booked_by['role'] : '',
				);
			},
			$rows
		);
	}

	/**
	 * The doctors and services a user's notifications are about — the
	 * choices for the Notifications tab's filters (only what actually
	 * appears, newest 500 notifications).
	 *
	 * @param int $user_id Recipient's user ID.
	 * @return array { doctors: id => name (sorted), services: string[] (sorted) }.
	 */
	public static function filter_options( $user_id ) {
		global $wpdb;

		$table = self::table_name();
		$ids   = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT appointment_id FROM ( SELECT appointment_id FROM {$table} WHERE recipient_id = %d AND appointment_id > 0 ORDER BY id DESC LIMIT 500 ) recent", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is our own table_name().
					(int) $user_id
				)
			)
		);

		$doctors  = array();
		$services = array();

		if ( $ids ) {
			$rows = $wpdb->get_results( 'SELECT post_id, meta_key, meta_value FROM ' . $wpdb->postmeta . " WHERE meta_key IN ( 'doctor_ak_appointment_doctor_id', 'doctor_ak_appointment_service_name' ) AND post_id IN (" . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer IDs.

			foreach ( (array) $rows as $row ) {
				if ( 'doctor_ak_appointment_doctor_id' === $row['meta_key'] ) {
					$doctor_id = (int) $row['meta_value'];
					$doctor    = $doctor_id > 0 && ! isset( $doctors[ $doctor_id ] ) ? get_userdata( $doctor_id ) : null;

					if ( $doctor ) {
						$doctors[ $doctor_id ] = trim( $doctor->first_name . ' ' . $doctor->last_name ) ?: $doctor->display_name;
					}
				} else {
					// An appointment with several services stores them joined by commas.
					foreach ( array_map( 'trim', explode( ',', (string) $row['meta_value'] ) ) as $name ) {
						if ( '' !== $name ) {
							$services[ mb_strtolower( $name ) ] = $name;
						}
					}
				}
			}
		}

		natcasesort( $doctors );
		natcasesort( $services );

		return array(
			'doctors'  => $doctors,
			'services' => array_values( $services ),
		);
	}

	/**
	 * Everything the shared Notifications tab template needs for a user,
	 * with the date / doctor / service filters read from the request.
	 *
	 * @param int  $user_id            Recipient's user ID.
	 * @param bool $show_doctor_filter Offer the doctor filter (not on a doctor's own dashboard).
	 * @return array { notification_groups, selected_date, selected_doctor, selected_service, filter_doctors, filter_services }.
	 */
	public static function list_view_data( $user_id, $show_doctor_filter = true ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$date    = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$doctor  = $show_doctor_filter && isset( $_GET['doctor'] ) ? absint( $_GET['doctor'] ) : 0;
		$service = isset( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : '';
		// phpcs:enable

		$date    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
		$options = self::filter_options( $user_id );

		return array(
			'notification_groups' => self::group_by_recency( self::for_user( $user_id, 100, $date, array( 'doctor_id' => $doctor, 'service' => mb_substr( $service, 0, 191 ) ) ) ),
			'selected_date'       => $date,
			'selected_doctor'     => $doctor,
			'selected_service'    => $service,
			'filter_doctors'      => $show_doctor_filter ? $options['doctors'] : array(),
			'filter_services'     => $options['services'],
		);
	}

	/**
	 * Groups a for_user() result into "Today" / "Yesterday" / "Earlier" —
	 * the Facebook/Instagram-style buckets the Notifications tab (shared by
	 * all three dashboards) displays as separate sections.
	 *
	 * @param array $notifications Rows from for_user().
	 * @return array `array( 'today' => [...], 'yesterday' => [...], 'earlier' => [...] )`, each in the same order they were passed in.
	 */
	public static function group_by_recency( array $notifications ) {
		$today     = current_time( 'Y-m-d' );
		$yesterday = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );

		$groups = array(
			'today'     => array(),
			'yesterday' => array(),
			'earlier'   => array(),
		);

		foreach ( $notifications as $notification ) {
			if ( $notification['date_raw'] === $today ) {
				$groups['today'][] = $notification;
			} elseif ( $notification['date_raw'] === $yesterday ) {
				$groups['yesterday'][] = $notification;
			} else {
				$groups['earlier'][] = $notification;
			}
		}

		return $groups;
	}

	/**
	 * A user's unread notification count, for the sidebar badge.
	 *
	 * @param int $user_id Recipient's user ID.
	 * @return int
	 */
	public static function unread_count( $user_id ) {
		global $wpdb;

		$table = self::table_name();

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE recipient_id = %d AND is_read = 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is our own table_name(), not user input.
				$user_id
			)
		);
	}

	/**
	 * Marks a single notification read — ownership-checked (only the
	 * recipient it belongs to can mark it read).
	 *
	 * @param int $notification_id Notification row ID.
	 * @param int $user_id         Must match the notification's recipient.
	 * @return bool
	 */
	public static function mark_read( $notification_id, $user_id ) {
		global $wpdb;

		$updated = $wpdb->update(
			self::table_name(),
			array( 'is_read' => 1 ),
			array(
				'id'           => (int) $notification_id,
				'recipient_id' => (int) $user_id,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Marks every one of a user's notifications read.
	 *
	 * @param int $user_id Recipient's user ID.
	 * @return void
	 */
	public static function mark_all_read( $user_id ) {
		global $wpdb;

		$wpdb->update(
			self::table_name(),
			array( 'is_read' => 1 ),
			array( 'recipient_id' => (int) $user_id ),
			array( '%d' ),
			array( '%d' )
		);
	}
}

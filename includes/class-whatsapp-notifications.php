<?php
/**
 * Patient WhatsApp messages for appointments and lab bookings.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Notifications
 *
 * Sends the patient a WhatsApp template message alongside the existing
 * emails: appointment booked, paid, rescheduled, cancelled, the day-before
 * reminder, and lab booking confirmations. Each type has its own on/off
 * switch on Settings → WhatsApp, and a patient can turn WhatsApp messages
 * off in their own Settings → Notifications (guests always get them, like
 * emails). Messages go to the patient's phone number on file and are sent
 * in the background (Whatsapp_Queue).
 *
 * The body variables for each template, in order, are listed on each
 * method and in the WhatsApp setup guide — the approved templates must use
 * the same order.
 */
class Whatsapp_Notifications {

	/** Post meta marking an appointment's WhatsApp reminder as sent. */
	const META_REMINDER_SENT = 'doctor_ak_whatsapp_reminder_sent';

	/**
	 * The patient's first name for a greeting.
	 *
	 * @param array $appt Row from Appointments::notification_data().
	 * @return string
	 */
	private static function first_name( array $appt ) {
		if ( (int) $appt['patient_id'] > 0 ) {
			$user = get_userdata( (int) $appt['patient_id'] );

			if ( $user ) {
				return '' !== trim( (string) $user->first_name ) ? $user->first_name : $user->display_name;
			}
		}

		$name  = trim( (string) ( '' !== (string) $appt['guest_name'] ? $appt['guest_name'] : $appt['patient_name'] ) );
		$parts = preg_split( '/\s+/', $name );

		return '' !== $name ? $parts[0] : __( 'there', 'doctor-ak-portal' );
	}

	/**
	 * Queues a message to an appointment's patient.
	 *
	 * @param string   $type   Message type.
	 * @param array    $appt   Row from Appointments::notification_data().
	 * @param string[] $params Body variables.
	 * @return bool
	 */
	private static function to_patient( $type, array $appt, array $params ) {
		if ( ! Whatsapp::can_send( $type ) || ! Whatsapp_Codes::wants_messages( (int) $appt['patient_id'] ) ) {
			return false;
		}

		return Whatsapp_Queue::enqueue( $type, (string) $appt['patient_phone'], $params );
	}

	/**
	 * Loads an appointment, or null.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return array|null
	 */
	private static function appointment( $appointment_id ) {
		$appt = Appointments::notification_data( (int) $appointment_id );

		return empty( $appt ) ? null : $appt;
	}

	/**
	 * 'doctor_ak_appointment_created'. Variables: 1 first name, 2 doctor,
	 * 3 date and time, 4 place, 5 status ("Confirmed" / payment pending).
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function on_created( $appointment_id ) {
		$appt = Whatsapp::can_send( 'booking' ) ? self::appointment( $appointment_id ) : null;

		if ( ! $appt ) {
			return;
		}

		$pending = (float) $appt['charge'] > 0 && ! $appt['is_paid'];

		if ( $pending ) {
			$status = (int) $appt['patient_id'] > 0
				? __( 'Payment pending - please pay from your dashboard to confirm it', 'doctor-ak-portal' )
				: __( 'Payment pending - please contact us to arrange payment', 'doctor-ak-portal' );
		} else {
			$status = __( 'Confirmed', 'doctor-ak-portal' );
		}

		self::to_patient(
			'booking',
			$appt,
			array(
				self::first_name( $appt ),
				'Dr. ' . $appt['doctor_name'],
				Notifications::date_label( $appt ),
				Notifications::visit_label( $appt, false ),
				$status,
			)
		);
	}

	/**
	 * 'doctor_ak_appointment_paid'. Variables: 1 first name, 2 amount,
	 * 3 doctor, 4 date and time.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function on_paid( $appointment_id ) {
		$appt = Whatsapp::can_send( 'paid' ) ? self::appointment( $appointment_id ) : null;

		if ( ! $appt || (float) $appt['charge'] <= 0 ) {
			return;
		}

		self::to_patient(
			'paid',
			$appt,
			array(
				self::first_name( $appt ),
				Dashboard_Format::money( $appt['charge'] ),
				'Dr. ' . $appt['doctor_name'],
				Notifications::date_label( $appt ),
			)
		);
	}

	/**
	 * 'doctor_ak_appointment_rescheduled'. Variables: 1 first name,
	 * 2 doctor, 3 new date and time, 4 place.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function on_rescheduled( $appointment_id ) {
		$appt = Whatsapp::can_send( 'rescheduled' ) ? self::appointment( $appointment_id ) : null;

		if ( ! $appt ) {
			return;
		}

		self::to_patient(
			'rescheduled',
			$appt,
			array(
				self::first_name( $appt ),
				'Dr. ' . $appt['doctor_name'],
				Notifications::date_label( $appt ),
				Notifications::visit_label( $appt, false ),
			)
		);

		// A new day needs a new reminder.
		delete_post_meta( (int) $appointment_id, self::META_REMINDER_SENT );
	}

	/**
	 * 'doctor_ak_appointment_cancelled'. Variables: 1 first name, 2 doctor,
	 * 3 date and time.
	 *
	 * @param int $appointment_id Appointment post ID.
	 * @return void
	 */
	public static function on_cancelled( $appointment_id ) {
		$appt = Whatsapp::can_send( 'cancelled' ) ? self::appointment( $appointment_id ) : null;

		if ( ! $appt ) {
			return;
		}

		self::to_patient(
			'cancelled',
			$appt,
			array(
				self::first_name( $appt ),
				'Dr. ' . $appt['doctor_name'],
				Notifications::date_label( $appt ),
			)
		);
	}

	/**
	 * Hourly job: tomorrow's appointments that haven't had a WhatsApp
	 * reminder. Kept separate from the email reminder's own flag, so either
	 * can be switched off without affecting the other. Variables:
	 * 1 first name, 2 doctor, 3 date and time, 4 place.
	 *
	 * @return void
	 */
	public static function send_reminders() {
		if ( ! Whatsapp::can_send( 'reminder' ) ) {
			return;
		}

		$tomorrow = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );

		$query = new \WP_Query(
			array(
				'post_type'      => Appointments::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small, non-public post type.
					array(
						'key'   => 'doctor_ak_appointment_date',
						'value' => $tomorrow,
					),
					array(
						'key'     => self::META_REMINDER_SENT,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $query->posts as $appointment_id ) {
			$appt = self::appointment( (int) $appointment_id );

			// Mark it either way, so a skipped one isn't looked at every hour.
			update_post_meta( (int) $appointment_id, self::META_REMINDER_SENT, 1 );

			if ( ! $appt || in_array( $appt['status'], array( Appointments::STATUS_CANCELLED, Appointments::STATUS_COMPLETED ), true ) ) {
				continue;
			}

			self::to_patient(
				'reminder',
				$appt,
				array(
					self::first_name( $appt ),
					'Dr. ' . $appt['doctor_name'],
					Notifications::date_label( $appt ),
					Notifications::visit_label( $appt, false ),
				)
			);
		}
	}

	/**
	 * 'doctor_ak_lab_booking_sms' — a lab booking was placed (online, or by
	 * staff for a patient). Variables: 1 booking number, 2 the booking's
	 * summary (lab, day and time, amount — no test names).
	 *
	 * @param string $phone   Patient's number.
	 * @param string $message Summary text.
	 * @param array  $order   The (first) order.
	 * @return void
	 */
	public static function on_lab_booking( $phone, $message, $order ) {
		if ( ! Whatsapp::can_send( 'lab_booking' ) || ! is_array( $order ) ) {
			return;
		}

		$patient_id = isset( $order['patient_id'] ) ? (int) $order['patient_id'] : 0;

		if ( ! Whatsapp_Codes::wants_messages( $patient_id ) ) {
			return;
		}

		$ref = ! empty( $order['group_ref'] ) ? (string) $order['group_ref'] : ( isset( $order['booking_ref'] ) ? (string) $order['booking_ref'] : '' );

		Whatsapp_Queue::enqueue( 'lab_booking', (string) $phone, array( $ref, (string) $message ) );
	}
}

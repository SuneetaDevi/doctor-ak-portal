<?php
/**
 * CRM "Doctors" view: the clinic's active doctors as an email audience
 * (staff only). Doctors aren't CRM contacts — they're read live from their
 * accounts — so nothing here creates or changes contact records.
 *
 * Emails to doctors are kept in the CRM messages table with
 * contact_id = 0 and kind = 'doctor' (to_email identifies the doctor), so
 * they never appear in a patient's history or in the CRM reports, and the
 * group ones show in the Emails tab like any other group email.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Crm_Doctors
 */
class Crm_Doctors {

	/** dak_crm_messages.kind for emails to doctors. */
	const KIND = 'doctor';

	/** Most doctors in one group email (the list is never this long). */
	const MAX = 1000;

	/**
	 * Active doctors (approved, not deactivated): the same rule as every
	 * public doctor list, so a pending or rejected sign-up isn't emailed.
	 *
	 * @return \WP_User[]
	 */
	private static function users() {
		$query = new \WP_User_Query(
			array(
				'role'       => Roles::DOCTOR_ROLE,
				'orderby'    => 'display_name',
				'number'     => self::MAX,
				'meta_query' => Appointments::public_doctor_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- no better lookup available.
			)
		);

		return $query->get_results();
	}

	/**
	 * One active doctor, or null.
	 *
	 * @param int $doctor_id User ID.
	 * @return \WP_User|null
	 */
	public static function find( $doctor_id ) {
		$doctor_id = (int) $doctor_id;

		return Appointments::is_active_doctor( $doctor_id ) ? get_userdata( $doctor_id ) : null;
	}

	/** "Dr. Sara Ahmed". */
	public static function name( \WP_User $user ) {
		$name = trim( $user->first_name . ' ' . $user->last_name );
		$name = Doctor_Name::clean( '' !== $name ? $name : $user->display_name );

		return '' !== $name ? 'Dr. ' . $name : $user->user_email;
	}

	private static function photo( $user_id ) {
		$picture_id = (int) get_user_meta( $user_id, 'doctor_ak_profile_picture_id', true );
		$url        = $picture_id > 0 ? wp_get_attachment_image_url( $picture_id, 'thumbnail' ) : '';

		return $url ? $url : get_avatar_url( $user_id, array( 'size' => 96 ) );
	}

	private static function specialties( $user_id ) {
		static $all = null;

		if ( null === $all ) {
			$all = Specializations::get_all();
		}

		$out = array();

		foreach ( (array) get_user_meta( $user_id, 'doctor_ak_specializations', true ) as $slug ) {
			if ( is_string( $slug ) && isset( $all[ $slug ] ) ) {
				$out[] = $all[ $slug ];
			}
		}

		return $out;
	}

	/**
	 * When each doctor address was last emailed from the CRM, and how often.
	 *
	 * @return array email (lower case) => { at, count }
	 */
	private static function email_stats() {
		global $wpdb;

		if ( ! Crm::tables_ready() ) {
			return array();
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT LOWER( to_email ) AS email, MAX( sent_at ) AS at, COUNT(*) AS n FROM ' . Crm::table( Crm_Email::T_MESSAGES ) . " WHERE kind = %s AND status = 'sent' GROUP BY LOWER( to_email )", self::KIND ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$out  = array();

		foreach ( $rows ? $rows : array() as $r ) {
			$out[ $r['email'] ] = array(
				'at'    => (string) $r['at'],
				'count' => (int) $r['n'],
			);
		}

		return $out;
	}

	/**
	 * A doctor shaped for the list.
	 *
	 * @param \WP_User $user    Doctor.
	 * @param array    $clinics Their clinics (Clinics::get_for_doctors()).
	 * @param array    $stats   email_stats().
	 * @return array
	 */
	private static function shape( \WP_User $user, array $clinics, array $stats ) {
		$names = array();
		$video = false;

		foreach ( $clinics as $clinic ) {
			if ( Clinics::TYPE_VIDEO === $clinic['type'] ) {
				$video = true;
				continue;
			}

			$label = '' !== $clinic['name'] ? $clinic['name'] : $clinic['address'];

			if ( '' !== $label && ! in_array( $label, $names, true ) ) {
				$names[] = $label;
			}
		}

		$email = (string) $user->user_email;
		$key   = strtolower( $email );
		$phone = (string) get_user_meta( $user->ID, 'doctor_ak_phone_number', true );

		return array(
			'id'          => (int) $user->ID,
			'name'        => self::name( $user ),
			'photo'       => self::photo( $user->ID ),
			'specialties' => self::specialties( $user->ID ),
			'email'       => $email,
			'hasEmail'    => (bool) is_email( $email ),
			'phone'       => '' !== $phone ? Phone::format_display( $phone ) : '',
			'clinics'     => $names,
			'video'       => $video,
			'lastEmailed' => isset( $stats[ $key ] ) ? $stats[ $key ]['at'] : '',
			'emailCount'  => isset( $stats[ $key ] ) ? $stats[ $key ]['count'] : 0,
			'profileUrl'  => Doctor_Pages::url( $user->ID ),
		);
	}

	/**
	 * Every active doctor, for the Doctors view.
	 *
	 * @return array[]
	 */
	public static function all() {
		$users   = self::users();
		$clinics = Clinics::get_for_doctors( wp_list_pluck( $users, 'ID' ) );
		$stats   = self::email_stats();
		$out     = array();

		foreach ( $users as $user ) {
			$out[] = self::shape( $user, isset( $clinics[ $user->ID ] ) ? $clinics[ $user->ID ] : array(), $stats );
		}

		usort(
			$out,
			function ( $a, $b ) {
				return strcasecmp( Doctor_Name::clean( $a['name'] ), Doctor_Name::clean( $b['name'] ) );
			}
		);

		return $out;
	}

	/**
	 * One doctor with their CRM email history, for the side panel.
	 *
	 * @param int $doctor_id User ID.
	 * @return array|null
	 */
	public static function detail( $doctor_id ) {
		$user = self::find( $doctor_id );

		if ( ! $user ) {
			return null;
		}

		$out            = self::shape( $user, Clinics::get_for_doctor( $user->ID ), self::email_stats() );
		$out['history'] = Crm_Email::doctor_history( $user->user_email );

		return $out;
	}

	/**
	 * A doctor as a contact-like array for Crm_Email (merge fields, sending).
	 *
	 * @param \WP_User $user Doctor.
	 * @return array
	 */
	public static function contact( \WP_User $user ) {
		return array(
			'id'                => 0,
			'user_id'           => (int) $user->ID,
			'name'              => self::name( $user ),
			'last_name'         => Doctor_Name::clean( (string) $user->last_name ),
			'email'             => (string) $user->user_email,
			'email_norm'        => is_email( $user->user_email ) ? Crm::norm_email( $user->user_email ) : '',
			'last_visit'        => '',
			'next_appointment'  => '',
			'marketing_opt_out' => null,
			'is_doctor'         => true,
		);
	}

	/**
	 * The active doctor with this address, as a contact (queued group
	 * emails), or null when they're gone, deactivated or changed address.
	 *
	 * @param string $email Address the email was queued for.
	 * @return array|null
	 */
	public static function contact_by_email( $email ) {
		$user = get_user_by( 'email', (string) $email );

		return $user && Appointments::is_active_doctor( (int) $user->ID ) ? self::contact( $user ) : null;
	}

	/**
	 * Doctor's name for an address (the Emails tab's recipient list).
	 *
	 * @param string $email Address.
	 * @return string '' when no doctor has it any more.
	 */
	public static function name_by_email( $email ) {
		$user = get_user_by( 'email', (string) $email );

		return $user && in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true ) ? self::name( $user ) : '';
	}

	/**
	 * Who a doctors' group email goes to: the chosen doctors, or all.
	 *
	 * @param int[] $ids Chosen doctor IDs (empty = every active doctor).
	 * @return array[] Contacts.
	 */
	public static function audience( array $ids ) {
		$users = array();

		if ( $ids ) {
			foreach ( array_slice( array_unique( array_map( 'intval', $ids ) ), 0, self::MAX ) as $id ) {
				$user = self::find( $id );

				if ( $user ) {
					$users[] = $user;
				}
			}
		} else {
			$users = self::users();
		}

		return array_map( array( __CLASS__, 'contact' ), $users );
	}
}
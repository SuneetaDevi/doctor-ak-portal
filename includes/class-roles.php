<?php
/**
 * Registers and manages the custom user roles used by the plugin.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Roles
 *
 * Defines the "doctor", "patient", and "receptionist" roles and their
 * capabilities. Capabilities are namespaced with the `doctor_ak_` prefix to
 * avoid collisions with other plugins/themes.
 */
class Roles {

	/**
	 * Doctor role slug.
	 *
	 * @var string
	 */
	const DOCTOR_ROLE = 'doctor';

	/**
	 * Patient role slug.
	 *
	 * @var string
	 */
	const PATIENT_ROLE = 'patient';

	/**
	 * Receptionist role slug — front-desk staff added by an administrator
	 * (no public self-registration). Logs in like a doctor/patient but is
	 * routed to a cut-down view of the admin dashboard: full management of
	 * Doctor and Patient accounts, Services, Doctor Sessions/clinic
	 * locations, and Appointments (create/edit/cancel/reschedule/mark
	 * paid). Billing/Revenue, Encounters, Video Consultation pricing,
	 * Doctor Requests, Roles & Permissions, Locations, and the Receptionist
	 * staff-account list itself stay administrator-only.
	 *
	 * @var string
	 */
	const RECEPTIONIST_ROLE = 'receptionist';

	/**
	 * Lab staff role slug — a partner lab's own login, added by an
	 * administrator (Dashboard → Labs). Linked to one lab (user meta, see
	 * Lab_Staff) and routed to the separate [lab_portal]: that lab's
	 * bookings (collect, record payment, upload results), its reviews and
	 * payouts, and proposed changes to its details, hours and prices, which
	 * an administrator approves before they go live.
	 *
	 * @var string
	 */
	const LAB_ROLE = 'lab_staff';

	/**
	 * A deleted patient (soft delete): no capabilities, can't log in, and —
	 * because every patient list/count queries the patient role — drops out
	 * of all of them. Restoring puts the patient role back.
	 *
	 * @var string
	 */
	const ARCHIVED_PATIENT_ROLE = 'dak_archived_patient';

	/**
	 * Option name tracking which version of the role definitions below is
	 * currently applied.
	 *
	 * @var string
	 */
	const ROLES_VERSION_OPTION = 'dak_roles_version';

	/**
	 * Current role definitions version. Bump this whenever a role's
	 * capabilities change (or a role is added/removed) so maybe_upgrade()
	 * re-syncs it on sites that already had the plugin active.
	 *
	 * @var string
	 */
	const ROLES_VERSION = '1.4.0'; // 1.3.0: Lab staff. 1.4.0: Archived patient.

	/**
	 * Registers the plugin roles, or refreshes their capabilities if the
	 * roles already exist (e.g. after a plugin update adds new capabilities).
	 *
	 * @return void
	 */
	public static function add_roles() {
		self::add_or_update_role( self::DOCTOR_ROLE, __( 'Doctor', 'doctor-ak-portal' ), self::doctor_capabilities() );
		self::add_or_update_role( self::PATIENT_ROLE, __( 'Patient', 'doctor-ak-portal' ), self::patient_capabilities() );
		self::add_or_update_role( self::RECEPTIONIST_ROLE, __( 'Receptionist', 'doctor-ak-portal' ), self::receptionist_capabilities() );
		self::add_or_update_role( self::LAB_ROLE, __( 'Lab staff', 'doctor-ak-portal' ), self::lab_capabilities() );
		self::add_or_update_role( self::ARCHIVED_PATIENT_ROLE, __( 'Archived patient', 'doctor-ak-portal' ), array() );
	}

	/**
	 * Safety net for sites where the plugin was already active when the
	 * Receptionist role (or a capability change) was introduced: activation
	 * hooks only fire on (re)activation, so an in-place file update (no
	 * deactivate/reactivate) would otherwise never create/update roles.
	 * Cheap to check on every request (a single autoloaded option
	 * comparison); only re-syncs roles when the stored version doesn't match.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::ROLES_VERSION === get_option( self::ROLES_VERSION_OPTION ) ) {
			return;
		}

		self::add_roles();
		update_option( self::ROLES_VERSION_OPTION, self::ROLES_VERSION );
	}

	/**
	 * Removes the plugin roles.
	 *
	 * Users previously assigned these roles are not deleted; WordPress
	 * simply leaves them without a role, consistent with core behaviour
	 * when a role is removed.
	 *
	 * @return void
	 */
	public static function remove_roles() {
		remove_role( self::DOCTOR_ROLE );
		remove_role( self::PATIENT_ROLE );
		remove_role( self::RECEPTIONIST_ROLE );
		remove_role( self::LAB_ROLE );
		remove_role( self::ARCHIVED_PATIENT_ROLE );
	}

	/**
	 * Creates a role if it does not exist, or synchronises its capabilities
	 * if it already does.
	 *
	 * @param string $role         Role slug.
	 * @param string $display_name Human readable role name.
	 * @param array  $capabilities Map of capability => bool.
	 * @return void
	 */
	private static function add_or_update_role( $role, $display_name, array $capabilities ) {
		$existing_role = get_role( $role );

		if ( null === $existing_role ) {
			add_role( $role, $display_name, $capabilities );
			return;
		}

		foreach ( $capabilities as $capability => $granted ) {
			if ( $granted ) {
				$existing_role->add_cap( $capability );
			} else {
				$existing_role->remove_cap( $capability );
			}
		}
	}

	/**
	 * Capabilities granted to the Doctor role.
	 *
	 * @return array
	 */
	public static function doctor_capabilities() {
		return array(
			'read'                          => true,
			'upload_files'                  => true,
			'doctor_ak_view_dashboard'      => true,
			'doctor_ak_manage_profile'      => true,
			'doctor_ak_manage_availability' => true,
		);
	}

	/**
	 * Capabilities granted to the Patient role.
	 *
	 * @return array
	 */
	public static function patient_capabilities() {
		return array(
			'read'                     => true,
			'upload_files'             => true,
			'doctor_ak_view_dashboard' => true,
			'doctor_ak_manage_profile' => true,
		);
	}

	/**
	 * Capabilities granted to the Lab staff role — just enough to log in and
	 * upload results; everything else is checked against their own lab.
	 *
	 * @return array
	 */
	public static function lab_capabilities() {
		return array(
			'read'         => true,
			'upload_files' => true,
		);
	}

	/**
	 * Capabilities granted to the Receptionist role.
	 *
	 * @return array
	 */
	public static function receptionist_capabilities() {
		return array(
			'read'                        => true,
			'doctor_ak_view_dashboard'    => true,
			'doctor_ak_view_directory'    => true,
			'doctor_ak_manage_payments'   => true,
			'doctor_ak_manage_clinics'    => true,
			'doctor_ak_manage_users'      => true,
			'doctor_ak_manage_services'   => true,
			'doctor_ak_manage_appointments' => true,
		);
	}
}

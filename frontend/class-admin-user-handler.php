<?php
/**
 * AJAX handlers backing the [admin_dashboard] Users (Doctors/Patients) table.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Authentication;
use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Clinics;
use DoctorAKPortal\Includes\Doctor_Awards;
use DoctorAKPortal\Includes\Doctor_Gender;
use DoctorAKPortal\Includes\Doctor_Keywords;
use DoctorAKPortal\Includes\Locations;
use DoctorAKPortal\Includes\Patient_Age;
use DoctorAKPortal\Includes\Phone;
use DoctorAKPortal\Includes\Profile_Picture_Uploader;
use DoctorAKPortal\Includes\Revenue_Split;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Services;
use DoctorAKPortal\Includes\Specializations;
use DoctorAKPortal\Includes\Video_Pricing;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_User_Handler
 *
 * Every endpoint here re-checks `manage_options` (or, where granted,
 * `doctor_ak_manage_users` for a Receptionist) independently of the
 * dashboard page gate in Admin_Dashboard, since AJAX endpoints are
 * reachable directly regardless of which page rendered the form. A
 * Receptionist caller is additionally restricted to Doctor/Patient target
 * accounts only — never Receptionist or Administrator accounts — to
 * prevent privilege escalation via a directly-posted request.
 */
class Admin_User_Handler {

	/**
	 * Profile picture upload service.
	 *
	 * @var Profile_Picture_Uploader
	 */
	private $profile_picture_uploader;

	/**
	 * Sets up collaborators.
	 *
	 * @param Profile_Picture_Uploader $profile_picture_uploader Upload service.
	 */
	public function __construct( Profile_Picture_Uploader $profile_picture_uploader ) {
		$this->profile_picture_uploader = $profile_picture_uploader;
	}

	/**
	 * AJAX handler: uploads a doctor/patient's profile picture immediately.
	 * When editing an existing account (`user_id` > 0) the attachment is
	 * owned by that user right away; when adding a brand-new account
	 * (`user_id` = 0, not created yet) it's uploaded unclaimed and
	 * transferred to the new account once handle_save_user() creates it —
	 * same two-step dance Registration_Handler uses for guest uploads.
	 *
	 * @return void
	 */
	public function handle_upload_profile_picture() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( empty( $_FILES['profile_picture'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file was received.', 'doctor-ak-portal' ) ) );
		}

		$user_id       = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$attachment_id = $this->profile_picture_uploader->upload( $_FILES['profile_picture'], $user_id );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'attachment_id' => $attachment_id,
				'url'           => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * AJAX handler: creates a new doctor/patient account, or updates an
	 * existing one when `user_id` is present.
	 *
	 * @return void
	 */
	public function handle_save_user() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$is_admin_caller = current_user_can( 'manage_options' );

		if ( ! $is_admin_caller && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$errors  = array();

		$first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$password   = isset( $_POST['password'] ) ? (string) $_POST['password'] : '';

		if ( '' === $first_name ) {
			$errors['first_name'] = __( 'First name is required.', 'doctor-ak-portal' );
		}

		if ( '' === $email || ! is_email( $email ) ) {
			$errors['email'] = __( 'Please provide a valid email address.', 'doctor-ak-portal' );
		}

		$existing_user = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;

		if ( $user_id > 0 && ! $existing_user ) {
			wp_send_json_error( array( 'message' => __( 'That account no longer exists.', 'doctor-ak-portal' ) ) );
		}

		// Patients/receptionists have no specialization field at all — only
		// require/save it for doctors (existing doctor being edited, or a
		// brand-new account whose role was explicitly posted as 'doctor').
		if ( $existing_user ) {
			$existing_roles = (array) $existing_user->roles;

			if ( in_array( Roles::DOCTOR_ROLE, $existing_roles, true ) ) {
				$target_role = Roles::DOCTOR_ROLE;
			} elseif ( in_array( Roles::RECEPTIONIST_ROLE, $existing_roles, true ) ) {
				$target_role = Roles::RECEPTIONIST_ROLE;
			} else {
				$target_role = Roles::PATIENT_ROLE;
			}
		} else {
			$target_role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';
		}

		// A Receptionist (doctor_ak_manage_users, not manage_options) may only
		// ever create/edit Doctor or Patient accounts — never a Receptionist
		// or Administrator account, which would be a privilege escalation.
		if ( ! $is_admin_caller && ! in_array( $target_role, array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$is_for_doctor = Roles::DOCTOR_ROLE === $target_role;

		$qualification              = '';
		$short_description          = '';
		$expertise                  = '';
		$years_experience           = null;
		$gender                     = '';
		$awards                     = array();
		$clinic_fields_list         = array();
		$specializations            = array();
		$keywords                   = array();
		$video_consultation_allowed = true;
		$revenue_split_fields       = array();

		if ( $is_for_doctor ) {
			$qualification = isset( $_POST['qualification'] ) ? sanitize_text_field( wp_unslash( $_POST['qualification'] ) ) : '';

			if ( '' === $qualification ) {
				$errors['qualification'] = __( 'Please provide the doctor\'s qualification(s), e.g. MBBS, FCPS.', 'doctor-ak-portal' );
			}

			$years_experience = isset( $_POST['years_experience'] ) && '' !== $_POST['years_experience']
				? absint( wp_unslash( $_POST['years_experience'] ) )
				: null;

			if ( null === $years_experience || $years_experience > 80 ) {
				$errors['years_experience'] = __( 'Please provide a valid number of years of experience.', 'doctor-ak-portal' );
			}

			$gender = Doctor_Gender::sanitize_from_request();

			// Optional — unlike the patient/receptionist phone field (always
			// required), a blank submission here just means "no phone on
			// file yet" rather than an error. The field is always pre-filled
			// with whatever's already stored (see admin-user-form-screen.php),
			// so a blank submission also correctly represents an admin
			// explicitly clearing it, not an accidentally-skipped field.
			$doctor_phone_number    = '';
			$posted_phone_number_raw = isset( $_POST['phone_number'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['phone_number'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash() applied above before preg_replace().

			if ( '' !== $posted_phone_number_raw ) {
				$doctor_phone_number = Phone::sanitize_from_request(
					isset( $_POST['phone_country_code'] ) ? wp_unslash( $_POST['phone_country_code'] ) : '',
					wp_unslash( $_POST['phone_number'] )
				);

				if ( is_wp_error( $doctor_phone_number ) ) {
					$errors['phone_number'] = $doctor_phone_number->get_error_message();
					$doctor_phone_number     = '';
				}
			}

			$country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
			$city    = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
			$area    = isset( $_POST['area'] ) ? sanitize_text_field( wp_unslash( $_POST['area'] ) ) : '';

			if ( '' === $country || ! Locations::is_valid_country( $country ) ) {
				$errors['country'] = __( "Please select the doctor's country.", 'doctor-ak-portal' );
			} elseif ( '' === $city || ! Locations::is_valid_city( $country, $city ) ) {
				$errors['city'] = __( "Please select the doctor's city.", 'doctor-ak-portal' );
			} elseif ( ! Locations::is_valid_area_choice( $country, $city, $area ) ) {
				$errors['area'] = __( "Please select the doctor's area.", 'doctor-ak-portal' );
			}

			$short_description = isset( $_POST['short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['short_description'] ) ) : '';

			// wp_kses_post() (not sanitize_textarea_field()) since this field
			// is now a rich-text editor — keeps safe formatting tags
			// (bold/italic/lists/links/paragraphs), strips anything else.
			$expertise = isset( $_POST['expertise'] ) ? wp_kses_post( wp_unslash( $_POST['expertise'] ) ) : '';
			$awards    = Doctor_Awards::sanitize_from_request( $errors );

			$video_consultation_allowed = isset( $_POST['video_consultation_allowed'] );

			// Specializations not in the canonical dropdown are allowed here
			// (admin-added custom tags, see doctor-ak-registration.js's
			// initMultiSelect( ..., { allowCustom: true } )) — this endpoint
			// is manage_options-gated, unlike doctor self-registration/
			// self-edit, which still only accept the canonical list.
			$specializations = array();

			if ( isset( $_POST['specializations'] ) && is_array( $_POST['specializations'] ) ) {
				foreach ( wp_unslash( $_POST['specializations'] ) as $raw ) {
					$raw  = (string) $raw;
					$slug = sanitize_key( $raw );

					if ( Specializations::is_valid( $slug ) ) {
						$specializations[] = $slug;
						continue;
					}

					$custom = sanitize_text_field( $raw );

					if ( '' !== $custom ) {
						$specializations[] = $custom;
					}
				}

				$specializations = array_values( array_unique( $specializations ) );
			}

			if ( empty( $specializations ) ) {
				$errors['specializations'] = __( 'Please select at least one specialization.', 'doctor-ak-portal' );
			}

			// Procedure/condition search keywords — always free text (there's
			// no canonical list to fall back to the way Specializations has),
			// grown site-wide by Doctor_Keywords::remember() below once this
			// save actually succeeds.
			$keywords = array();

			if ( isset( $_POST['keywords'] ) && is_array( $_POST['keywords'] ) ) {
				foreach ( wp_unslash( $_POST['keywords'] ) as $raw_keyword ) {
					$keyword = sanitize_text_field( (string) $raw_keyword );

					if ( '' !== $keyword ) {
						$keywords[] = $keyword;
					}
				}

				$keywords = array_values( array_unique( $keywords ) );
			}

			// Optional "align to clinics" — only attempted for whichever
			// clinics were actually picked from the master Clinic_Locations
			// list, so leaving it unset (the common case when the doctor
			// already has clinics, or will be aligned later from the Doctor
			// Sessions section) is never an error. Each picked clinic becomes
			// its own Clinics row below, once the account itself is saved.
			$posted_clinic_location_ids = isset( $_POST['clinic_location_ids'] ) && is_array( $_POST['clinic_location_ids'] )
				? array_unique( array_map( 'absint', wp_unslash( $_POST['clinic_location_ids'] ) ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash() applied above before array_map().
				: array();

			// Weekly Hours per selected clinic, from the onboarding form's
			// dynamically-built grid (see doctor-ak-onboarding-sessions.js) —
			// keyed by clinic_location_id, same shape
			// Clinics::sanitize_sessions_from_request() already expects.
			// Missing/invalid falls back to every period closed rather than
			// blocking the whole save, since hours can always be set later
			// from the Doctor Sessions tab.
			$posted_clinic_sessions = isset( $_POST['clinic_sessions'] ) && is_array( $_POST['clinic_sessions'] ) ? $_POST['clinic_sessions'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Clinics::sanitize_sessions_from_request() unslashes/sanitizes each field itself.

			// Which existing Clinics row (if any) each clinic_location_id's
			// card corresponds to — '0' for a clinic being aligned for the
			// first time. Lets a re-save of an already-onboarded doctor
			// update their existing row instead of creating a duplicate one
			// (see doctor-ak-onboarding-sessions.js's hidden clinic_row_id[] field).
			$posted_clinic_row_ids = isset( $_POST['clinic_row_id'] ) && is_array( $_POST['clinic_row_id'] ) ? $_POST['clinic_row_id'] : array();

			foreach ( $posted_clinic_location_ids as $posted_clinic_location_id ) {
				if ( $posted_clinic_location_id <= 0 ) {
					continue;
				}

				$clinic_location = Clinic_Locations::find( $posted_clinic_location_id );

				if ( ! $clinic_location ) {
					$errors['clinic_location_ids'] = __( 'One of the chosen clinics could not be found.', 'doctor-ak-portal' );
					continue;
				}

				$clinic_fields = Clinics::sanitize_clinic_fields_from_request(
					array(
						'name'               => $clinic_location['name'],
						'address'            => $clinic_location['address'],
						'country'            => $clinic_location['country'],
						'city'               => $clinic_location['city'],
						'area'               => $clinic_location['area'],
						'phone'              => $clinic_location['phone'],
						'clinic_location_id' => $posted_clinic_location_id,
					),
					Clinics::TYPE_PHYSICAL,
					true // Location comes from the master clinic, not this form.
				);

				if ( is_wp_error( $clinic_fields ) ) {
					$errors['clinic_location_ids'] = $clinic_fields->get_error_message();
					continue;
				}

				$posted_sessions_for_clinic = isset( $posted_clinic_sessions[ $posted_clinic_location_id ] ) && is_array( $posted_clinic_sessions[ $posted_clinic_location_id ] )
					? $posted_clinic_sessions[ $posted_clinic_location_id ]
					: array();

				$clinic_sessions = Clinics::sanitize_sessions_from_request( $posted_sessions_for_clinic );

				if ( is_wp_error( $clinic_sessions ) ) {
					$errors['clinic_sessions'] = $clinic_sessions->get_error_message();
					$clinic_sessions           = Clinics::empty_sessions();
				}

				$clinic_fields_list[] = array(
					'row_id'   => isset( $posted_clinic_row_ids[ $posted_clinic_location_id ] ) ? absint( $posted_clinic_row_ids[ $posted_clinic_location_id ] ) : 0,
					'fields'   => $clinic_fields,
					'sessions' => $clinic_sessions,
				);
			}

			// Video Consultation Hours, from the onboarding form's always-
			// present video sessions card (see doctor-ak-onboarding-sessions.js)
			// — a doctor has at most one video clinic row, keyed by the
			// hidden video_clinic_row_id field rather than a clinic_location_id
			// (video has no physical location to align to). Saved
			// unconditionally, independent of the "Allow this doctor to offer
			// video consultations" checkbox above, so hours already set stay
			// intact if that's ever toggled off and back on later.
			$posted_video_sessions = isset( $_POST['video_sessions'] ) && is_array( $_POST['video_sessions'] ) ? $_POST['video_sessions'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Clinics::sanitize_sessions_from_request() unslashes/sanitizes each field itself.
			$video_sessions        = Clinics::sanitize_sessions_from_request( $posted_video_sessions );

			if ( is_wp_error( $video_sessions ) ) {
				$errors['video_sessions'] = $video_sessions->get_error_message();
				$video_sessions           = Clinics::empty_sessions();
			}

			$video_clinic_row_id = isset( $_POST['video_clinic_row_id'] ) ? absint( wp_unslash( $_POST['video_clinic_row_id'] ) ) : 0;

			$video_clinic_fields = Clinics::sanitize_clinic_fields_from_request(
				array( 'name' => __( 'Video Consultation', 'doctor-ak-portal' ) ),
				Clinics::TYPE_VIDEO
			);
		} else {
			$phone_number = Phone::sanitize_from_request(
				isset( $_POST['phone_country_code'] ) ? wp_unslash( $_POST['phone_country_code'] ) : '',
				isset( $_POST['phone_number'] ) ? wp_unslash( $_POST['phone_number'] ) : ''
			);

			if ( is_wp_error( $phone_number ) ) {
				$errors['phone_number'] = $phone_number->get_error_message();
			}

			// Only a patient's own appointments show an age (see
			// Appointments::admin_row_data()) — a receptionist account has
			// no such use for a date of birth, so this only applies there.
			if ( Roles::PATIENT_ROLE === $target_role ) {
				$date_of_birth = Patient_Age::sanitize_from_request( isset( $_POST['date_of_birth'] ) ? wp_unslash( $_POST['date_of_birth'] ) : '' );

				if ( is_wp_error( $date_of_birth ) ) {
					$errors['date_of_birth'] = $date_of_birth->get_error_message();
				}
			}
		}

		// Optional "add/edit services" repeater from the onboarding form
		// (see doctor-ak-services-editor.js) — one row per non-empty name,
		// each either updating its existing row (service_id > 0) or
		// creating a new one, once the doctor account itself is saved. This
		// form has no Active toggle of its own (kept lean for onboarding),
		// so an existing row keeps whatever active/inactive state it
		// already had; only a brand-new row defaults to active.
		$services_to_create = array();

		if ( $is_for_doctor ) {
			$posted_service_ids         = isset( $_POST['service_id'] ) && is_array( $_POST['service_id'] ) ? $_POST['service_id'] : array();
			$posted_service_row_keys    = isset( $_POST['service_row_key'] ) && is_array( $_POST['service_row_key'] ) ? $_POST['service_row_key'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- looked up (not output) below, and only ever used as an array key into $posted_service_clinic_ids.
			$posted_service_names       = isset( $_POST['service_name'] ) && is_array( $_POST['service_name'] ) ? $_POST['service_name'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Services::sanitize_fields_from_request() unslashes/sanitizes each field itself.
			$posted_service_categories  = isset( $_POST['service_category'] ) && is_array( $_POST['service_category'] ) ? $_POST['service_category'] : array();
			$posted_service_charges     = isset( $_POST['service_charge'] ) && is_array( $_POST['service_charge'] ) ? $_POST['service_charge'] : array();
			$posted_service_durations   = isset( $_POST['service_duration_minutes'] ) && is_array( $_POST['service_duration_minutes'] ) ? $_POST['service_duration_minutes'] : array();
			// The doctor's share (%) of each service — see Revenue_Split::service_share_percent().
			$posted_service_shares      = isset( $_POST['service_share_percent'] ) && is_array( $_POST['service_share_percent'] ) ? $_POST['service_share_percent'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Revenue_Split::sanitize_share_percent() unslashes/validates each value.
			// { row_key => { clinic_location_id => percent } } — a service's
			// own share at specific clinics; blank = use the row's share.
			$posted_service_clinic_shares = isset( $_POST['service_clinic_shares'] ) && is_array( $_POST['service_clinic_shares'] ) ? $_POST['service_clinic_shares'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs absint()'d/re-validated and values run through Revenue_Split::sanitize_share_percent() below.
			// { row_key => [clinic_location_id, ...] } — which clinics each
			// row's "Available at" checkboxes had checked (see
			// doctor-ak-services-editor.js); a row with none checked means
			// "every clinic this doctor practices at", not "no clinics".
			$posted_service_clinic_ids  = isset( $_POST['service_clinic_ids'] ) && is_array( $_POST['service_clinic_ids'] ) ? $_POST['service_clinic_ids'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every ID absint()'d and re-validated against Clinic_Locations::find() below before use.

			foreach ( $posted_service_names as $dak_service_row_index => $posted_service_name ) {
				if ( '' === trim( (string) $posted_service_name ) ) {
					continue;
				}

				$posted_service_id = isset( $posted_service_ids[ $dak_service_row_index ] ) ? absint( $posted_service_ids[ $dak_service_row_index ] ) : 0;
				$existing_service  = $posted_service_id > 0 ? Services::find( $posted_service_id ) : null;

				$service_fields = Services::sanitize_fields_from_request(
					array(
						'name'             => $posted_service_name,
						'category'         => isset( $posted_service_categories[ $dak_service_row_index ] ) ? $posted_service_categories[ $dak_service_row_index ] : '',
						'charge'           => isset( $posted_service_charges[ $dak_service_row_index ] ) ? $posted_service_charges[ $dak_service_row_index ] : 0,
						'duration_minutes' => isset( $posted_service_durations[ $dak_service_row_index ] ) ? $posted_service_durations[ $dak_service_row_index ] : 0,
						'active'           => $existing_service ? $existing_service['active'] : true,
						// This onboarding repeater has no "Requires a doctor"
						// toggle of its own (kept lean, same as Active above) —
						// an existing row keeps whatever it already had, and a
						// brand-new one defaults to requiring a doctor (the
						// admin/doctor-facing forms' own default too).
						'requires_doctor'  => $existing_service ? $existing_service['requires_doctor'] : true,
					)
				);

				if ( is_wp_error( $service_fields ) ) {
					$errors['services'] = $service_fields->get_error_message();
					continue;
				}

				// Set directly on the sanitized $fields (rather than routed
				// through sanitize_fields_from_request()'s own
				// 'has_portfolio_fields' gate, which bundles clinic_charges
				// together with description/keywords) — this repeater has no
				// description/keywords fields of its own, and gating on that
				// marker here would make every save blank out whatever
				// description an admin had already set on this service from
				// the separate Services section. Always set, even empty:
				// Services::update() writes it whenever the key is merely
				// present, so a deliberate "every box unchecked" needs to
				// arrive as an explicit empty array here, not be left unset.
				$dak_row_key             = isset( $posted_service_row_keys[ $dak_service_row_index ] ) ? sanitize_text_field( wp_unslash( $posted_service_row_keys[ $dak_service_row_index ] ) ) : '';
				$dak_row_clinic_ids      = isset( $posted_service_clinic_ids[ $dak_row_key ] ) && is_array( $posted_service_clinic_ids[ $dak_row_key ] ) ? array_map( 'absint', wp_unslash( $posted_service_clinic_ids[ $dak_row_key ] ) ) : array();
				$dak_row_clinic_charges  = array();

				foreach ( $dak_row_clinic_ids as $dak_clinic_location_id ) {
					if ( $dak_clinic_location_id > 0 && Clinic_Locations::find( $dak_clinic_location_id ) ) {
						$dak_row_clinic_charges[ $dak_clinic_location_id ] = number_format( (float) $service_fields['charge'], 2, '.', '' );
					}
				}

				$service_fields['clinic_charges'] = $dak_row_clinic_charges;

				$dak_share = Revenue_Split::sanitize_share_percent( isset( $posted_service_shares[ $dak_service_row_index ] ) ? $posted_service_shares[ $dak_service_row_index ] : '' );

				if ( is_wp_error( $dak_share ) ) {
					$errors['services'] = sprintf( /* translators: 1: service name, 2: error message. */ __( '%1$s: %2$s', 'doctor-ak-portal' ), $service_fields['name'], $dak_share->get_error_message() );
					continue;
				}

				$service_fields['doctor_share_percent'] = $dak_share;

				$dak_clinic_shares = array();
				$dak_share_error   = null;

				if ( isset( $posted_service_clinic_shares[ $dak_row_key ] ) && is_array( $posted_service_clinic_shares[ $dak_row_key ] ) ) {
					foreach ( $posted_service_clinic_shares[ $dak_row_key ] as $dak_clinic_location_id => $dak_raw_clinic_share ) {
						$dak_clinic_location_id = absint( $dak_clinic_location_id );
						$dak_clinic_share       = Revenue_Split::sanitize_share_percent( $dak_raw_clinic_share );

						if ( is_wp_error( $dak_clinic_share ) ) {
							$dak_share_error = $dak_clinic_share;
							break;
						}

						if ( null !== $dak_clinic_share && $dak_clinic_location_id > 0 && in_array( $dak_clinic_location_id, $posted_clinic_location_ids, true ) ) {
							$dak_clinic_shares[ $dak_clinic_location_id ] = $dak_clinic_share;
						}
					}
				}

				if ( $dak_share_error ) {
					$errors['services'] = sprintf( /* translators: 1: service name, 2: error message. */ __( '%1$s: %2$s', 'doctor-ak-portal' ), $service_fields['name'], $dak_share_error->get_error_message() );
					continue;
				}

				$service_fields['clinic_shares'] = $dak_clinic_shares;

				$services_to_create[] = array(
					'id'     => $posted_service_id,
					'fields' => $service_fields,
				);
			}

			// Every doctor has an "OPD Consultation" service. The form always
			// posts it as a fixed first row; this covers anything else (an
			// old cached form, a hand-crafted request) — added unpriced, with
			// an existing doctor's own OPD row counting too.
			$has_opd = false;

			foreach ( $services_to_create as $dak_entry ) {
				$has_opd = $has_opd || Services::is_default_opd( $dak_entry['fields']['name'] );
			}

			if ( ! $has_opd && $existing_user ) {
				foreach ( Services::get_for_doctor( $existing_user->ID ) as $dak_existing ) {
					$has_opd = $has_opd || Services::is_default_opd( $dak_existing['name'] );
				}
			}

			if ( ! $has_opd ) {
				$opd_fields = Services::sanitize_fields_from_request(
					array(
						'name'             => Services::DEFAULT_OPD_NAME,
						'charge'           => 0,
						'duration_minutes' => 0,
						'active'           => true,
						'requires_doctor'  => true,
					)
				);

				$opd_fields['clinic_charges'] = array();
				$services_to_create[]         = array(
					'id'     => 0,
					'fields' => $opd_fields,
				);
			}
		}

		// The Services step's default "Video Consultation" row sets the
		// doctor's video fee (Video_Pricing). Only while video consultations
		// are allowed — the row (and its field) is disabled otherwise — and a
		// blank field leaves the current fee unchanged.
		$video_price = null;

		if ( $is_for_doctor && $video_consultation_allowed && isset( $_POST['video_price'] ) && '' !== trim( (string) wp_unslash( $_POST['video_price'] ) ) ) {
			$posted_video_price = wp_unslash( $_POST['video_price'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a number just below.

			if ( ! is_numeric( $posted_video_price ) || (float) $posted_video_price < 0 ) {
				$errors['video_price'] = __( 'Please enter a valid video consultation fee.', 'doctor-ak-portal' );
			} else {
				$video_price = number_format( (float) $posted_video_price, 2, '.', '' );
			}
		}

		// The Video Consultation row's doctor share (%); blank leaves it as is.
		$video_share_percent = null;

		if ( $is_for_doctor && $video_consultation_allowed && isset( $_POST['video_share_percent'] ) ) {
			$video_share_percent = Revenue_Split::sanitize_share_percent( $_POST['video_share_percent'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- unslashed and validated as a 0-100 number there.

			if ( is_wp_error( $video_share_percent ) ) {
				$errors['video_price'] = $video_share_percent->get_error_message();
				$video_share_percent   = null;
			}
		}

		// A patient is registered under exactly one clinic from the master
		// Clinic_Locations directory — never required for/consulted by the
		// video consultation flow.
		$patient_clinic_location_id = 0;

		if ( Roles::PATIENT_ROLE === $target_role ) {
			$patient_clinic_location_id = isset( $_POST['clinic_location_id'] ) ? absint( wp_unslash( $_POST['clinic_location_id'] ) ) : 0;

			if ( $patient_clinic_location_id <= 0 || ! Clinic_Locations::find( $patient_clinic_location_id ) ) {
				$errors['clinic_location_id'] = __( "Please select the patient's home clinic.", 'doctor-ak-portal' );
			}
		}

		// A receptionist may be assigned zero or more clinics — unlike a
		// patient's single required home clinic, this is optional: leaving
		// it empty means "front desk for every clinic" (see
		// Notification_Center::receptionist_ids_for_clinic_location(), the
		// only thing that currently reads this).
		$receptionist_clinic_location_ids = array();

		if ( Roles::RECEPTIONIST_ROLE === $target_role ) {
			$posted_receptionist_clinic_location_ids = isset( $_POST['clinic_location_ids'] ) && is_array( $_POST['clinic_location_ids'] )
				? array_unique( array_map( 'absint', wp_unslash( $_POST['clinic_location_ids'] ) ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash() applied above before array_map().
				: array();

			foreach ( $posted_receptionist_clinic_location_ids as $posted_clinic_location_id ) {
				if ( $posted_clinic_location_id <= 0 ) {
					continue;
				}

				if ( ! Clinic_Locations::find( $posted_clinic_location_id ) ) {
					$errors['clinic_location_ids'] = __( 'One of the chosen clinics could not be found.', 'doctor-ak-portal' );
					continue;
				}

				$receptionist_clinic_location_ids[] = $posted_clinic_location_id;
			}
		}

		$profile_picture_id = isset( $_POST['profile_picture_id'] ) ? absint( wp_unslash( $_POST['profile_picture_id'] ) ) : 0;

		if ( $existing_user && strtolower( $email ) !== strtolower( $existing_user->user_email ) && email_exists( $email ) ) {
			$errors['email'] = __( 'An account with that email address already exists.', 'doctor-ak-portal' );
		} elseif ( ! $existing_user && '' !== $email && email_exists( $email ) ) {
			$errors['email'] = __( 'An account with that email address already exists.', 'doctor-ak-portal' );
		}

		if ( ! $existing_user ) {
			$role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';

			if ( ! in_array( $role, array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE, Roles::RECEPTIONIST_ROLE ), true ) ) {
				$errors['role'] = __( 'Please choose whether this account is a Doctor, a Patient, or a Receptionist.', 'doctor-ak-portal' );
			}

			if ( '' !== $password && strlen( $password ) < 8 ) {
				$errors['password'] = __( 'Password must be at least 8 characters long.', 'doctor-ak-portal' );
			}
		} elseif ( '' !== $password && strlen( $password ) < 8 ) {
			$errors['password'] = __( 'Password must be at least 8 characters long.', 'doctor-ak-portal' );
		}

		if ( ! empty( $errors ) ) {
			wp_send_json_error( array( 'errors' => $errors ) );
		}

		if ( $existing_user ) {
			$update = array(
				'ID'           => $existing_user->ID,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => trim( $first_name . ' ' . $last_name ),
				'user_email'   => $email,
			);

			if ( '' !== $password ) {
				$update['user_pass'] = $password;
			}

			$result = wp_update_user( $update );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$saved_user_id = $existing_user->ID;
		} else {
			$user_login = self::unique_username_from_email( $email );

			$password_was_generated = ( '' === $password );

			if ( $password_was_generated ) {
				$password = wp_generate_password( 20, true, true );
			}

			$authentication = new Authentication();
			$saved_user_id  = $authentication->register_user(
				array(
					'user_login'   => $user_login,
					'user_email'   => $email,
					'user_pass'    => $password,
					'first_name'   => $first_name,
					'last_name'    => $last_name,
					'display_name' => trim( $first_name . ' ' . $last_name ),
				),
				$role
			);

			if ( is_wp_error( $saved_user_id ) ) {
				wp_send_json_error( array( 'message' => $saved_user_id->get_error_message() ) );
			}

			if ( $password_was_generated ) {
				\DoctorAKPortal\Includes\Mail_Queue::new_user_notification( $saved_user_id );
			}
		}

		if ( $is_for_doctor ) {
			update_user_meta( $saved_user_id, 'doctor_ak_specializations', $specializations );
			update_user_meta( $saved_user_id, 'doctor_ak_keywords', $keywords );
			Doctor_Keywords::remember( $keywords );
			update_user_meta( $saved_user_id, 'doctor_ak_qualification', $qualification );
			update_user_meta( $saved_user_id, 'doctor_ak_country', $country );
			update_user_meta( $saved_user_id, 'doctor_ak_city', $city );
			update_user_meta( $saved_user_id, 'doctor_ak_area', $area );
			update_user_meta( $saved_user_id, 'doctor_ak_years_experience', $years_experience );
			update_user_meta( $saved_user_id, Doctor_Gender::META_KEY, $gender );
			update_user_meta( $saved_user_id, 'doctor_ak_phone_number', $doctor_phone_number );
			update_user_meta( $saved_user_id, 'doctor_ak_short_description', $short_description );
			update_user_meta( $saved_user_id, 'doctor_ak_expertise', $expertise );
			update_user_meta( $saved_user_id, Clinics::VIDEO_CONSULTATION_ALLOWED_META_KEY, $video_consultation_allowed ? '1' : '0' );
			update_user_meta( $saved_user_id, Doctor_Awards::META_KEY, Doctor_Awards::encode( $awards ) );

			foreach ( $clinic_fields_list as $clinic_entry ) {
				if ( $clinic_entry['row_id'] > 0 ) {
					Clinics::update( $clinic_entry['row_id'], $clinic_entry['fields'], $clinic_entry['sessions'], $saved_user_id );
				} else {
					Clinics::create( $saved_user_id, $clinic_entry['fields'], $clinic_entry['sessions'] );
				}
			}

			// Only ever creates a brand-new video clinic row once at least one
			// session period is actually turned on — otherwise every doctor
			// would get an empty, unused row just from this card always being
			// present on the form. An already-existing row is still updated
			// unconditionally (even back to all-closed), since that's a
			// legitimate "temporarily pause video hours" state, same as any
			// physical clinic's own sessions can be left all-closed.
			if ( $video_clinic_row_id > 0 ) {
				Clinics::update( $video_clinic_row_id, $video_clinic_fields, $video_sessions, $saved_user_id );
			} elseif ( self::has_any_enabled_session( $video_sessions ) ) {
				Clinics::create( $saved_user_id, $video_clinic_fields, $video_sessions );
			}

			foreach ( $services_to_create as $service_entry ) {
				if ( $service_entry['id'] > 0 ) {
					Services::update( $service_entry['id'], $service_entry['fields'], $saved_user_id );
				} else {
					Services::create( $saved_user_id, $service_entry['fields'] );
				}
			}

			// Only the fee changes; discount and booking rules stay as set
			// in the Video Consultation section.
			if ( null !== $video_price ) {
				$video_settings          = Video_Pricing::get_for_doctor( $saved_user_id );
				$video_settings['price'] = $video_price;
				Video_Pricing::save_for_doctor( $saved_user_id, $video_settings );
			}

			if ( null !== $video_share_percent ) {
				Revenue_Split::save_video_share_percent( $saved_user_id, $video_share_percent );
			}
		} else {
			update_user_meta( $saved_user_id, 'doctor_ak_phone_number', $phone_number );

			if ( Roles::PATIENT_ROLE === $target_role ) {
				update_user_meta( $saved_user_id, Clinic_Locations::PATIENT_META_KEY, $patient_clinic_location_id );
				update_user_meta( $saved_user_id, Patient_Age::META_KEY, $date_of_birth );
			}

			if ( Roles::RECEPTIONIST_ROLE === $target_role ) {
				update_user_meta( $saved_user_id, Clinic_Locations::RECEPTIONIST_META_KEY, $receptionist_clinic_location_ids );
			}
		}

		if ( $profile_picture_id > 0 ) {
			// When adding a brand-new account the picture was uploaded
			// unclaimed (owner 0, see handle_upload_profile_picture()) —
			// claim it now that the account exists. When editing an
			// existing account the upload endpoint already set that
			// account as the owner directly, so this is a no-op there.
			if ( ! $existing_user && $this->profile_picture_uploader->is_unclaimed_image( $profile_picture_id ) ) {
				$this->profile_picture_uploader->claim( $profile_picture_id, $saved_user_id );
			}

			update_user_meta( $saved_user_id, 'doctor_ak_profile_picture_id', $profile_picture_id );
		}

		wp_send_json_success(
			array(
				'message' => $existing_user
					? __( 'Account updated successfully.', 'doctor-ak-portal' )
					: __( 'Account created successfully.', 'doctor-ak-portal' ),
			)
		);
	}

	/**
	 * AJAX handler: permanently deletes a doctor/patient account.
	 *
	 * @return void
	 */
	public function handle_delete_user() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$is_admin_caller = current_user_can( 'manage_options' );

		if ( ! $is_admin_caller && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$user    = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;

		// A Receptionist may only delete Doctor/Patient accounts — never a
		// Receptionist or Administrator account (privilege escalation).
		$allowed_target_roles = $is_admin_caller
			? array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE, Roles::RECEPTIONIST_ROLE, Roles::ARCHIVED_PATIENT_ROLE )
			: array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE );

		if ( ! $user || ! array_intersect( $allowed_target_roles, (array) $user->roles ) ) {
			wp_send_json_error( array( 'message' => __( 'That account no longer exists.', 'doctor-ak-portal' ) ) );
		}

		// Patients are soft-deleted (archived) so their history survives and
		// they can be restored; an already-archived patient can then be
		// removed for good by an administrator.
		if ( self::is_archivable_patient( $user_id ) ) {
			self::archive_patient( $user_id );
			wp_send_json_success( array( 'message' => __( 'Patient moved to the archive. You can restore them from Patients → Archived.', 'doctor-ak-portal' ) ) );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		if ( ! wp_delete_user( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The account could not be deleted.', 'doctor-ak-portal' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Account deleted.', 'doctor-ak-portal' ) ) );
	}

	/** User meta: when a patient was archived (soft-deleted), as a MySQL datetime. */
	const ARCHIVED_AT_META = 'doctor_ak_archived_at';

	/**
	 * Whether deleting this account archives it instead: a patient who holds
	 * no staff/doctor role (those are still deleted outright).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_archivable_patient( $user_id ) {
		$user = get_userdata( (int) $user_id );

		if ( ! $user ) {
			return false;
		}

		$roles = (array) $user->roles;

		return in_array( Roles::PATIENT_ROLE, $roles, true )
			&& ! array_intersect( array( 'administrator', Roles::DOCTOR_ROLE, Roles::RECEPTIONIST_ROLE, Roles::LAB_ROLE ), $roles );
	}

	/**
	 * Archives a patient: swaps the patient role for the capability-less
	 * archived role (so they leave every patient list and count), blocks
	 * login and signs them out everywhere. Appointments, encounters and
	 * invoices are untouched.
	 *
	 * @param int $user_id Patient user ID.
	 * @return void
	 */
	public static function archive_patient( $user_id ) {
		$user = get_userdata( (int) $user_id );

		if ( ! $user ) {
			return;
		}

		update_user_meta( $user_id, 'doctor_ak_archived_was_disabled', get_user_meta( $user_id, 'doctor_ak_account_disabled', true ) );
		update_user_meta( $user_id, 'doctor_ak_account_disabled', 'yes' );
		update_user_meta( $user_id, self::ARCHIVED_AT_META, current_time( 'mysql' ) );
		$user->remove_role( Roles::PATIENT_ROLE );
		$user->add_role( Roles::ARCHIVED_PATIENT_ROLE );

		if ( class_exists( '\WP_Session_Tokens' ) ) {
			\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		}
	}

	/**
	 * AJAX handler: restores an archived patient (see archive_patient()).
	 *
	 * @return void
	 */
	public function handle_restore_user() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user || ! in_array( Roles::ARCHIVED_PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'That patient is not in the archive.', 'doctor-ak-portal' ) ) );
		}

		$user->remove_role( Roles::ARCHIVED_PATIENT_ROLE );
		$user->add_role( Roles::PATIENT_ROLE );
		update_user_meta( $user_id, 'doctor_ak_account_disabled', 'yes' === get_user_meta( $user_id, 'doctor_ak_archived_was_disabled', true ) ? 'yes' : 'no' );
		delete_user_meta( $user_id, 'doctor_ak_archived_was_disabled' );
		delete_user_meta( $user_id, self::ARCHIVED_AT_META );

		wp_send_json_success( array( 'message' => __( 'Patient restored.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * AJAX handler: toggles a doctor/patient account between active and
	 * deactivated, blocking or restoring their ability to log in.
	 *
	 * @return void
	 */
	public function handle_toggle_status() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$is_admin_caller = current_user_can( 'manage_options' );

		if ( ! $is_admin_caller && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$user    = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;

		// A Receptionist may only deactivate/reactivate Doctor/Patient
		// accounts — never a Receptionist or Administrator account.
		$allowed_target_roles = $is_admin_caller
			? array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE, Roles::RECEPTIONIST_ROLE )
			: array( Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE );

		if ( ! $user || ! array_intersect( $allowed_target_roles, (array) $user->roles ) ) {
			wp_send_json_error( array( 'message' => __( 'That account no longer exists.', 'doctor-ak-portal' ) ) );
		}

		$is_disabled     = 'yes' === get_user_meta( $user_id, 'doctor_ak_account_disabled', true );
		$is_deactivating = ! $is_disabled;
		$is_doctor       = in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true );
		$upcoming        = ( $is_deactivating && $is_doctor ) ? Appointments::upcoming_for_doctor( $user_id ) : array();

		// Deactivating a doctor with upcoming appointments needs a second,
		// explicit choice from the admin (cancel them, or leave them as-is)
		// before we actually touch anything — the JS shows a follow-up
		// confirm() and resubmits with 'cancel_appointments' set to '1' or
		// '0' once the admin has answered. This first pass makes no choice.
		if ( ! empty( $upcoming ) && ! isset( $_POST['cancel_appointments'] ) ) {
			wp_send_json_success(
				array(
					'needs_confirmation' => true,
					'appointment_count'  => count( $upcoming ),
				)
			);
		}

		$should_cancel_appointments = isset( $_POST['cancel_appointments'] ) && '1' === wp_unslash( $_POST['cancel_appointments'] );

		update_user_meta( $user_id, 'doctor_ak_account_disabled', $is_deactivating ? 'yes' : 'no' );

		$message = $is_deactivating
			? __( 'Account deactivated.', 'doctor-ak-portal' )
			: __( 'Account reactivated.', 'doctor-ak-portal' );

		if ( $is_deactivating && $should_cancel_appointments && ! empty( $upcoming ) ) {
			$message .= ' ' . self::cancel_doctors_upcoming_appointments( $upcoming );
		}

		wp_send_json_success(
			array(
				'is_disabled' => $is_deactivating,
				'message'     => $message,
			)
		);
	}

	/**
	 * AJAX handler: toggles a patient's "discharged" status — a clinical/
	 * administrative marker ("this patient's course of treatment is
	 * finished") independent of account deactivation, which instead blocks
	 * login. A discharged patient keeps full portal access; this is purely
	 * informational for the admin's Patient directory.
	 *
	 * @return void
	 */
	public function handle_toggle_discharge() {
		if ( ! check_ajax_referer( Admin_Dashboard::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'doctor_ak_manage_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$user    = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;

		if ( ! $user || ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'That patient no longer exists.', 'doctor-ak-portal' ) ) );
		}

		$is_discharging = 'yes' !== get_user_meta( $user_id, 'doctor_ak_patient_discharged', true );

		update_user_meta( $user_id, 'doctor_ak_patient_discharged', $is_discharging ? 'yes' : 'no' );

		wp_send_json_success(
			array(
				'is_discharged' => $is_discharging,
				'message'       => $is_discharging
					? __( 'Patient discharged.', 'doctor-ak-portal' )
					: __( 'Patient readmitted.', 'doctor-ak-portal' ),
			)
		);
	}

	/**
	 * Cancels every appointment in $upcoming (a deactivated doctor's
	 * upcoming/unresolved appointments, see Appointments::upcoming_for_doctor())
	 * — each cancellation fires the same 'doctor_ak_appointment_cancelled'
	 * action a patient/doctor self-cancel does (emails + portal
	 * notifications to both sides), and a paid-online appointment is
	 * refunded immediately via Appointments::cancel_by_admin(), since this
	 * is the clinic's decision, not something the patient should have to
	 * separately request.
	 *
	 * @param array $upcoming Rows from Appointments::upcoming_for_doctor().
	 * @return string A human-readable summary to append to the toggle's success message.
	 */
	private static function cancel_doctors_upcoming_appointments( array $upcoming ) {
		$cancelled_count     = 0;
		$manual_refund_count = 0;
		$refund_error_count  = 0;

		foreach ( $upcoming as $row ) {
			$result = Appointments::cancel_by_admin( $row['id'] );

			if ( ! $result ) {
				continue;
			}

			++$cancelled_count;

			if ( $result['needs_manual_refund'] ) {
				++$manual_refund_count;
			}

			if ( '' !== $result['refund_error'] ) {
				++$refund_error_count;
			}
		}

		$message = sprintf(
			/* translators: %d: number of cancelled appointments. */
			_n( '%d upcoming appointment was cancelled and the patient/doctor notified by email.', '%d upcoming appointments were cancelled and the patients/doctor notified by email.', $cancelled_count, 'doctor-ak-portal' ),
			$cancelled_count
		);

		if ( $manual_refund_count > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of manually-paid appointments needing a refund. */
				_n( '%d of them was paid manually and needs a refund handled outside the site.', '%d of them were paid manually and need refunds handled outside the site.', $manual_refund_count, 'doctor-ak-portal' ),
				$manual_refund_count
			);
		}

		if ( $refund_error_count > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of online refunds that failed. */
				_n( '%d online refund failed and needs to be processed manually from the Appointments section.', '%d online refunds failed and need to be processed manually from the Appointments section.', $refund_error_count, 'doctor-ak-portal' ),
				$refund_error_count
			);
		}

		return $message;
	}

	/**
	 * Derives a unique WordPress username from an email address's local
	 * part, since the admin-add form only collects name/email/password
	 * (no separate username field).
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	private static function unique_username_from_email( $email ) {
		$base = sanitize_user( current( explode( '@', $email ) ), true );

		if ( '' === $base ) {
			$base = 'user';
		}

		$username = $base;
		$suffix   = 1;

		while ( username_exists( $username ) ) {
			++$suffix;
			$username = $base . $suffix;
		}

		return $username;
	}

	/**
	 * Whether a sanitized sessions structure (see Clinics::sanitize_sessions_from_request())
	 * has at least one enabled day/period — used to skip creating a brand-new
	 * video clinic row when its Weekly Hours card was left entirely blank.
	 *
	 * @param array $sessions Sanitized sessions, day => period => { enabled, ... }.
	 * @return bool
	 */
	private static function has_any_enabled_session( array $sessions ) {
		foreach ( $sessions as $day ) {
			foreach ( $day as $period ) {
				if ( ! empty( $period['enabled'] ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

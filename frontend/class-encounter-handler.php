<?php
/**
 * AJAX handlers backing the clinical Encounter workflow: check-in, adding
 * Problems/Prescriptions/Bill items, closing (checkout), and downloading
 * the Prescription/Bill PDFs. Shared by the admin (and Receptionist) and
 * doctor dashboards — see can_manage_appointment()/can_manage_encounter()
 * for the authorization rule both audiences share.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Clinics;
use DoctorAKPortal\Includes\Encounter_Bill_Items;
use DoctorAKPortal\Includes\Encounter_Bill_Pdf;
use DoctorAKPortal\Includes\Encounter_Report_Uploader;
use DoctorAKPortal\Includes\Encounter_Reports;
use DoctorAKPortal\Includes\Encounter_Prescriptions;
use DoctorAKPortal\Includes\Encounter_Problems;
use DoctorAKPortal\Includes\Encounters;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Medical_History_Pdf;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Medicines;
use DoctorAKPortal\Includes\Prescription_Pdf;
use DoctorAKPortal\Includes\Revenue_Ledger;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Services;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Encounter_Handler
 */
class Encounter_Handler {

	/**
	 * Nonce action shared by every dashboard's Encounter UI (admin, doctor).
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'doctor_ak_encounter';

	/**
	 * Nonce action for the Prescription PDF download link.
	 *
	 * @var string
	 */
	const PRESCRIPTION_PDF_NONCE_ACTION = 'doctor_ak_prescription_pdf_download';

	/**
	 * Nonce action for the Bill PDF download link.
	 *
	 * @var string
	 */
	const BILL_PDF_NONCE_ACTION = 'doctor_ak_encounter_bill_pdf_download';

	/**
	 * Nonce action for a patient's own Medical History PDF.
	 */
	const MEDICAL_HISTORY_PDF_NONCE_ACTION = 'doctor_ak_medical_history_pdf_download';

	/**
	 * Report file upload service.
	 *
	 * @var Encounter_Report_Uploader
	 */
	private $report_uploader;

	/**
	 * Sets up collaborators.
	 *
	 * @param Encounter_Report_Uploader $report_uploader Upload service.
	 */
	public function __construct( Encounter_Report_Uploader $report_uploader ) {
		$this->report_uploader = $report_uploader;
	}

	/**
	 * AJAX handler: checks a patient in — opens (or resumes) an encounter
	 * for their appointment.
	 *
	 * @return void
	 */
	public function handle_check_in() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$appointment_id = isset( $_POST['appointment_id'] ) ? absint( wp_unslash( $_POST['appointment_id'] ) ) : 0;
		$appointment    = $appointment_id > 0 ? Appointments::find( $appointment_id ) : array();

		if ( empty( $appointment ) ) {
			wp_send_json_error( array( 'message' => __( 'That appointment could not be found.', 'doctor-ak-portal' ) ) );
		}

		if ( ! self::can_manage_appointment( (int) $appointment['doctor_id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$clinic_id = isset( $_POST['clinic_id'] ) ? absint( wp_unslash( $_POST['clinic_id'] ) ) : 0;

		// No clinic chosen and the appointment doesn't already have one —
		// default to the doctor's only physical clinic, if they have
		// exactly one; leave at 0 (none) if they have several (front-desk
		// picks manually via clinic_id) or none (video-only doctor).
		if ( 0 === $clinic_id && 0 === (int) $appointment['clinic_id'] ) {
			$physical_clinics = array_values(
				array_filter(
					Clinics::get_for_doctor( $appointment['doctor_id'] ),
					function ( $clinic ) {
						return Clinics::TYPE_PHYSICAL === $clinic['type'];
					}
				)
			);

			if ( 1 === count( $physical_clinics ) ) {
				$clinic_id = $physical_clinics[0]['id'];
			}
		}

		$encounter_id = Encounters::check_in( $appointment_id, $appointment['doctor_id'], $appointment['patient_id'], $clinic_id, get_current_user_id() );

		if ( is_wp_error( $encounter_id ) ) {
			wp_send_json_error( array( 'message' => $encounter_id->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'message'      => __( 'Patient checked in.', 'doctor-ak-portal' ),
				'encounter_id' => $encounter_id,
			)
		);
	}

	/**
	 * AJAX handler: opens an encounter for a walk-in patient — admin/
	 * receptionist picks a Clinic, then a Doctor practicing there, then a
	 * registered Patient (see the Encounters list's "Add Encounter" modal).
	 * No appointment is created (appointments are only for pre-booked
	 * visits): the encounter stands on its own, and the charges added to
	 * its bill reach billing when it closes (Encounters::open_walk_in()).
	 *
	 * @return void
	 */
	public function handle_create_encounter() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$doctor_id           = isset( $_POST['doctor_id'] ) ? absint( wp_unslash( $_POST['doctor_id'] ) ) : 0;
		$patient_id          = isset( $_POST['patient_id'] ) ? absint( wp_unslash( $_POST['patient_id'] ) ) : 0;
		$clinic_location_id  = isset( $_POST['clinic_location_id'] ) ? absint( wp_unslash( $_POST['clinic_location_id'] ) ) : 0;

		if ( ! self::can_manage_appointment( $doctor_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$doctor = $doctor_id > 0 ? get_userdata( $doctor_id ) : false;

		if ( ! $doctor || ! in_array( Roles::DOCTOR_ROLE, (array) $doctor->roles, true ) ) {
			wp_send_json_error( array( 'errors' => array( 'doctor_id' => __( 'Please choose a valid doctor.', 'doctor-ak-portal' ) ) ) );
		}

		$patient = $patient_id > 0 ? get_userdata( $patient_id ) : false;

		if ( ! $patient || ! in_array( Roles::PATIENT_ROLE, (array) $patient->roles, true ) ) {
			wp_send_json_error( array( 'errors' => array( 'patient_id' => __( 'Please choose a valid patient.', 'doctor-ak-portal' ) ) ) );
		}

		// Resolve the doctor's OWN Clinics row aligned to the chosen master
		// clinic location — that row's id is what
		// doctor_ak_appointment_clinic_id actually stores (see
		// Appointments::check_in()), not the Clinic_Locations id itself.
		$clinic_id = 0;

		if ( $clinic_location_id > 0 ) {
			foreach ( Clinics::get_for_doctor( $doctor_id ) as $clinic ) {
				if ( Clinics::TYPE_PHYSICAL === $clinic['type'] && (int) $clinic['clinic_location_id'] === $clinic_location_id ) {
					$clinic_id = $clinic['id'];
					break;
				}
			}
		}

		if ( 0 === $clinic_id ) {
			wp_send_json_error( array( 'errors' => array( 'clinic_location_id' => __( 'This doctor does not practice at the chosen clinic.', 'doctor-ak-portal' ) ) ) );
		}

		$encounter_id = Encounters::open_walk_in( $doctor_id, $patient_id, $clinic_id, get_current_user_id() );

		if ( is_wp_error( $encounter_id ) ) {
			wp_send_json_error( array( 'message' => $encounter_id->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'message'      => __( 'Encounter opened.', 'doctor-ak-portal' ),
				'encounter_id' => $encounter_id,
			)
		);
	}

	/**
	 * AJAX handler: closes an encounter and checks the patient out.
	 *
	 * @return void
	 */
	public function handle_close_encounter() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$result = Encounters::close( $encounter['id'], get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Encounter closed — patient checked out.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * AJAX handler: returns the full view-model for an encounter (its own
	 * data, the appointment summary, problems, prescriptions, bill items,
	 * running total, and the doctor's active medicines list) — used to
	 * render the detail screen and to re-render it in place after every
	 * add/delete, instead of a full page reload.
	 *
	 * @return void
	 */
	public function handle_get_encounter() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: adds a Problem row to an encounter, or — when
	 * `problem_id` is a row already on this encounter — updates it in
	 * place instead (same "add or edit through one endpoint" pattern
	 * Admin_User_Handler::handle_save_user() uses).
	 *
	 * @return void
	 */
	public function handle_add_problem() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$description = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';

		if ( '' === $description ) {
			wp_send_json_error( array( 'message' => __( 'Please describe the problem.', 'doctor-ak-portal' ) ) );
		}

		$notes = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

		$problem_id = isset( $_POST['problem_id'] ) ? absint( wp_unslash( $_POST['problem_id'] ) ) : 0;

		if ( $problem_id > 0 ) {
			Encounter_Problems::update( $problem_id, $encounter['id'], $description, $notes );
		} else {
			Encounter_Problems::add( $encounter['id'], $description, $notes );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: deletes a Problem row from an encounter.
	 *
	 * @return void
	 */
	public function handle_delete_problem() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$problem_id = isset( $_POST['problem_id'] ) ? absint( wp_unslash( $_POST['problem_id'] ) ) : 0;

		Encounter_Problems::delete( $problem_id, $encounter['id'] );

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: adds a Prescription row to an encounter, or — when
	 * `prescription_id` is a row already on this encounter — updates it in
	 * place instead (same "add or edit through one endpoint" pattern
	 * Admin_User_Handler::handle_save_user() uses). medicine_id may be 0
	 * (the doctor typed the medicine name directly instead of picking from
	 * the Medicines list).
	 *
	 * @return void
	 */
	public function handle_add_prescription() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$medicine_id   = isset( $_POST['medicine_id'] ) ? absint( wp_unslash( $_POST['medicine_id'] ) ) : 0;
		$medicine_name = isset( $_POST['medicine_name'] ) ? sanitize_text_field( wp_unslash( $_POST['medicine_name'] ) ) : '';

		if ( $medicine_id > 0 ) {
			$medicine = Medicines::find( $medicine_id );

			if ( $medicine ) {
				$medicine_name = $medicine['name'];
			}
		}

		if ( '' === $medicine_name ) {
			wp_send_json_error( array( 'message' => __( 'Please choose or type a medicine.', 'doctor-ak-portal' ) ) );
		}

		// Auto-learn: a name typed straight into the field (not picked from
		// a suggestion) is matched case-insensitively against this doctor's
		// list and the shared common list, or added as a new entry — so it
		// shows up as a suggestion next time, with no separate "save this
		// medicine" step or management screen.
		if ( 0 === $medicine_id ) {
			$medicine_id = Medicines::find_or_create_by_name( $medicine_name, $encounter['doctor_id'] );
		}

		$fields = array(
			'medicine_id'   => $medicine_id,
			'medicine_name' => $medicine_name,
			'dosage'        => isset( $_POST['dosage'] ) ? sanitize_text_field( wp_unslash( $_POST['dosage'] ) ) : '',
			'frequency'     => isset( $_POST['frequency'] ) ? sanitize_text_field( wp_unslash( $_POST['frequency'] ) ) : '',
			'duration'      => isset( $_POST['duration'] ) ? sanitize_text_field( wp_unslash( $_POST['duration'] ) ) : '',
			'instructions'  => isset( $_POST['instructions'] ) ? sanitize_text_field( wp_unslash( $_POST['instructions'] ) ) : '',
		);

		$prescription_id = isset( $_POST['prescription_id'] ) ? absint( wp_unslash( $_POST['prescription_id'] ) ) : 0;

		if ( $prescription_id > 0 ) {
			Encounter_Prescriptions::update( $prescription_id, $encounter['id'], $fields );
		} else {
			Encounter_Prescriptions::add( $encounter['id'], $fields );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: deletes a Prescription row from an encounter.
	 *
	 * @return void
	 */
	public function handle_delete_prescription() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$prescription_id = isset( $_POST['prescription_id'] ) ? absint( wp_unslash( $_POST['prescription_id'] ) ) : 0;

		Encounter_Prescriptions::delete( $prescription_id, $encounter['id'] );

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: suggests a lab test for the patient (from the Lab Tests
	 * catalog — picked by ID, or by its exact name as typed). The first test
	 * on a visit tells the patient there are tests to book.
	 *
	 * @return void
	 */
	public function handle_add_lab_test() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();
		$test_id   = isset( $_POST['test_id'] ) ? absint( wp_unslash( $_POST['test_id'] ) ) : 0;
		$test_name = isset( $_POST['test_name'] ) ? sanitize_text_field( wp_unslash( $_POST['test_name'] ) ) : '';
		$test      = null;

		if ( $test_id > 0 ) {
			$test = Lab_Tests::find( $test_id );
		} elseif ( '' !== $test_name ) {
			foreach ( Lab_Tests::all( true ) as $candidate ) {
				if ( 0 === strcasecmp( $candidate['name'], $test_name ) ) {
					$test = $candidate;
					break;
				}
			}
		}

		if ( ! $test || ! $test['active'] ) {
			wp_send_json_error( array( 'message' => __( 'Please pick a test from the list. Missing one? An admin can add it under Lab Tests.', 'doctor-ak-portal' ) ) );
		}

		$note   = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$lab_id = self::lab_from_request( $test['id'] );
		$result = Lab_Orders::suggest_test( $encounter, $test, $note, $lab_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// The patient hears about the whole list once, when the visit is
		// closed (Lab_Group_Bookings::on_encounter_closed) — or now, if it
		// already was (an admin adding a test afterwards).
		if ( Encounters::STATUS_CLOSED === $encounter['status'] ) {
			\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_suggested( Lab_Orders::find( $result['order_id'] ), 'doctor' );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * The lab chosen in the request for a test — 0 when none was chosen;
	 * a JSON error when the lab doesn't offer the test.
	 *
	 * @param int $test_id Test ID.
	 * @return int
	 */
	private static function lab_from_request( $test_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the calling handler.
		$lab_id = isset( $_POST['lab_id'] ) ? absint( wp_unslash( $_POST['lab_id'] ) ) : 0;

		if ( $lab_id > 0 && null === \DoctorAKPortal\Includes\Lab_Group_Bookings::price_at( $lab_id, $test_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That lab doesn’t offer this test online. Please choose another lab, or let the patient choose.', 'doctor-ak-portal' ) ) );
		}

		return $lab_id;
	}

	/**
	 * AJAX handler: chooses (or clears) the lab for a suggested test.
	 *
	 * @return void
	 */
	public function handle_set_lab_test_lab() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();
		$item_id   = isset( $_POST['lab_item_id'] ) ? absint( wp_unslash( $_POST['lab_item_id'] ) ) : 0;
		$order     = Lab_Orders::for_encounter( $encounter['id'] );
		$item      = null;

		foreach ( $order ? $order['items'] : array() as $candidate ) {
			if ( $candidate['id'] === $item_id ) {
				$item = $candidate;
			}
		}

		if ( ! $item ) {
			wp_send_json_error( array( 'message' => __( 'That test could not be found.', 'doctor-ak-portal' ) ) );
		}

		$result = Lab_Orders::set_item_lab( $item_id, $encounter['id'], self::lab_from_request( $item['test_id'] ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( Encounters::STATUS_CLOSED === $encounter['status'] ) {
			\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_suggested( Lab_Orders::find( $order['id'] ), 'doctor' );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: removes a suggested lab test (only before it's booked).
	 *
	 * @return void
	 */
	public function handle_delete_lab_test() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();
		$item_id   = isset( $_POST['lab_item_id'] ) ? absint( wp_unslash( $_POST['lab_item_id'] ) ) : 0;
		$result    = Lab_Orders::remove_test( $item_id, $encounter['id'] );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * The encounter's lab tests for the detail screen: the order (status,
	 * lab, results link) and its items, plus the catalog to pick from and
	 * the most-suggested tests as one-tap chips.
	 *
	 * Every test shows its price ("from" the cheapest lab, or the chosen
	 * lab's), and `labs` lists the partner labs with their price for each
	 * test, area and city — the "choose a lab" dialog filters it to the labs
	 * offering the picked test. Once the patient has booked (perhaps with
	 * several labs), `parts` lists each lab's booking.
	 *
	 * @param int $encounter_id Encounter ID.
	 * @return array { order: array|null, parts: array, catalog: [ { id, name, sample, preparation, from, labs } ], labs: array, popular: int[] }
	 */
	private static function lab_view_model( $encounter_id ) {
		$tests   = Lab_Tests::all( true );
		$options = \DoctorAKPortal\Includes\Lab_Group_Bookings::lab_options( wp_list_pluck( $tests, 'id' ) );
		$by_lab  = array();
		$from    = array();
		$count   = array();

		foreach ( $options as $option ) {
			$by_lab[ $option['id'] ] = $option;

			foreach ( (array) $option['prices'] as $test_id => $price ) {
				$from[ $test_id ]  = isset( $from[ $test_id ] ) ? min( $from[ $test_id ], $price ) : $price;
				$count[ $test_id ] = isset( $count[ $test_id ] ) ? $count[ $test_id ] + 1 : 1;
			}
		}

		$parts = Lab_Orders::all_for_encounter( $encounter_id );
		$order = null;

		foreach ( $parts as &$part ) {
			$lab                = $part['lab_id'] > 0 ? Labs::find( $part['lab_id'] ) : null;
			$part['lab_name']   = $lab ? $lab['name'] : '';
			$part['date_label'] = $part['preferred_date'] ? date_i18n( 'D, j M', strtotime( $part['preferred_date'] ) ) : '';

			// The doctor's chosen lab (and its price) for each test.
			foreach ( $part['items'] as &$item ) {
				$chosen             = $item['lab_id'] > 0 && isset( $by_lab[ $item['lab_id'] ] ) ? $by_lab[ $item['lab_id'] ] : null;
				$prices             = $chosen ? (array) $chosen['prices'] : array();
				$item['lab_name']   = $chosen ? $chosen['name'] : '';
				$item['lab_area']   = $chosen ? $chosen['area'] : '';
				$item['lab_price']  = isset( $prices[ $item['test_id'] ] ) ? (float) $prices[ $item['test_id'] ] : null;
				$item['from_price'] = isset( $from[ $item['test_id'] ] ) ? (float) $from[ $item['test_id'] ] : null;
			}
			unset( $item );

			// The list the doctor edits: the "to book" order, else the newest part.
			if ( ! $order || Lab_Orders::STATUS_SUGGESTED === $part['status'] ) {
				$order = $part;
			}
		}
		unset( $part );

		return array(
			'order'   => $order,
			'parts'   => count( $parts ) > 1 ? $parts : array(),
			'catalog' => array_map(
				function ( $test ) use ( $from, $count ) {
					return array(
						'id'          => $test['id'],
						'name'        => $test['name'],
						'sample'      => $test['sample_type_label'],
						'preparation' => $test['preparation'],
						'from'        => isset( $from[ $test['id'] ] ) ? (float) $from[ $test['id'] ] : null,
						'labs'        => isset( $count[ $test['id'] ] ) ? $count[ $test['id'] ] : 0,
					);
				},
				$tests
			),
			'labs'    => array_values( $options ),
			'popular' => Lab_Orders::popular_test_ids( 8 ),
		);
	}

	/**
	 * AJAX handler: adds a Bill item row to an encounter — either a charge
	 * for one of the doctor's own Services (service_id > 0, description/
	 * amount are taken from the service record itself, same "snapshot"
	 * pattern handle_add_prescription() uses for a picked medicine) or a
	 * free-typed one-off charge (service_id = 0). An optional discount
	 * (0-100%) applies to this one line item — see Encounter_Bill_Items's
	 * own docblock for how it's applied.
	 *
	 * @return void
	 */
	public function handle_add_bill_item() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		// Once the encounter is closed, only an administrator may add charges.
		if ( ! self::can_edit_bill( $encounter ) ) {
			wp_send_json_error( array( 'message' => __( 'This encounter is closed. Only an administrator can add charges now.', 'doctor-ak-portal' ) ), 403 );
		}

		$service_id       = isset( $_POST['service_id'] ) ? absint( wp_unslash( $_POST['service_id'] ) ) : 0;
		$description      = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
		$amount           = isset( $_POST['amount'] ) ? (float) wp_unslash( $_POST['amount'] ) : 0;
		$discount_percent = isset( $_POST['discount_percent'] ) ? (float) wp_unslash( $_POST['discount_percent'] ) : 0;

		if ( $service_id > 0 ) {
			$service = Services::find( $service_id );

			if ( $service && (int) $service['doctor_id'] === (int) $encounter['doctor_id'] ) {
				$description = $service['name'];
				$amount      = (float) $service['charge'];
			}
		}

		if ( '' === $description ) {
			wp_send_json_error( array( 'message' => __( 'Please describe this charge.', 'doctor-ak-portal' ) ) );
		}

		// The appointment's OPD Consultation fee is already on this bill
		// (the booked charge) — charging it again here would bill the
		// patient twice. Walk-ins have no booked charge, so they still can.
		// Administrators may add any charge, OPD included (a deliberate
		// billing correction).
		if ( ! self::is_administrator() && self::is_opd_charge( $description ) && self::appointment_includes_opd( $encounter ) ) {
			wp_send_json_error( array( 'message' => __( 'OPD Consultation is already charged with this appointment, so it can’t be added to the bill again.', 'doctor-ak-portal' ) ) );
		}

		if ( $amount <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid amount.', 'doctor-ak-portal' ) ) );
		}

		if ( $discount_percent < 0 || $discount_percent > 100 ) {
			wp_send_json_error( array( 'message' => __( 'Please provide a valid discount between 0 and 100%.', 'doctor-ak-portal' ) ) );
		}

		Encounter_Bill_Items::add( $encounter['id'], $description, $amount, $discount_percent );

		// A closed encounter's extra charges were already posted to the
		// revenue ledger once, at close time (Revenue_Ledger::
		// post_for_encounter_extra(), hooked to 'doctor_ak_encounter_closed')
		// — editing the bill afterwards needs to explicitly re-sync that
		// posted figure so billing doesn't drift from what's actually
		// charged. A still-open encounter's bill items are left alone here;
		// they'll be posted for the first time when it does close.
		if ( Encounters::STATUS_CLOSED === $encounter['status'] ) {
			Revenue_Ledger::resync_encounter_extra( $encounter['id'], $encounter['appointment_id'] );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: deletes a Bill item row from an encounter.
	 *
	 * @return void
	 */
	public function handle_delete_bill_item() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		// Once the encounter is closed, only an administrator may change its bill.
		if ( ! self::can_edit_bill( $encounter ) ) {
			wp_send_json_error( array( 'message' => __( 'This encounter is closed. Only an administrator can remove charges now.', 'doctor-ak-portal' ) ), 403 );
		}

		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		Encounter_Bill_Items::delete( $item_id, $encounter['id'] );

		// See the matching comment in handle_add_bill_item() — keeps a
		// closed encounter's posted ledger figure in sync after a bill edit.
		if ( Encounters::STATUS_CLOSED === $encounter['status'] ) {
			Revenue_Ledger::resync_encounter_extra( $encounter['id'], $encounter['appointment_id'] );
		}

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: uploads a report file (lab result, scan, etc.) and
	 * attaches it to an encounter.
	 *
	 * @return void
	 */
	public function handle_upload_report() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		if ( empty( $_FILES['report'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file was received.', 'doctor-ak-portal' ) ) );
		}

		$attachment_id = $this->report_uploader->upload( $_FILES['report'], get_current_user_id() );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => $attachment_id->get_error_message() ) );
		}

		Encounter_Reports::add( $encounter['id'], $attachment_id, get_current_user_id() );

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: deletes a report file from an encounter.
	 *
	 * @return void
	 */
	public function handle_delete_report() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		$report_id = isset( $_POST['report_id'] ) ? absint( wp_unslash( $_POST['report_id'] ) ) : 0;

		Encounter_Reports::delete( $report_id, $encounter['id'] );

		wp_send_json_success( self::encounter_view_model( $encounter ) );
	}

	/**
	 * AJAX handler: permanently deletes an encounter (admin/Receptionist —
	 * the encounters list, not the doctor-facing detail screen).
	 *
	 * @return void
	 */
	public function handle_delete_encounter() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$encounter = self::authorized_encounter_from_request();

		if ( ! Encounters::delete( $encounter['id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The encounter could not be deleted. Please try again.', 'doctor-ak-portal' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Encounter deleted.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * Builds the "Download Prescription PDF" URL for one encounter.
	 *
	 * @param int $encounter_id Encounter ID.
	 * @return string
	 */
	public static function prescription_pdf_download_url( $encounter_id ) {
		return add_query_arg(
			array(
				'action'       => 'doctor_ak_prescription_pdf_download',
				'encounter_id' => (int) $encounter_id,
				'nonce'        => wp_create_nonce( self::PRESCRIPTION_PDF_NONCE_ACTION ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * AJAX handler (GET): streams an encounter's prescription as a PDF download.
	 *
	 * @return void
	 */
	public function handle_download_prescription_pdf() {
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::PRESCRIPTION_PDF_NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		$encounter_id = isset( $_GET['encounter_id'] ) ? absint( wp_unslash( $_GET['encounter_id'] ) ) : 0;
		$encounter    = $encounter_id > 0 ? Encounters::find( $encounter_id ) : null;

		if ( empty( $encounter ) || ! self::can_view_encounter( $encounter ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}

		// The appointment's details, or — for a walk-in, or an appointment
		// deleted after the visit — the same details from the encounter.
		$appointment = Encounters::visit_data( $encounter );

		$pdf_bytes = Prescription_Pdf::build(
			$appointment,
			$encounter,
			Encounter_Problems::for_encounter( $encounter_id ),
			Encounter_Prescriptions::for_encounter( $encounter_id )
		);

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="prescription-' . $encounter_id . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_bytes ) );

		echo $pdf_bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary PDF bytes, not HTML output.

		exit;
	}

	/**
	 * Builds the "Download Bill PDF" URL for one encounter.
	 *
	 * @param int $encounter_id Encounter ID.
	 * @return string
	 */
	public static function bill_pdf_download_url( $encounter_id ) {
		return add_query_arg(
			array(
				'action'       => 'doctor_ak_encounter_bill_pdf_download',
				'encounter_id' => (int) $encounter_id,
				'nonce'        => wp_create_nonce( self::BILL_PDF_NONCE_ACTION ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * AJAX handler (GET): streams an encounter's bill as a PDF download.
	 *
	 * @return void
	 */
	public function handle_download_bill_pdf() {
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::BILL_PDF_NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		$encounter_id = isset( $_GET['encounter_id'] ) ? absint( wp_unslash( $_GET['encounter_id'] ) ) : 0;
		$encounter    = $encounter_id > 0 ? Encounters::find( $encounter_id ) : null;

		if ( empty( $encounter ) || ! self::can_view_encounter( $encounter ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}

		$appointment = Encounters::visit_data( $encounter );

		$pdf_bytes = Encounter_Bill_Pdf::build(
			$appointment,
			$encounter,
			Encounter_Bill_Items::for_encounter( $encounter_id )
		);

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="bill-' . $encounter_id . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_bytes ) );

		echo $pdf_bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary PDF bytes, not HTML output.

		exit;
	}

	/**
	 * Loads and authorizes the encounter named by $_POST['encounter_id'],
	 * halting the request with a JSON error if it doesn't exist or the
	 * current user can't manage it. Shared by every POST handler above that
	 * acts on an existing encounter.
	 *
	 * @return array Decoded encounter row.
	 */
	private static function authorized_encounter_from_request() {
		$encounter_id = isset( $_POST['encounter_id'] ) ? absint( wp_unslash( $_POST['encounter_id'] ) ) : 0;
		$encounter    = $encounter_id > 0 ? Encounters::find( $encounter_id ) : null;

		if ( empty( $encounter ) ) {
			wp_send_json_error( array( 'message' => __( 'That encounter could not be found.', 'doctor-ak-portal' ) ) );
		}

		if ( ! self::can_manage_encounter( $encounter ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		return $encounter;
	}

	/**
	 * Whether the current user may check a patient in / manage an encounter
	 * for a given doctor's appointment — the treating doctor themselves, or
	 * an administrator/Receptionist (same audience already trusted to
	 * manage appointments generally, see doctor_ak_manage_appointments).
	 *
	 * @param int $doctor_id Appointment's/encounter's doctor ID.
	 * @return bool
	 */
	private static function can_manage_appointment( $doctor_id ) {
		return current_user_can( 'manage_options' )
			|| current_user_can( 'doctor_ak_manage_appointments' )
			|| (int) $doctor_id === get_current_user_id();
	}

	/**
	 * @param array $encounter Decoded encounter row.
	 * @return bool
	 */
	private static function can_manage_encounter( array $encounter ) {
		return self::can_manage_appointment( $encounter['doctor_id'] );
	}

	/**
	 * Read-only access to an encounter's documents (prescription/bill PDF):
	 * everyone who can manage it, plus the patient it was recorded for —
	 * their own visits only.
	 *
	 * @param array $encounter Decoded encounter row.
	 * @return bool
	 */
	private static function can_view_encounter( array $encounter ) {
		if ( self::can_manage_encounter( $encounter ) ) {
			return true;
		}

		$user_id = get_current_user_id();

		return $user_id > 0 && (int) $encounter['patient_id'] === $user_id;
	}

	/**
	 * The logged-in patient's "Print medical history" link.
	 *
	 * @return string
	 */
	public static function medical_history_pdf_download_url() {
		return add_query_arg(
			array(
				'action' => 'doctor_ak_medical_history_pdf_download',
				'nonce'  => wp_create_nonce( self::MEDICAL_HISTORY_PDF_NONCE_ACTION ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * AJAX handler (GET): the logged-in patient's own medical history — every
	 * encounter recorded for them, newest first — as one PDF. Always the
	 * current user's own record; no patient ID is taken from the request.
	 *
	 * @return void
	 */
	public function handle_download_medical_history_pdf() {
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::MEDICAL_HISTORY_PDF_NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) );
		}

		$patient = wp_get_current_user();

		if ( ! $patient || ! $patient->ID ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ) );
		}

		$encounters = array_map(
			function ( $encounter ) {
				$encounter['problems']      = Encounter_Problems::for_encounter( $encounter['id'] );
				$encounter['prescriptions'] = Encounter_Prescriptions::for_encounter( $encounter['id'] );

				return $encounter;
			},
			Encounters::all_flat_for_admin( array( 'patient_id' => $patient->ID ) )
		);

		$pdf_bytes = Medical_History_Pdf::build( $patient, $encounters );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="medical-history-' . gmdate( 'Ymd' ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_bytes ) );

		echo $pdf_bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary PDF bytes, not HTML output.

		exit;
	}

	/**
	 * Whether the current user is a site administrator.
	 *
	 * @return bool
	 */
	private static function is_administrator() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may add/remove charges on this encounter's
	 * bill: anyone who can open the encounter while it's open; once it's
	 * closed (the patient checked out, the bill posted to billing), only an
	 * administrator. Problems, prescriptions and documents aren't affected.
	 *
	 * @param array $encounter Decoded encounter row.
	 * @return bool
	 */
	private static function can_edit_bill( array $encounter ) {
		return Encounters::STATUS_CLOSED !== $encounter['status'] || self::is_administrator();
	}

	/**
	 * Whether a bill line is the OPD consultation fee: the default "OPD
	 * Consultation" service, or a typed charge that starts with "OPD"
	 * ("OPD", "OPD fee", "OPD consultation charges"…) — but not something
	 * that merely mentions it, like "Lab tests (OPD)".
	 *
	 * @param string $description Charge description or service name.
	 * @return bool
	 */
	private static function is_opd_charge( $description ) {
		return Services::is_default_opd( $description ) || 1 === preg_match( '/^\s*opd\b/i', (string) $description );
	}

	/**
	 * Whether this encounter's appointment was booked for OPD Consultation —
	 * its fee is then already the bill's booked charge. Always false for a
	 * walk-in (no appointment, nothing charged yet).
	 *
	 * @param array $encounter Decoded encounter row.
	 * @return bool
	 */
	private static function appointment_includes_opd( array $encounter ) {
		if ( Encounters::is_walk_in( $encounter ) ) {
			return false;
		}

		$visit = Encounters::visit_data( $encounter );

		foreach ( (array) ( isset( $visit['service_ids'] ) ? $visit['service_ids'] : array() ) as $service_id ) {
			$service = Services::find( (int) $service_id );

			if ( $service && Services::is_default_opd( $service['name'] ) ) {
				return true;
			}
		}

		// Fallback: the names saved on the booking (a service since renamed or deleted).
		foreach ( explode( ',', (string) ( isset( $visit['service_name'] ) ? $visit['service_name'] : '' ) ) as $name ) {
			if ( Services::is_default_opd( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The full view-model for the encounter detail screen — see
	 * handle_get_encounter()'s docblock.
	 *
	 * @param array $encounter Decoded encounter row.
	 * @return array
	 */
	private static function encounter_view_model( array $encounter ) {
		$appointment = Encounters::visit_data( $encounter );
		$clinic      = $encounter['clinic_id'] > 0 ? Clinics::find( $encounter['clinic_id'] ) : null;

		$bill_items = Encounter_Bill_Items::for_encounter( $encounter['id'] );
		$bill_total = (float) ( isset( $appointment['charge'] ) ? $appointment['charge'] : 0 ) + Encounter_Bill_Items::total_for_encounter( $encounter['id'] );

		// The doctor's services for the "Add charge" picker — minus OPD
		// Consultation when the appointment already charged it (except for
		// administrators, who may add any charge).
		$opd_charged = ! self::is_administrator() && self::appointment_includes_opd( $encounter );
		$services    = array_values(
			array_filter(
				Services::get_for_doctor( $encounter['doctor_id'], null ),
				function ( $service ) use ( $opd_charged ) {
					return ! empty( $service['active'] ) && ! ( $opd_charged && self::is_opd_charge( $service['name'] ) );
				}
			)
		);

		return array(
			'encounter'     => array(
				'id'            => $encounter['id'],
				'status'        => $encounter['status'],
				'clinic_name'   => $clinic ? $clinic['name'] : '',
				// Full address for the detail banner — the lists only show the
				// short clinic name.
				'clinic_address' => $clinic ? implode( ', ', array_filter( array( $clinic['address'], $clinic['area_label'], $clinic['city_label'] ) ) ) : '',
				'checked_in_at' => $encounter['checked_in_at'],
				'legacy_note'   => $encounter['legacy_note'],
			),
			'appointment'   => $appointment,
			'problems'      => Encounter_Problems::for_encounter( $encounter['id'] ),
			'prescriptions' => Encounter_Prescriptions::for_encounter( $encounter['id'] ),
			'bill_items'    => $bill_items,
			'bill_total'    => $bill_total,
			// Whether this viewer may add/remove charges (closed → admins only).
			'can_edit_bill' => self::can_edit_bill( $encounter ),
			'services'      => $services,
			'reports'       => Encounter_Reports::for_encounter( $encounter['id'] ),
			'labs'          => self::lab_view_model( $encounter['id'] ),
			'medicines'     => Medicines::active_for_doctor( $encounter['doctor_id'] ),
			'prescription_pdf_url' => self::prescription_pdf_download_url( $encounter['id'] ),
			'bill_pdf_url'          => self::bill_pdf_download_url( $encounter['id'] ),
		);
	}
}

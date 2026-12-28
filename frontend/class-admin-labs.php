<?php
/**
 * Dashboard → Lab Tests: lab orders, partner labs and their prices, the
 * test catalog, packages, CSV price import/export and demo data.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Encounter_Report_Uploader;
use DoctorAKPortal\Includes\Lab_Demo_Data;
use DoctorAKPortal\Includes\Lab_Hours;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Packages;
use DoctorAKPortal\Includes\Lab_Price_Csv;
use DoctorAKPortal\Includes\Lab_Reviews;
use DoctorAKPortal\Includes\Lab_Test_Categories;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Profile_Picture_Uploader;
use DoctorAKPortal\Includes\Role_Permissions;
use DoctorAKPortal\Includes\Template_Loader;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Labs
 *
 * Administrators and receptionists (on by default for receptionists, who
 * run the front desk; switchable in Roles & Permissions). Orders: mark the
 * sample collected, record payment, upload the results (the patient and
 * doctor are told), cancel. Labs: name, logo, place, areas, home
 * collection and fee, booking days/times, closed dates, collection
 * centres, and the lab's price for each test. Tests: the catalog and its
 * categories. Packages: bundles of tests per lab. Prices: CSV export and
 * import (with a preview before anything changes). Demo data: install or
 * remove sample labs/tests for trying the flow.
 *
 * Every change is a plain form POST to admin-post.php that redirects back
 * with a notice.
 */
class Admin_Labs {

	const SECTION           = 'lab-tests';
	const NONCE_ACTION      = 'doctor_ak_admin_labs';
	const ORDER_ACTION      = 'doctor_ak_lab_order_action';
	const UPLOAD_ACTION     = 'doctor_ak_lab_results_upload';
	const LAB_ACTION        = 'doctor_ak_lab_save';
	const TEST_ACTION       = 'doctor_ak_lab_test_save';
	const PACKAGE_ACTION    = 'doctor_ak_lab_package_save';
	const CATEGORIES_ACTION = 'doctor_ak_lab_categories_save';
	const CSV_EXPORT_ACTION = 'doctor_ak_lab_prices_export';
	const CSV_UPLOAD_ACTION = 'doctor_ak_lab_prices_upload';
	const CSV_APPLY_ACTION  = 'doctor_ak_lab_prices_apply';
	const DEMO_ACTION       = 'doctor_ak_lab_demo';
	const LAB_DELETE_ACTION = 'doctor_ak_lab_delete';
	const REVIEW_ACTION     = 'doctor_ak_lab_review_status';
	const SETTINGS_ACTION   = 'doctor_ak_lab_booking_settings';
	const CSV_MAP_ACTION      = 'doctor_ak_lab_prices_map';
	const CSV_SKIPPED_ACTION  = 'doctor_ak_lab_prices_skipped';
	const CSV_TEMPLATE_ACTION = 'doctor_ak_lab_prices_template';
	const PACKAGE_DUPLICATE_ACTION = 'doctor_ak_lab_package_duplicate';
	const PACKAGE_ACTIVE_ACTION    = 'doctor_ak_lab_package_active';
	const PACKAGE_MIGRATE_ACTION   = 'doctor_ak_lab_packages_migrate';
	const PER_PAGE          = 20;

	/**
	 * Whether the current user may use this section.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		if ( current_user_can( 'manage_options' ) ) {
			return Role_Permissions::is_tab_allowed( Role_Permissions::ADMIN_KEY, self::SECTION );
		}

		return Admin_Dashboard::staff_can( self::SECTION );
	}

	/** Script handle of the shared "Choose a lab" dialog. */
	const PICKER_SCRIPT = 'doctor-ak-portal-lab-picker';

	/** AJAX action and nonce of staff's "Book lab test" dialog. */
	const BOOK_AJAX_ACTION = 'doctor_ak_admin_lab_book';

	/**
	 * Enqueues the "Book lab test" dialog (Lab Tests → Orders) with the
	 * shared lab picker.
	 *
	 * @return void
	 */
	public static function enqueue_booking() {
		self::enqueue_lab_picker();

		wp_enqueue_script( 'doctor-ak-portal-admin-lab-booking', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-lab-booking.js', array( self::PICKER_SCRIPT ), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-admin-lab-booking.js' ), true );

		wp_localize_script(
			'doctor-ak-portal-admin-lab-booking',
			'dakAdminLabBooking',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::BOOK_AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::BOOK_AJAX_ACTION ),
				'suggestLabel' => __( 'Send to the patient', 'doctor-ak-portal' ),
				'labels'  => array(
					'chooseLab'    => __( 'Choose lab', 'doctor-ak-portal' ),
					'changeLab'    => __( 'Change lab', 'doctor-ak-portal' ),
					/* translators: %s: test name. */
					'chooseFor'    => __( 'Choose a lab for %s', 'doctor-ak-portal' ),
					'noLab'        => __( 'No lab chosen', 'doctor-ak-portal' ),
					'patientPicks' => __( 'The patient chooses', 'doctor-ak-portal' ),
					'skip'         => __( 'No lab — let the patient choose', 'doctor-ak-portal' ),
					'notOnline'    => __( 'No partner lab offers this online', 'doctor-ak-portal' ),
					'package'      => __( 'Package', 'doctor-ak-portal' ),
					'remove'       => __( 'Remove', 'doctor-ak-portal' ),
					'visit'        => __( 'Visit the lab', 'doctor-ak-portal' ),
					'home'         => __( 'Home collection', 'doctor-ak-portal' ),
					'homeFree'     => __( 'Free home collection', 'doctor-ak-portal' ),
					'noHome'       => __( 'No home collection', 'doctor-ak-portal' ),
					'noDays'       => __( 'No free times in the coming days for this option.', 'doctor-ak-portal' ),
					'noMatch'      => __( 'No tests or packages match.', 'doctor-ak-portal' ),
					'onePackage'   => __( 'One health package per booking — remove the other one first.', 'doctor-ak-portal' ),
					'pickPatient'  => __( 'Please choose the patient first.', 'doctor-ak-portal' ),
					'pickTests'    => __( 'Please add at least one test or package.', 'doctor-ak-portal' ),
					'pickLabs'     => __( 'Please choose a lab for every test (or choose “Suggest only”).', 'doctor-ak-portal' ),
					'saving'       => __( 'Saving…', 'doctor-ak-portal' ),
					'generic'      => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					/* translators: %d: number of labs. */
					'nLabs'        => __( '%d labs', 'doctor-ak-portal' ),
					'oneLab'       => __( '1 lab', 'doctor-ak-portal' ),
				),
			)
		);
	}

	/**
	 * Enqueues the Add/Edit package form's script (the labs offering it:
	 * separate totals, a suggested price, tests a lab doesn't list).
	 *
	 * @return void
	 */
	public static function enqueue_package_form() {
		wp_enqueue_script( 'doctor-ak-portal-admin-lab-packages', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-admin-lab-packages.js', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-admin-lab-packages.js' ), true );

		wp_localize_script(
			'doctor-ak-portal-admin-lab-packages',
			'dakLabPackages',
			array(
				'discount' => 15,
				'labels'   => array(
					/* translators: 1: total, 2: number of tests. */
					'separate'     => __( 'Separately at this lab: %1$s for the %2$d tests.', 'doctor-ak-portal' ),
					/* translators: 1: total, 2: number of tests it lists. */
					'separatePart' => __( 'Separately at this lab: %1$s for the %2$d tests it lists.', 'doctor-ak-portal' ),
					/* translators: 1: suggested price, 2: percent off, 3: separate total. */
					'use'          => __( 'Use suggested price %1$s (%2$d%% off), was %3$s', 'doctor-ak-portal' ),
					/* translators: %d: percent. */
					'saves'        => __( 'Patients save %d%% against booking the tests separately here.', 'doctor-ak-portal' ),
					'noSaving'     => __( 'This price isn’t lower than booking the tests separately here.', 'doctor-ak-portal' ),
					/* translators: %s: test names. */
					'missing'      => __( 'Warning: this lab doesn’t list %s in its prices. You can still save it — patients can book the package here — but check with the lab.', 'doctor-ak-portal' ),
					'twice'        => __( 'This lab is already in the list — each lab can offer the package once. Remove one row.', 'doctor-ak-portal' ),
					'pickTests'    => __( 'Tick the tests above to see this lab’s prices.', 'doctor-ak-portal' ),
					'oneSelected'  => __( '1 selected', 'doctor-ak-portal' ),
					/* translators: %d: number of tests. */
					'nSelected'    => __( '%d selected', 'doctor-ak-portal' ),
				),
			)
		);
	}

	/**
	 * What the "Book lab test" dialog needs: every bookable test and health
	 * package, and the partner labs with their prices, areas and free times.
	 *
	 * @return array { patients, tests, packages, labs }
	 */
	public static function booking_data() {
		$tests    = Lab_Tests::all( true );
		$packages = array();
		$pkg_labs = array();

		// Each lab's offering of a package is its own choice (its own price).
		foreach ( Lab_Packages::all( array( 'active_only' => true ) ) as $package ) {
			foreach ( $package['offers'] as $offer ) {
				$packages[] = array(
					'key'     => $package['id'] . '-' . $offer['lab_id'],
					'id'      => $package['id'],
					'name'    => $package['name'],
					'lab_id'  => $offer['lab_id'],
					'price'   => $offer['price'],
					'home'    => $offer['home_sampling'],
					'testIds' => $package['test_ids'],
					'search'  => mb_strtolower( $package['name'] . ' ' . $package['description'] ),
				);
				$pkg_labs[] = $offer['lab_id'];
			}
		}

		$labs   = \DoctorAKPortal\Includes\Lab_Group_Bookings::lab_options( wp_list_pluck( $tests, 'id' ), true, $pkg_labs );
		$priced = array();

		foreach ( $labs as $lab ) {
			foreach ( (array) $lab['prices'] as $test_id => $price ) {
				$priced[ $test_id ] = isset( $priced[ $test_id ] ) ? min( $priced[ $test_id ], (float) $price ) : (float) $price;
			}
		}

		return array(
			'patients' => \DoctorAKPortal\Includes\Appointments::patient_picker_options(),
			'tests'    => array_values(
				array_map(
					function ( $test ) use ( $priced ) {
						return array(
							'id'     => $test['id'],
							'name'   => $test['name'],
							'prep'   => $test['preparation'],
							'from'   => isset( $priced[ $test['id'] ] ) ? $priced[ $test['id'] ] : null,
							'search' => mb_strtolower( $test['name'] . ' ' . $test['keywords'] ),
						);
					},
					$tests
				)
			),
			'packages' => $packages,
			'labs'     => $labs,
		);
	}

	/**
	 * AJAX: staff book lab tests for a patient (or suggest them, for the
	 * patient to book) — Lab Tests → Orders → "Book lab test", and the
	 * Patients list's "Book lab". The order belongs to the patient: it's in
	 * their portal's Lab tests tab and they're told about it.
	 *
	 * @return void
	 */
	public static function handle_book_ajax() {
		if ( ! check_ajax_referer( self::BOOK_AJAX_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cast below.
		$patient_id = isset( $_POST['patient_id'] ) ? absint( wp_unslash( $_POST['patient_id'] ) ) : 0;
		$mode       = isset( $_POST['mode'] ) && 'suggest' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'suggest' : 'book';
		$labs       = isset( $_POST['labs'] ) && is_array( $_POST['labs'] ) ? wp_unslash( $_POST['labs'] ) : array();
		$schedule   = array();

		foreach ( isset( $_POST['schedule'] ) && is_array( $_POST['schedule'] ) ? wp_unslash( $_POST['schedule'] ) : array() as $lab_id => $when ) {
			$when = (array) $when;

			$schedule[ absint( $lab_id ) ] = array(
				'collection' => isset( $when['collection'] ) ? sanitize_key( $when['collection'] ) : 'lab',
				'date'       => isset( $when['date'] ) ? sanitize_text_field( $when['date'] ) : '',
				'slot'       => isset( $when['slot'] ) ? sanitize_text_field( $when['slot'] ) : '',
			);
		}

		$by_test = array();

		foreach ( $labs as $test_id => $lab_id ) {
			$by_test[ absint( $test_id ) ] = absint( $lab_id );
		}

		unset( $by_test[0] );
		// phpcs:enable

		if ( 'suggest' === $mode ) {
			$result = \DoctorAKPortal\Includes\Lab_Group_Bookings::suggest_for_patient(
				$patient_id,
				$by_test,
				get_current_user_id(),
				isset( $_POST['notes'] ) ? sanitize_text_field( wp_unslash( $_POST['notes'] ) ) : ''
			);

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_suggested( $result, 'staff' );

			wp_send_json_success(
				array(
					'message'  => __( 'Tests sent to the patient to book. They’ve been notified.', 'doctor-ak-portal' ),
					'redirect' => self::section_url( array( 'status' => Lab_Orders::STATUS_SUGGESTED, 'search' => \DoctorAKPortal\Includes\Appointments::patient_number( $patient_id ), 'labs_notice' => 'lab_suggested' ) ),
				)
			);
		}

		$lines = array();

		foreach ( $by_test as $test_id => $lab_id ) {
			$lines[] = array(
				'test_id' => $test_id,
				'lab_id'  => $lab_id,
			);
		}

		$result = \DoctorAKPortal\Includes\Lab_Group_Bookings::book(
			array(
				'patient_id' => $patient_id,
				'lines'      => $lines,
				'package_id' => isset( $_POST['package_id'] ) ? absint( wp_unslash( $_POST['package_id'] ) ) : 0,
				'package_lab_id' => isset( $_POST['package_lab_id'] ) ? absint( wp_unslash( $_POST['package_lab_id'] ) ) : 0,
				'schedule'   => $schedule,
				'address'    => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
				'phone'      => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
				'notes'      => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
				'paid'       => ! empty( $_POST['paid'] ),
				'booked_by'  => get_current_user_id(),
				'source'     => \DoctorAKPortal\Includes\Lab_Group_Bookings::SOURCE_STAFF,
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		\DoctorAKPortal\Includes\Lab_Group_Bookings::notify_booked( $result );

		wp_send_json_success(
			array(
				'message'  => __( 'Booked. The patient has been notified.', 'doctor-ak-portal' ),
				'redirect' => self::section_url( array( 'status' => 'all', 'search' => '' !== $result[0]['group_ref'] ? $result[0]['group_ref'] : $result[0]['booking_ref'], 'labs_notice' => 'lab_booked' ) ),
			)
		);
	}

	/**
	 * Enqueues the "Choose a lab" dialog's script (doctor-ak-lab-picker.js);
	 * pages using it also print templates/modal/lab-picker-modal.php.
	 *
	 * @return void
	 */
	public static function enqueue_lab_picker() {
		if ( wp_script_is( self::PICKER_SCRIPT, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script( self::PICKER_SCRIPT, DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-lab-picker.js', array(), \DoctorAKPortal\Includes\Assets::version( 'assets/js/doctor-ak-lab-picker.js' ), true );

		wp_localize_script(
			self::PICKER_SCRIPT,
			'dakLabPicker',
			array(
				'labels' => array(
					'title'      => __( 'Choose a lab', 'doctor-ak-portal' ),
					'allCities'  => __( 'All cities', 'doctor-ak-portal' ),
					'otherAreas' => __( 'Other areas', 'doctor-ak-portal' ),
					'lowest'     => __( 'Lowest price', 'doctor-ak-portal' ),
					'chosen'     => __( 'Chosen', 'doctor-ak-portal' ),
					/* translators: %s: home collection fee. */
					'homeFee'    => __( 'Home collection +%s', 'doctor-ak-portal' ),
					'homeFree'   => __( 'Free home collection', 'doctor-ak-portal' ),
					'labOnly'    => __( 'Lab visit only', 'doctor-ak-portal' ),
				),
			)
		);
	}

	/**
	 * The section's URL with extra query args.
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
	 * How many bookings are waiting for their sample (menu badge).
	 *
	 * @return int
	 */
	public static function badge_count() {
		$counts = Lab_Orders::status_counts();

		return $counts[ Lab_Orders::STATUS_BOOKED ];
	}

	/**
	 * Renders the section.
	 *
	 * @param Template_Loader $loader Template loader.
	 * @return string
	 */
	public static function section_html( Template_Loader $loader ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation, filters and notices.
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'orders';
		$notice = isset( $_GET['labs_notice'] ) ? sanitize_key( wp_unslash( $_GET['labs_notice'] ) ) : '';
		$error  = isset( $_GET['labs_error'] ) ? sanitize_text_field( wp_unslash( $_GET['labs_error'] ) ) : '';
		$detail = isset( $_GET['labs_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['labs_detail'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : Lab_Orders::STATUS_BOOKED;
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
		$page   = isset( $_GET['lpage'] ) ? max( 1, absint( $_GET['lpage'] ) ) : 1;
		$import = isset( $_GET['import'] ) ? sanitize_key( wp_unslash( $_GET['import'] ) ) : '';
		$lab_id = isset( $_GET['lab'] ) ? absint( $_GET['lab'] ) : 0; // One lab's orders (from Dashboard → Labs).
		$pay    = isset( $_GET['payment'] ) ? sanitize_key( wp_unslash( $_GET['payment'] ) ) : ''; // Paid / Unpaid filter.
		$pay    = in_array( $pay, array( 'paid', 'unpaid' ), true ) ? $pay : '';
		// phpcs:enable

		$view = in_array( $view, array( 'orders', 'labs', 'tests', 'lab', 'test', 'packages', 'package', 'package_migrate', 'prices', 'reviews' ), true ) ? $view : 'orders';
		$data = array(
			'view'         => $view,
			'notice'       => $notice,
			'error'        => $error,
			'detail'       => $detail,
			'nonce_action' => self::NONCE_ACTION,
			'post_url'     => admin_url( 'admin-post.php' ),
			'urls'         => array(
				'orders'   => self::section_url(),
				'labs'     => self::section_url( array( 'view' => 'labs' ) ),
				'tests'    => self::section_url( array( 'view' => 'tests' ) ),
				'packages' => self::section_url( array( 'view' => 'packages' ) ),
				'prices'   => self::section_url( array( 'view' => 'prices' ) ),
				'reviews'  => self::section_url( array( 'view' => 'reviews' ) ),
			),
			'actions'      => array(
				'order'      => self::ORDER_ACTION,
				'upload'     => self::UPLOAD_ACTION,
				'lab'        => self::LAB_ACTION,
				'test'       => self::TEST_ACTION,
				'package'    => self::PACKAGE_ACTION,
				'categories' => self::CATEGORIES_ACTION,
				'csv_export' => self::CSV_EXPORT_ACTION,
				'csv_upload' => self::CSV_UPLOAD_ACTION,
				'csv_apply'  => self::CSV_APPLY_ACTION,
				'demo'       => self::DEMO_ACTION,
				'lab_delete' => self::LAB_DELETE_ACTION,
				'review'     => self::REVIEW_ACTION,
				'settings'   => self::SETTINGS_ACTION,
				'csv_map'      => self::CSV_MAP_ACTION,
				'csv_skipped'  => self::CSV_SKIPPED_ACTION,
				'csv_template' => self::CSV_TEMPLATE_ACTION,
				'package_duplicate' => self::PACKAGE_DUPLICATE_ACTION,
				'package_active'    => self::PACKAGE_ACTIVE_ACTION,
				'package_migrate'   => self::PACKAGE_MIGRATE_ACTION,
			),
			'counts'       => Lab_Orders::status_counts(),
			'demo'         => Lab_Demo_Data::installed(),
		);

		if ( 'orders' === $view ) {
			$status = array_key_exists( $status, Lab_Orders::statuses() ) || 'all' === $status ? $status : Lab_Orders::STATUS_BOOKED;
			$result = Lab_Orders::admin_query(
				array(
					'status'   => 'all' === $status ? '' : $status,
					'search'   => $search,
					'lab_id'   => $lab_id,
					'payment'  => $pay,
					'page'     => $page,
					'per_page' => self::PER_PAGE,
				)
			);

			$data['payment'] = $pay;

			$filter_lab = $lab_id > 0 ? Labs::find( $lab_id ) : null;

			$data['lab_filter']     = $filter_lab ? $filter_lab['name'] : '';
			$data['lab_filter_id']  = $filter_lab ? $filter_lab['id'] : 0;
			$data['counts']         = $filter_lab ? Lab_Orders::status_counts( $filter_lab['id'] ) : $data['counts'];

			$labs = array();

			foreach ( Labs::all() as $lab ) {
				$labs[ $lab['id'] ] = $lab;
			}

			// The "Book lab test" dialog (and ?book_patient=ID from the Patients list).
			$data['booking']      = self::booking_data();
			$data['book_patient'] = isset( $_GET['book_patient'] ) ? absint( $_GET['book_patient'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preselection.

			$data['status'] = $status;
			$data['search'] = $search;
			$data['page']   = $page;
			$data['pages']  = max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) );
			$data['total']  = $result['total'];
			$group_sizes = Lab_Orders::group_sizes( array_filter( wp_list_pluck( $result['rows'], 'group_ref' ) ) );

			$data['orders'] = array_map(
				function ( $order ) use ( $labs, $group_sizes ) {
					$patient = get_userdata( $order['patient_id'] );
					$doctor  = get_userdata( $order['doctor_id'] );
					$staff   = $order['booked_by'] > 0 ? get_userdata( $order['booked_by'] ) : null;
					$chosen  = array();

					foreach ( $order['items'] as $item ) {
						if ( $item['lab_id'] > 0 && isset( $labs[ $item['lab_id'] ] ) ) {
							$chosen[ $item['lab_id'] ] = $labs[ $item['lab_id'] ]['name'];
						}
					}

					$order['patient_number'] = \DoctorAKPortal\Includes\Appointments::patient_number( $order['patient_id'] );
					$order['booked_by_name'] = $staff ? ( trim( $staff->first_name . ' ' . $staff->last_name ) ?: $staff->display_name ) : '';
					$order['group_size']     = '' !== $order['group_ref'] && isset( $group_sizes[ $order['group_ref'] ] ) ? $group_sizes[ $order['group_ref'] ] : 0;
					$order['chosen_labs']    = array_values( $chosen );
					$order['patient_name']  = $patient ? ( trim( $patient->first_name . ' ' . $patient->last_name ) ?: $patient->display_name ) : __( 'Unknown patient', 'doctor-ak-portal' );
					$order['patient_phone'] = $patient ? (string) get_user_meta( $patient->ID, 'doctor_ak_phone_number', true ) : '';
					$order['doctor_name']   = $doctor ? ( trim( $doctor->first_name . ' ' . $doctor->last_name ) ?: $doctor->display_name ) : '';
					$order['lab_name']      = isset( $labs[ $order['lab_id'] ] ) ? $labs[ $order['lab_id'] ]['name'] : '';
					$order['visit_label']   = $order['preferred_date'] ? date_i18n( 'D, j M', strtotime( $order['preferred_date'] ) ) : '';

					return $order;
				},
				$result['rows']
			);
		} elseif ( 'labs' === $view ) {
			$data['labs']      = Labs::all();
			$data['offered']   = Labs::offered_counts();
			$data['discounts'] = Labs::max_discounts();
			$data['ratings']   = Lab_Reviews::summaries();
			// Booking window and clinic-wide holidays (the booking calendar).
			$data['booking_settings'] = array(
				'ahead_days' => Lab_Hours::book_ahead_days(),
				'holidays'   => Lab_Hours::holidays(),
				// Custom package discount (Lab_Bundles).
				'bundles_on' => '1' === (string) get_option( \DoctorAKPortal\Includes\Lab_Bundles::OPTION_ENABLED, '1' ),
				'bundles'    => \DoctorAKPortal\Includes\Lab_Bundles::tiers(),
			);
		} elseif ( 'tests' === $view ) {
			$data['tests']           = Lab_Tests::all();
			$data['categories']      = Lab_Test_Categories::all();
			$data['categories_text'] = Lab_Test_Categories::as_text();
		} elseif ( 'lab' === $view ) {
			$data['lab']          = $id > 0 ? Labs::find( $id ) : null;
			$data['prices']       = $data['lab'] ? Labs::price_rows_for_lab( $id ) : array();
			$data['centres']      = $data['lab'] ? Labs::centres_for_lab( $id ) : array();
			$data['tests']        = Lab_Tests::all();
			$data['days']         = Labs::days();
			$data['city_options'] = self::city_options();
			$data['area_options'] = self::area_options();
		} elseif ( 'test' === $view ) {
			$data['test']         = $id > 0 ? Lab_Tests::find( $id ) : null;
			$data['sample_types'] = Lab_Tests::sample_types();
			$data['types']        = Lab_Tests::types();
			$data['categories']   = Lab_Test_Categories::all();
		} elseif ( 'packages' === $view ) {
			$data['packages'] = Lab_Packages::all();
			$data['labs']     = array();
			$data['tests']    = Lab_Tests::find_many( array_merge( array( 0 ), ...array_map( function ( $p ) {
				return $p['test_ids'];
			}, $data['packages'] ) ) );
			$data['legacy']   = Lab_Packages::legacy_count();
			$data['warnings'] = array();
			$matrix           = Lab_Packages::lab_price_matrix();

			foreach ( $data['packages'] as $package ) {
				$data['warnings'][ $package['id'] ] = Lab_Packages::warnings( $package, $data['tests'], $matrix );
			}

			foreach ( Labs::all() as $lab ) {
				$data['labs'][ $lab['id'] ] = $lab;
			}
		} elseif ( 'package' === $view ) {
			$package         = $id > 0 ? Lab_Packages::find( $id ) : null;
			$package         = $package && $package['merged_into'] > 0 ? Lab_Packages::find( Lab_Packages::resolve_id( $id ) ) : $package;
			$data['package'] = $package;
			$data['labs']    = Labs::all();
			$data['tests']   = Lab_Tests::all();
			$data['matrix']  = Lab_Packages::lab_price_matrix();
			$data['warnings'] = $package ? Lab_Packages::warnings( $package, array_column( $data['tests'], null, 'id' ), $data['matrix'] ) : null;
		} elseif ( 'package_migrate' === $view ) {
			$data['plan'] = Lab_Packages::merge_preview();
			$data['labs'] = array();

			foreach ( Labs::all() as $lab ) {
				$data['labs'][ $lab['id'] ] = $lab;
			}

			$data['tests'] = array_column( Lab_Tests::all(), null, 'id' );
		} elseif ( 'reviews' === $view ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
			$rstatus = isset( $_GET['rstatus'] ) ? sanitize_key( wp_unslash( $_GET['rstatus'] ) ) : '';
			$rstatus = array_key_exists( $rstatus, Lab_Reviews::statuses() ) ? $rstatus : '';
			$result  = Lab_Reviews::admin_query(
				array(
					'status'   => $rstatus,
					'page'     => $page,
					'per_page' => 50,
				)
			);
			$labs    = array();

			foreach ( Labs::all() as $lab ) {
				$labs[ $lab['id'] ] = $lab['name'];
			}

			$data['review_status']   = $rstatus;
			$data['review_statuses'] = Lab_Reviews::statuses();
			$data['reviews']         = array_map(
				function ( $review ) use ( $labs ) {
					$patient = get_userdata( $review['patient_id'] );
					$order   = Lab_Orders::find( $review['order_id'] );

					$review['lab_name']     = isset( $labs[ $review['lab_id'] ] ) ? $labs[ $review['lab_id'] ] : '';
					$review['patient_name'] = $patient ? ( trim( $patient->first_name . ' ' . $patient->last_name ) ?: $patient->display_name ) : '—';
					$review['booking']      = $order && '' !== $order['booking_ref'] ? $order['booking_ref'] : sprintf( 'LAB-%04d', $review['order_id'] );

					return $review;
				},
				$result['rows']
			);
		} elseif ( 'prices' === $view ) {
			$data['labs']   = Labs::all();
			// The import in progress: map columns (no plan yet), then preview.
			$data['import']      = '' !== $import ? Lab_Price_Csv::session( $import ) : null;
			$data['import_step'] = isset( $_GET['step'] ) && 'preview' === $_GET['step'] ? 'preview' : 'map'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which step to show.
			$data['fields']      = Lab_Price_Csv::fields();
			$data['key']    = $import;
		}

		return $loader->get_template( 'dashboard/partials/admin-lab-tests.php', $data );
	}

	/**
	 * City names for the lab form: the admin's Settings → Locations cities and
	 * the cities labs already use.
	 *
	 * @return string[]
	 */
	private static function city_options() {
		$names = array();

		foreach ( \DoctorAKPortal\Includes\Locations::get_all() as $country ) {
			foreach ( isset( $country['cities'] ) ? (array) $country['cities'] : array() as $city ) {
				if ( ! empty( $city['name'] ) ) {
					$names[ mb_strtolower( $city['name'] ) ] = $city['name'];
				}
			}
		}

		foreach ( Labs::all() as $lab ) {
			if ( '' !== $lab['city'] ) {
				$names[ mb_strtolower( $lab['city'] ) ] = $lab['city'];
			}
		}

		natcasesort( $names );

		return array_values( $names );
	}

	/**
	 * Area names for the lab form's "Area of the main address": the areas in
	 * Settings → Locations and every area labs and their centres already use.
	 *
	 * @return string[]
	 */
	private static function area_options() {
		$names = array();

		foreach ( \DoctorAKPortal\Includes\Locations::get_all() as $country ) {
			foreach ( isset( $country['cities'] ) ? (array) $country['cities'] : array() as $city ) {
				foreach ( isset( $city['areas'] ) ? (array) $city['areas'] : array() as $area ) {
					$name = is_array( $area ) ? ( isset( $area['name'] ) ? (string) $area['name'] : '' ) : (string) $area;

					if ( '' !== trim( $name ) ) {
						$names[ mb_strtolower( trim( $name ) ) ] = trim( $name );
					}
				}
			}
		}

		foreach ( Labs::all() as $lab ) {
			foreach ( array_merge( array( $lab['area'] ), $lab['areas'] ) as $name ) {
				if ( '' !== trim( $name ) ) {
					$names[ mb_strtolower( trim( $name ) ) ] = trim( $name );
				}
			}
		}

		foreach ( Labs::all_centres() as $centres ) {
			foreach ( $centres as $centre ) {
				if ( '' !== trim( $centre['area'] ) ) {
					$names[ mb_strtolower( trim( $centre['area'] ) ) ] = trim( $centre['area'] );
				}
			}
		}

		natcasesort( $names );

		return array_values( $names );
	}

	/**
	 * Common checks for every POST: nonce and permission.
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
	 * Redirects back to the section.
	 *
	 * @param array          $args   Query args (view, status, …).
	 * @param string         $notice Notice slug.
	 * @param \WP_Error|null $error  Error to show instead.
	 * @param string         $detail Extra text for the notice (e.g. counts).
	 * @return void
	 */
	private static function back( array $args, $notice, $error = null, $detail = '' ) {
		if ( $error instanceof \WP_Error ) {
			$args['labs_error'] = rawurlencode( $error->get_error_message() );
		} else {
			// The public test / lab / category pages follow the catalog.
			if ( in_array( $notice, array( 'lab_saved', 'test_saved', 'categories_saved', 'package_saved', 'package_duplicated', 'package_activated', 'package_deactivated', 'packages_migrated' ), true ) ) {
				\DoctorAKPortal\Includes\Lab_Catalog::changed();
			} elseif ( in_array( $notice, array( 'csv_imported', 'demo_installed', 'demo_removed' ), true ) ) {
				\DoctorAKPortal\Includes\Lab_Catalog::changed( true );
			}

			$args['labs_notice'] = $notice;

			if ( '' !== $detail ) {
				$args['labs_detail'] = rawurlencode( $detail );
			}
		}

		wp_safe_redirect( self::section_url( $args ) );
		exit;
	}

	/**
	 * Where to return after an order action: the list the staff member was on.
	 *
	 * @return array
	 */
	private static function return_args() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$args = array();

		if ( ! empty( $_POST['return_status'] ) ) {
			$args['status'] = sanitize_key( wp_unslash( $_POST['return_status'] ) );
		}

		if ( ! empty( $_POST['return_search'] ) ) {
			$args['search'] = sanitize_text_field( wp_unslash( $_POST['return_search'] ) );
		}

		if ( ! empty( $_POST['return_payment'] ) && in_array( $_POST['return_payment'], array( 'paid', 'unpaid' ), true ) ) {
			$args['payment'] = sanitize_key( wp_unslash( $_POST['return_payment'] ) );
		}
		// phpcs:enable

		return $args;
	}

	/**
	 * POST: collected / paid / cancel on an order.
	 *
	 * @return void
	 */
	public static function handle_order_action() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		// phpcs:enable

		// Cash taken at collection ("Mark paid" stays for cash).
		if ( 'paid' === $do ) {
			Lab_Orders::mark_paid( $order_id, Lab_Orders::METHOD_CASH );
			self::back( self::return_args(), 'paid' );
		}

		// A cancelled booking paid online: refund it through the gateway.
		if ( 'refund' === $do ) {
			$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
			$result = \DoctorAKPortal\Includes\Lab_Payments::refund_order( $order_id, $reason );

			self::back( self::return_args(), is_wp_error( $result ) ? '' : 'refunded', is_wp_error( $result ) ? $result : null );
		}

		// A cancelled booking paid in cash: the money was handed back.
		if ( 'cash_refund' === $do ) {
			$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
			$result = Lab_Orders::mark_cash_refunded( $order_id, $reason, get_current_user_id() );

			self::back( self::return_args(), is_wp_error( $result ) ? '' : 'cash_refunded', is_wp_error( $result ) ? $result : null );
		}

		$result = Lab_Orders::set_status( $order_id, 'collected' === $do ? Lab_Orders::STATUS_COLLECTED : Lab_Orders::STATUS_CANCELLED );

		self::back( self::return_args(), 'collected' === $do ? 'collected' : 'cancelled', is_wp_error( $result ) ? $result : null );
	}

	/**
	 * POST (multipart): attaches the results file and tells the patient and
	 * doctor.
	 *
	 * @return void
	 */
	public static function handle_upload_results() {
		self::guard();

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$order    = Lab_Orders::find( $order_id );

		if ( ! $order ) {
			self::back( self::return_args(), '', new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'That lab order could not be found.', 'doctor-ak-portal' ) ) );
		}

		$file = isset( $_FILES['results'] ) && is_array( $_FILES['results'] ) ? $_FILES['results'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by the uploader.
		$id   = ( new Encounter_Report_Uploader() )->upload( $file, $order['patient_id'] );

		if ( is_wp_error( $id ) ) {
			self::back( self::return_args(), '', $id );
		}

		$result = Lab_Orders::attach_results( $order_id, $id, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			self::back( self::return_args(), '', $result );
		}

		Notification_Center::notify_lab_event( Lab_Orders::find( $order_id ), 'ready' );

		self::back( self::return_args(), 'uploaded' );
	}

	/**
	 * POST (multipart): adds or updates a lab — details, logo, centres and
	 * its price list.
	 *
	 * @return void
	 */
	public static function handle_save_lab() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$fields  = Labs::sanitize_from_request( $_POST );
		$prices  = Labs::sanitize_prices( isset( $_POST['prices'] ) ? $_POST['prices'] : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized by sanitize_prices().
		$centres = Labs::sanitize_centres( isset( $_POST['centres'] ) ? $_POST['centres'] : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized by sanitize_centres().
		$no_logo = ! empty( $_POST['remove_logo'] );
		// phpcs:enable

		if ( is_wp_error( $fields ) ) {
			self::back( array( 'view' => 'lab', 'id' => $id ), '', $fields );
		}

		if ( is_wp_error( $centres ) ) {
			self::back( array( 'view' => 'lab', 'id' => $id ), '', $centres );
		}

		// Logo: a new upload replaces the old one; "remove" clears it.
		if ( ! empty( $_FILES['logo']['name'] ) ) {
			$logo_id = ( new Profile_Picture_Uploader() )->upload( $_FILES['logo'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by the uploader.

			if ( is_wp_error( $logo_id ) ) {
				self::back( array( 'view' => 'lab', 'id' => $id ), '', $logo_id );
			}

			$fields['logo_id'] = (int) $logo_id;
		} elseif ( $no_logo ) {
			$fields['logo_id'] = 0;
		}

		if ( $id > 0 && Labs::find( $id ) ) {
			Labs::update( $id, $fields );
		} else {
			$id = Labs::create( $fields );
		}

		Labs::save_centres( $id, $centres );
		Labs::set_prices( $id, $prices );

		self::back( array( 'view' => 'labs' ), 'lab_saved' );
	}

	/**
	 * POST: deletes a lab that was never booked.
	 *
	 * @return void
	 */
	public static function handle_delete_lab() {
		self::guard();

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$result = Labs::delete( $id );

		if ( is_wp_error( $result ) ) {
			self::back( array( 'view' => 'lab', 'id' => $id ), '', $result );
		}

		\DoctorAKPortal\Includes\Lab_Catalog::changed();
		self::back( array( 'view' => 'labs' ), 'lab_deleted' );
	}

	/**
	 * POST: the booking calendar's settings — how many days ahead patients
	 * may book, and clinic-wide holidays.
	 *
	 * @return void
	 */
	public static function handle_booking_settings() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$ahead    = isset( $_POST['ahead_days'] ) ? absint( $_POST['ahead_days'] ) : Lab_Hours::DEFAULT_AHEAD_DAYS;
		$holidays = Lab_Hours::parse_holidays( isset( $_POST['holidays'] ) ? sanitize_textarea_field( wp_unslash( $_POST['holidays'] ) ) : '' );

		// Custom package discount: tiers of { tests, percent } (blank rows ignored).
		$bundle_on   = ! empty( $_POST['bundles_enabled'] );
		$bundle_rows = array();
		$bundle_min  = isset( $_POST['bundle_min'] ) && is_array( $_POST['bundle_min'] ) ? array_map( 'absint', wp_unslash( $_POST['bundle_min'] ) ) : array();
		$bundle_pct  = isset( $_POST['bundle_percent'] ) && is_array( $_POST['bundle_percent'] ) ? array_map( 'absint', wp_unslash( $_POST['bundle_percent'] ) ) : array();
		$has_bundles = isset( $_POST['bundle_form'] );
		// phpcs:enable

		foreach ( $bundle_min as $i => $min ) {
			if ( $min > 0 || ! empty( $bundle_pct[ $i ] ) ) {
				$bundle_rows[] = array(
					'min'     => $min,
					'percent' => isset( $bundle_pct[ $i ] ) ? $bundle_pct[ $i ] : 0,
				);
			}
		}

		if ( $has_bundles ) {
			$clean = \DoctorAKPortal\Includes\Lab_Bundles::clean_tiers( $bundle_rows );

			if ( count( $clean ) < count( $bundle_rows ) ) {
				self::back(
					array( 'view' => 'labs' ),
					'',
					new \WP_Error(
						'doctor_ak_lab_bundles_invalid',
						sprintf(
							/* translators: 1: fewest tests, 2: most tests, 3: largest percent. */
							__( 'Check the custom package discounts: each needs %1$d–%2$d tests and 1–%3$d%% off, a different number of tests, and a bigger discount for more tests.', 'doctor-ak-portal' ),
							\DoctorAKPortal\Includes\Lab_Bundles::MIN_TESTS,
							\DoctorAKPortal\Includes\Lab_Cart::MAX_TESTS,
							\DoctorAKPortal\Includes\Lab_Bundles::MAX_PERCENT
						)
					)
				);
			}

			if ( $bundle_on && ! $clean ) {
				self::back( array( 'view' => 'labs' ), '', new \WP_Error( 'doctor_ak_lab_bundles_empty', __( 'Add at least one custom package discount, or switch the discount off.', 'doctor-ak-portal' ) ) );
			}
		}

		if ( $ahead > \DoctorAKPortal\Includes\Lab_Orders::BOOK_AHEAD_DAYS ) {
			/* translators: %d: maximum days. */
			self::back( array( 'view' => 'labs' ), '', new \WP_Error( 'doctor_ak_lab_ahead_invalid', sprintf( __( 'Bookings can be allowed up to %d days ahead at most.', 'doctor-ak-portal' ), \DoctorAKPortal\Includes\Lab_Orders::BOOK_AHEAD_DAYS ) ) );
		}

		Lab_Hours::save_settings( $ahead, $holidays );

		if ( $has_bundles ) {
			\DoctorAKPortal\Includes\Lab_Bundles::save( $bundle_on, $bundle_rows );
			// The lab-test page prints the tiers: drop any cached copy of it.
			\DoctorAKPortal\Includes\Page_Cache::purge_all();
		}

		self::back( array( 'view' => 'labs' ), 'settings_saved' );
	}

	/**
	 * POST: hides or shows a lab review.
	 *
	 * @return void
	 */
	public static function handle_review_status() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id      = isset( $_POST['review_id'] ) ? absint( $_POST['review_id'] ) : 0;
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$rstatus = isset( $_POST['return_rstatus'] ) ? sanitize_key( wp_unslash( $_POST['return_rstatus'] ) ) : '';
		// phpcs:enable

		Lab_Reviews::set_status( $id, $status );

		self::back( array_filter( array( 'view' => 'reviews', 'rstatus' => $rstatus ) ), 'review_updated' );
	}

	/**
	 * POST: adds or updates a test.
	 *
	 * @return void
	 */
	public static function handle_save_test() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$fields = Lab_Tests::sanitize_from_request( $_POST );
		// phpcs:enable

		if ( is_wp_error( $fields ) ) {
			self::back( array( 'view' => 'test', 'id' => $id ), '', $fields );
		}

		$result = $id > 0 && Lab_Tests::find( $id ) ? Lab_Tests::update( $id, $fields ) : Lab_Tests::create( $fields );

		if ( is_wp_error( $result ) ) {
			self::back( array( 'view' => 'test', 'id' => $id ), '', $result );
		}

		self::back( array( 'view' => 'tests' ), 'test_saved' );
	}

	/**
	 * POST: saves the category list.
	 *
	 * @return void
	 */
	public static function handle_save_categories() {
		self::guard();

		$result = Lab_Test_Categories::save_from_text( isset( $_POST['categories'] ) ? sanitize_textarea_field( wp_unslash( $_POST['categories'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().

		self::back( array( 'view' => 'tests' ), 'categories_saved', is_wp_error( $result ) ? $result : null );
	}

	/**
	 * POST: adds or updates a package.
	 *
	 * @return void
	 */
	public static function handle_save_package() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$clean = Lab_Packages::sanitize_from_request( $_POST );
		// phpcs:enable

		if ( is_wp_error( $clean ) ) {
			self::back( array( 'view' => 'package', 'id' => $id ), '', $clean );
		}

		$id = Lab_Packages::save( $id, $clean['fields'], $clean['test_ids'], $clean['offers'] );

		// Duplicate from the Edit form: save first, then copy what was saved.
		if ( ! empty( $_POST['then_duplicate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
			// "2" = the "…with labs & prices" menu choice; the old checkbox still works too.
			self::duplicate_and_open( $id, ! empty( $_POST['with_offers'] ) || '2' === (string) $_POST['then_duplicate'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- verified in guard(); compared only.
		}

		self::back( array( 'view' => 'packages' ), 'package_saved' );
	}

	/**
	 * POST: copies a package ("<name> (copy)", its tests and description;
	 * its labs and prices only when "with_offers" is ticked) and opens the
	 * copy for editing.
	 *
	 * @return void
	 */
	public static function handle_duplicate_package() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		self::duplicate_and_open( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0, ! empty( $_POST['with_offers'] ) );
		// phpcs:enable
	}

	/**
	 * Copies a package and opens the copy (or goes back with the error).
	 *
	 * @param int  $id          Package ID.
	 * @param bool $with_offers Copy its labs and prices too.
	 * @return void
	 */
	private static function duplicate_and_open( $id, $with_offers ) {
		$copy = Lab_Packages::duplicate( $id, $with_offers );

		if ( is_wp_error( $copy ) ) {
			self::back( array( 'view' => 'packages' ), '', $copy );
		}

		self::back( array( 'view' => 'package', 'id' => $copy ), 'package_duplicated' );
	}

	/**
	 * POST: switches a package on or off (Packages list → Deactivate /
	 * Activate). Its labs keep their own switches and prices.
	 *
	 * @return void
	 */
	public static function handle_package_active() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$active = ! empty( $_POST['active'] );
		// phpcs:enable

		if ( ! Lab_Packages::find( $id ) ) {
			self::back( array( 'view' => 'packages' ), '', new \WP_Error( 'doctor_ak_lab_package_missing', __( 'That package could not be found.', 'doctor-ak-portal' ) ) );
		}

		Lab_Packages::set_active( $id, $active );

		self::back( array( 'view' => 'packages' ), $active ? 'package_activated' : 'package_deactivated' );
	}

	/**
	 * POST: Packages → Migrate packages → "Run migration". Works the plan out
	 * again on the server (the same one the preview showed), merges and
	 * converts; nothing is deleted and bookings aren't touched.
	 *
	 * @return void
	 */
	public static function handle_migrate_packages() {
		self::guard();

		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
			self::back( array( 'view' => 'package_migrate' ), '', new \WP_Error( 'doctor_ak_lab_migrate_confirm', __( 'Please tick the box to confirm you’ve checked the preview.', 'doctor-ak-portal' ) ) );
		}

		$result = Lab_Packages::merge_apply();

		self::back(
			array( 'view' => 'packages' ),
			'packages_migrated',
			null,
			sprintf(
				/* translators: 1: packages merged away, 2: merged groups, 3: packages given their lab as an offering, 4: groups left for manual handling. */
				__( '%1$d packages merged into %2$d; %3$d packages moved to the new lab offerings; %4$d groups left for you to sort out by hand.', 'doctor-ak-portal' ),
				$result['merged_packages'],
				$result['merged_groups'],
				$result['converted'],
				$result['conflicts']
			)
		);
	}

	/**
	 * POST: downloads every price as CSV.
	 *
	 * @return void
	 */
	public static function handle_prices_export() {
		self::guard();

		Lab_Price_Csv::export();
	}

	/**
	 * POST (multipart): reads a price CSV and shows what importing it would
	 * change — nothing is saved yet.
	 *
	 * @return void
	 */
	public static function handle_prices_upload() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$file   = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by the reader.
		$lab_id = isset( $_POST['lab_id'] ) ? absint( $_POST['lab_id'] ) : 0;
		// phpcs:enable

		$key = Lab_Price_Csv::start( $file, $lab_id );

		if ( is_wp_error( $key ) ) {
			self::back( array( 'view' => 'prices' ), '', $key );
		}

		self::back( array( 'view' => 'prices', 'import' => $key ), 'csv_read' );
	}

	/**
	 * POST: the column mapping for an uploaded file → the preview.
	 *
	 * @return void
	 */
	public static function handle_prices_map() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$key     = isset( $_POST['import'] ) ? sanitize_key( wp_unslash( $_POST['import'] ) ) : '';
		$mapping = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['map'] ) ) : array();
		// phpcs:enable

		$result = Lab_Price_Csv::set_mapping( $key, $mapping );

		if ( is_wp_error( $result ) ) {
			self::back( array( 'view' => 'prices', 'import' => $key ), '', $result );
		}

		self::back( array( 'view' => 'prices', 'import' => $key, 'step' => 'preview' ), 'csv_preview' );
	}

	/**
	 * POST: downloads the rows an import will skip (with why / how to fix).
	 *
	 * @return void
	 */
	public static function handle_prices_skipped() {
		self::guard();

		Lab_Price_Csv::download_skipped( isset( $_POST['import'] ) ? sanitize_key( wp_unslash( $_POST['import'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
	}

	/**
	 * POST: downloads the example import file.
	 *
	 * @return void
	 */
	public static function handle_prices_template() {
		self::guard();

		Lab_Price_Csv::template();
	}

	/**
	 * POST: carries out a previewed import.
	 *
	 * @return void
	 */
	public static function handle_prices_apply() {
		self::guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$key       = isset( $_POST['import'] ) ? sanitize_key( wp_unslash( $_POST['import'] ) ) : '';
		$decisions = array(
			'categories' => array(),
			'tests'      => array(),
		);

		// New categories: a hidden 0 before each checkbox, so unticked ones are known.
		foreach ( isset( $_POST['new_category'] ) && is_array( $_POST['new_category'] ) ? wp_unslash( $_POST['new_category'] ) : array() as $slug => $on ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and values sanitized here.
			$decisions['categories'][ sanitize_title( $slug ) ] = '1' === (string) $on;
		}

		foreach ( isset( $_POST['new_test'] ) && is_array( $_POST['new_test'] ) ? wp_unslash( $_POST['new_test'] ) : array() as $test_key => $choice ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and values sanitized here.
			$choice = sanitize_text_field( (string) $choice );

			$decisions['tests'][ preg_replace( '/[^a-z0-9]/', '', (string) $test_key ) ] = preg_match( '/^(create|skip|match:\d+)$/', $choice ) ? $choice : 'create';
		}
		// phpcs:enable

		$result = Lab_Price_Csv::apply( $key, $decisions );

		if ( is_wp_error( $result ) ) {
			self::back( array( 'view' => 'prices' ), '', $result );
		}

		$detail = sprintf(
			/* translators: 1: prices added, 2: prices updated, 3: unchanged, 4: new tests, 5: tests matched, 6: new categories, 7: rows skipped. */
			__( '%1$d prices added, %2$d updated, %3$d unchanged · %4$d new tests, %5$d matched to existing tests · %6$d new categories · %7$d skipped by choice.', 'doctor-ak-portal' ),
			$result['added'],
			$result['updated'],
			$result['unchanged'],
			$result['new_tests'],
			$result['matched'],
			$result['new_categories'],
			$result['skipped']
		);

		if ( $result['package_added'] + $result['package_updated'] + $result['package_unchanged'] > 0 ) {
			$detail .= ' ' . sprintf(
				/* translators: 1: labs added to packages, 2: package prices updated, 3: unchanged. */
				__( 'Packages: %1$d lab offerings added, %2$d updated, %3$d unchanged.', 'doctor-ak-portal' ),
				$result['package_added'],
				$result['package_updated'],
				$result['package_unchanged']
			);
		}

		self::back( array( 'view' => 'prices' ), 'csv_imported', null, $detail );
	}

	/**
	 * POST: installs or removes the demo data.
	 *
	 * @return void
	 */
	public static function handle_demo() {
		self::guard();

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().

		if ( 'remove' === $do ) {
			$counts = Lab_Demo_Data::remove();

			/* translators: 1: labs removed, 2: tests removed. */
			self::back( array( 'view' => 'labs' ), 'demo_removed', null, sprintf( __( '%1$d demo labs and %2$d demo tests removed.', 'doctor-ak-portal' ), $counts['labs'], $counts['tests'] ) );
		}

		$counts = Lab_Demo_Data::install();

		if ( is_wp_error( $counts ) ) {
			self::back( array( 'view' => 'labs' ), '', $counts );
		}

		/* translators: 1: labs, 2: tests, 3: prices, 4: packages. */
		self::back( array( 'view' => 'labs' ), 'demo_installed', null, sprintf( __( '%1$d labs, %2$d tests, %3$d prices and %4$d packages added.', 'doctor-ak-portal' ), $counts['labs'], $counts['tests'], $counts['prices'], $counts['packages'] ) );
	}
}

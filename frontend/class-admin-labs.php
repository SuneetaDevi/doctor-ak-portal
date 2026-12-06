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
		// phpcs:enable

		$view = in_array( $view, array( 'orders', 'labs', 'tests', 'lab', 'test', 'packages', 'package', 'prices', 'reviews' ), true ) ? $view : 'orders';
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
					'page'     => $page,
					'per_page' => self::PER_PAGE,
				)
			);

			$filter_lab = $lab_id > 0 ? Labs::find( $lab_id ) : null;

			$data['lab_filter']     = $filter_lab ? $filter_lab['name'] : '';
			$data['lab_filter_id']  = $filter_lab ? $filter_lab['id'] : 0;
			$data['counts']         = $filter_lab ? Lab_Orders::status_counts( $filter_lab['id'] ) : $data['counts'];

			$labs = array();

			foreach ( Labs::all() as $lab ) {
				$labs[ $lab['id'] ] = $lab;
			}

			$data['status'] = $status;
			$data['search'] = $search;
			$data['page']   = $page;
			$data['pages']  = max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) );
			$data['total']  = $result['total'];
			$data['orders'] = array_map(
				function ( $order ) use ( $labs ) {
					$patient = get_userdata( $order['patient_id'] );
					$doctor  = get_userdata( $order['doctor_id'] );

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

			foreach ( Labs::all() as $lab ) {
				$data['labs'][ $lab['id'] ] = $lab;
			}
		} elseif ( 'package' === $view ) {
			$data['package'] = $id > 0 ? Lab_Packages::find( $id ) : null;
			$data['labs']    = Labs::all();
			$data['tests']   = Lab_Tests::all();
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
			$data['import'] = '' !== $import ? Lab_Price_Csv::stored( $import ) : null;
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
			if ( in_array( $notice, array( 'lab_saved', 'test_saved', 'categories_saved', 'package_saved' ), true ) ) {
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

		if ( 'paid' === $do ) {
			Lab_Orders::mark_paid( $order_id );
			self::back( self::return_args(), 'paid' );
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

		Lab_Packages::save( $id, $clean['fields'], $clean['test_ids'] );

		self::back( array( 'view' => 'packages' ), 'package_saved' );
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

		$file = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by the parser.
		$plan = Lab_Price_Csv::parse( $file );

		if ( is_wp_error( $plan ) ) {
			self::back( array( 'view' => 'prices' ), '', $plan );
		}

		self::back( array( 'view' => 'prices', 'import' => Lab_Price_Csv::store( $plan ) ), 'csv_preview' );
	}

	/**
	 * POST: carries out a previewed import.
	 *
	 * @return void
	 */
	public static function handle_prices_apply() {
		self::guard();

		$key    = isset( $_POST['import'] ) ? sanitize_key( wp_unslash( $_POST['import'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$result = Lab_Price_Csv::apply( $key );

		if ( is_wp_error( $result ) ) {
			self::back( array( 'view' => 'prices' ), '', $result );
		}

		self::back(
			array( 'view' => 'prices' ),
			'csv_imported',
			null,
			sprintf(
				/* translators: 1: new tests, 2: prices added, 3: prices updated, 4: unchanged. */
				__( '%1$d new tests, %2$d prices added, %3$d updated, %4$d unchanged.', 'doctor-ak-portal' ),
				$result['new_tests'],
				$result['added'],
				$result['updated'],
				$result['unchanged']
			)
		);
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

<?php
/**
 * The patient's "Lab tests" tab: what the doctor suggested, booking it, and
 * the results.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Lab_Bundles;
use DoctorAKPortal\Includes\Lab_Geo;
use DoctorAKPortal\Includes\Lab_Group_Bookings;
use DoctorAKPortal\Includes\Lab_Hours;
use DoctorAKPortal\Includes\Lab_Orders;
use DoctorAKPortal\Includes\Lab_Payments;
use DoctorAKPortal\Includes\Lab_Reviews;
use DoctorAKPortal\Includes\Lab_Tests;
use DoctorAKPortal\Includes\Labs;
use DoctorAKPortal\Includes\Notification_Center;
use DoctorAKPortal\Includes\Roles;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Patient_Lab_Handler
 *
 * Builds the tab's view model (Patient_Dashboard renders it) and handles
 * what a patient does there: book suggested tests (a lab, lab visit or home
 * collection, and a time slot from that lab's hours — sensible choices
 * already made), cancel a booking before the sample is collected, and rate
 * the lab once it has been. A patient only ever sees and changes their own
 * orders. Labs in the patient's chosen city (Lab_Geo) are listed first.
 */
class Patient_Lab_Handler {

	const NONCE_ACTION = 'doctor_ak_patient_labs';

	/**
	 * Everything the tab shows for a patient.
	 *
	 * @param int $patient_id Patient user ID.
	 * @return array { orders: [...], saved_address: string }
	 */
	public static function view_model( $patient_id ) {
		$orders   = Lab_Orders::for_patient( $patient_id );
		$test_ids = array();
		$reviews  = Lab_Reviews::for_orders( wp_list_pluck( $orders, 'id' ) );
		$ratings  = Lab_Reviews::summaries();
		$location = Lab_Geo::current();

		foreach ( $orders as $order ) {
			foreach ( $order['items'] as $item ) {
				$test_ids[] = $item['test_id'];
			}
		}

		$tests     = Lab_Tests::find_many( $test_ids );
		$lab_names = array();

		foreach ( $orders as &$order ) {
			$doctor              = get_userdata( $order['doctor_id'] );
			$order['doctor_name'] = $doctor ? ( trim( $doctor->first_name . ' ' . $doctor->last_name ) ?: $doctor->display_name ) : '';
			$order['date_label']  = date_i18n( 'j M Y', strtotime( $order['created_at'] ) );

			// Test details for the patient (sample, how to prepare, report time).
			foreach ( $order['items'] as &$item ) {
				$test                = isset( $tests[ $item['test_id'] ] ) ? $tests[ $item['test_id'] ] : null;
				$item['sample']      = $test ? $test['sample_type_label'] : '';
				$item['preparation'] = $test ? $test['preparation'] : '';
				$item['report_time'] = $test ? $test['report_time'] : '';

				// The lab the doctor (or clinic) chose for it, with its price now.
				$item['chosen_lab']   = '';
				$item['chosen_price'] = null;

				if ( Lab_Orders::STATUS_SUGGESTED === $order['status'] && $item['lab_id'] > 0 ) {
					if ( ! isset( $lab_names[ $item['lab_id'] ] ) ) {
						$chosen_lab                  = Labs::find( $item['lab_id'] );
						$lab_names[ $item['lab_id'] ] = $chosen_lab && $chosen_lab['active'] ? $chosen_lab['name'] : '';
					}

					$item['chosen_lab']   = $lab_names[ $item['lab_id'] ];
					$item['chosen_price'] = '' !== $item['chosen_lab'] ? Lab_Group_Bookings::price_at( $item['lab_id'], $item['test_id'] ) : null;
				}
			}
			unset( $item );

			$order['quotes'] = array();

			if ( Lab_Orders::STATUS_SUGGESTED === $order['status'] ) {
				foreach ( Labs::quotes_for_tests( wp_list_pluck( $order['items'], 'test_id' ) ) as $quote ) {
					$missing = array();

					foreach ( $order['items'] as $item ) {
						if ( in_array( $item['test_id'], $quote['missing'], true ) ) {
							$missing[] = $item['test_name'];
						}
					}

					$lab       = $quote['lab'];
					$home_days = $quote['covers_all'] ? Lab_Hours::days( $lab, Lab_Hours::HOME ) : array();

					// All of them at this lab: a custom package (Lab_Bundles), as booking charges it.
					$deal = Lab_Bundles::apply( $quote['covers_all'] ? $quote['prices'] : array() );

					$order['quotes'][] = array(
						'lab_id'     => $lab['id'],
						'name'       => $lab['name'],
						'place'      => Labs::place_label( $lab ),
						'covers_all' => $quote['covers_all'],
						'missing'    => $missing,
						'subtotal'   => $quote['covers_all'] ? array_sum( $deal['prices'] ) : $quote['subtotal'],
						// Before the custom-package discount, and the discount.
						'list_subtotal'  => $quote['subtotal'],
						'bundle_percent' => $deal['percent'],
						'home'       => ! empty( $home_days ),
						'home_fee'   => $lab['home_collection_fee'],
						'in_city'    => $location ? Lab_Geo::in_city( $lab, $location['city'] ) : true,
						'rating'     => isset( $ratings[ $lab['id'] ] ) ? $ratings[ $lab['id'] ] : null,
						// Bookable days and slots for each way of giving the sample.
						'methods'    => $quote['covers_all'] ? array(
							Lab_Hours::VISIT => Lab_Hours::days( $lab, Lab_Hours::VISIT ),
							Lab_Hours::HOME  => $home_days,
						) : array(),
					);
				}

				// The lab the doctor (or staff) chose for every test, if one.
				$chosen = array();

				foreach ( $order['items'] as $item ) {
					$chosen[ $item['test_id'] ] = $item['lab_id'];
				}

				$chosen_labs = array_values( array_unique( array_filter( $chosen ) ) );
				$one_choice  = 1 === count( $chosen_labs ) && count( array_filter( $chosen ) ) === count( $chosen ) ? $chosen_labs[0] : 0;

				foreach ( $order['quotes'] as &$quote ) {
					$quote['doctor_choice'] = $one_choice > 0 && $quote['lab_id'] === $one_choice;
				}
				unset( $quote );

				// Labs in the patient's city first, then cheapest — the doctor's
				// choice of lab ahead of them all.
				usort(
					$order['quotes'],
					function ( $a, $b ) {
						if ( $a['covers_all'] !== $b['covers_all'] ) {
							return $a['covers_all'] ? -1 : 1;
						}

						if ( $a['doctor_choice'] !== $b['doctor_choice'] ) {
							return $a['doctor_choice'] ? -1 : 1;
						}

						if ( $a['in_city'] !== $b['in_city'] ) {
							return $a['in_city'] ? -1 : 1;
						}

						return $a['subtotal'] <=> $b['subtotal'];
					}
				);

				// Several labs: the doctor chose different labs for different
				// tests, or no one lab offers them all. The patient books each
				// test at a lab (sensible ones already chosen), one time per lab.
				$covers = in_array( true, wp_list_pluck( $order['quotes'], 'covers_all' ), true );
				$valid  = array_filter(
					$chosen_labs,
					function ( $lab_id ) use ( $order ) {
						foreach ( $order['quotes'] as $quote ) {
							if ( $quote['lab_id'] === $lab_id ) {
								return true;
							}
						}

						return false;
					}
				);

				$order['split'] = ( ! $covers || count( $valid ) > 1 ) && ! empty( $order['quotes'] );

				if ( $order['split'] ) {
					$order['split_plan'] = Lab_Group_Bookings::suggest_labs( wp_list_pluck( $order['items'], 'test_id' ), $chosen, $location ? $location['city'] : '' );
					$order['split_labs'] = Lab_Group_Bookings::lab_options( wp_list_pluck( $order['items'], 'test_id' ), true );
				}
			}

			$order['review']     = isset( $reviews[ $order['id'] ] ) ? $reviews[ $order['id'] ] : null;
			$order['can_review'] = Lab_Reviews::can_review( $order, $patient_id );

			$lab                  = $order['lab_id'] > 0 ? Labs::find( $order['lab_id'] ) : null;
			$order['lab_name']    = $lab ? $lab['name'] : '';
			$order['lab_place']   = $lab ? Labs::place_label( $lab ) : '';
			$order['visit_label'] = $order['preferred_date'] ? date_i18n( 'l, j M', strtotime( $order['preferred_date'] ) ) : '';
			$order['split']       = ! empty( $order['split'] );

			// Booked by the clinic's staff for the patient.
			$order['booked_by_clinic'] = $order['booked_by'] > 0 && get_userdata( $order['booked_by'] );

			// "Pay now": this order and the rest of its booking that's unpaid.
			$order['pay_amount'] = Lab_Payments::is_available() && Lab_Orders::is_payable( $order )
				? Lab_Payments::amount_for( Lab_Payments::orders_to_pay( $order['id'], $patient_id, true ) )
				: 0.0;
		}
		unset( $order );

		return array(
			'orders'        => $orders,
			// The parts of a booking made with several labs, shown together.
			'groups'        => Lab_Group_Bookings::group( $orders ),
			'saved_address' => (string) get_user_meta( $patient_id, Lab_Orders::ADDRESS_META_KEY, true ),
			'pay_nonce'     => wp_create_nonce( Lab_Payments::NONCE_ACTION ),
			'ajax_url'      => admin_url( 'admin-ajax.php' ),
		);
	}

	/**
	 * The logged-in patient, or a JSON error.
	 *
	 * @return \WP_User
	 */
	private static function patient_from_request() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page and try again.', 'doctor-ak-portal' ) ), 403 );
		}

		$user = wp_get_current_user();

		if ( ! $user->ID || ! in_array( Roles::PATIENT_ROLE, (array) $user->roles, true ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		return $user;
	}

	/**
	 * AJAX: books suggested tests — at one lab (lab_id, collection, date,
	 * slot), or each test at its own lab (labs[test_id] = lab_id, and
	 * schedule[lab_id][collection|date|slot] for every lab).
	 *
	 * @return void
	 */
	public function handle_book() {
		$user     = self::patient_from_request();
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in patient_from_request().
		$order    = Lab_Orders::find( $order_id );

		if ( ! $order || $order['patient_id'] !== (int) $user->ID ) {
			wp_send_json_error( array( 'message' => __( 'These lab tests could not be found.', 'doctor-ak-portal' ) ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in patient_from_request(); every value is cast below.
		$lines    = array();
		$schedule = array();

		if ( isset( $_POST['labs'] ) && is_array( $_POST['labs'] ) ) {
			foreach ( wp_unslash( $_POST['labs'] ) as $test_id => $lab_id ) {
				$lines[] = array(
					'test_id' => absint( $test_id ),
					'lab_id'  => absint( $lab_id ),
				);
			}

			foreach ( isset( $_POST['schedule'] ) && is_array( $_POST['schedule'] ) ? wp_unslash( $_POST['schedule'] ) : array() as $lab_id => $when ) {
				$schedule[ absint( $lab_id ) ] = self::clean_when( (array) $when );
			}
		} else {
			$lab_id = isset( $_POST['lab_id'] ) ? absint( wp_unslash( $_POST['lab_id'] ) ) : 0;

			foreach ( $order['items'] as $item ) {
				$lines[] = array(
					'test_id' => $item['test_id'],
					'lab_id'  => $lab_id,
				);
			}

			$schedule[ $lab_id ] = self::clean_when( wp_unslash( $_POST ) );
		}

		$result = Lab_Group_Bookings::book(
			array(
				'patient_id' => $user->ID,
				'order_id'   => $order_id,
				'lines'      => $lines,
				'schedule'   => $schedule,
				'address'    => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '',
				'notes'      => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
				'source'     => Lab_Group_Bookings::SOURCE_PORTAL,
			)
		);
		// phpcs:enable

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		Lab_Group_Bookings::notify_booked( $result );

		wp_send_json_success( array( 'message' => __( 'Booked! We’ll see you then — pay at collection.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * One lab's { collection, date, slot } from posted values.
	 *
	 * @param array $raw Raw values (already unslashed).
	 * @return array
	 */
	private static function clean_when( array $raw ) {
		return array(
			'collection' => isset( $raw['collection'] ) ? sanitize_key( $raw['collection'] ) : Lab_Hours::VISIT,
			'date'       => isset( $raw['date'] ) ? sanitize_text_field( $raw['date'] ) : '',
			'slot'       => isset( $raw['slot'] ) ? sanitize_text_field( $raw['slot'] ) : '',
		);
	}

	/**
	 * AJAX: the patient rates the lab of one of their bookings.
	 *
	 * @return void
	 */
	public function handle_review() {
		$user = self::patient_from_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in patient_from_request().
		$result = Lab_Reviews::add(
			isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0,
			$user->ID,
			isset( $_POST['rating'] ) ? absint( wp_unslash( $_POST['rating'] ) ) : 0,
			isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : ''
		);
		// phpcs:enable

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		\DoctorAKPortal\Includes\Lab_Catalog::changed();

		wp_send_json_success( array( 'message' => __( 'Thank you — your review helps other patients choose.', 'doctor-ak-portal' ) ) );
	}

	/**
	 * AJAX: cancels a booking (back to "to book").
	 *
	 * @return void
	 */
	public function handle_cancel() {
		$user     = self::patient_from_request();
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in patient_from_request().
		$result   = Lab_Orders::cancel_booking( $order_id, $user->ID );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Booking cancelled. You can book again any time.', 'doctor-ak-portal' ) ) );
	}
}

<?php
/**
 * Lab bookings with a lab chosen per test — one booking split across labs
 * when no single lab offers everything — for the patient's portal, a
 * doctor's suggestion and staff booking for a patient.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Group_Bookings
 *
 * book() turns tests (each with its lab) into one booked Lab_Orders row per
 * lab. Every row is a normal order — its own booking number, status,
 * timeline, results, payment and cancel — so the lab portal, Dashboard →
 * Lab Tests and payouts treat it exactly like any other booking. When there
 * is more than one, they share a group_ref (the first one's booking number)
 * so the patient sees one booking with a per-lab breakdown and a total.
 *
 * A doctor's suggestion stays a single "to book" order whose tests may
 * carry the lab the doctor chose (item lab_id); booking it moves the tests
 * of each lab into that lab's order (the first lab keeps the original row,
 * with its link to the visit).
 *
 * Prices are always the lab's live price at the moment of booking; nothing
 * the browser sends is trusted beyond which test goes to which lab.
 */
class Lab_Group_Bookings {

	/** Where a booking came from (orders.source). */
	const SOURCE_STAFF  = 'staff';
	const SOURCE_PORTAL = 'portal';

	/** User meta: a hash of the suggestion the patient was last told about, per order. */
	const NOTIFIED_META_PREFIX = 'doctor_ak_lab_notified_';

	/* ---------------------------------------------------------------------
	 * Labs and prices for a set of tests
	 * ------------------------------------------------------------------- */

	/**
	 * Every active lab offering at least one of the tests, with its price for
	 * each one it offers and what's needed to schedule it — what the lab
	 * pickers (encounter, portal, staff booking) show.
	 *
	 * @param int[] $test_ids  Test IDs.
	 * @param bool  $with_days Include the bookable days/slots per method (booking forms only).
	 * @param int[] $also_labs Labs to include even if they offer none of the tests (a package's lab).
	 * @return array List of { id, name, place, area, city, city_key, areas, search, prices: { test_id: price }, home, home_fee, covers_all, subtotal, methods? }.
	 */
	public static function lab_options( array $test_ids, $with_days = false, array $also_labs = array() ) {
		$test_ids = array_values( array_unique( array_filter( array_map( 'intval', $test_ids ) ) ) );
		$centres  = Labs::all_centres();
		$options  = array();
		$quotes   = Labs::quotes_for_tests( $test_ids );
		$listed   = array();

		foreach ( $quotes as $quote ) {
			$listed[ $quote['lab']['id'] ] = true;
		}

		foreach ( array_unique( array_map( 'intval', $also_labs ) ) as $lab_id ) {
			$lab = isset( $listed[ $lab_id ] ) ? null : Labs::find( $lab_id );

			if ( $lab && $lab['active'] ) {
				$quotes[] = array(
					'lab'        => $lab,
					'prices'     => array(),
					'missing'    => $test_ids,
					'covers_all' => empty( $test_ids ),
					'subtotal'   => 0.0,
				);
			}
		}

		foreach ( $quotes as $quote ) {
			$lab      = $quote['lab'];
			$branches = array_filter( array( $lab['area'] ) );
			$search   = array( $lab['name'], $lab['city'], $lab['address'], $lab['area'] );

			foreach ( isset( $centres[ $lab['id'] ] ) ? $centres[ $lab['id'] ] : array() as $centre ) {
				$branches[] = $centre['area'];
				$search[]   = $centre['name'] . ' ' . $centre['area'] . ' ' . $centre['address'];
			}

			$branches = array_values( array_unique( array_filter( array_map( 'trim', $branches ) ) ) );
			$home     = $lab['home_collection'] && ! empty( Lab_Hours::for_method( $lab, Lab_Hours::HOME ) );
			$option   = array(
				'id'         => $lab['id'],
				'name'       => $lab['name'],
				'place'      => Labs::place_label( $lab ),
				'area'       => '' !== $lab['area'] ? $lab['area'] : ( $branches ? $branches[0] : '' ),
				'city'       => $lab['city'],
				'city_key'   => Lab_Geo::key( $lab['city'] ),
				'areas'      => $branches,
				'search'     => mb_strtolower( implode( ' ', array_merge( $search, $lab['areas'] ) ) ),
				'prices'     => (object) $quote['prices'],
				'home'       => $home,
				'home_fee'   => (float) $lab['home_collection_fee'],
				'covers_all' => $quote['covers_all'],
				'subtotal'   => (float) $quote['subtotal'],
			);

			if ( $with_days ) {
				$option['methods'] = array(
					Lab_Hours::VISIT => Lab_Hours::days( $lab, Lab_Hours::VISIT ),
					Lab_Hours::HOME  => $home ? Lab_Hours::days( $lab, Lab_Hours::HOME ) : array(),
				);
			}

			$options[] = $option;
		}

		return $options;
	}

	/**
	 * A sensible lab for each test: one lab for everything when one offers
	 * it all (cheapest; in the patient's city first), otherwise the fewest
	 * labs that cover the tests, cheapest first. Labs already chosen (by the
	 * doctor) are kept when they still offer the test.
	 *
	 * @param int[]  $test_ids Test IDs.
	 * @param array  $chosen   test_id => lab_id already chosen (0 = none).
	 * @param string $city_key Prefer labs in this city (Lab_Geo::key), '' for any.
	 * @return array test_id => lab_id (0 when no lab offers the test).
	 */
	public static function suggest_labs( array $test_ids, array $chosen = array(), $city_key = '' ) {
		$test_ids = array_values( array_unique( array_filter( array_map( 'intval', $test_ids ) ) ) );
		$quotes   = Labs::quotes_for_tests( $test_ids );
		$offers   = array(); // lab_id => test_id => price.
		$in_city  = array(); // lab_id => bool.
		$plan     = array_fill_keys( $test_ids, 0 );

		foreach ( $quotes as $quote ) {
			$offers[ $quote['lab']['id'] ]  = $quote['prices'];
			$in_city[ $quote['lab']['id'] ] = '' === $city_key || Lab_Geo::key( $quote['lab']['city'] ) === $city_key;
		}

		// The doctor's (or staff's) own choices first, while still valid.
		foreach ( $chosen as $test_id => $lab_id ) {
			if ( isset( $plan[ (int) $test_id ], $offers[ (int) $lab_id ][ (int) $test_id ] ) ) {
				$plan[ (int) $test_id ] = (int) $lab_id;
			}
		}

		$open = array_keys(
			array_filter(
				$plan,
				function ( $lab_id ) {
					return 0 === $lab_id;
				}
			)
		);

		// Greedy cover: the lab taking the most remaining tests (in the city
		// first, then cheapest for those tests), until nothing is left.
		while ( $open ) {
			$best      = 0;
			$best_key  = null;

			foreach ( $offers as $lab_id => $prices ) {
				$covered = array_intersect( $open, array_keys( $prices ) );

				if ( ! $covered ) {
					continue;
				}

				$cost = 0.0;

				foreach ( $covered as $test_id ) {
					$cost += $prices[ $test_id ];
				}

				// Already used for another test: keep the booking with fewer labs.
				$used = in_array( $lab_id, $plan, true );
				$key  = array( count( $covered ), $in_city[ $lab_id ] ? 1 : 0, $used ? 1 : 0, -$cost );

				if ( null === $best_key || $key > $best_key ) {
					$best     = $lab_id;
					$best_key = $key;
				}
			}

			if ( ! $best ) {
				break; // What's left isn't offered anywhere.
			}

			foreach ( array_intersect( $open, array_keys( $offers[ $best ] ) ) as $test_id ) {
				$plan[ $test_id ] = $best;
			}

			$open = array_values( array_diff( $open, array_keys( $offers[ $best ] ) ) );
		}

		return $plan;
	}

	/* ---------------------------------------------------------------------
	 * Booking
	 * ------------------------------------------------------------------- */

	/**
	 * Books tests (and optionally one package) with a lab for each — one
	 * order per lab.
	 *
	 * @param array $args {
	 *     @type int    $patient_id Patient the booking is for (must be a patient account).
	 *     @type array  $lines      List of { test_id, lab_id } — the tests outside a package.
	 *     @type int    $package_id Optional health package (its tests are fixed).
	 *     @type int    $package_lab_id The lab whose offering of the package is booked (optional when only one lab offers it).
	 *     @type array  $schedule   lab_id => { collection 'lab'|'home', date 'Y-m-d', slot 'HH:MM' }.
	 *     @type string $address    Home-collection address (needed when any lab collects at home).
	 *     @type string $phone      Contact number (falls back to the patient's saved one).
	 *     @type string $notes      Notes for the lab(s).
	 *     @type bool   $paid       Payment already received (staff only).
	 *     @type string $payment_method Lab_Orders::METHOD_COLLECTION (default) or METHOD_LATER (pay online later / now).
	 *     @type int    $booked_by  Staff member booking for the patient (0 = the patient).
	 *     @type string $source     orders.source.
	 *     @type int    $order_id   A "to book" order (a doctor's suggestion) this books, or 0.
	 *     @type bool   $bundle     Apply the custom-package discount (Lab_Bundles) to each lab's tests — the public cart's checkout, when the patient chose a custom package. Always applied when booking a suggestion (order_id).
	 * }
	 * @return array|\WP_Error List of the booked orders (Lab_Orders::find()).
	 */
	public static function book( array $args ) {
		global $wpdb;

		$patient_id = isset( $args['patient_id'] ) ? (int) $args['patient_id'] : 0;
		$patient    = $patient_id > 0 ? get_userdata( $patient_id ) : null;

		if ( ! $patient || ! in_array( Roles::PATIENT_ROLE, (array) $patient->roles, true ) ) {
			return new \WP_Error( 'doctor_ak_lab_patient', __( 'Please choose the patient this booking is for.', 'doctor-ak-portal' ) );
		}

		$existing = null;

		if ( ! empty( $args['order_id'] ) ) {
			$existing = Lab_Orders::find( (int) $args['order_id'] );

			if ( ! $existing || $existing['patient_id'] !== $patient_id ) {
				return new \WP_Error( 'doctor_ak_lab_order_not_found', __( 'These lab tests could not be found.', 'doctor-ak-portal' ) );
			}

			if ( Lab_Orders::STATUS_SUGGESTED !== $existing['status'] ) {
				return new \WP_Error( 'doctor_ak_lab_order_booked', __( 'These lab tests are already booked.', 'doctor-ak-portal' ) );
			}
		}

		// Which tests go to which lab. A package is booked at one lab's
		// offering, priced as that lab offers it now.
		$package = null;

		if ( ! empty( $args['package_id'] ) ) {
			$definition = Lab_Packages::find( Lab_Packages::resolve_id( (int) $args['package_id'] ) );
			$pack_lab   = ! empty( $args['package_lab_id'] ) ? (int) $args['package_lab_id'] : 0;

			// No lab given: the only lab offering it.
			if ( ! $pack_lab && $definition ) {
				$live = array_values( array_filter( $definition['offers'], function ( $offer ) {
					return $offer['active'];
				} ) );
				$pack_lab = 1 === count( $live ) ? $live[0]['lab_id'] : 0;
			}

			$package = $definition && $pack_lab ? Lab_Packages::offer( $definition['id'], $pack_lab ) : null;

			if ( ! $package ) {
				return new \WP_Error( 'doctor_ak_lab_package_gone', $definition && ! $pack_lab && $definition['active'] ? __( 'Please choose the lab for the health package.', 'doctor-ak-portal' ) : __( 'That health package can no longer be booked.', 'doctor-ak-portal' ) );
			}
		}

		$buckets = array(); // lab_id => test_id[].

		foreach ( isset( $args['lines'] ) ? (array) $args['lines'] : array() as $line ) {
			$test_id = isset( $line['test_id'] ) ? (int) $line['test_id'] : 0;
			$lab_id  = isset( $line['lab_id'] ) ? (int) $line['lab_id'] : 0;

			if ( $test_id <= 0 ) {
				continue;
			}

			// A test the package already includes isn't charged again.
			if ( $package && in_array( $test_id, $package['test_ids'], true ) ) {
				continue;
			}

			if ( $lab_id <= 0 ) {
				$test = Lab_Tests::find( $test_id );

				/* translators: %s: test name. */
				return new \WP_Error( 'doctor_ak_lab_choose_lab', sprintf( __( 'Please choose a lab for %s.', 'doctor-ak-portal' ), $test ? $test['name'] : __( 'every test', 'doctor-ak-portal' ) ) );
			}

			$buckets[ $lab_id ][ $test_id ] = $test_id;
		}

		if ( $package && ! isset( $buckets[ $package['lab_id'] ] ) ) {
			$buckets[ $package['lab_id'] ] = array();
		}

		if ( empty( $buckets ) ) {
			return new \WP_Error( 'doctor_ak_lab_no_tests', __( 'Please choose at least one test.', 'doctor-ak-portal' ) );
		}

		// A suggestion's tests must all be booked (none dropped, none added).
		if ( $existing ) {
			$wanted = array_map( 'intval', wp_list_pluck( $existing['items'], 'test_id' ) );
			$given  = array();

			foreach ( $buckets as $tests ) {
				$given = array_merge( $given, array_values( $tests ) );
			}

			sort( $wanted );
			sort( $given );

			if ( $wanted !== $given ) {
				return new \WP_Error( 'doctor_ak_lab_tests_changed', __( 'Please choose a lab for every test on this list.', 'doctor-ak-portal' ) );
			}
		}

		$address  = isset( $args['address'] ) ? mb_substr( trim( (string) $args['address'] ), 0, 255 ) : '';
		$schedule = isset( $args['schedule'] ) ? (array) $args['schedule'] : array();
		$plans    = array();
		$any_home = false;

		// Check every lab before saving anything.
		foreach ( $buckets as $lab_id => $tests ) {
			$lab = Labs::find( $lab_id );

			if ( ! $lab || ! $lab['active'] ) {
				return new \WP_Error( 'doctor_ak_lab_unavailable', __( 'One of the chosen labs is no longer taking bookings. Please choose another lab.', 'doctor-ak-portal' ) );
			}

			$prices = array();

			if ( $tests ) {
				$quote = null;

				foreach ( Labs::quotes_for_tests( array_values( $tests ) ) as $candidate ) {
					if ( $candidate['lab']['id'] === $lab_id ) {
						$quote = $candidate;
						break;
					}
				}

				if ( ! $quote || ! $quote['covers_all'] ) {
					/* translators: %s: lab name. */
					return new \WP_Error( 'doctor_ak_lab_unavailable', sprintf( __( '%s doesn’t offer every test chosen for it any more. Please choose another lab for those tests.', 'doctor-ak-portal' ), $lab['name'] ) );
				}

				$prices = $quote['prices'];

				// The custom-package discount for this lab's tests: the public
				// cart (as Lab_Cart::quote() showed it) and a doctor's
				// suggestion being booked (as the patient's portal shows it).
				if ( ! empty( $args['bundle'] ) || $existing ) {
					$prices = Lab_Bundles::apply( $prices )['prices'];
				}
			}

			$when       = isset( $schedule[ $lab_id ] ) ? (array) $schedule[ $lab_id ] : array();
			$collection = isset( $when['collection'] ) && Lab_Hours::HOME === $when['collection'] ? Lab_Hours::HOME : Lab_Hours::VISIT;
			$is_package = $package && $package['lab_id'] === $lab_id;

			if ( Lab_Hours::HOME === $collection && ( ! $lab['home_collection'] || ( $is_package && ! $package['home_sampling'] ) ) ) {
				/* translators: %s: lab name. */
				return new \WP_Error( 'doctor_ak_lab_no_home', sprintf( __( '%s doesn’t collect samples at home. Please choose “Visit the lab” for it.', 'doctor-ak-portal' ), $lab['name'] ) );
			}

			$slot  = Lab_Hours::clean_time( isset( $when['slot'] ) ? $when['slot'] : '' );
			$date  = isset( $when['date'] ) ? (string) $when['date'] : '';
			$check = Lab_Hours::check( $lab, $collection, $date, $slot );

			if ( is_wp_error( $check ) ) {
				/* translators: 1: lab name, 2: what's wrong. */
				return new \WP_Error( $check->get_error_code(), sprintf( __( '%1$s: %2$s', 'doctor-ak-portal' ), $lab['name'], $check->get_error_message() ) );
			}

			$any_home = $any_home || Lab_Hours::HOME === $collection;

			$plans[ $lab_id ] = array(
				'lab'        => $lab,
				'tests'      => array_values( $tests ),
				'prices'     => $prices,
				'package'    => $is_package ? $package : null,
				'collection' => $collection,
				'date'       => $date,
				'slot'       => $slot,
			);
		}

		if ( $any_home && mb_strlen( $address ) < 8 ) {
			return new \WP_Error( 'doctor_ak_lab_address_required', __( 'Please enter the full address for home sample collection.', 'doctor-ak-portal' ) );
		}

		$phone = Lab_Bookings::clean_phone( isset( $args['phone'] ) ? $args['phone'] : '' );
		$phone = '' !== $phone ? $phone : Lab_Bookings::clean_phone( (string) get_user_meta( $patient_id, 'doctor_ak_phone_number', true ) );

		// The patient's own portal booking never asked for one (the lab calls
		// the number on their account, if any); everyone else must give one.
		$source = isset( $args['source'] ) ? sanitize_key( $args['source'] ) : self::SOURCE_PORTAL;

		if ( '' === $phone && self::SOURCE_PORTAL !== $source ) {
			return new \WP_Error( 'doctor_ak_lab_phone_required', __( 'Please enter a mobile number the lab can call on.', 'doctor-ak-portal' ) );
		}

		// Save: the first lab keeps the suggestion's own row (its visit link).
		$now       = current_time( 'mysql' );
		$notes     = isset( $args['notes'] ) ? mb_substr( trim( (string) $args['notes'] ), 0, 500 ) : '';
		$booked_by = isset( $args['booked_by'] ) ? (int) $args['booked_by'] : 0;
		$paid      = ! empty( $args['paid'] );
		$method    = $paid ? Lab_Orders::METHOD_CASH : ( isset( $args['payment_method'] ) && Lab_Orders::METHOD_LATER === $args['payment_method'] ? Lab_Orders::METHOD_LATER : Lab_Orders::METHOD_COLLECTION );
		$items_by  = array();
		$order_ids = array();

		if ( $existing ) {
			foreach ( $existing['items'] as $item ) {
				$items_by[ $item['test_id'] ] = $item;
			}
		}

		foreach ( array_values( $plans ) as $index => $plan ) {
			$lab      = $plan['lab'];
			$pkg      = $plan['package'];
			$share    = Lab_Bookings::shares( $lab, $plan['prices'], $pkg ? $pkg['price'] : 0 );
			$length   = Lab_Hours::slot_length( $lab );
			$home_fee = Lab_Hours::HOME === $plan['collection'] ? (float) $lab['home_collection_fee'] : 0.0;
			$row      = array(
				'patient_id'     => $patient_id,
				'lab_id'         => $lab['id'],
				'status'         => Lab_Orders::STATUS_BOOKED,
				'collection'     => $plan['collection'],
				'preferred_date' => $plan['date'],
				'time_window'    => Lab_Hours::window_for( $plan['slot'] ),
				'slot_time'      => $plan['slot'] . '-' . Lab_Hours::time_value( Lab_Hours::minutes( $plan['slot'] ) + $length ),
				'address'        => Lab_Hours::HOME === $plan['collection'] ? $address : '',
				'patient_notes'  => $notes,
				'home_fee'       => $home_fee,
				'total'          => array_sum( $plan['prices'] ) + ( $pkg ? (float) $pkg['price'] : 0.0 ) + $home_fee,
				'is_paid'        => $paid ? 1 : 0,
				'payment_status' => $paid ? Lab_Orders::PAYMENT_PAID : Lab_Orders::PAYMENT_UNPAID,
				'payment_method' => $method,
				'paid_at'        => $paid ? $now : null,
				'share_amount'   => $share['total'],
				'booked_at'      => $now,
				'source'         => $source,
				'phone'          => $phone,
				'package_id'     => $pkg ? $pkg['id'] : 0,
				'package_name'   => $pkg ? mb_substr( $pkg['name'], 0, 191 ) : '',
				'package_price'  => $pkg ? (float) $pkg['price'] : 0,
				'booked_by'      => $booked_by,
				'updated_at'     => $now,
			);

			if ( $existing && 0 === $index ) {
				$order_id = $existing['id'];
				$wpdb->update( Lab_Orders::table_name(), $row, array( 'id' => $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				$row['created_at'] = $now;

				if ( $existing ) {
					// Another lab's part of the same visit's tests.
					$row['doctor_id']      = $existing['doctor_id'];
					$row['encounter_id']   = $existing['encounter_id'];
					$row['appointment_id'] = $existing['appointment_id'];
				}

				$inserted = $wpdb->insert( Lab_Orders::table_name(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$order_id = $inserted ? (int) $wpdb->insert_id : 0;

				if ( ! $order_id ) {
					return new \WP_Error( 'doctor_ak_lab_save_failed', __( 'We couldn’t save the booking. Please try again.', 'doctor-ak-portal' ) );
				}
			}

			$order_ids[] = $order_id;

			// "Already paid" at booking: paid from the start, so the paid hook
			// (Billing's lab ledger) hears about it as Lab_Orders::mark_paid() would.
			if ( $paid ) {
				/** This action is documented in Lab_Orders::mark_paid(). */
				do_action( 'doctor_ak_lab_order_paid', (int) $order_id, $method );
			}

			// The package's tests (included in its price), then the rest at this lab's price.
			if ( $pkg ) {
				foreach ( Lab_Tests::find_many( $pkg['test_ids'] ) as $test ) {
					self::save_item( $order_id, null, $test['id'], $test['name'], 0, $pkg['name'], 0, $lab['id'] );
				}
			}

			foreach ( $plan['tests'] as $test_id ) {
				$existing_item = isset( $items_by[ $test_id ] ) ? $items_by[ $test_id ] : null;
				$test          = $existing_item ? null : Lab_Tests::find( $test_id );

				self::save_item(
					$order_id,
					$existing_item ? $existing_item['id'] : null,
					$test_id,
					$existing_item ? $existing_item['test_name'] : ( $test ? $test['name'] : '' ),
					$plan['prices'][ $test_id ],
					$existing_item ? $existing_item['note'] : '',
					isset( $share['tests'][ $test_id ] ) ? $share['tests'][ $test_id ] : 0,
					$lab['id']
				);
			}

			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Lab_Orders::table_name() . " SET booking_ref = %s WHERE id = %d AND booking_ref = ''", Lab_Bookings::ref_for( $order_id ), $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}

		// More than one lab: one booking, tied together by the first booking number.
		if ( count( $order_ids ) > 1 ) {
			$first = Lab_Orders::find( $order_ids[0] );

			foreach ( $order_ids as $order_id ) {
				$wpdb->update( Lab_Orders::table_name(), array( 'group_ref' => $first['booking_ref'] ), array( 'id' => $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		if ( $any_home ) {
			update_user_meta( $patient_id, Lab_Orders::ADDRESS_META_KEY, $address );
		}

		if ( '' !== $phone && '' === (string) get_user_meta( $patient_id, 'doctor_ak_phone_number', true ) ) {
			update_user_meta( $patient_id, 'doctor_ak_phone_number', $phone );
		}

		return array_values( array_filter( array_map( array( Lab_Orders::class, 'find' ), $order_ids ) ) );
	}

	/**
	 * Staff suggest tests for a patient without booking a time ("the
	 * patient books"): one "to book" order, each test optionally with the
	 * lab staff chose for it. The patient books it from their portal, the
	 * same as a doctor's suggestion.
	 *
	 * @param int   $patient_id Patient.
	 * @param array $labs_by_test test_id => lab_id (0 = the patient chooses).
	 * @param int   $booked_by  Staff member.
	 * @param string $note      Note for the patient on every test.
	 * @return array|\WP_Error The order.
	 */
	public static function suggest_for_patient( $patient_id, array $labs_by_test, $booked_by, $note = '' ) {
		global $wpdb;

		$patient = get_userdata( (int) $patient_id );

		if ( ! $patient || ! in_array( Roles::PATIENT_ROLE, (array) $patient->roles, true ) ) {
			return new \WP_Error( 'doctor_ak_lab_patient', __( 'Please choose the patient this booking is for.', 'doctor-ak-portal' ) );
		}

		$tests = Lab_Tests::find_many( array_keys( $labs_by_test ) );
		$tests = array_filter(
			$tests,
			function ( $test ) {
				return $test['active'];
			}
		);

		if ( empty( $tests ) ) {
			return new \WP_Error( 'doctor_ak_lab_no_tests', __( 'Please choose at least one test.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lab_Orders::table_name(),
			array(
				'patient_id' => (int) $patient_id,
				'status'     => Lab_Orders::STATUS_SUGGESTED,
				'source'     => self::SOURCE_STAFF,
				'booked_by'  => (int) $booked_by,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		$order_id = (int) $wpdb->insert_id;

		if ( ! $order_id ) {
			return new \WP_Error( 'doctor_ak_lab_save_failed', __( 'We couldn’t save the booking. Please try again.', 'doctor-ak-portal' ) );
		}

		foreach ( $tests as $test ) {
			$lab_id = (int) $labs_by_test[ $test['id'] ];
			$price  = $lab_id > 0 ? self::price_at( $lab_id, $test['id'] ) : null;

			// A lab that doesn't offer the test is dropped (the patient chooses).
			self::save_item( $order_id, null, $test['id'], $test['name'], 0, mb_substr( (string) $note, 0, 255 ), 0, null !== $price ? $lab_id : 0 );
		}

		return Lab_Orders::find( $order_id );
	}

	/**
	 * A lab's live price for a test, or null when it doesn't offer it.
	 *
	 * @param int $lab_id  Lab.
	 * @param int $test_id Test.
	 * @return float|null
	 */
	public static function price_at( $lab_id, $test_id ) {
		foreach ( Labs::quotes_for_tests( array( (int) $test_id ) ) as $quote ) {
			if ( $quote['lab']['id'] === (int) $lab_id ) {
				return (float) $quote['prices'][ (int) $test_id ];
			}
		}

		return null;
	}

	/**
	 * Inserts an item, or moves/updates an existing one.
	 *
	 * @param int      $order_id Order it belongs to.
	 * @param int|null $item_id  Existing item, or null to insert.
	 * @param int      $test_id  Test.
	 * @param string   $name     Test name as booked.
	 * @param float    $price    Price.
	 * @param string   $note     Note (doctor's note, or the package name).
	 * @param float    $share    Platform's share of the price.
	 * @param int      $lab_id   Lab it's booked (or suggested) at.
	 * @return void
	 */
	private static function save_item( $order_id, $item_id, $test_id, $name, $price, $note, $share, $lab_id ) {
		global $wpdb;

		$row = array(
			'order_id'     => (int) $order_id,
			'test_id'      => (int) $test_id,
			'test_name'    => mb_substr( (string) $name, 0, 191 ),
			'price'        => (float) $price,
			'share_amount' => (float) $share,
			'note'         => mb_substr( (string) $note, 0, 255 ),
			'lab_id'       => (int) $lab_id,
		);

		if ( $item_id ) {
			$wpdb->update( Lab_Orders::items_table_name(), $row, array( 'id' => (int) $item_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->insert( Lab_Orders::items_table_name(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/* ---------------------------------------------------------------------
	 * Grouping for display
	 * ------------------------------------------------------------------- */

	/**
	 * Orders grouped as the patient sees them: the parts of one multi-lab
	 * booking together (in the position of the newest part), every other
	 * order on its own.
	 *
	 * @param array $orders Orders (Lab_Orders::find()), in display order.
	 * @return array List of groups: { ref, orders: [...], total, labs: int }.
	 */
	public static function group( array $orders ) {
		$groups = array();
		$index  = array();

		foreach ( $orders as $order ) {
			$key = '' !== $order['group_ref'] && Lab_Orders::STATUS_CANCELLED !== $order['status'] ? 'g:' . $order['group_ref'] : 'o:' . $order['id'];

			if ( ! isset( $index[ $key ] ) ) {
				$index[ $key ] = count( $groups );
				$groups[]      = array(
					'ref'    => 0 === strpos( $key, 'g:' ) ? $order['group_ref'] : '',
					'orders' => array(),
					'total'  => 0.0,
				);
			}

			$groups[ $index[ $key ] ]['orders'][] = $order;
			$groups[ $index[ $key ] ]['total']   += (float) $order['total'];
		}

		foreach ( $groups as &$group ) {
			$group['labs'] = count( $group['orders'] );
		}
		unset( $group );

		return $groups;
	}

	/* ---------------------------------------------------------------------
	 * Messages
	 * ------------------------------------------------------------------- */

	/**
	 * Tells everyone about a new booking (one or several labs): the patient
	 * once — portal notification, email (if they get booking emails) and,
	 * through 'doctor_ak_lab_booking_sms', an SMS gateway if one is plugged
	 * in — with every lab's tests, day and time, the amount due, how it's
	 * paid and how to prepare; and each lab its own booking (lab portal),
	 * plus the clinic's staff when the patient booked it themselves.
	 *
	 * @param array $orders The booked orders (book()).
	 * @return void
	 */
	public static function notify_booked( array $orders ) {
		if ( empty( $orders ) ) {
			return;
		}

		$first     = $orders[0];
		$patient   = get_userdata( $first['patient_id'] );
		$by_staff  = $first['booked_by'] > 0;
		$total     = 0.0;
		$lines     = array();
		$sms_parts = array();

		foreach ( $orders as $order ) {
			$lab   = Labs::find( $order['lab_id'] );
			$name  = $lab ? $lab['name'] : '';
			$when  = Lab_Bookings::when_label( $order );
			$where = 'home' === $order['collection']
				? __( 'Home sample collection', 'doctor-ak-portal' ) . ( '' !== $order['address'] ? ' — ' . $order['address'] : '' )
				: __( 'Lab visit', 'doctor-ak-portal' ) . ( $lab && '' !== Labs::place_label( $lab ) ? ' — ' . Labs::place_label( $lab ) : '' );

			$total += (float) $order['total'];

			$lines[] = array(
				'order' => $order,
				'lab'   => $name,
				'when'  => $when,
				'where' => $where,
				'tests' => implode( ', ', wp_list_pluck( $order['items'], 'test_name' ) ),
			);

			$sms_parts[] = $name . ' ' . $when;

			// The lab's own logins (lab portal) — and the clinic's staff when
			// the patient booked it themselves (staff already know otherwise).
			if ( $by_staff ) {
				foreach ( Lab_Staff::active_ids_for_lab( (int) $order['lab_id'] ) as $lab_user_id ) {
					Notification_Center::record_for(
						$lab_user_id,
						Notification_Center::TYPE_LAB,
						sprintf(
							/* translators: 1: booking number, 2: number of tests, 3: "home collection" or "lab visit", 4: day and time. */
							_n( 'New booking %1$s: %2$d test (%3$s, %4$s).', 'New booking %1$s: %2$d tests (%3$s, %4$s).', count( $order['items'] ), 'doctor-ak-portal' ),
							$order['booking_ref'],
							count( $order['items'] ),
							'home' === $order['collection'] ? __( 'home collection', 'doctor-ak-portal' ) : __( 'lab visit', 'doctor-ak-portal' ),
							$when
						),
						0
					);
				}
			} else {
				Notification_Center::notify_lab_event( $order, 'booked' );
			}

			/** This action is documented in includes/class-lab-bookings.php. */
			do_action( 'doctor_ak_lab_booking_placed', $order );
		}

		if ( ! $patient ) {
			return;
		}

		$ref      = '' !== $first['group_ref'] ? $first['group_ref'] : $first['booking_ref'];
		$money    = Lab_Catalog::money( $total );
		$pay_note = self::payment_note( $orders );
		$labs_txt = implode( '; ', wp_list_pluck( $lines, 'lab' ) );

		// Portal notification (the bell).
		Notification_Center::record_for(
			$patient->ID,
			Notification_Center::TYPE_LAB,
			sprintf(
				/* translators: 1: "booked for you by the clinic" or "booked", 2: booking number, 3: lab(s), 4: amount, 5: "Pay at collection" or "Paid". */
				__( 'Lab tests %1$s — %2$s at %3$s. Amount: %4$s (%5$s). Open “Lab tests” for the times and how to prepare.', 'doctor-ak-portal' ),
				$by_staff ? __( 'booked for you by the clinic', 'doctor-ak-portal' ) : __( 'booked', 'doctor-ak-portal' ),
				$ref,
				$labs_txt,
				$money,
				$pay_note
			),
			$first['appointment_id']
		);

		$phone = '' !== $first['phone'] ? $first['phone'] : (string) get_user_meta( $patient->ID, 'doctor_ak_phone_number', true );

		if ( '' !== $phone ) {
			/* translators: 1: booking number, 2: labs with day and time, 3: amount, 4: "Pay at collection" or "Paid". */
			$sms = sprintf( __( 'Lab booking %1$s: %2$s. Amount %3$s (%4$s).', 'doctor-ak-portal' ), $ref, implode( '; ', $sms_parts ), $money, $pay_note );

			/** This action is documented in includes/class-lab-bookings.php. */
			do_action( 'doctor_ak_lab_booking_sms', $phone, $sms, $first );
		}

		if ( ! Notifications::user_wants( $patient->ID, 'booking' ) ) {
			return;
		}

		$details = array( array( __( 'Booking number', 'doctor-ak-portal' ), $ref ) );

		foreach ( $lines as $line ) {
			$details[] = array( $line['lab'], $line['when'] . ' · ' . $line['where'] );
			$details[] = array( __( 'Tests', 'doctor-ak-portal' ), $line['tests'] . ( count( $lines ) > 1 ? ' — ' . Lab_Catalog::money( $line['order']['total'] ) : '' ) );
		}

		$details[] = array( __( 'Amount', 'doctor-ak-portal' ), $money . ' — ' . $pay_note );

		self::email_patient(
			$patient,
			/* translators: 1: site name, 2: booking number. */
			sprintf( __( '[%1$s] Lab tests booked — %2$s', 'doctor-ak-portal' ), self::site_name(), $ref ),
			array(
				'preheader'     => $labs_txt,
				'eyebrow'       => __( 'Lab tests booked', 'doctor-ak-portal' ),
				'heading'       => $by_staff ? __( 'We’ve booked your lab tests', 'doctor-ak-portal' ) : __( 'Your lab tests are booked', 'doctor-ak-portal' ),
				'paragraphs'    => array_filter(
					array(
						count( $lines ) > 1 ? __( 'Your tests are with more than one lab — each lab’s time and place is below.', 'doctor-ak-portal' ) : '',
						/* translators: %s: phone number. */
						sprintf( __( 'The lab may call you on %s to confirm the time.', 'doctor-ak-portal' ), $phone ),
						__( 'Your results will be in your patient portal as soon as they’re ready.', 'doctor-ak-portal' ),
					)
				),
				'details'       => $details,
				'details_title' => __( 'Your booking', 'doctor-ak-portal' ),
				'notes'         => self::preparation_notes( $orders ),
			)
		);
	}

	/**
	 * Tells the patient about tests suggested for them (a doctor at a visit,
	 * or staff) — the tests, the lab chosen for each (if any) with its price,
	 * the total so far and how to prepare. Sent once per version of the
	 * list: telling them again only happens if the tests or labs changed.
	 *
	 * @param array  $order The "to book" order.
	 * @param string $who   'doctor' or 'staff'.
	 * @return bool Whether the patient was told now.
	 */
	public static function notify_suggested( array $order, $who = 'doctor' ) {
		if ( Lab_Orders::STATUS_SUGGESTED !== $order['status'] || empty( $order['items'] ) || $order['patient_id'] <= 0 ) {
			return false;
		}

		$patient = get_userdata( $order['patient_id'] );

		if ( ! $patient ) {
			return false;
		}

		$hash = md5( wp_json_encode( array_map( null, wp_list_pluck( $order['items'], 'test_id' ), wp_list_pluck( $order['items'], 'lab_id' ) ) ) );
		$key  = self::NOTIFIED_META_PREFIX . $order['id'];

		if ( get_user_meta( $patient->ID, $key, true ) === $hash ) {
			return false;
		}

		update_user_meta( $patient->ID, $key, $hash );

		$doctor   = $order['doctor_id'] > 0 ? get_userdata( $order['doctor_id'] ) : null;
		$from     = $doctor && 'doctor' === $who ? sprintf( /* translators: %s: doctor's name. */ __( 'Dr. %s', 'doctor-ak-portal' ), trim( $doctor->first_name . ' ' . $doctor->last_name ) ?: $doctor->display_name ) : __( 'The clinic', 'doctor-ak-portal' );
		$names    = array();
		$details  = array();
		$total    = 0.0;
		$all_set  = true;
		$lab_name = array();

		foreach ( $order['items'] as $item ) {
			$names[] = $item['test_name'];
			$price   = $item['lab_id'] > 0 ? self::price_at( $item['lab_id'], $item['test_id'] ) : null;

			if ( null !== $price ) {
				if ( ! isset( $lab_name[ $item['lab_id'] ] ) ) {
					$lab                         = Labs::find( $item['lab_id'] );
					$lab_name[ $item['lab_id'] ] = $lab ? $lab['name'] : '';
				}

				$total    += $price;
				$details[] = array( $item['test_name'], $lab_name[ $item['lab_id'] ] . ' — ' . Lab_Catalog::money( $price ) );
			} else {
				$all_set   = false;
				$details[] = array( $item['test_name'], __( 'You choose the lab', 'doctor-ak-portal' ) );
			}
		}

		$amount = $total > 0 ? ( $all_set ? Lab_Catalog::money( $total ) : sprintf( /* translators: %s: amount. */ __( '%s so far (plus the tests you choose a lab for)', 'doctor-ak-portal' ), Lab_Catalog::money( $total ) ) ) : '';

		Notification_Center::record_for(
			$patient->ID,
			Notification_Center::TYPE_LAB,
			sprintf(
				/* translators: 1: "Dr. X" or "The clinic", 2: test names, 3: " Estimated: Rs. 1,200." or "". */
				__( '%1$s suggested lab tests for you: %2$s.%3$s Open “Lab tests” to choose a time — you pay at collection.', 'doctor-ak-portal' ),
				$from,
				implode( ', ', $names ),
				'' !== $amount ? ' ' . sprintf( /* translators: %s: amount. */ __( 'Estimated: %s.', 'doctor-ak-portal' ), $amount ) : ''
			),
			$order['appointment_id']
		);

		if ( Notifications::user_wants( $patient->ID, 'booking' ) ) {
			if ( '' !== $amount ) {
				$details[] = array( __( 'Estimated amount', 'doctor-ak-portal' ), $amount . ' — ' . __( 'pay at collection', 'doctor-ak-portal' ) );
			}

			self::email_patient(
				$patient,
				/* translators: %s: site name. */
				sprintf( __( '[%s] Lab tests suggested for you', 'doctor-ak-portal' ), self::site_name() ),
				array(
					'preheader'     => implode( ', ', $names ),
					'eyebrow'       => __( 'Lab tests to book', 'doctor-ak-portal' ),
					/* translators: %s: "Dr. X" or "The clinic". */
					'heading'       => sprintf( __( '%s suggested lab tests for you', 'doctor-ak-portal' ), $from ),
					'paragraphs'    => array( __( 'Open “Lab tests” in your patient portal to choose a time (a lab visit, or home collection where the lab offers it). You pay at collection.', 'doctor-ak-portal' ) ),
					'details'       => $details,
					'details_title' => __( 'Your tests', 'doctor-ak-portal' ),
					'notes'         => self::preparation_notes( array( $order ) ),
				)
			);
		}

		return true;
	}

	/**
	 * Hook: a visit was closed — tells the patient about the lab tests the
	 * doctor suggested at it (once, with everything; see notify_suggested()).
	 *
	 * @param int $encounter_id Encounter.
	 * @return void
	 */
	public static function on_encounter_closed( $encounter_id ) {
		$order = Lab_Orders::for_encounter( (int) $encounter_id );

		if ( $order ) {
			self::notify_suggested( $order, 'doctor' );
		}
	}

	/**
	 * "How to prepare" lines for the tests of some orders.
	 *
	 * @param array $orders Orders.
	 * @return string[]
	 */
	private static function preparation_notes( array $orders ) {
		$ids = array();

		foreach ( $orders as $order ) {
			$ids = array_merge( $ids, wp_list_pluck( $order['items'], 'test_id' ) );
		}

		$lines = array();

		foreach ( Lab_Tests::find_many( $ids ) as $test ) {
			if ( '' !== $test['preparation'] ) {
				$lines[] = $test['name'] . ': ' . $test['preparation'];
			}
		}

		return $lines ? array_merge( array( __( 'How to prepare:', 'doctor-ak-portal' ) ), $lines ) : array();
	}

	/**
	 * Sends the patient one of these emails (with the portal button).
	 *
	 * @param \WP_User $patient Patient.
	 * @param string   $subject Subject.
	 * @param array    $content Email_Template content.
	 * @return void
	 */
	public static function email_patient( \WP_User $patient, $subject, array $content ) {
		$first  = trim( (string) $patient->first_name );
		$portal = Page_Finder::url_for_shortcode( \DoctorAKPortal\Frontend\Patient_Dashboard::SHORTCODE_TAG );

		Email_Template::send(
			$patient->user_email,
			$subject,
			array_merge(
				array(
					/* translators: %s: first name. */
					'greeting'    => '' !== $first ? sprintf( __( 'Hi %s,', 'doctor-ak-portal' ), $first ) : __( 'Hello,', 'doctor-ak-portal' ),
					'button'      => '' !== $portal ? array( 'label' => __( 'Open my lab tests', 'doctor-ak-portal' ), 'url' => add_query_arg( 'tab', 'lab-tests', $portal ) ) : array(),
					'footer_note' => __( 'You’re receiving this because lab tests were booked or suggested for you at our clinic.', 'doctor-ak-portal' ),
				),
				$content
			)
		);
	}

	/**
	 * How a booking is paid, for messages: "Paid", "Pay at collection", or
	 * unpaid to pay online.
	 *
	 * @param array $orders Orders of one booking.
	 * @return string
	 */
	public static function payment_note( array $orders ) {
		$paid  = true;
		$later = false;

		foreach ( $orders as $order ) {
			$paid  = $paid && Lab_Orders::PAYMENT_PAID === $order['payment_status'];
			$later = $later || Lab_Orders::METHOD_LATER === $order['payment_method'];
		}

		if ( $paid ) {
			return __( 'Paid', 'doctor-ak-portal' );
		}

		return $later
			? __( 'Unpaid — pay online from your patient portal, or at collection', 'doctor-ak-portal' )
			: __( 'Pay at collection', 'doctor-ak-portal' );
	}

	/**
	 * The clinic's name for email subjects.
	 *
	 * @return string
	 */
	public static function site_name() {
		$name = get_option( \DoctorAKPortal\Frontend\Site_Footer::OPTION_CLINIC_NAME, '' );

		return '' !== $name ? $name : Email_Template::site_name();
	}
}

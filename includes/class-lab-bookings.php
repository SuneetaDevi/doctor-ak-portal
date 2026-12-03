<?php
/**
 * Online lab-test bookings: from a checked-out cart to an order with a
 * booking number, plus the confirmation messages.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

use DoctorAKPortal\Frontend\Lab_Checkout;
use DoctorAKPortal\Frontend\Site_Footer;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Bookings
 *
 * place() turns the cart into a booked Lab_Orders row: it re-prices the
 * cart from the live catalogue (Lab_Cart::quote), refuses if the price the
 * patient saw has changed, checks the lab's open days, blocked dates and
 * time windows, then saves the order, its tests (a package's tests at no
 * extra charge, noted with the package name) and a booking number
 * LT-YYYY-NNNNNN.
 *
 * Submissions are rate-limited per account. Nothing about the patient is
 * written to logs or put in a URL: the confirmation page is addressed by
 * booking number and only shows to the account that booked it (and lab
 * staff).
 */
class Lab_Bookings {

	const SOURCE_ONLINE = 'online';

	/** Booking attempts allowed per account per RATE_WINDOW. */
	const RATE_LIMIT  = 6;
	const RATE_WINDOW = 600;

	/** When each time window closes (hour, site time). */
	const WINDOW_ENDS = array(
		'morning'   => 12,
		'afternoon' => 16,
		'evening'   => 20,
	);

	/**
	 * The booking number for an order, e.g. LT-2026-000123.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $year     Four-digit year (default: this year).
	 * @return string
	 */
	public static function ref_for( $order_id, $year = '' ) {
		return 'LT-' . ( '' !== $year ? $year : current_time( 'Y' ) ) . '-' . str_pad( (string) (int) $order_id, 6, '0', STR_PAD_LEFT );
	}

	/**
	 * Whether a string looks like a booking number.
	 *
	 * @param string $ref Candidate.
	 * @return bool
	 */
	public static function is_ref( $ref ) {
		return is_string( $ref ) && (bool) preg_match( '/^LT-\d{4}-\d{6,10}$/', $ref );
	}

	/**
	 * An order by booking number, or null.
	 *
	 * @param string $ref Booking number.
	 * @return array|null
	 */
	public static function find_by_ref( $ref ) {
		global $wpdb;

		if ( ! self::is_ref( $ref ) ) {
			return null;
		}

		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Lab_Orders::table_name() . ' WHERE booking_ref = %s LIMIT 1', $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $id ? Lab_Orders::find( $id ) : null;
	}

	/* ---------------------------------------------------------------------
	 * Rate limit
	 * ------------------------------------------------------------------- */

	/**
	 * Whether this account has tried to book too often just now.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function rate_limited( $user_id ) {
		return (int) get_transient( 'dak_lab_book_' . (int) $user_id ) >= self::RATE_LIMIT;
	}

	/**
	 * Counts one booking attempt.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function count_attempt( $user_id ) {
		$key = 'dak_lab_book_' . (int) $user_id;

		set_transient( $key, (int) get_transient( $key ) + 1, self::RATE_WINDOW );
	}

	/* ---------------------------------------------------------------------
	 * Days and times
	 * ------------------------------------------------------------------- */

	/**
	 * The days a lab can take a booking, soonest first: its open days, not
	 * blocked, within Lab_Orders::BOOK_AHEAD_DAYS, each with the time
	 * windows it offers (today: only those still open).
	 *
	 * @param array $lab   Lab (Labs::find() or Lab_Catalog::lab()).
	 * @param int   $limit At most this many days.
	 * @return array List of { value 'Y-m-d', label, isToday, windows: string[] }.
	 */
	public static function days_for_lab( array $lab, $limit = 7 ) {
		$today     = current_time( 'Y-m-d' );
		$hour      = (int) current_time( 'G' );
		$all       = array_keys( Lab_Orders::time_windows() );
		$windows   = ! empty( $lab['time_windows'] ) ? array_values( array_intersect( $all, $lab['time_windows'] ) ) : $all;
		$open_days = ! empty( $lab['open_days'] ) ? array_map( 'intval', $lab['open_days'] ) : range( 1, 7 );
		$blocked   = ! empty( $lab['blocked_dates'] ) ? (array) $lab['blocked_dates'] : array();
		$days      = array();

		for ( $offset = 0; $offset <= Lab_Orders::BOOK_AHEAD_DAYS && count( $days ) < $limit; $offset++ ) {
			$time = strtotime( $today . ' 00:00:00 UTC +' . $offset . ' days' );
			$date = gmdate( 'Y-m-d', $time );

			if ( ! in_array( (int) gmdate( 'N', $time ), $open_days, true ) || in_array( $date, $blocked, true ) ) {
				continue;
			}

			$open = $windows;

			if ( 0 === $offset ) {
				$open = array_values(
					array_filter(
						$open,
						function ( $window ) use ( $hour ) {
							return $hour < self::WINDOW_ENDS[ $window ];
						}
					)
				);
			}

			if ( empty( $open ) ) {
				continue;
			}

			if ( 0 === $offset ) {
				$label = __( 'Today', 'doctor-ak-portal' );
			} elseif ( 1 === $offset ) {
				$label = __( 'Tomorrow', 'doctor-ak-portal' );
			} else {
				$label = date_i18n( 'D j M', $time );
			}

			$days[] = array(
				'value'   => $date,
				'label'   => $label,
				'isToday' => 0 === $offset,
				'windows' => $open,
			);
		}

		return $days;
	}

	/**
	 * Whether a lab takes bookings at this day and time window.
	 *
	 * @param array  $lab    Lab.
	 * @param string $date   'Y-m-d'.
	 * @param string $window Time window slug.
	 * @return true|\WP_Error
	 */
	public static function check_slot( array $lab, $date, $window ) {
		if ( ! array_key_exists( (string) $window, Lab_Orders::time_windows() ) ) {
			return new \WP_Error( 'doctor_ak_lab_time_invalid', __( 'Please choose a time.', 'doctor-ak-portal' ) );
		}

		foreach ( self::days_for_lab( $lab, 99 ) as $day ) {
			if ( $day['value'] === $date ) {
				return in_array( $window, $day['windows'], true )
					? true
					: new \WP_Error( 'doctor_ak_lab_time_unavailable', __( 'That time isn’t available on this day. Please choose another time.', 'doctor-ak-portal' ) );
			}
		}

		return new \WP_Error( 'doctor_ak_lab_date_invalid', __( 'The lab doesn’t take bookings on that day. Please choose another day.', 'doctor-ak-portal' ) );
	}

	/**
	 * A phone number reduced to digits (and a leading +), or '' if it
	 * doesn't look like one.
	 *
	 * @param string $raw Input.
	 * @return string
	 */
	public static function clean_phone( $raw ) {
		$raw    = trim( (string) $raw );
		$digits = preg_replace( '/\D+/', '', $raw );

		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return '';
		}

		return ( 0 === strpos( $raw, '+' ) ? '+' : '' ) . $digits;
	}

	/* ---------------------------------------------------------------------
	 * Booking
	 * ------------------------------------------------------------------- */

	/**
	 * Books the cart for an account.
	 *
	 * @param int   $user_id User booking (the patient).
	 * @param array $cart    Lab_Cart cart.
	 * @param array $args    { collection 'lab'|'home', address, date, time_window, phone, notes, expected_subtotal }.
	 * @return array|\WP_Error The new order.
	 */
	public static function place( $user_id, array $cart, array $args ) {
		global $wpdb;

		$user_id = (int) $user_id;

		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'doctor_ak_lab_login', __( 'Please log in to book.', 'doctor-ak-portal' ) );
		}

		$lab_id = ! empty( $args['lab_id'] ) ? (int) $args['lab_id'] : 0;

		if ( $lab_id ) {
			$cart['lab'] = $lab_id;
		}

		$quote = Lab_Cart::quote( $cart );

		if ( ! $quote['count'] ) {
			return new \WP_Error( 'doctor_ak_lab_cart_empty', __( 'Your cart is empty.', 'doctor-ak-portal' ) );
		}

		if ( ! $quote['ready'] ) {
			return new \WP_Error( 'doctor_ak_lab_cart_changed', __( 'Some tests in your cart can’t be booked at this lab. Please remove them or choose another lab.', 'doctor-ak-portal' ) );
		}

		// Never book a different lab from the one the patient chose.
		if ( $lab_id && $quote['lab']['id'] !== $lab_id ) {
			return new \WP_Error( 'doctor_ak_lab_unavailable', __( 'That lab can’t take this booking any more. Please choose another lab.', 'doctor-ak-portal' ) );
		}

		// The patient agreed to a price — if it has changed since, show the new one first.
		if ( isset( $args['expected_subtotal'] ) && '' !== (string) $args['expected_subtotal'] && abs( (float) $args['expected_subtotal'] - $quote['subtotal'] ) > 0.009 ) {
			return new \WP_Error( 'doctor_ak_lab_price_changed', __( 'Prices have changed since you opened this page. Please check the new total and confirm again.', 'doctor-ak-portal' ) );
		}

		$lab        = $quote['lab'];
		$collection = isset( $args['collection'] ) && 'home' === $args['collection'] ? 'home' : 'lab';
		$address    = isset( $args['address'] ) ? mb_substr( trim( (string) $args['address'] ), 0, 255 ) : '';

		if ( 'home' === $collection ) {
			if ( ! $quote['home'] ) {
				return new \WP_Error( 'doctor_ak_lab_no_home', __( 'Home sample collection isn’t available for this booking. Please choose “Visit the lab”.', 'doctor-ak-portal' ) );
			}

			if ( mb_strlen( $address ) < 8 ) {
				return new \WP_Error( 'doctor_ak_lab_address_required', __( 'Please enter the full address for home sample collection.', 'doctor-ak-portal' ) );
			}
		}

		$date   = isset( $args['date'] ) ? (string) $args['date'] : '';
		$window = isset( $args['time_window'] ) ? (string) $args['time_window'] : '';
		$slot   = self::check_slot( $lab, $date, $window );

		if ( is_wp_error( $slot ) ) {
			return $slot;
		}

		$phone = self::clean_phone( isset( $args['phone'] ) ? $args['phone'] : '' );

		if ( '' === $phone ) {
			return new \WP_Error( 'doctor_ak_lab_phone_required', __( 'Please enter a mobile number the lab can call you on.', 'doctor-ak-portal' ) );
		}

		$package  = $quote['package'];
		$home_fee = 'home' === $collection ? $quote['home_fee'] : 0.0;
		$now      = current_time( 'mysql' );

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lab_Orders::table_name(),
			array(
				'patient_id'     => $user_id,
				'lab_id'         => $lab['id'],
				'status'         => Lab_Orders::STATUS_BOOKED,
				'collection'     => $collection,
				'preferred_date' => $date,
				'time_window'    => $window,
				'address'        => 'home' === $collection ? $address : '',
				'patient_notes'  => isset( $args['notes'] ) ? mb_substr( trim( (string) $args['notes'] ), 0, 500 ) : '',
				'home_fee'       => $home_fee,
				'total'          => $quote['subtotal'] + $home_fee,
				'booked_at'      => $now,
				'source'         => self::SOURCE_ONLINE,
				'phone'          => $phone,
				'package_id'     => $package ? $package['id'] : 0,
				'package_name'   => $package ? mb_substr( $package['name'], 0, 191 ) : '',
				'package_price'  => $package ? $package['price'] : 0,
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);

		$order_id = $inserted ? (int) $wpdb->insert_id : 0;

		if ( ! $order_id ) {
			return new \WP_Error( 'doctor_ak_lab_save_failed', __( 'We couldn’t save your booking. Please try again.', 'doctor-ak-portal' ) );
		}

		// The package's tests (included in its price), then the rest.
		if ( $package ) {
			foreach ( Lab_Tests::find_many( $package['test_ids'] ) as $test ) {
				self::add_item( $order_id, $test['id'], $test['name'], 0, $package['name'] );
			}
		}

		foreach ( $quote['tests'] as $line ) {
			self::add_item( $order_id, $line['id'], $line['name'], $line['price'], '' );
		}

		$wpdb->update( Lab_Orders::table_name(), array( 'booking_ref' => self::ref_for( $order_id ) ), array( 'id' => $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( 'home' === $collection ) {
			update_user_meta( $user_id, Lab_Orders::ADDRESS_META_KEY, $address );
		}

		if ( '' === (string) get_user_meta( $user_id, 'doctor_ak_phone_number', true ) ) {
			update_user_meta( $user_id, 'doctor_ak_phone_number', $phone );
		}

		return Lab_Orders::find( $order_id );
	}

	/**
	 * Adds one test line to an order.
	 *
	 * @param int    $order_id Order ID.
	 * @param int    $test_id  Test ID.
	 * @param string $name     Test name (kept as booked).
	 * @param float  $price    Price charged for it.
	 * @param string $note     e.g. the package it came with.
	 * @return void
	 */
	private static function add_item( $order_id, $test_id, $name, $price, $note ) {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lab_Orders::items_table_name(),
			array(
				'order_id'  => (int) $order_id,
				'test_id'   => (int) $test_id,
				'test_name' => mb_substr( (string) $name, 0, 191 ),
				'price'     => (float) $price,
				'note'      => mb_substr( (string) $note, 0, 255 ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Messages
	 * ------------------------------------------------------------------- */

	/**
	 * "Mon 7 Dec, Morning (8 am – 12 pm)".
	 *
	 * @param array $order Order.
	 * @return string
	 */
	public static function when_label( array $order ) {
		$day = $order['preferred_date'] ? date_i18n( 'l j F', strtotime( $order['preferred_date'] ) ) : '';

		return implode( ', ', array_filter( array( $day, $order['time_window_label'] ) ) );
	}

	/**
	 * Tells everyone who needs to know about a new booking: the patient
	 * (email), lab staff (dashboard notification and email) and, through the
	 * 'doctor_ak_lab_booking_sms' action, an SMS gateway if one is plugged
	 * in. Messages carry the booking number, lab, day and time — the tests
	 * themselves only go to the patient.
	 *
	 * @param array $order The order (Lab_Orders::find()).
	 * @return void
	 */
	public static function notify( array $order ) {
		Notification_Center::notify_lab_event( $order, 'booked' );

		$lab      = Labs::find( $order['lab_id'] );
		$lab_name = $lab ? $lab['name'] : '';
		$user     = get_userdata( $order['patient_id'] );
		$site     = get_option( Site_Footer::OPTION_CLINIC_NAME, '' );
		$site     = '' !== $site ? $site : Email_Template::site_name();
		$when     = self::when_label( $order );
		$where    = 'home' === $order['collection'] ? __( 'Home sample collection', 'doctor-ak-portal' ) : __( 'Lab visit', 'doctor-ak-portal' );
		$total    = Lab_Catalog::money( $order['total'] );
		$link     = Lab_Checkout::booking_url( $order['booking_ref'] );

		if ( $user && Notifications::user_wants( $user->ID, 'booking' ) ) {
			$names = array();

			foreach ( $order['items'] as $item ) {
				$names[] = $item['test_name'];
			}

			$details = array(
				array( __( 'Booking number', 'doctor-ak-portal' ), $order['booking_ref'] ),
				array( __( 'Lab', 'doctor-ak-portal' ), $lab_name ),
				array( __( 'When', 'doctor-ak-portal' ), $when ),
				array( __( 'Where', 'doctor-ak-portal' ), 'home' === $order['collection'] ? $where . ' — ' . $order['address'] : $where . ( $lab && '' !== $lab['address'] ? ' — ' . $lab['address'] : '' ) ),
			);

			if ( '' !== $order['package_name'] ) {
				$details[] = array( __( 'Package', 'doctor-ak-portal' ), $order['package_name'] );
			}

			$details[] = array( __( 'Tests', 'doctor-ak-portal' ), implode( ', ', $names ) );
			$details[] = array( __( 'Total', 'doctor-ak-portal' ), $total . ' — ' . __( 'pay at collection', 'doctor-ak-portal' ) );

			$preparation = array();

			foreach ( Lab_Tests::find_many( wp_list_pluck( $order['items'], 'test_id' ) ) as $test ) {
				if ( '' !== $test['preparation'] ) {
					$preparation[] = $test['name'] . ': ' . $test['preparation'];
				}
			}

			$first = trim( (string) $user->first_name );

			Email_Template::send(
				$user->user_email,
				/* translators: 1: site name, 2: booking number. */
				sprintf( __( '[%1$s] Lab tests booked — %2$s', 'doctor-ak-portal' ), $site, $order['booking_ref'] ),
				array(
					/* translators: 1: lab name, 2: day and time. */
					'preheader'     => sprintf( __( '%1$s · %2$s', 'doctor-ak-portal' ), $lab_name, $when ),
					'eyebrow'       => __( 'Lab tests booked', 'doctor-ak-portal' ),
					'heading'       => __( 'Your lab tests are booked', 'doctor-ak-portal' ),
					/* translators: %s: first name. */
					'greeting'      => '' !== $first ? sprintf( __( 'Hi %s,', 'doctor-ak-portal' ), $first ) : __( 'Hello,', 'doctor-ak-portal' ),
					'paragraphs'    => array(
						/* translators: %s: phone number. */
						sprintf( __( 'Thanks for booking with us. The lab may call you on %s to confirm the time. You pay at collection.', 'doctor-ak-portal' ), $order['phone'] ),
						__( 'Your results will be in your patient portal as soon as they’re ready.', 'doctor-ak-portal' ),
					),
					'details'       => $details,
					'details_title' => __( 'Your booking', 'doctor-ak-portal' ),
					'button'        => '' !== $link ? array( 'label' => __( 'View your booking', 'doctor-ak-portal' ), 'url' => $link ) : array(),
					'notes'         => $preparation ? array_merge( array( __( 'How to prepare:', 'doctor-ak-portal' ) ), $preparation ) : array(),
					'footer_note'   => __( 'You’re receiving this because you booked lab tests through our website.', 'doctor-ak-portal' ),
				)
			);
		}

		if ( Notifications::is_enabled( 'booking' ) ) {
			$staff_link = class_exists( '\DoctorAKPortal\Frontend\Admin_Labs' ) ? \DoctorAKPortal\Frontend\Admin_Labs::section_url() : '';

			foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ) as $admin ) {
				Email_Template::send(
					$admin->user_email,
					/* translators: 1: site name, 2: booking number. */
					sprintf( __( '[%1$s] New lab booking %2$s', 'doctor-ak-portal' ), $site, $order['booking_ref'] ),
					array(
						'eyebrow'     => __( 'New lab booking', 'doctor-ak-portal' ),
						'heading'     => __( 'A patient booked lab tests online', 'doctor-ak-portal' ),
						'details'     => array(
							array( __( 'Booking number', 'doctor-ak-portal' ), $order['booking_ref'] ),
							array( __( 'Lab', 'doctor-ak-portal' ), $lab_name ),
							array( __( 'When', 'doctor-ak-portal' ), $when ),
							array( __( 'Where', 'doctor-ak-portal' ), $where ),
							/* translators: %d: number of tests. */
							array( __( 'Tests', 'doctor-ak-portal' ), sprintf( _n( '%d test', '%d tests', count( $order['items'] ), 'doctor-ak-portal' ), count( $order['items'] ) ) ),
							array( __( 'Total', 'doctor-ak-portal' ), $total ),
						),
						'button'      => '' !== $staff_link ? array( 'label' => __( 'Open lab bookings', 'doctor-ak-portal' ), 'url' => $staff_link ) : array(),
						'footer_note' => __( 'Sent to the site’s administrators.', 'doctor-ak-portal' ),
					)
				);
			}
		}

		if ( '' !== $order['phone'] ) {
			/* translators: 1: booking number, 2: lab name, 3: day and time. */
			$sms = sprintf( __( 'Lab booking %1$s at %2$s for %3$s is confirmed. Pay at collection.', 'doctor-ak-portal' ), $order['booking_ref'], $lab_name, $when );

			/**
			 * Fires after an online lab booking so an SMS gateway can text the
			 * patient. Nothing is sent unless something hooks this.
			 *
			 * @param string $phone   Patient's mobile number (digits, maybe a leading +).
			 * @param string $message Suggested text (booking number, lab, day and time — no test names).
			 * @param array  $order   The order.
			 */
			do_action( 'doctor_ak_lab_booking_sms', $order['phone'], $sms, $order );
		}

		/**
		 * Fires after an online lab booking has been saved and announced.
		 *
		 * @param array $order The order (Lab_Orders::find()).
		 */
		do_action( 'doctor_ak_lab_booking_placed', $order );
	}
}

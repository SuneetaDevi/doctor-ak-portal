<?php
/**
 * A lab's opening hours for each way of giving a sample — walk-in at the
 * lab and home sample collection — and the bookable time slots they make.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Hours
 *
 * Hours are stored per lab as JSON, one range per day of the week (ISO
 * number, 1 = Monday): { "1": ["08:00", "20:00"], … } — a missing day is
 * closed. `visit_hours` are when the lab takes walk-in patients; `home_hours`
 * when it can send someone to collect a sample at home. A lab's
 * `slot_minutes` cuts each range into bookable slots (start times), e.g.
 * 08:00, 09:00 … 19:00 for 08:00–20:00 in 60-minute slots.
 *
 * Booking rules: from today up to book_ahead_days() ahead (an admin
 * setting, default 7); never on a clinic-wide holiday (holidays(), also an
 * admin setting) or the lab's own closed (blocked) dates; and today only
 * slots starting at least
 * LEAD_MINUTES from now (longer for home collection — someone has to get
 * there).
 *
 * Labs made before hours existed have open days plus morning / afternoon /
 * evening windows; from_legacy() turns those into one range per day (the
 * first window's start to the last window's end).
 */
class Lab_Hours {

	/** Collection methods — the same values orders use. */
	const VISIT = 'lab';
	const HOME  = 'home';

	/** Slot lengths an admin can choose, minutes. */
	const SLOT_LENGTHS = array( 15, 20, 30, 45, 60, 90, 120 );

	const DEFAULT_SLOT = 60;

	// Admin → Lab Tests → Partner labs → Booking settings.
	const OPTION_AHEAD_DAYS  = 'doctor_ak_lab_book_ahead_days';
	const OPTION_HOLIDAYS    = 'doctor_ak_lab_holidays';
	const DEFAULT_AHEAD_DAYS = 7;

	/**
	 * Holidays for this request (see holidays()).
	 *
	 * @var array|null
	 */
	private static $holidays = null;

	/**
	 * How many days ahead patients may book (today plus this many days).
	 *
	 * @return int 0 (today only) to Lab_Orders::BOOK_AHEAD_DAYS.
	 */
	public static function book_ahead_days() {
		$days = get_option( self::OPTION_AHEAD_DAYS, self::DEFAULT_AHEAD_DAYS );

		return max( 0, min( Lab_Orders::BOOK_AHEAD_DAYS, is_numeric( $days ) ? (int) $days : self::DEFAULT_AHEAD_DAYS ) );
	}

	/**
	 * Clinic-wide holidays: no lab takes bookings on these days.
	 *
	 * @return array 'Y-m-d' => name ('' when unnamed), soonest first.
	 */
	public static function holidays() {
		if ( null === self::$holidays ) {
			$saved          = get_option( self::OPTION_HOLIDAYS, array() );
			self::$holidays = array();

			foreach ( is_array( $saved ) ? $saved : array() as $date => $name ) {
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
					self::$holidays[ (string) $date ] = sanitize_text_field( (string) $name );
				}
			}

			ksort( self::$holidays );
		}

		return self::$holidays;
	}

	/**
	 * Reads holidays typed one per line: "2026-12-25 Christmas" (the name is
	 * optional; "25/12/2026" works too).
	 *
	 * @param string $text Lines.
	 * @return array 'Y-m-d' => name.
	 */
	public static function parse_holidays( $text ) {
		$out = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );

			if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})\s*[-–—:,]?\s*(.*)$/u', $line, $m ) ) {
				list( , $y, $mo, $d, $name ) = $m;
			} elseif ( preg_match( '/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})\s*[-–—:,]?\s*(.*)$/u', $line, $m ) ) {
				list( , $d, $mo, $y, $name ) = $m;
			} else {
				continue;
			}

			$date = sprintf( '%04d-%02d-%02d', $y, $mo, $d );

			// The same date twice: the first line (and its name) wins.
			if ( checkdate( (int) $mo, (int) $d, (int) $y ) && ( ! isset( $out[ $date ] ) || '' === $out[ $date ] ) ) {
				$out[ $date ] = mb_substr( sanitize_text_field( $name ), 0, 80 );
			}
		}

		ksort( $out );

		return $out;
	}

	/**
	 * Saves the booking settings.
	 *
	 * @param int   $ahead_days Days ahead patients may book.
	 * @param array $holidays   'Y-m-d' => name.
	 * @return void
	 */
	public static function save_settings( $ahead_days, array $holidays ) {
		update_option( self::OPTION_AHEAD_DAYS, max( 0, min( Lab_Orders::BOOK_AHEAD_DAYS, (int) $ahead_days ) ), false );
		update_option( self::OPTION_HOLIDAYS, $holidays, false );
		self::$holidays = null;
	}

	/**
	 * Loads the booking calendar (doctor-ak-date-picker.js) with the window,
	 * the holidays and its labels.
	 *
	 * @return void
	 */
	public static function enqueue_calendar() {
		global $wp_locale;

		if ( wp_script_is( 'doctor-ak-portal-date-picker', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script( 'doctor-ak-portal-date-picker', DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-date-picker.js', array(), Assets::version( 'assets/js/doctor-ak-date-picker.js' ), true );
		wp_enqueue_style( 'doctor-ak-portal-date-picker', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-date-picker.css', array(), Assets::version( 'assets/css/doctor-ak-date-picker.css' ) );

		$months   = array();
		$weekdays = array();
		$long     = array();

		for ( $m = 1; $m <= 12; $m++ ) {
			$months[] = $wp_locale ? $wp_locale->get_month( $m ) : gmdate( 'F', gmmktime( 0, 0, 0, $m, 1 ) );
		}

		// Monday first.
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $w ) {
			$name       = $wp_locale ? $wp_locale->get_weekday( $w ) : gmdate( 'l', strtotime( 'Sunday +' . $w . ' days' ) );
			$long[]     = $name;
			$weekdays[] = $wp_locale ? $wp_locale->get_weekday_abbrev( $name ) : mb_substr( $name, 0, 3 );
		}

		wp_localize_script(
			'doctor-ak-portal-date-picker',
			'dakLabCalendar',
			array_merge(
				self::calendar_settings(),
				array(
					'labels' => array(
						'months'       => $months,
						'weekdays'     => $weekdays,
						'weekdaysLong' => $long,
						'prev'         => __( 'Previous month', 'doctor-ak-portal' ),
						'next'         => __( 'Next month', 'doctor-ak-portal' ),
						'day'          => __( 'Day', 'doctor-ak-portal' ),
						'available'    => __( 'available', 'doctor-ak-portal' ),
						'selected'     => __( 'selected', 'doctor-ak-portal' ),
						'past'         => __( 'in the past', 'doctor-ak-portal' ),
						'tooFar'       => __( 'too far ahead to book', 'doctor-ak-portal' ),
						'holiday'      => __( 'holiday', 'doctor-ak-portal' ),
						'closed'       => __( 'closed or fully booked', 'doctor-ak-portal' ),
						'closedShort'  => __( 'Not available', 'doctor-ak-portal' ),
						'holidaysNote' => __( 'Closed for holidays:', 'doctor-ak-portal' ),
					),
				)
			)
		);
	}

	/**
	 * What the booking calendar needs besides each lab's bookable days: the
	 * window (today … last bookable day) and the holidays' names in it.
	 *
	 * @return array { start 'Y-m-d', end 'Y-m-d', holidays: { 'Y-m-d': name } }.
	 */
	public static function calendar_settings() {
		$start = current_time( 'Y-m-d' );
		$end   = gmdate( 'Y-m-d', strtotime( $start . ' 00:00:00 UTC +' . self::book_ahead_days() . ' days' ) );
		$hols  = array();

		foreach ( self::holidays() as $date => $name ) {
			if ( $date >= $start && $date <= $end ) {
				$hols[ $date ] = '' !== $name ? $name : __( 'Holiday', 'doctor-ak-portal' );
			}
		}

		return array(
			'start'    => $start,
			'end'      => $end,
			'holidays' => (object) $hols,
		);
	}

	/** How soon a slot can start today, minutes from now, per method. */
	const LEAD_MINUTES = array(
		'lab'  => 30,
		'home' => 120,
	);

	/** The old time windows, as hours. */
	const LEGACY_WINDOWS = array(
		'morning'   => array( '08:00', '12:00' ),
		'afternoon' => array( '12:00', '16:00' ),
		'evening'   => array( '16:00', '20:00' ),
	);

	/**
	 * Method slug => label.
	 *
	 * @return array
	 */
	public static function methods() {
		return array(
			self::VISIT => __( 'Visit the lab', 'doctor-ak-portal' ),
			self::HOME  => __( 'Home sample collection', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Hours for a new lab: Monday to Saturday, 8 am to 8 pm.
	 *
	 * @return array day => [ open, close ].
	 */
	public static function defaults() {
		$hours = array();

		foreach ( range( 1, 6 ) as $day ) {
			$hours[ $day ] = array( '08:00', '20:00' );
		}

		return $hours;
	}

	/**
	 * Hours from the old open days and time windows.
	 *
	 * @param int[]    $open_days ISO days.
	 * @param string[] $windows   Window slugs (morning, afternoon, evening).
	 * @return array day => [ open, close ].
	 */
	public static function from_legacy( array $open_days, array $windows ) {
		$windows = array_values( array_intersect( array_keys( self::LEGACY_WINDOWS ), $windows ) );

		if ( empty( $windows ) ) {
			$windows = array_keys( self::LEGACY_WINDOWS );
		}

		$open  = self::LEGACY_WINDOWS[ $windows[0] ][0];
		$close = self::LEGACY_WINDOWS[ $windows[ count( $windows ) - 1 ] ][1];
		$hours = array();

		foreach ( $open_days as $day ) {
			$day = (int) $day;

			if ( $day >= 1 && $day <= 7 ) {
				$hours[ $day ] = array( $open, $close );
			}
		}

		ksort( $hours );

		return $hours;
	}

	/**
	 * Hours from their stored JSON; null when nothing (valid) is stored.
	 *
	 * @param string|null $json Stored value.
	 * @return array|null day => [ open, close ].
	 */
	public static function decode( $json ) {
		if ( null === $json || '' === trim( (string) $json ) ) {
			return null;
		}

		$raw = json_decode( (string) $json, true );

		if ( ! is_array( $raw ) ) {
			return null;
		}

		$hours = array();

		foreach ( $raw as $day => $range ) {
			$day = (int) $day;

			if ( $day < 1 || $day > 7 || ! is_array( $range ) || 2 !== count( $range ) ) {
				continue;
			}

			$open  = self::clean_time( $range[0] );
			$close = self::clean_time( $range[1] );

			if ( '' !== $open && '' !== $close && self::minutes( $close ) > self::minutes( $open ) ) {
				$hours[ $day ] = array( $open, $close );
			}
		}

		ksort( $hours );

		return $hours;
	}

	/**
	 * Hours as stored JSON.
	 *
	 * @param array $hours day => [ open, close ].
	 * @return string
	 */
	public static function encode( array $hours ) {
		ksort( $hours );

		return (string) wp_json_encode( (object) $hours );
	}

	/**
	 * Validates one method's rows of the Add/Edit Lab form:
	 * rows[day] = { on, open 'HH:MM', close 'HH:MM' }.
	 *
	 * @param mixed  $rows  Raw rows.
	 * @param string $label The method's name, for messages.
	 * @return array|\WP_Error day => [ open, close ].
	 */
	public static function sanitize_rows( $rows, $label ) {
		$hours = array();
		$days  = Labs::days();

		foreach ( (array) $rows as $day => $row ) {
			$day = (int) $day;

			if ( ! isset( $days[ $day ] ) || ! is_array( $row ) || empty( $row['on'] ) ) {
				continue;
			}

			$open  = self::clean_time( isset( $row['open'] ) ? wp_unslash( $row['open'] ) : '' );
			$close = self::clean_time( isset( $row['close'] ) ? wp_unslash( $row['close'] ) : '' );

			if ( '' === $open || '' === $close || self::minutes( $close ) <= self::minutes( $open ) ) {
				/* translators: 1: e.g. "Home sample collection", 2: day, e.g. "Mon". */
				return new \WP_Error( 'doctor_ak_lab_hours_invalid', sprintf( __( '%1$s hours on %2$s: the closing time must be after the opening time.', 'doctor-ak-portal' ), $label, $days[ $day ] ) );
			}

			$hours[ $day ] = array( $open, $close );
		}

		ksort( $hours );

		return $hours;
	}

	/**
	 * "HH:MM" (24-hour) from input, or '' if it isn't a time.
	 *
	 * @param mixed $raw Input.
	 * @return string
	 */
	public static function clean_time( $raw ) {
		if ( ! is_scalar( $raw ) || ! preg_match( '/^\s*(\d{1,2}):(\d{2})/', (string) $raw, $m ) ) {
			return '';
		}

		$h = (int) $m[1];
		$i = (int) $m[2];

		if ( 24 === $h && 0 === $i ) {
			return '24:00';
		}

		return $h <= 23 && $i <= 59 ? sprintf( '%02d:%02d', $h, $i ) : '';
	}

	/**
	 * Minutes since midnight.
	 *
	 * @param string $time 'HH:MM'.
	 * @return int
	 */
	public static function minutes( $time ) {
		$parts = explode( ':', (string) $time );

		return (int) $parts[0] * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}

	/**
	 * 'HH:MM' from minutes since midnight.
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function time_value( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( (int) $minutes, 60 ), (int) $minutes % 60 );
	}

	/**
	 * "9 am", "9:30 am", "12 pm".
	 *
	 * @param string $time 'HH:MM'.
	 * @return string
	 */
	public static function time_label( $time ) {
		$minutes = self::minutes( $time ) % ( 24 * 60 );
		$hour    = intdiv( $minutes, 60 );
		$min     = $minutes % 60;
		$suffix  = $hour < 12 ? __( 'am', 'doctor-ak-portal' ) : __( 'pm', 'doctor-ak-portal' );
		$display = 0 === $hour % 12 ? 12 : $hour % 12;

		return $display . ( $min ? ':' . sprintf( '%02d', $min ) : '' ) . ' ' . $suffix;
	}

	/**
	 * "9 – 10 am", "11:30 am – 12:30 pm".
	 *
	 * @param string $slot   Start, 'HH:MM'.
	 * @param int    $length Minutes.
	 * @return string
	 */
	public static function slot_label( $slot, $length ) {
		$start = self::time_label( $slot );
		$end   = self::time_label( self::time_value( self::minutes( $slot ) + (int) $length ) );
		$s     = explode( ' ', $start );
		$e     = explode( ' ', $end );

		// Same am/pm: say it once.
		return $s[1] === $e[1] ? $s[0] . ' – ' . $end : $start . ' – ' . $end;
	}

	/**
	 * The morning / afternoon / evening window a slot falls in (kept on
	 * orders for reports and older screens).
	 *
	 * @param string $slot 'HH:MM'.
	 * @return string
	 */
	public static function window_for( $slot ) {
		$minutes = self::minutes( $slot );

		if ( $minutes < 12 * 60 ) {
			return 'morning';
		}

		return $minutes < 16 * 60 ? 'afternoon' : 'evening';
	}

	/**
	 * A lab's hours for one method; home collection is empty when the lab
	 * doesn't collect at home.
	 *
	 * @param array  $lab    Lab (Labs::find() and friends).
	 * @param string $method self::VISIT or self::HOME.
	 * @return array day => [ open, close ].
	 */
	public static function for_method( array $lab, $method ) {
		if ( self::HOME === $method ) {
			return ! empty( $lab['home_collection'] ) && ! empty( $lab['home_hours'] ) ? $lab['home_hours'] : array();
		}

		return ! empty( $lab['visit_hours'] ) ? $lab['visit_hours'] : array();
	}

	/**
	 * A lab's slot length, minutes.
	 *
	 * @param array $lab Lab.
	 * @return int
	 */
	public static function slot_length( array $lab ) {
		$length = isset( $lab['slot_minutes'] ) ? (int) $lab['slot_minutes'] : self::DEFAULT_SLOT;

		return in_array( $length, self::SLOT_LENGTHS, true ) ? $length : self::DEFAULT_SLOT;
	}

	/**
	 * Slot start times on one date, 'HH:MM' list.
	 *
	 * @param array    $lab         Lab.
	 * @param string   $method      Method.
	 * @param string   $date        'Y-m-d'.
	 * @param int|null $now_minutes Minutes past midnight now, when $date is today (null: not today).
	 * @return string[]
	 */
	public static function slots_on( array $lab, $method, $date, $now_minutes = null ) {
		$hours = self::for_method( $lab, $method );
		$time  = strtotime( $date . ' 00:00:00 UTC' );

		if ( false === $time || empty( $hours ) ) {
			return array();
		}

		$day = (int) gmdate( 'N', $time );

		// Closed that weekday, a clinic-wide holiday, or one of the lab's own closed dates.
		if ( ! isset( $hours[ $day ] ) || isset( self::holidays()[ $date ] ) || in_array( $date, isset( $lab['blocked_dates'] ) ? (array) $lab['blocked_dates'] : array(), true ) ) {
			return array();
		}

		$length   = self::slot_length( $lab );
		$open     = self::minutes( $hours[ $day ][0] );
		$close    = self::minutes( $hours[ $day ][1] );
		$earliest = null === $now_minutes ? 0 : (int) $now_minutes + self::LEAD_MINUTES[ self::HOME === $method ? self::HOME : self::VISIT ];
		$slots    = array();

		for ( $start = $open; $start + $length <= $close; $start += $length ) {
			if ( $start >= $earliest ) {
				$slots[] = self::time_value( $start );
			}
		}

		// A range shorter than one slot still offers its opening time.
		if ( empty( $slots ) && $close - $open < $length && $open >= $earliest ) {
			$slots[] = self::time_value( $open );
		}

		return $slots;
	}

	/**
	 * Bookable days for a method, soonest first, each with its slots.
	 *
	 * @param array  $lab    Lab.
	 * @param string $method Method.
	 * @param int    $limit  At most this many days (0 = every bookable day in the window).
	 * @return array List of { value 'Y-m-d', label, isToday, slots: [ { value, label } ] }.
	 */
	public static function days( array $lab, $method, $limit = 0 ) {
		$today  = current_time( 'Y-m-d' );
		$now    = (int) current_time( 'G' ) * 60 + (int) current_time( 'i' );
		$length = self::slot_length( $lab );
		$days   = array();

		if ( empty( self::for_method( $lab, $method ) ) ) {
			return $days;
		}

		$ahead = self::book_ahead_days();
		$limit = (int) $limit > 0 ? (int) $limit : PHP_INT_MAX;

		for ( $offset = 0; $offset <= $ahead && count( $days ) < $limit; $offset++ ) {
			$time  = strtotime( $today . ' 00:00:00 UTC +' . $offset . ' days' );
			$date  = gmdate( 'Y-m-d', $time );
			$slots = self::slots_on( $lab, $method, $date, 0 === $offset ? $now : null );

			if ( empty( $slots ) ) {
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
				'slots'   => array_map(
					function ( $slot ) use ( $length ) {
						return array(
							'value' => $slot,
							'label' => self::slot_label( $slot, $length ),
						);
					},
					$slots
				),
			);
		}

		return $days;
	}

	/**
	 * Whether a lab takes this method at this date and slot.
	 *
	 * @param array  $lab    Lab.
	 * @param string $method Method.
	 * @param string $date   'Y-m-d'.
	 * @param string $slot   'HH:MM'.
	 * @return true|\WP_Error
	 */
	public static function check( array $lab, $method, $date, $slot ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
			return new \WP_Error( 'doctor_ak_lab_date_invalid', __( 'Please choose a day.', 'doctor-ak-portal' ) );
		}

		if ( '' === self::clean_time( $slot ) ) {
			return new \WP_Error( 'doctor_ak_lab_time_invalid', __( 'Please choose a time.', 'doctor-ak-portal' ) );
		}

		foreach ( self::days( $lab, $method ) as $day ) {
			if ( $day['value'] === $date ) {
				return in_array( self::clean_time( $slot ), wp_list_pluck( $day['slots'], 'value' ), true )
					? true
					: new \WP_Error( 'doctor_ak_lab_time_unavailable', __( 'That time isn’t available on this day. Please choose another time.', 'doctor-ak-portal' ) );
			}
		}

		return new \WP_Error( 'doctor_ak_lab_date_invalid', __( 'The lab doesn’t take bookings on that day. Please choose another day.', 'doctor-ak-portal' ) );
	}

	/**
	 * The soonest bookable slot, or null.
	 *
	 * @param array  $lab    Lab.
	 * @param string $method Method.
	 * @return array|null { date, slot, label e.g. "Today, 3 – 4 pm" }.
	 */
	public static function next_available( array $lab, $method ) {
		$days = self::days( $lab, $method, 1 );

		if ( empty( $days ) ) {
			return null;
		}

		return array(
			'date'  => $days[0]['value'],
			'slot'  => $days[0]['slots'][0]['value'],
			'label' => $days[0]['label'] . ', ' . $days[0]['slots'][0]['label'],
		);
	}

	/**
	 * The week's hours in words, days with the same hours grouped:
	 * [ "Mon – Sat: 8 am – 8 pm", "Sun: 10 am – 2 pm" ].
	 *
	 * @param array $hours day => [ open, close ].
	 * @return string[]
	 */
	public static function summary_lines( array $hours ) {
		$days   = Labs::days();
		$lines  = array();
		$groups = array();

		foreach ( range( 1, 7 ) as $day ) {
			$key  = isset( $hours[ $day ] ) ? implode( '-', $hours[ $day ] ) : '';
			$last = count( $groups ) - 1;

			if ( '' !== $key && $last >= 0 && $groups[ $last ]['key'] === $key && $groups[ $last ]['to'] === $day - 1 ) {
				$groups[ $last ]['to'] = $day;
			} elseif ( '' !== $key ) {
				$groups[] = array(
					'key'   => $key,
					'from'  => $day,
					'to'    => $day,
					'range' => $hours[ $day ],
				);
			}
		}

		foreach ( $groups as $group ) {
			$when    = $group['from'] === $group['to'] ? $days[ $group['from'] ] : $days[ $group['from'] ] . ' – ' . $days[ $group['to'] ];
			$lines[] = $when . ': ' . self::time_label( $group['range'][0] ) . ' – ' . self::time_label( $group['range'][1] );
		}

		return $lines;
	}
}

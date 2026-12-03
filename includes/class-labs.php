<?php
/**
 * Partner labs, their collection centres, and what each charges per test.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Labs
 *
 * A partner lab with its own price for each test it offers
 * (dak_lab_test_prices: a missing — or switched-off — row means "not
 * offered"), whether it collects samples at home (with its own fee), the
 * collection centres patients can visit (dak_lab_centres), the days and
 * time windows it books, and dates it's closed. Each price row also has an
 * original price (shown struck through when higher) and whether that test
 * can be home-sampled.
 */
class Labs {

	/**
	 * Labs table (without the WordPress prefix).
	 *
	 * @var string
	 */
	const TABLE = 'dak_labs';

	/**
	 * Per-lab test prices table (without the WordPress prefix).
	 *
	 * @var string
	 */
	const PRICES_TABLE = 'dak_lab_test_prices';

	/**
	 * Collection centres table (without the WordPress prefix).
	 *
	 * @var string
	 */
	const CENTRES_TABLE = 'dak_lab_centres';

	/**
	 * Labs table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Prices table name.
	 *
	 * @return string
	 */
	public static function prices_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::PRICES_TABLE;
	}

	/**
	 * Collection centres table name.
	 *
	 * @return string
	 */
	public static function centres_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::CENTRES_TABLE;
	}

	/**
	 * Days of the week, ISO number (1 = Monday) => label.
	 *
	 * @return array
	 */
	public static function days() {
		return array(
			1 => __( 'Mon', 'doctor-ak-portal' ),
			2 => __( 'Tue', 'doctor-ak-portal' ),
			3 => __( 'Wed', 'doctor-ak-portal' ),
			4 => __( 'Thu', 'doctor-ak-portal' ),
			5 => __( 'Fri', 'doctor-ak-portal' ),
			6 => __( 'Sat', 'doctor-ak-portal' ),
			7 => __( 'Sun', 'doctor-ak-portal' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Labs
	 * ------------------------------------------------------------------- */

	/**
	 * Validates and sanitizes the Add/Edit Lab form.
	 *
	 * @param array $posted Raw request array.
	 * @return array|\WP_Error
	 */
	public static function sanitize_from_request( array $posted ) {
		$name = isset( $posted['name'] ) ? sanitize_text_field( wp_unslash( $posted['name'] ) ) : '';

		if ( '' === $name ) {
			return new \WP_Error( 'doctor_ak_lab_name_required', __( 'Please enter the lab’s name.', 'doctor-ak-portal' ) );
		}

		$home = ! empty( $posted['home_collection'] );
		$fee  = isset( $posted['home_collection_fee'] ) ? (float) wp_unslash( $posted['home_collection_fee'] ) : 0;

		$days = array_values( array_intersect( array_map( 'intval', (array) ( isset( $posted['open_days'] ) ? wp_unslash( $posted['open_days'] ) : array() ) ), array_keys( self::days() ) ) );

		if ( empty( $days ) ) {
			return new \WP_Error( 'doctor_ak_lab_days_required', __( 'Please choose at least one day the lab takes bookings.', 'doctor-ak-portal' ) );
		}

		$windows = array_values( array_intersect( array_map( 'sanitize_key', (array) ( isset( $posted['time_windows'] ) ? wp_unslash( $posted['time_windows'] ) : array() ) ), array_keys( Lab_Orders::time_windows() ) ) );

		if ( empty( $windows ) ) {
			return new \WP_Error( 'doctor_ak_lab_windows_required', __( 'Please choose at least one time window the lab takes bookings in.', 'doctor-ak-portal' ) );
		}

		return array(
			'name'                => mb_substr( $name, 0, 191 ),
			'phone'               => isset( $posted['phone'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['phone'] ) ), 0, 30 ) : '',
			'address'             => isset( $posted['address'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['address'] ) ), 0, 255 ) : '',
			'city'                => isset( $posted['city'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['city'] ) ), 0, 100 ) : '',
			'areas'               => implode( ', ', self::split_list( isset( $posted['areas'] ) ? wp_unslash( $posted['areas'] ) : '' ) ),
			'home_collection'     => $home ? 1 : 0,
			'home_collection_fee' => $home ? max( 0, round( $fee, 2 ) ) : 0,
			'open_days'           => implode( ',', $days ),
			'time_windows'        => implode( ',', $windows ),
			'blocked_dates'       => implode( ',', self::sanitize_dates( isset( $posted['blocked_dates'] ) ? wp_unslash( $posted['blocked_dates'] ) : '' ) ),
			'active'              => empty( $posted['active'] ) ? 0 : 1,
		);
	}

	/**
	 * A comma/newline separated list, trimmed, de-duplicated, empties dropped.
	 *
	 * @param string $raw Raw text.
	 * @return string[]
	 */
	public static function split_list( $raw ) {
		$out = array();

		foreach ( preg_split( '/[,\n\r]+/', (string) $raw ) as $item ) {
			$item = trim( sanitize_text_field( $item ) );

			if ( '' !== $item && ! in_array( mb_strtolower( $item ), array_map( 'mb_strtolower', $out ), true ) ) {
				$out[] = mb_substr( $item, 0, 100 );
			}
		}

		return $out;
	}

	/**
	 * Valid YYYY-MM-DD dates from free text (one per line or comma), sorted.
	 *
	 * @param string $raw Raw text.
	 * @return string[]
	 */
	public static function sanitize_dates( $raw ) {
		$dates = array();

		foreach ( preg_split( '/[,\s]+/', (string) $raw ) as $date ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && false !== strtotime( $date ) ) {
				$dates[ $date ] = $date;
			}
		}

		ksort( $dates );

		return array_values( $dates );
	}

	/**
	 * Adds a lab.
	 *
	 * @param array $fields Sanitized fields.
	 * @return int New lab ID.
	 */
	public static function create( array $fields ) {
		global $wpdb;

		$now = current_time( 'mysql' );

		if ( empty( $fields['slug'] ) ) {
			$fields['slug'] = self::unique_slug( $fields['name'] );
		}

		$wpdb->insert( self::table_name(), array_merge( $fields, array( 'created_at' => $now, 'updated_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates a lab. Its slug (URL) is kept unless one is passed.
	 *
	 * @param int   $id     Lab ID.
	 * @param array $fields Sanitized fields.
	 * @return void
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;

		$wpdb->update( self::table_name(), array_merge( $fields, array( 'updated_at' => current_time( 'mysql' ) ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A URL slug for a lab name, unique among labs.
	 *
	 * @param string $name       Lab name.
	 * @param int    $exclude_id Lab that may keep it.
	 * @return string
	 */
	public static function unique_slug( $name, $exclude_id = 0 ) {
		global $wpdb;

		$base = sanitize_title( $name );
		$base = '' !== $base ? $base : 'lab';
		$slug = $base;
		$n    = 2;

		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE slug = %s AND id <> %d LIMIT 1', $slug, (int) $exclude_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$slug = $base . '-' . $n++;
		}

		return $slug;
	}

	/**
	 * Gives every lab without a slug one (labs made before slugs existed).
	 *
	 * @return void
	 */
	public static function backfill_slugs() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT id, name FROM ' . self::table_name() . " WHERE slug = ''", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $rows as $row ) {
			$wpdb->update( self::table_name(), array( 'slug' => self::unique_slug( $row['name'], $row['id'] ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * One lab.
	 *
	 * @param int $id Lab ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * One lab by its URL slug.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function find_by_slug( $slug ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE slug = %s', sanitize_title( $slug ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Every lab, alphabetical.
	 *
	 * @param bool $active_only Only switched-on labs.
	 * @return array
	 */
	public static function all( $active_only = false ) {
		global $wpdb;

		$where = $active_only ? ' WHERE active = 1' : '';
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . $where . ' ORDER BY name ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/* ---------------------------------------------------------------------
	 * Prices
	 * ------------------------------------------------------------------- */

	/**
	 * Sanitizes the per-test price grid. Each row: prices[test_id] =
	 * { price, original_price, home_sampling, active }; a blank or 0 price
	 * means the lab doesn't offer that test.
	 *
	 * @param mixed $posted Raw `prices` array.
	 * @return array test_id => { price, original_price, home_sampling, active }.
	 */
	public static function sanitize_prices( $posted ) {
		$rows = array();

		foreach ( (array) $posted as $test_id => $row ) {
			// Older form: test_id => price.
			$row   = is_array( $row ) ? $row : array( 'price' => $row, 'active' => 1, 'home_sampling' => 1 );
			$price = self::money_value( isset( $row['price'] ) ? $row['price'] : '' );

			if ( $price <= 0 || (int) $test_id <= 0 ) {
				continue;
			}

			$original = self::money_value( isset( $row['original_price'] ) ? $row['original_price'] : '' );

			$rows[ (int) $test_id ] = array(
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0,
				'home_sampling'  => empty( $row['home_sampling'] ) ? 0 : 1,
				'active'         => empty( $row['active'] ) ? 0 : 1,
			);
		}

		return $rows;
	}

	/**
	 * A posted amount as a number (Rs. — no decimals kept beyond 2), or 0.
	 *
	 * @param mixed $raw Raw value.
	 * @return float
	 */
	public static function money_value( $raw ) {
		$raw = is_scalar( $raw ) ? trim( str_replace( array( ',', 'Rs.', 'Rs', 'PKR' ), '', (string) wp_unslash( $raw ) ) ) : '';

		return '' !== $raw && is_numeric( $raw ) && (float) $raw > 0 ? round( (float) $raw, 2 ) : 0.0;
	}

	/**
	 * Replaces a lab's whole price list.
	 *
	 * @param int   $lab_id Lab ID.
	 * @param array $rows   test_id => row, see sanitize_prices() (a plain test_id => price map works too).
	 * @return void
	 */
	public static function set_prices( $lab_id, array $rows ) {
		global $wpdb;

		$wpdb->delete( self::prices_table_name(), array( 'lab_id' => (int) $lab_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $rows as $test_id => $row ) {
			self::upsert_price( $lab_id, $test_id, is_array( $row ) ? $row : array( 'price' => (float) $row ) );
		}
	}

	/**
	 * Adds or updates one lab-test price.
	 *
	 * @param int   $lab_id  Lab ID.
	 * @param int   $test_id Test ID.
	 * @param array $row     { price, original_price?, home_sampling?, active? }.
	 * @return void
	 */
	public static function upsert_price( $lab_id, $test_id, array $row ) {
		global $wpdb;

		$price    = (float) $row['price'];
		$original = isset( $row['original_price'] ) ? (float) $row['original_price'] : 0;

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::prices_table_name(),
			array(
				'lab_id'         => (int) $lab_id,
				'test_id'        => (int) $test_id,
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0,
				'home_sampling'  => isset( $row['home_sampling'] ) ? ( $row['home_sampling'] ? 1 : 0 ) : 1,
				'active'         => isset( $row['active'] ) ? ( $row['active'] ? 1 : 0 ) : 1,
				'updated_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%f', '%f', '%d', '%d', '%s' )
		);
	}

	/**
	 * One lab's prices, test_id => price (offered and switched-on only).
	 *
	 * @param int $lab_id Lab ID.
	 * @return array
	 */
	public static function prices_for_lab( $lab_id ) {
		$out = array();

		foreach ( self::price_rows_for_lab( $lab_id ) as $test_id => $row ) {
			if ( $row['active'] ) {
				$out[ $test_id ] = $row['price'];
			}
		}

		return $out;
	}

	/**
	 * One lab's full price rows, test_id => { price, original_price, home_sampling, active } —
	 * switched-off rows included (the admin price grid).
	 *
	 * @param int $lab_id Lab ID.
	 * @return array
	 */
	public static function price_rows_for_lab( $lab_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT test_id, price, original_price, home_sampling, active FROM ' . self::prices_table_name() . ' WHERE lab_id = %d', (int) $lab_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['test_id'] ] = self::decode_price( $row );
		}

		return $out;
	}

	/**
	 * Every active lab's active prices, lab_id => test_id => price — the
	 * public "Book a lab test" page compares labs in the browser from this.
	 *
	 * @return array
	 */
	public static function price_matrix() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT p.lab_id, p.test_id, p.price FROM ' . self::prices_table_name() . ' p INNER JOIN ' . self::table_name() . ' l ON l.id = p.lab_id WHERE l.active = 1 AND p.active = 1 AND p.price > 0', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['lab_id'] ][ (int) $row['test_id'] ] = (float) $row['price'];
		}

		return $out;
	}

	/**
	 * Every active offer (active lab, active price), with its details — the
	 * public lab-test pages build "N labs from Rs. X" and the lab cards
	 * from this. One query.
	 *
	 * @return array List of { lab_id, test_id, price, original_price, home_sampling }.
	 */
	public static function active_offers() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT p.lab_id, p.test_id, p.price, p.original_price, p.home_sampling, p.active FROM ' . self::prices_table_name() . ' p INNER JOIN ' . self::table_name() . ' l ON l.id = p.lab_id WHERE l.active = 1 AND p.active = 1 AND p.price > 0', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[] = array_merge( array( 'lab_id' => (int) $row['lab_id'], 'test_id' => (int) $row['test_id'] ), self::decode_price( $row ) );
		}

		return $out;
	}

	/**
	 * How many tests each lab offers (switched-on), lab_id => count.
	 *
	 * @return array
	 */
	public static function offered_counts() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT lab_id, COUNT(*) AS total FROM ' . self::prices_table_name() . ' WHERE active = 1 GROUP BY lab_id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['lab_id'] ] = (int) $row['total'];
		}

		return $out;
	}

	/**
	 * Each lab's biggest discount across its active prices, lab_id => percent
	 * (whole number) — the "Up to X% off" on lab cards, worked out from the
	 * prices so it never disagrees with them.
	 *
	 * @return array
	 */
	public static function max_discounts() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT lab_id, MAX( ( original_price - price ) / original_price ) AS d FROM ' . self::prices_table_name() . ' WHERE active = 1 AND original_price > price AND price > 0 GROUP BY lab_id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['lab_id'] ] = (int) floor( (float) $row['d'] * 100 );
		}

		return $out;
	}

	/**
	 * What each active lab would charge for a set of tests — the patient's
	 * choice when booking. Labs offering every test come first, cheapest
	 * first; labs missing some tests follow (they can't be booked for the
	 * whole set, but the patient sees why).
	 *
	 * @param int[] $test_ids Test IDs.
	 * @return array List of { lab (decoded row), prices: test_id => price, missing: test_id[], covers_all, subtotal }.
	 */
	public static function quotes_for_tests( array $test_ids ) {
		global $wpdb;

		$test_ids = array_values( array_unique( array_filter( array_map( 'intval', $test_ids ) ) ) );
		$labs     = self::all( true );

		if ( empty( $test_ids ) || empty( $labs ) ) {
			return array();
		}

		$rows = $wpdb->get_results( 'SELECT lab_id, test_id, price FROM ' . self::prices_table_name() . ' WHERE active = 1 AND price > 0 AND test_id IN (' . implode( ',', $test_ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$map  = array();

		foreach ( (array) $rows as $row ) {
			$map[ (int) $row['lab_id'] ][ (int) $row['test_id'] ] = (float) $row['price'];
		}

		$quotes = array();

		foreach ( $labs as $lab ) {
			$prices = isset( $map[ $lab['id'] ] ) ? $map[ $lab['id'] ] : array();

			if ( empty( $prices ) ) {
				continue; // Offers none of these tests.
			}

			$missing = array_values( array_diff( $test_ids, array_keys( $prices ) ) );

			$quotes[] = array(
				'lab'        => $lab,
				'prices'     => $prices,
				'missing'    => $missing,
				'covers_all' => empty( $missing ),
				'subtotal'   => array_sum( $prices ),
			);
		}

		usort(
			$quotes,
			function ( $a, $b ) {
				if ( $a['covers_all'] !== $b['covers_all'] ) {
					return $a['covers_all'] ? -1 : 1;
				}

				return $a['subtotal'] <=> $b['subtotal'];
			}
		);

		return $quotes;
	}

	/* ---------------------------------------------------------------------
	 * Collection centres
	 * ------------------------------------------------------------------- */

	/**
	 * Sanitizes the centre rows of the Add/Edit Lab form: centres[n] =
	 * { id?, name, area, address, phone }. Rows without a name are dropped.
	 *
	 * @param mixed $posted Raw `centres` array.
	 * @return array List of rows.
	 */
	public static function sanitize_centres( $posted ) {
		$rows = array();

		foreach ( (array) $posted as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = isset( $row['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $row['name'] ) ), 0, 191 ) : '';

			if ( '' === $name ) {
				continue;
			}

			$rows[] = array(
				'id'      => isset( $row['id'] ) ? absint( $row['id'] ) : 0,
				'name'    => $name,
				'area'    => isset( $row['area'] ) ? mb_substr( sanitize_text_field( wp_unslash( $row['area'] ) ), 0, 100 ) : '',
				'address' => isset( $row['address'] ) ? mb_substr( sanitize_text_field( wp_unslash( $row['address'] ) ), 0, 255 ) : '',
				'phone'   => isset( $row['phone'] ) ? mb_substr( sanitize_text_field( wp_unslash( $row['phone'] ) ), 0, 30 ) : '',
			);
		}

		return $rows;
	}

	/**
	 * Replaces a lab's centres with the given rows. Existing centres keep
	 * their ID (bookings point at it); a centre left out is switched off,
	 * not deleted, for the same reason.
	 *
	 * @param int   $lab_id Lab ID.
	 * @param array $rows   See sanitize_centres().
	 * @return void
	 */
	public static function save_centres( $lab_id, array $rows ) {
		global $wpdb;

		$table    = self::centres_table_name();
		$existing = array();

		foreach ( self::centres_for_lab( $lab_id, false ) as $centre ) {
			$existing[ $centre['id'] ] = $centre;
		}

		$kept = array();

		foreach ( array_values( $rows ) as $i => $row ) {
			$data = array(
				'lab_id'     => (int) $lab_id,
				'name'       => $row['name'],
				'area'       => $row['area'],
				'address'    => $row['address'],
				'phone'      => $row['phone'],
				'active'     => 1,
				'sort_order' => $i,
			);

			if ( $row['id'] > 0 && isset( $existing[ $row['id'] ] ) ) {
				$wpdb->update( $table, $data, array( 'id' => $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$kept[] = $row['id'];
			} else {
				$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$kept[] = (int) $wpdb->insert_id;
			}
		}

		foreach ( array_diff( array_keys( $existing ), $kept ) as $gone ) {
			$wpdb->update( $table, array( 'active' => 0 ), array( 'id' => (int) $gone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * A lab's collection centres, in their saved order.
	 *
	 * @param int  $lab_id      Lab ID.
	 * @param bool $active_only Only switched-on centres.
	 * @return array
	 */
	public static function centres_for_lab( $lab_id, $active_only = true ) {
		global $wpdb;

		$where = $active_only ? ' AND active = 1' : '';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::centres_table_name() . ' WHERE lab_id = %d' . $where . ' ORDER BY sort_order ASC, id ASC', (int) $lab_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( array( __CLASS__, 'decode_centre' ), (array) $rows );
	}

	/**
	 * Every active centre of every active lab, lab_id => list — one query.
	 *
	 * @return array
	 */
	public static function all_centres() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT c.* FROM ' . self::centres_table_name() . ' c INNER JOIN ' . self::table_name() . ' l ON l.id = c.lab_id WHERE c.active = 1 AND l.active = 1 ORDER BY c.lab_id, c.sort_order, c.id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$centre                      = self::decode_centre( $row );
			$out[ $centre['lab_id'] ][] = $centre;
		}

		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Decoding
	 * ------------------------------------------------------------------- */

	/**
	 * Casts a raw lab row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$logo_id = isset( $row['logo_id'] ) ? (int) $row['logo_id'] : 0;
		$logo    = $logo_id > 0 ? wp_get_attachment_image_url( $logo_id, 'thumbnail' ) : '';

		return array(
			'id'                  => (int) $row['id'],
			'name'                => (string) $row['name'],
			'slug'                => isset( $row['slug'] ) ? (string) $row['slug'] : '',
			'logo_id'             => $logo_id,
			'logo_url'            => $logo ? (string) $logo : '',
			'phone'               => isset( $row['phone'] ) ? (string) $row['phone'] : '',
			'address'             => (string) $row['address'],
			'city'                => (string) $row['city'],
			'areas'               => self::split_list( isset( $row['areas'] ) ? (string) $row['areas'] : '' ),
			'home_collection'     => ! empty( $row['home_collection'] ),
			'home_collection_fee' => (float) $row['home_collection_fee'],
			'open_days'           => array_map( 'intval', array_filter( explode( ',', isset( $row['open_days'] ) ? (string) $row['open_days'] : '1,2,3,4,5,6' ) ) ),
			'time_windows'        => array_values( array_filter( explode( ',', isset( $row['time_windows'] ) ? (string) $row['time_windows'] : 'morning,afternoon,evening' ) ) ),
			'blocked_dates'       => array_values( array_filter( explode( ',', isset( $row['blocked_dates'] ) ? (string) $row['blocked_dates'] : '' ) ) ),
			'active'              => ! empty( $row['active'] ),
			'is_demo'             => ! empty( $row['is_demo'] ),
		);
	}

	/**
	 * Casts a raw price row.
	 *
	 * @param array $row Raw row.
	 * @return array { price, original_price, discount_percent, home_sampling, active }
	 */
	private static function decode_price( array $row ) {
		$price    = (float) $row['price'];
		$original = (float) $row['original_price'];

		return array(
			'price'            => $price,
			'original_price'   => $original > $price ? $original : 0.0,
			'discount_percent' => $original > $price && $original > 0 ? (int) floor( ( $original - $price ) / $original * 100 ) : 0,
			'home_sampling'    => ! empty( $row['home_sampling'] ),
			'active'           => ! empty( $row['active'] ),
		);
	}

	/**
	 * Casts a raw centre row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode_centre( array $row ) {
		return array(
			'id'      => (int) $row['id'],
			'lab_id'  => (int) $row['lab_id'],
			'name'    => (string) $row['name'],
			'area'    => (string) $row['area'],
			'address' => (string) $row['address'],
			'phone'   => (string) $row['phone'],
			'active'  => ! empty( $row['active'] ),
		);
	}
}

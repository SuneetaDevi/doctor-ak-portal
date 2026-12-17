<?php
/**
 * Health packages: a set of tests from the catalog, offered by one or more
 * labs, each at its own price.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Packages
 *
 * A package is defined once: name, description, optional category, the
 * tests it includes (dak_lab_package_items, from the shared catalog) and an
 * on/off switch. Each lab offering it has its own row in
 * dak_lab_package_offers: price, "was" price, home sampling and its own
 * on/off switch. Booking a package books its tests at that lab's price;
 * the order keeps the package's name, lab and price as they were.
 *
 * Packages made before offers existed (legacy_lab = 1) belonged to one lab
 * and carry that lab's price on the package row itself. Until an admin
 * runs Packages → Migrate packages they keep working as a package with one
 * offering read from those columns; nothing is written for them.
 * Migrating merges packages with the same name and tests into one (the
 * others are kept, marked merged_into, so old links and carts follow).
 */
class Lab_Packages {

	const TABLE        = 'dak_lab_packages';
	const ITEMS_TABLE  = 'dak_lab_package_items';
	const OFFERS_TABLE = 'dak_lab_package_offers';

	/**
	 * Packages table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Package items table name.
	 *
	 * @return string
	 */
	public static function items_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::ITEMS_TABLE;
	}

	/**
	 * Package offers table name (each lab's price for a package).
	 *
	 * @return string
	 */
	public static function offers_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::OFFERS_TABLE;
	}

	/* ---------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------- */

	/**
	 * Validates and sanitizes the Add/Edit Package form: the definition and
	 * the "Labs offering this package" rows (offers[n][lab_id|price|
	 * original_price|home_sampling|active]).
	 *
	 * @param array $posted Raw request array.
	 * @return array|\WP_Error { fields, test_ids, offers: lab_id => offer }
	 */
	public static function sanitize_from_request( array $posted ) {
		$name = isset( $posted['name'] ) ? sanitize_text_field( wp_unslash( $posted['name'] ) ) : '';

		if ( '' === $name ) {
			return new \WP_Error( 'doctor_ak_lab_package_name', __( 'Please enter the package name.', 'doctor-ak-portal' ) );
		}

		$test_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( isset( $posted['test_ids'] ) ? wp_unslash( $posted['test_ids'] ) : array() ) ) ) ) );
		$test_ids = array_keys( Lab_Tests::find_many( $test_ids ) );

		if ( count( $test_ids ) < 2 ) {
			return new \WP_Error( 'doctor_ak_lab_package_tests', __( 'A package needs at least two tests.', 'doctor-ak-portal' ) );
		}

		$offers = self::sanitize_offers( isset( $posted['offers'] ) ? $posted['offers'] : array() );

		if ( is_wp_error( $offers ) ) {
			return $offers;
		}

		return array(
			'fields'   => array(
				'name'        => mb_substr( $name, 0, 191 ),
				'description' => isset( $posted['description'] ) ? sanitize_textarea_field( wp_unslash( $posted['description'] ) ) : '',
				'category'    => isset( $posted['category'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['category'] ) ), 0, 60 ) : '',
				'active'      => empty( $posted['active'] ) ? 0 : 1,
			),
			'test_ids' => $test_ids,
			'offers'   => $offers,
		);
	}

	/**
	 * The posted lab rows as lab_id => { price, original_price,
	 * home_sampling, active }. A row with neither a lab nor a price is
	 * ignored (an empty "+ Add lab" row).
	 *
	 * @param mixed $rows Raw offers[] array.
	 * @return array|\WP_Error
	 */
	public static function sanitize_offers( $rows ) {
		$out = array();

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row    = wp_unslash( $row );
			$lab_id = isset( $row['lab_id'] ) ? absint( $row['lab_id'] ) : 0;
			$price  = Labs::money_value( isset( $row['price'] ) ? $row['price'] : '' );

			if ( ! $lab_id && $price <= 0 ) {
				continue;
			}

			$lab = $lab_id ? Labs::find( $lab_id ) : null;

			if ( ! $lab ) {
				return new \WP_Error( 'doctor_ak_lab_package_lab', __( 'Please choose the lab for each row under “Labs offering this package”.', 'doctor-ak-portal' ) );
			}

			if ( $price <= 0 ) {
				/* translators: %s: lab name. */
				return new \WP_Error( 'doctor_ak_lab_package_price', sprintf( __( 'Please enter %s’s price for this package.', 'doctor-ak-portal' ), $lab['name'] ) );
			}

			if ( isset( $out[ $lab_id ] ) ) {
				/* translators: %s: lab name. */
				return new \WP_Error( 'doctor_ak_lab_package_twice', sprintf( __( '%s is listed twice — each lab can offer a package once.', 'doctor-ak-portal' ), $lab['name'] ) );
			}

			$original = Labs::money_value( isset( $row['original_price'] ) ? $row['original_price'] : '' );

			$out[ $lab_id ] = array(
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0,
				'home_sampling'  => empty( $row['home_sampling'] ) ? 0 : 1,
				'active'         => empty( $row['active'] ) ? 0 : 1,
			);
		}

		return $out;
	}

	/**
	 * Adds or updates a package, its tests and (when given) its labs.
	 *
	 * @param int        $id       Package ID, or 0 to add.
	 * @param array      $fields   Sanitized fields (name, description, category, active; is_demo).
	 * @param int[]      $test_ids Test IDs.
	 * @param array|null $offers   lab_id => offer (see sanitize_offers()); null leaves the labs as they are.
	 * @return int Package ID.
	 */
	public static function save( $id, array $fields, array $test_ids, $offers = null ) {
		global $wpdb;

		$now      = current_time( 'mysql' );
		$existing = $id > 0 ? self::find( $id ) : null;

		if ( $existing ) {
			// Saving the labs from the form makes them the package's own
			// rows (a not-yet-migrated package stops using its old columns).
			if ( null !== $offers ) {
				$fields['legacy_lab'] = 0;
			}

			$wpdb->update( self::table_name(), array_merge( $fields, array( 'updated_at' => $now ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$fields['slug']       = isset( $fields['slug'] ) ? $fields['slug'] : self::unique_slug( $fields['name'] );
			$fields['lab_id']     = 0;
			$fields['legacy_lab'] = 0;
			$wpdb->insert( self::table_name(), array_merge( $fields, array( 'created_at' => $now, 'updated_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}

		$wpdb->delete( self::items_table_name(), array( 'package_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $test_ids as $test_id ) {
			$wpdb->insert( self::items_table_name(), array( 'package_id' => (int) $id, 'test_id' => (int) $test_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		if ( null !== $offers ) {
			self::set_offers( $id, $offers );
		}

		return (int) $id;
	}

	/**
	 * Replaces a package's labs: rows for labs not given are removed, the
	 * rest added or updated.
	 *
	 * @param int   $package_id Package ID.
	 * @param array $offers     lab_id => { price, original_price, home_sampling, active }.
	 * @return void
	 */
	public static function set_offers( $package_id, array $offers ) {
		global $wpdb;

		$package_id = (int) $package_id;
		$now        = current_time( 'mysql' );
		$current    = array();

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, lab_id FROM ' . self::offers_table_name() . ' WHERE package_id = %d', $package_id ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$current[ (int) $row['lab_id'] ] = (int) $row['id'];
		}

		foreach ( $current as $lab_id => $offer_id ) {
			if ( ! isset( $offers[ $lab_id ] ) ) {
				$wpdb->delete( self::offers_table_name(), array( 'id' => $offer_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		foreach ( $offers as $lab_id => $offer ) {
			$price    = (float) $offer['price'];
			$original = isset( $offer['original_price'] ) ? (float) $offer['original_price'] : 0;
			$row      = array(
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0,
				'home_sampling'  => ! isset( $offer['home_sampling'] ) || $offer['home_sampling'] ? 1 : 0,
				'active'         => ! isset( $offer['active'] ) || $offer['active'] ? 1 : 0,
				'updated_at'     => $now,
			);

			if ( isset( $current[ (int) $lab_id ] ) ) {
				$wpdb->update( self::offers_table_name(), $row, array( 'id' => $current[ (int) $lab_id ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				$wpdb->insert( self::offers_table_name(), array_merge( $row, array( 'package_id' => $package_id, 'lab_id' => (int) $lab_id, 'created_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * Adds or updates one lab's offering of a package (the price CSV import).
	 * A package not migrated yet first gets its old lab as a row of its own,
	 * so adding a lab never loses the one it had.
	 *
	 * @param int   $package_id Package ID.
	 * @param int   $lab_id     Lab ID.
	 * @param array $offer      { price, original_price, home_sampling?, active }.
	 * @return void
	 */
	public static function upsert_offer( $package_id, $lab_id, array $offer ) {
		$package = self::find( $package_id );

		if ( ! $package ) {
			return;
		}

		$offers = array();

		foreach ( $package['offers'] as $current ) {
			$offers[ $current['lab_id'] ] = $current;
		}

		$offers[ (int) $lab_id ] = array_merge( isset( $offers[ (int) $lab_id ] ) ? $offers[ (int) $lab_id ] : array( 'home_sampling' => 1 ), $offer );

		if ( $package['legacy'] ) {
			global $wpdb;

			$wpdb->update( self::table_name(), array( 'legacy_lab' => 0, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		self::set_offers( $package_id, $offers );
	}

	/**
	 * Copies a package: "<name> (copy)" with the same description, category
	 * and tests, switched off until it's been edited; the labs and their
	 * prices only when asked.
	 *
	 * @param int  $id          Package ID.
	 * @param bool $with_offers Copy the labs and prices too.
	 * @return int|\WP_Error The copy's ID.
	 */
	public static function duplicate( $id, $with_offers = false ) {
		$package = self::find( $id );

		if ( ! $package ) {
			return new \WP_Error( 'doctor_ak_lab_package_missing', __( 'That package could not be found.', 'doctor-ak-portal' ) );
		}

		$offers = null;

		if ( $with_offers ) {
			$offers = array();

			foreach ( $package['offers'] as $offer ) {
				$offers[ $offer['lab_id'] ] = $offer;
			}
		}

		return self::save(
			0,
			array(
				/* translators: %s: package name. */
				'name'        => mb_substr( sprintf( __( '%s (copy)', 'doctor-ak-portal' ), $package['name'] ), 0, 191 ),
				'description' => $package['description'],
				'category'    => $package['category'],
				'active'      => 0,
			),
			$package['test_ids'],
			$offers
		);
	}

	/**
	 * Switches a package on or off (its labs keep their own switches).
	 *
	 * @param int  $id     Package ID.
	 * @param bool $active On.
	 * @return void
	 */
	public static function set_active( $id, $active ) {
		global $wpdb;

		$wpdb->update( self::table_name(), array( 'active' => $active ? 1 : 0, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A URL slug for a package name, unique among packages.
	 *
	 * @param string $name Package name.
	 * @return string
	 */
	public static function unique_slug( $name ) {
		global $wpdb;

		$base = sanitize_title( $name );
		$base = '' !== $base ? $base : 'package';
		$slug = $base;
		$n    = 2;

		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE slug = %s LIMIT 1', $slug ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$slug = $base . '-' . $n++;
		}

		return $slug;
	}

	/**
	 * Deletes a package, its tests and its labs (bookings keep the package's
	 * name, lab and price they were made with).
	 *
	 * @param int $id Package ID.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;

		$wpdb->delete( self::items_table_name(), array( 'package_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::offers_table_name(), array( 'package_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table_name(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A lab is being deleted: its offerings go, and so do packages not yet
	 * migrated that only it offered. Packages other labs offer stay.
	 *
	 * @param int $lab_id Lab ID.
	 * @return void
	 */
	public static function delete_for_lab( $lab_id ) {
		global $wpdb;

		$wpdb->delete( self::offers_table_name(), array( 'lab_id' => (int) $lab_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$legacy = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE lab_id = %d AND legacy_lab = 1 AND merged_into = 0', (int) $lab_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		foreach ( (array) $legacy as $package_id ) {
			self::delete( (int) $package_id );
		}
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------- */

	/**
	 * One package with its tests and every lab offering it (switched-off
	 * ones included). A merged package is returned as it is (merged_into
	 * set); use resolve_id() to follow it.
	 *
	 * @param int $id Package ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! $row ) {
			return null;
		}

		$items  = self::test_ids_by_package( array( (int) $row['id'] ) );
		$offers = self::offer_rows_by_package( array( (int) $row['id'] ) );

		return self::decode( $row, isset( $items[ (int) $row['id'] ] ) ? $items[ (int) $row['id'] ] : array(), isset( $offers[ (int) $row['id'] ] ) ? $offers[ (int) $row['id'] ] : array() );
	}

	/**
	 * Packages, by name.
	 *
	 * @param array $args {
	 *     @type int  $lab_id         Only packages this lab offers.
	 *     @type bool $active_only    Only switched-on packages, with only their switched-on offerings at active labs (packages left with none are dropped).
	 *     @type bool $include_merged Include packages merged into another (default no).
	 * }
	 * @return array
	 */
	public static function all( array $args = array() ) {
		global $wpdb;

		$where = empty( $args['include_merged'] ) ? ' WHERE merged_into = 0' : '';
		$rows  = (array) $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . $where . ' ORDER BY name ASC, id ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$ids    = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$items  = self::test_ids_by_package( $ids );
		$offers = self::offer_rows_by_package( $ids );
		$active = array();

		if ( ! empty( $args['active_only'] ) ) {
			foreach ( Labs::all( true ) as $lab ) {
				$active[ $lab['id'] ] = true;
			}
		}

		$out = array();

		foreach ( $rows as $row ) {
			$package = self::decode( $row, isset( $items[ (int) $row['id'] ] ) ? $items[ (int) $row['id'] ] : array(), isset( $offers[ (int) $row['id'] ] ) ? $offers[ (int) $row['id'] ] : array() );

			if ( ! empty( $args['active_only'] ) ) {
				if ( ! $package['active'] ) {
					continue;
				}

				$package['offers'] = array_values(
					array_filter(
						$package['offers'],
						function ( $offer ) use ( $active ) {
							return $offer['active'] && isset( $active[ $offer['lab_id'] ] );
						}
					)
				);

				if ( ! $package['offers'] ) {
					continue;
				}
			}

			if ( ! empty( $args['lab_id'] ) && ! self::offer_in( $package, (int) $args['lab_id'] ) ) {
				continue;
			}

			$out[] = $package;
		}

		return $out;
	}

	/**
	 * One lab's offering from a package's list, or null.
	 *
	 * @param array $package Decoded package.
	 * @param int   $lab_id  Lab ID.
	 * @return array|null
	 */
	public static function offer_in( array $package, $lab_id ) {
		foreach ( $package['offers'] as $offer ) {
			if ( (int) $lab_id === $offer['lab_id'] ) {
				return $offer;
			}
		}

		return null;
	}

	/**
	 * A package as booked at one lab: the package with that lab's offering's
	 * lab_id, price, original_price, discount_percent and home_sampling on it
	 * — or null when the lab doesn't offer it (or, by default, either is
	 * switched off).
	 *
	 * @param int  $package_id  Package ID (a merged ID is followed).
	 * @param int  $lab_id      Lab ID.
	 * @param bool $active_only Only a switched-on package and offering.
	 * @return array|null
	 */
	public static function offer( $package_id, $lab_id, $active_only = true ) {
		$package = self::find( self::resolve_id( $package_id ) );

		if ( ! $package || ( $active_only && ! $package['active'] ) ) {
			return null;
		}

		$offer = self::offer_in( $package, $lab_id );

		if ( ! $offer || ( $active_only && ! $offer['active'] ) ) {
			return null;
		}

		return self::at_offer( $package, $offer );
	}

	/**
	 * A package with one offering's fields on it.
	 *
	 * @param array $package Decoded package (or catalog package).
	 * @param array $offer   One of its offers.
	 * @return array
	 */
	public static function at_offer( array $package, array $offer ) {
		return array_merge(
			$package,
			array(
				'lab_id'           => (int) $offer['lab_id'],
				'price'            => (float) $offer['price'],
				'original_price'   => (float) $offer['original_price'],
				'discount_percent' => (int) $offer['discount_percent'],
				'home_sampling'    => (bool) $offer['home_sampling'],
				'offer_id'         => isset( $offer['id'] ) ? (int) $offer['id'] : 0,
			)
		);
	}

	/**
	 * Follows merged_into to the package that now stands for this ID.
	 *
	 * @param int $id Package ID.
	 * @return int
	 */
	public static function resolve_id( $id ) {
		global $wpdb;

		$id = (int) $id;

		for ( $hop = 0; $hop < 5 && $id > 0; $hop++ ) {
			$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT merged_into FROM ' . self::table_name() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

			if ( $next <= 0 || $next === $id ) {
				break;
			}

			$id = $next;
		}

		return $id;
	}

	/**
	 * Every merged package, old_id => the package it now is.
	 *
	 * @return array
	 */
	public static function merged_map() {
		global $wpdb;

		$map = array();

		foreach ( (array) $wpdb->get_results( 'SELECT id, merged_into FROM ' . self::table_name() . ' WHERE merged_into > 0', ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$map[ (int) $row['id'] ] = (int) $row['merged_into'];
		}

		foreach ( array_keys( $map ) as $id ) {
			for ( $hop = 0; $hop < 5 && isset( $map[ $map[ $id ] ] ) && $map[ $map[ $id ] ] !== $map[ $id ]; $hop++ ) {
				$map[ $id ] = $map[ $map[ $id ] ];
			}
		}

		return $map;
	}

	/**
	 * Whether any package still uses its old single-lab columns (the
	 * Packages screen then offers "Migrate packages").
	 *
	 * @return int How many.
	 */
	public static function legacy_count() {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_name() . ' WHERE legacy_lab = 1 AND merged_into = 0' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/* ---------------------------------------------------------------------
	 * Prices and warnings
	 * ------------------------------------------------------------------- */

	/**
	 * Every lab's switched-on test prices, lab_id => test_id => price (all
	 * labs, for the admin form's "separately" totals).
	 *
	 * @return array
	 */
	public static function lab_price_matrix() {
		global $wpdb;

		$out = array();

		foreach ( (array) $wpdb->get_results( 'SELECT lab_id, test_id, price FROM ' . Labs::prices_table_name() . ' WHERE active = 1 AND price > 0', ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ (int) $row['lab_id'] ][ (int) $row['test_id'] ] = (float) $row['price'];
		}

		return $out;
	}

	/**
	 * What a package's tests cost at one lab bought separately.
	 *
	 * @param int[] $test_ids The package's tests.
	 * @param array $prices   That lab's test_id => price.
	 * @param float $price    The lab's package price (for the saving).
	 * @return array { total, missing: test_id[], save_percent (0 unless the lab prices every test) }
	 */
	public static function separate_total( array $test_ids, array $prices, $price = 0.0 ) {
		$total   = 0.0;
		$missing = array();

		foreach ( $test_ids as $test_id ) {
			if ( isset( $prices[ $test_id ] ) ) {
				$total += (float) $prices[ $test_id ];
			} else {
				$missing[] = (int) $test_id;
			}
		}

		$save = ! $missing && $total > 0 && $price > 0 && $price < $total ? (int) floor( ( $total - $price ) / $total * 100 ) : 0;

		return array(
			'total'        => $total,
			'missing'      => $missing,
			'save_percent' => $save,
		);
	}

	/**
	 * What needs the admin's attention on a package: tests switched off in
	 * the catalog, and for each lab the tests it no longer prices. Prices
	 * are never changed because of these — they're shown as warnings.
	 *
	 * @param array      $package Decoded package.
	 * @param array|null $tests   Lab_Tests keyed by ID (the package's at least), or null to look them up.
	 * @param array|null $matrix  lab_price_matrix(), or null to look it up.
	 * @return array { inactive: string[], by_lab: lab_id => string[] (test names), count }
	 */
	public static function warnings( array $package, $tests = null, $matrix = null ) {
		$tests    = null === $tests ? Lab_Tests::find_many( $package['test_ids'] ) : $tests;
		$matrix   = null === $matrix ? self::lab_price_matrix() : $matrix;
		$inactive = array();
		$by_lab   = array();

		foreach ( $package['test_ids'] as $test_id ) {
			if ( ! isset( $tests[ $test_id ] ) ) {
				$inactive[] = __( '(a deleted test)', 'doctor-ak-portal' );
			} elseif ( ! $tests[ $test_id ]['active'] ) {
				$inactive[] = $tests[ $test_id ]['name'];
			}
		}

		foreach ( $package['offers'] as $offer ) {
			$prices  = isset( $matrix[ $offer['lab_id'] ] ) ? $matrix[ $offer['lab_id'] ] : array();
			$missing = array();

			foreach ( $package['test_ids'] as $test_id ) {
				if ( ! isset( $prices[ $test_id ] ) && isset( $tests[ $test_id ] ) ) {
					$missing[] = $tests[ $test_id ]['name'];
				}
			}

			if ( $missing ) {
				$by_lab[ $offer['lab_id'] ] = $missing;
			}
		}

		return array(
			'inactive' => $inactive,
			'by_lab'   => $by_lab,
			'count'    => count( $by_lab ) + ( $inactive ? 1 : 0 ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Migration (Packages → Migrate packages)
	 * ------------------------------------------------------------------- */

	/**
	 * What "Migrate packages" would do, without changing anything.
	 *
	 * Packages not migrated yet with the same name (ignoring case and
	 * spacing) and exactly the same tests become one package with each lab
	 * as an offering; the lowest ID is kept. Packages already on the new
	 * setup are left alone. A group where two of the packages are at the same
	 * lab is left out (listed as a conflict to sort out by hand). Every
	 * other package not migrated yet keeps its one lab as an offering.
	 *
	 * @return array {
	 *     @type array $merge     Groups to merge: [ { name, keep_id, test_ids, members: package[] } ].
	 *     @type array $conflicts Groups left out: [ { name, test_ids, members, labs: lab_id[] (the shared labs) } ].
	 *     @type array $singles   Packages that just get their one offering: package[].
	 *     @type int   $legacy    Packages not migrated yet.
	 * }
	 */
	public static function merge_preview() {
		$groups = array();

		foreach ( self::all() as $package ) {
			// Only old one-lab packages take part. Packages already on the
			// new setup (made or copied since) are never merged.
			if ( ! $package['legacy'] ) {
				continue;
			}

			$ids = $package['test_ids'];
			sort( $ids );
			$key = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', $package['name'] ) ) ) . '|' . implode( ',', $ids );

			$groups[ $key ][] = $package;
		}

		$merge     = array();
		$conflicts = array();
		$singles   = array();
		$legacy    = 0;

		foreach ( $groups as $members ) {
			foreach ( $members as $member ) {
				$legacy += $member['legacy'] ? 1 : 0;
			}

			if ( count( $members ) < 2 ) {
				if ( $members[0]['legacy'] ) {
					$singles[] = $members[0];
				}

				continue;
			}

			$seen   = array();
			$shared = array();

			foreach ( $members as $member ) {
				foreach ( $member['offers'] as $offer ) {
					if ( isset( $seen[ $offer['lab_id'] ] ) ) {
						$shared[ $offer['lab_id'] ] = $offer['lab_id'];
					}

					$seen[ $offer['lab_id'] ] = true;
				}
			}

			$group = array(
				'name'     => $members[0]['name'],
				'keep_id'  => min( wp_list_pluck( $members, 'id' ) ),
				'test_ids' => $members[0]['test_ids'],
				'members'  => $members,
			);

			if ( $shared ) {
				$group['labs'] = array_values( $shared );
				$conflicts[]   = $group;

				foreach ( $members as $member ) {
					if ( $member['legacy'] ) {
						$singles[] = $member;
					}
				}
			} else {
				$merge[] = $group;
			}
		}

		return array(
			'merge'     => $merge,
			'conflicts' => $conflicts,
			'singles'   => $singles,
			'legacy'    => $legacy,
		);
	}

	/**
	 * Runs the migration merge_preview() describes (worked out again here,
	 * never from the browser). Nothing is deleted: merged packages are only
	 * marked merged_into, and bookings are not touched. Safe to run again.
	 *
	 * @return array { merged_groups, merged_packages, converted, conflicts }
	 */
	public static function merge_apply() {
		global $wpdb;

		$plan   = self::merge_preview();
		$now    = current_time( 'mysql' );
		$result = array(
			'merged_groups'   => 0,
			'merged_packages' => 0,
			'converted'       => 0,
			'conflicts'       => count( $plan['conflicts'] ),
		);

		foreach ( $plan['merge'] as $group ) {
			$offers = array();
			$active = false;

			foreach ( $group['members'] as $member ) {
				$active = $active || $member['active'];

				foreach ( $member['offers'] as $offer ) {
					$offers[ $offer['lab_id'] ] = array(
						'price'          => $offer['price'],
						'original_price' => $offer['original_price'],
						'home_sampling'  => $offer['home_sampling'] ? 1 : 0,
						// A switched-off old package stays off at its lab.
						'active'         => $offer['active'] && ( ! $member['legacy'] || $member['active'] ) ? 1 : 0,
					);
				}
			}

			self::set_offers( $group['keep_id'], $offers );
			$wpdb->update( self::table_name(), array( 'legacy_lab' => 0, 'active' => $active ? 1 : 0, 'updated_at' => $now ), array( 'id' => (int) $group['keep_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			foreach ( $group['members'] as $member ) {
				if ( $member['id'] !== $group['keep_id'] ) {
					$wpdb->update( self::table_name(), array( 'merged_into' => (int) $group['keep_id'], 'updated_at' => $now ), array( 'id' => (int) $member['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					++$result['merged_packages'];
				}
			}

			++$result['merged_groups'];
		}

		foreach ( $plan['singles'] as $package ) {
			$offers = array();

			foreach ( $package['offers'] as $offer ) {
				$offers[ $offer['lab_id'] ] = $offer;
			}

			self::set_offers( $package['id'], $offers );
			$wpdb->update( self::table_name(), array( 'legacy_lab' => 0, 'updated_at' => $now ), array( 'id' => (int) $package['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			++$result['converted'];
		}

		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Internals
	 * ------------------------------------------------------------------- */

	/**
	 * package_id => test_id[] for the given packages.
	 *
	 * @param int[] $package_ids Package IDs.
	 * @return array
	 */
	private static function test_ids_by_package( array $package_ids ) {
		global $wpdb;

		$package_ids = array_values( array_filter( array_map( 'intval', $package_ids ) ) );

		if ( empty( $package_ids ) ) {
			return array();
		}

		$rows = $wpdb->get_results( 'SELECT package_id, test_id FROM ' . self::items_table_name() . ' WHERE package_id IN (' . implode( ',', $package_ids ) . ') ORDER BY test_id ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['package_id'] ][] = (int) $row['test_id'];
		}

		return $out;
	}

	/**
	 * package_id => offer rows for the given packages.
	 *
	 * @param int[] $package_ids Package IDs.
	 * @return array
	 */
	private static function offer_rows_by_package( array $package_ids ) {
		global $wpdb;

		$package_ids = array_values( array_filter( array_map( 'intval', $package_ids ) ) );

		if ( empty( $package_ids ) ) {
			return array();
		}

		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::offers_table_name() . ' WHERE package_id IN (' . implode( ',', $package_ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['package_id'] ][] = $row;
		}

		return $out;
	}

	/**
	 * Casts one offering.
	 *
	 * @param array $row    Raw offer row (or the old package columns).
	 * @param bool  $legacy Read from a not-yet-migrated package row.
	 * @return array
	 */
	private static function decode_offer( array $row, $legacy = false ) {
		$price    = (float) $row['price'];
		$original = (float) $row['original_price'];

		return array(
			'id'               => $legacy ? 0 : (int) $row['id'],
			'package_id'       => $legacy ? (int) $row['id'] : (int) $row['package_id'],
			'lab_id'           => (int) $row['lab_id'],
			'price'            => $price,
			'original_price'   => $original > $price ? $original : 0.0,
			'discount_percent' => $original > $price && $original > 0 ? (int) floor( ( $original - $price ) / $original * 100 ) : 0,
			'home_sampling'    => ! empty( $row['home_sampling'] ),
			// An old package's on/off switch was the package's own.
			'active'           => $legacy ? true : ! empty( $row['active'] ),
			'legacy'           => (bool) $legacy,
		);
	}

	/**
	 * Casts a raw package row.
	 *
	 * @param array $row        Raw row.
	 * @param int[] $test_ids   The package's tests.
	 * @param array $offer_rows Its rows in the offers table.
	 * @return array
	 */
	private static function decode( array $row, array $test_ids, array $offer_rows ) {
		$legacy = ! isset( $row['legacy_lab'] ) || ! empty( $row['legacy_lab'] );
		$offers = array();

		if ( $legacy ) {
			if ( (int) $row['lab_id'] > 0 ) {
				$offers[] = self::decode_offer( $row, true );
			}
		} else {
			foreach ( $offer_rows as $offer_row ) {
				$offers[] = self::decode_offer( $offer_row );
			}

			usort(
				$offers,
				function ( $a, $b ) {
					return $a['price'] === $b['price'] ? $a['lab_id'] - $b['lab_id'] : ( $a['price'] < $b['price'] ? -1 : 1 );
				}
			);
		}

		return array(
			'id'          => (int) $row['id'],
			'name'        => (string) $row['name'],
			'slug'        => (string) $row['slug'],
			'description' => (string) $row['description'],
			'category'    => isset( $row['category'] ) ? (string) $row['category'] : '',
			'active'      => ! empty( $row['active'] ),
			'is_demo'     => ! empty( $row['is_demo'] ),
			'merged_into' => isset( $row['merged_into'] ) ? (int) $row['merged_into'] : 0,
			'legacy'      => $legacy,
			'test_ids'    => $test_ids,
			'offers'      => $offers,
		);
	}
}

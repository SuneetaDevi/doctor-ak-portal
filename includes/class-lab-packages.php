<?php
/**
 * Health packages: several tests from one lab at one price.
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
 * A package belongs to one lab (each lab prices its own bundles), holds
 * tests from the shared catalog (dak_lab_package_items) and has its own
 * price, original price (struck through when higher), home-sampling flag
 * and on/off switch. Booking a package books its tests at the package
 * price.
 */
class Lab_Packages {

	const TABLE       = 'dak_lab_packages';
	const ITEMS_TABLE = 'dak_lab_package_items';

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
	 * Validates and sanitizes the Add/Edit Package form.
	 *
	 * @param array $posted Raw request array.
	 * @return array|\WP_Error { fields, test_ids }
	 */
	public static function sanitize_from_request( array $posted ) {
		$name   = isset( $posted['name'] ) ? sanitize_text_field( wp_unslash( $posted['name'] ) ) : '';
		$lab_id = isset( $posted['lab_id'] ) ? absint( $posted['lab_id'] ) : 0;
		$price  = Labs::money_value( isset( $posted['price'] ) ? $posted['price'] : '' );

		if ( '' === $name ) {
			return new \WP_Error( 'doctor_ak_lab_package_name', __( 'Please enter the package name.', 'doctor-ak-portal' ) );
		}

		if ( ! $lab_id || ! Labs::find( $lab_id ) ) {
			return new \WP_Error( 'doctor_ak_lab_package_lab', __( 'Please choose the lab offering this package.', 'doctor-ak-portal' ) );
		}

		if ( $price <= 0 ) {
			return new \WP_Error( 'doctor_ak_lab_package_price', __( 'Please enter the package price.', 'doctor-ak-portal' ) );
		}

		$test_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( isset( $posted['test_ids'] ) ? wp_unslash( $posted['test_ids'] ) : array() ) ) ) ) );
		$test_ids = array_keys( Lab_Tests::find_many( $test_ids ) );

		if ( count( $test_ids ) < 2 ) {
			return new \WP_Error( 'doctor_ak_lab_package_tests', __( 'A package needs at least two tests.', 'doctor-ak-portal' ) );
		}

		$original = Labs::money_value( isset( $posted['original_price'] ) ? $posted['original_price'] : '' );

		return array(
			'fields'   => array(
				'lab_id'         => $lab_id,
				'name'           => mb_substr( $name, 0, 191 ),
				'description'    => isset( $posted['description'] ) ? sanitize_textarea_field( wp_unslash( $posted['description'] ) ) : '',
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0,
				'home_sampling'  => empty( $posted['home_sampling'] ) ? 0 : 1,
				'active'         => empty( $posted['active'] ) ? 0 : 1,
			),
			'test_ids' => $test_ids,
		);
	}

	/**
	 * Adds or updates a package and its tests.
	 *
	 * @param int   $id       Package ID, or 0 to add.
	 * @param array $fields   Sanitized fields.
	 * @param int[] $test_ids Test IDs.
	 * @return int Package ID.
	 */
	public static function save( $id, array $fields, array $test_ids ) {
		global $wpdb;

		$now = current_time( 'mysql' );

		if ( $id > 0 && self::find( $id ) ) {
			$wpdb->update( self::table_name(), array_merge( $fields, array( 'updated_at' => $now ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$fields['slug'] = isset( $fields['slug'] ) ? $fields['slug'] : self::unique_slug( $fields['name'] );
			$wpdb->insert( self::table_name(), array_merge( $fields, array( 'created_at' => $now, 'updated_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}

		$wpdb->delete( self::items_table_name(), array( 'package_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $test_ids as $test_id ) {
			$wpdb->insert( self::items_table_name(), array( 'package_id' => (int) $id, 'test_id' => (int) $test_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return (int) $id;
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
	 * Deletes a package and its test list (bookings keep the package's name
	 * and price they were made with).
	 *
	 * @param int $id Package ID.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;

		$wpdb->delete( self::items_table_name(), array( 'package_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table_name(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * One package with its test IDs.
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

		$items = self::test_ids_by_package( array( (int) $row['id'] ) );

		return self::decode( $row, isset( $items[ (int) $row['id'] ] ) ? $items[ (int) $row['id'] ] : array() );
	}

	/**
	 * Every package (optionally one lab's, or active ones of active labs only).
	 *
	 * @param array $args { lab_id?: int, active_only?: bool }.
	 * @return array
	 */
	public static function all( array $args = array() ) {
		global $wpdb;

		$where = array( '1=1' );

		if ( ! empty( $args['lab_id'] ) ) {
			$where[] = $wpdb->prepare( 'p.lab_id = %d', (int) $args['lab_id'] );
		}

		if ( ! empty( $args['active_only'] ) ) {
			$where[] = 'p.active = 1 AND l.active = 1';
		}

		$rows  = $wpdb->get_results( 'SELECT p.* FROM ' . self::table_name() . ' p INNER JOIN ' . Labs::table_name() . ' l ON l.id = p.lab_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY p.price ASC, p.name ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$items = self::test_ids_by_package( wp_list_pluck( (array) $rows, 'id' ) );
		$out   = array();

		foreach ( (array) $rows as $row ) {
			$out[] = self::decode( $row, isset( $items[ (int) $row['id'] ] ) ? $items[ (int) $row['id'] ] : array() );
		}

		return $out;
	}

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

		$rows = $wpdb->get_results( 'SELECT package_id, test_id FROM ' . self::items_table_name() . ' WHERE package_id IN (' . implode( ',', $package_ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['package_id'] ][] = (int) $row['test_id'];
		}

		return $out;
	}

	/**
	 * Casts a raw row.
	 *
	 * @param array $row      Raw row.
	 * @param int[] $test_ids The package's tests.
	 * @return array
	 */
	private static function decode( array $row, array $test_ids ) {
		$price    = (float) $row['price'];
		$original = (float) $row['original_price'];

		return array(
			'id'               => (int) $row['id'],
			'lab_id'           => (int) $row['lab_id'],
			'name'             => (string) $row['name'],
			'slug'             => (string) $row['slug'],
			'description'      => (string) $row['description'],
			'price'            => $price,
			'original_price'   => $original > $price ? $original : 0.0,
			'discount_percent' => $original > $price && $original > 0 ? (int) floor( ( $original - $price ) / $original * 100 ) : 0,
			'home_sampling'    => ! empty( $row['home_sampling'] ),
			'active'           => ! empty( $row['active'] ),
			'is_demo'          => ! empty( $row['is_demo'] ),
			'test_ids'         => $test_ids,
		);
	}
}

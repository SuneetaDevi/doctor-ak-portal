<?php
/**
 * The catalog of lab tests doctors can suggest and partner labs can price.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Tests
 *
 * One row per test (e.g. "Complete Blood Count (CBC)"), shared by every
 * partner lab — each lab sets its own price for the tests it offers (see
 * Labs::set_prices()). A test is never deleted once it might be on an order
 * (orders snapshot its name anyway); it's switched off instead.
 *
 * `keywords` holds the test's other names ("Also known as": CBC, Blood CP,
 * blood count…) — the public search matches them as well as the name.
 * `category` is a Lab_Test_Categories slug, `test_type` pathology or
 * radiology, and `slug` the test's public URL (/lab-tests/test/{slug}/).
 */
class Lab_Tests {

	/**
	 * Base table name (without the WordPress table prefix).
	 *
	 * @var string
	 */
	const TABLE = 'dak_lab_tests';

	/**
	 * Returns the fully prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Sample types, slug => label.
	 *
	 * @return array
	 */
	public static function sample_types() {
		return array(
			'blood'   => __( 'Blood', 'doctor-ak-portal' ),
			'urine'   => __( 'Urine', 'doctor-ak-portal' ),
			'stool'   => __( 'Stool', 'doctor-ak-portal' ),
			'swab'    => __( 'Swab', 'doctor-ak-portal' ),
			'imaging' => __( 'Imaging (no sample)', 'doctor-ak-portal' ),
			'other'   => __( 'Other', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Test types, slug => label.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'pathology' => __( 'Pathology', 'doctor-ak-portal' ),
			'radiology' => __( 'Radiology', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Validates and sanitizes the Add/Edit Test form.
	 *
	 * @param array $posted Raw request array.
	 * @return array|\WP_Error
	 */
	public static function sanitize_from_request( array $posted ) {
		$name = isset( $posted['name'] ) ? sanitize_text_field( wp_unslash( $posted['name'] ) ) : '';

		if ( '' === $name ) {
			return new \WP_Error( 'doctor_ak_lab_test_name_required', __( 'Please enter the test name.', 'doctor-ak-portal' ) );
		}

		$sample_type = isset( $posted['sample_type'] ) ? sanitize_key( wp_unslash( $posted['sample_type'] ) ) : 'blood';
		$type        = isset( $posted['test_type'] ) ? sanitize_key( wp_unslash( $posted['test_type'] ) ) : 'pathology';
		$category    = isset( $posted['category'] ) ? sanitize_key( wp_unslash( $posted['category'] ) ) : '';

		return array(
			'name'        => mb_substr( $name, 0, 191 ),
			'category'    => array_key_exists( $category, Lab_Test_Categories::all() ) ? $category : '',
			'test_type'   => array_key_exists( $type, self::types() ) ? $type : 'pathology',
			'sample_type' => array_key_exists( $sample_type, self::sample_types() ) ? $sample_type : 'other',
			'preparation' => isset( $posted['preparation'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['preparation'] ) ), 0, 255 ) : '',
			'report_time' => isset( $posted['report_time'] ) ? mb_substr( sanitize_text_field( wp_unslash( $posted['report_time'] ) ), 0, 100 ) : '',
			'keywords'    => isset( $posted['keywords'] ) ? mb_substr( implode( ', ', Labs::split_list( wp_unslash( $posted['keywords'] ) ) ), 0, 255 ) : '',
			'description' => isset( $posted['description'] ) ? sanitize_textarea_field( wp_unslash( $posted['description'] ) ) : '',
			'active'      => empty( $posted['active'] ) ? 0 : 1,
		);
	}

	/**
	 * Adds a test.
	 *
	 * @param array $fields Sanitized fields.
	 * @return int|\WP_Error New test ID.
	 */
	public static function create( array $fields ) {
		global $wpdb;

		if ( self::name_taken( $fields['name'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_test_duplicate', __( 'A test with this name already exists.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		if ( empty( $fields['slug'] ) ) {
			$fields['slug'] = self::unique_slug( $fields['name'] );
		}

		$wpdb->insert( self::table_name(), array_merge( $fields, array( 'created_at' => $now, 'updated_at' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates a test. Its slug (URL) is kept unless one is passed.
	 *
	 * @param int   $id     Test ID.
	 * @param array $fields Sanitized fields.
	 * @return true|\WP_Error
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;

		if ( self::name_taken( $fields['name'], $id ) ) {
			return new \WP_Error( 'doctor_ak_lab_test_duplicate', __( 'A test with this name already exists.', 'doctor-ak-portal' ) );
		}

		$wpdb->update( self::table_name(), array_merge( $fields, array( 'updated_at' => current_time( 'mysql' ) ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Fills a test's empty details from an import (category, sample type,
	 * report time, preparation, description, aliases) — never overwrites
	 * what's already there, so curated catalog text stays.
	 *
	 * @param int   $id     Test ID.
	 * @param array $fields Any of category, sample_type, report_time, preparation, description, keywords.
	 * @return bool Whether anything changed.
	 */
	public static function fill_blanks( $id, array $fields ) {
		global $wpdb;

		$test = self::find( $id );

		if ( ! $test ) {
			return false;
		}

		$raw    = $wpdb->get_row( $wpdb->prepare( 'SELECT category, sample_type, report_time, preparation, description, keywords FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$update = array();

		foreach ( array( 'category', 'sample_type', 'report_time', 'preparation', 'description', 'keywords' ) as $key ) {
			$value = isset( $fields[ $key ] ) ? trim( (string) $fields[ $key ] ) : '';

			// "other" is the sample type's own default, so it counts as blank.
			$blank = '' === trim( (string) $raw[ $key ] ) || ( 'sample_type' === $key && 'other' === $raw[ $key ] );

			if ( '' !== $value && $blank ) {
				$update[ $key ] = $value;
			}
		}

		if ( ! $update ) {
			return false;
		}

		$update['updated_at'] = current_time( 'mysql' );
		$wpdb->update( self::table_name(), $update, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Whether another test already has this name (case-insensitive).
	 *
	 * @param string $name       Name.
	 * @param int    $exclude_id Test being edited.
	 * @return bool
	 */
	private static function name_taken( $name, $exclude_id = 0 ) {
		global $wpdb;

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE LOWER(name) = LOWER(%s) AND id <> %d LIMIT 1', $name, (int) $exclude_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		);
	}

	/**
	 * A URL slug for a test name, unique among tests.
	 *
	 * @param string $name       Test name.
	 * @param int    $exclude_id Test that may keep it.
	 * @return string
	 */
	public static function unique_slug( $name, $exclude_id = 0 ) {
		global $wpdb;

		$base = sanitize_title( $name );
		$base = '' !== $base ? $base : 'test';
		$slug = $base;
		$n    = 2;

		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table_name() . ' WHERE slug = %s AND id <> %d LIMIT 1', $slug, (int) $exclude_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$slug = $base . '-' . $n++;
		}

		return $slug;
	}

	/**
	 * Gives every test without a slug one (tests made before slugs existed).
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
	 * One test.
	 *
	 * @param int $id Test ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * One test by its URL slug.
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
	 * Every test, alphabetical.
	 *
	 * @param bool $active_only Only switched-on tests.
	 * @return array
	 */
	public static function all( $active_only = false ) {
		global $wpdb;

		$where = $active_only ? ' WHERE active = 1' : '';
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . $where . ' ORDER BY name ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Several tests by ID, keyed by ID.
	 *
	 * @param int[] $ids Test IDs.
	 * @return array
	 */
	public static function find_many( array $ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

		if ( empty( $ids ) ) {
			return array();
		}

		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . ' WHERE id IN (' . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$test               = self::decode( $row );
			$out[ $test['id'] ] = $test;
		}

		return $out;
	}

	/**
	 * A test's other names as a list.
	 *
	 * @param array $test Decoded test.
	 * @return string[]
	 */
	public static function aliases( array $test ) {
		return Labs::split_list( $test['keywords'] );
	}

	/**
	 * Casts a raw row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$samples    = self::sample_types();
		$types      = self::types();
		$categories = Lab_Test_Categories::all();
		$category   = isset( $row['category'] ) ? (string) $row['category'] : '';
		$type       = isset( $row['test_type'] ) && '' !== $row['test_type'] ? (string) $row['test_type'] : 'pathology';

		return array(
			'id'                => (int) $row['id'],
			'name'              => (string) $row['name'],
			'slug'              => isset( $row['slug'] ) ? (string) $row['slug'] : '',
			'category'          => $category,
			'category_label'    => isset( $categories[ $category ] ) ? $categories[ $category ] : '',
			'test_type'         => $type,
			'test_type_label'   => isset( $types[ $type ] ) ? $types[ $type ] : '',
			'sample_type'       => (string) $row['sample_type'],
			'sample_type_label' => isset( $samples[ $row['sample_type'] ] ) ? $samples[ $row['sample_type'] ] : '',
			'preparation'       => (string) $row['preparation'],
			'report_time'       => (string) $row['report_time'],
			'keywords'          => (string) $row['keywords'],
			'description'       => isset( $row['description'] ) ? (string) $row['description'] : '',
			'active'            => ! empty( $row['active'] ),
			'is_demo'           => ! empty( $row['is_demo'] ),
		);
	}
}

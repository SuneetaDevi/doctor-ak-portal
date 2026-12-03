<?php
/**
 * CSV import/export of lab test prices.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Price_Csv
 *
 * Labs send price lists with 1,000+ tests, so prices go in and out as CSV:
 *
 *   lab_slug,test_slug,test_name,category,aliases,price,original_price,home_sampling,active
 *
 * - lab_slug: an existing lab (Dashboard → Lab Tests → Partner labs shows it).
 * - test_slug: an existing test; or leave it empty / unknown and give
 *   test_name to add the test to the catalog (category and aliases are
 *   then used for the new test; they're ignored for existing tests).
 * - price: required, > 0. original_price: optional, struck through when higher.
 * - home_sampling, active: yes/no, 1/0, true/false — default yes.
 *
 * Importing is two steps: parse() validates every row and builds a plan
 * (what will be added, changed, left alone, and the rows with problems,
 * by line number), kept for 30 minutes; apply() then carries it out. A
 * row is only ever added or updated — nothing missing from the file is
 * deleted.
 */
class Lab_Price_Csv {

	/**
	 * Columns, in export order.
	 */
	const COLUMNS = array( 'lab_slug', 'test_slug', 'test_name', 'category', 'aliases', 'price', 'original_price', 'home_sampling', 'active' );

	/**
	 * Largest file accepted (bytes).
	 */
	const MAX_BYTES = 3145728;

	/**
	 * Sends every price row as a CSV download and stops.
	 *
	 * @return void
	 */
	public static function export() {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'SELECT l.slug AS lab_slug, t.slug AS test_slug, t.name AS test_name, t.category, t.keywords AS aliases, p.price, p.original_price, p.home_sampling, p.active
			FROM ' . Labs::prices_table_name() . ' p
			INNER JOIN ' . Labs::table_name() . ' l ON l.id = p.lab_id
			INNER JOIN ' . Lab_Tests::table_name() . ' t ON t.id = p.test_id
			ORDER BY l.name ASC, t.name ASC', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
			ARRAY_A
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="lab-test-prices-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads Urdu/accents.
		fputcsv( $out, self::COLUMNS );

		foreach ( (array) $rows as $row ) {
			fputcsv(
				$out,
				array(
					$row['lab_slug'],
					$row['test_slug'],
					self::safe_cell( $row['test_name'] ),
					$row['category'],
					self::safe_cell( $row['aliases'] ),
					(float) $row['price'],
					(float) $row['original_price'] > 0 ? (float) $row['original_price'] : '',
					$row['home_sampling'] ? 'yes' : 'no',
					$row['active'] ? 'yes' : 'no',
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * A text cell made safe for spreadsheets (a leading = + - @ would run
	 * as a formula in Excel).
	 *
	 * @param string $value Cell text.
	 * @return string
	 */
	private static function safe_cell( $value ) {
		$value = (string) $value;

		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ? "'" . $value : $value;
	}

	/**
	 * Reads and validates an uploaded CSV into an import plan.
	 *
	 * @param array $file A $_FILES entry.
	 * @return array|\WP_Error Plan: { rows: [ { line, lab_id, lab_name, test_id, test_name, new_test, category, aliases, price, original_price, home_sampling, active, change } ], errors: [ { line, message } ], counts: { new_tests, added, updated, unchanged, errors } }
	 */
	public static function parse( array $file ) {
		if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== ( isset( $file['error'] ) ? $file['error'] : UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_missing', __( 'Please choose a CSV file to import.', 'doctor-ak-portal' ) );
		}

		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return new \WP_Error( 'doctor_ak_lab_csv_size', __( 'That file is too large (3 MB at most). Split it into smaller files.', 'doctor-ak-portal' ) );
		}

		if ( ! preg_match( '/\.csv$/i', (string) $file['name'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_type', __( 'Please upload a .csv file (in Excel: File → Save As → CSV UTF-8).', 'doctor-ak-portal' ) );
		}

		return self::parse_text( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded temp file.
	}

	/**
	 * Validates CSV text into an import plan (see parse()).
	 *
	 * @param string $text CSV text.
	 * @return array|\WP_Error
	 */
	public static function parse_text( $text ) {
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		$first = isset( $lines[0] ) ? $lines[0] : '';
		$delim = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';

		$records = array();

		foreach ( $lines as $i => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}

			$records[ $i + 1 ] = str_getcsv( $line, $delim, '"', '\\' );
		}

		if ( empty( $records ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_empty', __( 'That file is empty.', 'doctor-ak-portal' ) );
		}

		// Not array_shift(): it renumbers the keys, which are the file's line numbers.
		$header_line = array_key_first( $records );
		$header      = array_map(
			function ( $cell ) {
				return sanitize_key( str_replace( ' ', '_', trim( (string) $cell ) ) );
			},
			$records[ $header_line ]
		);
		unset( $records[ $header_line ] );

		foreach ( array( 'lab_slug', 'price' ) as $required ) {
			if ( ! in_array( $required, $header, true ) ) {
				/* translators: %s: column name. */
				return new \WP_Error( 'doctor_ak_lab_csv_header', sprintf( __( 'The first row must be the column names, including "%s". Export the current prices to get a template.', 'doctor-ak-portal' ), $required ) );
			}
		}

		unset( $header_line );

		$labs = array();

		foreach ( Labs::all() as $lab ) {
			$labs[ $lab['slug'] ] = $lab;
		}

		$tests_by_slug = array();
		$tests_by_name = array();

		foreach ( Lab_Tests::all() as $test ) {
			$tests_by_slug[ $test['slug'] ]                  = $test;
			$tests_by_name[ mb_strtolower( $test['name'] ) ] = $test;
		}

		$categories = Lab_Test_Categories::all();
		$existing   = array();
		$plan       = array(
			'rows'   => array(),
			'errors' => array(),
			'counts' => array( 'new_tests' => 0, 'added' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => 0 ),
		);
		$new_names  = array();
		$seen       = array();

		foreach ( $records as $line => $cells ) {
			$row = array();

			foreach ( $header as $index => $column ) {
				$row[ $column ] = isset( $cells[ $index ] ) ? trim( (string) $cells[ $index ] ) : '';
			}

			$fail = function ( $message ) use ( &$plan, $line ) {
				$plan['errors'][] = array( 'line' => $line, 'message' => $message );
				++$plan['counts']['errors'];
			};

			$lab_slug = sanitize_title( isset( $row['lab_slug'] ) ? $row['lab_slug'] : '' );

			if ( ! isset( $labs[ $lab_slug ] ) ) {
				/* translators: %s: lab slug from the file. */
				$fail( sprintf( __( 'Unknown lab "%s". Use the lab’s slug shown in Partner labs.', 'doctor-ak-portal' ), $lab_slug ) );
				continue;
			}

			$lab        = $labs[ $lab_slug ];
			$test_slug  = sanitize_title( isset( $row['test_slug'] ) ? $row['test_slug'] : '' );
			$test_name  = sanitize_text_field( isset( $row['test_name'] ) ? ltrim( $row['test_name'], "'" ) : '' );
			$test       = '' !== $test_slug && isset( $tests_by_slug[ $test_slug ] ) ? $tests_by_slug[ $test_slug ] : null;
			$test       = $test ? $test : ( '' !== $test_name && isset( $tests_by_name[ mb_strtolower( $test_name ) ] ) ? $tests_by_name[ mb_strtolower( $test_name ) ] : null );

			if ( ! $test && '' === $test_name ) {
				/* translators: %s: test slug from the file. */
				$fail( '' !== $test_slug ? sprintf( __( 'Unknown test "%s". Add a test_name to create it.', 'doctor-ak-portal' ), $test_slug ) : __( 'Each row needs a test_slug or a test_name.', 'doctor-ak-portal' ) );
				continue;
			}

			$price = Labs::money_value( isset( $row['price'] ) ? $row['price'] : '' );

			if ( $price <= 0 ) {
				$fail( __( 'The price must be a number above 0.', 'doctor-ak-portal' ) );
				continue;
			}

			$original = Labs::money_value( isset( $row['original_price'] ) ? $row['original_price'] : '' );
			$key      = $lab['id'] . ':' . ( $test ? 't' . $test['id'] : 'n' . mb_strtolower( $test_name ) );

			if ( isset( $seen[ $key ] ) ) {
				/* translators: %d: earlier line number. */
				$fail( sprintf( __( 'Same lab and test as line %d — only the first is used.', 'doctor-ak-portal' ), $seen[ $key ] ) );
				continue;
			}

			$seen[ $key ] = $line;

			$entry = array(
				'line'           => $line,
				'lab_id'         => $lab['id'],
				'lab_name'       => $lab['name'],
				'test_id'        => $test ? $test['id'] : 0,
				'test_name'      => $test ? $test['name'] : mb_substr( $test_name, 0, 191 ),
				'new_test'       => ! $test,
				'category'       => isset( $row['category'] ) && isset( $categories[ sanitize_title( $row['category'] ) ] ) ? sanitize_title( $row['category'] ) : '',
				'aliases'        => isset( $row['aliases'] ) ? implode( ', ', Labs::split_list( ltrim( $row['aliases'], "'" ) ) ) : '',
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0.0,
				'home_sampling'  => self::truthy( isset( $row['home_sampling'] ) ? $row['home_sampling'] : '' ),
				'active'         => self::truthy( isset( $row['active'] ) ? $row['active'] : '' ),
				'change'         => 'added',
			);

			if ( $test ) {
				if ( ! isset( $existing[ $lab['id'] ] ) ) {
					$existing[ $lab['id'] ] = Labs::price_rows_for_lab( $lab['id'] );
				}

				$current = isset( $existing[ $lab['id'] ][ $test['id'] ] ) ? $existing[ $lab['id'] ][ $test['id'] ] : null;

				if ( $current ) {
					$same = abs( $current['price'] - $entry['price'] ) < 0.005
						&& abs( $current['original_price'] - $entry['original_price'] ) < 0.005
						&& $current['home_sampling'] === $entry['home_sampling']
						&& $current['active'] === $entry['active'];

					$entry['change'] = $same ? 'unchanged' : 'updated';
				}
			} elseif ( ! isset( $new_names[ mb_strtolower( $test_name ) ] ) ) {
				$new_names[ mb_strtolower( $test_name ) ] = true;
				++$plan['counts']['new_tests'];
			}

			++$plan['counts'][ $entry['change'] ];
			$plan['rows'][] = $entry;
		}

		return $plan;
	}

	/**
	 * yes/no, 1/0, true/false, y/n → bool; empty means yes.
	 *
	 * @param string $value Cell.
	 * @return bool
	 */
	private static function truthy( $value ) {
		$value = strtolower( trim( (string) $value ) );

		return '' === $value || in_array( $value, array( '1', 'yes', 'y', 'true', 'on', 'active' ), true );
	}

	/**
	 * Keeps a plan for the confirm step (30 minutes, per user).
	 *
	 * @param array $plan Plan from parse().
	 * @return string Key for apply().
	 */
	public static function store( array $plan ) {
		$key = wp_generate_password( 12, false );

		set_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . $key, $plan, 30 * MINUTE_IN_SECONDS );

		return $key;
	}

	/**
	 * A stored plan, or null.
	 *
	 * @param string $key Key from store().
	 * @return array|null
	 */
	public static function stored( $key ) {
		$plan = get_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . sanitize_key( $key ) );

		return is_array( $plan ) ? $plan : null;
	}

	/**
	 * Carries out a stored plan: adds new tests, then adds/updates prices.
	 *
	 * @param string $key Key from store().
	 * @return array|\WP_Error Counts { new_tests, added, updated, unchanged }.
	 */
	public static function apply( $key ) {
		$plan = self::stored( $key );

		if ( ! $plan ) {
			return new \WP_Error( 'doctor_ak_lab_csv_expired', __( 'That import has expired. Please upload the file again.', 'doctor-ak-portal' ) );
		}

		$created = array();
		$counts  = array( 'new_tests' => 0, 'added' => 0, 'updated' => 0, 'unchanged' => 0 );

		foreach ( $plan['rows'] as $row ) {
			$test_id = (int) $row['test_id'];

			if ( $row['new_test'] ) {
				$name_key = mb_strtolower( $row['test_name'] );

				if ( ! isset( $created[ $name_key ] ) ) {
					$new_id = Lab_Tests::create(
						array(
							'name'        => $row['test_name'],
							'category'    => $row['category'],
							'test_type'   => 'imaging' === $row['category'] ? 'radiology' : 'pathology',
							'sample_type' => 'imaging' === $row['category'] ? 'imaging' : 'blood',
							'preparation' => '',
							'report_time' => '',
							'keywords'    => $row['aliases'],
							'description' => '',
							'active'      => 1,
						)
					);

					// Already added meanwhile (e.g. a second import): reuse it.
					if ( is_wp_error( $new_id ) ) {
						foreach ( Lab_Tests::all() as $test ) {
							if ( mb_strtolower( $test['name'] ) === $name_key ) {
								$new_id = $test['id'];
								break;
							}
						}
					} else {
						++$counts['new_tests'];
					}

					$created[ $name_key ] = (int) $new_id;
				}

				$test_id = $created[ $name_key ];
			}

			if ( $test_id <= 0 ) {
				continue;
			}

			if ( 'unchanged' !== $row['change'] ) {
				Labs::upsert_price(
					$row['lab_id'],
					$test_id,
					array(
						'price'          => $row['price'],
						'original_price' => $row['original_price'],
						'home_sampling'  => $row['home_sampling'],
						'active'         => $row['active'],
					)
				);
			}

			++$counts[ $row['change'] ];
		}

		delete_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . sanitize_key( $key ) );

		return $counts;
	}
}

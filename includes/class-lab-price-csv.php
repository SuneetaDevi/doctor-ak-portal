<?php
/**
 * Import/export of lab test prices (CSV and Excel).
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
 * Labs send price lists with 1,000+ tests, in their own format. Importing is
 * three steps, and nothing changes until the last one:
 *
 *  1. Upload a .csv (UTF-8 with or without BOM, Excel's UTF-16 "Unicode
 *     text", or Windows-1252) or .xlsx file — optionally choosing the lab
 *     it's for, in which case the file needs no lab column at all.
 *  2. Map the file's columns to our fields ("Test Name" → Test name, "Rate"
 *     → Price, "MRP" → Original price …). The mapping is guessed from the
 *     headings and remembered per lab for the next file.
 *  3. Preview: what will be added / changed / left alone; categories and
 *     tests that don't exist yet (create them, or match a test to an
 *     existing one, or skip); and every row that will be skipped, with why
 *     and how to fix it — downloadable as a CSV.
 *
 * Our own export / template still imports unchanged:
 *
 *   lab_slug,test_slug,test_name,category,aliases,price,original_price,
 *   sample_type,report_time,preparation,description,home_sampling,active,
 *   type,package_name
 *
 * (older files without the last two columns import as before.)
 *
 * Package rows (type = package, or a package_name with no test name) set a
 * lab's price for an existing health package: package_name, the lab,
 * price, original_price, active (and home_sampling, if given). The
 * package itself — its name and tests — is made in Lab Tests → Packages;
 * a row naming an unknown package is skipped with a note. A package not
 * migrated yet gets its own lab as an offering first (Lab_Packages::
 * upsert_offer()).
 *
 * - The lab is matched by slug or name, ignoring case, spaces and punctuation.
 * - A test is matched by slug, name or one of its aliases; otherwise it's
 *   offered as a new test.
 * - price: required, > 0 ("Rs. 1,500/-" is fine). original_price: optional,
 *   struck through when higher.
 * - sample_type, report_time, preparation, description: used for new tests,
 *   and to fill an existing test's empty details (never overwriting).
 * - home_sampling, active: yes/no, 1/0, true/false — default yes.
 *
 * A price is only ever added or updated — nothing missing from the file is
 * deleted.
 */
class Lab_Price_Csv {

	/**
	 * Columns of the export and the template, in order.
	 */
	const COLUMNS = array( 'lab_slug', 'test_slug', 'test_name', 'category', 'aliases', 'price', 'original_price', 'sample_type', 'report_time', 'preparation', 'description', 'home_sampling', 'active', 'type', 'package_name' );

	/**
	 * Largest file accepted (bytes).
	 */
	const MAX_BYTES = 5242880;

	/**
	 * Option: remembered column mappings, lab ID => { normalized heading => field }.
	 */
	const MAPPINGS_OPTION = 'doctor_ak_lab_csv_mappings';

	/**
	 * Headings recognised for each field (normalized: lowercase letters and
	 * digits only), checked as exact matches first.
	 */
	const SYNONYMS = array(
		'lab'            => array( 'lab', 'labslug', 'labname', 'laboratory', 'laboratoryname', 'partnerlab' ),
		'test_slug'      => array( 'testslug', 'slug' ),
		'original_price' => array( 'originalprice', 'mrp', 'listprice', 'actualprice', 'regularprice', 'grossprice', 'fullprice', 'oldprice', 'wasprice', 'marketprice', 'retailprice' ),
		'price'          => array( 'price', 'rate', 'rates', 'charges', 'charge', 'amount', 'fee', 'fees', 'cost', 'ourprice', 'ourrate', 'saleprice', 'netprice', 'patientrate', 'discountedprice', 'offerprice', 'finalprice', 'rs', 'pkr' ),
		'test_name'      => array( 'testname', 'test', 'tests', 'name', 'investigation', 'investigations', 'particulars', 'particular', 'testdescription', 'service', 'servicename', 'procedure', 'examination', 'testtitle' ),
		'category'       => array( 'category', 'department', 'dept', 'section', 'group', 'speciality', 'specialty', 'testcategory', 'type' ),
		'aliases'        => array( 'aliases', 'alias', 'aka', 'alsoknownas', 'othernames', 'synonyms', 'keywords', 'shortname', 'abbreviation' ),
		'sample_type'    => array( 'sampletype', 'sample', 'specimen', 'specimentype' ),
		'report_time'    => array( 'reporttime', 'tat', 'turnaround', 'turnaroundtime', 'reportingtime', 'reportdelivery', 'deliverytime', 'reportingtat', 'reportdays' ),
		'preparation'    => array( 'preparation', 'prep', 'instructions', 'patientpreparation', 'fasting', 'pretestinstructions', 'patientinstructions', 'precautions' ),
		'description'    => array( 'description', 'details', 'about', 'whatitsfor', 'whatisitfor', 'purpose', 'info', 'information', 'usedfor', 'testfor', 'overview' ),
		'home_sampling'  => array( 'homesampling', 'homecollection', 'home', 'homesample', 'homeservice', 'homevisit' ),
		'active'         => array( 'active', 'status', 'available', 'enabled', 'isactive' ),
		// "type" itself stays a category heading unless its cells are test / package (guess_mapping()).
		'row_type'       => array( 'rowtype', 'itemtype', 'linetype', 'recordtype' ),
		'package_name'   => array( 'packagename', 'package', 'packagetitle', 'healthpackage', 'healthpackagename' ),
	);

	/**
	 * Cell values that mark a row type (the "type" column of our export).
	 */
	const ROW_TYPES = array( 'test', 'tests', 'package', 'packages' );

	/**
	 * Then partial matches, in this order ("List rate" is the original price
	 * before "rate" makes it the price).
	 */
	const CONTAINS = array(
		'original_price' => array( 'mrp', 'listprice', 'listrate', 'original', 'actual', 'gross', 'regular' ),
		'price'          => array( 'price', 'rate', 'charge', 'amount', 'fee', 'cost' ),
		'test_name'      => array( 'testname', 'investigation', 'particular', 'testdesc' ),
		'report_time'    => array( 'report', 'turnaround' ),
		'sample_type'    => array( 'sample', 'specimen' ),
		'home_sampling'  => array( 'home' ),
		'category'       => array( 'categor', 'department' ),
		'preparation'    => array( 'prepar', 'instruction', 'fasting' ),
		'lab'            => array( 'laboratory', 'labname' ),
	);

	/**
	 * Words left out when matching a lab by name.
	 */
	const LAB_NOISE = array( 'pvt', 'private', 'ltd', 'limited', 'the', 'laboratory', 'laboratories', 'lab', 'labs', 'clinical' );

	/**
	 * The fields a column can be mapped to, slug => label.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			''               => __( '— Don’t import —', 'doctor-ak-portal' ),
			'lab'            => __( 'Lab (name or slug)', 'doctor-ak-portal' ),
			'test_name'      => __( 'Test name', 'doctor-ak-portal' ),
			'test_slug'      => __( 'Test slug (our catalog)', 'doctor-ak-portal' ),
			'price'          => __( 'Price', 'doctor-ak-portal' ),
			'original_price' => __( 'Original price (MRP, shown struck through)', 'doctor-ak-portal' ),
			'category'       => __( 'Category', 'doctor-ak-portal' ),
			'aliases'        => __( 'Other names (aliases)', 'doctor-ak-portal' ),
			'sample_type'    => __( 'Sample type', 'doctor-ak-portal' ),
			'report_time'    => __( 'Report time', 'doctor-ak-portal' ),
			'preparation'    => __( 'Preparation', 'doctor-ak-portal' ),
			'description'    => __( 'Description / what it’s for', 'doctor-ak-portal' ),
			'home_sampling'  => __( 'Home sampling (yes/no)', 'doctor-ak-portal' ),
			'active'         => __( 'Active (yes/no)', 'doctor-ak-portal' ),
			'row_type'       => __( 'Row type (test / package)', 'doctor-ak-portal' ),
			'package_name'   => __( 'Health package name (package rows)', 'doctor-ak-portal' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Export and template
	 * ------------------------------------------------------------------- */

	/**
	 * Sends every price row (with its test's details) as a CSV and stops.
	 *
	 * @return void
	 */
	public static function export() {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'SELECT l.slug AS lab_slug, t.slug AS test_slug, t.name AS test_name, t.category, t.keywords AS aliases, p.price, p.original_price, t.sample_type, t.report_time, t.preparation, t.description, p.home_sampling, p.active
			FROM ' . Labs::prices_table_name() . ' p
			INNER JOIN ' . Labs::table_name() . ' l ON l.id = p.lab_id
			INNER JOIN ' . Lab_Tests::table_name() . ' t ON t.id = p.test_id
			ORDER BY l.name ASC, t.name ASC', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
			ARRAY_A
		);

		$out = self::csv_download( 'lab-test-prices-' . gmdate( 'Y-m-d' ) . '.csv' );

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
					$row['sample_type'],
					self::safe_cell( $row['report_time'] ),
					self::safe_cell( $row['preparation'] ),
					self::safe_cell( $row['description'] ),
					$row['home_sampling'] ? 'yes' : 'no',
					$row['active'] ? 'yes' : 'no',
					'test',
					'',
				)
			);
		}

		// Each lab's price for each health package.
		$labs = array_column( Labs::all(), null, 'id' );

		foreach ( Lab_Packages::all() as $package ) {
			foreach ( $package['offers'] as $offer ) {
				if ( ! isset( $labs[ $offer['lab_id'] ] ) ) {
					continue;
				}

				fputcsv( $out, self::package_line( $labs[ $offer['lab_id'] ]['slug'], $package['name'], $offer['price'], $offer['original_price'], $offer['home_sampling'], $offer['active'] ) );
			}
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * One package row in our column order.
	 *
	 * @param string $lab_slug Lab slug.
	 * @param string $name     Package name.
	 * @param float  $price    Price.
	 * @param float  $original Original price (0 for none).
	 * @param bool   $home     Home sampling.
	 * @param bool   $active   Active.
	 * @return array
	 */
	private static function package_line( $lab_slug, $name, $price, $original, $home, $active ) {
		return array( $lab_slug, '', '', '', '', (float) $price, (float) $original > 0 ? (float) $original : '', '', '', '', '', $home ? 'yes' : 'no', $active ? 'yes' : 'no', 'package', self::safe_cell( $name ) );
	}

	/**
	 * Sends a filled-in example file (every column, with notes) and stops.
	 *
	 * @return void
	 */
	public static function template() {
		$labs = Labs::all();
		$slug = $labs ? $labs[0]['slug'] : 'your-lab-slug';
		$out  = self::csv_download( 'lab-prices-template.csv' );

		fputcsv( $out, self::COLUMNS );
		fputcsv( $out, array( $slug, '', 'Complete Blood Count', 'Basic Health Profile', 'CBC, Blood CP', '1200', '1500', 'blood', 'Same day', 'No fasting needed', 'Checks red and white blood cells and platelets.', 'yes', 'yes', 'test', '' ) );
		fputcsv( $out, array( $slug, '', 'Lipid Profile', 'Heart / Lipid', 'Cholesterol test', '2500', '', 'blood', 'Next day', 'Fast for 10–12 hours', 'Measures cholesterol and triglycerides.', 'yes', 'yes', 'test', '' ) );
		fputcsv( $out, array( $slug, '', 'Chest X-ray', 'X-ray & Ultrasound', 'CXR', '1800', '', 'imaging', '2 hours', '', '', 'no', 'yes', 'test', '' ) );

		// A package row: this lab's price for a package already set up in
		// Lab Tests → Packages (its name must match).
		$packages = Lab_Packages::all();
		fputcsv( $out, self::package_line( $slug, $packages ? $packages[0]['name'] : 'Basic Health Profile', 4500, 6000, true, true ) );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Starts a CSV download: headers and a UTF-8 BOM (so Excel reads Urdu
	 * and accents). Returns the output stream.
	 *
	 * @param string $filename File name.
	 * @return resource
	 */
	private static function csv_download( $filename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		return $out;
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

	/* ---------------------------------------------------------------------
	 * Step 1: reading the file
	 * ------------------------------------------------------------------- */

	/**
	 * Reads an uploaded file and starts an import session.
	 *
	 * @param array $file   A $_FILES entry (.csv or .xlsx).
	 * @param int   $lab_id Lab every row is for (0 = from a lab column).
	 * @return string|\WP_Error Session key.
	 */
	public static function start( array $file, $lab_id = 0 ) {
		$table = self::read_upload( $file );

		if ( is_wp_error( $table ) ) {
			return $table;
		}

		$lab_id = $lab_id > 0 && Labs::find( $lab_id ) ? (int) $lab_id : 0;

		$session = array(
			'file'        => sanitize_file_name( isset( $file['name'] ) ? $file['name'] : 'prices' ),
			'lab_id'      => $lab_id,
			'headers'     => $table['headers'],
			'header_line' => $table['header_line'],
			'rows'        => $table['rows'],
			'mapping'     => self::guess_mapping( $table['headers'], $lab_id, $table['rows'] ),
			'plan'        => null,
		);

		$key = wp_generate_password( 12, false );
		self::save_session( $key, $session );

		return $key;
	}

	/**
	 * Reads a .csv or .xlsx upload into a table.
	 *
	 * @param array $file A $_FILES entry.
	 * @return array|\WP_Error { headers: string[], header_line: int, rows: line => cells }.
	 */
	public static function read_upload( array $file ) {
		if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== ( isset( $file['error'] ) ? $file['error'] : UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_missing', __( 'Please choose a CSV or Excel (.xlsx) file to import.', 'doctor-ak-portal' ) );
		}

		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return new \WP_Error( 'doctor_ak_lab_csv_size', __( 'That file is too large (5 MB at most). Split it into smaller files.', 'doctor-ak-portal' ) );
		}

		$name = (string) $file['name'];

		if ( preg_match( '/\.xlsx$/i', $name ) ) {
			$records = Xlsx_Reader::rows( $file['tmp_name'] );
		} elseif ( preg_match( '/\.(csv|txt)$/i', $name ) ) {
			$records = self::csv_records( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded temp file.
		} elseif ( preg_match( '/\.xls$/i', $name ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_type', __( 'Old Excel files (.xls) can’t be read. In Excel, use File → Save As → “Excel Workbook (.xlsx)” or “CSV UTF-8”, and upload that.', 'doctor-ak-portal' ) );
		} else {
			return new \WP_Error( 'doctor_ak_lab_csv_type', __( 'Please upload a .csv or .xlsx file.', 'doctor-ak-portal' ) );
		}

		if ( is_wp_error( $records ) ) {
			return $records;
		}

		// Drop empty rows (keeping line numbers).
		$records = array_filter(
			$records,
			function ( $cells ) {
				return '' !== trim( implode( '', array_map( 'strval', $cells ) ) );
			}
		);

		if ( empty( $records ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_empty', __( 'That file is empty.', 'doctor-ak-portal' ) );
		}

		$header_line = self::find_header_line( $records );
		$headers     = array_map(
			function ( $cell ) {
				return trim( preg_replace( '/\s+/u', ' ', (string) $cell ) );
			},
			$records[ $header_line ]
		);

		// Rows after the heading row only (a title above it is ignored).
		$rows = array();

		foreach ( $records as $line => $cells ) {
			if ( $line > $header_line ) {
				$rows[ $line ] = array_map( 'strval', $cells );
			}
		}

		if ( empty( $rows ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_empty', __( 'That file has a heading row but no prices under it.', 'doctor-ak-portal' ) );
		}

		return array(
			'headers'     => $headers,
			'header_line' => $header_line,
			'rows'        => $rows,
		);
	}

	/**
	 * Decodes CSV text in any of the encodings Excel saves, and splits it
	 * into records (quoted cells may hold commas and line breaks).
	 *
	 * @param string $text Raw file contents.
	 * @return array line => cells.
	 */
	public static function csv_records( $text ) {
		$text = (string) $text;

		if ( 0 === strpos( $text, "\xFF\xFE" ) ) {
			$text = mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16LE' );
		} elseif ( 0 === strpos( $text, "\xFE\xFF" ) ) {
			$text = mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16BE' );
		} else {
			$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );

			if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
				$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
			}
		}

		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// The separator: whichever of , ; tab appears most in the first lines
		// (a title line at the top may have none).
		$sample = implode( "\n", array_slice( explode( "\n", $text, 16 ), 0, 15 ) );
		$delim  = ',';

		foreach ( array( "\t", ';' ) as $candidate ) {
			if ( substr_count( $sample, $candidate ) > substr_count( $sample, $delim ) ) {
				$delim = $candidate;
			}
		}

		$stream = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $stream, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );

		$records = array();
		$line    = 1;

		while ( false !== ( $cells = fgetcsv( $stream, 0, $delim, '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$records[ $line ] = null === $cells[0] && 1 === count( $cells ) ? array( '' ) : $cells;

			// A record spanning several lines (a quoted line break) counts them all.
			$line += 1 + substr_count( implode( '', array_map( 'strval', $cells ) ), "\n" );
		}

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $records;
	}

	/**
	 * The heading row: among the first 15 rows, the one whose cells look
	 * most like headings we know (a title or blank rows above it are
	 * skipped); else the first row.
	 *
	 * @param array $records line => cells.
	 * @return int Line number.
	 */
	private static function find_header_line( array $records ) {
		$best       = (int) array_key_first( $records );
		$best_score = 0;

		foreach ( array_slice( $records, 0, 15, true ) as $line => $cells ) {
			$score = 0;

			foreach ( $cells as $cell ) {
				$score += '' !== self::guess_field( (string) $cell ) ? 1 : 0;
			}

			if ( $score > $best_score ) {
				$best       = (int) $line;
				$best_score = $score;
			}
		}

		return $best;
	}

	/* ---------------------------------------------------------------------
	 * Step 2: mapping columns
	 * ------------------------------------------------------------------- */

	/**
	 * Lowercase letters and digits only ("Test Name (Rs.)" → "testnamers").
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function norm( $text ) {
		return preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( (string) $text ) ) );
	}

	/**
	 * The field a heading most likely means, or ''.
	 *
	 * @param string $heading Column heading.
	 * @return string
	 */
	public static function guess_field( $heading ) {
		$key = self::norm( $heading );

		if ( '' === $key ) {
			return '';
		}

		// Our own column names.
		if ( 'labslug' === $key ) {
			return 'lab';
		}

		foreach ( self::SYNONYMS as $field => $names ) {
			if ( in_array( $key, $names, true ) ) {
				return $field;
			}
		}

		foreach ( self::CONTAINS as $field => $parts ) {
			foreach ( $parts as $part ) {
				if ( false !== strpos( $key, $part ) ) {
					return $field;
				}
			}
		}

		return '';
	}

	/**
	 * A column => field mapping for these headings: the one remembered for
	 * the lab where headings match, then guesses. Each field is used once.
	 *
	 * @param string[] $headers Headings.
	 * @param int      $lab_id  Lab (0 = none chosen).
	 * @param array    $rows    The file's rows (a "type" column holding test / package is the row type).
	 * @return array column index => field ('' = not imported).
	 */
	public static function guess_mapping( array $headers, $lab_id = 0, array $rows = array() ) {
		$saved   = self::saved_mapping( $lab_id );
		$mapping = array();
		$used    = array();

		foreach ( $headers as $index => $heading ) {
			$key = self::norm( $heading );

			if ( '' !== $key && isset( $saved[ $key ] ) && ( '' === $saved[ $key ] || ! isset( $used[ $saved[ $key ] ] ) ) ) {
				$mapping[ $index ] = $saved[ $key ];

				if ( '' !== $saved[ $key ] ) {
					$used[ $saved[ $key ] ] = true;
				}
			}
		}

		foreach ( $headers as $index => $heading ) {
			if ( isset( $mapping[ $index ] ) ) {
				continue;
			}

			$field = self::guess_field( $heading );

			$mapping[ $index ] = '' !== $field && ! isset( $used[ $field ] ) ? $field : '';

			if ( '' !== $mapping[ $index ] ) {
				$used[ $mapping[ $index ] ] = true;
			}
		}

		// A "Type" column whose cells are only test / package (our export) is
		// the row type, not a category.
		if ( ! isset( $used['row_type'] ) && $rows ) {
			foreach ( $headers as $index => $heading ) {
				if ( 'type' !== self::norm( $heading ) ) {
					continue;
				}

				$values = array();

				foreach ( $rows as $cells ) {
					$value = isset( $cells[ $index ] ) ? strtolower( trim( (string) $cells[ $index ] ) ) : '';

					if ( '' !== $value ) {
						$values[ $value ] = true;
					}
				}

				if ( $values && ! array_diff( array_keys( $values ), self::ROW_TYPES ) ) {
					if ( 'category' === $mapping[ $index ] ) {
						unset( $used['category'] );
					}

					$mapping[ $index ]  = 'row_type';
					$used['row_type'] = true;
					break;
				}
			}
		}

		// Many labs' lists call the test name "Description".
		if ( ! isset( $used['test_name'] ) && ! isset( $used['test_slug'] ) ) {
			foreach ( $mapping as $index => $field ) {
				if ( 'description' === $field ) {
					$mapping[ $index ] = 'test_name';
					break;
				}
			}
		}

		// A lab is chosen: a lab column isn't needed (and would be ignored).
		if ( $lab_id > 0 ) {
			foreach ( $mapping as $index => $field ) {
				if ( 'lab' === $field ) {
					$mapping[ $index ] = '';
				}
			}
		}

		ksort( $mapping );

		return $mapping;
	}

	/**
	 * The mapping remembered for a lab: normalized heading => field.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array
	 */
	private static function saved_mapping( $lab_id ) {
		$all = get_option( self::MAPPINGS_OPTION, array() );

		return $lab_id > 0 && is_array( $all ) && isset( $all[ $lab_id ] ) && is_array( $all[ $lab_id ] ) ? $all[ $lab_id ] : array();
	}

	/**
	 * Remembers a mapping for a lab (the 50 most recent labs are kept).
	 *
	 * @param int      $lab_id  Lab ID.
	 * @param string[] $headers Headings.
	 * @param array    $mapping column index => field.
	 * @return void
	 */
	private static function remember_mapping( $lab_id, array $headers, array $mapping ) {
		if ( $lab_id <= 0 ) {
			return;
		}

		$all = get_option( self::MAPPINGS_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$map = array();

		foreach ( $headers as $index => $heading ) {
			$key = self::norm( $heading );

			if ( '' !== $key && isset( $mapping[ $index ] ) ) {
				$map[ $key ] = $mapping[ $index ];
			}
		}

		unset( $all[ $lab_id ] );
		$all[ $lab_id ] = $map;

		update_option( self::MAPPINGS_OPTION, array_slice( $all, -50, null, true ), false );
	}

	/**
	 * Saves the admin's column mapping and builds the preview.
	 *
	 * @param string $key     Session key.
	 * @param array  $mapping column index => field.
	 * @return true|\WP_Error
	 */
	public static function set_mapping( $key, array $mapping ) {
		$session = self::session( $key );

		if ( ! $session ) {
			return self::expired();
		}

		$fields = self::fields();
		$clean  = array();
		$used   = array();

		foreach ( $session['headers'] as $index => $heading ) {
			$field = isset( $mapping[ $index ] ) ? sanitize_key( $mapping[ $index ] ) : '';
			$field = isset( $fields[ $field ] ) ? $field : '';

			if ( '' !== $field && isset( $used[ $field ] ) ) {
				/* translators: %s: field name. */
				return new \WP_Error( 'doctor_ak_lab_csv_map_twice', sprintf( __( 'Two columns are set to “%s”. Choose it for one column only.', 'doctor-ak-portal' ), $fields[ $field ] ) );
			}

			$clean[ $index ] = $field;
			$used[ $field ]  = true;
		}

		if ( ! isset( $used['price'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_map_price', __( 'Choose which column holds the price (e.g. “Rate”).', 'doctor-ak-portal' ) );
		}

		if ( ! isset( $used['test_name'] ) && ! isset( $used['test_slug'] ) && ! isset( $used['package_name'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_map_test', __( 'Choose which column holds the test name (e.g. “Test Name”).', 'doctor-ak-portal' ) );
		}

		if ( ! $session['lab_id'] && ! isset( $used['lab'] ) ) {
			return new \WP_Error( 'doctor_ak_lab_csv_map_lab', __( 'This file has no lab column, so choose the lab it’s for in the “Lab” dropdown and upload it again — or map a column to “Lab”.', 'doctor-ak-portal' ) );
		}

		$session['mapping'] = $clean;
		$session['plan']    = self::build_plan( $session );

		// Remember it for the lab (the chosen one, or the only lab in the file).
		$lab_for_mapping = $session['lab_id'] ? $session['lab_id'] : ( 1 === count( $session['plan']['lab_ids'] ) ? (int) reset( $session['plan']['lab_ids'] ) : 0 );
		self::remember_mapping( $lab_for_mapping, $session['headers'], $clean );

		self::save_session( $key, $session );

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Step 3: the preview plan
	 * ------------------------------------------------------------------- */

	/**
	 * Validates every row into a plan.
	 *
	 * @param array $session Import session.
	 * @return array {
	 *     rows: [ { line, lab_id, lab_name, test_id, test_name, new_key, category, aliases, price, original_price, home_sampling, active, details, change } ],
	 *     errors: [ { line, code, message, fix, cells } ],
	 *     new_categories: slug => label,
	 *     new_tests: key => { name, rows, labs: string[], suggestions: [ { id, name } ] },
	 *     lab_ids: int[], counts: { added, updated, unchanged, new_tests, new_categories, errors },
	 * }
	 */
	public static function build_plan( array $session ) {
		$columns = array();

		foreach ( $session['mapping'] as $index => $field ) {
			if ( '' !== $field ) {
				$columns[ $field ] = (int) $index;
			}
		}

		$labs        = Labs::all();
		$lab_lookup  = self::lab_lookup( $labs );
		$labs_by_id  = array_column( $labs, null, 'id' );
		$tests       = Lab_Tests::all();
		$test_lookup = self::test_lookup( $tests );
		$categories  = Lab_Test_Categories::all();
		$cat_lookup  = array();
		$existing    = array();
		$seen        = array();
		$plan        = array(
			'rows'           => array(),
			'package_rows'   => array(),
			'errors'         => array(),
			'new_categories' => array(),
			'new_tests'      => array(),
			'lab_ids'        => array(),
			'counts'         => array( 'added' => 0, 'updated' => 0, 'unchanged' => 0, 'new_tests' => 0, 'new_categories' => 0, 'errors' => 0, 'package_added' => 0, 'package_updated' => 0, 'package_unchanged' => 0 ),
		);

		// Health packages by name (and slug); a name two packages share isn't used.
		$packages     = array();
		$pack_lookup  = array();

		foreach ( Lab_Packages::all() as $package ) {
			$packages[ $package['id'] ] = $package;

			foreach ( array( self::norm( $package['name'] ), self::norm( $package['slug'] ) ) as $pkey ) {
				if ( '' !== $pkey ) {
					$pack_lookup[ $pkey ] = isset( $pack_lookup[ $pkey ] ) && $pack_lookup[ $pkey ] !== $package['id'] ? 0 : $package['id'];
				}
			}
		}

		foreach ( $categories as $slug => $label ) {
			$cat_lookup[ self::norm( $slug ) ]  = $slug;
			$cat_lookup[ self::norm( $label ) ] = $slug;
		}

		$lab_examples = implode( ', ', array_slice( wp_list_pluck( $labs, 'name' ), 0, 3 ) );

		foreach ( $session['rows'] as $line => $cells ) {
			$get = function ( $field ) use ( $columns, $cells ) {
				return isset( $columns[ $field ], $cells[ $columns[ $field ] ] ) ? trim( (string) $cells[ $columns[ $field ] ] ) : '';
			};

			$fail = function ( $code, $message, $fix ) use ( &$plan, $line, $cells ) {
				$plan['errors'][] = array(
					'line'    => (int) $line,
					'code'    => $code,
					'message' => $message,
					'fix'     => $fix,
					'cells'   => $cells,
				);
				++$plan['counts']['errors'];
			};

			// Lab: the chosen one, or this row's (by slug or name).
			if ( $session['lab_id'] ) {
				$lab = isset( $labs_by_id[ $session['lab_id'] ] ) ? $labs_by_id[ $session['lab_id'] ] : null;
			} else {
				$lab_text = $get( 'lab' );
				$lab_id   = self::match_lab( $lab_text, $lab_lookup );
				$lab      = $lab_id && isset( $labs_by_id[ $lab_id ] ) ? $labs_by_id[ $lab_id ] : null;

				if ( ! $lab ) {
					$fail(
						'lab',
						'' !== $lab_text
							/* translators: %s: lab as written in the file. */
							? sprintf( __( 'Unknown lab “%s”.', 'doctor-ak-portal' ), $lab_text )
							: __( 'No lab on this row.', 'doctor-ak-portal' ),
						/* translators: %s: example lab names. */
						sprintf( __( 'Choose the lab in the “Lab” dropdown when uploading (then the file needs no lab column), or write a lab name or slug from Partner labs — e.g. %s.', 'doctor-ak-portal' ), $lab_examples )
					);
					continue;
				}
			}

			// A health package row: this lab's price for an existing package.
			$row_type  = strtolower( $get( 'row_type' ) );
			$pack_name = mb_substr( sanitize_text_field( ltrim( $get( 'package_name' ), "'" ) ), 0, 191 );

			if ( in_array( $row_type, array( 'package', 'packages' ), true ) || ( '' === $row_type && '' !== $pack_name && '' === $get( 'test_name' ) && '' === $get( 'test_slug' ) ) ) {
				$pkey       = self::norm( $pack_name );
				$package_id = '' !== $pkey && ! empty( $pack_lookup[ $pkey ] ) ? $pack_lookup[ $pkey ] : 0;

				if ( ! $package_id ) {
					$fail(
						'package',
						'' === $pack_name
							? __( 'Package row without a package name.', 'doctor-ak-portal' )
							: ( isset( $pack_lookup[ $pkey ] )
								/* translators: %s: package name. */
								? sprintf( __( 'More than one package is called “%s”.', 'doctor-ak-portal' ), $pack_name )
								/* translators: %s: package name. */
								: sprintf( __( 'No health package called “%s”.', 'doctor-ak-portal' ), $pack_name ) ),
						__( 'Package rows only set a lab’s price for a package that already exists. Add the package (its name and tests) in Lab Tests → Packages first, and write its name exactly as it is there.', 'doctor-ak-portal' )
					);
					continue;
				}

				$price_text = $get( 'price' );
				$price      = self::money( $price_text );

				if ( $price <= 0 ) {
					$fail( 'price', '' === $price_text ? __( 'No price.', 'doctor-ak-portal' ) : sprintf( /* translators: %s: price as written. */ __( 'The price “%s” isn’t a number above 0.', 'doctor-ak-portal' ), $price_text ), __( 'Write the lab’s package price as a number, e.g. 4500.', 'doctor-ak-portal' ) );
					continue;
				}

				$dupe_key = $lab['id'] . ':p' . $package_id;

				if ( isset( $seen[ $dupe_key ] ) ) {
					/* translators: %d: earlier line number. */
					$fail( 'duplicate', sprintf( __( 'Same lab and package as line %d.', 'doctor-ak-portal' ), $seen[ $dupe_key ] ), sprintf( /* translators: %d: earlier line number. */ __( 'Only the first is imported. Remove this repeat, or keep the right price on line %d.', 'doctor-ak-portal' ), $seen[ $dupe_key ] ) );
					continue;
				}

				$seen[ $dupe_key ] = (int) $line;
				$original          = self::money( $get( 'original_price' ) );
				$current           = Lab_Packages::offer_in( $packages[ $package_id ], $lab['id'] );
				$entry             = array(
					'line'           => (int) $line,
					'lab_id'         => (int) $lab['id'],
					'lab_name'       => $lab['name'],
					'package_id'     => (int) $package_id,
					'package_name'   => $packages[ $package_id ]['name'],
					'price'          => $price,
					'original_price' => $original > $price ? $original : 0.0,
					// Not in the file: keep what the offering has (new ones: yes).
					'home_sampling'  => isset( $columns['home_sampling'] ) ? self::truthy( $get( 'home_sampling' ) ) : ( $current ? (bool) $current['home_sampling'] : true ),
					'active'         => self::truthy( $get( 'active' ) ),
				);

				$entry['change'] = self::change_for( $entry, $current );

				$plan['lab_ids'][ $lab['id'] ] = (int) $lab['id'];
				++$plan['counts'][ 'package_' . $entry['change'] ];
				$plan['package_rows'][] = $entry;
				continue;
			}

			// Test: by slug, name or alias; otherwise a new one.
			$test_slug = sanitize_title( $get( 'test_slug' ) );
			$test_name = mb_substr( sanitize_text_field( ltrim( $get( 'test_name' ), "'" ) ), 0, 191 );
			$test_id   = '' !== $test_slug && isset( $test_lookup['slug'][ $test_slug ] ) ? $test_lookup['slug'][ $test_slug ] : 0;
			$test_id   = $test_id ? $test_id : self::match_test( $test_name, $test_lookup );

			if ( ! $test_id && '' === $test_name ) {
				if ( '' !== $test_slug ) {
					/* translators: %s: test slug. */
					$fail( 'test', sprintf( __( 'Unknown test code “%s” and no test name.', 'doctor-ak-portal' ), $test_slug ), __( 'Add the test’s name on this row, so it can be matched to a test or added as a new one.', 'doctor-ak-portal' ) );
				} else {
					$fail( 'test', __( 'No test name.', 'doctor-ak-portal' ), __( 'Fill in the test name on this row, or map the column that holds test names to “Test name”.', 'doctor-ak-portal' ) );
				}
				continue;
			}

			// Price.
			$price_text = $get( 'price' );
			$price      = self::money( $price_text );

			if ( $price <= 0 ) {
				$fail(
					'price',
					'' === $price_text
						? __( 'No price.', 'doctor-ak-portal' )
						/* translators: %s: price as written. */
						: sprintf( __( 'The price “%s” isn’t a number above 0.', 'doctor-ak-portal' ), $price_text ),
					__( 'Write the price as a number, e.g. 1500 (“Rs. 1,500/-” is fine too), or map the right column to “Price”.', 'doctor-ak-portal' )
				);
				continue;
			}

			$original = self::money( $get( 'original_price' ) );
			$new_key  = $test_id ? '' : self::norm( $test_name );
			$dupe_key = $lab['id'] . ':' . ( $test_id ? 't' . $test_id : 'n' . $new_key );

			if ( isset( $seen[ $dupe_key ] ) ) {
				$fail(
					'duplicate',
					/* translators: %d: earlier line number. */
					sprintf( __( 'Same lab and test as line %d.', 'doctor-ak-portal' ), $seen[ $dupe_key ] ),
					/* translators: %d: earlier line number. */
					sprintf( __( 'Only the first is imported. Remove this repeat, or keep the right price on line %d.', 'doctor-ak-portal' ), $seen[ $dupe_key ] )
				);
				continue;
			}

			$seen[ $dupe_key ] = (int) $line;

			// Category: an existing one, or a new one to confirm.
			$category_text = mb_substr( sanitize_text_field( $get( 'category' ) ), 0, 60 );
			$category      = '';

			if ( '' !== $category_text ) {
				$ckey = self::norm( $category_text );

				if ( isset( $cat_lookup[ $ckey ] ) ) {
					$category = $cat_lookup[ $ckey ];
				} else {
					$category = sanitize_title( $category_text );

					if ( '' !== $category && ! isset( $plan['new_categories'][ $category ] ) ) {
						$plan['new_categories'][ $category ] = $category_text;
						$cat_lookup[ $ckey ]                 = $category;
					}
				}
			}

			$entry = array(
				'line'           => (int) $line,
				'lab_id'         => (int) $lab['id'],
				'lab_name'       => $lab['name'],
				'test_id'        => (int) $test_id,
				'test_name'      => $test_id ? $test_lookup['names'][ $test_id ] : $test_name,
				'new_key'        => $new_key,
				'category'       => $category,
				'aliases'        => mb_substr( implode( ', ', Labs::split_list( ltrim( $get( 'aliases' ), "'" ) ) ), 0, 255 ),
				'price'          => $price,
				'original_price' => $original > $price ? $original : 0.0,
				'home_sampling'  => self::truthy( $get( 'home_sampling' ) ),
				'active'         => self::truthy( $get( 'active' ) ),
				'details'        => array(
					'sample_type' => self::sample_type( $get( 'sample_type' ) ),
					'report_time' => mb_substr( sanitize_text_field( $get( 'report_time' ) ), 0, 100 ),
					'preparation' => mb_substr( sanitize_text_field( $get( 'preparation' ) ), 0, 255 ),
					'description' => sanitize_textarea_field( $get( 'description' ) ),
				),
				'change'         => 'added',
			);

			if ( $test_id ) {
				if ( ! isset( $existing[ $lab['id'] ] ) ) {
					$existing[ $lab['id'] ] = Labs::price_rows_for_lab( $lab['id'] );
				}

				$entry['change'] = self::change_for( $entry, isset( $existing[ $lab['id'] ][ $test_id ] ) ? $existing[ $lab['id'] ][ $test_id ] : null );
			} else {
				if ( ! isset( $plan['new_tests'][ $new_key ] ) ) {
					$plan['new_tests'][ $new_key ] = array(
						'name'        => $test_name,
						'rows'        => 0,
						'labs'        => array(),
						'suggestions' => self::suggest_tests( $test_name, $tests ),
					);
				}

				++$plan['new_tests'][ $new_key ]['rows'];
				$plan['new_tests'][ $new_key ]['labs'][ $lab['id'] ] = $lab['name'];
			}

			$plan['lab_ids'][ $lab['id'] ] = (int) $lab['id'];
			++$plan['counts'][ $entry['change'] ];
			$plan['rows'][] = $entry;
		}

		$plan['counts']['new_tests']      = count( $plan['new_tests'] );
		$plan['counts']['new_categories'] = count( $plan['new_categories'] );

		return $plan;
	}

	/**
	 * 'added', 'updated' or 'unchanged' against the current price row.
	 *
	 * @param array      $entry   Plan row.
	 * @param array|null $current Labs::price_rows_for_lab() row, or null.
	 * @return string
	 */
	private static function change_for( array $entry, $current ) {
		if ( ! $current ) {
			return 'added';
		}

		$same = abs( $current['price'] - $entry['price'] ) < 0.005
			&& abs( $current['original_price'] - $entry['original_price'] ) < 0.005
			&& $current['home_sampling'] === $entry['home_sampling']
			&& $current['active'] === $entry['active'];

		return $same ? 'unchanged' : 'updated';
	}

	/**
	 * Lab lookup: normalized slug, name, and name without words like "Pvt
	 * Ltd" / "Lab" (only where that's unambiguous) => lab ID.
	 *
	 * @param array $labs Labs::all().
	 * @return array
	 */
	private static function lab_lookup( array $labs ) {
		$exact = array();
		$loose = array();

		foreach ( $labs as $lab ) {
			$exact[ self::norm( $lab['slug'] ) ] = (int) $lab['id'];
			$exact[ self::norm( $lab['name'] ) ] = (int) $lab['id'];

			foreach ( array( $lab['slug'], $lab['name'] ) as $text ) {
				$key = self::loose_lab_key( $text );

				if ( '' !== $key ) {
					$loose[ $key ] = isset( $loose[ $key ] ) && $loose[ $key ] !== (int) $lab['id'] ? 0 : (int) $lab['id'];
				}
			}
		}

		return array(
			'exact' => $exact,
			'loose' => array_filter( $loose ),
		);
	}

	/**
	 * A lab name without generic words, normalized.
	 *
	 * @param string $text Name or slug.
	 * @return string
	 */
	private static function loose_lab_key( $text ) {
		$words = preg_split( '/[^a-z0-9]+/', strtolower( remove_accents( (string) $text ) ), -1, PREG_SPLIT_NO_EMPTY );

		return implode( '', array_diff( $words, self::LAB_NOISE ) );
	}

	/**
	 * The lab a row names, or 0.
	 *
	 * @param string $text   Lab as written.
	 * @param array  $lookup lab_lookup().
	 * @return int
	 */
	private static function match_lab( $text, array $lookup ) {
		$key = self::norm( $text );

		if ( '' === $key ) {
			return 0;
		}

		if ( isset( $lookup['exact'][ $key ] ) ) {
			return $lookup['exact'][ $key ];
		}

		$loose = self::loose_lab_key( $text );

		return '' !== $loose && isset( $lookup['loose'][ $loose ] ) ? $lookup['loose'][ $loose ] : 0;
	}

	/**
	 * Test lookup by slug, normalized name and alias (an alias two tests
	 * share isn't used).
	 *
	 * @param array $tests Lab_Tests::all().
	 * @return array { slug, name, alias, names: id => name }.
	 */
	private static function test_lookup( array $tests ) {
		$lookup = array(
			'slug'  => array(),
			'name'  => array(),
			'alias' => array(),
			'names' => array(),
		);

		foreach ( $tests as $test ) {
			$lookup['slug'][ $test['slug'] ]            = (int) $test['id'];
			$lookup['name'][ self::norm( $test['name'] ) ] = (int) $test['id'];
			$lookup['names'][ (int) $test['id'] ]       = $test['name'];

			foreach ( Lab_Tests::aliases( $test ) as $alias ) {
				$key = self::norm( $alias );

				if ( '' !== $key ) {
					$lookup['alias'][ $key ] = isset( $lookup['alias'][ $key ] ) && $lookup['alias'][ $key ] !== (int) $test['id'] ? 0 : (int) $test['id'];
				}
			}
		}

		$lookup['alias'] = array_filter( $lookup['alias'] );

		return $lookup;
	}

	/**
	 * The catalog test a name means (its name or an alias), or 0.
	 *
	 * @param string $name   Test name from the file.
	 * @param array  $lookup test_lookup().
	 * @return int
	 */
	private static function match_test( $name, array $lookup ) {
		$key = self::norm( $name );

		if ( '' === $key ) {
			return 0;
		}

		if ( isset( $lookup['name'][ $key ] ) ) {
			return $lookup['name'][ $key ];
		}

		return isset( $lookup['alias'][ $key ] ) ? $lookup['alias'][ $key ] : 0;
	}

	/**
	 * Up to three catalog tests with a similar name, for "Match to …".
	 *
	 * @param string $name  New test's name.
	 * @param array  $tests Lab_Tests::all().
	 * @return array [ { id, name } ].
	 */
	private static function suggest_tests( $name, array $tests ) {
		$key    = self::norm( $name );
		$scored = array();

		if ( strlen( $key ) < 3 ) {
			return array();
		}

		foreach ( $tests as $test ) {
			$other = self::norm( $test['name'] );

			if ( '' === $other ) {
				continue;
			}

			similar_text( $key, $other, $percent );

			if ( strlen( $other ) >= 4 && ( false !== strpos( $key, $other ) || false !== strpos( $other, $key ) ) ) {
				$percent = max( $percent, 80 );
			}

			if ( $percent >= 72 ) {
				$scored[] = array( $percent, (int) $test['id'], $test['name'] );
			}
		}

		usort(
			$scored,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);

		return array_map(
			function ( $item ) {
				return array(
					'id'   => $item[1],
					'name' => $item[2],
				);
			},
			array_slice( $scored, 0, 3 )
		);
	}

	/**
	 * A price from a cell: "1500", "1,500", "Rs. 1,500/-", "PKR 1500.00".
	 *
	 * @param string $text Cell.
	 * @return float 0 when it isn't a positive number.
	 */
	public static function money( $text ) {
		$text = strtolower( trim( (string) $text ) );
		$text = preg_replace( '/^(rs\.?|pkr)\s*/', '', $text );
		$text = preg_replace( '/\s*(\/-|\/=|rs\.?|pkr)$/', '', $text );
		$text = str_replace( array( ',', ' ' ), '', $text );

		return preg_match( '/^\d+(\.\d+)?$/', $text ) && (float) $text > 0 ? round( (float) $text, 2 ) : 0.0;
	}

	/**
	 * yes/no, 1/0, true/false, y/n → bool; empty means yes.
	 *
	 * @param string $value Cell.
	 * @return bool
	 */
	private static function truthy( $value ) {
		$value = strtolower( trim( (string) $value ) );

		return '' === $value || in_array( $value, array( '1', 'yes', 'y', 'true', 'on', 'active', 'available' ), true );
	}

	/**
	 * A sample type slug from a cell ("Serum", "EDTA blood" → blood), or ''.
	 *
	 * @param string $text Cell.
	 * @return string
	 */
	private static function sample_type( $text ) {
		$key = self::norm( $text );

		if ( '' === $key ) {
			return '';
		}

		$words = array(
			'blood'   => array( 'blood', 'serum', 'plasma', 'edta', 'citrate', 'heparin', 'wholeblood' ),
			'urine'   => array( 'urine' ),
			'stool'   => array( 'stool', 'feces', 'faeces' ),
			'swab'    => array( 'swab', 'nasal', 'throat' ),
			'imaging' => array( 'imaging', 'xray', 'ultrasound', 'ct', 'mri', 'scan', 'echo', 'ecg' ),
		);

		foreach ( $words as $slug => $list ) {
			foreach ( $list as $word ) {
				if ( false !== strpos( $key, $word ) ) {
					return $slug;
				}
			}
		}

		return 'other';
	}

	/* ---------------------------------------------------------------------
	 * Sessions
	 * ------------------------------------------------------------------- */

	/**
	 * Saves an import session (30 minutes, per user).
	 *
	 * @param string $key     Key.
	 * @param array  $session Session.
	 * @return void
	 */
	private static function save_session( $key, array $session ) {
		set_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . sanitize_key( $key ), $session, 30 * MINUTE_IN_SECONDS );
	}

	/**
	 * An import session, or null.
	 *
	 * @param string $key Key.
	 * @return array|null
	 */
	public static function session( $key ) {
		$session = '' !== (string) $key ? get_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . sanitize_key( $key ) ) : false;

		return is_array( $session ) && isset( $session['rows'] ) ? $session : null;
	}

	/**
	 * The "expired" error.
	 *
	 * @return \WP_Error
	 */
	private static function expired() {
		return new \WP_Error( 'doctor_ak_lab_csv_expired', __( 'That import has expired. Please upload the file again.', 'doctor-ak-portal' ) );
	}

	/**
	 * Sends the rows that will be skipped as a CSV (the file's own columns
	 * plus why and how to fix it), so they can be corrected and imported.
	 *
	 * @param string $key Session key.
	 * @return void
	 */
	public static function download_skipped( $key ) {
		$session = self::session( $key );

		if ( ! $session || empty( $session['plan']['errors'] ) ) {
			wp_die( esc_html__( 'There are no skipped rows to download (or the import has expired).', 'doctor-ak-portal' ) );
		}

		$base = preg_replace( '/\.(csv|xlsx|txt)$/i', '', $session['file'] );
		$out  = self::csv_download( $base . '-skipped-rows.csv' );

		fputcsv( $out, array_merge( array( 'line' ), $session['headers'], array( 'skipped_because', 'how_to_fix' ) ) );

		foreach ( $session['plan']['errors'] as $error ) {
			$cells = array();

			foreach ( array_keys( $session['headers'] ) as $index ) {
				$cells[] = self::safe_cell( isset( $error['cells'][ $index ] ) ? $error['cells'][ $index ] : '' );
			}

			fputcsv( $out, array_merge( array( $error['line'] ), $cells, array( self::safe_cell( $error['message'] ), self::safe_cell( $error['fix'] ) ) ) );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Applying
	 * ------------------------------------------------------------------- */

	/**
	 * Carries out a previewed import with the admin's choices.
	 *
	 * @param string $key       Session key.
	 * @param array  $decisions {
	 *     @type array $categories slug => bool (create this new category).
	 *     @type array $tests      new-test key => 'create' | 'skip' | 'match:<test id>'.
	 * }
	 * @return array|\WP_Error Counts { new_tests, new_categories, matched, added, updated, unchanged, skipped, details, package_added, package_updated, package_unchanged }.
	 */
	public static function apply( $key, array $decisions = array() ) {
		$session = self::session( $key );

		if ( ! $session || empty( $session['plan'] ) ) {
			return self::expired();
		}

		$plan   = $session['plan'];
		$counts = array( 'new_tests' => 0, 'new_categories' => 0, 'matched' => 0, 'added' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'details' => 0 );

		// New categories: created unless unticked (rows then get none).
		$approved = array();

		foreach ( $plan['new_categories'] as $slug => $label ) {
			if ( ! isset( $decisions['categories'][ $slug ] ) || ! empty( $decisions['categories'][ $slug ] ) ) {
				$approved[ $slug ] = $label;
			}
		}

		if ( $approved ) {
			Lab_Test_Categories::add( $approved );
			$counts['new_categories'] = count( $approved );
		}

		$categories = Lab_Test_Categories::all();
		$created    = array();
		$existing   = array();
		$touched    = array();

		foreach ( $plan['rows'] as $row ) {
			$test_id  = (int) $row['test_id'];
			$category = isset( $categories[ $row['category'] ] ) ? $row['category'] : '';
			$details  = array_merge(
				$row['details'],
				array(
					'category' => $category,
					'keywords' => $row['aliases'],
				)
			);

			if ( ! $test_id ) {
				$choice = isset( $decisions['tests'][ $row['new_key'] ] ) ? (string) $decisions['tests'][ $row['new_key'] ] : 'create';

				if ( 'skip' === $choice ) {
					++$counts['skipped'];
					continue;
				}

				if ( 0 === strpos( $choice, 'match:' ) && Lab_Tests::find( (int) substr( $choice, 6 ) ) ) {
					$test_id = (int) substr( $choice, 6 );

					if ( ! isset( $touched[ 'm' . $row['new_key'] ] ) ) {
						$touched[ 'm' . $row['new_key'] ] = true;
						++$counts['matched'];
					}
				} elseif ( isset( $created[ $row['new_key'] ] ) ) {
					$test_id = $created[ $row['new_key'] ];
				} else {
					$test_id = self::create_test( $row['test_name'], $details );

					if ( $test_id > 0 ) {
						++$counts['new_tests'];
					}

					$created[ $row['new_key'] ] = $test_id;
				}
			}

			if ( $test_id <= 0 ) {
				++$counts['skipped'];
				continue;
			}

			// Existing (or matched) test: fill its empty details only, once.
			if ( ! isset( $created[ $row['new_key'] ] ) || $created[ $row['new_key'] ] !== $test_id ) {
				if ( ! isset( $touched[ $test_id ] ) ) {
					$touched[ $test_id ] = true;

					if ( Lab_Tests::fill_blanks( $test_id, $details ) ) {
						++$counts['details'];
					}
				}
			}

			// Prices may have changed since the preview: compare again now.
			if ( ! isset( $existing[ $row['lab_id'] ] ) ) {
				$existing[ $row['lab_id'] ] = Labs::price_rows_for_lab( $row['lab_id'] );
			}

			$change = self::change_for( $row, isset( $existing[ $row['lab_id'] ][ $test_id ] ) ? $existing[ $row['lab_id'] ][ $test_id ] : null );

			if ( 'unchanged' !== $change ) {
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

				$existing[ $row['lab_id'] ][ $test_id ] = array(
					'price'          => $row['price'],
					'original_price' => $row['original_price'],
					'home_sampling'  => $row['home_sampling'],
					'active'         => $row['active'],
				);
			}

			++$counts[ $change ];
		}

		// Labs' package prices (compared again now; never a package's tests).
		$counts += array( 'package_added' => 0, 'package_updated' => 0, 'package_unchanged' => 0 );

		foreach ( isset( $plan['package_rows'] ) ? $plan['package_rows'] : array() as $row ) {
			$package = Lab_Packages::find( $row['package_id'] );

			if ( ! $package || $package['merged_into'] > 0 ) {
				++$counts['skipped'];
				continue;
			}

			$change = self::change_for( $row, Lab_Packages::offer_in( $package, $row['lab_id'] ) );

			if ( 'unchanged' !== $change ) {
				Lab_Packages::upsert_offer(
					$row['package_id'],
					$row['lab_id'],
					array(
						'price'          => $row['price'],
						'original_price' => $row['original_price'],
						'home_sampling'  => $row['home_sampling'] ? 1 : 0,
						'active'         => $row['active'] ? 1 : 0,
					)
				);
			}

			++$counts[ 'package_' . $change ];
		}

		delete_transient( 'dak_lab_csv_' . get_current_user_id() . '_' . sanitize_key( $key ) );

		return $counts;
	}

	/**
	 * Adds a test from an import (or finds one with that name that was
	 * added meanwhile).
	 *
	 * @param string $name    Test name.
	 * @param array  $details category, sample_type, report_time, preparation, description, keywords.
	 * @return int Test ID, or 0.
	 */
	private static function create_test( $name, array $details ) {
		$imaging = 'imaging' === $details['category'] || 'imaging' === $details['sample_type'];
		$id      = Lab_Tests::create(
			array(
				'name'        => $name,
				'category'    => $details['category'],
				'test_type'   => $imaging ? 'radiology' : 'pathology',
				'sample_type' => '' !== $details['sample_type'] ? $details['sample_type'] : ( $imaging ? 'imaging' : 'blood' ),
				'preparation' => $details['preparation'],
				'report_time' => $details['report_time'],
				'keywords'    => $details['keywords'],
				'description' => $details['description'],
				'active'      => 1,
			)
		);

		if ( ! is_wp_error( $id ) ) {
			return (int) $id;
		}

		foreach ( Lab_Tests::all() as $test ) {
			if ( self::norm( $test['name'] ) === self::norm( $name ) ) {
				return (int) $test['id'];
			}
		}

		return 0;
	}
}

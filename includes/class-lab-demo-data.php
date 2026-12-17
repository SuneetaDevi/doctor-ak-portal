<?php
/**
 * Demo labs, tests, prices, centres and packages for trying the lab-test
 * workflow — installed and removed from Dashboard → Lab Tests.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Demo_Data
 *
 * Four made-up labs (clearly named "Demo …" — never a real lab's name),
 * ~40 common tests with aliases and categories, per-lab prices with some
 * discounts, collection centres and packages. Every row it creates is
 * flagged is_demo, and remove() deletes only those rows — real labs,
 * tests, prices and orders are never touched. A real test with the same
 * name as a demo test is reused instead of duplicated (and kept on removal).
 */
class Lab_Demo_Data {

	/**
	 * Whether the demo is installed.
	 *
	 * @return bool
	 */
	public static function installed() {
		global $wpdb;

		return (bool) $wpdb->get_var( 'SELECT id FROM ' . Labs::table_name() . ' WHERE is_demo = 1 LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The demo tests: name, aliases, category, type, sample, preparation,
	 * report time, base price (Rs.), description.
	 *
	 * @return array[]
	 */
	private static function tests() {
		$none = __( 'No special preparation', 'doctor-ak-portal' );

		return array(
			array( 'Complete Blood Count (CBC)', 'CBC, Blood CP, Blood Complete Picture, Hemogram', 'basic-health', 'pathology', 'blood', $none, 'Same day', 700, 'Checks red cells, white cells and platelets — screens for anaemia, infection and many other conditions.' ),
			array( 'Erythrocyte Sedimentation Rate (ESR)', 'ESR, Sed rate', 'basic-health', 'pathology', 'blood', $none, 'Same day', 350, 'A general marker of inflammation in the body.' ),
			array( 'Lipid Profile', 'Cholesterol test, Lipid panel', 'heart-lipid', 'pathology', 'blood', 'Fasting 10–12 hours (water allowed)', 'Same day', 1800, 'Total cholesterol, LDL, HDL and triglycerides — heart disease risk.' ),
			array( 'Fasting Blood Sugar (FBS)', 'FBS, Fasting glucose, Sugar fasting', 'diabetes', 'pathology', 'blood', 'Fasting 8–10 hours', 'Same day', 250, 'Blood sugar after fasting — screens for and monitors diabetes.' ),
			array( 'Random Blood Sugar (RBS)', 'RBS, Random glucose, Sugar random', 'diabetes', 'pathology', 'blood', $none, 'Same day', 200, 'Blood sugar at any time of day.' ),
			array( 'HbA1c', 'Glycated haemoglobin, A1c, 3-month sugar', 'diabetes', 'pathology', 'blood', $none, 'Same day', 1600, 'Average blood sugar over the last 2–3 months.' ),
			array( 'Liver Function Test (LFT)', 'LFT, Liver profile, Liver function', 'liver', 'pathology', 'blood', $none, 'Same day', 1500, 'Liver enzymes, bilirubin and proteins — how well the liver is working.' ),
			array( 'SGPT (ALT)', 'ALT, SGPT', 'liver', 'pathology', 'blood', $none, 'Same day', 450, 'A liver enzyme that rises when the liver is inflamed or damaged.' ),
			array( 'Hepatitis B Surface Antigen (HBsAg)', 'HBsAg, Hepatitis B test', 'liver', 'pathology', 'blood', $none, '1 day', 900, 'Screens for hepatitis B infection.' ),
			array( 'Anti-HCV (Hepatitis C Antibody)', 'Anti HCV, HCV, Hepatitis C test', 'liver', 'pathology', 'blood', $none, '1 day', 1000, 'Screens for hepatitis C infection.' ),
			array( 'Renal Function Test (RFT)', 'RFT, KFT, Kidney function test', 'kidney', 'pathology', 'blood', $none, 'Same day', 1400, 'Urea, creatinine and electrolytes — how well the kidneys are working.' ),
			array( 'Serum Creatinine', 'Creatinine', 'kidney', 'pathology', 'blood', $none, 'Same day', 450, 'A key marker of kidney function.' ),
			array( 'Blood Urea Nitrogen (BUN)', 'BUN, Urea', 'kidney', 'pathology', 'blood', $none, 'Same day', 400, 'Measures urea — part of kidney checks.' ),
			array( 'Urine Complete Examination', 'Urine R/E, Urine routine, Urine DR', 'kidney', 'pathology', 'urine', 'First morning urine sample preferred', 'Same day', 400, 'Checks urine for infection, sugar, protein and blood.' ),
			array( 'Thyroid Profile (T3, T4, TSH)', 'TFT, Thyroid function test, Thyroid test', 'thyroid', 'pathology', 'blood', $none, '1 day', 2400, 'Thyroid hormones — an under- or over-active thyroid.' ),
			array( 'TSH', 'Thyroid stimulating hormone', 'thyroid', 'pathology', 'blood', $none, '1 day', 1100, 'The main thyroid screening test.' ),
			array( 'Free T4', 'FT4, Free thyroxine', 'thyroid', 'pathology', 'blood', $none, '1 day', 1100, 'The active thyroid hormone.' ),
			array( 'Vitamin D (25-OH)', 'Vit D, Vitamin D3, 25 OH Vitamin D', 'vitamins', 'pathology', 'blood', $none, '1 day', 3500, 'Vitamin D level — bones, muscles and immunity.' ),
			array( 'Vitamin B12', 'B12, Cobalamin', 'vitamins', 'pathology', 'blood', $none, '1 day', 2200, 'Vitamin B12 level — tiredness, numbness, anaemia.' ),
			array( 'Serum Iron', 'Iron', 'vitamins', 'pathology', 'blood', 'Morning sample preferred', 'Same day', 900, 'Iron in the blood.' ),
			array( 'Ferritin', 'Serum ferritin, Iron stores', 'vitamins', 'pathology', 'blood', $none, '1 day', 1800, 'The body’s iron stores — iron deficiency.' ),
			array( 'Serum Calcium', 'Calcium', 'vitamins', 'pathology', 'blood', $none, 'Same day', 450, 'Calcium level — bones, nerves and muscles.' ),
			array( 'Uric Acid', 'Serum uric acid, Gout test', 'kidney', 'pathology', 'blood', $none, 'Same day', 450, 'High levels can cause gout and kidney stones.' ),
			array( 'Electrolytes (Na, K, Cl)', 'Serum electrolytes, Sodium potassium', 'kidney', 'pathology', 'blood', $none, 'Same day', 1200, 'Sodium, potassium and chloride balance.' ),
			array( 'C-Reactive Protein (CRP)', 'CRP', 'infection', 'pathology', 'blood', $none, 'Same day', 1100, 'A marker of infection and inflammation.' ),
			array( 'Typhidot', 'Typhoid test, Typhidot IgM', 'infection', 'pathology', 'blood', $none, 'Same day', 1200, 'A quick test for typhoid fever.' ),
			array( 'Dengue NS1 Antigen', 'Dengue test, NS1', 'infection', 'pathology', 'blood', $none, 'Same day', 2200, 'Detects dengue in the first days of fever.' ),
			array( 'Malaria Parasite (MP)', 'Malaria test, MP smear', 'infection', 'pathology', 'blood', $none, 'Same day', 450, 'Looks for malaria parasites in the blood.' ),
			array( 'Beta hCG (Pregnancy test)', 'Pregnancy test, Beta HCG', 'pregnancy', 'pathology', 'blood', $none, 'Same day', 1500, 'Confirms pregnancy and tracks early pregnancy.' ),
			array( 'Blood Group & Rh', 'Blood group, ABO Rh', 'pregnancy', 'pathology', 'blood', $none, 'Same day', 350, 'Your ABO blood group and Rh factor.' ),
			array( 'Prolactin', 'PRL', 'fertility', 'pathology', 'blood', 'Morning sample, rested', '1 day', 1800, 'A hormone that affects periods and fertility.' ),
			array( 'FSH', 'Follicle stimulating hormone', 'fertility', 'pathology', 'blood', $none, '1 day', 1700, 'A key fertility hormone.' ),
			array( 'Testosterone (Total)', 'Testosterone', 'fertility', 'pathology', 'blood', 'Morning sample preferred', '1 day', 2200, 'The main male hormone.' ),
			array( 'PSA (Total)', 'Prostate specific antigen, Prostate test', 'senior-citizen-male', 'pathology', 'blood', $none, '1 day', 2400, 'Screens for prostate problems in men over 50.' ),
			array( 'Bone Profile', 'Bone health panel, Calcium phosphate', 'senior-citizen-female', 'pathology', 'blood', $none, '1 day', 2800, 'Calcium, phosphate and alkaline phosphatase — bone health.' ),
			array( 'Stool Complete Examination', 'Stool R/E, Stool DR, Stool routine', 'infection', 'pathology', 'stool', 'Fresh sample in the container provided', 'Same day', 400, 'Checks stool for infection, parasites and blood.' ),
			array( 'H. pylori Antigen (Stool)', 'H pylori stool test, Helicobacter', 'infection', 'pathology', 'stool', $none, '1 day', 2600, 'Detects the stomach bacteria that cause ulcers.' ),
			array( 'Chest X-Ray (PA view)', 'CXR, Chest X-ray', 'imaging', 'radiology', 'imaging', 'Remove metal jewellery', 'Same day', 1200, 'An X-ray image of the lungs and heart.' ),
			array( 'Ultrasound Whole Abdomen', 'USG abdomen, Abdominal ultrasound', 'imaging', 'radiology', 'imaging', 'Fasting 6 hours, full bladder', 'Same day', 3000, 'Liver, gallbladder, kidneys, pancreas and spleen.' ),
			array( 'Ultrasound Pelvis', 'Pelvic ultrasound, USG pelvis', 'imaging', 'radiology', 'imaging', 'Full bladder — drink water 1 hour before', 'Same day', 2500, 'Bladder, uterus and ovaries, or prostate.' ),
		);
	}

	/**
	 * The demo labs: name, areas, home collection fee (null = none), price
	 * factor, discount, which tests (indexes into tests(); null = all
	 * pathology), centres [ name, area, address ].
	 *
	 * @return array[]
	 */
	private static function labs() {
		$all_pathology = null;

		return array(
			array( 'Demo Lab — Clifton', 'Clifton, DHA, Saddar', 300, 1.0, 20, $all_pathology, array( array( 'Clifton main centre', 'Clifton', 'Block 5, Clifton, Karachi' ), array( 'DHA branch', 'DHA', 'Phase 6, DHA, Karachi' ) ) ),
			array( 'Demo Lab — Gulshan', 'Gulshan-e-Iqbal, Gulistan-e-Johar, Nazimabad', 250, 0.9, 15, array( 0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 34, 35 ), array( array( 'Gulshan main centre', 'Gulshan-e-Iqbal', 'Block 13-D, Gulshan-e-Iqbal, Karachi' ), array( 'Johar branch', 'Gulistan-e-Johar', 'Block 15, Gulistan-e-Johar, Karachi' ) ) ),
			array( 'Demo Lab — North Nazimabad', 'North Nazimabad, Federal B Area', null, 0.8, 10, array( 0, 1, 2, 3, 4, 5, 6, 7, 10, 11, 13, 14, 15, 17, 18, 24, 25, 27, 28, 29, 35 ), array( array( 'North Nazimabad centre', 'North Nazimabad', 'Block H, North Nazimabad, Karachi' ) ) ),
			array( 'Demo Imaging — Saddar', 'Saddar, Clifton', null, 1.0, 25, array( 37, 38, 39 ), array( array( 'Saddar imaging centre', 'Saddar', 'Saddar, Karachi' ) ) ),
		);
	}

	/**
	 * Per demo lab (same order as labs()): map points (approximate, for the
	 * made-up labs) of its main address and each centre, platform share (%),
	 * slot length, and walk-in / home-collection hours.
	 *
	 * @return array[]
	 */
	private static function extras() {
		$mon_sat = function ( $open, $close ) {
			return array_fill_keys( range( 1, 6 ), array( $open, $close ) );
		};

		return array(
			array(
				'point'   => array( 24.8138, 67.0299 ),
				'centres' => array( array( 24.8138, 67.0299 ), array( 24.7980, 67.0640 ) ),
				'share'   => 15,
				'slot'    => 30,
				'visit'   => $mon_sat( '07:00', '21:00' ) + array( 7 => array( '09:00', '13:00' ) ),
				'home'    => $mon_sat( '07:00', '12:00' ),
			),
			array(
				'point'   => array( 24.9180, 67.0971 ),
				'centres' => array( array( 24.9180, 67.0971 ), array( 24.9100, 67.1330 ) ),
				'share'   => 12.5,
				'slot'    => 60,
				'visit'   => $mon_sat( '08:00', '20:00' ),
				'home'    => $mon_sat( '08:00', '14:00' ) + array( 7 => array( '09:00', '12:00' ) ),
			),
			array(
				'point'   => array( 24.9420, 67.0400 ),
				'centres' => array( array( 24.9420, 67.0400 ) ),
				'share'   => 10,
				'slot'    => 60,
				'visit'   => $mon_sat( '09:00', '17:00' ),
				'home'    => array(),
			),
			array(
				'point'   => array( 24.8555, 67.0255 ),
				'centres' => array( array( 24.8555, 67.0255 ) ),
				'share'   => 18,
				'slot'    => 30,
				'visit'   => array_fill_keys( range( 1, 5 ), array( '10:00', '18:00' ) ) + array( 6 => array( '10:00', '14:00' ) ),
				'home'    => array(),
			),
		);
	}

	/**
	 * Demo packages: name, test indexes, description, and the indexes of
	 * the labs offering it (each at its own price).
	 *
	 * @return array
	 */
	private static function packages() {
		return array(
			array( 'Basic Health Checkup', array( 0, 1, 3, 13, 6, 10 ), 'Blood count, sugar, urine, liver and kidney — a yearly check-up.', array( 0, 1 ) ),
			array( 'Diabetes Care Package', array( 3, 5, 2, 11, 13 ), 'Fasting sugar, HbA1c, cholesterol, kidney and urine — for people with diabetes.', array( 0 ) ),
			array( 'Full Body Checkup', array( 0, 6, 10, 2, 15, 3, 13, 17 ), 'Blood count, liver, kidney, cholesterol, thyroid, sugar, urine and vitamin D.', array( 1, 0 ) ),
			array( 'Women’s Health Package', array( 0, 15, 17, 21, 19, 20 ), 'Blood count, thyroid, vitamin D, calcium and iron.', array( 1 ) ),
			array( 'Fever Panel', array( 0, 27, 25, 24 ), 'Blood count, malaria, typhoid and CRP — for a fever that won’t go away.', array( 2 ) ),
		);
	}

	/**
	 * Rounds to the nearest Rs. 10.
	 *
	 * @param float $amount Amount.
	 * @return float
	 */
	private static function round10( $amount ) {
		return (float) ( round( $amount / 10 ) * 10 );
	}

	/**
	 * Installs the demo.
	 *
	 * @return array|\WP_Error Counts { labs, tests, prices, packages }.
	 */
	public static function install() {
		if ( self::installed() ) {
			return new \WP_Error( 'doctor_ak_lab_demo_installed', __( 'The demo data is already installed.', 'doctor-ak-portal' ) );
		}

		$counts   = array( 'labs' => 0, 'tests' => 0, 'prices' => 0, 'packages' => 0 );
		$test_ids = array();
		$tests    = self::tests();
		$existing = array();

		foreach ( Lab_Tests::all() as $test ) {
			$existing[ mb_strtolower( $test['name'] ) ] = $test['id'];
		}

		foreach ( $tests as $i => $t ) {
			if ( isset( $existing[ mb_strtolower( $t[0] ) ] ) ) {
				$test_ids[ $i ] = $existing[ mb_strtolower( $t[0] ) ];
				continue;
			}

			$id = Lab_Tests::create(
				array(
					'name'        => $t[0],
					'keywords'    => $t[1],
					'category'    => $t[2],
					'test_type'   => $t[3],
					'sample_type' => $t[4],
					'preparation' => $t[5],
					'report_time' => $t[6],
					'description' => $t[8],
					'active'      => 1,
					'is_demo'     => 1,
				)
			);

			if ( ! is_wp_error( $id ) ) {
				$test_ids[ $i ] = (int) $id;
				++$counts['tests'];
			}
		}

		$lab_ids = array();
		$extras  = self::extras();

		foreach ( self::labs() as $l => $lab ) {
			$extra  = $extras[ $l ];
			$lab_id = Labs::create(
				array(
					'name'                => $lab[0],
					'phone'               => '',
					'address'             => $lab[6][0][2],
					'city'                => 'Karachi',
					'area'                => $lab[6][0][1],
					'areas'               => $lab[1],
					'home_collection'     => null === $lab[2] ? 0 : 1,
					'home_collection_fee' => null === $lab[2] ? 0 : $lab[2],
					'open_days'           => implode( ',', array_keys( $extra['visit'] + $extra['home'] ) ),
					'blocked_dates'       => '',
					'latitude'            => $extra['point'][0],
					'longitude'           => $extra['point'][1],
					'share_percent'       => $extra['share'],
					'slot_minutes'        => $extra['slot'],
					'visit_hours'         => Lab_Hours::encode( $extra['visit'] ),
					'home_hours'          => Lab_Hours::encode( $extra['home'] ),
					'active'              => 1,
					'is_demo'             => 1,
				)
			);

			$lab_ids[ $l ] = $lab_id;
			++$counts['labs'];

			Labs::save_centres(
				$lab_id,
				array_map(
					function ( $c, $point ) {
						return array( 'id' => 0, 'name' => $c[0], 'area' => $c[1], 'address' => $c[2], 'phone' => '', 'latitude' => $point[0], 'longitude' => $point[1] );
					},
					$lab[6],
					$extra['centres']
				)
			);

			$indexes = null === $lab[5]
				? array_keys( array_filter( $tests, function ( $t ) {
					return 'pathology' === $t[3];
				} ) )
				: $lab[5];

			foreach ( $indexes as $n => $i ) {
				if ( empty( $test_ids[ $i ] ) ) {
					continue;
				}

				$price = self::round10( $tests[ $i ][7] * $lab[3] );

				// Every other test is on offer, so both cases are visible.
				$original = 0 === $n % 2 ? self::round10( $price / ( 1 - $lab[4] / 100 ) ) : 0;

				Labs::upsert_price(
					$lab_id,
					$test_ids[ $i ],
					array(
						'price'          => $price,
						'original_price' => $original,
						'home_sampling'  => 'radiology' !== $tests[ $i ][3],
						'active'         => 1,
					)
				);
				++$counts['prices'];
			}
		}

		foreach ( self::packages() as $package ) {
			$ids = array_values( array_filter( array_map( function ( $i ) use ( $test_ids ) {
				return isset( $test_ids[ $i ] ) ? $test_ids[ $i ] : 0;
			}, $package[1] ) ) );

			$offers = array();

			foreach ( $package[3] as $l ) {
				if ( empty( $lab_ids[ $l ] ) ) {
					continue;
				}

				$sum = 0;

				foreach ( $package[1] as $i ) {
					$sum += self::round10( $tests[ $i ][7] * self::labs()[ $l ][3] );
				}

				$offers[ $lab_ids[ $l ] ] = array(
					'price'          => self::round10( $sum * 0.7 ),
					'original_price' => self::round10( $sum ),
					'home_sampling'  => 1,
					'active'         => 1,
				);
			}

			$id = Lab_Packages::save(
				0,
				array(
					'name'        => $package[0],
					'description' => $package[2],
					'active'      => 1,
					'is_demo'     => 1,
				),
				$ids,
				$offers
			);

			if ( $id ) {
				++$counts['packages'];
			}
		}

		return $counts;
	}

	/**
	 * Demo labs installed before map points and hours existed (DB 1.3.0):
	 * gives each one still without a map point its demo map points, share,
	 * slot length and hours. Labs an admin has already placed are left alone.
	 *
	 * @return void
	 */
	public static function upgrade_installed() {
		$extras = self::extras();

		foreach ( self::labs() as $l => $lab ) {
			$row = null;

			foreach ( Labs::all() as $candidate ) {
				if ( $candidate['is_demo'] && $candidate['name'] === $lab[0] ) {
					$row = $candidate;
				}
			}

			if ( ! $row || null !== $row['latitude'] ) {
				continue;
			}

			$extra = $extras[ $l ];

			Labs::update(
				$row['id'],
				array(
					'latitude'      => $extra['point'][0],
					'longitude'     => $extra['point'][1],
					'share_percent' => $extra['share'],
					'slot_minutes'  => $extra['slot'],
					'visit_hours'   => Lab_Hours::encode( $extra['visit'] ),
					'home_hours'    => Lab_Hours::encode( $row['home_collection'] ? $extra['home'] : array() ),
				)
			);

			$centres = Labs::centres_for_lab( $row['id'] );
			$rows    = array();

			foreach ( $centres as $i => $centre ) {
				$point  = isset( $extra['centres'][ $i ] ) ? $extra['centres'][ $i ] : null;
				$rows[] = array_merge(
					$centre,
					array(
						'latitude'  => $point ? $point[0] : null,
						'longitude' => $point ? $point[1] : null,
					)
				);
			}

			Labs::save_centres( $row['id'], $rows );
		}
	}

	/**
	 * Removes every demo row: demo labs with their prices, centres and
	 * packages, and demo tests no real lab prices or any order uses.
	 *
	 * @return array Counts { labs, tests }.
	 */
	public static function remove() {
		global $wpdb;

		$lab_ids = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . Labs::table_name() . ' WHERE is_demo = 1' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$counts  = array( 'labs' => count( $lab_ids ), 'tests' => 0 );

		if ( $lab_ids ) {
			$in = implode( ',', $lab_ids );

			// The demo labs' offerings, and demo packages (old single-lab ones
			// at a demo lab included) — real packages other labs offer stay.
			$wpdb->query( 'DELETE FROM ' . Lab_Packages::offers_table_name() . " WHERE lab_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.

			$package_ids = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . Lab_Packages::table_name() . " WHERE is_demo = 1 OR ( legacy_lab = 1 AND lab_id IN ({$in}) )" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.

			foreach ( $package_ids as $package_id ) {
				Lab_Packages::delete( $package_id );
			}
			$wpdb->query( 'DELETE FROM ' . Labs::prices_table_name() . " WHERE lab_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
			$wpdb->query( 'DELETE FROM ' . Labs::centres_table_name() . " WHERE lab_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
			$wpdb->query( 'DELETE FROM ' . Labs::table_name() . " WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		}

		// Demo tests nothing real depends on: no remaining price, package or order item.
		$counts['tests'] = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'DELETE t FROM ' . Lab_Tests::table_name() . ' t
			WHERE t.is_demo = 1
			AND NOT EXISTS ( SELECT 1 FROM ' . Labs::prices_table_name() . ' p WHERE p.test_id = t.id )
			AND NOT EXISTS ( SELECT 1 FROM ' . Lab_Packages::items_table_name() . ' i WHERE i.test_id = t.id )
			AND NOT EXISTS ( SELECT 1 FROM ' . Lab_Orders::items_table_name() . ' o WHERE o.test_id = t.id )' // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
		);

		return $counts;
	}
}

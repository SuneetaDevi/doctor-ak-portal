<?php
/**
 * Lab test categories (Thyroid, Liver, Kidney…).
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Test_Categories
 *
 * The categories tests are grouped by on the public lab-test pages
 * (category chips with counts, /lab-tests/category/{slug}/), slug => label,
 * kept in an option so staff can rename, add or reorder them (Dashboard →
 * Lab Tests → Test catalog). A test stores the slug; renaming a category
 * keeps its slug, so tests and URLs don't break.
 */
class Lab_Test_Categories {

	/**
	 * Option holding slug => label.
	 */
	const OPTION = 'doctor_ak_lab_test_categories';

	/**
	 * The starting list, used until staff edit it.
	 *
	 * @return array slug => label
	 */
	public static function defaults() {
		return array(
			'basic-health'          => __( 'Basic Health Profile', 'doctor-ak-portal' ),
			'thyroid'               => __( 'Thyroid', 'doctor-ak-portal' ),
			'liver'                 => __( 'Liver (LFT)', 'doctor-ak-portal' ),
			'kidney'                => __( 'Kidney', 'doctor-ak-portal' ),
			'diabetes'              => __( 'Diabetes / Sugar', 'doctor-ak-portal' ),
			'vitamins'              => __( 'Vitamins', 'doctor-ak-portal' ),
			'heart-lipid'           => __( 'Heart / Lipid', 'doctor-ak-portal' ),
			'pregnancy'             => __( 'Pregnancy', 'doctor-ak-portal' ),
			'fertility'             => __( 'Fertility', 'doctor-ak-portal' ),
			'infection'             => __( 'Infection & Fever', 'doctor-ak-portal' ),
			'senior-citizen-male'   => __( 'Senior Citizen (Male)', 'doctor-ak-portal' ),
			'senior-citizen-female' => __( 'Senior Citizen (Female)', 'doctor-ak-portal' ),
			'imaging'               => __( 'X-ray & Ultrasound', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Every category, slug => label, in display order.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, null );

		return is_array( $saved ) && ! empty( $saved ) ? $saved : self::defaults();
	}

	/**
	 * Saves the list from the admin textarea: one category per line, as
	 * "Label" (new — slug made from it) or "slug | Label" (keeps its slug).
	 *
	 * @param string $raw Raw textarea text.
	 * @return array|\WP_Error The saved list.
	 */
	public static function save_from_text( $raw ) {
		$list = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$label = sanitize_text_field( isset( $parts[1] ) ? $parts[1] : $parts[0] );
			$slug  = sanitize_title( isset( $parts[1] ) ? $parts[0] : $label );

			if ( '' === $slug || '' === $label ) {
				continue;
			}

			$list[ $slug ] = mb_substr( $label, 0, 60 );
		}

		if ( empty( $list ) ) {
			return new \WP_Error( 'doctor_ak_lab_categories_empty', __( 'Please keep at least one category.', 'doctor-ak-portal' ) );
		}

		update_option( self::OPTION, $list, false );

		return $list;
	}

	/**
	 * Adds categories (from a price import), keeping the existing ones.
	 *
	 * @param array $new slug => label.
	 * @return void
	 */
	public static function add( array $new ) {
		$list = self::all();

		foreach ( $new as $slug => $label ) {
			$slug  = sanitize_title( $slug );
			$label = mb_substr( sanitize_text_field( $label ), 0, 60 );

			if ( '' !== $slug && '' !== $label && ! isset( $list[ $slug ] ) ) {
				$list[ $slug ] = $label;
			}
		}

		update_option( self::OPTION, $list, false );
	}

	/**
	 * The list as editable text, "slug | Label" per line.
	 *
	 * @return string
	 */
	public static function as_text() {
		$lines = array();

		foreach ( self::all() as $slug => $label ) {
			$lines[] = $slug . ' | ' . $label;
		}

		return implode( "\n", $lines );
	}
}

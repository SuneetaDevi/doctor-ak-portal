<?php
/**
 * One look per specialty — its icon and a light colour — shared by the
 * Specialties page, the Video consult view, the home page tiles and the
 * doctor cards.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Specialty_Style
 *
 * A specialty is identified by its lowercase label ("cardiologist") or slug
 * ("ent-specialist"); the body-part group it belongs to picks both the glyph
 * and the tint, so every specialty — including custom ones — gets the same
 * icon and colour everywhere. Tints are CSS classes (`is-tint-rose` …,
 * see doctor-ak-directories.css): light backgrounds with a darker text
 * colour, never colour alone.
 */
class Specialty_Style {

	/**
	 * Label/slug patterns → group. Patterns (not plain substrings) so "ENT"
	 * matches the word and not the "ent" inside "dentist", and "urolog"
	 * isn't found in "neurologist".
	 */
	const GROUPS = array(
		// First, so "Family / Internal Medicine" get their own look rather
		// than the generic one.
		'family|general practi'        => 'family',
		'internal|medicine specialist' => 'internal',
		'cardio'     => 'heart',
		'neuro'      => 'brain',
		'psych'      => 'mind',
		'gastro'     => 'stomach',
		'hepat'      => 'stomach',
		'\bdent'     => 'tooth',
		'ophthal'    => 'eye',
		'orthop'     => 'bone',
		'rheumat'    => 'bone',
		'physio'     => 'bone',
		'pulmon'     => 'lungs',
		'pediatric'  => 'baby',
		'paediatric' => 'baby',
		'obstetric'  => 'women',
		'gyneco'     => 'women',
		'dermat'     => 'skin',
		'plastic'    => 'skin',
		'nephro'     => 'kidney',
		'\burolog'   => 'kidney',
		'\bent\b'    => 'ent',
		'otolaryng'  => 'ent',
		'endocrin'   => 'hormone',
		'diabet'     => 'hormone',
		'nutrition'  => 'hormone',
		'oncolog'    => 'cell',
		'surg'       => 'surgery',
	);

	/**
	 * Group → [ icon, tint ].
	 */
	const LOOK = array(
		'heart'   => array( 'heart', 'rose' ),
		'brain'   => array( 'brain', 'violet' ),
		'mind'    => array( 'brain', 'indigo' ),
		'stomach' => array( 'stomach', 'amber' ),
		'tooth'   => array( 'tooth', 'sky' ),
		'eye'     => array( 'eye', 'teal' ),
		'bone'    => array( 'bone', 'orange' ),
		'lungs'   => array( 'lungs', 'blue' ),
		'baby'    => array( 'baby', 'pink' ),
		'women'   => array( 'baby', 'fuchsia' ),
		'skin'    => array( 'skin', 'lime' ),
		'kidney'  => array( 'kidney', 'cyan' ),
		'ent'      => array( 'ent', 'emerald' ),
		'hormone'  => array( 'hormone', 'yellow' ),
		'cell'     => array( 'cell', 'purple' ),
		'surgery'  => array( 'surgery', 'slate' ),
		'family'   => array( 'family', 'teal' ),
		'internal' => array( 'internal', 'blue' ),
		'general'  => array( 'stethoscope', 'green' ),
	);

	/**
	 * Glyphs (20×20, stroked).
	 */
	const ICONS = array(
		'heart'       => '<path d="M10 16.2S3.8 12.4 3.8 8.1A3.1 3.1 0 0 1 10 6.3a3.1 3.1 0 0 1 6.2 1.8c0 4.3-6.2 8.1-6.2 8.1z"/>',
		'brain'       => '<path d="M9.2 4.2a2 2 0 0 0-3.4 1.2 2 2 0 0 0-.9 3.3 2 2 0 0 0 1 3.2 2 2 0 0 0 3.3 1.4z"/><path d="M10.8 4.2a2 2 0 0 1 3.4 1.2 2 2 0 0 1 .9 3.3 2 2 0 0 1-1 3.2 2 2 0 0 1-3.3 1.4z"/><path d="M10 4.2v11.6"/>',
		'stomach'     => '<path d="M7.5 3.8v3.9c0 2.3 1.5 3.3 3.2 3.6 1.9.3 2.9 1.2 2.9 2.6a2.6 2.6 0 0 1-5.2.2"/><path d="M5.6 3.8h3.8"/>',
		'tooth'       => '<path d="M6.4 3.8c1.1 0 1.4.6 3.6.6s2.5-.6 3.6-.6c.9 0 1.4.9 1.4 2.3 0 1.8-.9 2.7-1.3 4.8-.3 1.7-.5 4.2-1.6 4.2-.9 0-.9-2.1-1.2-3.6-.2-.8-.5-1.2-.9-1.2s-.7.4-.9 1.2c-.3 1.5-.3 3.6-1.2 3.6-1.1 0-1.3-2.5-1.6-4.2C5.9 8.8 5 7.9 5 6.1c0-1.4.5-2.3 1.4-2.3z"/>',
		'eye'         => '<path d="M2.5 10S5.6 5.5 10 5.5 17.5 10 17.5 10 14.4 14.5 10 14.5 2.5 10 2.5 10z"/><circle cx="10" cy="10" r="2.2"/>',
		'bone'        => '<path d="M7 13l6-6"/><circle cx="5.6" cy="14.4" r="2.1"/><circle cx="14.4" cy="5.6" r="2.1"/>',
		'lungs'       => '<path d="M10 3.5v6.2"/><path d="M10 9.7c0-1.2-.9-2-2-2-2 0-3.5 2.6-3.5 5.4 0 2 .6 3.4 1.8 3.4 1.4 0 3.7-1.3 3.7-3.2z"/><path d="M10 9.7c0-1.2.9-2 2-2 2 0 3.5 2.6 3.5 5.4 0 2-.6 3.4-1.8 3.4-1.4 0-3.7-1.3-3.7-3.2z"/>',
		'baby'        => '<circle cx="10" cy="6.8" r="3.4"/><path d="M8.7 6.2h.01M11.3 6.2h.01"/><path d="M4.6 16.8c.8-2.7 2.9-4.3 5.4-4.3s4.6 1.6 5.4 4.3"/>',
		'skin'        => '<path d="M10 3.4s4.4 4.6 4.4 7.3a4.4 4.4 0 0 1-8.8 0C5.6 8 10 3.4 10 3.4z"/><path d="M8.4 11.2h.01M10.6 12.8h.01"/>',
		'kidney'      => '<path d="M8.2 4.2c2.2 0 3.8 2.2 3.8 5.6s-1.6 6-3.8 6-3.4-2-3.4-5.7 1.2-5.9 3.4-5.9z"/><path d="M12 9.8h3.6"/>',
		'stethoscope' => '<path d="M5.6 3.4v3.9a3 3 0 0 0 6 0V3.4"/><path d="M4.2 3.4h2.6M10.4 3.4H13"/><path d="M8.6 10.3v1.9a3.6 3.6 0 0 0 7.2 0v-1.4"/><circle cx="15.8" cy="9" r="1.6"/>',
		// Ear, drop, ribbon, scalpel, house-with-heart, clipboard-with-cross:
		// so specialties that used to share the stethoscope read differently.
		'ent'         => '<path d="M6.2 8.2a3.8 3.8 0 1 1 7.6 0c0 2.2-1.6 2.9-2.2 4.2-.5 1.1-.6 3.8-3 3.8a2 2 0 0 1-2-1.8"/><path d="M8.4 8.4a1.6 1.6 0 1 1 3.2 0c0 .9-.8 1.3-.8 2.1"/>',
		'hormone'     => '<path d="M10 3.2s4.8 5 4.8 8.2a4.8 4.8 0 0 1-9.6 0C5.2 8.2 10 3.2 10 3.2z"/><path d="M8 12.2a2 2 0 0 0 2 1.8"/>',
		'cell'        => '<path d="M10 9.6C8.4 7.8 7.4 6.4 7.4 5a2.6 2.6 0 0 1 5.2 0c0 1.4-1 2.8-2.6 4.6z"/><path d="M10 9.6l-3.6 6.6M10 9.6l3.6 6.6"/>',
		'surgery'     => '<path d="M3.5 16.5l7.8-7.8"/><path d="M11.3 8.7l3.4-3.4a1.6 1.6 0 0 1 2.3 2.3l-5.2 4.7z"/>',
		'family'      => '<path d="M3.8 9.2L10 4l6.2 5.2"/><path d="M5.4 8v8h9.2V8"/><path d="M10 14.2s-2-1.3-2-2.6a1 1 0 0 1 2-.4 1 1 0 0 1 2 .4c0 1.3-2 2.6-2 2.6z"/>',
		'internal'    => '<rect x="5" y="4" width="10" height="13" rx="1.5"/><path d="M8 4V3h4v1"/><path d="M10 8.2v4.6M7.7 10.5h4.6"/>',
	);

	/**
	 * Loads the shared specialty styles (tints, tiles, the Area step).
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_style( 'doctor-ak-portal-specialties', DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-specialties.css', array(), Assets::version( 'assets/css/doctor-ak-specialties.css' ) );
	}

	/**
	 * The group a specialty belongs to.
	 *
	 * @param string $specialty Label or slug.
	 * @return string
	 */
	public static function group( $specialty ) {
		$key = mb_strtolower( str_replace( '-', ' ', (string) $specialty ) );

		foreach ( self::GROUPS as $pattern => $group ) {
			if ( preg_match( '/' . $pattern . '/u', $key ) ) {
				return $group;
			}
		}

		return 'general';
	}

	/**
	 * The specialty's glyph as inline SVG.
	 *
	 * @param string $specialty Label or slug.
	 * @return string
	 */
	public static function icon( $specialty ) {
		$name = self::LOOK[ self::group( $specialty ) ][0];

		return '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::ICONS[ $name ] . '</svg>';
	}

	/**
	 * The specialty's tint name (rose, violet, amber …).
	 *
	 * @param string $specialty Label or slug.
	 * @return string
	 */
	public static function tint( $specialty ) {
		return self::LOOK[ self::group( $specialty ) ][1];
	}

	/**
	 * CSS class for the tint, e.g. "is-tint-rose".
	 *
	 * @param string $specialty Label or slug.
	 * @return string
	 */
	public static function tint_class( $specialty ) {
		return 'is-tint-' . self::tint( $specialty );
	}
}

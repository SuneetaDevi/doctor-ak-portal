<?php
/**
 * Clean doctor names: no title prefixes ("Dr.", "Prof Dr", …) and no PMDC
 * numbers inside the name.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Doctor_Name
 *
 * The site adds "Dr." in front of every doctor's name itself, so names that
 * were typed with a title ("Dr. Sana", "Prof Dr Ali", "Assistant Professor
 * Dr. …") showed as "Dr. Dr. Sana". Titles are stripped:
 *
 * - on save, for doctor accounts (first/last/display name and nickname);
 * - on display, for doctor accounts' first/last name (what nearly every
 *   name in the plugin is built from), until the stored data is cleaned
 *   (see tools/cleanup/doctor-names.php — a dry-run report).
 *
 * A PMDC number written into the name ("Sana Younus PMDC # 57257-S") is
 * also taken out of the name on save and stored in the PMDC field when that
 * field is empty.
 */
class Doctor_Name {

	/**
	 * One leading title, optionally followed by "." — repeated as needed.
	 */
	const TITLE_PATTERN = '/^\s*(?:(?:assistant|associate|asst\.?|assoc\.?)\s+)?(?:prof(?:essor)?\.?|dr\.?|doctor)(?=\s|\.|$)\.?\s*/iu';

	/**
	 * A PMDC reference inside a name: "PMDC # 57257-S", "(PMDC No. 1234-P)".
	 */
	const PMDC_PATTERN = '/[\(\[]?\s*\bP\.?\s*M\.?\s*D\.?\s*C\.?\s*(?:no\.?|number|reg(?:istration)?\.?)?\s*[:#.\-]?\s*([0-9]{2,7}\s*-?\s*[A-Za-z]?)\s*[\)\]]?/iu';

	/**
	 * Per-request guard against recursion in the meta filter.
	 *
	 * @var bool
	 */
	private static $reading = false;

	/**
	 * Removes leading titles from a name: "Prof Dr. Sana Younus" → "Sana Younus".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function strip_title( $name ) {
		$name = (string) $name;
		$prev = null;

		while ( $prev !== $name ) {
			$prev = $name;
			$name = preg_replace( self::TITLE_PATTERN, '', $name );
		}

		return trim( preg_replace( '/\s{2,}/', ' ', $name ) );
	}

	/**
	 * Splits a PMDC number out of a name.
	 *
	 * @param string $name Name.
	 * @return array { name: string, pmdc: string } — pmdc '' when none.
	 */
	public static function extract_pmdc( $name ) {
		$name = (string) $name;
		$pmdc = '';

		if ( preg_match( self::PMDC_PATTERN, $name, $m ) ) {
			$pmdc = strtoupper( preg_replace( '/\s+/', '', $m[1] ) );
			$name = preg_replace( self::PMDC_PATTERN, ' ', $name, 1 );
		}

		$name = trim( preg_replace( '/\s{2,}/', ' ', trim( $name, " \t\n\r\0\x0B,-–" ) ) );

		return array(
			'name' => $name,
			'pmdc' => $pmdc,
		);
	}

	/**
	 * Fully cleaned display form of a doctor's name (no titles, no PMDC).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function clean( $name ) {
		return self::strip_title( self::extract_pmdc( $name )['name'] );
	}

	/**
	 * Whether a user ID belongs to a doctor (read straight from the
	 * capabilities meta, so it doesn't go back through our own filter).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function is_doctor( $user_id ) {
		global $wpdb;

		static $cache = array();

		$user_id = (int) $user_id;

		if ( ! isset( $cache[ $user_id ] ) ) {
			$caps               = get_metadata_raw( 'user', $user_id, $wpdb->get_blog_prefix() . 'capabilities', true );
			$cache[ $user_id ] = is_array( $caps ) && ! empty( $caps[ Roles::DOCTOR_ROLE ] );
		}

		return $cache[ $user_id ];
	}

	/**
	 * 'get_user_metadata': doctors' first/last names come back without
	 * titles or PMDC numbers.
	 *
	 * @param mixed  $value     Short-circuit value (null = not short-circuited).
	 * @param int    $object_id User ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Single value requested.
	 * @return mixed
	 */
	public static function filter_meta( $value, $object_id, $meta_key, $single ) {
		if ( null !== $value || self::$reading || ! in_array( $meta_key, array( 'first_name', 'last_name' ), true ) || ! function_exists( 'get_metadata_raw' ) ) {
			return $value;
		}

		self::$reading = true;
		$is_doctor     = self::is_doctor( $object_id );
		$raw           = $is_doctor ? get_metadata_raw( 'user', $object_id, $meta_key, $single ) : null;
		self::$reading = false;

		if ( ! $is_doctor || null === $raw ) {
			return $value;
		}

		$clean = 'first_name' === $meta_key
			? function ( $v ) {
				return is_string( $v ) ? self::clean( $v ) : $v;
			}
			: function ( $v ) {
				return is_string( $v ) ? self::extract_pmdc( $v )['name'] : $v;
			};

		// With $single, get_metadata() expects the value itself; otherwise a list.
		return $single ? array( $clean( $raw ) ) : array_map( $clean, (array) $raw );
	}

	/**
	 * 'insert_user_meta': strips titles/PMDC from a doctor's first/last name
	 * and nickname on save (and moves a PMDC number into the PMDC field).
	 *
	 * @param array    $meta     Meta to be saved.
	 * @param \WP_User $user     User object.
	 * @param bool     $update   Whether this is an update.
	 * @param array    $userdata Raw data passed to wp_insert_user().
	 * @return array
	 */
	public static function filter_insert_meta( $meta, $user, $update, $userdata = array() ) {
		if ( ! self::saving_doctor( $user, $userdata ) ) {
			return $meta;
		}

		$found_pmdc = '';

		foreach ( array( 'first_name', 'last_name', 'nickname' ) as $key ) {
			if ( isset( $meta[ $key ] ) && is_string( $meta[ $key ] ) ) {
				$split = self::extract_pmdc( $meta[ $key ] );

				if ( '' !== $split['pmdc'] && '' === $found_pmdc ) {
					$found_pmdc = $split['pmdc'];
				}

				$meta[ $key ] = 'last_name' === $key ? $split['name'] : self::strip_title( $split['name'] );
			}
		}

		if ( '' !== $found_pmdc && $user instanceof \WP_User && $user->ID > 0 && '' === (string) get_metadata_raw( 'user', $user->ID, Pmdc::META_NUMBER, true ) ) {
			update_user_meta( $user->ID, Pmdc::META_NUMBER, $found_pmdc );
		}

		return $meta;
	}

	/**
	 * 'wp_pre_insert_user_data': strips titles/PMDC from a doctor's display name.
	 *
	 * @param array $data     User table data.
	 * @param bool  $update   Whether this is an update.
	 * @param int   $user_id  User ID (null on insert in older WP).
	 * @param array $userdata Raw data passed to wp_insert_user().
	 * @return array
	 */
	public static function filter_insert_data( $data, $update, $user_id = null, $userdata = array() ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : null;

		if ( isset( $data['display_name'] ) && self::saving_doctor( $user, (array) $userdata ) ) {
			$data['display_name'] = self::clean( $data['display_name'] );
		}

		return $data;
	}

	/**
	 * Whether the account being saved is (or is becoming) a doctor.
	 *
	 * @param \WP_User|null $user     Existing user, if any.
	 * @param array         $userdata Raw wp_insert_user() data.
	 * @return bool
	 */
	private static function saving_doctor( $user, array $userdata ) {
		if ( isset( $userdata['role'] ) && '' !== (string) $userdata['role'] ) {
			return Roles::DOCTOR_ROLE === $userdata['role'];
		}

		return $user instanceof \WP_User && in_array( Roles::DOCTOR_ROLE, (array) $user->roles, true );
	}
}

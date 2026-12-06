<?php
/**
 * Where lab-test patients are and where the labs are: the cities and areas
 * with partner labs, the patient's chosen location, and distances.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Geo
 *
 * Booking starts with the patient's location: a city (required) and,
 * optionally, an area. Cities are those of bookable labs; a city's areas
 * are the admin's Settings → Locations areas for it plus the areas labs and
 * their collection centres name.
 *
 * The choice lives in the `dak_lab_loc` cookie as "city~area" (slugs only —
 * readable by the page script, as pages are cached). A patient who shares
 * their device location keeps the coordinates in the browser only
 * (sessionStorage); they are never sent here.
 *
 * Distances are straight-line (haversine) from the patient's point to a
 * lab's nearest point — its main address or a collection centre, wherever
 * an admin has entered map coordinates. Without a device location, an
 * area's point is the middle of the labs and centres the admin placed in
 * it, so choosing an area still gives approximate distances. No geocoding
 * service is used.
 */
class Lab_Geo {

	const COOKIE = 'dak_lab_loc';

	/**
	 * A city or area name as a slug.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function key( $name ) {
		return sanitize_title( (string) $name );
	}

	/**
	 * Straight-line distance between two points, km.
	 *
	 * @param float $lat1 Latitude.
	 * @param float $lng1 Longitude.
	 * @param float $lat2 Latitude.
	 * @param float $lng2 Longitude.
	 * @return float
	 */
	public static function distance_km( $lat1, $lng1, $lat2, $lng2 ) {
		$to_rad = M_PI / 180;
		$d_lat  = ( $lat2 - $lat1 ) * $to_rad;
		$d_lng  = ( $lng2 - $lng1 ) * $to_rad;
		$a      = sin( $d_lat / 2 ) ** 2 + cos( $lat1 * $to_rad ) * cos( $lat2 * $to_rad ) * sin( $d_lng / 2 ) ** 2;

		return 6371 * 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
	}

	/**
	 * A lab's places on the map: its main address and each centre with
	 * coordinates.
	 *
	 * @param array $lab     Lab.
	 * @param array $centres Its centres (Labs::centres_for_lab()).
	 * @return array List of { lat, lng, name }.
	 */
	public static function lab_points( array $lab, array $centres = array() ) {
		$points = array();

		if ( null !== $lab['latitude'] && null !== $lab['longitude'] ) {
			$points[] = array(
				'lat'  => (float) $lab['latitude'],
				'lng'  => (float) $lab['longitude'],
				'name' => $lab['name'],
			);
		}

		foreach ( $centres as $centre ) {
			if ( isset( $centre['latitude'], $centre['longitude'] ) && null !== $centre['latitude'] && null !== $centre['longitude'] ) {
				$points[] = array(
					'lat'  => (float) $centre['latitude'],
					'lng'  => (float) $centre['longitude'],
					'name' => $centre['name'],
				);
			}
		}

		return $points;
	}

	/**
	 * Cities with bookable labs, by name, with their areas.
	 *
	 * @return array key => { key, name, labs: int[], areas: [ { key, name, lat|null, lng|null } ] }.
	 */
	public static function cities() {
		static $cities = null;

		if ( null !== $cities ) {
			return $cities;
		}

		$cities = array();

		foreach ( Lab_Catalog::labs() as $lab ) {
			$key = self::key( $lab['city'] );

			if ( '' === $key ) {
				continue;
			}

			if ( ! isset( $cities[ $key ] ) ) {
				$cities[ $key ] = array(
					'key'    => $key,
					'name'   => $lab['city'],
					'labs'   => array(),
					'areas'  => array(),
					'points' => array(),
				);
			}

			$cities[ $key ]['labs'][] = $lab['id'];

			foreach ( $lab['areas'] as $area ) {
				self::add_area( $cities[ $key ], $area );
			}

			// Where the admin placed the lab and its centres: each point counts
			// towards the area it's in.
			if ( null !== $lab['latitude'] && null !== $lab['longitude'] ) {
				foreach ( $lab['areas'] as $area ) {
					if ( false !== mb_stripos( $lab['address'], $area ) ) {
						$cities[ $key ]['points'][ self::key( $area ) ][] = array( (float) $lab['latitude'], (float) $lab['longitude'] );
					}
				}
			}

			foreach ( $lab['centres'] as $centre ) {
				if ( '' === $centre['area'] ) {
					continue;
				}

				self::add_area( $cities[ $key ], $centre['area'] );

				if ( null !== $centre['latitude'] && null !== $centre['longitude'] ) {
					$cities[ $key ]['points'][ self::key( $centre['area'] ) ][] = array( (float) $centre['latitude'], (float) $centre['longitude'] );
				}
			}
		}

		// The admin's own area list for each city (Settings → Locations).
		foreach ( Locations::get_all() as $country ) {
			foreach ( isset( $country['cities'] ) ? (array) $country['cities'] : array() as $city ) {
				$key = self::key( isset( $city['name'] ) ? $city['name'] : '' );

				if ( ! isset( $cities[ $key ] ) ) {
					continue;
				}

				foreach ( isset( $city['areas'] ) ? (array) $city['areas'] : array() as $area ) {
					self::add_area( $cities[ $key ], is_array( $area ) ? ( isset( $area['name'] ) ? $area['name'] : '' ) : $area );
				}
			}
		}

		foreach ( $cities as $key => $city ) {
			foreach ( $city['areas'] as $area_key => $area ) {
				$points = isset( $city['points'][ $area_key ] ) ? $city['points'][ $area_key ] : array();

				if ( $points ) {
					$cities[ $key ]['areas'][ $area_key ]['lat'] = round( array_sum( array_column( $points, 0 ) ) / count( $points ), 6 );
					$cities[ $key ]['areas'][ $area_key ]['lng'] = round( array_sum( array_column( $points, 1 ) ) / count( $points ), 6 );
				}
			}

			uasort(
				$cities[ $key ]['areas'],
				function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);

			unset( $cities[ $key ]['points'] );
		}

		uasort(
			$cities,
			function ( $a, $b ) {
				return count( $b['labs'] ) - count( $a['labs'] ) ?: strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $cities;
	}

	/**
	 * Adds an area to a city (once).
	 *
	 * @param array  $city City (by reference).
	 * @param string $name Area name.
	 * @return void
	 */
	private static function add_area( array &$city, $name ) {
		$name = trim( (string) $name );
		$key  = self::key( $name );

		if ( '' !== $key && ! isset( $city['areas'][ $key ] ) ) {
			$city['areas'][ $key ] = array(
				'key'  => $key,
				'name' => $name,
				'lat'  => null,
				'lng'  => null,
			);
		}
	}

	/**
	 * The patient's chosen location (from the cookie), checked against the
	 * cities with labs.
	 *
	 * @return array|null { city: key, area: key|'' , city_name, area_name, area_point: [lat,lng]|null }.
	 */
	public static function current() {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		return self::parse( $raw );
	}

	/**
	 * A "city~area" value checked against the cities with labs.
	 *
	 * @param string $raw Value.
	 * @return array|null See current().
	 */
	public static function parse( $raw ) {
		if ( ! preg_match( '/^([a-z0-9-]{1,100})(?:~([a-z0-9-]{0,100}))?$/', (string) $raw, $m ) ) {
			return null;
		}

		$cities = self::cities();

		if ( ! isset( $cities[ $m[1] ] ) ) {
			return null;
		}

		$city = $cities[ $m[1] ];
		$area = isset( $m[2] ) && isset( $city['areas'][ $m[2] ] ) ? $city['areas'][ $m[2] ] : null;

		return array(
			'city'       => $city['key'],
			'area'       => $area ? $area['key'] : '',
			'city_name'  => $city['name'],
			'area_name'  => $area ? $area['name'] : '',
			'area_point' => $area && null !== $area['lat'] ? array( $area['lat'], $area['lng'] ) : null,
		);
	}

	/**
	 * "Clifton, Karachi" / "Karachi".
	 *
	 * @param array $location See current().
	 * @return string
	 */
	public static function label( array $location ) {
		return implode( ', ', array_filter( array( $location['area_name'], $location['city_name'] ) ) );
	}

	/**
	 * Whether a lab is in a city.
	 *
	 * @param array  $lab      Lab.
	 * @param string $city_key City key.
	 * @return bool
	 */
	public static function in_city( array $lab, $city_key ) {
		return self::key( $lab['city'] ) === (string) $city_key;
	}

	/**
	 * Whether a lab says it collects at home in an area: true when it lists
	 * no areas (whole city) or lists this one; null when no area is known.
	 *
	 * @param array  $lab      Lab.
	 * @param string $area_key Area key ('' = unknown).
	 * @return bool|null
	 */
	public static function serves_area( array $lab, $area_key ) {
		if ( '' === (string) $area_key ) {
			return null;
		}

		if ( empty( $lab['areas'] ) ) {
			return true;
		}

		return in_array( (string) $area_key, array_map( array( __CLASS__, 'key' ), $lab['areas'] ), true );
	}

	/**
	 * The cities and areas for the page script.
	 *
	 * @return array List of { key, name, labs, areas: [ { key, name, lat, lng } ] }.
	 */
	public static function script_data() {
		$out = array();

		foreach ( self::cities() as $city ) {
			$city['areas'] = array_values( $city['areas'] );
			$out[]         = $city;
		}

		return $out;
	}
}

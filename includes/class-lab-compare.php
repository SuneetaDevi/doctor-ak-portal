<?php
/**
 * The lab comparison for a cart: every lab in the patient's city that can
 * take it, side by side — price, distance, rating, home collection and
 * the next free time.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Compare
 *
 * build() prices the whole cart at each lab in the chosen city (with a
 * health package, only the labs offering it, each at its own package
 * price). Labs offering
 * everything come first, cheapest first; labs missing something follow,
 * with what they're missing — they can't be chosen for this cart.
 *
 * Distance is from the patient's area (its point — see Lab_Geo) to the
 * lab's nearest place; the page script replaces it with the distance from
 * the device location when the patient shares it. Prices here are for
 * display — checkout prices the cart again.
 */
class Lab_Compare {

	/**
	 * The comparison.
	 *
	 * @param array      $cart     Lab_Cart cart.
	 * @param array|null $location Lab_Geo::current().
	 * @return array {
	 *     quote:    Lab_Cart::quote() (the cart, its lines and package),
	 *     rows:     list of rows (see row()),
	 *     covering: how many labs can take the whole cart,
	 *     chosen:   the lab already in the cart if it can take it, else 0,
	 *     outside:  true when only a package's lab outside the city fits,
	 * }
	 */
	public static function build( array $cart, $location ) {
		$quote   = Lab_Cart::quote( $cart );
		$package = $quote['package'];
		$tests   = array();
		$rows    = array();

		foreach ( $quote['tests'] as $line ) {
			$test = Lab_Catalog::test( $line['id'] );

			if ( $test ) {
				$tests[ $test['id'] ] = $test;
			}
		}

		$labs    = Lab_Catalog::labs();
		$reviews = Lab_Reviews::summaries( array_keys( $labs ) );
		$point   = $location && $location['area_point'] ? $location['area_point'] : null;
		$area    = $location ? $location['area'] : '';
		$outside = false;

		// A package: the labs offering it in the city — or, when none there
		// does, every lab offering it (marked as outside the city).
		if ( $package ) {
			$in_city = array_filter(
				array_keys( $package['offers'] ),
				function ( $lab_id ) use ( $labs, $location ) {
					return isset( $labs[ $lab_id ] ) && ( ! $location || Lab_Geo::in_city( $labs[ $lab_id ], $location['city'] ) );
				}
			);
			$outside = $location && ! $in_city;
		}

		foreach ( $labs as $lab ) {
			$pack_here = null;

			if ( $package ) {
				$pack_here = Lab_Catalog::package_at( $package, $lab['id'] );

				if ( ! $pack_here || ( ! $outside && $location && ! Lab_Geo::in_city( $lab, $location['city'] ) ) ) {
					continue;
				}
			} elseif ( $location && ! Lab_Geo::in_city( $lab, $location['city'] ) ) {
				continue;
			}

			if ( ! $package && empty( $tests ) ) {
				continue;
			}

			$row = self::row( $lab, $tests, $pack_here, isset( $reviews[ $lab['id'] ] ) ? $reviews[ $lab['id'] ] : null, $point, $area, ! empty( $quote['custom'] ) );

			// A lab offering none of these tests isn't part of the choice.
			if ( ! $package && count( $row['missing'] ) === count( $tests ) ) {
				continue;
			}

			$rows[] = $row;
		}

		usort(
			$rows,
			function ( $a, $b ) {
				if ( $a['covers'] !== $b['covers'] ) {
					return $a['covers'] ? -1 : 1;
				}

				if ( ! $a['covers'] ) {
					return count( $a['missing'] ) - count( $b['missing'] ) ?: strcasecmp( $a['name'], $b['name'] );
				}

				return $a['subtotal'] === $b['subtotal'] ? strcasecmp( $a['name'], $b['name'] ) : ( $a['subtotal'] < $b['subtotal'] ? -1 : 1 );
			}
		);

		$covering = array_values(
			array_filter(
				$rows,
				function ( $row ) {
					return $row['covers'];
				}
			)
		);

		// Best price / nearest / top rated, when there's a choice to make.
		if ( count( $covering ) > 1 ) {
			$rows = self::badge( $rows, 'cheapest', 'subtotal', false );
			$rows = self::badge( $rows, 'nearest', 'distance', false );
			$rows = self::badge( $rows, 'top', 'rating_average', true );
		}

		$chosen = 0;

		foreach ( $covering as $row ) {
			if ( (int) $quote['cart']['lab'] === $row['id'] && ( ( $package && ! empty( $quote['package_chosen'] ) ) || (int) $cart['lab'] === $row['id'] ) ) {
				$chosen = $row['id'];
			}
		}

		return array(
			'quote'    => $quote,
			'rows'     => $rows,
			'covering' => count( $covering ),
			'chosen'   => $chosen,
			'outside'  => $outside,
		);
	}

	/**
	 * One lab's column.
	 *
	 * @param array      $lab     Lab (Lab_Catalog::lab()).
	 * @param array      $tests   test_id => catalog test, outside the package.
	 * @param array|null $package Package in the cart, at this lab (its price here).
	 * @param array|null $rating  { average, count } or null.
	 * @param array|null $point   [ lat, lng ] of the patient's area.
	 * @param string     $area    The patient's area key ('' unknown).
	 * @param bool       $custom  The patient chose to book the single tests as a custom package (Lab_Bundles).
	 * @return array
	 */
	private static function row( array $lab, array $tests, $package, $rating, $point, $area, $custom = false ) {
		$subtotal = $package ? (float) $package['price'] : 0.0;
		$original = $package ? max( (float) $package['original_price'], (float) $package['price'] ) : 0.0;
		$home     = $lab['home'] && ( ! $package || $package['home_sampling'] );
		$missing  = array();
		$prices   = array(); // test_id => price here, for the custom-package discount.

		foreach ( $tests as $test ) {
			$offer = Lab_Cart::offer( $test, $lab['id'] );

			if ( ! $offer ) {
				$missing[] = $test['name'];
				continue;
			}

			$prices[ $test['id'] ] = (float) $offer['price'];
			$original             += max( (float) $offer['original_price'], (float) $offer['price'] );
			$home                  = $home && $offer['home_sampling'];
		}

		// The whole cart at this lab: its single tests as the custom package
		// the patient chose (only when it can take them all — otherwise it
		// can't be chosen).
		$deal      = Lab_Bundles::apply( $custom && empty( $missing ) ? $prices : array() );
		$subtotal += empty( $missing ) ? array_sum( $deal['prices'] ) : array_sum( $prices );

		$home    = $home && ! empty( Lab_Hours::for_method( $lab, Lab_Hours::HOME ) );
		$points  = Lab_Geo::lab_points( $lab, $lab['centres'] );

		// The areas it has a branch in (main address, then centres): it's
		// listed under the patient's own area when it has a branch there.
		$branches = array_filter( array( $lab['area'] ) );
		$search   = array( $lab['name'], $lab['city'], $lab['address'], $lab['area'] );

		foreach ( $lab['centres'] as $centre ) {
			$branches[] = $centre['area'];
			$search[]   = $centre['name'] . ' ' . $centre['area'] . ' ' . $centre['address'];
		}

		$branches = array_values( array_unique( array_filter( array_map( 'trim', $branches ) ) ) );
		$group    = '' !== $lab['area'] ? $lab['area'] : ( $branches ? $branches[0] : '' );

		foreach ( $branches as $branch ) {
			if ( '' !== $area && Lab_Geo::key( $branch ) === $area ) {
				$group = $branch;
				break;
			}
		}
		$visit   = Lab_Hours::next_available( $lab, Lab_Hours::VISIT );
		$at_home = $home ? Lab_Hours::next_available( $lab, Lab_Hours::HOME ) : null;

		return array(
			'id'             => $lab['id'],
			'name'           => $lab['name'],
			'logo_url'       => $lab['logo_url'],
			'place'          => Labs::place_label( $lab ),
			'area_group'     => $group,
			'other_areas'    => array_values( array_diff( $branches, array( $group ) ) ),
			'search'         => mb_strtolower( implode( ' ', array_merge( $search, $lab['areas'] ) ) ),
			'centres'        => count( $lab['centres'] ),
			'url'            => Lab_Pages::url( $lab['id'] ),
			'covers'         => empty( $missing ),
			'missing'        => $missing,
			'subtotal'       => $subtotal,
			'savings'        => max( 0.0, $original - $subtotal ),
			// Custom package (Lab_Bundles): its discount here and what it saves.
			'bundle_percent' => $deal['percent'],
			'bundle_saving'  => $deal['saving'],
			// This lab's own price for the package (and its "was" price).
			'package_price'    => $package ? (float) $package['price'] : null,
			'package_original' => $package ? (float) $package['original_price'] : 0.0,
			'home'           => $home,
			'home_fee'       => (float) $lab['home_collection_fee'],
			'serves_area'    => $home ? Lab_Geo::serves_area( $lab, $area ) : null,
			'visit_next'     => $visit ? $visit['label'] : '',
			'home_next'      => $at_home ? $at_home['label'] : '',
			'visit_hours'    => Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::VISIT ) ),
			'home_hours'     => $home ? Lab_Hours::summary_lines( Lab_Hours::for_method( $lab, Lab_Hours::HOME ) ) : array(),
			'rating_average' => $rating ? $rating['average'] : null,
			'rating_count'   => $rating ? $rating['count'] : 0,
			'points'         => $points,
			'distance'       => $point && $points ? self::nearest( $points, $point ) : null,
			'badges'         => array(),
		);
	}

	/**
	 * The distance to the nearest of a lab's places, km (1 decimal).
	 *
	 * @param array $points Lab_Geo::lab_points().
	 * @param array $from   [ lat, lng ].
	 * @return float
	 */
	public static function nearest( array $points, array $from ) {
		$best = null;

		foreach ( $points as $p ) {
			$d    = Lab_Geo::distance_km( $from[0], $from[1], $p['lat'], $p['lng'] );
			$best = null === $best || $d < $best ? $d : $best;
		}

		return round( (float) $best, 1 );
	}

	/**
	 * Marks the best covering row by a field (ties: the first).
	 *
	 * @param array  $rows    Rows.
	 * @param string $badge   Badge slug.
	 * @param string $field   Field to compare (null values skipped).
	 * @param bool   $highest Highest wins (else lowest).
	 * @return array
	 */
	private static function badge( array $rows, $badge, $field, $highest ) {
		$best = null;

		foreach ( $rows as $i => $row ) {
			if ( ! $row['covers'] || null === $row[ $field ] ) {
				continue;
			}

			if ( null === $best || ( $highest ? $row[ $field ] > $rows[ $best ][ $field ] : $row[ $field ] < $rows[ $best ][ $field ] ) ) {
				$best = $i;
			}
		}

		if ( null !== $best ) {
			$rows[ $best ]['badges'][] = $badge;
		}

		return $rows;
	}
}

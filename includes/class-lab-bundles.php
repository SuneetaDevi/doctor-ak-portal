<?php
/**
 * "Build your own package": a discount for booking several single tests
 * at the same lab — e.g. 3 tests 5% off, 5 tests 10% off.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Bundles
 *
 * The tiers are clinic-wide (Lab Tests → Labs → Booking settings). What
 * counts: the single tests booked at one lab in one booking — a health
 * package's tests never do (the package is already discounted), and tests
 * at another lab count towards that lab's own tier. The best tier reached
 * takes its percentage off each of those tests' current price at that lab
 * (on top of any offer the lab already runs), rounded to whole rupees per
 * test, so every stored line price, the order total, the platform's share
 * and the lab's share all follow from the discounted prices — the discount
 * is shared in proportion, the same as the price itself.
 *
 * Never applied by itself: the patient chooses it — "Build your own
 * package" under Health packages on the lab-tests page (or "Book as a
 * custom package" in their cart) switches the cart's `custom` flag on
 * (Lab_Cart), and only then do Lab_Cart::quote() (each lab in the cart),
 * Lab_Compare (each lab's column), Lab_Bookings::place() (through the
 * quote) and Lab_Group_Bookings::book() with `bundle` (several labs from
 * the public checkout) price the single tests with it. The page scripts
 * get the same tiers (script_data()) and the same rounding.
 */
class Lab_Bundles {

	const OPTION_ENABLED = 'doctor_ak_lab_bundles_enabled';
	const OPTION_TIERS   = 'doctor_ak_lab_bundle_tiers';

	/** At most this many tiers. */
	const MAX_TIERS = 4;

	/** Fewest tests a tier can start at, and the largest discount allowed. */
	const MIN_TESTS   = 2;
	const MAX_PERCENT = 50;

	/**
	 * The tiers used until the clinic sets its own.
	 *
	 * @return array List of { min, percent }.
	 */
	public static function default_tiers() {
		return array(
			array(
				'min'     => 3,
				'percent' => 5,
			),
			array(
				'min'     => 5,
				'percent' => 10,
			),
		);
	}

	/**
	 * Whether the discount is offered at all.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return '1' === (string) get_option( self::OPTION_ENABLED, '1' ) && ! empty( self::tiers() );
	}

	/**
	 * The tiers, fewest tests first.
	 *
	 * @return array List of { min, percent }.
	 */
	public static function tiers() {
		$saved = get_option( self::OPTION_TIERS, null );

		return self::clean_tiers( is_array( $saved ) ? $saved : self::default_tiers() );
	}

	/**
	 * Tidies tiers: whole numbers in range, one per test count, sorted, and
	 * each bigger tier giving a bigger discount (a tier that doesn't is
	 * dropped — it could never be the best one).
	 *
	 * @param array $rows Raw rows of { min, percent }.
	 * @return array
	 */
	public static function clean_tiers( array $rows ) {
		$by_min = array();

		foreach ( $rows as $row ) {
			$min     = isset( $row['min'] ) ? (int) $row['min'] : 0;
			$percent = isset( $row['percent'] ) ? (int) $row['percent'] : 0;

			if ( $min < self::MIN_TESTS || $min > Lab_Cart::MAX_TESTS || $percent < 1 || $percent > self::MAX_PERCENT ) {
				continue;
			}

			$by_min[ $min ] = isset( $by_min[ $min ] ) ? max( $by_min[ $min ], $percent ) : $percent;
		}

		ksort( $by_min );

		$out  = array();
		$best = 0;

		foreach ( $by_min as $min => $percent ) {
			if ( $percent <= $best ) {
				continue;
			}

			$out[] = array(
				'min'     => $min,
				'percent' => $percent,
			);
			$best  = $percent;
		}

		return array_slice( $out, 0, self::MAX_TIERS );
	}

	/**
	 * Saves the settings.
	 *
	 * @param bool  $enabled Offer the discount.
	 * @param array $rows    Rows of { min, percent } (blank rows are ignored).
	 * @return array The tiers as saved.
	 */
	public static function save( $enabled, array $rows ) {
		$tiers = self::clean_tiers( $rows );

		update_option( self::OPTION_ENABLED, $enabled ? '1' : '0', false );
		update_option( self::OPTION_TIERS, $tiers, false );

		return $tiers;
	}

	/**
	 * The best tier reached with this many tests, or null.
	 *
	 * @param int $count Single tests at one lab.
	 * @return array|null { min, percent }.
	 */
	public static function tier( $count ) {
		if ( ! self::enabled() ) {
			return null;
		}

		$found = null;

		foreach ( self::tiers() as $tier ) {
			if ( (int) $count >= $tier['min'] ) {
				$found = $tier;
			}
		}

		return $found;
	}

	/**
	 * The next tier up, with how many more tests reach it, or null.
	 *
	 * @param int $count Single tests at one lab.
	 * @return array|null { min, percent, need }.
	 */
	public static function next( $count ) {
		if ( ! self::enabled() ) {
			return null;
		}

		foreach ( self::tiers() as $tier ) {
			if ( (int) $count < $tier['min'] ) {
				return $tier + array( 'need' => $tier['min'] - (int) $count );
			}
		}

		return null;
	}

	/**
	 * One test's price after the discount, in whole rupees (never more than
	 * the price itself). The page scripts round the same way.
	 *
	 * @param float $price   Price at the lab.
	 * @param int   $percent Discount, percent.
	 * @return float
	 */
	public static function price( $price, $percent ) {
		$price = (float) $price;

		if ( $percent <= 0 || $price <= 0 ) {
			return $price;
		}

		return (float) min( $price, max( 0, round( $price * ( 100 - (int) $percent ) / 100 ) ) );
	}

	/**
	 * Applies the discount to the single tests booked at one lab.
	 *
	 * @param array $prices test_id => price at that lab.
	 * @return array {
	 *     @type array      $prices  test_id => price to charge.
	 *     @type array      $list    test_id => price before the discount.
	 *     @type int        $count   Tests counted.
	 *     @type int        $percent Discount applied (0 for none).
	 *     @type float      $saving  Total taken off.
	 *     @type array|null $next    The next tier: { min, percent, need }.
	 * }
	 */
	public static function apply( array $prices ) {
		$count   = count( $prices );
		$tier    = self::tier( $count );
		$percent = $tier ? (int) $tier['percent'] : 0;
		$out     = array();
		$saving  = 0.0;

		foreach ( $prices as $test_id => $price ) {
			$out[ $test_id ] = self::price( $price, $percent );
			$saving         += (float) $price - $out[ $test_id ];
		}

		return array(
			'prices'  => $out,
			'list'    => $prices,
			'count'   => $count,
			'percent' => $percent,
			'saving'  => round( $saving, 2 ),
			'next'    => self::next( $count ),
		);
	}

	/**
	 * "Custom package · 10% off" — or '' with no discount.
	 *
	 * @param int $percent Discount, percent.
	 * @return string
	 */
	public static function label( $percent ) {
		/* translators: %d: percent off. */
		return $percent > 0 ? sprintf( __( 'Custom package · %d%% off', 'doctor-ak-portal' ), (int) $percent ) : '';
	}

	/**
	 * "Add 2 more tests from this lab to save 10%" — or ''.
	 *
	 * @param array|null $next     next() result.
	 * @param bool       $same_lab Say "from this lab" (a lab is chosen).
	 * @return string
	 */
	public static function nudge( $next, $same_lab = true ) {
		if ( ! $next ) {
			return '';
		}

		if ( ! $same_lab ) {
			return sprintf(
				/* translators: 1: number of tests, 2: percent off. */
				_n( 'Add %1$d more test to save %2$d%%', 'Add %1$d more tests to save %2$d%%', $next['need'], 'doctor-ak-portal' ),
				$next['need'],
				$next['percent']
			);
		}

		return sprintf(
			/* translators: 1: number of tests, 2: percent off. */
			_n( 'Add %1$d more test from this lab to save %2$d%%', 'Add %1$d more tests from this lab to save %2$d%%', $next['need'], 'doctor-ak-portal' ),
			$next['need'],
			$next['percent']
		);
	}

	/**
	 * "3+ tests 5% off · 5+ tests 10% off".
	 *
	 * @return string
	 */
	public static function summary() {
		$parts = array();

		foreach ( self::enabled() ? self::tiers() : array() as $tier ) {
			/* translators: 1: number of tests, 2: percent off. */
			$parts[] = sprintf( __( '%1$d+ tests %2$d%% off', 'doctor-ak-portal' ), $tier['min'], $tier['percent'] );
		}

		return implode( ' · ', $parts );
	}

	/**
	 * For the page scripts.
	 *
	 * @return array { on, tiers: [ { min, percent } ] }.
	 */
	public static function script_data() {
		return array(
			'on'    => self::enabled(),
			'tiers' => self::enabled() ? self::tiers() : array(),
		);
	}
}

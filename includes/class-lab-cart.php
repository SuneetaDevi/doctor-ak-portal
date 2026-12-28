<?php
/**
 * The lab-test cart: which tests (and at most one health package) a
 * visitor is about to book, and at which lab.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Cart
 *
 * The cart holds IDs only — test IDs, a package ID and a lab ID, never a
 * name, price or anything about the patient — in a first-party cookie the
 * page scripts can read and write (doctor-ak-lab-cart.js), so the header
 * badge works on cached pages and a guest's cart survives logging in or
 * creating an account. A signed-in account's cart is also kept in user meta
 * so it follows them to another device; logging out clears the cookie so
 * the next person on a shared computer doesn't see it.
 *
 * Cookie format: "t1.2.3_p4_l5" — tests 1, 2, 3; package 4; lab 5 — plus,
 * when some tests were added from another lab, "_m2-7.3-7" (test 2 and 3
 * at lab 7), and "_c1" when the patient chose to book their single tests
 * as a custom package ("Build your own package" under Health packages —
 * Lab_Bundles; never switched on by itself). Older cookies without "_m" or
 * "_c" read the same as before.
 *
 * Prices are never taken from the cart: quote() prices everything from the
 * live catalogue (Lab_Catalog) every time, and checkout re-quotes again
 * before saving anything.
 *
 * Which lab: a test added from a lab's page stays at that lab ("pinned");
 * every other test goes to the chosen lab (else a package's lab, else the
 * cheapest lab offering them all). A health package is always at its own
 * lab. When that adds up to more than one lab, the cart is one booking
 * with several labs (quote()'s `groups`) — a separate collection, and
 * order, per lab (Lab_Group_Bookings).
 */
class Lab_Cart {

	const COOKIE    = 'dak_lab_cart';
	const META_KEY  = 'doctor_ak_lab_cart';
	const MAX_TESTS = 30;

	/**
	 * An empty cart.
	 *
	 * @return array { tests: int[], package: int, lab: int, pins: int[] test_id => lab_id, custom: bool }
	 */
	public static function blank() {
		return array(
			'tests'   => array(),
			'package' => 0,
			'lab'     => 0,
			'pins'    => array(),
			'custom'  => false,
		);
	}

	/**
	 * Reads a cookie value; anything malformed is an empty cart.
	 *
	 * @param string $raw Cookie value.
	 * @return array
	 */
	public static function parse( $raw ) {
		$cart = self::blank();

		if ( ! is_string( $raw ) || ! preg_match( '/^t([0-9.]*)_p(\d{0,10})_l(\d{0,10})(?:_m([0-9.\-]*))?(?:_c([01]))?$/', $raw, $m ) ) {
			return $cart;
		}

		$cart['tests']   = self::clean_ids( explode( '.', $m[1] ) );
		$cart['package'] = (int) $m[2];
		$cart['lab']     = (int) $m[3];

		$cart['custom']  = isset( $m[5] ) && '1' === $m[5];

		foreach ( isset( $m[4] ) ? explode( '.', $m[4] ) : array() as $pair ) {
			if ( preg_match( '/^(\d{1,10})-(\d{1,10})$/', $pair, $p ) ) {
				$cart['pins'][ (int) $p[1] ] = (int) $p[2];
			}
		}

		return self::normalise( $cart );
	}

	/**
	 * The cookie value for a cart.
	 *
	 * @param array $cart Cart.
	 * @return string
	 */
	public static function encode( array $cart ) {
		$cart  = self::normalise( $cart );
		$pairs = array();

		foreach ( $cart['pins'] as $test_id => $lab_id ) {
			$pairs[] = $test_id . '-' . $lab_id;
		}

		return 't' . implode( '.', $cart['tests'] ) . '_p' . $cart['package'] . '_l' . $cart['lab'] . ( $pairs ? '_m' . implode( '.', $pairs ) : '' ) . ( $cart['custom'] ? '_c1' : '' );
	}

	/**
	 * Casts a cart-shaped array. A pin for a test that isn't in the cart, or
	 * at the cart's own lab, is dropped.
	 *
	 * @param array $cart Cart.
	 * @return array
	 */
	public static function normalise( array $cart ) {
		$out = array(
			'tests'   => self::clean_ids( isset( $cart['tests'] ) ? (array) $cart['tests'] : array() ),
			'package' => isset( $cart['package'] ) ? max( 0, (int) $cart['package'] ) : 0,
			'lab'     => isset( $cart['lab'] ) ? max( 0, (int) $cart['lab'] ) : 0,
			'pins'    => array(),
			'custom'  => ! empty( $cart['custom'] ),
		);

		foreach ( isset( $cart['pins'] ) ? (array) $cart['pins'] : array() as $test_id => $lab_id ) {
			$test_id = absint( $test_id );
			$lab_id  = absint( $lab_id );

			if ( $test_id && $lab_id && $lab_id !== $out['lab'] && in_array( $test_id, $out['tests'], true ) ) {
				$out['pins'][ $test_id ] = $lab_id;
			}
		}

		ksort( $out['pins'] );

		return $out;
	}

	/**
	 * Positive, unique IDs, at most MAX_TESTS.
	 *
	 * @param array $ids Raw IDs.
	 * @return int[]
	 */
	private static function clean_ids( array $ids ) {
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX_TESTS );
	}

	/**
	 * Whether a cart has nothing in it.
	 *
	 * @param array $cart Cart.
	 * @return bool
	 */
	public static function is_empty( array $cart ) {
		return empty( $cart['tests'] ) && empty( $cart['package'] );
	}

	/**
	 * This visitor's cart (from the cookie).
	 *
	 * @return array
	 */
	public static function current() {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		return self::parse( $raw );
	}

	/**
	 * Saves a cart to the cookie (and the account, when there is one).
	 *
	 * @param array    $cart    Cart.
	 * @param int|null $user_id Account to keep it on; null for the current user.
	 * @return void
	 */
	public static function save( array $cart, $user_id = null ) {
		$value                    = self::encode( $cart );
		$_COOKIE[ self::COOKIE ]  = $value;
		$user_id                  = null === $user_id ? get_current_user_id() : (int) $user_id;

		self::send_cookie( $value, time() + 30 * DAY_IN_SECONDS );

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, self::META_KEY, $value );
		}
	}

	/**
	 * Empties the cart (after a booking).
	 *
	 * @param int|null $user_id Account; null for the current user.
	 * @return void
	 */
	public static function clear( $user_id = null ) {
		self::save( self::blank(), $user_id );
	}

	/**
	 * Sets the cookie. Readable by the page scripts on purpose (it holds
	 * IDs only); SameSite=Lax, Secure on HTTPS.
	 *
	 * @param string $value   Value ('' with a past expiry deletes it).
	 * @param int    $expires Expiry timestamp.
	 * @return void
	 */
	private static function send_cookie( $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Combines the cart someone built before logging in with the one kept
	 * on their account. What they were just doing wins: its package and
	 * lab are kept, and the account's tests are added only when they're for
	 * the same booking (same package, same or no lab).
	 *
	 * @param array $saved    Cart kept on the account.
	 * @param array $incoming Cart from this browser.
	 * @return array
	 */
	public static function merge( array $saved, array $incoming ) {
		$saved    = self::normalise( $saved );
		$incoming = self::normalise( $incoming );

		if ( self::is_empty( $incoming ) ) {
			// "Build your own package" chosen in this browser before adding anything.
			$saved['custom'] = $saved['custom'] || $incoming['custom'];

			return $saved;
		}

		if ( self::is_empty( $saved ) ) {
			return $incoming;
		}

		$same_package = $saved['package'] === $incoming['package'] || ! $saved['package'];

		// The account's tests join this browser's — each keeping its lab (a
		// booking can be with several labs).
		if ( $same_package ) {
			$incoming['lab']    = $incoming['lab'] ? $incoming['lab'] : $saved['lab'];
			$incoming['custom'] = $incoming['custom'] || ( $saved['custom'] && ! empty( $saved['tests'] ) );

			foreach ( $saved['tests'] as $test_id ) {
				if ( in_array( $test_id, $incoming['tests'], true ) ) {
					continue;
				}

				$incoming['tests'][] = $test_id;
				$lab_id              = isset( $saved['pins'][ $test_id ] ) ? $saved['pins'][ $test_id ] : $saved['lab'];

				if ( $lab_id && $lab_id !== $incoming['lab'] ) {
					$incoming['pins'][ $test_id ] = $lab_id;
				}
			}
		}

		return self::normalise( $incoming );
	}

	/**
	 * 'wp_login': brings a guest cart onto the account (and an account's
	 * cart into this browser).
	 *
	 * @param string   $user_login Login name (unused).
	 * @param \WP_User $user       The user who logged in.
	 * @return void
	 */
	public static function on_login( $user_login, $user ) {
		if ( ! $user instanceof \WP_User || ! $user->ID ) {
			return;
		}

		$saved  = self::parse( (string) get_user_meta( $user->ID, self::META_KEY, true ) );
		$merged = self::merge( $saved, self::current() );

		if ( self::is_empty( $merged ) && ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}

		self::save( $merged, $user->ID );
	}

	/**
	 * 'wp_logout': forgets the cart in this browser (it stays on the account).
	 *
	 * @return void
	 */
	public static function on_logout() {
		unset( $_COOKIE[ self::COOKIE ] );
		self::send_cookie( '', time() - YEAR_IN_SECONDS );
	}

	/**
	 * 'init': keeps a signed-in account's saved cart in step with this
	 * browser's (the page scripts change the cookie), and restores it into a
	 * browser that has none yet.
	 *
	 * @return void
	 */
	public static function sync_account() {
		$user_id = get_current_user_id();

		if ( ! $user_id || wp_doing_cron() ) {
			return;
		}

		$saved = (string) get_user_meta( $user_id, self::META_KEY, true );

		if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			if ( '' !== $saved && ! self::is_empty( self::parse( $saved ) ) && ! wp_doing_ajax() ) {
				$_COOKIE[ self::COOKIE ] = $saved;
				self::send_cookie( $saved, time() + 30 * DAY_IN_SECONDS );
			}

			return;
		}

		$value = self::encode( self::current() );

		if ( $value !== $saved ) {
			update_user_meta( $user_id, self::META_KEY, $value );
		}
	}

	/* ---------------------------------------------------------------------
	 * Pricing
	 * ------------------------------------------------------------------- */

	/**
	 * Prices a cart from the live catalogue.
	 *
	 * @param array $cart Cart.
	 * @return array {
	 *     @type array      $cart           The cart as it can actually be booked (unknown IDs dropped, lab settled).
	 *     @type array|null $package        Lab_Catalog package (+ url-less fields), or null.
	 *     @type array      $tests          Lines outside the package: [ { id, name, sample, prep, report, price, original_price, available, lab_id, lab_name, list_price, bundle_percent } ] — price after any custom-package discount (Lab_Bundles, only when the cart's `custom` is on), list_price before it.
	 *     @type array|null $lab            Lab_Catalog::lab() entry, or null when no lab offers everything.
	 *     @type array      $labs           Labs that could take this booking: [ { lab, subtotal, home } ], cheapest first.
	 *     @type string[]   $missing        Tests in the cart the chosen lab doesn't offer.
	 *     @type float      $subtotal       Package + tests.
	 *     @type float      $savings        Against the labs' original prices.
	 *     @type bool       $home           Whether home sample collection is possible.
	 *     @type float      $home_fee       The lab's home-collection fee.
	 *     @type int        $count          Items (each test, the package as one).
	 *     @type string[]   $preparation    Distinct preparation notes.
	 *     @type bool       $dropped        Something in the cart can no longer be booked and was taken out.
	 *     @type bool       $ready          Whether it can be checked out.
	 * }
	 */
	public static function quote( array $cart ) {
		$cart    = self::normalise( $cart );
		$dropped = false;
		$card    = null; // The package with every lab offering it.
		$package = null; // The package at its lab (that lab's price on it).
		$chosen  = false; // Whether the package's lab is settled.

		if ( $cart['package'] ) {
			// An old package merged into another follows it.
			$card = Lab_Catalog::package( $cart['package'] );

			if ( ! $card ) {
				$cart['package'] = 0;
				$dropped         = true;
			} else {
				$cart['package'] = $card['id'];

				// The package is at the cart's lab when that lab offers it, or
				// at the only lab offering it; otherwise the patient chooses
				// (compare labs) — until then it's priced "from" the cheapest.
				if ( $cart['lab'] && isset( $card['offers'][ $cart['lab'] ] ) ) {
					$package = Lab_Catalog::package_at( $card, $cart['lab'] );
					$chosen  = true;
				} elseif ( 1 === count( $card['offers'] ) ) {
					$package = $card;
					$chosen  = true;
				} else {
					$package = $card;
				}
			}
		}

		$tests = array();

		foreach ( $cart['tests'] as $test_id ) {
			$test = Lab_Catalog::test( $test_id );

			if ( ! $test ) {
				$dropped = true;
				continue;
			}

			// Already in the package.
			if ( $package && in_array( $test_id, $package['test_ids'], true ) ) {
				continue;
			}

			$tests[ $test_id ] = $test;
		}

		$cart['tests'] = array_keys( $tests );

		// Tests added from a particular lab stay there (while it still
		// offers them); the rest go to one lab chosen for them.
		$pins = array();

		foreach ( $cart['pins'] as $test_id => $lab_id ) {
			if ( isset( $tests[ $test_id ] ) && Lab_Catalog::lab( $lab_id ) && self::offer( $tests[ $test_id ], $lab_id ) ) {
				$pins[ $test_id ] = $lab_id;
			}
		}

		$cart['pins'] = $pins;
		$unpinned     = array_diff_key( $tests, $pins );

		// Which labs could take the (unpinned) tests — the whole cart when
		// nothing is pinned — and which one they go to.
		$labs = array();

		foreach ( Lab_Catalog::labs() as $lab ) {
			$pack_offer = $card && isset( $card['offers'][ $lab['id'] ] ) ? $card['offers'][ $lab['id'] ] : null;

			// Nothing pinned: the whole cart goes to one lab, which must
			// offer the package too. With pins, the package's lab is settled
			// (or not) on its own and the rest go to one lab.
			if ( $card && ! $pack_offer && ! $pins ) {
				continue;
			}

			$with_pack = $pins ? $chosen && $lab['id'] === $package['lab_id'] : (bool) $pack_offer;
			$subtotal  = $with_pack ? (float) $pack_offer['price'] : 0.0;
			$home      = $lab['home'] && ( ! $with_pack || $pack_offer['home_sampling'] );
			$covers    = true;
			$here      = array(); // test_id => price, for the custom-package discount.

			foreach ( $unpinned as $test ) {
				$offer = self::offer( $test, $lab['id'] );

				if ( ! $offer ) {
					$covers = false;
					break;
				}

				$here[ $test['id'] ] = (float) $offer['price'];
				$home                = $home && $offer['home_sampling'];
			}

			// Custom package (only when the patient chose one): every single
			// test at this lab counts, pinned ones too.
			$bundle = $cart['custom'] ? Lab_Bundles::tier( count( $here ) + count( array_keys( $pins, (int) $lab['id'] ) ) ) : null;

			foreach ( $here as $price ) {
				$subtotal += Lab_Bundles::price( $price, $bundle ? $bundle['percent'] : 0 );
			}

			if ( $covers && ( $with_pack || $unpinned ) ) {
				$labs[] = array(
					'lab'      => $lab,
					'subtotal' => $subtotal,
					'home'     => $home,
				);
			}
		}

		usort(
			$labs,
			function ( $a, $b ) {
				return $a['subtotal'] === $b['subtotal'] ? strcasecmp( $a['lab']['name'], $b['lab']['name'] ) : ( $a['subtotal'] < $b['subtotal'] ? -1 : 1 );
			}
		);

		$lab = null;

		foreach ( $labs as $choice ) {
			if ( $choice['lab']['id'] === $cart['lab'] ) {
				$lab = $choice['lab'];
				break;
			}
		}

		if ( ! $lab && $package && $chosen && ( ! $pins || ! $unpinned ) ) {
			$lab = Lab_Catalog::lab( $package['lab_id'] );
		}

		if ( ! $lab && $labs && ( $unpinned || ( $package && ! $chosen && ! $pins ) ) ) {
			$lab = $labs[0]['lab'];
		}

		// The package's lab not chosen yet: show it at the lab the rest of
		// the cart is going to (when that lab offers it) — still "from".
		if ( $package && ! $chosen && $lab && ! $pins && isset( $card['offers'][ $lab['id'] ] ) ) {
			$package = Lab_Catalog::package_at( $card, $lab['id'] );
		}

		// Everything pinned to one lab: that's the lab.
		if ( ! $lab && ! $unpinned && ! $package && $pins && 1 === count( array_unique( $pins ) ) ) {
			$lab  = Lab_Catalog::lab( reset( $pins ) );
			$pins = array();
		}

		$cart['lab']  = $lab ? $lab['id'] : $cart['lab'];
		$cart['pins'] = $pins;

		// Lines, each priced at its lab — and the labs they add up to.
		$lines       = array();
		$missing     = array();
		$subtotal    = $package ? $package['price'] : 0.0;
		$savings     = $package && $package['original_price'] > 0 ? $package['original_price'] - $package['price'] : 0.0;
		$preparation = array();
		$groups      = array(); // lab_id => { lab, package, tests: line[], subtotal, home }.
		$all_offered = true;

		if ( $package ) {
			$pack_lab = $chosen || ! $pins ? Lab_Catalog::lab( $package['lab_id'] ) : null;

			if ( $pack_lab ) {
				$groups[ $pack_lab['id'] ] = array(
					'lab'      => $pack_lab,
					'package'  => $package,
					'tests'    => array(),
					'subtotal' => (float) $package['price'],
					'home'     => $pack_lab['home'] && $package['home_sampling'],
				);
			}

			foreach ( $package['test_ids'] as $test_id ) {
				$test = Lab_Catalog::test( $test_id );

				if ( $test && '' !== $test['preparation'] ) {
					$preparation[] = $test['preparation'];
				}
			}
		}

		foreach ( $tests as $test ) {
			$at    = isset( $pins[ $test['id'] ] ) ? Lab_Catalog::lab( $pins[ $test['id'] ] ) : $lab;
			$offer = $at ? self::offer( $test, $at['id'] ) : null;

			if ( '' !== $test['preparation'] ) {
				$preparation[] = $test['preparation'];
			}

			$line = array(
				'id'             => $test['id'],
				'name'           => $test['name'],
				'sample'         => $test['sample_type_label'],
				'prep'           => $test['preparation'],
				'report'         => $test['report_time'],
				'price'          => $offer ? (float) $offer['price'] : 0.0,
				'original_price' => $offer && $offer['original_price'] > $offer['price'] ? (float) $offer['original_price'] : 0.0,
				'available'      => (bool) $offer,
				'lab_id'         => $at ? (int) $at['id'] : 0,
				'lab_name'       => $at ? $at['name'] : '',
				// Before a custom-package discount, and that discount (Lab_Bundles).
				'list_price'     => $offer ? (float) $offer['price'] : 0.0,
				'bundle_percent' => 0,
			);

			if ( ! $offer ) {
				// Only "missing" once there is a lab to be missing from.
				if ( $at ) {
					$missing[] = $test['name'];
				}

				$all_offered = false;
			} else {
				$subtotal += $offer['price'];
				$savings  += $offer['original_price'] > $offer['price'] ? $offer['original_price'] - $offer['price'] : 0;

				if ( ! isset( $groups[ $at['id'] ] ) ) {
					$groups[ $at['id'] ] = array(
						'lab'      => $at,
						'package'  => null,
						'tests'    => array(),
						'subtotal' => 0.0,
						'home'     => (bool) $at['home'],
					);
				}

				$groups[ $at['id'] ]['tests'][]   = $line;
				$groups[ $at['id'] ]['subtotal'] += (float) $offer['price'];
				$groups[ $at['id'] ]['home']      = $groups[ $at['id'] ]['home'] && $offer['home_sampling'];
			}

			$lines[] = $line;
		}

		// Custom package — only when the patient chose "Build your own
		// package": several single tests at one lab cost less (Lab_Bundles),
		// each lab's tests on their own; a health package's never.
		$bundle_savings = 0.0;
		$line_index     = array();

		foreach ( $lines as $index => $line ) {
			$line_index[ $line['id'] ] = $index;
		}

		foreach ( $groups as $group_lab => $group ) {
			if ( ! $cart['custom'] ) {
				$groups[ $group_lab ]['bundle'] = null;
				continue;
			}

			$deal = Lab_Bundles::apply( wp_list_pluck( $group['tests'], 'price', 'id' ) );

			$groups[ $group_lab ]['bundle'] = array(
				'count'   => $deal['count'],
				'percent' => $deal['percent'],
				'saving'  => $deal['saving'],
				'next'    => $deal['next'],
			);

			if ( ! $deal['percent'] ) {
				continue;
			}

			foreach ( $group['tests'] as $i => $line ) {
				$new  = $deal['prices'][ $line['id'] ];
				$list = (float) $line['price'];
				$was  = $line['original_price'] > 0 ? $line['original_price'] : $list;

				$groups[ $group_lab ]['tests'][ $i ]['price']          = $new;
				$groups[ $group_lab ]['tests'][ $i ]['list_price']     = $list;
				$groups[ $group_lab ]['tests'][ $i ]['original_price'] = $was;
				$groups[ $group_lab ]['tests'][ $i ]['bundle_percent'] = $deal['percent'];

				if ( isset( $line_index[ $line['id'] ] ) ) {
					$lines[ $line_index[ $line['id'] ] ] = $groups[ $group_lab ]['tests'][ $i ];
				}
			}

			$groups[ $group_lab ]['subtotal'] -= $deal['saving'];
			$subtotal                         -= $deal['saving'];
			$savings                          += $deal['saving'];
			$bundle_savings                   += $deal['saving'];
		}

		$count = count( $lines ) + ( $package ? 1 : 0 );
		$multi = count( $groups ) > 1;

		// One lab: the familiar single-lab quote.
		if ( ! $multi && ! $lab && $groups ) {
			$only = reset( $groups );
			$lab  = $only['lab'];
		}

		$home = ! $multi && $lab && isset( $groups[ $lab['id'] ] ) ? $groups[ $lab['id'] ]['home'] && $all_offered : false;

		return array(
			'cart'        => $cart,
			'package'     => $package,
			// The package's lab is settled (the cart's lab offers it, or only
			// one lab does). Until then: compare labs, priced "from".
			'package_chosen' => $package ? $chosen : true,
			'package_labs'   => $card ? $card['labs'] : 0,
			'package_from'   => $card ? (float) $card['from'] : 0.0,
			'tests'       => $lines,
			'lab'         => $lab,
			'labs'        => $labs,
			'missing'     => $missing,
			'subtotal'    => (float) $subtotal,
			'savings'     => (float) $savings,
			// Custom package (Lab_Bundles), when the patient chose one: what it
			// took off in all, and — one lab — its tier and the next one
			// { count, percent, saving, next }.
			'custom'         => (bool) $cart['custom'],
			'bundle_savings' => (float) $bundle_savings,
			'bundle'         => ! $multi && $lab && isset( $groups[ $lab['id'] ]['bundle'] ) ? $groups[ $lab['id'] ]['bundle'] : null,
			'home'        => (bool) $home,
			'home_fee'    => $lab ? (float) $lab['home_collection_fee'] : 0.0,
			'count'       => $count,
			'preparation' => array_values( array_unique( $preparation ) ),
			'dropped'     => $dropped,
			// More than one lab: one booking, a separate collection per lab.
			'multi'       => $multi,
			'groups'      => array_values( $groups ),
			'ready'       => $count > 0 && $all_offered && empty( $missing ) && ( $multi || null !== $lab ) && ( ! $package || $chosen ),
		);
	}

	/**
	 * A test's offer at one lab, or null.
	 *
	 * @param array $test   Lab_Catalog test.
	 * @param int   $lab_id Lab ID.
	 * @return array|null
	 */
	public static function offer( array $test, $lab_id ) {
		foreach ( $test['offers'] as $offer ) {
			if ( (int) $offer['lab_id'] === (int) $lab_id ) {
				return $offer;
			}
		}

		return null;
	}

	/**
	 * The quote shaped for the header's mini cart (no patient data).
	 *
	 * @param array $quote quote() result.
	 * @return array
	 */
	public static function summary( array $quote ) {
		$items = array();

		if ( $quote['package'] ) {
			$items[] = array(
				'type'  => 'package',
				'id'    => $quote['package']['id'],
				'name'  => $quote['package']['name'],
				/* translators: %d: number of tests. */
				'meta'  => sprintf( _n( 'Package · %d test', 'Package · %d tests', count( $quote['package']['test_names'] ), 'doctor-ak-portal' ), count( $quote['package']['test_names'] ) ),
				'price' => Lab_Catalog::money( $quote['package']['price'] ),
			);

			// Several labs offer it and none is chosen yet: "from" the cheapest.
			if ( empty( $quote['package_chosen'] ) ) {
				/* translators: %d: number of labs. */
				$items[0]['meta'] .= ' · ' . sprintf( _n( '%d lab', '%d labs', $quote['package_labs'], 'doctor-ak-portal' ), $quote['package_labs'] );
				/* translators: %s: price. */
				$items[0]['price'] = sprintf( __( 'from %s', 'doctor-ak-portal' ), Lab_Catalog::money( $quote['package_from'] ) );
			}
		}

		$multi = ! empty( $quote['multi'] );

		if ( $multi && $quote['package'] ) {
			$items[0]['meta'] .= ' · ' . sprintf( /* translators: %s: lab name. */ __( 'at %s', 'doctor-ak-portal' ), Lab_Catalog::lab( $quote['package']['lab_id'] ) ? Lab_Catalog::lab( $quote['package']['lab_id'] )['name'] : '' );
		}

		foreach ( $quote['tests'] as $line ) {
			$meta = $line['available'] || ! $quote['lab'] ? '' : __( 'Not offered by this lab', 'doctor-ak-portal' );

			// Several labs: say which lab each test is with.
			if ( $multi && $line['available'] ) {
				/* translators: %s: lab name. */
				$meta = sprintf( __( 'at %s', 'doctor-ak-portal' ), $line['lab_name'] );
			}

			// Part of the custom package the patient chose.
			if ( ! empty( $quote['custom'] ) && $line['available'] ) {
				$meta = trim( __( 'Custom package', 'doctor-ak-portal' ) . ( '' !== $meta ? ' · ' . $meta : '' ) );
			}

			$items[] = array(
				'type'  => 'test',
				'id'    => $line['id'],
				'name'  => $line['name'],
				'meta'  => $meta,
				'price' => $line['available'] ? Lab_Catalog::money( $line['price'] ) : '',
			);
		}

		$labs_count = $multi ? count( $quote['groups'] ) : ( $quote['lab'] ? 1 : 0 );

		return array(
			'cart'      => $quote['cart'],
			'items'     => $items,
			'count'     => $quote['count'],
			'lab'       => $multi
				/* translators: %d: number of labs. */
				? sprintf( _n( '%d lab', '%d labs', $labs_count, 'doctor-ak-portal' ), $labs_count )
				: ( $quote['lab'] ? $quote['lab']['name'] : '' ),
			'labsCount' => $labs_count,
			// Several labs: one booking, a separate collection (and visit or home fee) at each.
			'multiNote' => $multi
				/* translators: %d: number of labs. */
				? sprintf( _n( 'Your tests are with %d lab.', 'Your tests are with %d labs — a separate sample collection at each.', $labs_count, 'doctor-ak-portal' ), $labs_count )
				: '',
			// Custom package: "Custom package · 10% off — you save Rs. 250".
			'bundleNote' => ! empty( $quote['bundle_savings'] )
				/* translators: %s: amount saved. */
				? sprintf( __( 'Custom package discount — you save %s', 'doctor-ak-portal' ), Lab_Catalog::money( $quote['bundle_savings'] ) )
				// Chosen, but not enough tests at one lab yet: "Add 1 more test…".
				: ( ! empty( $quote['custom'] ) && ! empty( $quote['bundle']['next'] )
					? Lab_Bundles::nudge( $quote['bundle']['next'] ) . '.'
					: '' ),
			'custom'     => ! empty( $quote['custom'] ),
			'subtotal'  => Lab_Catalog::money( $quote['subtotal'] ),
			'ready'     => $quote['ready'],
			'problem'   => $quote['count'] && ! $quote['lab'] && ! $multi ? __( 'No single lab offers all of these tests. Remove one to continue.', 'doctor-ak-portal' ) : '',
		);
	}
}

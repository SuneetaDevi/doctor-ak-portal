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
 * Cookie format: "t1.2.3_p4_l5" — tests 1, 2, 3; package 4; lab 5.
 *
 * Prices are never taken from the cart: quote() prices everything from the
 * live catalogue (Lab_Catalog) every time, and checkout re-quotes again
 * before saving anything.
 *
 * One booking is with one lab: a package fixes the lab; otherwise the
 * chosen lab is kept if it offers every test in the cart, else the
 * cheapest lab that does.
 */
class Lab_Cart {

	const COOKIE    = 'dak_lab_cart';
	const META_KEY  = 'doctor_ak_lab_cart';
	const MAX_TESTS = 30;

	/**
	 * An empty cart.
	 *
	 * @return array { tests: int[], package: int, lab: int }
	 */
	public static function blank() {
		return array(
			'tests'   => array(),
			'package' => 0,
			'lab'     => 0,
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

		if ( ! is_string( $raw ) || ! preg_match( '/^t([0-9.]*)_p(\d{0,10})_l(\d{0,10})$/', $raw, $m ) ) {
			return $cart;
		}

		$cart['tests']   = self::clean_ids( explode( '.', $m[1] ) );
		$cart['package'] = (int) $m[2];
		$cart['lab']     = (int) $m[3];

		return $cart;
	}

	/**
	 * The cookie value for a cart.
	 *
	 * @param array $cart Cart.
	 * @return string
	 */
	public static function encode( array $cart ) {
		$cart = self::normalise( $cart );

		return 't' . implode( '.', $cart['tests'] ) . '_p' . $cart['package'] . '_l' . $cart['lab'];
	}

	/**
	 * Casts a cart-shaped array.
	 *
	 * @param array $cart Cart.
	 * @return array
	 */
	public static function normalise( array $cart ) {
		return array(
			'tests'   => self::clean_ids( isset( $cart['tests'] ) ? (array) $cart['tests'] : array() ),
			'package' => isset( $cart['package'] ) ? max( 0, (int) $cart['package'] ) : 0,
			'lab'     => isset( $cart['lab'] ) ? max( 0, (int) $cart['lab'] ) : 0,
		);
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
			return $saved;
		}

		if ( self::is_empty( $saved ) ) {
			return $incoming;
		}

		$same_package = $saved['package'] === $incoming['package'];
		$same_lab     = ! $saved['lab'] || ! $incoming['lab'] || $saved['lab'] === $incoming['lab'];

		if ( $same_package && $same_lab ) {
			$incoming['tests'] = self::clean_ids( array_merge( $incoming['tests'], $saved['tests'] ) );
			$incoming['lab']   = $incoming['lab'] ? $incoming['lab'] : $saved['lab'];
		}

		return $incoming;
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
	 *     @type array      $tests          Lines outside the package: [ { id, name, sample, prep, report, price, original_price, available } ].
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
		$package = null;

		if ( $cart['package'] ) {
			foreach ( Lab_Catalog::packages() as $candidate ) {
				if ( $candidate['id'] === $cart['package'] ) {
					$package = $candidate;
					break;
				}
			}

			if ( ! $package ) {
				$cart['package'] = 0;
				$dropped         = true;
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

		// Which labs could take it, and which one it goes to.
		$labs = array();

		foreach ( Lab_Catalog::labs() as $lab ) {
			if ( $package && $lab['id'] !== $package['lab_id'] ) {
				continue;
			}

			$subtotal = $package ? $package['price'] : 0.0;
			$home     = $lab['home'] && ( ! $package || $package['home_sampling'] );
			$covers   = true;

			foreach ( $tests as $test ) {
				$offer = self::offer( $test, $lab['id'] );

				if ( ! $offer ) {
					$covers = false;
					break;
				}

				$subtotal += $offer['price'];
				$home      = $home && $offer['home_sampling'];
			}

			if ( $covers && ( $package || $tests ) ) {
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

		if ( $package ) {
			$lab = Lab_Catalog::lab( $package['lab_id'] );
		} else {
			foreach ( $labs as $choice ) {
				if ( $choice['lab']['id'] === $cart['lab'] ) {
					$lab = $choice['lab'];
					break;
				}
			}

			if ( ! $lab && $labs ) {
				$lab = $labs[0]['lab'];
			}
		}

		$cart['lab'] = $lab ? $lab['id'] : $cart['lab'];

		// Lines, priced at that lab.
		$lines       = array();
		$missing     = array();
		$subtotal    = $package ? $package['price'] : 0.0;
		$savings     = $package && $package['original_price'] > 0 ? $package['original_price'] - $package['price'] : 0.0;
		$home        = $lab && $lab['home'] && ( ! $package || $package['home_sampling'] );
		$preparation = array();

		if ( $package ) {
			foreach ( $package['test_ids'] as $test_id ) {
				$test = Lab_Catalog::test( $test_id );

				if ( $test && '' !== $test['preparation'] ) {
					$preparation[] = $test['preparation'];
				}
			}
		}

		foreach ( $tests as $test ) {
			$offer = $lab ? self::offer( $test, $lab['id'] ) : null;

			if ( '' !== $test['preparation'] ) {
				$preparation[] = $test['preparation'];
			}

			if ( ! $offer ) {
				// Only "missing" once there is a lab to be missing from.
				if ( $lab ) {
					$missing[] = $test['name'];
				}

				$home = false;
			} else {
				$subtotal += $offer['price'];
				$savings  += $offer['original_price'] > $offer['price'] ? $offer['original_price'] - $offer['price'] : 0;
				$home      = $home && $offer['home_sampling'];
			}

			$lines[] = array(
				'id'             => $test['id'],
				'name'           => $test['name'],
				'sample'         => $test['sample_type_label'],
				'prep'           => $test['preparation'],
				'report'         => $test['report_time'],
				'price'          => $offer ? (float) $offer['price'] : 0.0,
				'original_price' => $offer && $offer['original_price'] > $offer['price'] ? (float) $offer['original_price'] : 0.0,
				'available'      => (bool) $offer,
			);
		}

		$count = count( $lines ) + ( $package ? 1 : 0 );

		return array(
			'cart'        => $cart,
			'package'     => $package,
			'tests'       => $lines,
			'lab'         => $lab,
			'labs'        => $labs,
			'missing'     => $missing,
			'subtotal'    => (float) $subtotal,
			'savings'     => (float) $savings,
			'home'        => (bool) $home,
			'home_fee'    => $lab ? (float) $lab['home_collection_fee'] : 0.0,
			'count'       => $count,
			'preparation' => array_values( array_unique( $preparation ) ),
			'dropped'     => $dropped,
			'ready'       => $count > 0 && null !== $lab && empty( $missing ),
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
		}

		foreach ( $quote['tests'] as $line ) {
			$items[] = array(
				'type'  => 'test',
				'id'    => $line['id'],
				'name'  => $line['name'],
				'meta'  => $line['available'] || ! $quote['lab'] ? '' : __( 'Not offered by this lab', 'doctor-ak-portal' ),
				'price' => $line['available'] ? Lab_Catalog::money( $line['price'] ) : '',
			);
		}

		return array(
			'cart'     => $quote['cart'],
			'items'    => $items,
			'count'    => $quote['count'],
			'lab'      => $quote['lab'] ? $quote['lab']['name'] : '',
			'subtotal' => Lab_Catalog::money( $quote['subtotal'] ),
			'ready'    => $quote['ready'],
			'problem'  => $quote['count'] && ! $quote['lab'] ? __( 'No single lab offers all of these tests. Remove one to continue.', 'doctor-ak-portal' ) : '',
		);
	}
}

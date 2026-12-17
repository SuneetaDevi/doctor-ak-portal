<?php
/**
 * "How was your lab test?" review-request emails and their secure links.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

use DoctorAKPortal\Frontend\Lab_Checkout;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Review_Requests
 *
 * The lab counterpart of Review_Requests: once a lab booking is done, the
 * patient is emailed once asking them to rate the lab, through the existing
 * lab reviews (Lab_Reviews: one review per booking, shown on the lab's page
 * as "Verified patient").
 *
 * When it's sent (checked by the hourly job):
 *  - the configured number of hours (default 2) after the lab uploads the
 *    results; or
 *  - NO_RESULTS_DAYS after the sample was collected, for a booking whose
 *    results never get uploaded here.
 * Only bookings that reached that point after this feature was switched on
 * (OPTION_SINCE), and within the last MAX_AGE_DAYS, are asked — turning it on
 * never emails patients about old bookings. A booking with several labs gets
 * one email, with a rating row for each lab that is due.
 *
 * Every booking has at most one row in the requests table (its order_id is
 * the primary key): inserting the row is the claim, so two overlapping runs
 * can never both send, and a sent row is never sent again.
 *
 * Links carry a random, single-use token (only its keyed hash is stored),
 * scoped to one booking and valid for TOKEN_TTL_DAYS. Opening a link never
 * writes anything: the landing request moves the token into a short-lived
 * HttpOnly cookie and redirects to the booking's page without it, which
 * then shows a review form with the chosen rating preselected. Only the
 * patient pressing Submit (a POST, with a nonce) saves the review — no login
 * needed, as with the doctor review emails.
 */
class Lab_Review_Requests {

	const TABLE = 'dak_lab_review_requests';

	const OPTION_ENABLED     = 'doctor_ak_notify_lab_review_request';
	const OPTION_DELAY_HOURS = 'doctor_ak_lab_review_request_delay_hours';
	const OPTION_SINCE       = 'doctor_ak_lab_review_request_since';

	const DEFAULT_DELAY_HOURS = 2;
	const MAX_DELAY_HOURS     = 168;
	const NO_RESULTS_DAYS     = 7;
	const MAX_AGE_DAYS        = 14;
	const TOKEN_TTL_DAYS      = 30;
	const MAX_ATTEMPTS        = 3;
	const BATCH               = 50;

	const STATUS_SENDING = 'sending';
	const STATUS_SENT    = 'sent';
	const STATUS_SKIPPED = 'skipped';
	const STATUS_FAILED  = 'failed';

	const COOKIE        = 'dak_lab_review_token';
	const COOKIE_TTL    = 2 * HOUR_IN_SECONDS;
	const QUERY_TOKEN   = 'lab_review';
	const QUERY_RATING  = 'lab_rating';
	const QUERY_STATUS  = 'lab_review_status';
	const SUBMIT_ACTION = 'doctor_ak_lab_review_submit';
	const PANEL_ANCHOR  = 'dak-lab-review';

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Whether lab review emails are switched on (Settings → Email
	 * Notifications; default on).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '1' === get_option( self::OPTION_ENABLED, '1' );
	}

	/**
	 * Hours to wait after the results are uploaded.
	 *
	 * @return int
	 */
	public static function delay_hours() {
		return max( 0, min( self::MAX_DELAY_HOURS, (int) get_option( self::OPTION_DELAY_HOURS, self::DEFAULT_DELAY_HOURS ) ) );
	}

	/**
	 * When this feature first ran (site time) — bookings finished before it
	 * are never asked. Set on the first run.
	 *
	 * @return string 'Y-m-d H:i:s'.
	 */
	public static function since() {
		$since = (string) get_option( self::OPTION_SINCE, '' );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since ) ) {
			$since = current_time( 'mysql' );
			update_option( self::OPTION_SINCE, $since, false );
		}

		return $since;
	}

	/**
	 * A site-time 'Y-m-d H:i:s' for $seconds ago (the lab tables store site time).
	 *
	 * @param int $seconds Seconds before now.
	 * @return string
	 */
	private static function ago( $seconds ) {
		return wp_date( 'Y-m-d H:i:s', time() - (int) $seconds );
	}

	/* ---------------------------------------------------------------------
	 * Sending
	 * ------------------------------------------------------------------- */

	/**
	 * Hourly job: emails every patient whose lab booking is due a review
	 * request (see the class docblock), retrying failed sends.
	 *
	 * @return void
	 */
	public static function sweep() {
		global $wpdb;

		if ( ! self::is_enabled() ) {
			return;
		}

		$floor = max( self::since(), self::ago( self::MAX_AGE_DAYS * DAY_IN_SECONDS ) );
		$table = self::table_name();

		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT o.id FROM ' . Lab_Orders::table_name() . " o LEFT JOIN {$table} r ON r.order_id = o.id
				WHERE o.lab_id > 0 AND o.patient_id > 0
				AND ( ( o.status = %s AND o.ready_at <= %s AND o.ready_at >= %s )
					OR ( o.status = %s AND o.collected_at <= %s AND o.collected_at >= %s ) )
				AND ( r.order_id IS NULL
					OR ( r.status = %s AND r.attempts < %d )
					OR ( r.status = %s AND r.updated_at < %s ) )
				ORDER BY o.id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
				Lab_Orders::STATUS_READY,
				self::ago( self::delay_hours() * HOUR_IN_SECONDS ),
				$floor,
				Lab_Orders::STATUS_COLLECTED,
				self::ago( self::NO_RESULTS_DAYS * DAY_IN_SECONDS ),
				$floor,
				self::STATUS_FAILED,
				self::MAX_ATTEMPTS,
				self::STATUS_SENDING,
				self::ago( 10 * MINUTE_IN_SECONDS ),
				self::BATCH
			)
		);

		$groups = array();

		foreach ( array_map( 'intval', (array) $ids ) as $order_id ) {
			$order = Lab_Orders::find( $order_id );

			if ( ! $order || ! self::claim( $order_id, $order['patient_id'] ) ) {
				continue;
			}

			$eligible = self::eligibility( $order );

			if ( true !== $eligible ) {
				self::finish( $order_id, self::STATUS_SKIPPED, $eligible );
				continue;
			}

			// One email per booking (all its labs that are due), per patient.
			$key = $order['patient_id'] . '|' . ( '' !== $order['group_ref'] ? $order['group_ref'] : 'o' . $order['id'] );

			$groups[ $key ][] = $order;
		}

		foreach ( $groups as $orders ) {
			self::send_group( $orders );
		}
	}

	/**
	 * Claims a booking for sending: a new row, or a failed / abandoned one
	 * taken back. Exactly one caller wins.
	 *
	 * @param int $order_id   Order ID.
	 * @param int $patient_id Patient.
	 * @return bool
	 */
	private static function claim( $order_id, $patient_id ) {
		global $wpdb;

		$now   = current_time( 'mysql' );
		$table = self::table_name();

		$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (order_id, patient_id, status, created_at, updated_at) VALUES (%d, %d, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				$order_id,
				$patient_id,
				self::STATUS_SENDING,
				$now,
				$now
			)
		);

		if ( 1 === (int) $inserted ) {
			return true;
		}

		$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, updated_at = %s WHERE order_id = %d AND ( ( status = %s AND attempts < %d ) OR ( status = %s AND updated_at < %s ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
				self::STATUS_SENDING,
				$now,
				$order_id,
				self::STATUS_FAILED,
				self::MAX_ATTEMPTS,
				self::STATUS_SENDING,
				self::ago( 10 * MINUTE_IN_SECONDS )
			)
		);

		return 1 === (int) $taken;
	}

	/**
	 * Records how a claimed booking ended.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $status   self::STATUS_*.
	 * @param string $reason   Why it was skipped, or ''.
	 * @return void
	 */
	private static function finish( $order_id, $status, $reason = '' ) {
		global $wpdb;

		$fields = array(
			'status'     => $status,
			'reason'     => mb_substr( (string) $reason, 0, 40 ),
			'updated_at' => current_time( 'mysql' ),
		);

		if ( self::STATUS_SENT === $status ) {
			$fields['sent_at'] = $fields['updated_at'];
		}

		$wpdb->update( self::table_name(), $fields, array( 'order_id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether a booking may be asked for a review right now.
	 *
	 * @param array $order Order (Lab_Orders::find()).
	 * @return true|string True, or why not.
	 */
	public static function eligibility( array $order ) {
		if ( ! self::is_enabled() ) {
			return 'disabled';
		}

		$patient = $order['patient_id'] > 0 ? get_userdata( $order['patient_id'] ) : false;

		if ( ! $patient ) {
			return 'no_patient_account';
		}

		if ( ! is_email( $patient->user_email ) ) {
			return 'no_email';
		}

		// The same "Review requests" switch as the doctor review emails.
		if ( ! Notifications::user_wants( $patient->ID, 'review_request' ) ) {
			return 'opted_out';
		}

		if ( null !== Lab_Reviews::find_for_order( $order['id'] ) ) {
			return 'already_reviewed';
		}

		if ( ! Lab_Reviews::can_review( $order, $patient->ID ) ) {
			return 'not_reviewable';
		}

		if ( '' === self::page_url( $order ) ) {
			return 'no_page';
		}

		return true;
	}

	/**
	 * Emails one patient about one booking's due labs, and records the
	 * outcome for each.
	 *
	 * @param array $orders Orders (same patient, same booking).
	 * @return void
	 */
	private static function send_group( array $orders ) {
		global $wpdb;

		$entries = array();

		foreach ( $orders as $order ) {
			$lab       = Labs::find( $order['lab_id'] );
			$entries[] = array(
				'order' => $order,
				'lab'   => $lab ? $lab['name'] : __( 'the lab', 'doctor-ak-portal' ),
				'token' => self::issue_token( $order['id'] ),
			);
		}

		$sent = self::send_email( get_userdata( $orders[0]['patient_id'] ), $entries );

		foreach ( $orders as $order ) {
			if ( $sent ) {
				self::finish( $order['id'], self::STATUS_SENT );
				continue;
			}

			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET attempts = attempts + 1 WHERE order_id = %d', $order['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

			$attempts = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT attempts FROM ' . self::table_name() . ' WHERE order_id = %d', $order['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

			// A mail transport that keeps failing isn't retried forever.
			if ( $attempts >= self::MAX_ATTEMPTS ) {
				self::finish( $order['id'], self::STATUS_SKIPPED, 'send_failed' );
			} else {
				self::finish( $order['id'], self::STATUS_FAILED );
			}
		}
	}

	/**
	 * The email itself: per lab, five star links into the review form.
	 *
	 * @param \WP_User|false $patient Patient.
	 * @param array          $entries [ { order, lab, token } ].
	 * @return bool Whether it was handed to the mailer.
	 */
	private static function send_email( $patient, array $entries ) {
		if ( ! $patient || empty( $entries ) ) {
			return false;
		}

		$font     = Email_Template::FONT_STACK;
		$multi    = count( $entries ) > 1;
		$html     = '';
		$text     = array();
		$links    = array();
		$details  = array();
		$lab_list = wp_list_pluck( $entries, 'lab' );

		foreach ( $entries as $entry ) {
			$order = $entry['order'];
			$cells = '';
			$text[] = $multi
				/* translators: %s: lab name. */
				? sprintf( __( 'Rate %s:', 'doctor-ak-portal' ), $entry['lab'] )
				: __( 'Choose a rating to continue to your review:', 'doctor-ak-portal' );

			for ( $rating = 1; $rating <= 5; $rating++ ) {
				$url = self::review_url( $order, $entry['token'], $rating );
				/* translators: %d: number of stars. */
				$label = sprintf( _n( '%d star', '%d stars', $rating, 'doctor-ak-portal' ), $rating );
				/* translators: %d: number of stars. */
				$title = sprintf( _n( 'Rate %d star out of 5', 'Rate %d stars out of 5', $rating, 'doctor-ak-portal' ), $rating );

				$cells .= '<td align="center" style="padding:0 4px;">'
					. '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '" target="_blank" class="dak-panel" style="display:block;width:52px;padding:8px 0 6px;border:1px solid ' . Email_Template::COLOR_BORDER . ';border-radius:8px;background-color:#ffffff;text-decoration:none;text-align:center;">'
					. '<span style="display:block;font-family:Arial,Helvetica,sans-serif;font-size:30px;line-height:32px;color:#c8940e;">&#9733;</span>'
					. '<span class="dak-muted" style="display:block;font-family:' . $font . ';font-size:13px;line-height:18px;font-weight:600;color:' . Email_Template::COLOR_MUTED . ';">' . esc_html( (string) $rating ) . '</span>'
					. '</a>'
					. '</td>';

				$text[] = $label . ': ' . $url;

				if ( ! $multi ) {
					$links[] = array( $label, $url );
				}
			}

			$heading = $multi
				? esc_html( $entry['lab'] )
				: esc_html__( 'Choose a rating to continue to your review.', 'doctor-ak-portal' );

			$html .= '<p class="dak-text" style="margin:8px 0 12px;font-family:' . $font . ';font-size:16px;line-height:24px;font-weight:600;color:' . Email_Template::COLOR_TEXT . ';">' . $heading . '</p>'
				. '<table role="presentation" class="dak-stars" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px -4px;"><tr>' . $cells . '</tr></table>';

			if ( $multi ) {
				/* translators: %s: lab name. */
				$links[] = array( sprintf( __( 'Review %s', 'doctor-ak-portal' ), $entry['lab'] ), self::review_url( $order, $entry['token'] ) );
			}

			$details[] = array(
				$entry['lab'],
				trim(
					( 'home' === $order['collection'] ? __( 'Home sample collection', 'doctor-ak-portal' ) : __( 'Lab visit', 'doctor-ak-portal' ) )
					. ( '' !== self::date_label( $order ) ? ' · ' . self::date_label( $order ) : '' )
				),
			);
		}

		$html .= '<p class="dak-muted" style="margin:0 0 24px;font-family:' . $font . ';font-size:13px;line-height:20px;color:' . Email_Template::COLOR_MUTED . ';">' . esc_html__( '1 = poor, 5 = excellent', 'doctor-ak-portal' ) . '</p>';

		$first_order = $entries[0]['order'];
		$ref         = '' !== $first_order['group_ref'] ? $first_order['group_ref'] : $first_order['booking_ref'];

		array_unshift( $details, array( __( 'Booking number', 'doctor-ak-portal' ), $ref ) );

		$labs_txt  = self::list_labs( $lab_list );
		$dashboard = Page_Finder::url_for_shortcode( 'patient_dashboard' );
		$settings  = '' !== $dashboard ? add_query_arg( 'tab', 'settings', $dashboard ) : '';
		$first     = trim( (string) $patient->first_name );

		return Email_Template::send(
			$patient->user_email,
			/* translators: %s: site name. */
			sprintf( __( '[%s] How was your lab test?', 'doctor-ak-portal' ), Lab_Group_Bookings::site_name() ),
			array(
				/* translators: %s: lab name(s). */
				'preheader'   => sprintf( __( 'Rate your experience with %s.', 'doctor-ak-portal' ), $labs_txt ),
				'eyebrow'     => __( 'Lab tests', 'doctor-ak-portal' ),
				'heading'     => $multi ? __( 'How were your labs?', 'doctor-ak-portal' ) : __( 'How was your lab test?', 'doctor-ak-portal' ),
				/* translators: %s: first name. */
				'greeting'    => '' !== $first ? sprintf( __( 'Hi %s,', 'doctor-ak-portal' ), $first ) : __( 'Hello,', 'doctor-ak-portal' ),
				'paragraphs'  => array(
					sprintf(
						/* translators: %s: lab name(s). */
						__( 'Thank you for having your tests done with %s. A quick rating helps other patients choose a lab.', 'doctor-ak-portal' ),
						$labs_txt
					),
				),
				'details'     => $details,
				'body_html'   => $html,
				'body_text'   => implode( "\n", $text ),
				'button'      => $multi ? array() : array(
					'label' => __( 'Write a review', 'doctor-ak-portal' ),
					'url'   => self::review_url( $first_order, $entries[0]['token'] ),
				),
				'links'       => $links,
				'notes'       => array_filter(
					array(
						__( 'Your rating is selected on the next page. You can change it before submitting.', 'doctor-ak-portal' ),
						sprintf(
							/* translators: %d: number of days. */
							__( 'This link is personal to you and works for %d days. Lab reviews are shown as “Verified patient” — never with your name.', 'doctor-ak-portal' ),
							self::TOKEN_TTL_DAYS
						),
						'' !== $settings
							? array(
								'text'       => __( 'Prefer not to get review requests?', 'doctor-ak-portal' ),
								'link_label' => __( 'Turn them off in your settings', 'doctor-ak-portal' ),
								'url'        => $settings,
							)
							: '',
					)
				),
				/* translators: %s: lab name(s). */
				'footer_note' => sprintf( __( 'You’re receiving this one-time email because you had lab tests with %s.', 'doctor-ak-portal' ), $labs_txt ),
			)
		);
	}

	/**
	 * "A", "A and B", "A, B and C".
	 *
	 * @param string[] $names Names.
	 * @return string
	 */
	private static function list_labs( array $names ) {
		$names = array_values( array_unique( $names ) );

		if ( count( $names ) < 2 ) {
			return (string) reset( $names );
		}

		$last = array_pop( $names );

		/* translators: 1: comma-separated names, 2: last name. */
		return sprintf( __( '%1$s and %2$s', 'doctor-ak-portal' ), implode( ', ', $names ), $last );
	}

	/**
	 * When the sample was collected (else the booked day), for messages.
	 *
	 * @param array $order Order.
	 * @return string
	 */
	public static function date_label( array $order ) {
		$date = '' !== $order['collected_at'] ? $order['collected_at'] : $order['preferred_date'];

		return '' !== $date ? date_i18n( 'j M Y', strtotime( $date ) ) : '';
	}

	/* ---------------------------------------------------------------------
	 * Tokens and links
	 * ------------------------------------------------------------------- */

	/**
	 * Creates the booking's review token (replacing any earlier one) and
	 * returns it. Only a keyed hash is stored.
	 *
	 * @param int $order_id Order ID.
	 * @return string Raw token, for the email links only.
	 */
	public static function issue_token( $order_id ) {
		global $wpdb;

		$token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe encoding of random bytes.

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'token_hash'    => self::hash_token( $token ),
				'token_expires' => time() + self::TOKEN_TTL_DAYS * DAY_IN_SECONDS,
				'used_at'       => null,
			),
			array( 'order_id' => (int) $order_id )
		);

		return $token;
	}

	/**
	 * Keyed hash of a token, as stored.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	private static function hash_token( $token ) {
		return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) . '|dak-lab-review' );
	}

	/**
	 * The booking's page (where the review form shows), or ''.
	 *
	 * @param array $order Order.
	 * @return string
	 */
	public static function page_url( array $order ) {
		return class_exists( Lab_Checkout::class ) ? Lab_Checkout::booking_url( $order['booking_ref'] ) : '';
	}

	/**
	 * The link for one star (or, with $rating 0, "Write a review").
	 *
	 * @param array  $order  Order.
	 * @param string $token  Raw token.
	 * @param int    $rating 1-5 to preselect, or 0.
	 * @return string
	 */
	public static function review_url( array $order, $token, $rating = 0 ) {
		$args = array( self::QUERY_TOKEN => $token );

		if ( $rating >= 1 && $rating <= 5 ) {
			$args[ self::QUERY_RATING ] = (int) $rating;
		}

		$url = self::page_url( $order );

		return '' !== $url ? add_query_arg( $args, $url ) : '';
	}

	/**
	 * Looks a token up and reports what it may be used for.
	 *
	 * @param string $token Raw token.
	 * @return array { status: 'valid'|'invalid'|'expired'|'used'|'reviewed'|'ineligible', order_id: int }
	 */
	public static function resolve_token( $token ) {
		global $wpdb;

		$token = (string) $token;

		if ( ! preg_match( '/^[A-Za-z0-9_-]{40,64}$/', $token ) ) {
			return array( 'status' => 'invalid', 'order_id' => 0 );
		}

		$hash = self::hash_token( $token );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE token_hash = %s LIMIT 1', $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! $row || ! hash_equals( (string) $row['token_hash'], $hash ) ) {
			return array( 'status' => 'invalid', 'order_id' => 0 );
		}

		$order_id = (int) $row['order_id'];

		if ( ! empty( $row['used_at'] ) ) {
			return array( 'status' => 'used', 'order_id' => $order_id );
		}

		if ( (int) $row['token_expires'] < time() ) {
			return array( 'status' => 'expired', 'order_id' => $order_id );
		}

		$order = Lab_Orders::find( $order_id );

		if ( ! $order ) {
			return array( 'status' => 'invalid', 'order_id' => 0 );
		}

		// Rated from the patient portal since the email went out.
		if ( null !== Lab_Reviews::find_for_order( $order_id ) ) {
			return array( 'status' => 'reviewed', 'order_id' => $order_id );
		}

		if ( ! Lab_Reviews::can_review( $order, $order['patient_id'] ) ) {
			return array( 'status' => 'ineligible', 'order_id' => $order_id );
		}

		return array( 'status' => 'valid', 'order_id' => $order_id );
	}

	/* ---------------------------------------------------------------------
	 * The review form
	 * ------------------------------------------------------------------- */

	/**
	 * 'template_redirect' callback: a review link was opened. Moves the token
	 * into an HttpOnly cookie and redirects to the same page without it, so
	 * the token never sits in the address bar, history, analytics or a
	 * Referer header. Writes nothing else — a mail scanner following the
	 * link changes nothing.
	 *
	 * @return void
	 */
	public static function handle_landing() {
		if ( ! isset( $_GET[ self::QUERY_TOKEN ] ) || ! class_exists( Lab_Checkout::class ) || ! Lab_Checkout::is_private_view() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token itself is the credential, checked on use.
			return;
		}

		$request = \DoctorAKPortal\Frontend\Lab_Browse::request();

		if ( ! $request || 'booking' !== $request['type'] ) {
			return;
		}

		$order = Lab_Bookings::find_by_ref( (string) $request['key'] );
		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_TOKEN ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		// Scoped to the booking in the link: the form only shows on its page.
		self::set_cookie( ( $order ? $order['id'] : 0 ) . '.' . $token, time() + self::COOKIE_TTL );

		wp_safe_redirect( remove_query_arg( array( self::QUERY_TOKEN, self::QUERY_STATUS ) ) . '#' . self::PANEL_ANCHOR, 303 );
		exit;
	}

	/**
	 * The token from the review cookie, if it was set for this booking.
	 *
	 * @param int $order_id Booking the page/request is about.
	 * @return string Token, or ''.
	 */
	private static function cookie_token( $order_id ) {
		if ( empty( $_COOKIE[ self::COOKIE ] ) || (int) $order_id < 1 ) {
			return '';
		}

		$parts = explode( '.', sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), 2 );

		return 2 === count( $parts ) && (int) $parts[0] === (int) $order_id ? $parts[1] : '';
	}

	/**
	 * Sets the token cookie.
	 *
	 * @param string $value   Value.
	 * @param int    $expires Unix time.
	 * @return void
	 */
	private static function set_cookie( $value, $expires ) {
		$options = array(
			'expires'  => $expires,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);

		if ( COOKIE_DOMAIN ) {
			$options['domain'] = COOKIE_DOMAIN;
		}

		setcookie( self::COOKIE, $value, $options ); // phpcs:ignore WordPress.VIP.RestrictedFunctions.cookies_setcookie, WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- HttpOnly credential cookie for the review form.
	}

	/**
	 * The review-link state for the booking page being rendered — null when
	 * no review link was opened for this booking.
	 *
	 * @param string $ref Booking number from the URL.
	 * @return array|null {
	 *     @type string $status     'valid', 'invalid', 'expired', 'used', 'reviewed', 'ineligible', 'wrong_account' or 'submitted'.
	 *     @type int    $rating     Preselected rating (1-5) or 0.
	 *     @type int    $order_id   Booking.
	 *     @type string $lab_name   The lab.
	 *     @type string $date_label When the sample was collected.
	 *     @type string $error      Submission error code, or ''.
	 *     @type string $action_url admin-post.php.
	 *     @type string $nonce      Form nonce.
	 * }
	 */
	public static function page_context( $ref ) {
		$order = Lab_Bookings::find_by_ref( (string) $ref );
		$token = $order ? self::cookie_token( $order['id'] ) : '';

		if ( '' === $token ) {
			return null;
		}

		$resolved = self::resolve_token( $token );

		// A link for a different booking shows nothing here.
		if ( $resolved['order_id'] > 0 && $resolved['order_id'] !== $order['id'] ) {
			return null;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$rating = isset( $_GET[ self::QUERY_RATING ] ) ? absint( $_GET[ self::QUERY_RATING ] ) : 0;
		$flag   = isset( $_GET[ self::QUERY_STATUS ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_STATUS ] ) ) : '';
		// phpcs:enable

		$status = $resolved['status'];

		if ( 'used' === $status && 'submitted' === $flag ) {
			$status = 'submitted';
		}

		if ( 'valid' === $status && is_user_logged_in() && get_current_user_id() !== $order['patient_id'] ) {
			$status = 'wrong_account';
		}

		$lab = Labs::find( $order['lab_id'] );

		return array(
			'status'     => $status,
			'rating'     => $rating >= 1 && $rating <= 5 ? $rating : 0,
			'order_id'   => $order['id'],
			'lab_name'   => $lab ? $lab['name'] : '',
			'date_label' => self::date_label( $order ),
			'error'      => in_array( $flag, array( 'error_rating', 'error_save', 'error_expired', 'error_session' ), true ) ? $flag : '',
			'action_url' => admin_url( 'admin-post.php' ),
			'nonce'      => wp_create_nonce( self::SUBMIT_ACTION ),
		);
	}

	/**
	 * admin-post callback (logged in or not): saves the review submitted
	 * from the form. POST only — following a link never gets here.
	 *
	 * @return void
	 */
	public static function handle_submit() {
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below.
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$rating   = isset( $_POST['rating'] ) ? absint( $_POST['rating'] ) : 0;
		// phpcs:enable

		$back = function ( $flag ) use ( $order_id, $rating ) {
			$order = $order_id > 0 ? Lab_Orders::find( $order_id ) : null;
			$url   = $order ? self::page_url( $order ) : '';
			$args  = array( self::QUERY_STATUS => $flag );

			if ( $rating >= 1 && $rating <= 5 ) {
				$args[ self::QUERY_RATING ] = $rating;
			}

			wp_safe_redirect( '' !== $url ? add_query_arg( $args, $url ) . '#' . self::PANEL_ANCHOR : home_url( '/' ), 303 );
			exit;
		};

		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
			$back( 'error_session' );
		}

		if ( ! isset( $_POST['_dak_lab_review_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dak_lab_review_nonce'] ) ), self::SUBMIT_ACTION ) ) {
			$back( 'error_session' );
		}

		$resolved = self::resolve_token( self::cookie_token( $order_id ) );

		if ( in_array( $resolved['status'], array( 'used', 'reviewed' ), true ) ) {
			$back( 'submitted' );
		}

		if ( 'valid' !== $resolved['status'] || $resolved['order_id'] !== $order_id ) {
			$back( 'error_expired' );
		}

		$order = Lab_Orders::find( $order_id );

		if ( ! $order || ( is_user_logged_in() && get_current_user_id() !== $order['patient_id'] ) ) {
			$back( 'error_expired' );
		}

		if ( $rating < 1 || $rating > 5 ) {
			$back( 'error_rating' );
		}

		$comment = isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : '';

		// One submission per link, even with a double-clicked button: only
		// one request can mark it used.
		$claimed = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET used_at = %s WHERE order_id = %d AND used_at IS NULL', current_time( 'mysql' ), $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( 1 !== (int) $claimed ) {
			$back( 'submitted' );
		}

		// The same save as the patient portal's review form.
		$saved = Lab_Reviews::add( $order_id, $order['patient_id'], $rating, $comment );

		if ( is_wp_error( $saved ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET used_at = NULL WHERE order_id = %d', $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$back( 'error_save' );
		}

		Lab_Catalog::changed();
		$back( 'submitted' );
	}
}

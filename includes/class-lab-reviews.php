<?php
/**
 * Patients' reviews of partner labs.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Reviews
 *
 * One review (1–5 stars, optional comment) per booking, by the patient who
 * booked it, once the sample has been collected. Reviews are published
 * straight away (they come from a real, completed booking); staff can hide
 * one, and show it again, from Dashboard → Lab Tests → Reviews. Only
 * published reviews count towards a lab's rating.
 *
 * Reviews are shown as "Verified patient" — never with the patient's name:
 * that someone had a lab test is health information.
 */
class Lab_Reviews {

	const TABLE       = 'dak_lab_reviews';
	const COMMENT_MAX = 1000;

	const STATUS_PUBLISHED = 'published';
	const STATUS_HIDDEN    = 'hidden';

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
	 * Status slug => label.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			self::STATUS_PUBLISHED => __( 'Published', 'doctor-ak-portal' ),
			self::STATUS_HIDDEN    => __( 'Hidden', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Whether a patient may review this booking now: theirs, at a lab, the
	 * sample collected (or results ready), and not reviewed yet.
	 *
	 * @param array $order      Order (Lab_Orders::find()).
	 * @param int   $patient_id Patient.
	 * @return bool
	 */
	public static function can_review( array $order, $patient_id ) {
		return (int) $patient_id > 0
			&& (int) $order['patient_id'] === (int) $patient_id
			&& (int) $order['lab_id'] > 0
			&& in_array( $order['status'], array( Lab_Orders::STATUS_COLLECTED, Lab_Orders::STATUS_READY ), true )
			&& null === self::find_for_order( $order['id'] );
	}

	/**
	 * The review of a booking, or null.
	 *
	 * @param int $order_id Order ID.
	 * @return array|null
	 */
	public static function find_for_order( $order_id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE order_id = %d', (int) $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Reviews of several bookings at once, order_id => review.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array
	 */
	public static function for_orders( array $order_ids ) {
		global $wpdb;

		$order_ids = array_values( array_filter( array_map( 'intval', $order_ids ) ) );

		if ( empty( $order_ids ) ) {
			return array();
		}

		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . ' WHERE order_id IN (' . implode( ',', $order_ids ) . ')', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$review                     = self::decode( $row );
			$out[ $review['order_id'] ] = $review;
		}

		return $out;
	}

	/**
	 * Saves a patient's review of their booking.
	 *
	 * @param int    $order_id   Order ID.
	 * @param int    $patient_id Patient (must own the order).
	 * @param mixed  $rating     1–5.
	 * @param string $comment    Optional.
	 * @return array|\WP_Error The review.
	 */
	public static function add( $order_id, $patient_id, $rating, $comment ) {
		global $wpdb;

		$order = Lab_Orders::find( $order_id );

		if ( ! $order || (int) $order['patient_id'] !== (int) $patient_id ) {
			return new \WP_Error( 'doctor_ak_lab_review_not_found', __( 'That booking could not be found.', 'doctor-ak-portal' ) );
		}

		if ( ! self::can_review( $order, $patient_id ) ) {
			return new \WP_Error( 'doctor_ak_lab_review_not_allowed', __( 'You can review a lab once your sample has been collected, and once per booking.', 'doctor-ak-portal' ) );
		}

		$rating = (int) $rating;

		if ( $rating < 1 || $rating > 5 ) {
			return new \WP_Error( 'doctor_ak_lab_review_rating', __( 'Please choose a rating from 1 to 5 stars.', 'doctor-ak-portal' ) );
		}

		$now = current_time( 'mysql' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table_name(),
			array(
				'lab_id'     => (int) $order['lab_id'],
				'order_id'   => (int) $order['id'],
				'patient_id' => (int) $patient_id,
				'rating'     => $rating,
				'comment'    => mb_substr( trim( sanitize_textarea_field( (string) $comment ) ), 0, self::COMMENT_MAX ),
				'status'     => self::STATUS_PUBLISHED,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		if ( ! $wpdb->insert_id ) {
			return new \WP_Error( 'doctor_ak_lab_review_failed', __( 'We couldn’t save your review. Please try again.', 'doctor-ak-portal' ) );
		}

		return self::find_for_order( $order['id'] );
	}

	/**
	 * Publishes or hides a review.
	 *
	 * @param int    $review_id Review ID.
	 * @param string $status    self::STATUS_*.
	 * @return bool
	 */
	public static function set_status( $review_id, $status ) {
		global $wpdb;

		if ( ! array_key_exists( $status, self::statuses() ) ) {
			return false;
		}

		return false !== $wpdb->update( self::table_name(), array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $review_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Each lab's published rating, lab_id => { average (1 decimal), count }.
	 *
	 * @param int[] $lab_ids Only these labs (all when empty).
	 * @return array
	 */
	public static function summaries( array $lab_ids = array() ) {
		global $wpdb;

		$lab_ids = array_values( array_filter( array_map( 'intval', $lab_ids ) ) );
		$where   = $lab_ids ? ' AND lab_id IN (' . implode( ',', $lab_ids ) . ')' : '';
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT lab_id, AVG(rating) AS average, COUNT(*) AS total FROM ' . self::table_name() . ' WHERE status = %s' . $where . ' GROUP BY lab_id', self::STATUS_PUBLISHED ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer IDs.
		$out     = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['lab_id'] ] = array(
				'average' => round( (float) $row['average'], 1 ),
				'count'   => (int) $row['total'],
			);
		}

		return $out;
	}

	/**
	 * A lab's latest published reviews.
	 *
	 * @param int $lab_id Lab ID.
	 * @param int $limit  How many.
	 * @return array
	 */
	public static function for_lab( $lab_id, $limit = 5 ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE lab_id = %d AND status = %s ORDER BY created_at DESC, id DESC LIMIT %d', (int) $lab_id, self::STATUS_PUBLISHED, max( 1, (int) $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Reviews for the staff list, newest first.
	 *
	 * @param array $args { status?: string, lab_id?: int, page?: int, per_page?: int }.
	 * @return array { rows, total }
	 */
	public static function admin_query( array $args ) {
		global $wpdb;

		$where = array( '1=1' );

		if ( ! empty( $args['status'] ) && array_key_exists( $args['status'], self::statuses() ) ) {
			$where[] = $wpdb->prepare( 'status = %s', $args['status'] );
		}

		if ( ! empty( $args['lab_id'] ) ) {
			$where[] = $wpdb->prepare( 'lab_id = %d', (int) $args['lab_id'] );
		}

		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$sql      = ' FROM ' . self::table_name() . ' WHERE ' . implode( ' AND ', $where );
		$total    = (int) $wpdb->get_var( 'SELECT COUNT(*)' . $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- parts prepared above.
		$rows     = $wpdb->get_results( 'SELECT *' . $sql . $wpdb->prepare( ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $per_page, ( $page - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- parts prepared above.

		return array(
			'rows'  => array_map( array( __CLASS__, 'decode' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Casts a raw row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode( array $row ) {
		return array(
			'id'         => (int) $row['id'],
			'lab_id'     => (int) $row['lab_id'],
			'order_id'   => (int) $row['order_id'],
			'patient_id' => (int) $row['patient_id'],
			'rating'     => (int) $row['rating'],
			'comment'    => (string) $row['comment'],
			'status'     => (string) $row['status'],
			'created_at' => (string) $row['created_at'],
		);
	}
}

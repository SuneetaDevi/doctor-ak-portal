<?php
/**
 * Doctor change requests: clinic, session, service and video-price edits a
 * doctor makes from their own dashboard, held for an administrator to
 * approve before they reach the public website.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Doctor_Change_Requests
 *
 * A doctor's save/delete on their Clinics, Services or Video Consultation
 * tab is validated exactly as before, then stored here (status 'pending')
 * instead of being written to the live Clinics/Services/Video_Pricing data.
 * The public site, booking and billing keep reading the live data, so they
 * only see a change once an administrator approves it — approve() then
 * applies it through the same Clinics/Services/Video_Pricing methods the
 * direct save used to call.
 *
 * At most one pending request exists per doctor + kind + target: a doctor
 * who edits the same clinic twice before review replaces the first request
 * rather than stacking two (each new clinic/service is its own target, so
 * two "add" requests stay separate). Admin edits (Doctor Sessions, Services,
 * Video Consultation sections) never come through here — they apply at once.
 */
class Doctor_Change_Requests {

	const TABLE = 'dak_doctor_change_requests';

	const KIND_CLINIC      = 'clinic';
	const KIND_SERVICE     = 'service';
	const KIND_VIDEO_PRICE = 'video_price';

	const ACTION_CREATE = 'create';
	const ACTION_UPDATE = 'update';
	const ACTION_DELETE = 'delete';

	const STATUS_PENDING   = 'pending';
	const STATUS_APPROVED  = 'approved';
	const STATUS_REJECTED  = 'rejected';
	const STATUS_WITHDRAWN = 'withdrawn';

	/**
	 * Fired after a doctor submits (or replaces) a pending request.
	 * Arguments: request ID.
	 */
	const HOOK_SUBMITTED = 'doctor_ak_change_request_submitted';

	/**
	 * Fired after an administrator approves or rejects a request.
	 * Arguments: request ID.
	 */
	const HOOK_REVIEWED = 'doctor_ak_change_request_reviewed';

	/**
	 * Returns the fully prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Kind slug => label.
	 *
	 * @return array
	 */
	public static function kinds() {
		return array(
			self::KIND_CLINIC      => __( 'Clinic & sessions', 'doctor-ak-portal' ),
			self::KIND_SERVICE     => __( 'Service', 'doctor-ak-portal' ),
			self::KIND_VIDEO_PRICE => __( 'Video consultation pricing', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Action slug => label.
	 *
	 * @return array
	 */
	public static function actions() {
		return array(
			self::ACTION_CREATE => __( 'Add', 'doctor-ak-portal' ),
			self::ACTION_UPDATE => __( 'Edit', 'doctor-ak-portal' ),
			self::ACTION_DELETE => __( 'Remove', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Status slug => label.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			self::STATUS_PENDING   => __( 'Pending', 'doctor-ak-portal' ),
			self::STATUS_APPROVED  => __( 'Approved', 'doctor-ak-portal' ),
			self::STATUS_REJECTED  => __( 'Rejected', 'doctor-ak-portal' ),
			self::STATUS_WITHDRAWN => __( 'Withdrawn', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Stores a doctor's change for review. Replaces the doctor's existing
	 * pending request for the same kind + target (an edit or removal of the
	 * same clinic/service, or their video pricing) instead of adding a
	 * second one.
	 *
	 * @param int    $doctor_id Doctor's user ID.
	 * @param string $kind      self::KIND_*.
	 * @param string $action    self::ACTION_*.
	 * @param int    $target_id Clinic/service ID for an update/delete; 0 for a create or video pricing.
	 * @param array  $payload   Already-validated data to apply on approval (fields/sessions).
	 * @param string $summary   Short name shown in lists (clinic/service name).
	 * @return int|false Request ID, or false on failure.
	 */
	public static function submit( $doctor_id, $kind, $action, $target_id, array $payload, $summary ) {
		global $wpdb;

		if ( ! array_key_exists( $kind, self::kinds() ) || ! array_key_exists( $action, self::actions() ) ) {
			return false;
		}

		$doctor_id = (int) $doctor_id;
		$target_id = (int) $target_id;
		$now       = current_time( 'mysql' );
		$data      = array(
			'action'       => $action,
			'summary'      => mb_substr( (string) $summary, 0, 191 ),
			'payload'      => wp_json_encode( $payload ),
			'submitted_at' => $now,
		);

		$existing_id = 0;

		// A create has no target yet, so each new clinic/service stays its
		// own request; everything else replaces the pending one it overlaps.
		if ( self::ACTION_CREATE !== $action ) {
			$existing_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM ' . self::table_name() . ' WHERE doctor_id = %d AND kind = %s AND target_id = %d AND action <> %s AND status = %s ORDER BY id DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
					$doctor_id,
					$kind,
					$target_id,
					self::ACTION_CREATE,
					self::STATUS_PENDING
				)
			);
		}

		if ( $existing_id > 0 ) {
			$updated = $wpdb->update( self::table_name(), $data, array( 'id' => $existing_id ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) );

			if ( false === $updated ) {
				return false;
			}

			$request_id = $existing_id;
		} else {
			$inserted = $wpdb->insert(
				self::table_name(),
				array_merge(
					$data,
					array(
						'doctor_id' => $doctor_id,
						'kind'      => $kind,
						'target_id' => $target_id,
						'status'    => self::STATUS_PENDING,
					)
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
			);

			if ( ! $inserted ) {
				return false;
			}

			$request_id = (int) $wpdb->insert_id;
		}

		do_action( self::HOOK_SUBMITTED, $request_id );

		return $request_id;
	}

	/**
	 * One request, with its payload decoded.
	 *
	 * @param int $request_id Request ID.
	 * @return array|null
	 */
	public static function find( $request_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $request_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
			ARRAY_A
		);

		return $row ? self::decode_row( $row ) : null;
	}

	/**
	 * A doctor's pending requests, oldest first, optionally of one kind.
	 *
	 * @param int         $doctor_id Doctor's user ID.
	 * @param string|null $kind      self::KIND_*, or null for all.
	 * @return array
	 */
	public static function pending_for_doctor( $doctor_id, $kind = null ) {
		global $wpdb;

		$sql    = 'SELECT * FROM ' . self::table_name() . ' WHERE doctor_id = %d AND status = %s';
		$params = array( (int) $doctor_id, self::STATUS_PENDING );

		if ( null !== $kind ) {
			$sql     .= ' AND kind = %s';
			$params[] = $kind;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY id ASC', $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments above.

		return array_map( array( __CLASS__, 'decode_row' ), (array) $rows );
	}

	/**
	 * A doctor's most recent reviewed (approved/rejected) requests of one
	 * kind, newest first — shown on their tab so they can see the outcome.
	 *
	 * @param int    $doctor_id Doctor's user ID.
	 * @param string $kind      self::KIND_*.
	 * @param int    $days      How far back to look.
	 * @return array
	 */
	public static function recent_reviewed_for_doctor( $doctor_id, $kind, $days = 14 ) {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( (int) $days * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared against local-time reviewed_at.

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table_name() . ' WHERE doctor_id = %d AND kind = %s AND status IN (%s, %s) AND reviewed_at >= %s ORDER BY reviewed_at DESC LIMIT 10', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
				(int) $doctor_id,
				$kind,
				self::STATUS_APPROVED,
				self::STATUS_REJECTED,
				$since
			),
			ARRAY_A
		);

		return array_map( array( __CLASS__, 'decode_row' ), (array) $rows );
	}

	/**
	 * How many requests are waiting for review, across every doctor.
	 *
	 * @return int
	 */
	public static function pending_count() {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table_name() . ' WHERE status = %s', self::STATUS_PENDING ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
		);
	}

	/**
	 * Count of requests per status.
	 *
	 * @return array status => int.
	 */
	public static function status_counts() {
		global $wpdb;

		$counts = array_fill_keys( array_keys( self::statuses() ), 0 );
		$rows   = $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . self::table_name() . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name, not user input.

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['n'];
			}
		}

		return $counts;
	}

	/**
	 * Requests for the admin list.
	 *
	 * @param array $args {
	 *     @type string $status    Status slug, '' for all.
	 *     @type int    $doctor_id Doctor filter, 0 for all.
	 *     @type int    $limit     Max rows (default 200).
	 * }
	 * @return array
	 */
	public static function admin_query( array $args = array() ) {
		global $wpdb;

		$status    = isset( $args['status'] ) ? (string) $args['status'] : '';
		$doctor_id = isset( $args['doctor_id'] ) ? (int) $args['doctor_id'] : 0;
		$limit     = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 200;

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}

		if ( $doctor_id > 0 ) {
			$where[]  = 'doctor_id = %d';
			$params[] = $doctor_id;
		}

		// Pending: oldest first (first come, first reviewed); otherwise newest first.
		$order    = self::STATUS_PENDING === $status ? 'submitted_at ASC, id ASC' : 'COALESCE(reviewed_at, submitted_at) DESC, id DESC';
		$params[] = $limit;

		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $order . ' LIMIT %d', $params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments above.
			ARRAY_A
		);

		return array_map( array( __CLASS__, 'decode_row' ), (array) $rows );
	}

	/**
	 * Applies a pending request to the live data and marks it approved.
	 * Re-checks that whatever it changes still exists and still belongs to
	 * the doctor, since time may have passed since it was submitted.
	 *
	 * @param int $request_id Request ID.
	 * @param int $admin_id   Reviewer's user ID.
	 * @return true|\WP_Error
	 */
	public static function approve( $request_id, $admin_id ) {
		$request = self::find( $request_id );

		if ( ! $request || self::STATUS_PENDING !== $request['status'] ) {
			return new \WP_Error( 'doctor_ak_change_not_pending', __( 'This request has already been dealt with.', 'doctor-ak-portal' ) );
		}

		$result_id = self::apply( $request );

		if ( is_wp_error( $result_id ) ) {
			return $result_id;
		}

		self::mark_reviewed( $request['id'], self::STATUS_APPROVED, $admin_id, '', $result_id );

		return true;
	}

	/**
	 * Marks a pending request rejected — nothing live changes.
	 *
	 * @param int    $request_id Request ID.
	 * @param int    $admin_id   Reviewer's user ID.
	 * @param string $note       Reason shown to the doctor.
	 * @return true|\WP_Error
	 */
	public static function reject( $request_id, $admin_id, $note = '' ) {
		$request = self::find( $request_id );

		if ( ! $request || self::STATUS_PENDING !== $request['status'] ) {
			return new \WP_Error( 'doctor_ak_change_not_pending', __( 'This request has already been dealt with.', 'doctor-ak-portal' ) );
		}

		self::mark_reviewed( $request['id'], self::STATUS_REJECTED, $admin_id, $note, 0 );

		return true;
	}

	/**
	 * The doctor cancels one of their own pending requests.
	 *
	 * @param int $request_id Request ID.
	 * @param int $doctor_id  Doctor's user ID.
	 * @return bool
	 */
	public static function withdraw( $request_id, $doctor_id ) {
		global $wpdb;

		$updated = $wpdb->update(
			self::table_name(),
			array(
				'status'      => self::STATUS_WITHDRAWN,
				'reviewed_at' => current_time( 'mysql' ),
			),
			array(
				'id'        => (int) $request_id,
				'doctor_id' => (int) $doctor_id,
				'status'    => self::STATUS_PENDING,
			),
			array( '%s', '%s' ),
			array( '%d', '%d', '%s' )
		);

		return (bool) $updated;
	}

	/**
	 * Writes the review outcome and fires HOOK_REVIEWED.
	 *
	 * @param int    $request_id Request ID.
	 * @param string $status     STATUS_APPROVED or STATUS_REJECTED.
	 * @param int    $admin_id   Reviewer.
	 * @param string $note       Reason (rejections).
	 * @param int    $result_id  Clinic/service ID created or changed (approvals).
	 * @return void
	 */
	private static function mark_reviewed( $request_id, $status, $admin_id, $note, $result_id ) {
		global $wpdb;

		$wpdb->update(
			self::table_name(),
			array(
				'status'      => $status,
				'admin_note'  => (string) $note,
				'result_id'   => (int) $result_id,
				'reviewed_at' => current_time( 'mysql' ),
				'reviewed_by' => (int) $admin_id,
			),
			array( 'id' => (int) $request_id ),
			array( '%s', '%s', '%d', '%s', '%d' ),
			array( '%d' )
		);

		do_action( self::HOOK_REVIEWED, (int) $request_id );
	}

	/**
	 * Applies a request's payload to the live data.
	 *
	 * @param array $request Decoded request row.
	 * @return int|\WP_Error ID of the clinic/service created or changed (0 for video pricing).
	 */
	private static function apply( array $request ) {
		$doctor_id = (int) $request['doctor_id'];
		$target_id = (int) $request['target_id'];
		$payload   = $request['payload'];

		if ( ! get_userdata( $doctor_id ) ) {
			return new \WP_Error( 'doctor_ak_change_doctor_missing', __( 'This doctor’s account no longer exists.', 'doctor-ak-portal' ) );
		}

		switch ( $request['kind'] ) {
			case self::KIND_CLINIC:
				if ( self::ACTION_DELETE !== $request['action'] ) {
					$location_id = isset( $payload['fields']['clinic_location_id'] ) ? (int) $payload['fields']['clinic_location_id'] : 0;

					// A clinic the doctor added because it wasn't on the list:
					// it joins the list now, on approval.
					if ( 0 === $location_id && ! empty( $payload['new_location'] ) && ! empty( $payload['fields'] ) ) {
						$location_id = self::add_requested_location( (array) $payload['new_location'] );

						if ( is_wp_error( $location_id ) ) {
							return $location_id;
						}

						$payload['fields']['clinic_location_id'] = $location_id;
					}

					if ( $location_id > 0 && ! Clinic_Locations::find( $location_id ) ) {
						return new \WP_Error( 'doctor_ak_change_location_missing', __( 'The clinic this request points to has since been removed from Locations. Reject it and ask the doctor to choose another clinic.', 'doctor-ak-portal' ) );
					}

					if ( empty( $payload['fields'] ) || ! isset( $payload['sessions'] ) ) {
						return new \WP_Error( 'doctor_ak_change_payload', __( 'This request is incomplete and can’t be applied.', 'doctor-ak-portal' ) );
					}
				}

				if ( self::ACTION_CREATE === $request['action'] ) {
					$created = Clinics::create( $doctor_id, (array) $payload['fields'], (array) $payload['sessions'] );

					return $created ? (int) $created : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The clinic could not be saved. Please try again.', 'doctor-ak-portal' ) );
				}

				$clinic = Clinics::find( $target_id );

				if ( ! $clinic || (int) $clinic['doctor_id'] !== $doctor_id ) {
					return new \WP_Error( 'doctor_ak_change_target_missing', __( 'That clinic no longer exists, so this change can’t be applied.', 'doctor-ak-portal' ) );
				}

				if ( self::ACTION_DELETE === $request['action'] ) {
					return Clinics::delete( $target_id, $doctor_id ) ? $target_id : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The clinic could not be removed. Please try again.', 'doctor-ak-portal' ) );
				}

				return Clinics::update( $target_id, (array) $payload['fields'], (array) $payload['sessions'], $doctor_id ) ? $target_id : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The clinic could not be saved. Please try again.', 'doctor-ak-portal' ) );

			case self::KIND_SERVICE:
				if ( self::ACTION_DELETE !== $request['action'] && empty( $payload['fields'] ) ) {
					return new \WP_Error( 'doctor_ak_change_payload', __( 'This request is incomplete and can’t be applied.', 'doctor-ak-portal' ) );
				}

				if ( self::ACTION_CREATE === $request['action'] ) {
					$created = Services::create( $doctor_id, (array) $payload['fields'], 0 );

					return $created ? (int) $created : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The service could not be saved. Please try again.', 'doctor-ak-portal' ) );
				}

				$service = Services::find( $target_id );

				if ( ! $service || (int) $service['doctor_id'] !== $doctor_id ) {
					return new \WP_Error( 'doctor_ak_change_target_missing', __( 'That service no longer exists, so this change can’t be applied.', 'doctor-ak-portal' ) );
				}

				if ( self::ACTION_DELETE === $request['action'] ) {
					return Services::delete( $target_id, $doctor_id ) ? $target_id : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The service could not be removed. Please try again.', 'doctor-ak-portal' ) );
				}

				// null image: a doctor's own save never changes the image.
				return Services::update( $target_id, (array) $payload['fields'], $doctor_id, null ) ? $target_id : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The service could not be saved. Please try again.', 'doctor-ak-portal' ) );

			case self::KIND_VIDEO_PRICE:
				if ( empty( $payload['fields'] ) ) {
					return new \WP_Error( 'doctor_ak_change_payload', __( 'This request is incomplete and can’t be applied.', 'doctor-ak-portal' ) );
				}

				Video_Pricing::save_for_doctor( $doctor_id, (array) $payload['fields'] );

				return 0;
		}

		return new \WP_Error( 'doctor_ak_change_kind', __( 'Unknown kind of change.', 'doctor-ak-portal' ) );
	}

	/**
	 * Adds the clinic a doctor's request brought with it to the master
	 * clinic list — or, when the same clinic (name and area) is already
	 * there, e.g. an administrator added it meanwhile, uses that one.
	 *
	 * @param array $location Clinic_Locations fields, see Clinic_Handler::sanitize_new_location().
	 * @return int|\WP_Error The clinic-location ID.
	 */
	private static function add_requested_location( array $location ) {
		foreach ( array( 'name', 'country', 'city' ) as $required ) {
			if ( empty( $location[ $required ] ) ) {
				return new \WP_Error( 'doctor_ak_change_payload', __( 'This request is incomplete and can’t be applied.', 'doctor-ak-portal' ) );
			}
		}

		$location = array_merge(
			array(
				'address'       => '',
				'area'          => '',
				'phone'         => '',
				'contact_email' => '',
				'keywords'      => '',
			),
			$location
		);

		$existing = Clinic_Locations::find_duplicate( $location );

		if ( $existing ) {
			return (int) $existing['id'];
		}

		$created = Clinic_Locations::create( $location );

		return $created ? (int) $created : new \WP_Error( 'doctor_ak_change_apply_failed', __( 'The new clinic could not be added to the clinic list. Please try again.', 'doctor-ak-portal' ) );
	}

	/**
	 * Decodes a raw row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function decode_row( array $row ) {
		$payload = json_decode( (string) $row['payload'], true );

		$row['id']          = (int) $row['id'];
		$row['doctor_id']   = (int) $row['doctor_id'];
		$row['target_id']   = (int) $row['target_id'];
		$row['result_id']   = (int) $row['result_id'];
		$row['reviewed_by'] = (int) $row['reviewed_by'];
		$row['payload']     = is_array( $payload ) ? $payload : array();
		$row['admin_note']  = (string) $row['admin_note'];

		return $row;
	}

	/**
	 * "Add clinic", "Edit service", "Change video consultation pricing"…
	 *
	 * @param array $request Decoded request.
	 * @return string
	 */
	public static function title( array $request ) {
		if ( self::KIND_VIDEO_PRICE === $request['kind'] ) {
			return __( 'Change video consultation pricing', 'doctor-ak-portal' );
		}

		$is_clinic = self::KIND_CLINIC === $request['kind'];

		switch ( $request['action'] ) {
			case self::ACTION_CREATE:
				return $is_clinic ? __( 'Add clinic', 'doctor-ak-portal' ) : __( 'Add service', 'doctor-ak-portal' );
			case self::ACTION_DELETE:
				return $is_clinic ? __( 'Remove clinic', 'doctor-ak-portal' ) : __( 'Remove service', 'doctor-ak-portal' );
			default:
				return $is_clinic ? __( 'Edit clinic & sessions', 'doctor-ak-portal' ) : __( 'Edit service', 'doctor-ak-portal' );
		}
	}

	/**
	 * Before/after rows for review screens: label, current live value, and
	 * requested value. Rows whose value doesn't change are flagged so the
	 * screen can highlight what's different.
	 *
	 * @param array $request Decoded request.
	 * @return array List of array( 'label', 'before', 'after', 'changed' ).
	 */
	public static function diff_rows( array $request ) {
		$before = array();
		$after  = array();

		switch ( $request['kind'] ) {
			case self::KIND_CLINIC:
				$current = $request['target_id'] > 0 ? Clinics::find( $request['target_id'] ) : null;

				// An edit/removal of a clinic that's since been deleted.
				if ( $request['target_id'] > 0 && ! $current && self::STATUS_PENDING === $request['status'] ) {
					return array();
				}

				$before = $current ? self::clinic_values( $current, $current['sessions'] ) : array();

				if ( self::ACTION_DELETE !== $request['action'] && ! empty( $request['payload']['fields'] ) ) {
					$after = self::clinic_values( (array) $request['payload']['fields'], isset( $request['payload']['sessions'] ) ? (array) $request['payload']['sessions'] : array() );

					if ( ! empty( $request['payload']['new_location'] ) ) {
						$after[ __( 'Clinic list', 'doctor-ak-portal' ) ] = self::STATUS_PENDING === $request['status']
							? __( 'New clinic, not on the list yet — approving adds it', 'doctor-ak-portal' )
							: __( 'New clinic, added to the list', 'doctor-ak-portal' );
					}
				}
				break;

			case self::KIND_SERVICE:
				$current = $request['target_id'] > 0 ? Services::find( $request['target_id'] ) : null;

				// An edit/removal of a service that's since been deleted.
				if ( $request['target_id'] > 0 && ! $current && self::STATUS_PENDING === $request['status'] ) {
					return array();
				}

				$before = $current ? self::service_values( $current ) : array();

				if ( self::ACTION_DELETE !== $request['action'] && ! empty( $request['payload']['fields'] ) ) {
					$after = self::service_values( (array) $request['payload']['fields'] );
				}
				break;

			case self::KIND_VIDEO_PRICE:
				$before = self::video_values( Video_Pricing::get_for_doctor( $request['doctor_id'] ) );
				$after  = ! empty( $request['payload']['fields'] ) ? self::video_values( (array) $request['payload']['fields'] ) : array();
				break;
		}

		$labels = array_keys( $before + $after );
		$rows   = array();

		foreach ( $labels as $label ) {
			$old = isset( $before[ $label ] ) ? $before[ $label ] : '';
			$new = self::ACTION_DELETE === $request['action'] ? '' : ( isset( $after[ $label ] ) ? $after[ $label ] : '' );

			$rows[] = array(
				'label'   => $label,
				'before'  => $old,
				'after'   => $new,
				'changed' => $old !== $new,
			);
		}

		return $rows;
	}

	/**
	 * Display values for a clinic.
	 *
	 * @param array $fields   Clinic row or sanitized fields.
	 * @param array $sessions Weekly sessions.
	 * @return array label => string.
	 */
	private static function clinic_values( array $fields, array $sessions ) {
		$is_video = isset( $fields['type'] ) && Clinics::TYPE_VIDEO === $fields['type'];
		$country  = isset( $fields['country'] ) ? (string) $fields['country'] : '';
		$city     = isset( $fields['city'] ) ? (string) $fields['city'] : '';
		$area     = isset( $fields['area'] ) ? (string) $fields['area'] : '';

		$location = $is_video ? '' : implode(
			', ',
			array_filter(
				array(
					isset( $fields['address'] ) ? (string) $fields['address'] : '',
					'' !== $area ? Locations::area_label( $country, $city, $area ) : '',
					'' !== $city ? Locations::city_label( $country, $city ) : '',
				)
			)
		);

		return array(
			__( 'Clinic', 'doctor-ak-portal' )          => isset( $fields['name'] ) ? (string) $fields['name'] : '',
			__( 'Type', 'doctor-ak-portal' )            => $is_video ? __( 'Video consultation', 'doctor-ak-portal' ) : __( 'Physical clinic', 'doctor-ak-portal' ),
			__( 'Location', 'doctor-ak-portal' )        => $location,
			__( 'Weekly sessions', 'doctor-ak-portal' ) => self::sessions_summary( $sessions ),
		);
	}

	/**
	 * One line per open day: "Mon: 09:00–13:00 (15 min), 17:00–20:00 (15 min)".
	 *
	 * @param array $sessions Weekly sessions.
	 * @return string
	 */
	public static function sessions_summary( array $sessions ) {
		$lines = array();

		foreach ( Clinics::session_days() as $day_slug => $day_label ) {
			$parts = array();

			foreach ( array_keys( Clinics::session_periods() ) as $period_slug ) {
				$period = isset( $sessions[ $day_slug ][ $period_slug ] ) ? (array) $sessions[ $day_slug ][ $period_slug ] : array();

				if ( ! empty( $period['enabled'] ) ) {
					$parts[] = sprintf(
						/* translators: 1: start time, 2: end time, 3: slot minutes. */
						__( '%1$s–%2$s (%3$d min)', 'doctor-ak-portal' ),
						isset( $period['start'] ) ? $period['start'] : '',
						isset( $period['end'] ) ? $period['end'] : '',
						isset( $period['slot_duration_minutes'] ) ? (int) $period['slot_duration_minutes'] : 0
					);
				}
			}

			if ( ! empty( $parts ) ) {
				$lines[] = mb_substr( $day_label, 0, 3 ) . ': ' . implode( ', ', $parts );
			}
		}

		return ! empty( $lines ) ? implode( "\n", $lines ) : __( 'No days open', 'doctor-ak-portal' );
	}

	/**
	 * Display values for a service.
	 *
	 * @param array $fields Service row or sanitized fields.
	 * @return array label => string.
	 */
	private static function service_values( array $fields ) {
		$categories = Service_Categories::get_all();
		$category   = isset( $fields['category'] ) ? (string) $fields['category'] : '';
		// A live row's 'charge' is already discounted; base_charge is the full price.
		$charge     = isset( $fields['base_charge'] ) ? (float) $fields['base_charge'] : ( isset( $fields['charge'] ) ? (float) $fields['charge'] : 0.0 );
		$discount   = isset( $fields['discount_percent'] ) ? (int) $fields['discount_percent'] : 0;
		$ends       = isset( $fields['discount_ends_at'] ) ? (string) $fields['discount_ends_at'] : '';

		$discount_text = __( 'None', 'doctor-ak-portal' );

		if ( $discount > 0 ) {
			$discount_text = '' !== $ends && '0000-00-00 00:00:00' !== $ends
				/* translators: 1: percent, 2: end date. */
				? sprintf( __( '%1$d%% until %2$s', 'doctor-ak-portal' ), $discount, Dashboard_Format::date( $ends ) )
				/* translators: %d: percent. */
				: sprintf( __( '%d%% (no end date)', 'doctor-ak-portal' ), $discount );
		}

		$minutes = isset( $fields['duration_minutes'] ) ? (int) $fields['duration_minutes'] : 0;

		return array(
			__( 'Service', 'doctor-ak-portal' )         => isset( $fields['name'] ) ? (string) $fields['name'] : '',
			__( 'Category', 'doctor-ak-portal' )        => isset( $categories[ $category ] ) ? $categories[ $category ] : __( 'Uncategorised', 'doctor-ak-portal' ),
			__( 'Price', 'doctor-ak-portal' )           => Dashboard_Format::money( $charge, __( 'Free', 'doctor-ak-portal' ) ),
			__( 'Discount', 'doctor-ak-portal' )        => $discount_text,
			__( 'Duration', 'doctor-ak-portal' )        => $minutes > 0 ? Dashboard_Format::duration( $minutes ) : __( 'Not set', 'doctor-ak-portal' ),
			__( 'Status', 'doctor-ak-portal' )          => ! empty( $fields['active'] ) ? __( 'Active', 'doctor-ak-portal' ) : __( 'Inactive', 'doctor-ak-portal' ),
			__( 'Requires a doctor', 'doctor-ak-portal' ) => ! empty( $fields['requires_doctor'] ) ? __( 'Yes', 'doctor-ak-portal' ) : __( 'No', 'doctor-ak-portal' ),
		);
	}

	/**
	 * Display values for video pricing.
	 *
	 * @param array $fields Video_Pricing::get_for_doctor() or sanitized fields.
	 * @return array label => string.
	 */
	private static function video_values( array $fields ) {
		$hours = function ( $value ) {
			$value = (float) $value;

			/* translators: %s: number of hours. */
			return sprintf( __( '%s h', 'doctor-ak-portal' ), number_format_i18n( $value, floor( $value ) === $value ? 0 : 1 ) );
		};

		$discount = isset( $fields['discount_percent'] ) ? (int) $fields['discount_percent'] : 0;
		$ends     = isset( $fields['discount_ends_at'] ) ? (string) $fields['discount_ends_at'] : '';

		return array(
			__( 'Price', 'doctor-ak-portal' )                   => Dashboard_Format::money( isset( $fields['price'] ) ? (float) $fields['price'] : 0, __( 'Free', 'doctor-ak-portal' ) ),
			__( 'Discount', 'doctor-ak-portal' )                => $discount > 0 ? $discount . '%' : __( 'None', 'doctor-ak-portal' ),
			__( 'Discount ends', 'doctor-ak-portal' )           => $discount > 0 ? ( '' !== $ends ? $ends : __( 'Never', 'doctor-ak-portal' ) ) : '',
			__( 'Instant booking window', 'doctor-ak-portal' )  => $hours( isset( $fields['instant_lead_hours'] ) ? $fields['instant_lead_hours'] : 0 ),
			__( 'Instant-booking surcharge', 'doctor-ak-portal' ) => Dashboard_Format::money( isset( $fields['instant_surcharge'] ) ? (float) $fields['instant_surcharge'] : 0, __( 'None', 'doctor-ak-portal' ) ),
			__( 'Refund window', 'doctor-ak-portal' )           => $hours( isset( $fields['cancel_refund_hours'] ) ? $fields['cancel_refund_hours'] : 0 ),
		);
	}
}

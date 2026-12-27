<?php
/**
 * Doctor services — bookable offerings (e.g. "OPD Consultation") each with
 * its own category, charge, and duration.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Services
 *
 * A doctor can offer several services, each tagged 'clinic' (onsite) or
 * 'video' (online), with its own charge and duration. Patients pick one
 * when booking (see Booking_Handler), and its charge becomes the amount
 * charged through Swich for paid video bookings (see Swich_Payment).
 * Storage mirrors Clinics: a plain DB table, no post type.
 */
class Services {

	/**
	 * Base table name (without the WordPress table prefix).
	 *
	 * @var string
	 */
	const TABLE = 'dak_services';

	const TYPE_CLINIC = 'clinic';
	const TYPE_VIDEO  = 'video';

	/**
	 * The one category whose services can be done at the patient's home
	 * (a nurse visits), when they're requested rather than booked with a
	 * doctor — see sanitize_home_from_request().
	 *
	 * @var string
	 */
	const HOME_CATEGORY = 'nursing';

	/**
	 * The service every doctor gets by default (admin Add/Edit Doctor form,
	 * see Admin_User_Handler). Matched case-insensitively.
	 *
	 * @var string
	 */
	const DEFAULT_OPD_NAME = 'OPD Consultation';

	/**
	 * Whether a service name is the default OPD consultation.
	 *
	 * @param string $name Service name.
	 * @return bool
	 */
	public static function is_default_opd( $name ) {
		return 0 === strcasecmp( trim( (string) $name ), self::DEFAULT_OPD_NAME );
	}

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
	 * Validates and sanitizes a service's fields from a request.
	 *
	 * @param array $posted Raw request array (e.g. $_POST, already a plain array).
	 * @return array|\WP_Error Sanitized fields, or WP_Error on invalid input.
	 */
	public static function sanitize_fields_from_request( array $posted ) {
		$name = isset( $posted['name'] ) ? sanitize_text_field( wp_unslash( $posted['name'] ) ) : '';

		if ( '' === $name ) {
			return new \WP_Error( 'doctor_ak_service_name_required', __( 'Please provide a name for this service.', 'doctor-ak-portal' ) );
		}

		// Services are onsite (clinic) only — video consultations use a
		// fixed per-doctor price instead (see Video_Pricing).
		$type = self::TYPE_CLINIC;

		$category = isset( $posted['category'] ) ? sanitize_key( wp_unslash( $posted['category'] ) ) : '';

		if ( '' !== $category && ! Service_Categories::is_valid( $category ) ) {
			return new \WP_Error( 'doctor_ak_service_category_invalid', __( 'Please choose a valid category.', 'doctor-ak-portal' ) );
		}

		$charge = isset( $posted['charge'] ) ? (float) wp_unslash( $posted['charge'] ) : 0;

		if ( $charge < 0 ) {
			return new \WP_Error( 'doctor_ak_service_charge_invalid', __( 'Please provide a valid charge.', 'doctor-ak-portal' ) );
		}

		$duration_minutes = isset( $posted['duration_minutes'] ) ? absint( wp_unslash( $posted['duration_minutes'] ) ) : 0;

		if ( $duration_minutes < 0 || $duration_minutes > 480 ) {
			return new \WP_Error( 'doctor_ak_service_duration_invalid', __( 'Please provide a valid duration in minutes.', 'doctor-ak-portal' ) );
		}

		$active          = ! empty( $posted['active'] );
		$requires_doctor = ! empty( $posted['requires_doctor'] );

		$fields = array(
			'type'             => $type,
			'name'             => $name,
			'category'         => $category,
			'charge'           => number_format( $charge, 2, '.', '' ),
			'duration_minutes' => $duration_minutes,
			'active'           => $active,
			'requires_doctor'  => $requires_doctor,
		);

		// Only the admin "Add/Edit Service" modal's form posts a
		// 'has_portfolio_fields' marker (a hidden input, always '1') — the
		// doctor-facing Services tab has no Description/Clinics fields at
		// all, so it's absent there. Gating on this single marker (rather
		// than each field's own presence) means update() only overwrites
		// these columns when the submitting form is the richer admin one —
		// otherwise a doctor editing their own service would silently wipe
		// out description/clinic pricing an admin had already set on it,
		// and an admin clearing every clinic checkbox (a legitimate "no
		// clinics" edit, which posts no clinic_charges[] entries at all)
		// wouldn't otherwise be distinguishable from "field not submitted".
		if ( ! empty( $posted['has_portfolio_fields'] ) ) {
			// wp_kses_post() (not sanitize_textarea_field()) since the admin
			// modal's description field is now a rich-text editor — this
			// keeps safe formatting tags (bold/italic/lists/links/paragraphs)
			// and strips anything else (scripts, event handlers, etc.).
			$fields['description'] = isset( $posted['description'] ) ? wp_kses_post( wp_unslash( $posted['description'] ) ) : '';

			$clinic_charges = array();

			if ( isset( $posted['clinic_charges'] ) && is_array( $posted['clinic_charges'] ) ) {
				foreach ( wp_unslash( $posted['clinic_charges'] ) as $clinic_location_id => $price ) {
					$clinic_location_id = absint( $clinic_location_id );
					$price               = (float) $price;

					if ( $clinic_location_id > 0 && $price >= 0 && Clinic_Locations::find( $clinic_location_id ) ) {
						$clinic_charges[ $clinic_location_id ] = number_format( $price, 2, '.', '' );
					}
				}
			}

			$fields['clinic_charges'] = $clinic_charges;

			// Admin-only, like description/clinic_charges above — never
			// rendered anywhere public, only matched against in the hero
			// search popup's "Services" results (see Home_Page::render()/
			// doctor-ak-home.js) so an admin can make a service findable by
			// things a patient would actually type (a symptom, an old/
			// colloquial name for it) that the service's own name/category
			// don't cover.
			$fields['keywords'] = self::sanitize_keywords( isset( $posted['keywords'] ) ? wp_unslash( $posted['keywords'] ) : '' );
		}

		// Same "only forms that show it may change it" gate as above: the
		// admin service form and the doctor's own Services form post a
		// 'has_discount_fields' marker; the admin user form's quick service
		// rows don't, so saving those leaves an existing discount alone.
		if ( ! empty( $posted['has_discount_fields'] ) ) {
			$discount = self::sanitize_discount_from_request( $posted );

			if ( is_wp_error( $discount ) ) {
				return $discount;
			}

			$fields = array_merge( $fields, $discount );
		}

		return $fields;
	}

	/**
	 * Validates a service's discount fields — the same shape as a doctor's
	 * video-consultation discount (Video_Pricing): a whole percentage, and
	 * an optional end date/time after which full prices apply again.
	 *
	 * @param array $posted Raw request array.
	 * @return array|\WP_Error { discount_percent: int, discount_ends_at: string 'Y-m-d H:i:s' or '' }.
	 */
	public static function sanitize_discount_from_request( array $posted ) {
		$percent = isset( $posted['discount_percent'] ) && '' !== trim( (string) $posted['discount_percent'] ) ? wp_unslash( $posted['discount_percent'] ) : 0;

		if ( ! is_numeric( $percent ) || (float) $percent < 0 || (float) $percent > 100 || (float) $percent !== (float) (int) $percent ) {
			return new \WP_Error( 'doctor_ak_service_discount_invalid', __( 'Discount must be a whole number between 0 and 100%.', 'doctor-ak-portal' ), array( 'field' => 'discount_percent' ) );
		}

		$percent = (int) $percent;
		$ends_at = isset( $posted['discount_ends_at'] ) ? sanitize_text_field( wp_unslash( $posted['discount_ends_at'] ) ) : '';

		if ( '' !== $ends_at ) {
			$timestamp = strtotime( str_replace( 'T', ' ', $ends_at ) );

			if ( false === $timestamp ) {
				return new \WP_Error( 'doctor_ak_service_discount_ends_invalid', __( 'Please provide a valid discount end date/time.', 'doctor-ak-portal' ), array( 'field' => 'discount_ends_at' ) );
			}

			$ends_at = date( 'Y-m-d H:i:s', $timestamp ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- storing the entered local time as-is, like Video_Pricing.
		}

		return array(
			'discount_percent' => $percent,
			// An end date only means something alongside a discount.
			'discount_ends_at' => $percent > 0 ? $ends_at : '',
		);
	}

	/**
	 * A price after a percentage discount (0 stays 0 — an unpriced service).
	 *
	 * @param float $amount  Full price.
	 * @param int   $percent Discount, 0–100.
	 * @return float
	 */
	public static function discounted( $amount, $percent ) {
		$amount = (float) $amount;

		return $percent > 0 && $amount > 0 ? round( $amount * ( 100 - (int) $percent ) / 100, 2 ) : $amount;
	}

	/**
	 * Whether a service's stored discount applies right now: a percentage
	 * set, and no end date or one still in the future (site local time,
	 * same comparison Video_Pricing::effective_price_for_doctor() uses).
	 *
	 * @param int    $percent Discount percent.
	 * @param string $ends_at 'Y-m-d H:i:s', or '' / null for no end date.
	 * @return bool
	 */
	public static function is_discount_active( $percent, $ends_at ) {
		if ( (int) $percent <= 0 ) {
			return false;
		}

		return empty( $ends_at ) || '0000-00-00 00:00:00' === $ends_at || strtotime( $ends_at ) > current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared against a stored local-time string.
	}

	/**
	 * Sanitizes the admin-only "Search Keywords" field into a clean,
	 * comma-separated string.
	 *
	 * @param string $raw Raw comma-separated input.
	 * @return string
	 */
	private static function sanitize_keywords( $raw ) {
		$pieces = array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) );

		return implode( ', ', array_map( 'sanitize_text_field', $pieces ) );
	}

	/**
	 * Creates a new service row.
	 *
	 * @param int   $doctor_id Doctor's user ID.
	 * @param array $fields    Sanitized service fields.
	 * @param int   $image_id  Attachment ID for the public portfolio's image, or 0 for none.
	 * @return int|false New service ID, or false on failure.
	 */
	public static function create( $doctor_id, array $fields, $image_id = 0 ) {
		global $wpdb;

		$now = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'doctor_id'        => (int) $doctor_id,
				'type'             => $fields['type'],
				'name'             => $fields['name'],
				'category'         => $fields['category'],
				'charge'           => $fields['charge'],
				'duration_minutes' => $fields['duration_minutes'],
				'active'           => $fields['active'] ? 1 : 0,
				'requires_doctor'  => $fields['requires_doctor'] ? 1 : 0,
				'keywords'         => isset( $fields['keywords'] ) ? $fields['keywords'] : '',
				'description'      => isset( $fields['description'] ) ? $fields['description'] : '',
				'image_id'         => (int) $image_id,
				'clinic_charges'   => wp_json_encode( isset( $fields['clinic_charges'] ) ? $fields['clinic_charges'] : array() ),
				'discount_percent' => isset( $fields['discount_percent'] ) ? (int) $fields['discount_percent'] : 0,
				'discount_ends_at' => ! empty( $fields['discount_ends_at'] ) ? $fields['discount_ends_at'] : null,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( $inserted && isset( $fields['doctor_share_percent'] ) ) {
			// Set separately: $wpdb->insert() can't write a NULL through a
			// format string, and NULL (the column default) means "use the
			// doctor's default share".
			$wpdb->update( self::table_name(), array( 'doctor_share_percent' => $fields['doctor_share_percent'] ), array( 'id' => (int) $wpdb->insert_id ), array( '%s' ), array( '%d' ) );
		}

		if ( $inserted && ! empty( $fields['clinic_shares'] ) ) {
			$wpdb->update( self::table_name(), array( 'clinic_shares' => wp_json_encode( $fields['clinic_shares'] ) ), array( 'id' => (int) $wpdb->insert_id ), array( '%s' ), array( '%d' ) );
		}

		if ( ! $inserted ) {
			return false;
		}

		$service_id = (int) $wpdb->insert_id;

		/**
		 * Fires after a new service is created — Notifications listens here
		 * to email everyone in the directory about it (see
		 * Notifications::notify_new_service()).
		 *
		 * @param int   $service_id Newly created service's ID.
		 * @param int   $doctor_id  Doctor the service belongs to.
		 * @param array $fields     Sanitized service fields (see fields()).
		 */
		do_action( 'doctor_ak_service_created', $service_id, $doctor_id, $fields );

		// Its public SEO page (one per service name) — refreshed at the end of the request.
		Service_Pages::queue_all();
		// Saved without a price? Admins are told (it's hidden until priced).
		Unpriced_Services::queue();

		return $service_id;
	}

	/**
	 * Updates an existing service row.
	 *
	 * @param int      $service_id Service ID.
	 * @param array    $fields     Sanitized service fields. 'description'/'clinic_charges'/'keywords' only get written when present (see sanitize_fields_from_request()'s docblock) — a doctor's own save, which never posts any of them, leaves whatever an admin already set on them untouched.
	 * @param int|null $doctor_id  If given, the update only applies when the service belongs to this doctor; pass null to skip the check (admin context).
	 * @param int|null $image_id   Attachment ID for the public portfolio's image, or null to leave the existing one untouched (a doctor's own save never posts this field either).
	 * @return bool
	 */
	public static function update( $service_id, array $fields, $doctor_id = null, $image_id = null ) {
		global $wpdb;

		$where       = array( 'id' => (int) $service_id );
		$where_types = array( '%d' );

		if ( null !== $doctor_id ) {
			$where['doctor_id'] = (int) $doctor_id;
			$where_types[]      = '%d';
		}

		$data  = array(
			'type'             => $fields['type'],
			'name'             => $fields['name'],
			'category'         => $fields['category'],
			'charge'           => $fields['charge'],
			'duration_minutes' => $fields['duration_minutes'],
			'active'           => $fields['active'] ? 1 : 0,
			'requires_doctor'  => $fields['requires_doctor'] ? 1 : 0,
			'updated_at'       => current_time( 'mysql' ),
		);
		$types = array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' );

		if ( array_key_exists( 'description', $fields ) ) {
			$data['description'] = $fields['description'];
			$types[]              = '%s';
		}

		if ( array_key_exists( 'keywords', $fields ) ) {
			$data['keywords'] = $fields['keywords'];
			$types[]           = '%s';
		}

		if ( array_key_exists( 'clinic_charges', $fields ) ) {
			$data['clinic_charges'] = wp_json_encode( $fields['clinic_charges'] );
			$types[]                = '%s';
		}

		if ( null !== $image_id ) {
			$data['image_id'] = (int) $image_id;
			$types[]           = '%d';
		}

		// Only the Add/Edit Doctor form's Services step sets this.
		if ( array_key_exists( 'clinic_shares', $fields ) ) {
			$data['clinic_shares'] = wp_json_encode( (array) $fields['clinic_shares'] );
			$types[]               = '%s';
		}

		if ( array_key_exists( 'discount_percent', $fields ) ) {
			$data['discount_percent'] = (int) $fields['discount_percent'];
			$types[]                   = '%d';
			$data['discount_ends_at'] = ! empty( $fields['discount_ends_at'] ) ? $fields['discount_ends_at'] : null;
			$types[]                   = '%s';
		}

		$updated = $wpdb->update( self::table_name(), $data, $where, $types, $where_types );

		// Only the Add/Edit Doctor form's Services step sets this; a null
		// value clears it back to "use the doctor's default share".
		if ( false !== $updated && array_key_exists( 'doctor_share_percent', $fields ) ) {
			if ( null === $fields['doctor_share_percent'] ) {
				$updated = null !== $doctor_id
					? $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET doctor_share_percent = NULL WHERE id = %d AND doctor_id = %d', (int) $service_id, (int) $doctor_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
					: $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET doctor_share_percent = NULL WHERE id = %d', (int) $service_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
			} else {
				$updated = $wpdb->update( self::table_name(), array( 'doctor_share_percent' => $fields['doctor_share_percent'] ), $where, array( '%s' ), $where_types );
			}
		}

		// Name, price, status or discount may have changed — refresh the SEO pages.
		Service_Pages::queue_all();
		// Price removed (or still missing)? Admins are told (it's hidden until priced).
		Unpriced_Services::queue();

		return false !== $updated;
	}

	/**
	 * Deletes a service row.
	 *
	 * @param int      $service_id Service ID.
	 * @param int|null $doctor_id  If given, only deletes when the service belongs to this doctor; pass null to skip the check (admin context).
	 * @return bool
	 */
	public static function delete( $service_id, $doctor_id = null ) {
		global $wpdb;

		$where       = array( 'id' => (int) $service_id );
		$where_types = array( '%d' );

		if ( null !== $doctor_id ) {
			$where['doctor_id'] = (int) $doctor_id;
			$where_types[]      = '%d';
		}

		// A service with no rows left loses its SEO page — refresh them.
		Service_Pages::queue_all();

		return false !== $wpdb->delete( self::table_name(), $where, $where_types );
	}

	/**
	 * Finds a single service by ID.
	 *
	 * @param int $service_id Service ID.
	 * @return array|null Decoded service row, or null if not found.
	 */
	public static function find( $service_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE id = %d', (int) $service_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
			ARRAY_A
		);

		return $row ? self::decode_row( $row ) : null;
	}

	/**
	 * Gets every service belonging to one doctor, optionally filtered by type.
	 *
	 * @param int         $doctor_id Doctor's user ID.
	 * @param string|null $type      'clinic', 'video', or null for both.
	 * @return array List of decoded service rows.
	 */
	public static function get_for_doctor( $doctor_id, $type = null ) {
		global $wpdb;

		if ( null !== $type ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE doctor_id = %d AND type = %s ORDER BY id ASC', (int) $doctor_id, $type ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE doctor_id = %d ORDER BY id ASC', (int) $doctor_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
				ARRAY_A
			);
		}

		return array_map( array( __CLASS__, 'decode_row' ), $rows );
	}

	/**
	 * Gets a doctor's active services for a given type, for the booking
	 * form's service picker.
	 *
	 * @param int    $doctor_id Doctor's user ID.
	 * @param string $type      'clinic' or 'video'.
	 * @return array
	 */
	public static function active_for_doctor( $doctor_id, $type ) {
		return array_values(
			array_filter(
				self::get_for_doctor( $doctor_id, $type ),
				function ( $service ) {
					// Unpriced services stay hidden until a price is set (is_priced()).
					return ! empty( $service['active'] ) && self::is_priced( $service );
				}
			)
		);
	}

	/**
	 * Whether a service has a real price everywhere it's offered: its flat
	 * fee, or — when it has per-clinic prices — every one of those. A 0 is
	 * how "no price set" is stored, and the public pages used to show it as
	 * "Free", so an unpriced service is kept off every patient-facing list
	 * and can't be booked until a price is set (it goes live again by
	 * itself then). Admins are emailed about them, see Unpriced_Services.
	 *
	 * @param array $service Decoded service row.
	 * @return bool
	 */
	public static function is_priced( array $service ) {
		$base_clinic_charges = isset( $service['base_clinic_charges'] ) ? (array) $service['base_clinic_charges'] : array();

		if ( ! empty( $base_clinic_charges ) ) {
			return min( array_map( 'floatval', $base_clinic_charges ) ) > 0;
		}

		$charge = isset( $service['base_charge'] ) ? $service['base_charge'] : ( isset( $service['charge'] ) ? $service['charge'] : 0 );

		return (float) $charge > 0;
	}

	/**
	 * Where an unpriced service is missing its price, for the admin email:
	 * the clinics with no price, or '' when it's the flat fee that's missing.
	 *
	 * @param array $service Decoded service row.
	 * @return string[] Clinic names.
	 */
	public static function unpriced_clinic_names( array $service ) {
		$names = array();

		foreach ( (array) ( isset( $service['base_clinic_charges'] ) ? $service['base_clinic_charges'] : array() ) as $clinic_location_id => $price ) {
			if ( (float) $price > 0 ) {
				continue;
			}

			$location = Clinic_Locations::find( (int) $clinic_location_id );
			$names[]  = $location ? $location['name'] : sprintf( /* translators: %d: clinic ID. */ __( 'Clinic #%d', 'doctor-ak-portal' ), (int) $clinic_location_id );
		}

		return $names;
	}

	/**
	 * Every active clinic-type service row of every doctor (priced or not),
	 * for the unpriced-services check.
	 *
	 * @return array Decoded rows.
	 */
	public static function all_active_clinic_services() {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table_name() . ' WHERE active = 1 AND type = %s ORDER BY doctor_id ASC, name ASC', self::TYPE_CLINIC ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.

		return array_map( array( __CLASS__, 'decode_row' ), (array) $rows );
	}

	/**
	 * Total number of services across every doctor.
	 *
	 * @return int
	 */
	public static function total_count() {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
	}

	/**
	 * Number of services (across every doctor, active or not) currently
	 * tagged with each category — used by the admin "Categories" screen to
	 * show usage and warn before deleting one that's still in use.
	 *
	 * @return array Category slug => count, only for slugs with at least one service.
	 */
	public static function count_by_category() {
		global $wpdb;

		$rows = $wpdb->get_results( 'SELECT category, COUNT(*) AS total FROM ' . self::table_name() . " WHERE category != '' GROUP BY category", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.

		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ $row['category'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Gets every service across every doctor, for the admin "Services"
	 * table, joined with the doctor's display name/email.
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int $number    Max rows to return. Default 200.
	 *     @type int $doctor_id Only this doctor's services, when > 0. Default 0 (every doctor).
	 * }
	 * @return array List of decoded service rows, each with an added 'doctor' sub-array (id/name/email).
	 */
	public static function all_flat_for_admin( array $args = array() ) {
		global $wpdb;

		$number    = isset( $args['number'] ) ? (int) $args['number'] : 200;
		$doctor_id = isset( $args['doctor_id'] ) ? (int) $args['doctor_id'] : 0;

		$where  = $doctor_id > 0 ? 'WHERE s.doctor_id = %d' : '';
		$params = $doctor_id > 0 ? array( $doctor_id, $number ) : array( $number );

		$sql = $wpdb->prepare(
			"SELECT s.*, u.display_name AS doctor_display_name, u.user_email AS doctor_email
			FROM " . self::table_name() . " s
			INNER JOIN {$wpdb->users} u ON u.ID = s.doctor_id
			$where
			ORDER BY s.id DESC
			LIMIT %d",
			$params
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names, not user input.

		$rows = $wpdb->get_results( $sql, ARRAY_A );

		return array_map(
			function ( $row ) {
				$service = self::decode_row( $row );

				$doctor    = get_userdata( $service['doctor_id'] );
				$full_name = $doctor ? trim( $doctor->first_name . ' ' . $doctor->last_name ) : '';

				$service['doctor'] = array(
					'id'    => $service['doctor_id'],
					'name'  => '' !== $full_name ? $full_name : $row['doctor_display_name'],
					'email' => $row['doctor_email'],
				);

				return $service;
			},
			$rows
		);
	}

	/**
	 * Every active service, across every non-deactivated doctor, for the
	 * public [services_directory] grid — this plugin's "service portfolio"
	 * is simply every Services row an admin has enriched with a
	 * description/image/clinics (see Service_Handler's admin save path),
	 * not a separate table.
	 *
	 * @return array List of decoded service rows, alphabetical by name.
	 */
	public static function active_for_public_directory() {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.* FROM " . self::table_name() . " s
				INNER JOIN {$wpdb->users} u ON u.ID = s.doctor_id
				LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = 'doctor_ak_account_disabled'
				LEFT JOIN {$wpdb->usermeta} rs ON rs.user_id = u.ID AND rs.meta_key = 'doctor_ak_registration_status'
				WHERE s.type = %s AND s.active = 1 AND ( m.meta_value IS NULL OR m.meta_value != 'yes' ) AND ( rs.meta_value IS NULL OR rs.meta_value IN ( '', 'approved' ) )
				ORDER BY s.name ASC",
				self::TYPE_CLINIC
			), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/column names, not user input; the one variable (TYPE_CLINIC) is bound via %s.
			ARRAY_A
		);

		// Unpriced services stay hidden until a price is set (is_priced()).
		return array_values( array_filter( array_map( array( __CLASS__, 'decode_row' ), $rows ), array( __CLASS__, 'is_priced' ) ) );
	}

	/**
	 * Every active Services row sharing the given name (case-insensitive,
	 * trimmed), across every non-deactivated doctor. A service added for
	 * several doctors at once (see Service_Handler::handle_admin_save_service()'s
	 * bulk-create) is really ONE portfolio entry with several doctor-owned
	 * rows, not several unrelated services — this is how the public
	 * [service_profile_view] page finds all of them to show a "price per
	 * doctor" breakdown with a Book-with-this-doctor link each.
	 *
	 * @param string $name Service name to match.
	 * @return array List of decoded rows, cheapest first.
	 */
	public static function active_rows_by_name( $name ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.* FROM " . self::table_name() . " s
				INNER JOIN {$wpdb->users} u ON u.ID = s.doctor_id
				LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = 'doctor_ak_account_disabled'
				LEFT JOIN {$wpdb->usermeta} rs ON rs.user_id = u.ID AND rs.meta_key = 'doctor_ak_registration_status'
				WHERE s.type = %s AND s.active = 1 AND LOWER(TRIM(s.name)) = LOWER(TRIM(%s)) AND ( m.meta_value IS NULL OR m.meta_value != 'yes' ) AND ( rs.meta_value IS NULL OR rs.meta_value IN ( '', 'approved' ) )
				ORDER BY s.charge ASC",
				self::TYPE_CLINIC,
				$name
			), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/column names, not user input; both variables are bound via %s.
			ARRAY_A
		);

		// Unpriced services stay hidden until a price is set (is_priced()).
		return array_values( array_filter( array_map( array( __CLASS__, 'decode_row' ), $rows ), array( __CLASS__, 'is_priced' ) ) );
	}

	/**
	 * active_for_public_directory()'s rows, grouped by name (case-
	 * insensitive, trimmed) — one card per unique service name for the
	 * public [services_directory] grid, since a service added for several
	 * doctors (see active_rows_by_name()'s docblock) is one portfolio entry,
	 * not one per doctor. Each group's description/image come from whichever
	 * row has them (bulk-create copies both onto every doctor's row
	 * identically, so this only matters if they've since diverged); its
	 * price is the cheapest doctor's, "From "-prefixed when they vary.
	 *
	 * @return array List of { id (a representative row's, for the detail-page link), name, description, image_url, category, category_label, requires_doctor, keywords, price_label }, alphabetical by name.
	 */
	public static function grouped_active_for_public_directory() {
		$groups = array();

		foreach ( self::active_for_public_directory() as $row ) {
			$key = mb_strtolower( trim( $row['name'] ) );

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'id'             => $row['id'],
					'name'           => $row['name'],
					'description'    => $row['description'],
					'image_url'      => $row['image_url'],
					// Bulk-create copies the category identically onto every
					// doctor's row for the same service, so the first row
					// seen is as good as any — same assumption description/
					// image_url already make above.
					'category'       => $row['category'],
					'category_label' => $row['category_label'],
					// Same "first row seen" assumption as category/description
					// above — bulk-create copies it identically onto every row.
					'requires_doctor' => $row['requires_doctor'],
					// Unlike category/description above, keywords are admin-
					// editable per row and may genuinely diverge across
					// doctors offering the "same" service — unioned (not
					// first-wins) below so this group is findable by any
					// keyword set on ANY of its rows. Keyed by lowercase to
					// de-duplicate case-insensitively, value keeps whichever
					// casing was seen first.
					'keywords_set'   => array(),
					'prices'         => array(),
					// Largest discount currently active on any doctor's row
					// of this service, for the "% OFF" tag (0 = none).
					'discount_percent' => 0,
					// A nurse can do it at home (any row; dropped below if
					// it's booked with a doctor) — the "Home service" chip.
					'home_service'   => false,
				);
			}

			if ( ! empty( $row['home_service'] ) ) {
				$groups[ $key ]['home_service'] = true;
			}

			if ( $row['discount_active'] ) {
				$groups[ $key ]['discount_percent'] = max( $groups[ $key ]['discount_percent'], $row['discount_percent'] );
			}

			// Booked with a doctor if any doctor's row says so (rows can disagree in older data).
			if ( ! empty( $row['requires_doctor'] ) ) {
				$groups[ $key ]['requires_doctor'] = true;
			}

			if ( '' === $groups[ $key ]['description'] && '' !== $row['description'] ) {
				$groups[ $key ]['description'] = $row['description'];
			}

			if ( '' === $groups[ $key ]['image_url'] && '' !== $row['image_url'] ) {
				$groups[ $key ]['image_url'] = $row['image_url'];
			}

			foreach ( explode( ',', $row['keywords'] ) as $dak_keyword ) {
				$dak_keyword = trim( $dak_keyword );

				if ( '' === $dak_keyword ) {
					continue;
				}

				$dak_keyword_key = mb_strtolower( $dak_keyword );

				if ( ! isset( $groups[ $key ]['keywords_set'][ $dak_keyword_key ] ) ) {
					$groups[ $key ]['keywords_set'][ $dak_keyword_key ] = $dak_keyword;
				}
			}

			$groups[ $key ]['prices'][] = $row['effective_price'];

			// Accurate public figures for the directory (the legacy
			// price_label/doctor_count above are kept as they were for the
			// home page): every bookable offering's own price — each clinic
			// override, or the flat charge — and the distinct doctors.
			foreach ( self::offering_prices( $row ) as $dak_offering_price ) {
				$groups[ $key ]['offering_prices'][] = $dak_offering_price;
			}

			$groups[ $key ]['doctor_ids'][ $row['doctor_id'] ] = true;
		}

		return array_values(
			array_map(
				function ( $group ) {
					$prices = $group['prices'];
					unset( $group['prices'] );

					$group['price_label'] = self::price_range_label( $prices );

					// One price was collected per doctor offering this service,
					// so the count of them is the number of doctors it can be
					// booked with.
					$group['doctor_count'] = count( $prices );

					$group['keywords'] = implode( ', ', $group['keywords_set'] );
					unset( $group['keywords_set'] );

					// Distinct doctors (a doctor with two rows of the same
					// service is still one provider) and the price summary
					// across every offering — never "Free" for an unpriced 0.
					$group['provider_count'] = count( isset( $group['doctor_ids'] ) ? $group['doctor_ids'] : array() );
					$group['public_price']   = self::public_price( isset( $group['offering_prices'] ) ? $group['offering_prices'] : array() );
					unset( $group['doctor_ids'], $group['offering_prices'] );

					return $group;
				},
				$groups
			)
		);
	}

	/**
	 * grouped_active_for_public_directory()'s rows bucketed by
	 * Service_Categories, one entry per category that actually has at least
	 * one active service in it (an empty category never gets its own column)
	 * — feeds the site header's Services mega-menu (see
	 * Site_Header::prepare_data()), one column per bucket. A service with no
	 * category set (or, in principle, a legacy value predating
	 * Service_Categories that no longer validates) falls into
	 * Service_Categories::fallback_slug() ("Miscellaneous/Other Services")
	 * rather than being dropped.
	 *
	 * @return array List of { slug, label, services: [grouped_active_for_public_directory() rows] }, in Service_Categories::get_all() order.
	 */
	public static function grouped_by_category_for_public_directory() {
		$fallback_slug = Service_Categories::fallback_slug();
		$buckets       = array();

		foreach ( Service_Categories::get_all() as $slug => $label ) {
			$buckets[ $slug ] = array(
				'slug'     => $slug,
				'label'    => $label,
				'services' => array(),
			);
		}

		foreach ( self::grouped_active_for_public_directory() as $service ) {
			$slug = isset( $buckets[ $service['category'] ] ) ? $service['category'] : $fallback_slug;

			$buckets[ $slug ]['services'][] = $service;
		}

		return array_values(
			array_filter(
				$buckets,
				function ( $bucket ) {
					return ! empty( $bucket['services'] );
				}
			)
		);
	}

	/**
	 * Formats a list of prices as a single label — the lowest one, "From "-
	 * prefixed when they vary. Shared by grouped_active_for_public_directory()
	 * and Service_Profile_View for the "price across doctors" headline.
	 *
	 * @param float[] $prices Prices to summarize (may be empty).
	 * @return string
	 */
	public static function price_range_label( array $prices ) {
		if ( empty( $prices ) ) {
			return __( 'Free', 'doctor-ak-portal' );
		}

		$min   = min( $prices );
		$label = $min > 0 ? 'PKR ' . number_format_i18n( $min ) : __( 'Free', 'doctor-ak-portal' );

		if ( count( array_unique( $prices ) ) > 1 ) {
			$label = sprintf( /* translators: %s: lowest price. */ __( 'From %s', 'doctor-ak-portal' ), $label );
		}

		return $label;
	}

	/**
	 * Every bookable price one service row actually offers: each clinic's
	 * own override when the row is scoped to specific clinics (a 0 there is
	 * an unset price, kept so the summary knows one is missing), otherwise
	 * its flat charge.
	 *
	 * @param array $row Decoded service row.
	 * @return float[]
	 */
	public static function offering_prices( array $row ) {
		if ( ! empty( $row['clinic_charges'] ) ) {
			return array_values( array_map( 'floatval', $row['clinic_charges'] ) );
		}

		return array( (float) $row['charge'] );
	}

	/**
	 * A public price for one or more offerings, for the directory cards:
	 * "PKR 50,000" for one known price, "From PKR …" for the lowest of
	 * several (or when some offerings have no price set), and the
	 * $unset_label ("View pricing") when no amount is set at all. Never
	 * "Free": a 0 charge is how an unpriced service is stored (see
	 * price_summary()) and the pricing model has no explicit free option.
	 *
	 * @param float[] $prices      Offering prices (0 = not set).
	 * @param string  $unset_label Label when no price is known; defaults to "View pricing".
	 * @return array { state 'paid'|'range'|'unset', label, amount (lowest known price, 0 when unset) }
	 */
	public static function public_price( array $prices, $unset_label = null ) {
		$summary = self::price_summary( $prices );
		$priced  = array_filter(
			array_map( 'floatval', $prices ),
			function ( $price ) {
				return $price > 0;
			}
		);

		if ( 'paid' === $summary['state'] || 'range' === $summary['state'] ) {
			return array(
				'state'  => $summary['state'],
				'label'  => $summary['label'],
				'amount' => (float) min( $priced ),
			);
		}

		return array(
			'state'  => 'unset',
			'label'  => null !== $unset_label ? $unset_label : __( 'View pricing', 'doctor-ak-portal' ),
			'amount' => 0.0,
		);
	}

	/**
	 * A short plain-text excerpt of an admin-written (rich text)
	 * description for a directory card — the wording is unchanged; only
	 * markup is removed. Block ends and list items become sentence breaks
	 * so words never run together ("pain.Treatment" → "pain. Treatment"),
	 * a leading repeat of the service's own name ("Colonoscopy: …") is
	 * dropped, and the text is cut at a word boundary.
	 *
	 * @param string $html      Stored description (may contain HTML).
	 * @param string $title     The service name, to drop when the text starts by repeating it.
	 * @param int    $max_chars Rough maximum length.
	 * @return string
	 */
	public static function plain_excerpt( $html, $title = '', $max_chars = 170 ) {
		$text = (string) $html;

		if ( '' === trim( $text ) ) {
			return '';
		}

		// Ends of blocks, list items and line breaks separate sentences:
		// marked here, then turned into a space after text that already
		// ends a sentence, or a " · " between list-style fragments
		// ("30 minutes · Sedation is available") — no words are added.
		$text = preg_replace( '#<\s*br\s*/?\s*>#i', "\x1f", $text );
		$text = preg_replace( '#</\s*(p|div|li|h[1-6]|tr|td|blockquote)\s*>#i', "\x1f", $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		$text = preg_replace( '/[ \t\r\n]+/u', ' ', $text );
		$text = trim( preg_replace( '/ ?\x1f[ \x1f]*/u', "\x1f", $text ), " \x1f" );

		// A first block that is only the title again (a pasted "Hepatitis C
		// (HCV)" heading above the body) — dropped whole, never part of a
		// sentence, and only on an exact match (case/punctuation aside).
		$first_break = mb_strpos( $text, "\x1f" );

		if ( '' !== trim( (string) $title ) && false !== $first_break && self::excerpt_key( mb_substr( $text, 0, $first_break ) ) === self::excerpt_key( $title ) ) {
			$text = mb_substr( $text, $first_break + 1 );
		}

		$text = preg_replace( '/([.!?:;])\x1f/u', '$1 ', $text );
		$text = trim( str_replace( "\x1f", ' · ', $text ) );

		// A missing space after a sentence ("pain.Treatment") — only
		// lowercase-then-uppercase, so "e.g." / "2.5" / "ERCP.EUS"-style
		// abbreviations are left alone.
		$text = preg_replace( '/(?<=\p{Ll})([.!?;:])(?=\p{Lu})/u', '$1 ', $text );

		$title = trim( (string) $title );

		if ( '' !== $title && 0 === mb_stripos( $text, $title ) ) {
			$rest = ltrim( mb_substr( $text, mb_strlen( $title ) ) );

			// Only when the name is followed by a separator ("Colonoscopy: A
			// test…"); "Colonoscopy is a test…" reads fine as it is.
			if ( preg_match( '/^[:\-–—|]\s*(.+)$/u', $rest, $matches ) ) {
				$text = $matches[1];
			}
		}

		if ( mb_strlen( $text ) <= $max_chars ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, $max_chars );
		$space = mb_strrpos( $cut, ' ' );

		if ( false !== $space && $space > $max_chars * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}

		return rtrim( $cut, " ,;:.-–—" ) . '…';
	}

	/**
	 * Comparison key for plain_excerpt()'s repeated-title check: lowercase
	 * letters and digits only.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function excerpt_key( $text ) {
		return preg_replace( '/[^\p{L}\p{N}]+/u', '', mb_strtolower( (string) $text ) );
	}

	/**
	 * Formats a single, known charge — "PKR X", or "Fee not set" for an
	 * unpriced (0.00) one. For ONE specific price (a service at one
	 * specific clinic, a doctor's one video price) — never "Free" for an
	 * unpriced value, matching price_summary()'s rule but phrased for a
	 * single item rather than a "from" range across several.
	 *
	 * @param float $charge One charge.
	 * @return string
	 */
	public static function single_price_label( $charge ) {
		$charge = (float) $charge;

		return $charge > 0 ? 'PKR ' . number_format_i18n( $charge ) : __( 'Fee not set', 'doctor-ak-portal' );
	}

	/**
	 * A tri-state price summary for one or more charges — used by
	 * Doctor_Profile_View instead of price_range_label()'s "empty/0 ⇒ Free"
	 * rule, which conflates "nothing configured" with "genuinely free."
	 * There is no "unset" sentinel at the DB layer (`charge` defaults to
	 * 0.00), so a 0 value here is always treated as not-yet-priced, never as
	 * free — a real free service isn't something this codebase currently has
	 * any evidence of, and inventing a "free" state the data can't actually
	 * distinguish would just move the lie rather than fix it.
	 *
	 * @param float[] $charges Charges to summarize (may be empty, may contain 0s).
	 * @return array { @type string state 'none'|'unset'|'paid'|'range', @type string label Ready-to-display text, '' for 'none'. }
	 */
	public static function price_summary( array $charges ) {
		if ( empty( $charges ) ) {
			return array(
				'state' => 'none',
				'label' => '',
			);
		}

		$priced = array_values( array_filter( $charges, function ( $charge ) {
			return $charge > 0;
		} ) );

		if ( empty( $priced ) ) {
			return array(
				'state' => 'unset',
				'label' => __( 'Select a service to view the fee.', 'doctor-ak-portal' ),
			);
		}

		$min   = min( $priced );
		$label = 'PKR ' . number_format_i18n( $min );

		// A 0 mixed in with real prices (an unpriced service alongside priced
		// ones) still forces "range" wording — that 0 is excluded from the
		// min() above, never silently used as "the" price.
		if ( count( array_unique( $priced ) ) > 1 || count( $priced ) < count( $charges ) ) {
			return array(
				'state' => 'range',
				'label' => sprintf( /* translators: %s: lowest configured price. */ __( 'From %s', 'doctor-ak-portal' ), $label ),
			);
		}

		return array(
			'state' => 'paid',
			'label' => $label,
		);
	}

	/**
	 * Groups a doctor's own active clinic-type services by normalized name,
	 * returning only names with more than one row — surfaces likely
	 * duplicate/conflicting service records (e.g. "Colonoscopy" entered
	 * twice, or the same procedure with inconsistent capitalization and a
	 * different fee) for a human to review. Never merges, hides, or
	 * re-prices anything itself — this is read-only reporting.
	 *
	 * @param int $doctor_id Doctor's user ID.
	 * @return array List of { name, rows: [ { id, name, charge, category_label } ] }, one entry per colliding name.
	 */
	public static function duplicate_groups_for_doctor( $doctor_id ) {
		// Every active row, priced or not (active_for_doctor() hides the
		// unpriced ones) — a duplicate is a duplicate either way.
		$services = array_values(
			array_filter(
				self::get_for_doctor( $doctor_id, 'clinic' ),
				function ( $service ) {
					return ! empty( $service['active'] );
				}
			)
		);
		$groups   = array();

		foreach ( $services as $service ) {
			$key = mb_strtolower( trim( $service['name'] ) );

			if ( '' === $key ) {
				continue;
			}

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array();
			}

			$groups[ $key ][] = array(
				'id'             => $service['id'],
				'name'           => $service['name'],
				'charge'         => $service['charge'],
				'category_label' => $service['category_label'],
			);
		}

		$duplicates = array();

		foreach ( $groups as $rows ) {
			if ( count( $rows ) > 1 ) {
				$duplicates[] = array(
					'name' => $rows[0]['name'],
					'rows' => $rows,
				);
			}
		}

		return $duplicates;
	}

	/**
	 * Whether a service is booked with a doctor: true when any of its rows
	 * (one per doctor offering it) says so. Older data can disagree across
	 * rows (an admin edit used to change only the row it opened).
	 *
	 * @param array $rows Decoded rows of one service.
	 * @return bool
	 */
	public static function rows_require_doctor( array $rows ) {
		foreach ( $rows as $row ) {
			if ( ! empty( $row['requires_doctor'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a service (all its same-name rows) can be done at the
	 * patient's home, and what a home visit adds. Used by the public page
	 * and the request form alike, so both always agree.
	 *
	 * @param array $rows Decoded rows sharing one service name.
	 * @return array { home_service: bool, home_charge: float|null }
	 */
	public static function rows_home_service( array $rows ) {
		$home   = false;
		$charge = null;

		if ( ! self::rows_require_doctor( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( empty( $row['home_service'] ) ) {
					continue;
				}

				$home = true;

				if ( null !== $row['home_charge'] && ( null === $charge || $row['home_charge'] > $charge ) ) {
					$charge = (float) $row['home_charge'];
				}
			}
		}

		return array(
			'home_service' => $home,
			'home_charge'  => $charge,
		);
	}

	/**
	 * The admin form's "Available at home" fields. Only a Nursing service
	 * that's requested (no doctor or time slot) can be done at home; any
	 * other service is saved as not available at home.
	 *
	 * @param array  $posted          Raw request array.
	 * @param string $category        The service's (sanitized) category slug.
	 * @param bool   $requires_doctor Whether the service is booked with a doctor.
	 * @return array|\WP_Error { home_service: bool, home_charge: string 'N.NN' or null for no extra charge }.
	 */
	public static function sanitize_home_from_request( array $posted, $category, $requires_doctor ) {
		if ( self::HOME_CATEGORY !== $category || $requires_doctor || empty( $posted['home_service'] ) ) {
			return array( 'home_service' => false, 'home_charge' => null );
		}

		$raw = isset( $posted['home_charge'] ) ? trim( (string) wp_unslash( $posted['home_charge'] ) ) : '';

		if ( '' === $raw ) {
			return array( 'home_service' => true, 'home_charge' => null );
		}

		if ( ! is_numeric( $raw ) || (float) $raw < 0 ) {
			return new \WP_Error( 'doctor_ak_service_home_charge_invalid', __( 'Please enter a valid home visit charge, or leave it empty.', 'doctor-ak-portal' ), array( 'field' => 'home_charge' ) );
		}

		return array(
			'home_service' => true,
			'home_charge'  => (float) $raw > 0 ? number_format( (float) $raw, 2, '.', '' ) : null,
		);
	}

	/**
	 * "Available at home" describes the service, not one doctor's copy (like
	 * requires_doctor): applies it to every row with this name.
	 *
	 * @param string      $name         Service name.
	 * @param bool        $home_service Whether a nurse can do it at home.
	 * @param string|null $home_charge  Extra charge for a home visit, or null for none.
	 * @return void
	 */
	public static function set_home_service_for_name( $name, $home_service, $home_charge ) {
		global $wpdb;

		if ( $home_service && null !== $home_charge ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET home_service = 1, home_charge = %s WHERE LOWER(TRIM(name)) = LOWER(TRIM(%s))', $home_charge, (string) $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
			return;
		}

		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table_name() . ' SET home_service = %d, home_charge = NULL WHERE LOWER(TRIM(name)) = LOWER(TRIM(%s))', $home_service ? 1 : 0, (string) $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
	}

	/**
	 * Sets "Requires a doctor" on every row of a service (same name, case-
	 * insensitive, trimmed). It describes the service itself — booked with a
	 * doctor, or requested — so every doctor's copy must agree; otherwise
	 * the public page could pick a copy that says "no doctor" and hide them.
	 *
	 * @param string $name            Service name.
	 * @param bool   $requires_doctor New value.
	 * @return void
	 */
	public static function set_requires_doctor_for_name( $name, $requires_doctor ) {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE ' . self::table_name() . ' SET requires_doctor = %d WHERE LOWER(TRIM(name)) = LOWER(TRIM(%s))', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, not user input.
				$requires_doctor ? 1 : 0,
				(string) $name
			)
		);
	}

	/**
	 * A single active service for the public [service_profile_view] page —
	 * null if it doesn't exist, isn't active, or its doctor is deactivated
	 * (matches active_for_public_directory()'s visibility rule).
	 *
	 * @param int $service_id Service ID.
	 * @return array|null
	 */
	public static function find_for_public_profile( $service_id ) {
		$service = self::find( $service_id );

		// Unpriced services stay hidden until a price is set (is_priced()).
		if ( ! $service || ! $service['active'] || ! self::is_priced( $service ) ) {
			return null;
		}

		$doctor = get_userdata( $service['doctor_id'] );

		if ( ! $doctor || ! Appointments::is_public_doctor( $doctor->ID ) ) {
			return null;
		}

		return $service;
	}

	/**
	 * Decodes the stored clinic_shares JSON.
	 *
	 * @param string|null $raw Stored JSON.
	 * @return array clinic_location_id (int) => percent (float, 0-100).
	 */
	private static function decode_clinic_shares( $raw ) {
		$decoded = json_decode( (string) $raw, true );
		$shares  = array();

		foreach ( (array) $decoded as $clinic_location_id => $percent ) {
			if ( (int) $clinic_location_id > 0 && is_numeric( $percent ) ) {
				$shares[ (int) $clinic_location_id ] = max( 0.0, min( 100.0, (float) $percent ) );
			}
		}

		return $shares;
	}

	/**
	 * Decodes a raw DB row into the shape the rest of the codebase works
	 * with: casts IDs/numbers, adds a human-readable category label, and
	 * (for the public service portfolio — see active_for_public_directory())
	 * resolves the image URL, a formatted price, and the associated
	 * Clinic_Locations rows.
	 *
	 * @param array $row Raw associative row from $wpdb.
	 * @return array
	 */
	private static function decode_row( array $row ) {
		$categories = Service_Categories::get_all();
		$category   = (string) $row['category'];

		// Discount: while active, 'charge' / 'clinic_charges' (and everything
		// derived from them below) are what patients actually pay now — so
		// booking totals (Appointments::create()), the booking page, profiles
		// and directories all apply it without each re-implementing it. The
		// stored, undiscounted prices stay available as 'base_charge' /
		// 'base_clinic_charges' — edit forms must use those, never 'charge',
		// or saving would bake the discount into the price.
		$discount_percent = isset( $row['discount_percent'] ) ? max( 0, min( 100, (int) $row['discount_percent'] ) ) : 0;
		$discount_ends_at = isset( $row['discount_ends_at'] ) && '0000-00-00 00:00:00' !== $row['discount_ends_at'] ? (string) $row['discount_ends_at'] : '';
		$discount_active  = self::is_discount_active( $discount_percent, $discount_ends_at );
		$applied_percent  = $discount_active ? $discount_percent : 0;
		$base_charge      = (float) $row['charge'];
		$charge           = self::discounted( $base_charge, $applied_percent );

		$image_id  = isset( $row['image_id'] ) ? (int) $row['image_id'] : 0;
		$image_url = '';

		if ( $image_id > 0 ) {
			$found     = wp_get_attachment_image_url( $image_id, 'large' );
			$image_url = $found ? $found : '';
		}

		// clinic_charges maps a Clinic_Locations ID to this doctor's own
		// price at that clinic (see sanitize_fields_from_request()) — the
		// public portfolio pages show that instead of the flat $charge
		// whenever it's set, since the same service can cost differently
		// at different clinics for this doctor.
		$clinic_charges_raw  = json_decode( isset( $row['clinic_charges'] ) ? (string) $row['clinic_charges'] : '', true );
		$clinic_charges      = array();
		$base_clinic_charges = array();

		foreach ( (array) $clinic_charges_raw as $clinic_location_id => $price ) {
			$base_clinic_charges[ (int) $clinic_location_id ] = (float) $price;
			$clinic_charges[ (int) $clinic_location_id ]      = self::discounted( $price, $applied_percent );
		}

		$clinic_locations = array();

		foreach ( $clinic_charges as $clinic_location_id => $price ) {
			$clinic_location = Clinic_Locations::find( $clinic_location_id );

			if ( ! $clinic_location ) {
				continue;
			}

			$clinic_location['price']       = $price;
			$clinic_location['base_price']  = $base_clinic_charges[ $clinic_location_id ];
			$clinic_location['price_label'] = $price > 0 ? 'PKR ' . number_format_i18n( $price ) : __( 'Free', 'doctor-ak-portal' );
			$clinic_locations[]             = $clinic_location;
		}

		// The headline price: the flat $charge, unless per-clinic prices
		// are set, in which case it's the cheapest of those (with "From "
		// prefixed if they vary) — same "From X" convention
		// Doctor_Profile_View::clinic_fee_label() already uses.
		// effective_price is the same figure as a plain number (no "From "/
		// currency text), for callers that group several doctors' rows of
		// the same service name and need to compute their own min/"From"
		// across doctors (see grouped_active_for_public_directory() and
		// active_rows_by_name()'s callers).
		$effective_price = $charge;
		$price_label      = $charge > 0 ? 'PKR ' . number_format_i18n( $charge ) : __( 'Free', 'doctor-ak-portal' );

		if ( ! empty( $clinic_charges ) ) {
			$effective_price = min( $clinic_charges );

			$price_label = $effective_price > 0 ? 'PKR ' . number_format_i18n( $effective_price ) : __( 'Free', 'doctor-ak-portal' );

			if ( count( array_unique( $clinic_charges ) ) > 1 ) {
				$price_label = sprintf( /* translators: %s: lowest clinic price. */ __( 'From %s', 'doctor-ak-portal' ), $price_label );
			}
		}

		return array(
			'id'               => (int) $row['id'],
			'doctor_id'        => (int) $row['doctor_id'],
			'type'             => $row['type'],
			'name'             => $row['name'],
			'category'         => $category,
			'category_label'   => isset( $categories[ $category ] ) ? $categories[ $category ] : '',
			'charge'           => $charge,
			'base_charge'      => $base_charge,
			// The headline price before discount (same min-of-clinics rule).
			'base_effective_price' => ! empty( $base_clinic_charges ) ? min( $base_clinic_charges ) : $base_charge,
			'discount_percent' => $discount_percent,
			'discount_ends_at' => $discount_ends_at,
			'discount_active'  => $discount_active && ( $base_charge > 0 || max( array_merge( array( 0 ), $base_clinic_charges ) ) > 0 ),
			// The doctor's share of this service (0-100), or null to use the
			// doctor's default — see Revenue_Split::service_share_percent().
			'doctor_share_percent' => isset( $row['doctor_share_percent'] ) && null !== $row['doctor_share_percent'] ? (float) $row['doctor_share_percent'] : null,
			// Per-clinic overrides of doctor_share_percent: clinic_location_id => percent.
			'clinic_shares'    => self::decode_clinic_shares( isset( $row['clinic_shares'] ) ? $row['clinic_shares'] : '' ),
			'effective_price'  => $effective_price,
			'price_label'      => $price_label,
			'duration_minutes' => (int) $row['duration_minutes'],
			'active'           => ! empty( $row['active'] ),
			'requires_doctor'  => ! isset( $row['requires_doctor'] ) || ! empty( $row['requires_doctor'] ),
			'keywords'         => isset( $row['keywords'] ) ? (string) $row['keywords'] : '',
			'description'      => isset( $row['description'] ) ? (string) $row['description'] : '',
			'image_id'         => $image_id,
			'image_url'        => $image_url,
			'clinic_charges'   => $clinic_charges,
			'base_clinic_charges' => $base_clinic_charges,
			'clinic_locations' => $clinic_locations,
			// A Nursing service a nurse can do at the patient's home, and
			// what that adds (null: no extra charge) — see sanitize_home_from_request().
			'home_service'     => ! empty( $row['home_service'] ) && self::HOME_CATEGORY === $category && empty( $row['requires_doctor'] ),
			'home_charge'      => isset( $row['home_charge'] ) && null !== $row['home_charge'] && (float) $row['home_charge'] > 0 ? (float) $row['home_charge'] : null,
		);
	}

	/**
	 * "+PKR 1,000" for a home visit charge, or '' when there's none.
	 *
	 * @param float|null $home_charge See decode_row()'s 'home_charge'.
	 * @return string
	 */
	public static function home_charge_label( $home_charge ) {
		return null !== $home_charge && $home_charge > 0 ? '+PKR ' . number_format_i18n( $home_charge ) : '';
	}
}

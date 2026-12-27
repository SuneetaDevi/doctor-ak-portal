<?php
/**
 * Creates and upgrades the plugin's custom database tables.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Db_Installer
 *
 * Owns the `{$prefix}dak_clinics` table (one row per clinic a doctor has
 * added, with that clinic's weekly session schedule stored as a JSON
 * column — see Clinics::save_row()). Also runs the one-time migration that
 * turns an existing doctor's old single clinic_location/availability/
 * video_consultation meta into their first clinic row(s), so upgrading
 * doesn't silently blank out doctors who registered before this table
 * existed.
 */
class Db_Installer {

	/**
	 * Option name tracking the installed schema version, so future schema
	 * changes can re-run dbDelta() on upgrade.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'dak_clinics_db_version';

	/**
	 * Current schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.4.0';

	/**
	 * Option name tracking the installed services-table schema version.
	 *
	 * @var string
	 */
	const SERVICES_DB_VERSION_OPTION = 'dak_services_db_version';

	/**
	 * Current services table schema version. 1.5.0 adds discount_percent /
	 * discount_ends_at (existing services get 0 = no discount); 1.6.0 adds
	 * doctor_share_percent (NULL = use the doctor's default share); 1.7.0
	 * adds clinic_shares (JSON clinic_location_id => percent, per-clinic
	 * overrides of doctor_share_percent). 1.8.0 adds home_service /
	 * home_charge (Nursing services a nurse can do at the patient's home,
	 * and what that adds to the price).
	 *
	 * @var string
	 */
	const SERVICES_DB_VERSION = '1.8.0';

	/**
	 * Option name tracking the installed notifications-table schema version.
	 *
	 * @var string
	 */
	const NOTIFICATIONS_DB_VERSION_OPTION = 'dak_notifications_db_version';

	/**
	 * Current notifications table schema version.
	 *
	 * @var string
	 */
	const NOTIFICATIONS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed clinic-locations-table schema version.
	 *
	 * @var string
	 */
	const CLINIC_LOCATIONS_DB_VERSION_OPTION = 'dak_clinic_locations_db_version';

	/**
	 * Current clinic-locations table schema version.
	 *
	 * @var string
	 */
	const CLINIC_LOCATIONS_DB_VERSION = '1.3.0';

	/**
	 * Option name tracking the installed encounters-table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTERS_DB_VERSION_OPTION = 'dak_encounters_db_version';

	/**
	 * Current encounters table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTERS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed medicines-table schema version.
	 *
	 * @var string
	 */
	const MEDICINES_DB_VERSION_OPTION = 'dak_medicines_db_version';

	/**
	 * Current medicines table schema version.
	 *
	 * @var string
	 */
	const MEDICINES_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed encounter-problems-table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_PROBLEMS_DB_VERSION_OPTION = 'dak_encounter_problems_db_version';

	/**
	 * Current encounter-problems table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_PROBLEMS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed encounter-prescriptions-table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_PRESCRIPTIONS_DB_VERSION_OPTION = 'dak_encounter_prescriptions_db_version';

	/**
	 * Current encounter-prescriptions table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_PRESCRIPTIONS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed encounter-bill-items-table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_BILL_ITEMS_DB_VERSION_OPTION = 'dak_encounter_bill_items_db_version';

	/**
	 * Current encounter-bill-items table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_BILL_ITEMS_DB_VERSION = '1.1.0';

	/**
	 * Option name tracking the installed encounter-reports-table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_REPORTS_DB_VERSION_OPTION = 'dak_encounter_reports_db_version';

	/**
	 * Current encounter-reports table schema version.
	 *
	 * @var string
	 */
	const ENCOUNTER_REPORTS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed revenue-ledger-table schema version.
	 *
	 * @var string
	 */
	const REVENUE_LEDGER_DB_VERSION_OPTION = 'dak_revenue_ledger_db_version';

	/**
	 * Current revenue-ledger table schema version.
	 *
	 * @var string
	 */
	const REVENUE_LEDGER_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed revenue-settlements-table schema version.
	 *
	 * @var string
	 */
	const REVENUE_SETTLEMENTS_DB_VERSION_OPTION = 'dak_revenue_settlements_db_version';

	/**
	 * Current revenue-settlements table schema version.
	 *
	 * @var string
	 */
	const REVENUE_SETTLEMENTS_DB_VERSION = '1.0.0';

	/**
	 * Option name tracking the installed blogs-table schema version.
	 *
	 * @var string
	 */
	const BLOGS_DB_VERSION_OPTION = 'dak_blogs_db_version';

	/**
	 * Current blogs table schema version.
	 *
	 * @var string
	 */
	const BLOGS_DB_VERSION = '1.1.0';

	const REVIEWS_DB_VERSION_OPTION = 'dak_doctor_reviews_db_version';
	const REVIEWS_DB_VERSION        = '1.1.0'; // 1.1.0: status/source/reviewer columns, nullable patient_id (review links).

	/**
	 * Option name tracking the installed service-requests-table schema version.
	 *
	 * @var string
	 */
	const SERVICE_REQUESTS_DB_VERSION_OPTION = 'dak_service_requests_db_version';

	/**
	 * Current service-requests table schema version. 1.1.0 adds
	 * visit_type / address / city / home_charge (a request for a home visit).
	 *
	 * @var string
	 */
	const SERVICE_REQUESTS_DB_VERSION = '1.1.0';

	/**
	 * Option name tracking the installed appointment-reports-table schema version.
	 *
	 * @var string
	 */
	const APPOINTMENT_REPORTS_DB_VERSION_OPTION = 'dak_appointment_reports_db_version';

	/**
	 * Current appointment-reports table schema version.
	 *
	 * @var string
	 */
	const APPOINTMENT_REPORTS_DB_VERSION = '1.0.0';

	/**
	 * Option storing the installed symptom-audit table schema version.
	 *
	 * @var string
	 */
	const SYMPTOM_AUDIT_DB_VERSION_OPTION = 'dak_symptom_audit_db_version';

	/**
	 * Current symptom-audit table schema version. 1.0.0 also upgrades the
	 * stored symptom mappings to their current format (see
	 * Symptom_Mappings::migrate()).
	 *
	 * @var string
	 */
	const SYMPTOM_AUDIT_DB_VERSION = '1.0.0';

	/**
	 * Option storing the installed CRM tables' schema version.
	 *
	 * @var string
	 */
	const CRM_DB_VERSION_OPTION = 'dak_crm_db_version';

	/**
	 * Current CRM tables' schema version (see Crm). 1.1.0 adds the email
	 * tables (templates, campaigns, messages) and the contacts' marketing
	 * opt-out (see Crm_Email); 1.2.0 the contacts' first visit date and the
	 * tasks' origin (a call-back task created by a low review), used by
	 * Crm_Reports.
	 *
	 * @var string
	 */
	const CRM_DB_VERSION = '1.2.0';

	/**
	 * Lab tests: partner labs, the test catalog, per-lab prices, and the
	 * orders/items doctors suggest and patients book (see Labs, Lab_Tests,
	 * Lab_Orders).
	 *
	 * @var string
	 */
	const LABS_DB_VERSION_OPTION = 'dak_labs_db_version';
	const LABS_DB_VERSION        = '1.10.0'; // 1.5.0: labs.area, order items' chosen lab, orders' group_ref / booked_by. 1.6.0: order payment status/method, online payments table. 1.7.0: review-request emails table. 1.8.0: package offers (one package, many labs). 1.9.0: lab billing (ledger + settlements). 1.10.0: orders' refund reason / refunded by / refunded at.

	/**
	 * Doctor change requests: clinic/session/service/video-price edits a
	 * doctor submitted, waiting for an admin to approve them before they go
	 * live (see Doctor_Change_Requests).
	 *
	 * @var string
	 */
	const CHANGE_REQUESTS_DB_VERSION_OPTION = 'dak_change_requests_db_version';
	const CHANGE_REQUESTS_DB_VERSION        = '1.0.0';

	/**
	 * WhatsApp message log (number, type, delivery status — no message
	 * text), see Whatsapp_Queue.
	 *
	 * @var string
	 */
	const WHATSAPP_DB_VERSION_OPTION = 'dak_whatsapp_db_version';
	const WHATSAPP_DB_VERSION        = '1.0.0';

	/**
	 * Option name guarding the one-time legacy-data migration so it never
	 * runs more than once.
	 *
	 * @var string
	 */
	const MIGRATION_OPTION = 'dak_clinics_migrated_legacy_data';

	/**
	 * Option name guarding the one-time revenue-ledger backfill for
	 * already-paid appointments that predate the ledger's existence — see
	 * backfill_revenue_ledger().
	 *
	 * @var string
	 */
	const REVENUE_LEDGER_BACKFILL_OPTION = 'dak_revenue_ledger_backfilled';

	/**
	 * Option name guarding the one-time common-medicines seed so it never
	 * re-inserts rows a site has since edited/deleted.
	 *
	 * @var string
	 */
	const MEDICINES_SEED_OPTION = 'dak_common_medicines_seeded';

	/**
	 * Creates/updates the table and runs the legacy-data migration.
	 *
	 * Safe to call on every activation: dbDelta() only applies schema
	 * differences, and the migration is guarded by an option flag.
	 *
	 * @return void
	 */
	public static function install() {
		self::create_table();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );

		self::create_services_table();
		update_option( self::SERVICES_DB_VERSION_OPTION, self::SERVICES_DB_VERSION );

		self::create_notifications_table();
		update_option( self::NOTIFICATIONS_DB_VERSION_OPTION, self::NOTIFICATIONS_DB_VERSION );

		self::create_clinic_locations_table();
		update_option( self::CLINIC_LOCATIONS_DB_VERSION_OPTION, self::CLINIC_LOCATIONS_DB_VERSION );

		self::create_encounters_table();
		update_option( self::ENCOUNTERS_DB_VERSION_OPTION, self::ENCOUNTERS_DB_VERSION );

		self::create_medicines_table();
		update_option( self::MEDICINES_DB_VERSION_OPTION, self::MEDICINES_DB_VERSION );

		self::create_encounter_problems_table();
		update_option( self::ENCOUNTER_PROBLEMS_DB_VERSION_OPTION, self::ENCOUNTER_PROBLEMS_DB_VERSION );

		self::create_encounter_prescriptions_table();
		update_option( self::ENCOUNTER_PRESCRIPTIONS_DB_VERSION_OPTION, self::ENCOUNTER_PRESCRIPTIONS_DB_VERSION );

		self::create_encounter_bill_items_table();
		update_option( self::ENCOUNTER_BILL_ITEMS_DB_VERSION_OPTION, self::ENCOUNTER_BILL_ITEMS_DB_VERSION );

		self::create_encounter_reports_table();
		update_option( self::ENCOUNTER_REPORTS_DB_VERSION_OPTION, self::ENCOUNTER_REPORTS_DB_VERSION );

		self::create_revenue_ledger_table();
		update_option( self::REVENUE_LEDGER_DB_VERSION_OPTION, self::REVENUE_LEDGER_DB_VERSION );

		self::create_revenue_settlements_table();
		update_option( self::REVENUE_SETTLEMENTS_DB_VERSION_OPTION, self::REVENUE_SETTLEMENTS_DB_VERSION );

		self::create_blogs_table();
		update_option( self::BLOGS_DB_VERSION_OPTION, self::BLOGS_DB_VERSION );

		self::create_doctor_reviews_table();
		update_option( self::REVIEWS_DB_VERSION_OPTION, self::REVIEWS_DB_VERSION );

		self::create_service_requests_table();
		update_option( self::SERVICE_REQUESTS_DB_VERSION_OPTION, self::SERVICE_REQUESTS_DB_VERSION );

		self::create_appointment_reports_table();
		update_option( self::APPOINTMENT_REPORTS_DB_VERSION_OPTION, self::APPOINTMENT_REPORTS_DB_VERSION );

		self::create_symptom_audit_table();
		Symptom_Mappings::migrate();
		update_option( self::SYMPTOM_AUDIT_DB_VERSION_OPTION, self::SYMPTOM_AUDIT_DB_VERSION );

		self::create_crm_tables();
		update_option( self::CRM_DB_VERSION_OPTION, self::CRM_DB_VERSION );

		self::create_labs_tables();
		update_option( self::LABS_DB_VERSION_OPTION, self::LABS_DB_VERSION );

		self::create_change_requests_table();
		update_option( self::CHANGE_REQUESTS_DB_VERSION_OPTION, self::CHANGE_REQUESTS_DB_VERSION );

		self::create_whatsapp_tables();
		update_option( self::WHATSAPP_DB_VERSION_OPTION, self::WHATSAPP_DB_VERSION );

		if ( ! get_option( self::MIGRATION_OPTION ) ) {
			self::migrate_legacy_data();
			update_option( self::MIGRATION_OPTION, 'yes' );
		}

		if ( ! get_option( self::MEDICINES_SEED_OPTION ) ) {
			self::seed_common_medicines();
			update_option( self::MEDICINES_SEED_OPTION, 'yes' );
		}

		if ( ! get_option( self::REVENUE_LEDGER_BACKFILL_OPTION ) ) {
			self::backfill_revenue_ledger();
			update_option( self::REVENUE_LEDGER_BACKFILL_OPTION, 'yes' );
		}
	}

	/**
	 * Safety net for sites where the plugin was already active when this
	 * table was introduced: activation hooks only fire on (re)activation, so
	 * an in-place file update (no deactivate/reactivate) would otherwise
	 * leave the site without the table forever. Cheap to check on every
	 * request (a single autoloaded option comparison); only runs the real
	 * install when the stored version doesn't match.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION )
			&& self::SERVICES_DB_VERSION === get_option( self::SERVICES_DB_VERSION_OPTION )
			&& self::NOTIFICATIONS_DB_VERSION === get_option( self::NOTIFICATIONS_DB_VERSION_OPTION )
			&& self::CLINIC_LOCATIONS_DB_VERSION === get_option( self::CLINIC_LOCATIONS_DB_VERSION_OPTION )
			&& self::ENCOUNTERS_DB_VERSION === get_option( self::ENCOUNTERS_DB_VERSION_OPTION )
			&& self::MEDICINES_DB_VERSION === get_option( self::MEDICINES_DB_VERSION_OPTION )
			&& self::ENCOUNTER_PROBLEMS_DB_VERSION === get_option( self::ENCOUNTER_PROBLEMS_DB_VERSION_OPTION )
			&& self::ENCOUNTER_PRESCRIPTIONS_DB_VERSION === get_option( self::ENCOUNTER_PRESCRIPTIONS_DB_VERSION_OPTION )
			&& self::ENCOUNTER_BILL_ITEMS_DB_VERSION === get_option( self::ENCOUNTER_BILL_ITEMS_DB_VERSION_OPTION )
			&& self::ENCOUNTER_REPORTS_DB_VERSION === get_option( self::ENCOUNTER_REPORTS_DB_VERSION_OPTION )
			&& self::REVENUE_LEDGER_DB_VERSION === get_option( self::REVENUE_LEDGER_DB_VERSION_OPTION )
			&& self::REVENUE_SETTLEMENTS_DB_VERSION === get_option( self::REVENUE_SETTLEMENTS_DB_VERSION_OPTION )
			&& self::BLOGS_DB_VERSION === get_option( self::BLOGS_DB_VERSION_OPTION )
			&& self::REVIEWS_DB_VERSION === get_option( self::REVIEWS_DB_VERSION_OPTION )
			&& self::SERVICE_REQUESTS_DB_VERSION === get_option( self::SERVICE_REQUESTS_DB_VERSION_OPTION )
			&& self::APPOINTMENT_REPORTS_DB_VERSION === get_option( self::APPOINTMENT_REPORTS_DB_VERSION_OPTION )
			&& self::SYMPTOM_AUDIT_DB_VERSION === get_option( self::SYMPTOM_AUDIT_DB_VERSION_OPTION )
			&& self::CRM_DB_VERSION === get_option( self::CRM_DB_VERSION_OPTION )
			&& self::LABS_DB_VERSION === get_option( self::LABS_DB_VERSION_OPTION )
			&& self::CHANGE_REQUESTS_DB_VERSION === get_option( self::CHANGE_REQUESTS_DB_VERSION_OPTION )
			&& self::WHATSAPP_DB_VERSION === get_option( self::WHATSAPP_DB_VERSION_OPTION )
		) {
			return;
		}

		self::install();
	}

	/**
	 * Runs dbDelta() against the clinics table schema.
	 *
	 * @return void
	 */
	private static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Clinics::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			type VARCHAR(20) NOT NULL DEFAULT 'physical',
			name VARCHAR(191) NOT NULL,
			address VARCHAR(255) NOT NULL DEFAULT '',
			country VARCHAR(120) NOT NULL DEFAULT '',
			city VARCHAR(120) NOT NULL DEFAULT '',
			area VARCHAR(191) NOT NULL DEFAULT '',
			phone VARCHAR(30) NOT NULL DEFAULT '',
			contact_email VARCHAR(191) NOT NULL DEFAULT '',
			clinic_location_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			doctor_share_percent DECIMAL(5,2) NULL DEFAULT NULL,
			sessions LONGTEXT NOT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY doctor_id (doctor_id),
			KEY clinic_location_id (clinic_location_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the clinic-locations table schema — the
	 * admin-managed master list of physical clinics (Country/City/Area/Name)
	 * doctors get aligned to from the "Doctor Sessions" admin form, see
	 * Clinic_Locations. Independent of the per-doctor `dak_clinics` table
	 * above, which still stores each doctor's own weekly session schedule at
	 * a clinic (referencing it via `clinic_location_id`).
	 *
	 * @return void
	 */
	private static function create_clinic_locations_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Clinic_Locations::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			country VARCHAR(120) NOT NULL DEFAULT '',
			city VARCHAR(120) NOT NULL DEFAULT '',
			area VARCHAR(191) NOT NULL DEFAULT '',
			name VARCHAR(191) NOT NULL,
			address VARCHAR(255) NOT NULL DEFAULT '',
			phone VARCHAR(30) NOT NULL DEFAULT '',
			contact_email VARCHAR(191) NOT NULL DEFAULT '',
			keywords TEXT NOT NULL DEFAULT '',
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			logo_id BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY country_city_area (country, city, area)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the services table schema.
	 *
	 * @return void
	 */
	private static function create_services_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Services::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			type VARCHAR(20) NOT NULL DEFAULT 'clinic',
			name VARCHAR(191) NOT NULL,
			category VARCHAR(191) NOT NULL DEFAULT '',
			charge DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			duration_minutes INT UNSIGNED NOT NULL DEFAULT 0,
			active TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			requires_doctor TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			keywords TEXT NOT NULL DEFAULT '',
			description TEXT NULL,
			image_id BIGINT UNSIGNED NULL DEFAULT NULL,
			clinic_location_ids TEXT NULL,
			clinic_charges TEXT NULL,
			discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
			discount_ends_at DATETIME NULL DEFAULT NULL,
			doctor_share_percent DECIMAL(5,2) NULL DEFAULT NULL,
			clinic_shares TEXT NULL,
			home_service TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			home_charge DECIMAL(10,2) NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY doctor_id (doctor_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the doctor-reviews table schema.
	 *
	 * @return void
	 */
	private static function create_doctor_reviews_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Doctor_Reviews::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// patient_id is NULL for a review sent from a doctor's review link
		// (no account) — the UNIQUE key still allows one review per patient
		// per doctor, while any number of NULL rows can coexist.
		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			patient_id BIGINT UNSIGNED NULL,
			rating TINYINT UNSIGNED NOT NULL,
			comment TEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'published',
			source VARCHAR(20) NOT NULL DEFAULT 'patient',
			reviewer_name VARCHAR(100) NOT NULL DEFAULT '',
			reviewer_contact VARCHAR(100) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY doctor_patient (doctor_id,patient_id),
			KEY doctor_id (doctor_id),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql );

		// dbDelta() doesn't change a column's NULL-ability, so a table made
		// before 1.1.0 needs patient_id relaxed explicitly.
		$column = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM {$table_name} LIKE %s", 'patient_id' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.

		if ( $column && 'NO' === strtoupper( (string) $column->Null ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MySQL column.
			$wpdb->query( "ALTER TABLE {$table_name} MODIFY patient_id BIGINT UNSIGNED NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name; one-off migration.
		}
	}

	/**
	 * Runs dbDelta() against the blogs table schema.
	 *
	 * @return void
	 */
	private static function create_blogs_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Blogs::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			author_id BIGINT UNSIGNED NOT NULL,
			title VARCHAR(191) NOT NULL,
			topic VARCHAR(60) NOT NULL DEFAULT '',
			content LONGTEXT NULL,
			image_id BIGINT UNSIGNED NULL DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'draft',
			published_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY author_id (author_id),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the CRM tables (see Crm): contacts, their links
	 * to appointments and service requests, notes, tasks and the activity
	 * log, plus the email templates, campaigns and every email sent to a
	 * contact (see Crm_Email). CRM data only — appointments, visits and
	 * payments stay in their own tables.
	 *
	 * @return void
	 */
	private static function create_crm_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$contacts        = Crm::table( Crm::T_CONTACTS );
		$links           = Crm::table( Crm::T_LINKS );
		$notes           = Crm::table( Crm::T_NOTES );
		$tasks           = Crm::table( Crm::T_TASKS );
		$activity        = Crm::table( Crm::T_ACTIVITY );
		$templates       = Crm::table( Crm_Email::T_TEMPLATES );
		$campaigns       = Crm::table( Crm_Email::T_CAMPAIGNS );
		$messages        = Crm::table( Crm_Email::T_MESSAGES );

		dbDelta(
			"CREATE TABLE {$contacts} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			name VARCHAR(191) NOT NULL DEFAULT '',
			name_norm VARCHAR(191) NOT NULL DEFAULT '',
			phone VARCHAR(40) NOT NULL DEFAULT '',
			phone_norm VARCHAR(20) NOT NULL DEFAULT '',
			email VARCHAR(191) NOT NULL DEFAULT '',
			email_norm VARCHAR(191) NOT NULL DEFAULT '',
			source VARCHAR(30) NOT NULL DEFAULT 'other',
			stage VARCHAR(20) NOT NULL DEFAULT 'new',
			stage_changed_at DATETIME NOT NULL,
			lost_reason VARCHAR(191) NOT NULL DEFAULT '',
			owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			tags VARCHAR(500) NOT NULL DEFAULT '',
			follow_up_date DATE NULL,
			doctor_ids VARCHAR(500) NOT NULL DEFAULT '',
			flags VARCHAR(191) NOT NULL DEFAULT '',
			first_visit DATE NULL,
			last_visit DATE NULL,
			next_appointment DATETIME NULL,
			summary TEXT NULL,
			last_activity_at DATETIME NOT NULL,
			last_activity_label VARCHAR(191) NOT NULL DEFAULT '',
			marketing_opt_out DATETIME NULL,
			opt_out_via VARCHAR(20) NOT NULL DEFAULT '',
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY phone_norm (phone_norm),
			KEY email_norm (email_norm),
			KEY stage (stage),
			KEY owner_id (owner_id),
			KEY follow_up_date (follow_up_date),
			KEY first_visit (first_visit),
			KEY created_at (created_at),
			KEY last_activity_at (last_activity_at)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$links} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			contact_id BIGINT UNSIGNED NOT NULL,
			object_type VARCHAR(20) NOT NULL,
			object_id BIGINT UNSIGNED NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object (object_type, object_id),
			KEY contact_id (contact_id)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$notes} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			contact_id BIGINT UNSIGNED NOT NULL,
			author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			body TEXT NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY contact_id (contact_id)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$tasks} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			contact_id BIGINT UNSIGNED NOT NULL,
			title VARCHAR(191) NOT NULL,
			due_date DATE NOT NULL,
			assignee_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'open',
			outcome TEXT NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			completed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			completed_at DATETIME NULL,
			origin VARCHAR(20) NOT NULL DEFAULT '',
			origin_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY contact_id (contact_id),
			KEY due (status, due_date),
			KEY assignee_id (assignee_id),
			KEY origin (origin, origin_id)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$activity} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			contact_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(30) NOT NULL,
			summary TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY contact_id (contact_id)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$templates} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			purpose VARCHAR(20) NOT NULL DEFAULT 'care',
			subject VARCHAR(191) NOT NULL DEFAULT '',
			heading VARCHAR(191) NOT NULL DEFAULT '',
			body TEXT NOT NULL,
			button_label VARCHAR(60) NOT NULL DEFAULT '',
			button_url VARCHAR(500) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$campaigns} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			purpose VARCHAR(20) NOT NULL DEFAULT 'care',
			template_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			subject VARCHAR(191) NOT NULL DEFAULT '',
			heading VARCHAR(191) NOT NULL DEFAULT '',
			body TEXT NOT NULL,
			button_label VARCHAR(60) NOT NULL DEFAULT '',
			button_url VARCHAR(500) NOT NULL DEFAULT '',
			audience_label VARCHAR(500) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'sending',
			total INT UNSIGNED NOT NULL DEFAULT 0,
			skipped INT UNSIGNED NOT NULL DEFAULT 0,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			finished_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$messages} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			campaign_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			kind VARCHAR(20) NOT NULL DEFAULT 'single',
			purpose VARCHAR(20) NOT NULL DEFAULT 'care',
			to_email VARCHAR(191) NOT NULL DEFAULT '',
			subject VARCHAR(191) NOT NULL DEFAULT '',
			body TEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			error VARCHAR(191) NOT NULL DEFAULT '',
			sent_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			sent_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY contact_id (contact_id),
			KEY campaign_status (campaign_id, status),
			KEY status (status)
		) {$charset_collate};"
		);
	}

	/**
	 * Runs dbDelta() against the symptom-audit table schema — who changed
	 * which symptom, safety rule or notice, and when (see Symptom_Audit).
	 * Staff content only; nothing patients enter is stored.
	 *
	 * @return void
	 */
	private static function create_symptom_audit_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Symptom_Audit::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			object_type VARCHAR(20) NOT NULL,
			object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(30) NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			summary TEXT NULL,
			snapshot LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY object (object_type, object_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the appointment-reports table schema — files a
	 * patient (or doctor/staff) shares with an appointment before the
	 * consultation. Stored outside the Media Library; see Appointment_Reports.
	 *
	 * @return void
	 */
	private static function create_appointment_reports_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Appointment_Reports::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			appointment_id BIGINT UNSIGNED NOT NULL,
			file_name VARCHAR(100) NOT NULL,
			original_name VARCHAR(191) NOT NULL DEFAULT '',
			mime_type VARCHAR(50) NOT NULL DEFAULT '',
			file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
			uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			uploader_role VARCHAR(20) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY appointment_id (appointment_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the lab tables: partner labs, the test catalog,
	 * each lab's per-test prices, and lab orders with their items.
	 *
	 * @return void
	 */
	private static function create_labs_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		// 1.1.0 (lab-test booking workflow): labs gain a slug, logo, phone,
		// service areas, open days/time windows and blocked dates; tests gain
		// a slug, category, type (pathology/radiology) and description; each
		// lab price gains an original (struck-through) price, home-sampling
		// availability and an on/off switch. New: collection centres and
		// per-lab packages. is_demo marks demo rows (Lab_Demo_Data).
		// 1.2.0 (cart and checkout): orders gain a booking number
		// (LT-YYYY-NNNNNN), where they came from, a contact phone and the
		// health package they include (one per booking).
		// 1.3.0 (location-first booking): labs and centres gain map
		// coordinates; labs gain the platform's share (%), separate walk-in
		// and home-collection hours (JSON, replacing open_days/time_windows,
		// which stay as the source for older rows) and a slot length; a price
		// may override the lab's share. Orders keep the booked slot and the
		// platform's share. New: lab reviews (one per booking).
		// 1.5.0 (area-wise labs, staff bookings, multi-lab bookings): labs
		// gain the area their main branch is in (backfilled from the address
		// — Labs::backfill_area()); an order item keeps the lab the doctor
		// chose for it (0 = the patient chooses); an order keeps the staff
		// member who booked it for the patient, and group_ref ties together
		// the per-lab orders of one booking (the first order's booking number).
		// Only columns are added: existing rows keep 0 / ''.
		dbDelta(
			'CREATE TABLE ' . Labs::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			logo_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			phone VARCHAR(30) NOT NULL DEFAULT '',
			address VARCHAR(255) NOT NULL DEFAULT '',
			city VARCHAR(100) NOT NULL DEFAULT '',
			area VARCHAR(100) NOT NULL DEFAULT '',
			areas TEXT NULL,
			home_collection TINYINT(1) NOT NULL DEFAULT 0,
			home_collection_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
			open_days VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5,6',
			time_windows VARCHAR(60) NOT NULL DEFAULT 'morning,afternoon,evening',
			blocked_dates TEXT NULL,
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			share_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
			visit_hours TEXT NULL,
			home_hours TEXT NULL,
			slot_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
			active TINYINT(1) NOT NULL DEFAULT 1,
			is_demo TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY active (active),
			KEY slug (slug)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Tests::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			category VARCHAR(60) NOT NULL DEFAULT '',
			test_type VARCHAR(20) NOT NULL DEFAULT 'pathology',
			sample_type VARCHAR(20) NOT NULL DEFAULT 'blood',
			preparation VARCHAR(255) NOT NULL DEFAULT '',
			report_time VARCHAR(100) NOT NULL DEFAULT '',
			keywords VARCHAR(255) NOT NULL DEFAULT '',
			description TEXT NULL,
			active TINYINT(1) NOT NULL DEFAULT 1,
			is_demo TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY name (name),
			KEY active (active),
			KEY slug (slug),
			KEY category (category)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Labs::prices_table_name() . " (
			lab_id BIGINT UNSIGNED NOT NULL,
			test_id BIGINT UNSIGNED NOT NULL,
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			original_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			home_sampling TINYINT(1) NOT NULL DEFAULT 1,
			active TINYINT(1) NOT NULL DEFAULT 1,
			share_percent DECIMAL(5,2) NULL DEFAULT NULL,
			updated_at DATETIME NULL,
			PRIMARY KEY  (lab_id,test_id),
			KEY test_id (test_id)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Labs::centres_table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lab_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(191) NOT NULL DEFAULT '',
			area VARCHAR(100) NOT NULL DEFAULT '',
			address VARCHAR(255) NOT NULL DEFAULT '',
			phone VARCHAR(30) NOT NULL DEFAULT '',
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			active TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY lab_id (lab_id)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Packages::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lab_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(191) NOT NULL DEFAULT '',
			slug VARCHAR(191) NOT NULL DEFAULT '',
			description TEXT NULL,
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			original_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			home_sampling TINYINT(1) NOT NULL DEFAULT 1,
			active TINYINT(1) NOT NULL DEFAULT 1,
			is_demo TINYINT(1) NOT NULL DEFAULT 0,
			category VARCHAR(60) NOT NULL DEFAULT '',
			merged_into BIGINT UNSIGNED NOT NULL DEFAULT 0,
			legacy_lab TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY lab_id (lab_id),
			KEY slug (slug)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Packages::items_table_name() . " (
			package_id BIGINT UNSIGNED NOT NULL,
			test_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY  (package_id,test_id),
			KEY test_id (test_id)
		) {$charset_collate};"
		);

		// 1.8.0: one package, many labs — each lab's price for a package.
		// Packages still on legacy_lab = 1 (made before 1.8.0 and not yet
		// migrated) keep using their own lab_id / price columns.
		dbDelta(
			'CREATE TABLE ' . Lab_Packages::offers_table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			package_id BIGINT UNSIGNED NOT NULL,
			lab_id BIGINT UNSIGNED NOT NULL,
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			original_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			home_sampling TINYINT(1) NOT NULL DEFAULT 1,
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY package_lab (package_id,lab_id),
			KEY lab_id (lab_id)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Orders::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			patient_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			doctor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			encounter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			lab_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'suggested',
			collection VARCHAR(10) NOT NULL DEFAULT '',
			preferred_date DATE NULL,
			time_window VARCHAR(20) NOT NULL DEFAULT '',
			address VARCHAR(255) NOT NULL DEFAULT '',
			patient_notes TEXT NULL,
			home_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
			total DECIMAL(10,2) NOT NULL DEFAULT 0,
			is_paid TINYINT(1) NOT NULL DEFAULT 0,
			report_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			booked_at DATETIME NULL,
			collected_at DATETIME NULL,
			ready_at DATETIME NULL,
			booking_ref VARCHAR(20) NOT NULL DEFAULT '',
			source VARCHAR(20) NOT NULL DEFAULT '',
			phone VARCHAR(30) NOT NULL DEFAULT '',
			package_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			package_name VARCHAR(191) NOT NULL DEFAULT '',
			package_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			slot_time VARCHAR(11) NOT NULL DEFAULT '',
			share_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			group_ref VARCHAR(20) NOT NULL DEFAULT '',
			booked_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
			payment_method VARCHAR(20) NOT NULL DEFAULT '',
			paid_at DATETIME NULL,
			payment_ref VARCHAR(64) NOT NULL DEFAULT '',
			refund_reason VARCHAR(255) NOT NULL DEFAULT '',
			refunded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			refunded_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY patient_id (patient_id),
			KEY encounter_id (encounter_id),
			KEY status (status),
			KEY booking_ref (booking_ref),
			KEY group_ref (group_ref)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Orders::items_table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			test_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			test_name VARCHAR(191) NOT NULL DEFAULT '',
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			share_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			note VARCHAR(255) NOT NULL DEFAULT '',
			lab_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY order_id (order_id)
		) {$charset_collate};"
		);

		// 1.4.0: lab staff's proposed changes, waiting for an administrator.
		dbDelta(
			'CREATE TABLE ' . Lab_Change_Requests::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lab_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			payload LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			admin_note TEXT NULL,
			created_at DATETIME NOT NULL,
			reviewed_at DATETIME NULL,
			reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY lab_id (lab_id),
			KEY status (status)
		) {$charset_collate};"
		);

		// One review per booking; patient_id is the account that booked.
		dbDelta(
			'CREATE TABLE ' . Lab_Reviews::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lab_id BIGINT UNSIGNED NOT NULL,
			order_id BIGINT UNSIGNED NOT NULL,
			patient_id BIGINT UNSIGNED NOT NULL,
			rating TINYINT UNSIGNED NOT NULL,
			comment TEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'published',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY lab_id (lab_id),
			KEY status (status)
		) {$charset_collate};"
		);

		// Labs and tests made before 1.1.0 have no slug yet (their public pages need one).
		Labs::backfill_slugs();
		Lab_Tests::backfill_slugs();

		// Labs made before 1.3.0 get walk-in / home-collection hours from their
		// old open days and time windows.
		Labs::backfill_hours();

		// 1.6.0: online payment (Pay now / Pay later). One row per payment
		// attempt sent to the gateway; the orders it pays are listed in
		// order_ids. The amount is worked out on the server when the attempt
		// starts — the gateway's callback must match it.
		dbDelta(
			'CREATE TABLE ' . Lab_Payments::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			txn_id VARCHAR(64) NOT NULL,
			order_ids VARCHAR(255) NOT NULL DEFAULT '',
			patient_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			gateway VARCHAR(20) NOT NULL DEFAULT 'swich',
			gateway_order_id VARCHAR(64) NOT NULL DEFAULT '',
			bill_reference VARCHAR(40) NOT NULL DEFAULT '',
			refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			note VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY txn_id (txn_id),
			KEY patient_id (patient_id),
			KEY status (status)
		) {$charset_collate};"
		);

		// Orders paid before 1.6.0 were paid in cash at collection.
		Lab_Payments::backfill_order_payment_columns();

		// 1.7.0: "How was your lab test?" emails — one row per booking asked
		// (the primary key is what stops a second email), with its link's
		// hashed token. See Lab_Review_Requests.
		dbDelta(
			'CREATE TABLE ' . Lab_Review_Requests::table_name() . " (
			order_id BIGINT UNSIGNED NOT NULL,
			patient_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'sending',
			reason VARCHAR(40) NOT NULL DEFAULT '',
			attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
			token_hash CHAR(64) NOT NULL DEFAULT '',
			token_expires BIGINT UNSIGNED NOT NULL DEFAULT 0,
			used_at DATETIME NULL,
			sent_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (order_id),
			KEY token_hash (token_hash),
			KEY status (status)
		) {$charset_collate};"
		);

		// 1.9.0: lab billing. One ledger row per paid booking (and one per
		// refund, the same figures negative) — see Lab_Ledger; and one
		// settlement per lab per settled period — see Lab_Settlements.
		// Bookings paid before this are added from Billing → Labs (a preview
		// first), not here.
		dbDelta(
			'CREATE TABLE ' . Lab_Ledger::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			lab_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			entry_type VARCHAR(20) NOT NULL DEFAULT 'payment',
			collected_by VARCHAR(20) NOT NULL DEFAULT 'lab',
			gross DECIMAL(12,2) NOT NULL DEFAULT 0,
			platform_share DECIMAL(12,2) NOT NULL DEFAULT 0,
			lab_share DECIMAL(12,2) NOT NULL DEFAULT 0,
			balance DECIMAL(12,2) NOT NULL DEFAULT 0,
			txn_date DATETIME NOT NULL,
			settlement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_entry (order_id,entry_type),
			KEY lab_id (lab_id),
			KEY txn_date (txn_date),
			KEY settlement_id (settlement_id)
		) {$charset_collate};"
		);

		dbDelta(
			'CREATE TABLE ' . Lab_Settlements::table_name() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			lab_id BIGINT UNSIGNED NOT NULL,
			period_start DATE NOT NULL,
			period_end DATE NOT NULL,
			gross DECIMAL(12,2) NOT NULL DEFAULT 0,
			platform_share DECIMAL(12,2) NOT NULL DEFAULT 0,
			lab_share DECIMAL(12,2) NOT NULL DEFAULT 0,
			held_by_platform DECIMAL(12,2) NOT NULL DEFAULT 0,
			held_by_lab DECIMAL(12,2) NOT NULL DEFAULT 0,
			closing_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
			direction VARCHAR(30) NOT NULL DEFAULT 'settled',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			settled_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
			settled_at DATETIME NULL,
			settled_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			notes TEXT NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY lab_id (lab_id),
			KEY status (status)
		) {$charset_collate};"
		);

		// Labs made before 1.5.0 get their main branch's area from their address.
		Labs::backfill_area();
		Lab_Demo_Data::upgrade_installed();
	}

	/**
	 * Runs dbDelta() against the WhatsApp message log — one row per message
	 * sent (number, type, template, delivery status, time; never the text).
	 * See Whatsapp_Queue.
	 *
	 * @return void
	 */
	private static function create_whatsapp_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Whatsapp_Queue::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			wamid VARCHAR(128) NOT NULL DEFAULT '',
			recipient VARCHAR(20) NOT NULL DEFAULT '',
			type VARCHAR(30) NOT NULL DEFAULT '',
			template VARCHAR(100) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			error VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY wamid (wamid),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the doctor-change-requests table schema — one
	 * row per clinic/session/service/video-price change a doctor submitted
	 * for admin approval. `payload` holds the already-validated fields as
	 * JSON; nothing in the live clinics/services tables changes until an
	 * admin approves. See Doctor_Change_Requests.
	 *
	 * @return void
	 */
	private static function create_change_requests_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Doctor_Change_Requests::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			kind VARCHAR(20) NOT NULL,
			action VARCHAR(20) NOT NULL,
			target_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			summary VARCHAR(191) NOT NULL DEFAULT '',
			payload LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			admin_note TEXT NULL,
			result_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			submitted_at DATETIME NOT NULL,
			reviewed_at DATETIME NULL,
			reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY doctor_status (doctor_id, status),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the service-requests table schema — a patient's
	 * "book this without a doctor" submission (a Lab test, a Pharmacy order,
	 * etc.) for a Services row with requires_doctor = 0. Deliberately not an
	 * Appointments row: nothing here has a date/time slot (there's no doctor
	 * schedule to pick one from) — it's a lightweight request the clinic
	 * follows up on to actually schedule, tracked via its own status instead.
	 * See Service_Requests.
	 *
	 * @return void
	 */
	private static function create_service_requests_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Service_Requests::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			service_id BIGINT UNSIGNED NOT NULL,
			service_name VARCHAR(191) NOT NULL DEFAULT '',
			doctor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			patient_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			patient_name VARCHAR(191) NOT NULL DEFAULT '',
			patient_phone VARCHAR(30) NOT NULL DEFAULT '',
			patient_email VARCHAR(191) NOT NULL DEFAULT '',
			notes TEXT NULL,
			visit_type VARCHAR(10) NOT NULL DEFAULT 'clinic',
			address VARCHAR(255) NOT NULL DEFAULT '',
			city VARCHAR(120) NOT NULL DEFAULT '',
			home_charge DECIMAL(10,2) NULL DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY service_id (service_id),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the notifications table schema.
	 *
	 * @return void
	 */
	private static function create_notifications_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Notification_Center::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			recipient_id BIGINT UNSIGNED NOT NULL,
			type VARCHAR(20) NOT NULL DEFAULT 'booked',
			message VARCHAR(255) NOT NULL DEFAULT '',
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			is_read TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY recipient_read (recipient_id, is_read)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the encounters table schema — one row per
	 * check-in, see Encounters.
	 *
	 * @return void
	 */
	private static function create_encounters_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Encounters::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			appointment_id BIGINT UNSIGNED NOT NULL,
			doctor_id BIGINT UNSIGNED NOT NULL,
			patient_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			clinic_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'open',
			legacy_note TEXT NOT NULL,
			checked_in_at DATETIME NOT NULL,
			checked_in_by BIGINT UNSIGNED NOT NULL,
			closed_at DATETIME NULL,
			closed_by BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY appointment_id (appointment_id),
			KEY doctor_id (doctor_id),
			KEY patient_id (patient_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the medicines table schema — a doctor-scoped
	 * master list, see Medicines.
	 *
	 * @return void
	 */
	private static function create_medicines_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Medicines::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(191) NOT NULL,
			default_dosage VARCHAR(191) NOT NULL DEFAULT '',
			active TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY doctor_id (doctor_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Seeds a starting set of common medicines (doctor_id = 0 — visible to
	 * every doctor alongside their own, see Medicines::get_for_doctor()) so
	 * the prescription autocomplete has useful suggestions before any doctor
	 * has typed anything. Runs once, guarded by MEDICINES_SEED_OPTION — a
	 * site is free to edit/deactivate/delete these afterward without them
	 * reappearing.
	 *
	 * @return void
	 */
	private static function seed_common_medicines() {
		global $wpdb;

		$table_name = Medicines::table_name();
		$now        = current_time( 'mysql' );

		$common_medicines = array(
			'Paracetamol',
			'Ibuprofen',
			'Amoxicillin',
			'Azithromycin',
			'Ciprofloxacin',
			'Metronidazole',
			'Omeprazole',
			'Pantoprazole',
			'Ranitidine',
			'Cetirizine',
			'Loratadine',
			'Metformin',
			'Amlodipine',
			'Atorvastatin',
			'Losartan',
			'Aspirin',
			'Diclofenac',
			'Domperidone',
			'Ondansetron',
			'Prednisolone',
			'Salbutamol Inhaler',
			'Multivitamin',
			'ORS (Oral Rehydration Salts)',
			'Vitamin D3',
			'Calcium Carbonate',
		);

		foreach ( $common_medicines as $medicine_name ) {
			$wpdb->insert(
				$table_name,
				array(
					'doctor_id'      => 0,
					'name'           => $medicine_name,
					'default_dosage' => '',
					'active'         => 1,
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%d', '%s', '%s', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Runs dbDelta() against the encounter-problems table schema, see
	 * Encounter_Problems.
	 *
	 * @return void
	 */
	private static function create_encounter_problems_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Encounter_Problems::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			encounter_id BIGINT UNSIGNED NOT NULL,
			description VARCHAR(255) NOT NULL,
			notes TEXT NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY encounter_id (encounter_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the encounter-prescriptions table schema, see
	 * Encounter_Prescriptions.
	 *
	 * @return void
	 */
	private static function create_encounter_prescriptions_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Encounter_Prescriptions::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			encounter_id BIGINT UNSIGNED NOT NULL,
			medicine_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			medicine_name VARCHAR(191) NOT NULL,
			dosage VARCHAR(191) NOT NULL DEFAULT '',
			frequency VARCHAR(191) NOT NULL DEFAULT '',
			duration VARCHAR(191) NOT NULL DEFAULT '',
			instructions VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY encounter_id (encounter_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the encounter-bill-items table schema, see
	 * Encounter_Bill_Items.
	 *
	 * @return void
	 */
	private static function create_encounter_bill_items_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Encounter_Bill_Items::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			encounter_id BIGINT UNSIGNED NOT NULL,
			description VARCHAR(255) NOT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY encounter_id (encounter_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the encounter-reports table schema — uploaded
	 * lab/scan files attached to a clinical encounter (Media Library
	 * attachment IDs, not raw file storage — see Encounter_Reports).
	 *
	 * @return void
	 */
	private static function create_encounter_reports_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Encounter_Reports::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			encounter_id BIGINT UNSIGNED NOT NULL,
			attachment_id BIGINT UNSIGNED NOT NULL,
			uploaded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY encounter_id (encounter_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the revenue-ledger table schema — the
	 * doctor+clinic-wise financial ledger (see Revenue_Ledger). One row per
	 * posted transaction (a paid appointment, or a refund reversal),
	 * snapshotting the gross amount, split percentage, and each side's
	 * share at the moment it was posted, so later changes to a doctor's or
	 * clinic's split never rewrite history.
	 *
	 * @return void
	 */
	private static function create_revenue_ledger_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Revenue_Ledger::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			clinic_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			appointment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			service_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			transaction_type VARCHAR(30) NOT NULL,
			direction VARCHAR(10) NOT NULL DEFAULT 'credit',
			gross_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			platform_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			share_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
			doctor_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			clinic_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			net_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			description VARCHAR(255) NOT NULL DEFAULT '',
			reference VARCHAR(100) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'posted',
			is_legacy TINYINT(1) NOT NULL DEFAULT 0,
			settlement_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			transaction_date DATE NOT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY doctor_id (doctor_id),
			KEY clinic_id (clinic_id),
			KEY appointment_id (appointment_id),
			KEY transaction_type (transaction_type),
			KEY settlement_id (settlement_id),
			KEY transaction_date (transaction_date)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Runs dbDelta() against the revenue-settlements table schema — one row
	 * per doctor per reviewed period (see Settlement_Manager). Creating a
	 * settlement stamps every Revenue_Ledger row it covers with this row's
	 * id, so a later settlement (or the live "current outstanding" view)
	 * never double-counts already-settled entries.
	 *
	 * @return void
	 */
	private static function create_revenue_settlements_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Settlement_Manager::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			doctor_id BIGINT UNSIGNED NOT NULL,
			period_start DATE NOT NULL,
			period_end DATE NOT NULL,
			video_earnings DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			clinic_obligations DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			platform_fees DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			adjustments DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			opening_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			closing_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			settlement_direction VARCHAR(30) NOT NULL DEFAULT 'settled',
			settlement_status VARCHAR(20) NOT NULL DEFAULT 'pending',
			settled_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			settled_at DATETIME NULL DEFAULT NULL,
			settled_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			notes TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY doctor_id (doctor_id),
			KEY settlement_status (settlement_status)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * One-time migration: for every doctor with legacy meta and no clinic
	 * rows yet, creates a 'physical' clinic from their old clinic_location +
	 * availability, and a 'video' clinic ("Online Consultation") if they had
	 * video_consultation enabled — carrying the same weekly schedule since
	 * the old model didn't distinguish clinic vs. video hours.
	 *
	 * @return void
	 */
	private static function migrate_legacy_data() {
		$doctors = get_users( array( 'role' => Roles::DOCTOR_ROLE ) );

		foreach ( $doctors as $doctor ) {
			if ( ! empty( Clinics::get_for_doctor( $doctor->ID ) ) ) {
				continue;
			}

			$clinic_location    = get_user_meta( $doctor->ID, 'doctor_ak_clinic_location', true );
			$video_consultation = 'yes' === get_user_meta( $doctor->ID, 'doctor_ak_video_consultation', true );

			if ( '' === trim( (string) $clinic_location ) && ! $video_consultation ) {
				continue;
			}

			$legacy_schedule = Availability::get( $doctor->ID );
			$sessions        = Clinics::empty_sessions();

			foreach ( $legacy_schedule as $day => $entry ) {
				if ( ! isset( $sessions[ $day ] ) || empty( $entry['enabled'] ) ) {
					continue;
				}

				// The old single-block-per-day schedule becomes that day's
				// "morning" period; afternoon/evening stay empty (doctors
				// can split it up later from the Clinics tab if they want a
				// break).
				$sessions[ $day ]['morning'] = array(
					'enabled'               => true,
					'start'                 => $entry['start'],
					'end'                   => $entry['end'],
					'slot_duration_minutes' => 30,
				);
			}

			if ( '' !== trim( (string) $clinic_location ) ) {
				Clinics::create(
					$doctor->ID,
					array(
						'type'          => 'physical',
						'name'          => $clinic_location,
						'address'       => $clinic_location,
						'country'       => '',
						'city'          => '',
						'area'          => '',
						'phone'         => '',
						'contact_email' => '',
					),
					$sessions,
					null
				);
			}

			if ( $video_consultation ) {
				Clinics::create(
					$doctor->ID,
					array(
						'type'          => 'video',
						'name'          => __( 'Online Consultation', 'doctor-ak-portal' ),
						'address'       => '',
						'country'       => '',
						'city'          => '',
						'area'          => '',
						'phone'         => '',
						'contact_email' => '',
					),
					$sessions,
					null
				);
			}
		}
	}

	/**
	 * One-time migration: posts a Revenue_Ledger entry for every appointment
	 * that was already `payment_status = paid` before the ledger existed —
	 * otherwise those appointments would simply never appear in the new
	 * doctor+clinic-wise ledger/settlement screens at all. Computed with
	 * each doctor's/clinic's CURRENT split settings (there was never a
	 * historical snapshot to recover — see Revenue_Calculator), and every
	 * backfilled row is flagged `is_legacy = 1` so it's clearly
	 * distinguishable from a real-time entry (which snapshots the split
	 * that was actually in effect the moment the payment was posted).
	 *
	 * Safe to re-run: Revenue_Ledger::post_for_appointment() itself is
	 * idempotent (skips an appointment that already has a non-reversed
	 * ledger row of that transaction type), on top of this whole method
	 * only ever running once per site via REVENUE_LEDGER_BACKFILL_OPTION.
	 *
	 * @return void
	 */
	private static function backfill_revenue_ledger() {
		$appointments = Appointments::all_for_admin(
			array(
				'payment_status' => Appointments::PAYMENT_STATUS_PAID,
				'number'         => 100000,
			)
		);

		foreach ( $appointments as $appointment ) {
			Revenue_Ledger::post_for_appointment( $appointment['id'], true );
		}
	}
}

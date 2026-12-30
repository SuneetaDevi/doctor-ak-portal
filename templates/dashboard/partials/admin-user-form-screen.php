<?php
/**
 * Template: Full-screen Add/Edit Doctor or Patient form — replaces the
 * accounts table's content area (see Admin_Dashboard::user_form_screen_html())
 * when the URL has `?view=form`. Same fields the old modal had, submitted
 * to the same Admin_User_Handler::handle_save_user() endpoint, just
 * rendered as an in-page screen instead of a popup so there's more room
 * to work and the whole thing is a normal, linkable/back-button-friendly
 * page state rather than JS-only modal state.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string     $role            Roles::DOCTOR_ROLE, Roles::PATIENT_ROLE, or Roles::RECEPTIONIST_ROLE for the active section.
 * @var array      $specializations All specialization slug => label.
 * @var array      $service_categories Service category slug => label, see Service_Categories::get_all() — used for the Services repeater's Category field (not $specializations).
 * @var string[]   $keywords        Every procedure/condition keyword any doctor has ever used, see Doctor_Keywords::get_all() — the suggestion list for the Keywords field below.
 * @var string     $section         'doctors', 'patients', or 'receptionist'.
 * @var string     $list_url        Back-to-list URL (the table view of this same section).
 * @var array|null $editing_user    Row view-model (see Admin_Dashboard::row_data()) when editing, null when adding.
 * @var array      $clinic_locations Master clinic list, see Clinic_Locations::get_all().
 * @var array      $editing_clinics  Doctor's own physical Clinics rows already aligned to a Clinic_Locations record (see Clinics::get_for_doctor()) — empty outside doctor-editing.
 * @var array|null $editing_video_clinic Doctor's own video-consultation Clinics row (see Clinics::get_for_doctor()), or null if they don't have one yet / outside doctor-editing.
 * @var array      $editing_services Doctor's own existing Services rows (see Services::get_for_doctor()) — empty outside doctor-editing.
 * @var float|string $editing_video_price Doctor's video consultation fee (Video_Pricing), or '' when adding.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_is_doctor_form = \DoctorAKPortal\Includes\Roles::DOCTOR_ROLE === $role;
$dak_is_editing      = null !== $editing_user;
$dak_nouns           = array(
	'doctors'      => __( 'Doctor', 'doctor-ak-portal' ),
	'patients'     => __( 'Patient', 'doctor-ak-portal' ),
	'receptionist' => __( 'Receptionist', 'doctor-ak-portal' ),
);
$dak_noun            = isset( $dak_nouns[ $section ] ) ? $dak_nouns[ $section ] : __( 'Doctor', 'doctor-ak-portal' );
$dak_list_nouns      = array(
	'doctors'      => __( 'Doctors', 'doctor-ak-portal' ),
	'patients'     => __( 'Patients', 'doctor-ak-portal' ),
	'receptionist' => __( 'Receptionists', 'doctor-ak-portal' ),
);
$dak_list_noun       = isset( $dak_list_nouns[ $section ] ) ? $dak_list_nouns[ $section ] : __( 'Doctors', 'doctor-ak-portal' );

// For the Weekly Hours step's pre-fill (see doctor-ak-onboarding-sessions.js)
// — one entry per already-aligned clinic, keyed by clinic_location_id so
// JS can look a clinic's existing row id/sessions up the moment its chip
// renders.
$dak_editing_clinics_by_location_id = array();

foreach ( $editing_clinics as $dak_editing_clinic ) {
	$dak_editing_clinics_by_location_id[ $dak_editing_clinic['clinic_location_id'] ] = array(
		'id'       => $dak_editing_clinic['id'],
		'sessions' => $dak_editing_clinic['sessions'],
	);
}

$dak_editing_clinic_location_ids = wp_list_pluck( $editing_clinics, 'clinic_location_id' );

$editing_video_price = isset( $editing_video_price ) ? $editing_video_price : '';

// For the Weekly Hours step's video sessions card (see
// doctor-ak-onboarding-sessions.js) — this doctor's single existing video
// clinic row (id + sessions), or null when they don't have one yet.
$dak_editing_video_clinic_for_js = $editing_video_clinic ? array(
	'id'       => $editing_video_clinic['id'],
	'sessions' => $editing_video_clinic['sessions'],
) : null;

/*
 * Doctor form only: each step is a collapsible section. The heading holds
 * one button (badge, title, description, a live summary filled in by
 * doctor-ak-doctor-form-sections.js, and a chevron) that shows or hides
 * the step's body. Without JS every body stays open.
 */
$dak_step_open = function ( $key, $number, $title, $desc ) {
	$body_id = 'dak-doctor-step-' . $key;
	?>
	<div class="dak-onboarding-step" data-dak-step="<?php echo esc_attr( $key ); ?>">
		<h2 class="dak-onboarding-step-heading">
			<button type="button" class="dak-onboarding-step-header dak-onboarding-step-toggle" aria-expanded="true" aria-controls="<?php echo esc_attr( $body_id ); ?>" data-dak-step-toggle>
				<span class="dak-onboarding-step-badge" aria-hidden="true"><?php echo esc_html( $number ); ?></span>
				<span class="dak-onboarding-step-text">
					<span class="dak-onboarding-step-title"><?php echo esc_html( $title ); ?></span>
					<span class="dak-onboarding-step-desc"><?php echo esc_html( $desc ); ?></span>
				</span>
				<span class="dak-onboarding-step-summary" data-dak-step-summary aria-live="polite"></span>
				<span class="dak-onboarding-step-chevron" aria-hidden="true"><svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7.5l5 5 5-5"/></svg></span>
			</button>
		</h2>
		<div class="dak-onboarding-step-body" id="<?php echo esc_attr( $body_id ); ?>">
	<?php
};

$dak_step_close = function () {
	echo "\t\t</div>\n\t</div>\n";
};

$dak_password_field = function () use ( $dak_is_editing ) {
	?>
	<div class="dak-field" id="dak-admin-user-password-field">
		<label for="dak-admin-user-password"><?php echo esc_html( $dak_is_editing ? __( 'New Password', 'doctor-ak-portal' ) : __( 'Password', 'doctor-ak-portal' ) ); ?></label>
		<input type="password" id="dak-admin-user-password" name="password" autocomplete="new-password">
		<span class="dak-field-hint"><?php echo $dak_is_editing ? esc_html__( 'Leave blank to keep the current password.', 'doctor-ak-portal' ) : esc_html__( 'Leave blank to auto-generate a password.', 'doctor-ak-portal' ); ?></span>
		<span class="dak-field-error" data-field="password"></span>
	</div>
	<?php
};
?>
<div class="dak-dashboard-greeting dak-admin-users-header">
	<div>
		<a class="dak-back-link" href="<?php echo esc_url( $list_url ); ?>">
			&larr;
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: "Doctors", "Patients", or "Receptionists". */
					__( 'Back to %s', 'doctor-ak-portal' ),
					$dak_list_noun
				)
			);
			?>
		</a>
		<h1>
			<?php
			echo esc_html(
				$dak_is_editing
					/* translators: %s: "Doctor" or "Patient". */
					? sprintf( __( 'Edit %s', 'doctor-ak-portal' ), $dak_noun )
					/* translators: %s: "Doctor" or "Patient". */
					: sprintf( __( 'Add %s', 'doctor-ak-portal' ), $dak_noun )
			);
			?>
		</h1>
	</div>
</div>

<div class="dak-alert dak-alert-error dak-hidden" id="dak-admin-user-modal-general-error" role="alert"></div>

<section class="dak-dashboard-card dak-admin-user-form-card">
	<form id="dak-admin-user-form" novalidate data-list-url="<?php echo esc_url( $list_url ); ?>">
		<input type="hidden" name="user_id" id="dak-admin-user-id" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['id'] : 0 ); ?>">
		<input type="hidden" name="role" id="dak-admin-user-role" value="<?php echo esc_attr( $role ); ?>">
		<input type="hidden" name="profile_picture_id" id="dak-admin-user-picture-id" value="0">

		<?php if ( $dak_is_doctor_form ) : ?>
			<div class="dak-form-sections-bar" data-dak-sections-bar hidden>
				<span class="dak-form-sections-bar-hint"><?php esc_html_e( 'Open a section to edit it. Changes in closed sections are kept and saved too.', 'doctor-ak-portal' ); ?></span>
				<span class="dak-form-sections-bar-actions">
					<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-sections-all="open"><?php esc_html_e( 'Expand all', 'doctor-ak-portal' ); ?></button>
					<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-sections-all="close"><?php esc_html_e( 'Collapse all', 'doctor-ak-portal' ); ?></button>
				</span>
			</div>
			<?php $dak_step_open( 'account', '1', __( 'Account & Photo', 'doctor-ak-portal' ), __( 'Name, login email, password and profile photo.', 'doctor-ak-portal' ) ); ?>
		<?php endif; ?>

		<div class="dak-field">
			<span class="dak-field-label"><?php esc_html_e( 'Profile Picture', 'doctor-ak-portal' ); ?></span>
			<div class="dak-upload-control">
				<div class="dak-upload-preview" id="dak-admin-user-picture-preview">
					<?php if ( $dak_is_editing && '' !== $editing_user['avatar_url'] ) : ?>
						<img src="<?php echo esc_url( $editing_user['avatar_url'] ); ?>" alt="">
					<?php else : ?>
						<span class="dak-upload-placeholder" title="<?php esc_attr_e( 'No photo selected', 'doctor-ak-portal' ); ?>"><svg viewBox="0 0 20 20" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="7" r="3.2"/><path d="M4 17c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5"/></svg><span class="dak-visually-hidden"><?php esc_html_e( 'No photo selected', 'doctor-ak-portal' ); ?></span></span>
					<?php endif; ?>
				</div>
				<label class="dak-button dak-button-secondary" for="dak-admin-user-picture-input"><?php esc_html_e( 'Upload Photo', 'doctor-ak-portal' ); ?></label>
				<input type="file" id="dak-admin-user-picture-input" accept="image/jpeg,image/png,image/webp" class="dak-visually-hidden">
				<span class="dak-upload-status" id="dak-admin-user-picture-status"></span>
			</div>
		</div>

		<div class="dak-field-row">
			<div class="dak-field">
				<label for="dak-admin-user-first-name"><?php esc_html_e( 'First Name', 'doctor-ak-portal' ); ?></label>
				<input type="text" id="dak-admin-user-first-name" name="first_name" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['first_name'] : '' ); ?>" required>
				<span class="dak-field-error" data-field="first_name"></span>
			</div>
			<div class="dak-field">
				<label for="dak-admin-user-last-name"><?php esc_html_e( 'Last Name', 'doctor-ak-portal' ); ?></label>
				<input type="text" id="dak-admin-user-last-name" name="last_name" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['last_name'] : '' ); ?>">
				<span class="dak-field-error" data-field="last_name"></span>
			</div>
		</div>

		<div class="dak-field">
			<label for="dak-admin-user-email"><?php esc_html_e( 'Email Address', 'doctor-ak-portal' ); ?></label>
			<input type="email" id="dak-admin-user-email" name="email" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['email'] : '' ); ?>" required autocomplete="off">
			<span class="dak-field-error" data-field="email"></span>
		</div>

		<?php if ( $dak_is_doctor_form ) : ?>

			<?php
			$dak_password_field();
			$dak_step_close();
			$dak_step_open( 'details', '2', __( 'Doctor Details', 'doctor-ak-portal' ), __( 'Qualifications, location, and specialization shown on their public profile.', 'doctor-ak-portal' ) );
			?>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-admin-user-qualification"><?php esc_html_e( 'Qualification', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-admin-user-qualification" name="qualification" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['qualification'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. MBBS, FCPS (Gastroenterology)', 'doctor-ak-portal' ); ?>" required>
					<span class="dak-field-error" data-field="qualification"></span>
				</div>
				<div class="dak-field">
					<label for="dak-admin-user-years-experience"><?php esc_html_e( 'Years of Experience', 'doctor-ak-portal' ); ?></label>
					<input type="number" min="0" max="80" id="dak-admin-user-years-experience" name="years_experience" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['years_experience'] : '' ); ?>" required>
					<span class="dak-field-error" data-field="years_experience"></span>
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-admin-user-gender"><?php esc_html_e( 'Gender', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-user-gender" name="gender">
								<option value=""><?php esc_html_e( 'Select gender', 'doctor-ak-portal' ); ?></option>
								<?php foreach ( \DoctorAKPortal\Includes\Doctor_Gender::get_all() as $dak_gender_slug => $dak_gender_label ) : ?>
									<option value="<?php echo esc_attr( $dak_gender_slug ); ?>" <?php selected( $dak_is_editing ? $editing_user['gender'] : '', $dak_gender_slug ); ?>><?php echo esc_html( $dak_gender_label ); ?></option>
								<?php endforeach; ?>
							</select>
				<span class="dak-field-error" data-field="gender"></span>
			</div>

			<div class="dak-field">
				<label for="dak-admin-user-doctor-phone-code"><?php esc_html_e( 'Phone Number (optional)', 'doctor-ak-portal' ); ?></label>
				<?php
				$dak_admin_doctor_phone_parts = \DoctorAKPortal\Includes\Phone::split( $dak_is_editing ? $editing_user['phone'] : '' );
				echo ( new \DoctorAKPortal\Includes\Template_Loader() )->get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its own output.
					'partials/phone-field.php',
					array(
						'id_prefix' => 'dak-admin-user-doctor-phone',
						'dial_code' => $dak_admin_doctor_phone_parts['dial_code'],
						'number'    => $dak_admin_doctor_phone_parts['number'],
						'required'  => false,
					)
				);
				?>
				<span class="dak-field-error" data-field="phone_number"></span>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-admin-user-country"><?php esc_html_e( 'Country', 'doctor-ak-portal' ); ?></label>
					<select id="dak-admin-user-country" name="country" data-current="<?php echo esc_attr( $dak_is_editing ? $editing_user['country'] : '' ); ?>" required></select>
					<span class="dak-field-error" data-field="country"></span>
				</div>
				<div class="dak-field">
					<label for="dak-admin-user-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
					<select id="dak-admin-user-city" name="city" data-current="<?php echo esc_attr( $dak_is_editing ? $editing_user['city'] : '' ); ?>" required></select>
					<span class="dak-field-error" data-field="city"></span>
				</div>
				<div class="dak-field">
					<label for="dak-admin-user-area"><?php esc_html_e( 'Area', 'doctor-ak-portal' ); ?></label>
					<select id="dak-admin-user-area" name="area" data-current="<?php echo esc_attr( $dak_is_editing ? $editing_user['area'] : '' ); ?>" required></select>
					<span class="dak-field-error" data-field="area"></span>
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-admin-user-specializations"><?php esc_html_e( 'Specialization', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-user-specializations" name="specializations[]" multiple required>
					<?php foreach ( $specializations as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $dak_is_editing && in_array( $slug, $editing_user['specializations'], true ), true ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
					<?php if ( $dak_is_editing ) : ?>
						<?php foreach ( $editing_user['specializations'] as $dak_existing_value ) : ?>
							<?php if ( ! isset( $specializations[ $dak_existing_value ] ) ) : ?>
								<option value="<?php echo esc_attr( $dak_existing_value ); ?>" selected><?php echo esc_html( $dak_existing_value ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
				<p class="dak-field-hint"><?php esc_html_e( "Not in the list? Type it and press Tab or Enter to add it as a custom specialization.", 'doctor-ak-portal' ); ?></p>
				<span class="dak-field-error" data-field="specializations"></span>
			</div>

			<div class="dak-field">
				<label for="dak-admin-user-short-description"><?php esc_html_e( 'Short Description', 'doctor-ak-portal' ); ?></label>
				<textarea id="dak-admin-user-short-description" name="short_description" rows="3" placeholder="<?php esc_attr_e( 'e.g. Compassionate primary care with 12+ years of experience', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $dak_is_editing ? $editing_user['short_description'] : '' ); ?></textarea>
				<p class="dak-field-hint"><?php esc_html_e( 'A tagline shown on the doctor\'s public profile.', 'doctor-ak-portal' ); ?></p>
				<span class="dak-field-error" data-field="short_description"></span>
			</div>

			<?php $dak_admin_user_current_keywords = $dak_is_editing ? (array) $editing_user['keywords'] : array(); ?>
			<div class="dak-field">
				<label for="dak-admin-user-keywords"><?php esc_html_e( 'Keywords', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-user-keywords" name="keywords[]" multiple>
					<?php foreach ( $keywords as $dak_keyword ) : ?>
						<option value="<?php echo esc_attr( $dak_keyword ); ?>" <?php selected( in_array( $dak_keyword, $dak_admin_user_current_keywords, true ), true ); ?>><?php echo esc_html( $dak_keyword ); ?></option>
					<?php endforeach; ?>
					<?php foreach ( $dak_admin_user_current_keywords as $dak_keyword ) : ?>
						<?php if ( ! in_array( $dak_keyword, $keywords, true ) ) : ?>
							<option value="<?php echo esc_attr( $dak_keyword ); ?>" selected><?php echo esc_html( $dak_keyword ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
				<p class="dak-field-hint"><?php esc_html_e( 'Procedures or conditions patients might search for, e.g. "Colonoscopy", "Gallbladder Removal". Type one and press Enter to add it — new keywords become suggestions for other doctors too.', 'doctor-ak-portal' ); ?></p>
				<span class="dak-field-error" data-field="keywords"></span>
			</div>

			<div class="dak-field">
				<label for="dak-admin-user-expertise"><?php esc_html_e( 'Other Expertise', 'doctor-ak-portal' ); ?></label>
				<?php $dak_admin_user_expertise = $dak_is_editing ? $editing_user['expertise'] : ''; ?>
				<div class="dak-rich-text" data-rich-text>
					<?php echo \DoctorAKPortal\Includes\Rich_Text::toolbar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapes its own output. ?>
					<div
						id="dak-admin-user-expertise"
						class="dak-rich-text-editor"
						contenteditable="true"
						role="textbox"
						aria-multiline="true"
						aria-label="<?php esc_attr_e( 'Other Expertise', 'doctor-ak-portal' ); ?>"
						data-placeholder="<?php esc_attr_e( 'Any additional skills, procedures, or areas of interest not covered above (optional).', 'doctor-ak-portal' ); ?>"
					><?php echo wp_kses_post( $dak_admin_user_expertise ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() output; pre-fills the editor with the doctor's existing (already-sanitized) formatted content. ?></div>
					<input type="hidden" name="expertise" value="<?php echo esc_attr( $dak_admin_user_expertise ); ?>" data-rich-text-value>
				</div>
				<span class="dak-field-error" data-field="expertise"></span>
			</div>

			<div class="dak-field">
				<span class="dak-field-label"><?php esc_html_e( 'Awards & Recognition', 'doctor-ak-portal' ); ?></span>
				<div class="dak-awards-editor" data-awards-editor>
					<div class="dak-awards-rows" data-awards-rows>
						<?php foreach ( ( $dak_is_editing ? $editing_user['awards'] : array() ) as $award ) : ?>
							<div class="dak-awards-row" data-awards-row>
								<input type="text" name="award_title[]" placeholder="<?php esc_attr_e( 'Award title', 'doctor-ak-portal' ); ?>" value="<?php echo esc_attr( $award['title'] ); ?>">
								<input type="number" name="award_year[]" placeholder="<?php esc_attr_e( 'Year', 'doctor-ak-portal' ); ?>" min="1950" max="<?php echo esc_attr( gmdate( 'Y' ) + 1 ); ?>" value="<?php echo esc_attr( $award['year'] ); ?>">
								<button type="button" class="dak-awards-remove" data-awards-remove-row aria-label="<?php esc_attr_e( 'Remove award', 'doctor-ak-portal' ); ?>">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-awards-add-row>
						<?php esc_html_e( '+ Add Award', 'doctor-ak-portal' ); ?>
					</button>
				</div>
				<span class="dak-field-error" data-field="awards"></span>
			</div>

			<div class="dak-field dak-field-inline">
				<label class="dak-checkbox">
					<input type="checkbox" id="dak-admin-user-video-consultation-allowed" name="video_consultation_allowed" value="1" <?php checked( ! $dak_is_editing || $editing_user['video_consultation_allowed'] ); ?>>
					<span><?php esc_html_e( 'Allow this doctor to offer video consultations', 'doctor-ak-portal' ); ?></span>
				</label>
				<p class="dak-field-hint"><?php esc_html_e( "When off, this doctor can't be booked for a video consultation, even if they've set up a video clinic schedule.", 'doctor-ak-portal' ); ?></p>
			</div>

			<?php
			$dak_step_close();
			$dak_step_open( 'hours', '3', __( 'Clinics & Weekly Hours', 'doctor-ak-portal' ), __( 'Pick which clinics this doctor practices at, then set the hours patients can book at each.', 'doctor-ak-portal' ) );
			?>

			<div class="dak-field">
				<label for="dak-admin-user-clinic-locations"><?php esc_html_e( 'Clinics', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-user-clinic-locations" name="clinic_location_ids[]" multiple>
					<?php foreach ( $clinic_locations as $clinic_location ) : ?>
						<option value="<?php echo esc_attr( $clinic_location['id'] ); ?>" <?php selected( in_array( $clinic_location['id'], $dak_editing_clinic_location_ids, true ) ); ?>><?php echo esc_html( \DoctorAKPortal\Includes\Clinic_Locations::option_label( $clinic_location ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="dak-field-error" data-field="clinic_location_ids"></span>
				<?php if ( empty( $clinic_locations ) ) : ?>
					<p class="dak-field-hint"><?php esc_html_e( 'No clinics added yet — add one first from the admin "Clinic" section.', 'doctor-ak-portal' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="dak-field" id="dak-admin-user-sessions-section">
				<span class="dak-field-label"><?php esc_html_e( 'Weekly Hours', 'doctor-ak-portal' ); ?></span>
				<p class="dak-field-hint" id="dak-admin-user-sessions-empty"><?php esc_html_e( 'Pick a clinic above to set its hours here.', 'doctor-ak-portal' ); ?></p>
				<div id="dak-admin-user-sessions-groups" data-existing="<?php echo esc_attr( wp_json_encode( $dak_editing_clinics_by_location_id ) ); ?>"></div>
				<span class="dak-field-error" data-field="clinic_sessions"></span>
			</div>

			<div class="dak-field" id="dak-admin-user-video-sessions-section">
				<span class="dak-field-label"><?php esc_html_e( 'Video Consultation Hours', 'doctor-ak-portal' ); ?></span>
				<p class="dak-field-hint"><?php esc_html_e( 'Weekly hours patients can book this doctor for an online video consultation.', 'doctor-ak-portal' ); ?></p>
				<div id="dak-admin-user-video-sessions-group" data-existing="<?php echo esc_attr( wp_json_encode( $dak_editing_video_clinic_for_js ) ); ?>"></div>
				<span class="dak-field-error" data-field="video_sessions"></span>
			</div>

			<?php
			$dak_step_close();
			$dak_step_open( 'services', '4', __( 'Services', 'doctor-ak-portal' ), __( 'What patients can book and pay for — add as many as this doctor offers.', 'doctor-ak-portal' ) );
			?>

			<?php
			// Every doctor has an "OPD Consultation" service by default: the
			// doctor's existing one when editing (matched by name), otherwise a
			// new row. It's always listed first, can't be renamed or removed
			// here, and Admin_User_Handler adds it if it's ever missing.
			$dak_opd_service    = null;
			$dak_other_services = array();

			foreach ( $editing_services as $dak_candidate_service ) {
				if ( null === $dak_opd_service && \DoctorAKPortal\Includes\Services::is_default_opd( $dak_candidate_service['name'] ) ) {
					$dak_opd_service = $dak_candidate_service;
				} else {
					$dak_other_services[] = $dak_candidate_service;
				}
			}

			$dak_opd_key = $dak_opd_service ? $dak_opd_service['id'] : 'opd';

			// Doctor's share (%) per service — a service with no share of its
			// own yet shows the doctor's current default (see
			// Revenue_Split::service_share_percent()), so every row shows the
			// percentage actually in effect.
			$dak_default_share = $dak_is_editing ? (float) $editing_user['doctor_share_percent'] : \DoctorAKPortal\Includes\Revenue_Split::DEFAULT_DOCTOR_SHARE_PERCENT;
			$dak_share_value   = function ( $service ) use ( $dak_default_share ) {
				$percent = $service && null !== $service['doctor_share_percent'] ? $service['doctor_share_percent'] : $dak_default_share;

				return rtrim( rtrim( number_format( (float) $percent, 2, '.', '' ), '0' ), '.' );
			};
			$dak_video_share   = rtrim( rtrim( number_format( $dak_is_editing ? (float) $editing_user['video_share_percent'] : $dak_default_share, 2, '.', '' ), '0' ), '.' );
			?>
			<div class="dak-field">
				<div class="dak-services-editor" data-services-editor data-categories="<?php echo esc_attr( wp_json_encode( $service_categories ) ); ?>" data-clinic-select-id="dak-admin-user-clinic-locations" data-default-share="<?php echo esc_attr( $dak_share_value( null ) ); ?>">
					<div class="dak-services-row-header" data-services-row-header>
						<span><?php esc_html_e( 'Service Name', 'doctor-ak-portal' ); ?></span>
						<span><?php esc_html_e( 'Category', 'doctor-ak-portal' ); ?></span>
						<span><?php esc_html_e( 'Charge (PKR)', 'doctor-ak-portal' ); ?></span>
						<span><?php esc_html_e( 'Duration (min)', 'doctor-ak-portal' ); ?></span>
						<span><?php esc_html_e( 'Doctor Share (%)', 'doctor-ak-portal' ); ?></span>
						<span><?php esc_html_e( 'Clinics & shares', 'doctor-ak-portal' ); ?></span>
						<span></span>
					</div>
					<div class="dak-services-rows" data-services-rows>
						<div class="dak-services-row is-default" data-services-row data-services-default="opd" data-row-key="<?php echo esc_attr( $dak_opd_key ); ?>" data-checked-clinic-ids="<?php echo esc_attr( $dak_opd_service ? implode( ',', array_keys( $dak_opd_service['clinic_charges'] ) ) : '' ); ?>" data-clinic-shares="<?php echo esc_attr( wp_json_encode( (object) ( $dak_opd_service ? $dak_opd_service['clinic_shares'] : array() ) ) ); ?>">
							<div class="dak-services-row-fields">
								<input type="hidden" name="service_id[]" value="<?php echo esc_attr( $dak_opd_service ? $dak_opd_service['id'] : 0 ); ?>">
								<input type="hidden" name="service_row_key[]" value="<?php echo esc_attr( $dak_opd_key ); ?>">
								<input type="text" name="service_name[]" value="<?php echo esc_attr( $dak_opd_service ? $dak_opd_service['name'] : \DoctorAKPortal\Includes\Services::DEFAULT_OPD_NAME ); ?>" readonly aria-label="<?php esc_attr_e( 'Service name (default)', 'doctor-ak-portal' ); ?>">
								<select name="service_category[]" aria-label="<?php esc_attr_e( 'OPD Consultation category', 'doctor-ak-portal' ); ?>">
									<option value=""><?php esc_html_e( 'No category', 'doctor-ak-portal' ); ?></option>
									<?php foreach ( $service_categories as $dak_service_cat_slug => $dak_service_cat_label ) : ?>
										<option value="<?php echo esc_attr( $dak_service_cat_slug ); ?>" <?php selected( $dak_opd_service ? $dak_opd_service['category'] : '', $dak_service_cat_slug ); ?>><?php echo esc_html( $dak_service_cat_label ); ?></option>
									<?php endforeach; ?>
								</select>
								<input type="number" name="service_charge[]" value="<?php echo esc_attr( $dak_opd_service ? $dak_opd_service['base_charge'] : '' ); ?>" min="0" step="0.01" placeholder="0" aria-label="<?php esc_attr_e( 'OPD Consultation charge (PKR)', 'doctor-ak-portal' ); ?>">
								<input type="number" name="service_duration_minutes[]" value="<?php echo esc_attr( $dak_opd_service ? $dak_opd_service['duration_minutes'] : '' ); ?>" min="0" max="480" placeholder="0" aria-label="<?php esc_attr_e( 'OPD Consultation duration (minutes)', 'doctor-ak-portal' ); ?>">
								<input type="number" name="service_share_percent[]" value="<?php echo esc_attr( $dak_share_value( $dak_opd_service ) ); ?>" min="0" max="100" step="0.01" placeholder="%" aria-label="<?php esc_attr_e( "OPD Consultation doctor's share (%)", 'doctor-ak-portal' ); ?>">
								<span class="dak-services-clinics-cell" data-services-clinics-cell></span>
								<span class="dak-services-default-badge"><?php esc_html_e( 'Default', 'doctor-ak-portal' ); ?></span>
							</div>
							<div class="dak-services-row-clinics dak-hidden" data-services-row-clinics></div>
						</div>

						<?php // Video isn't a Services row — this edits the doctor's video fee (Video_Pricing); shown only while video consultations are allowed. ?>
						<div class="dak-services-video-row" data-services-video-row data-toggle-checkbox="dak-admin-user-video-consultation-allowed">
							<div class="dak-services-row-fields">
								<input type="text" value="<?php esc_attr_e( 'Video Consultation', 'doctor-ak-portal' ); ?>" readonly tabindex="-1" aria-hidden="true">
								<span class="dak-services-video-note"><?php esc_html_e( 'Online', 'doctor-ak-portal' ); ?></span>
								<input type="number" name="video_price" value="<?php echo esc_attr( '' !== $editing_video_price && (float) $editing_video_price > 0 ? $editing_video_price : '' ); ?>" min="0" step="0.01" placeholder="0" aria-label="<?php esc_attr_e( 'Video consultation fee (PKR)', 'doctor-ak-portal' ); ?>">
								<span class="dak-services-video-note"><?php esc_html_e( 'Hours: see step 3', 'doctor-ak-portal' ); ?></span>
								<input type="number" name="video_share_percent" value="<?php echo esc_attr( $dak_video_share ); ?>" min="0" max="100" step="0.01" placeholder="%" aria-label="<?php esc_attr_e( "Video consultation doctor's share (%)", 'doctor-ak-portal' ); ?>">
								<span class="dak-services-video-note"><?php esc_html_e( 'Online only', 'doctor-ak-portal' ); ?></span>
								<span class="dak-services-default-badge"><?php esc_html_e( 'Default', 'doctor-ak-portal' ); ?></span>
							</div>
							<p class="dak-field-hint"><?php esc_html_e( "Video consultation fee and the doctor's share of it. Discounts and booking rules are set in the Video Consultation section.", 'doctor-ak-portal' ); ?></p>
							<span class="dak-field-error" data-field="video_price"></span>
						</div>

						<?php foreach ( $dak_other_services as $dak_editing_service ) : ?>
							<div class="dak-services-row" data-services-row data-row-key="<?php echo esc_attr( $dak_editing_service['id'] ); ?>" data-checked-clinic-ids="<?php echo esc_attr( implode( ',', array_keys( $dak_editing_service['clinic_charges'] ) ) ); ?>" data-clinic-shares="<?php echo esc_attr( wp_json_encode( (object) $dak_editing_service['clinic_shares'] ) ); ?>">
								<div class="dak-services-row-fields">
									<input type="hidden" name="service_id[]" value="<?php echo esc_attr( $dak_editing_service['id'] ); ?>">
									<input type="hidden" name="service_row_key[]" value="<?php echo esc_attr( $dak_editing_service['id'] ); ?>">
									<input type="text" name="service_name[]" value="<?php echo esc_attr( $dak_editing_service['name'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. OPD Consultation', 'doctor-ak-portal' ); ?>">
									<select name="service_category[]">
										<option value=""><?php esc_html_e( 'No category', 'doctor-ak-portal' ); ?></option>
										<?php foreach ( $service_categories as $dak_service_cat_slug => $dak_service_cat_label ) : ?>
											<option value="<?php echo esc_attr( $dak_service_cat_slug ); ?>" <?php selected( $dak_editing_service['category'], $dak_service_cat_slug ); ?>><?php echo esc_html( $dak_service_cat_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<input type="number" name="service_charge[]" value="<?php echo esc_attr( $dak_editing_service['base_charge'] ); ?>" min="0" step="0.01">
									<input type="number" name="service_duration_minutes[]" value="<?php echo esc_attr( $dak_editing_service['duration_minutes'] ); ?>" min="0" max="480">
									<input type="number" name="service_share_percent[]" value="<?php echo esc_attr( $dak_share_value( $dak_editing_service ) ); ?>" min="0" max="100" step="0.01" placeholder="%" aria-label="<?php esc_attr_e( "Doctor's share (%)", 'doctor-ak-portal' ); ?>">
									<span class="dak-services-clinics-cell" data-services-clinics-cell></span>
									<button type="button" class="dak-services-remove" data-services-remove-row aria-label="<?php esc_attr_e( 'Remove service', 'doctor-ak-portal' ); ?>" title="<?php esc_attr_e( 'Removes it from this form only — this existing service stays as-is unless you delete it from the Services section.', 'doctor-ak-portal' ); ?>">&times;</button>
								</div>
								<div class="dak-services-row-clinics dak-hidden" data-services-row-clinics></div>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-services-add-row>
						<?php esc_html_e( '+ Add Service', 'doctor-ak-portal' ); ?>
					</button>
				</div>
				<details class="dak-services-help">
					<summary><?php esc_html_e( 'How services, clinics and shares work', 'doctor-ak-portal' ); ?></summary>
					<ul>
						<li><?php esc_html_e( 'OPD Consultation is added for every doctor, and Video Consultation too when video consultations are allowed. Add any other services with “+ Add Service” — more can also be added later from the admin "Services" section.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Removing a row here only skips it on Save; delete a service permanently from the Services section.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Clinics: open a service’s clinic list to offer it only at specific clinics — leave all unchecked to offer it at every clinic this doctor practices at.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Doctor Share (%) is the part of each payment for that service the doctor keeps; the clinic keeps the rest. To use a different share at one clinic (e.g. OPD 60% at one clinic, 50% at another), fill in that clinic’s share — leave it blank to use the service’s Doctor Share.', 'doctor-ak-portal' ); ?></li>
					</ul>
				</details>
				<span class="dak-field-error" data-field="services"></span>
			</div>

			<?php $dak_step_close(); ?>

		<?php else : ?>

			<div class="dak-field">
				<label for="dak-admin-user-phone-code"><?php esc_html_e( 'Phone Number', 'doctor-ak-portal' ); ?> <span class="dak-required">*</span></label>
				<?php
				$dak_admin_phone_parts = \DoctorAKPortal\Includes\Phone::split( $dak_is_editing ? $editing_user['phone'] : '' );
				echo ( new \DoctorAKPortal\Includes\Template_Loader() )->get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its own output.
					'partials/phone-field.php',
					array(
						'id_prefix' => 'dak-admin-user-phone',
						'dial_code' => $dak_admin_phone_parts['dial_code'],
						'number'    => $dak_admin_phone_parts['number'],
						'required'  => true,
					)
				);
				?>
				<span class="dak-field-error" data-field="phone_number"></span>
			</div>

			<?php if ( 'patients' === $section ) : ?>
				<div class="dak-field">
					<label for="dak-admin-user-clinic-location"><?php esc_html_e( 'Home Clinic', 'doctor-ak-portal' ); ?></label>
					<select id="dak-admin-user-clinic-location" name="clinic_location_id" class="dak-select-searchable" data-placeholder="<?php esc_attr_e( 'Search clinics…', 'doctor-ak-portal' ); ?>" required>
						<option value=""><?php esc_html_e( 'Select a clinic…', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $clinic_locations as $clinic_location ) : ?>
							<option value="<?php echo esc_attr( $clinic_location['id'] ); ?>" <?php selected( $dak_is_editing ? (int) $editing_user['clinic_location_id'] : 0, $clinic_location['id'] ); ?>>
								<?php echo esc_html( \DoctorAKPortal\Includes\Clinic_Locations::option_label( $clinic_location ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="dak-field-hint"><?php esc_html_e( 'The clinic this patient is registered under. Does not apply to video consultations.', 'doctor-ak-portal' ); ?></p>
					<span class="dak-field-error" data-field="clinic_location_id"></span>
					<?php if ( empty( $clinic_locations ) ) : ?>
						<p class="dak-field-hint"><?php esc_html_e( 'No clinics added yet — add one first from the admin "Clinic" section.', 'doctor-ak-portal' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="dak-field">
					<label for="dak-admin-user-dob"><?php esc_html_e( 'Date of Birth', 'doctor-ak-portal' ); ?> <span class="dak-required">*</span></label>
					<input type="date" id="dak-admin-user-dob" name="date_of_birth" max="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( $dak_is_editing ? $editing_user['date_of_birth'] : '' ); ?>" required>
					<p class="dak-field-hint"><?php esc_html_e( 'Used to show the patient\'s age on their appointments.', 'doctor-ak-portal' ); ?></p>
					<span class="dak-field-error" data-field="date_of_birth"></span>
				</div>
			<?php endif; ?>

			<?php if ( 'receptionist' === $section ) : ?>
				<div class="dak-field">
					<label for="dak-admin-user-clinic-locations"><?php esc_html_e( 'Assigned Clinics', 'doctor-ak-portal' ); ?></label>
					<select id="dak-admin-user-clinic-locations" name="clinic_location_ids[]" multiple>
						<?php foreach ( $clinic_locations as $clinic_location ) : ?>
							<option value="<?php echo esc_attr( $clinic_location['id'] ); ?>" <?php selected( $dak_is_editing && in_array( $clinic_location['id'], $editing_user['receptionist_clinic_location_ids'], true ), true ); ?>>
								<?php echo esc_html( \DoctorAKPortal\Includes\Clinic_Locations::option_label( $clinic_location ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( ! empty( $clinic_locations ) ) : ?>
						<div class="dak-clinic-tools" data-dak-clinic-tools="dak-admin-user-clinic-locations">
							<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-clinic-tool="all"><?php esc_html_e( 'Select all', 'doctor-ak-portal' ); ?></button>
							<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-clinic-tool="none"><?php esc_html_e( 'Clear', 'doctor-ak-portal' ); ?></button>
							<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-clinic-tool="copy"><?php esc_html_e( 'Copy clinics', 'doctor-ak-portal' ); ?></button>
							<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-dak-clinic-tool="paste"><?php esc_html_e( 'Paste clinics', 'doctor-ak-portal' ); ?></button>
							<span class="dak-clinic-tools-status" data-dak-clinic-tools-status role="status" aria-live="polite"></span>
						</div>
					<?php endif; ?>
					<p class="dak-field-hint"><?php esc_html_e( 'Limits which clinics\' appointments/notifications this receptionist sees. Leave empty for front-desk access to every clinic. "Copy clinics" remembers this selection in this browser so you can "Paste clinics" into another account.', 'doctor-ak-portal' ); ?></p>
					<span class="dak-field-error" data-field="clinic_location_ids"></span>
					<?php if ( empty( $clinic_locations ) ) : ?>
						<p class="dak-field-hint"><?php esc_html_e( 'No clinics added yet — add one first from the admin "Clinic" section.', 'doctor-ak-portal' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php $dak_password_field(); ?>

		<?php endif; ?>

		<div class="dak-admin-user-form-actions">
			<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
			<button type="submit" class="dak-button dak-button-primary" id="dak-admin-user-submit">
				<span class="dak-button-label"><?php esc_html_e( 'Save', 'doctor-ak-portal' ); ?></span>
			</button>
		</div>
	</form>
</section>

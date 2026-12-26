<?php
/**
 * Template: Admin "Add/Edit Clinic" modal for the "Clinic" master list —
 * Country/City/Area (cascading, from Locations::get_all()) plus Name/
 * Address/Phone/Email, via Clinic_Location_Handler's admin AJAX endpoints.
 *
 * @package DoctorAKPortal\Templates
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dak-portal dak-modal" id="dak-admin-clinic-location-modal" aria-hidden="true">
	<div class="dak-modal-overlay" data-dak-admin-clinic-location-modal-close></div>

	<div class="dak-modal-dialog dak-modal-dialog-form" role="dialog" aria-modal="true" aria-labelledby="dak-admin-clinic-location-modal-title">

		<div class="dak-modal-header">
			<h2 id="dak-admin-clinic-location-modal-title"><?php esc_html_e( 'Add Clinic', 'doctor-ak-portal' ); ?></h2>
			<button type="button" class="dak-modal-close" data-dak-admin-clinic-location-modal-close aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>
		</div>

		<div class="dak-modal-body">

		<div class="dak-alert dak-alert-error dak-hidden" id="dak-admin-clinic-location-general-error" role="alert"></div>

		<input type="hidden" id="dak-admin-clinic-location-id" value="0">

		<div class="dak-field">
			<label for="dak-admin-clinic-location-name"><?php esc_html_e( 'Clinic Name', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-admin-clinic-location-name" placeholder="<?php esc_attr_e( 'e.g. Chughtai Lab', 'doctor-ak-portal' ); ?>">
			<span class="dak-field-error" data-field="name"></span>
		</div>

		<div class="dak-field">
			<label for="dak-admin-clinic-location-logo"><?php esc_html_e( 'Logo (optional)', 'doctor-ak-portal' ); ?></label>
			<input type="hidden" id="dak-admin-clinic-location-logo-id" value="">
			<div class="dak-service-portfolio-image-picker dak-clinic-logo-picker">
				<span class="dak-avatar dak-avatar-lg">
					<img id="dak-admin-clinic-location-logo-preview" src="" alt="" class="dak-hidden">
				</span>
				<input type="file" id="dak-admin-clinic-location-logo" accept="image/jpeg,image/png,image/webp">
				<button type="button" class="dak-text-action dak-hidden" id="dak-admin-clinic-location-logo-remove"><?php esc_html_e( 'Remove logo', 'doctor-ak-portal' ); ?></button>
			</div>
			<p class="dak-field-hint"><?php esc_html_e( 'Shown with the clinic’s name on the website: the home page, the clinics list and the clinic’s own page. JPG, PNG or WebP, up to 5 MB. A square logo looks best.', 'doctor-ak-portal' ); ?></p>
			<span class="dak-field-error" data-field="logo"></span>
		</div>

		<div class="dak-field-row">
			<div class="dak-field">
				<label for="dak-admin-clinic-location-country"><?php esc_html_e( 'Country', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-clinic-location-country"></select>
				<span class="dak-field-error" data-field="country"></span>
			</div>
			<div class="dak-field">
				<label for="dak-admin-clinic-location-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-clinic-location-city"></select>
				<span class="dak-field-error" data-field="city"></span>
			</div>
			<div class="dak-field">
				<label for="dak-admin-clinic-location-area"><?php esc_html_e( 'Area', 'doctor-ak-portal' ); ?></label>
				<select id="dak-admin-clinic-location-area"></select>
				<span class="dak-field-error" data-field="area"></span>
			</div>
		</div>

		<div class="dak-field">
			<label for="dak-admin-clinic-location-address"><?php esc_html_e( 'Address (optional)', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-admin-clinic-location-address">
		</div>

		<?php
		// Not editable per clinic: every clinic uses the website's own phone
		// and email (Clinic_Locations::website_contact()).
		$dak_website_contact = \DoctorAKPortal\Includes\Clinic_Locations::website_contact();
		?>
		<div class="dak-field-row">
			<div class="dak-field">
				<label for="dak-admin-clinic-location-phone"><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></label>
				<input type="tel" id="dak-admin-clinic-location-phone" class="dak-input-locked" value="<?php echo esc_attr( $dak_website_contact['phone'] ); ?>" readonly>
			</div>
			<div class="dak-field">
				<label for="dak-admin-clinic-location-email"><?php esc_html_e( 'Contact Email', 'doctor-ak-portal' ); ?></label>
				<input type="email" id="dak-admin-clinic-location-email" class="dak-input-locked" value="<?php echo esc_attr( $dak_website_contact['email'] ); ?>" readonly>
			</div>
		</div>

		<div class="dak-field">
			<label for="dak-admin-clinic-location-coordinates"><?php esc_html_e( 'Map coordinates (optional)', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-admin-clinic-location-coordinates" inputmode="decimal" autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. 24.8138, 67.0299', 'doctor-ak-portal' ); ?>">
			<p class="dak-field-hint"><?php esc_html_e( 'Latitude, longitude. In Google Maps, right-click the clinic and click the numbers to copy them. Used to show patients an approximate distance (e.g. in the Symptom Checker); without them the clinic is listed with no distance.', 'doctor-ak-portal' ); ?></p>
			<span class="dak-field-error" data-field="coordinates"></span>
		</div>

		<div class="dak-field">
			<label for="dak-admin-clinic-location-keywords"><?php esc_html_e( 'Search Keywords (optional)', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-admin-clinic-location-keywords" placeholder="<?php esc_attr_e( 'e.g. free parking, wheelchair accessible, near metro station', 'doctor-ak-portal' ); ?>">
			<p class="dak-field-hint"><?php esc_html_e( 'Comma-separated. Never shown to patients — only used so this clinic turns up when someone searches the site for one of these words.', 'doctor-ak-portal' ); ?></p>
		</div>

		</div>

		<div class="dak-modal-footer">
			<button type="button" class="dak-button dak-button-secondary" data-dak-admin-clinic-location-modal-close><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></button>
			<button type="button" class="dak-button dak-button-primary" id="dak-admin-clinic-location-save">
				<span class="dak-button-label"><?php esc_html_e( 'Save Clinic', 'doctor-ak-portal' ); ?></span>
			</button>
		</div>
	</div>
</div>

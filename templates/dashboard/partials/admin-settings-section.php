<?php
/**
 * Template: Admin dashboard "Settings" section — clinic branding (phone,
 * logo — used in emails, invoices, and the site footer; name and address
 * are no longer editable here), plus (via $settings_tab_html) the shared
 * Appearance/Notifications card every dashboard's Settings tab renders.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string $settings_tab_html Pre-rendered dashboard-settings-tab.php output (Appearance + this admin's own Notification preferences).
 * @var string $clinic_name       Clinic name — read-only here, used only as the logo's initials fallback.
 * @var string $clinic_phone      Clinic contact phone.
 * @var string $clinic_logo_url   Current logo URL, or '' if none set.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dak-list-page dak-form-page">
<div class="dak-page-head">
	<div>
		<h1><?php esc_html_e( 'Settings', 'doctor-ak-portal' ); ?></h1>
		<p><?php esc_html_e( 'Clinic branding and your own notification preferences.', 'doctor-ak-portal' ); ?></p>
	</div>
</div>

<section class="dak-form-card" id="dak-clinic-branding-form" aria-labelledby="dak-clinic-branding-title">
	<div class="dak-form-card-header">
		<h2 id="dak-clinic-branding-title"><?php esc_html_e( 'Clinic branding', 'doctor-ak-portal' ); ?></h2>
		<p><?php esc_html_e( 'Used in emails, invoices and the site footer.', 'doctor-ak-portal' ); ?></p>
	</div>
	<div class="dak-form-card-body">
		<div class="dak-alert dak-alert-error dak-hidden" id="dak-clinic-branding-error" role="alert"></div>
		<div class="dak-alert dak-alert-success dak-hidden" id="dak-clinic-branding-success" role="status"></div>

		<div class="dak-field">
			<span class="dak-field-label"><?php esc_html_e( 'Logo', 'doctor-ak-portal' ); ?></span>
			<div class="dak-clinic-branding-logo-row">
				<span class="dak-avatar dak-avatar-lg" id="dak-clinic-branding-logo-preview">
					<?php if ( '' !== $clinic_logo_url ) : ?>
						<img src="<?php echo esc_url( $clinic_logo_url ); ?>" alt="">
					<?php else : ?>
						<?php echo esc_html( '' !== $clinic_name ? mb_strtoupper( mb_substr( $clinic_name, 0, 2 ) ) : 'AK' ); ?>
					<?php endif; ?>
				</span>
				<button type="button" class="dak-button dak-button-secondary" id="dak-clinic-branding-logo-button"><?php esc_html_e( 'Upload logo', 'doctor-ak-portal' ); ?></button>
				<input type="file" id="dak-clinic-branding-logo-input" accept="image/png,image/jpeg,image/webp,image/svg+xml" class="dak-hidden">
			</div>
		</div>

		<div class="dak-field dak-field-narrow">
			<label for="dak-clinic-branding-phone"><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-clinic-branding-phone" value="<?php echo esc_attr( $clinic_phone ); ?>">
		</div>
	</div>
</section>


<section class="dak-form-card dak-dashboard-profile-form">
	<div class="dak-form-card-body">
		<?php echo $settings_tab_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by our own dashboard-settings-tab.php template, which escapes its own output — its own "Notifications" section (shared with the Doctor/Patient/Receptionist dashboards' Settings tab), with its own "Save preferences" button suppressed here (show_save_button => false) in favor of the single button below. ?>
	</div>
</section>

<div class="dak-form-actions-bar">
	<div class="dak-form-actions-messages">
		<div class="dak-alert dak-alert-error dak-hidden" id="dak-admin-settings-error" role="alert"></div>
		<div class="dak-alert dak-alert-success dak-hidden" id="dak-admin-settings-success" role="status"></div>
	</div>
	<button type="button" class="dak-button dak-button-primary" id="dak-admin-settings-save">
		<span class="dak-button-label"><?php esc_html_e( 'Save settings', 'doctor-ak-portal' ); ?></span>
	</button>
</div>
</div>
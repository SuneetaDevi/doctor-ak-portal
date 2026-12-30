<?php
/**
 * Template: Doctor dashboard "Clinics" tab — manage clinics (physical
 * locations or a video-consultation entry) and each one's weekly sessions
 * (which days it's open, hours, and appointment slot duration).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array $clinics         Doctor's clinics, see Clinics::get_for_doctor().
 * @var array $session_days    Day slug => label, see Clinics::session_days().
 * @var array $clinic_locations Master clinic list, see Clinic_Locations::get_all() — used by the "Clinic" picker below instead of free-typing a name/address.
 * @var array $change_by_target Clinic ID => its change waiting for admin approval; plus the change_* vars doctor-pending-changes.php uses (Admin_Doctor_Changes::doctor_tab_context()).
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_clinic_icons = array(
	'pin'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/></svg>',
	'video'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="11" height="10" rx="1.5"/><path d="M13 8.3l5-2.8v9l-5-2.8"/></svg>',
	'edit'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M13.5 3.5a1.7 1.7 0 0 1 2.4 2.4L6.5 15.3l-3 .7.7-3 9.3-9.3z"/></svg>',
	'delete' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h12M8 6V4.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V6M6 6l.6 9a1.5 1.5 0 0 0 1.5 1.4h3.8a1.5 1.5 0 0 0 1.5-1.4L14 6"/></svg>',
);

/**
 * Renders one clinic card's markup (summary + edit form). $clinic may be
 * null to render the blank <template> used by JS when adding a new clinic.
 *
 * @param array|null $clinic       Decoded clinic row, or null for the blank template.
 * @param array      $session_days Day slug => label.
 * @param array      $icons        Icon slug => inline SVG markup.
 * @param array|null $pending      This clinic's change waiting for admin approval, if any.
 * @return void
 */
if ( ! function_exists( 'dak_render_clinic_card' ) ) :
function dak_render_clinic_card( $clinic, array $session_days, array $icons, $pending = null ) {
	$is_blank       = null === $clinic;
	$type           = $is_blank ? 'physical' : $clinic['type'];
	$sessions       = $is_blank ? \DoctorAKPortal\Includes\Clinics::empty_sessions() : $clinic['sessions'];
	$session_periods = \DoctorAKPortal\Includes\Clinics::session_periods();
	?>
	<div<?php echo $is_blank ? '' : ' id="dak-clinic-' . esc_attr( $clinic['id'] ) . '"'; ?> class="dak-clinic-card" data-clinic-id="<?php echo esc_attr( $is_blank ? '0' : $clinic['id'] ); ?>"<?php echo $is_blank ? '' : ' data-list-search-row data-list-search-text="' . esc_attr( strtolower( $clinic['name'] . ' ' . $clinic['city_label'] ) ) . '"'; ?>>
		<div class="dak-clinic-card-summary<?php echo $is_blank ? ' dak-hidden' : ''; ?>">
			<span class="dak-clinic-card-icon" aria-hidden="true"><?php echo $icons[ 'video' === $type ? 'video' : 'pin' ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<div class="dak-clinic-card-info">
				<strong class="dak-clinic-card-name" data-clinic-name-display><?php echo esc_html( $is_blank ? '' : $clinic['name'] ); ?></strong>
				<?php if ( $pending ) : ?>
					<span class="dak-status-pill dak-status-pill-is-pending dak-change-flag">
						<?php echo esc_html( \DoctorAKPortal\Includes\Doctor_Change_Requests::ACTION_DELETE === $pending['action'] ? __( 'Removal waiting for approval', 'doctor-ak-portal' ) : __( 'Edit waiting for approval', 'doctor-ak-portal' ) ); ?>
					</span>
				<?php endif; ?>
				<span class="dak-clinic-card-meta" data-clinic-meta-display>
					<?php
					if ( ! $is_blank ) {
						if ( 'video' === $clinic['type'] ) {
							echo esc_html__( 'Video Consultation', 'doctor-ak-portal' );
						} else {
							$dak_clinic_location_parts = array_filter( array( $clinic['address'], $clinic['area_label'], $clinic['city_label'] ) );
							echo esc_html( implode( ', ', $dak_clinic_location_parts ) );
						}
					}
					?>
				</span>
				<?php echo ( $is_blank || 'video' === $clinic['type'] ) ? '' : \DoctorAKPortal\Includes\Dashboard_Format::map_link_html( \DoctorAKPortal\Includes\Clinics::map_url( $clinic ), $clinic['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside map_link_html(). ?>
				<span class="dak-clinic-card-days" data-clinic-days-display>
					<?php if ( ! $is_blank ) : ?>
						<?php if ( empty( $clinic['enabled_days'] ) ) : ?>
							<?php esc_html_e( 'No days open yet', 'doctor-ak-portal' ); ?>
						<?php else : ?>
							<?php
							echo implode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped below.
								', ',
								array_map(
									function ( $label ) {
										return '<abbr title="' . esc_attr( $label ) . '">' . esc_html( mb_substr( $label, 0, 3 ) ) . '</abbr>';
									},
									$clinic['enabled_days']
								)
							);
							?>
						<?php endif; ?>
					<?php endif; ?>
				</span>
			</div>
			<div class="dak-clinic-card-actions dak-row-actions">
				<button type="button" class="dak-text-action" data-clinic-edit-toggle aria-label="<?php echo esc_attr( sprintf( /* translators: %s: clinic name. */ __( 'Edit %s', 'doctor-ak-portal' ), $is_blank ? __( 'clinic', 'doctor-ak-portal' ) : $clinic['name'] ) ); ?>"><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></button>
				<details class="dak-row-menu">
					<summary class="dak-row-menu-toggle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: clinic name. */ __( 'More actions for %s', 'doctor-ak-portal' ), $is_blank ? __( 'clinic', 'doctor-ak-portal' ) : $clinic['name'] ) ); ?>"><?php esc_html_e( 'More', 'doctor-ak-portal' ); ?></summary>
					<div class="dak-row-menu-panel" role="menu">
						<button type="button" class="dak-row-menu-item is-danger" role="menuitem" data-clinic-delete<?php echo \DoctorAKPortal\Includes\Dashboard_Format::confirm_delete_attrs( __( 'clinic', 'doctor-ak-portal' ), $is_blank ? '' : $clinic['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside confirm_delete_attrs(). ?>><?php esc_html_e( 'Delete clinic', 'doctor-ak-portal' ); ?></button>
					</div>
				</details>
			</div>
		</div>

		<div class="dak-clinic-card-form<?php echo $is_blank ? '' : ' dak-hidden'; ?>">
			<div class="dak-alert dak-alert-error dak-hidden" data-clinic-form-error role="alert"></div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label><?php esc_html_e( 'Clinic Type', 'doctor-ak-portal' ); ?></label>
					<select class="dak-clinic-type-select">
						<option value="physical" <?php selected( 'video' !== $type ); ?>><?php esc_html_e( 'Physical Clinic', 'doctor-ak-portal' ); ?></option>
						<option value="video" <?php selected( 'video' === $type ); ?>><?php esc_html_e( 'Video Consultation', 'doctor-ak-portal' ); ?></option>
					</select>
				</div>
				<div class="dak-field">
					<label><?php esc_html_e( 'Clinic Name', 'doctor-ak-portal' ); ?></label>
					<input type="text" class="dak-clinic-name-input" value="<?php echo esc_attr( $is_blank ? '' : $clinic['name'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Heartcare Clinic', 'doctor-ak-portal' ); ?>">
					<span class="dak-field-error" data-field="name"></span>
				</div>
			</div>

			<div class="dak-field-row dak-clinic-address-field<?php echo ! $is_blank && 'video' === $clinic['type'] ? ' dak-hidden' : ''; ?>">
				<div class="dak-field">
					<label><?php esc_html_e( 'Country', 'doctor-ak-portal' ); ?></label>
					<select class="dak-clinic-country-select" data-clinic-country="<?php echo esc_attr( $is_blank ? '' : $clinic['country'] ); ?>"></select>
				</div>
				<div class="dak-field">
					<label><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
					<select class="dak-clinic-city-select" data-clinic-city="<?php echo esc_attr( $is_blank ? '' : $clinic['city'] ); ?>"></select>
				</div>
				<div class="dak-field">
					<label><?php esc_html_e( 'Area', 'doctor-ak-portal' ); ?></label>
					<select class="dak-clinic-area-select" data-clinic-area="<?php echo esc_attr( $is_blank ? '' : $clinic['area'] ); ?>"></select>
				</div>
			</div>

			<div class="dak-field dak-clinic-address-field<?php echo ! $is_blank && 'video' === $clinic['type'] ? ' dak-hidden' : ''; ?>">
				<label><?php esc_html_e( 'Clinic', 'doctor-ak-portal' ); ?></label>
				<div class="dak-clinic-location-pick" data-clinic-pick>
					<select class="dak-clinic-location-select dak-select-searchable" data-placeholder="<?php esc_attr_e( 'Search clinics…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Clinic', 'doctor-ak-portal' ); ?>" data-clinic-location="<?php echo esc_attr( $is_blank ? '' : $clinic['clinic_location_id'] ); ?>"></select>
					<span class="dak-field-error" data-field="clinic_location_id"></span>
					<button type="button" class="dak-text-action dak-clinic-new-toggle" data-clinic-new-toggle><?php esc_html_e( '+ My clinic isn’t in the list — add it', 'doctor-ak-portal' ); ?></button>
				</div>
				<div class="dak-clinic-new-location dak-hidden" data-clinic-new>
					<p class="dak-field-hint"><?php esc_html_e( 'Add your clinic in the country, city and area chosen above. An administrator checks it before it shows on the website.', 'doctor-ak-portal' ); ?></p>
					<div class="dak-field-row">
						<div class="dak-field">
							<label><?php esc_html_e( 'New clinic’s name', 'doctor-ak-portal' ); ?></label>
							<input type="text" class="dak-clinic-new-name" maxlength="190" placeholder="<?php esc_attr_e( 'e.g. City Care Clinic', 'doctor-ak-portal' ); ?>">
							<span class="dak-field-error" data-field="new_location_name"></span>
						</div>
						<div class="dak-field">
							<label><?php esc_html_e( 'Street address', 'doctor-ak-portal' ); ?></label>
							<input type="text" class="dak-clinic-new-address" maxlength="255" placeholder="<?php esc_attr_e( 'e.g. Plot 12, Main Boulevard', 'doctor-ak-portal' ); ?>">
							<span class="dak-field-error" data-field="new_location_address"></span>
						</div>
					</div>
					<button type="button" class="dak-text-action" data-clinic-new-cancel><?php esc_html_e( 'Choose from the list instead', 'doctor-ak-portal' ); ?></button>
				</div>
			</div>

			<?php $dak_website_contact = \DoctorAKPortal\Includes\Clinic_Locations::website_contact(); ?>
			<div class="dak-field-row">
				<div class="dak-field">
					<label><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></label>
					<input type="tel" class="dak-clinic-phone-input dak-input-locked" value="<?php echo esc_attr( $dak_website_contact['phone'] ); ?>" readonly>
				</div>
				<div class="dak-field">
					<label><?php esc_html_e( 'Contact Email', 'doctor-ak-portal' ); ?></label>
					<input type="email" class="dak-clinic-email-input dak-input-locked" value="<?php echo esc_attr( $dak_website_contact['email'] ); ?>" readonly>
				</div>
			</div>
			<div class="dak-field">
				<span class="dak-field-label"><?php esc_html_e( 'Weekly Sessions', 'doctor-ak-portal' ); ?></span>
				<p class="dak-field-hint"><?php esc_html_e( 'Split a day into Morning/Afternoon/Evening sessions to give yourself a break in between — leave a period unchecked to keep it closed.', 'doctor-ak-portal' ); ?></p>
				<div class="dak-clinic-sessions-days">
					<?php foreach ( $session_days as $day_slug => $day_label ) : ?>
						<?php $day_periods = isset( $sessions[ $day_slug ] ) ? $sessions[ $day_slug ] : array(); ?>
						<div class="dak-clinic-sessions-day" data-day="<?php echo esc_attr( $day_slug ); ?>">
							<span class="dak-clinic-sessions-day-label"><?php echo esc_html( $day_label ); ?></span>
							<div class="dak-clinic-sessions-periods">
								<?php foreach ( $session_periods as $period_slug => $period_label ) : ?>
									<?php $period = isset( $day_periods[ $period_slug ] ) ? $day_periods[ $period_slug ] : array( 'enabled' => false, 'start' => '', 'end' => '', 'slot_duration_minutes' => '' ); ?>
									<div class="dak-availability-row" data-period="<?php echo esc_attr( $period_slug ); ?>">
										<label class="dak-checkbox">
											<input type="checkbox" class="dak-availability-toggle" <?php checked( ! empty( $period['enabled'] ) ); ?>>
											<span><?php echo esc_html( $period_label ); ?></span>
										</label>
										<input type="time" class="dak-availability-start" aria-label="<?php echo esc_attr( sprintf( __( '%s start time', 'doctor-ak-portal' ), $period_label ) ); ?>" value="<?php echo esc_attr( $period['start'] ); ?>" <?php disabled( empty( $period['enabled'] ) ); ?>>
										<span class="dak-availability-sep">&ndash;</span>
										<input type="time" class="dak-availability-end" aria-label="<?php echo esc_attr( sprintf( __( '%s end time', 'doctor-ak-portal' ), $period_label ) ); ?>" value="<?php echo esc_attr( $period['end'] ); ?>" <?php disabled( empty( $period['enabled'] ) ); ?>>
										<input type="number" min="5" max="240" class="dak-clinic-slot-duration" aria-label="<?php echo esc_attr( sprintf( __( '%s slot duration in minutes', 'doctor-ak-portal' ), $period_label ) ); ?>" placeholder="<?php esc_attr_e( 'min', 'doctor-ak-portal' ); ?>" value="<?php echo esc_attr( '' !== $period['slot_duration_minutes'] ? $period['slot_duration_minutes'] : '' ); ?>" <?php disabled( empty( $period['enabled'] ) ); ?>>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<span class="dak-field-error" data-field="sessions"></span>
			</div>

			<div class="dak-clinic-card-form-actions">
				<button type="button" class="dak-button dak-button-primary" data-clinic-save>
					<span class="dak-button-label"><?php esc_html_e( 'Save Clinic', 'doctor-ak-portal' ); ?></span>
				</button>
				<button type="button" class="dak-button dak-button-secondary" data-clinic-cancel><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></button>
			</div>
		</div>
	</div>
	<?php
}
endif;
?>
<div class="dak-list-page">
<div class="dak-page-head">
	<div>
		<h1><?php esc_html_e( 'Clinics', 'doctor-ak-portal' ); ?></h1>
		<p><?php esc_html_e( 'Where you see patients — each clinic (or your video consultation) and its weekly session hours.', 'doctor-ak-portal' ); ?></p>
	</div>
	<button type="button" class="dak-button dak-button-primary" id="dak-clinic-add"><?php esc_html_e( '+ Add Clinic', 'doctor-ak-portal' ); ?></button>
</div>

<div class="dak-alert dak-alert-success dak-hidden" id="dak-clinics-success" role="status"></div>
<div class="dak-alert dak-alert-error dak-hidden" id="dak-clinics-general-error" role="alert"></div>

<?php require __DIR__ . '/doctor-pending-changes.php'; ?>

<section class="dak-results dak-doctor-clinics" aria-labelledby="dak-doctor-clinics-title">
	<div class="dak-results-tools">
		<h2 class="dak-results-title" id="dak-doctor-clinics-title"><?php esc_html_e( 'Your clinics', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $clinics ) ) ); ?></span></h2>
		<?php if ( ! empty( $clinics ) ) : ?>
			<div class="dak-dashboard-search dak-list-search-box">
				<span class="dak-dashboard-search-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8.5" r="5.5"/><path d="M16.5 16.5l-3.6-3.6"/></svg></span>
				<input type="search" data-list-search="#dak-clinics-list" placeholder="<?php esc_attr_e( 'Search clinics', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search clinics', 'doctor-ak-portal' ); ?>">
			</div>
		<?php endif; ?>
	</div>

	<div class="dak-clinics-list" id="dak-clinics-list">
		<?php if ( empty( $clinics ) ) : ?>
			<p class="dak-empty-state" id="dak-clinics-empty-state"><?php esc_html_e( "You haven't added any clinics yet. Use “+ Add Clinic” to add your first one.", 'doctor-ak-portal' ); ?></p>
		<?php endif; ?>

		<?php foreach ( $clinics as $clinic ) : ?>
			<?php dak_render_clinic_card( $clinic, $session_days, $dak_clinic_icons, isset( $change_by_target[ (int) $clinic['id'] ] ) ? $change_by_target[ (int) $clinic['id'] ] : null ); ?>
		<?php endforeach; ?>

		<p class="dak-empty-state dak-results-empty dak-hidden" data-list-search-empty><?php esc_html_e( 'No clinics match your search.', 'doctor-ak-portal' ); ?></p>
	</div>
</section>
</div>

<template id="dak-clinic-card-template">
	<?php dak_render_clinic_card( null, $session_days, $dak_clinic_icons ); ?>
</template>
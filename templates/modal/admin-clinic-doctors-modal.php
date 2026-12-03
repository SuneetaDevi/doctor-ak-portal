<?php
/**
 * Template: shared "Clinic" dialog for the admin Clinic table — the
 * clinic's details and the doctors who work there.
 *
 * One empty shell, filled client-side by doctor-ak-admin-clinic-locations.js
 * from the clicked row's own <template data-clinic-doctors-template> (see
 * admin-clinic-locations.php). Escape, focus trap and focus return are
 * provided for every .dak-modal by doctor-ak-dashboard-ui.js.
 *
 * @package DoctorAKPortal\Templates
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dak-portal dak-modal" id="dak-admin-clinic-doctors-modal" aria-hidden="true">
	<div class="dak-modal-overlay" data-clinic-doctors-close></div>

	<div class="dak-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="dak-admin-clinic-doctors-title">
		<button type="button" class="dak-modal-close" data-clinic-doctors-close aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>

		<div class="dak-modal-header">
			<h2 id="dak-admin-clinic-doctors-title"><?php esc_html_e( 'Clinic', 'doctor-ak-portal' ); ?></h2>
		</div>

		<div class="dak-modal-body" id="dak-admin-clinic-doctors-body"></div>
	</div>
</div>

<?php
/**
 * Template: "Choose a lab" dialog — the partner labs offering a test (or a
 * set of tests), grouped by area, with their price, filtered by city and
 * by a typed area or lab name. One empty shell per page, filled by
 * doctor-ak-lab-picker.js (window.DakLabPicker.open()). Used by the
 * encounter's Lab tests card and staff's "Book lab test".
 *
 * @package DoctorAKPortal\Templates
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dak-portal dak-modal dak-lab-picker-modal" id="dak-lab-picker" aria-hidden="true" data-lab-picker>
	<div class="dak-modal-overlay" data-lab-picker-close></div>

	<div class="dak-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="dak-lab-picker-title">
		<button type="button" class="dak-modal-close" data-lab-picker-close aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>

		<div class="dak-modal-header">
			<h2 id="dak-lab-picker-title" data-lab-picker-title><?php esc_html_e( 'Choose a lab', 'doctor-ak-portal' ); ?></h2>
			<p class="dak-modal-subtitle"><?php esc_html_e( 'Partner labs that offer it online, by area — cheapest first.', 'doctor-ak-portal' ); ?></p>
		</div>

		<div class="dak-modal-body">
			<div class="dak-lab-picker-filters">
				<div class="dak-field">
					<label for="dak-lab-picker-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
					<select id="dak-lab-picker-city" data-lab-picker-city></select>
				</div>
				<div class="dak-field">
					<label for="dak-lab-picker-search"><?php esc_html_e( 'Area or lab', 'doctor-ak-portal' ); ?></label>
					<input type="search" id="dak-lab-picker-search" data-lab-picker-search autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. North Nazimabad', 'doctor-ak-portal' ); ?>">
				</div>
			</div>

			<div class="dak-lab-picker-list" data-lab-picker-list aria-live="polite"></div>
			<p class="dak-empty-state" data-lab-picker-empty hidden><?php esc_html_e( 'No partner lab there offers this online. Try another city or area.', 'doctor-ak-portal' ); ?></p>
		</div>

		<div class="dak-modal-footer dak-lab-picker-footer">
			<button type="button" class="dak-button dak-button-secondary" data-lab-picker-skip hidden></button>
		</div>
	</div>
</div>

<?php
/**
 * Partial: "Where are you?" — city (required) and area (optional), or the
 * device location. Included by the lab-tests landing page and the compare
 * page.
 *
 * Without the page script the form goes to the compare page, which saves
 * the choice (Lab_Checkout::maybe_set_location()). With it, the script saves
 * the choice in this browser and updates the page in place; the device
 * location stays in the browser (it is only used to work out distances).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $dak_cities   Lab_Geo::cities().
 * @var array|null $dak_location Lab_Geo::current().
 * @var string     $dak_action   Where the form goes (the compare page).
 * @var string     $dak_submit   Button text.
 * @var string     $dak_id       Unique prefix for field IDs.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_city_now = $dak_location ? $dak_location['city'] : ( 1 === count( $dak_cities ) ? array_keys( $dak_cities )[0] : '' );
$dak_area_now = $dak_location ? $dak_location['area'] : '';
$dak_grouped  = count( $dak_cities ) > 1;
?>
<form class="dak-labs-loc-form" method="get" action="<?php echo esc_url( $dak_action ); ?>" data-dak-loc-form>
	<script type="application/json" data-dak-loc-cities><?php echo wp_json_encode( \DoctorAKPortal\Includes\Lab_Geo::script_data(), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	<div class="dak-labs-loc-fields">
		<div class="dak-field">
			<label for="<?php echo esc_attr( $dak_id ); ?>-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
			<select id="<?php echo esc_attr( $dak_id ); ?>-city" name="dak_city" required data-dak-loc-city>
				<?php if ( $dak_grouped ) : ?>
					<option value=""><?php esc_html_e( 'Choose your city', 'doctor-ak-portal' ); ?></option>
				<?php endif; ?>
				<?php foreach ( $dak_cities as $dak_city ) : ?>
					<option value="<?php echo esc_attr( $dak_city['key'] ); ?>"<?php selected( $dak_city['key'], $dak_city_now ); ?>><?php echo esc_html( $dak_city['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="dak-field">
			<label for="<?php echo esc_attr( $dak_id ); ?>-area"><?php esc_html_e( 'Area', 'doctor-ak-portal' ); ?> <span class="dak-labs-optional"><?php esc_html_e( '(optional)', 'doctor-ak-portal' ); ?></span></label>
			<select id="<?php echo esc_attr( $dak_id ); ?>-area" name="dak_area" data-dak-loc-area>
				<option value=""><?php esc_html_e( 'Anywhere in the city', 'doctor-ak-portal' ); ?></option>
				<?php foreach ( $dak_cities as $dak_city ) : ?>
					<?php if ( $dak_grouped ) : ?>
						<optgroup label="<?php echo esc_attr( $dak_city['name'] ); ?>" data-city="<?php echo esc_attr( $dak_city['key'] ); ?>">
					<?php endif; ?>
					<?php foreach ( $dak_city['areas'] as $dak_area ) : ?>
						<option value="<?php echo esc_attr( $dak_area['key'] ); ?>" data-city="<?php echo esc_attr( $dak_city['key'] ); ?>"<?php selected( $dak_city['key'] === $dak_city_now && $dak_area['key'] === $dak_area_now ); ?>><?php echo esc_html( $dak_area['name'] ); ?></option>
					<?php endforeach; ?>
					<?php if ( $dak_grouped ) : ?>
						</optgroup>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
		</div>
	</div>
	<div class="dak-labs-loc-actions">
		<button type="submit" class="dak-button dak-button-primary"><?php echo esc_html( $dak_submit ); ?></button>
		<button type="button" class="dak-button dak-button-secondary dak-labs-loc-gps" data-dak-loc-gps hidden>
			<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="3"/><path d="M10 2v2.5M10 15.5V18M2 10h2.5M15.5 10H18"/><circle cx="10" cy="10" r="6.2"/></svg>
			<?php esc_html_e( 'Use my current location', 'doctor-ak-portal' ); ?>
		</button>
	</div>
	<p class="dak-labs-loc-status" data-dak-loc-status role="status" aria-live="polite"></p>
	<p class="dak-labs-loc-note"><?php esc_html_e( 'Your exact location stays on your device — we only use it to show how far each lab is.', 'doctor-ak-portal' ); ?></p>
</form>

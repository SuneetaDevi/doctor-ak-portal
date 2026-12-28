<?php
/**
 * Partial: the "Build your own package" card — the first card under Health
 * packages on the lab-tests page (lab-package-cards.php includes it when
 * $dak_custom_tiers is set).
 *
 * The custom package discount (Lab_Bundles) is never applied by itself: it
 * is this card's button (data-dak-custom-start) that switches the cart's
 * custom package on (doctor-ak-lab-cart.js → DakLabCart.setCustom()), and
 * the patient then picks the tests below. doctor-ak-lab-tests-page.js keeps
 * the card in step: "Building · 2 tests", "Add more tests", "Cancel".
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array $dak_custom_tiers Lab_Bundles::tiers(): [ { min, percent } ].
 * @var array $icons            Lab_Browse::icons().
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_custom_best = end( $dak_custom_tiers );
reset( $dak_custom_tiers );
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
?>
<li class="dak-labs-package dak-labs-package-custom" data-dak-custom-card>
	<span class="dak-labs-custom-ribbon"><?php echo esc_html( sprintf( /* translators: %d: percent off. */ __( 'Save up to %d%%', 'doctor-ak-portal' ), $dak_custom_best['percent'] ) ); ?></span>
	<div class="dak-labs-package-head">
		<span class="dak-labs-package-icon dak-labs-custom-icon"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="6" height="6" rx="1.4"/><rect x="11" y="3" width="6" height="6" rx="1.4"/><rect x="3" y="11" width="6" height="6" rx="1.4"/><path d="M14 11.5v5M11.5 14h5"/></svg></span>
		<div>
			<strong><?php esc_html_e( 'Build your own package', 'doctor-ak-portal' ); ?></strong>
			<span class="dak-labs-package-labs" data-dak-custom-status><?php esc_html_e( 'Your choice of tests · one lab', 'doctor-ak-portal' ); ?></span>
		</div>
	</div>
	<p><?php esc_html_e( 'Pick the tests you need from one lab and book them together as your own package, for less.', 'doctor-ak-portal' ); ?></p>
	<ul class="dak-labs-custom-tiers">
		<?php foreach ( $dak_custom_tiers as $dak_custom_tier ) : ?>
			<li>
				<b><?php echo esc_html( sprintf( /* translators: %d: number of tests. */ __( '%d+ tests', 'doctor-ak-portal' ), $dak_custom_tier['min'] ) ); ?></b>
				<span><?php echo esc_html( sprintf( /* translators: %d: percent off. */ __( '%d%% off', 'doctor-ak-portal' ), $dak_custom_tier['percent'] ) ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="dak-labs-package-foot">
		<button type="button" class="dak-labs-linkbtn dak-labs-custom-cancel" data-dak-custom-stop hidden><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></button>
		<button type="button" class="dak-button dak-button-primary dak-button-sm dak-labs-custom-go" data-dak-custom-start data-scroll="1"><?php esc_html_e( 'Build your package', 'doctor-ak-portal' ); ?></button>
	</div>
</li>
<?php
// phpcs:enable

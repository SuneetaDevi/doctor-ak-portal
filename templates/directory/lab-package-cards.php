<?php
/**
 * Partial: health package cards. Included by the lab-test templates with
 * $dak_packages (Lab_Browse::packages_for_view()), $phone and $icons set.
 *
 * Each card adds its package to the lab-test cart (doctor-ak-lab-cart.js);
 * a package fixes the booking's lab. Without scripts the button opens the
 * lab's page.
 *
 * @package DoctorAKPortal\Templates
 */

use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_show_lab = isset( $dak_show_lab ) ? (bool) $dak_show_lab : true;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG.
?>
<ul class="dak-labs-packages">
	<?php foreach ( $dak_packages as $dak_package ) : ?>
		<li class="dak-labs-package" data-dak-pack-lab="<?php echo esc_attr( $dak_package['lab_id'] ); ?>" data-search="<?php echo esc_attr( mb_strtolower( $dak_package['name'] . ' ' . $dak_package['description'] . ' ' . implode( ' ', $dak_package['test_names'] ) ) ); ?>">
			<div class="dak-labs-package-head">
				<span class="dak-labs-package-icon"><?php echo $icons['box']; ?></span>
				<div>
					<strong><?php echo esc_html( $dak_package['name'] ); ?></strong>
					<?php if ( $dak_show_lab ) : ?>
						<a href="<?php echo esc_url( $dak_package['lab_url'] ); ?>"><?php echo esc_html( $dak_package['lab_name'] ); ?></a>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( '' !== $dak_package['description'] ) : ?>
				<p><?php echo esc_html( $dak_package['description'] ); ?></p>
			<?php endif; ?>
			<details class="dak-labs-package-tests">
				<summary><?php echo esc_html( sprintf( /* translators: %d: number of tests. */ _n( '%d test included', '%d tests included', count( $dak_package['test_names'] ), 'doctor-ak-portal' ), count( $dak_package['test_names'] ) ) ); ?></summary>
				<ul>
					<?php foreach ( $dak_package['test_names'] as $dak_name ) : ?>
						<li><?php echo $icons['check']; ?><?php echo esc_html( $dak_name ); ?></li>
					<?php endforeach; ?>
				</ul>
			</details>
			<div class="dak-labs-package-foot">
				<span class="dak-labs-package-price">
					<strong><?php echo esc_html( Lab_Catalog::money( $dak_package['price'] ) ); ?></strong>
					<?php if ( $dak_package['original_price'] > 0 ) : ?>
						<s><?php echo esc_html( Lab_Catalog::money( $dak_package['original_price'] ) ); ?></s>
						<em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( '%d%% off', 'doctor-ak-portal' ), $dak_package['discount_percent'] ) ); ?></em>
					<?php endif; ?>
				</span>
				<a class="dak-button dak-button-primary dak-button-sm dak-labs-add-cart" href="<?php echo esc_url( $dak_package['lab_url'] ); ?>" data-dak-cart-add="package" data-package="<?php echo esc_attr( $dak_package['id'] ); ?>" data-lab="<?php echo esc_attr( $dak_package['lab_id'] ); ?>"><span data-dak-cart-label><?php esc_html_e( 'Add to cart', 'doctor-ak-portal' ); ?></span><span class="dak-visually-hidden"> — <?php echo esc_html( $dak_package['name'] ); ?></span></a>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
<?php
// phpcs:enable

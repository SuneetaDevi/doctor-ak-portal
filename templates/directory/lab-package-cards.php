<?php
/**
 * Partial: health package cards. Included by the lab-test templates with
 * $dak_packages (Lab_Browse::packages_for_view()), $phone and $icons set.
 *
 * One card per package. Offered by one lab: that lab's price (and "was"
 * price). Offered by several: "from" the lowest price, how many labs, and
 * the most it saves against booking the tests separately — the lab-tests
 * page script narrows both to the patient's city (data-dak-pack-offers).
 * On a lab's own page ($dak_show_lab = false) the cards come narrowed to
 * that lab and show its price.
 *
 * "Add to cart" (doctor-ak-lab-cart.js) puts the package in the cart — at
 * its lab when only one lab offers it (or on a lab's page); otherwise the
 * patient compares the labs offering it. Without scripts the button opens
 * the cheapest lab's page.
 *
 * With $dak_custom_tiers set (the lab-tests page), the first card is
 * "Build your own package" (lab-custom-package-card.php).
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
	<?php
	if ( ! empty( $dak_custom_tiers ) ) {
		include __DIR__ . '/lab-custom-package-card.php';
	}
	?>
	<?php foreach ( $dak_packages as $dak_package ) : ?>
		<?php
		// On a lab's page the package is that lab's; elsewhere, every lab's.
		$dak_one    = ! $dak_show_lab || 1 === $dak_package['labs'];
		$dak_offers = array();

		foreach ( $dak_package['offers'] as $dak_lab_id => $dak_offer ) {
			$dak_offers[ $dak_lab_id ] = array( (float) $dak_offer['price'], (int) $dak_offer['save_percent'] );
		}

		$dak_save = $dak_one ? (int) $dak_package['save_percent'] : (int) $dak_package['max_save'];
		?>
		<li class="dak-labs-package" data-dak-pack-labs="<?php echo esc_attr( $dak_show_lab ? implode( ',', $dak_package['lab_ids'] ) : $dak_package['lab_id'] ); ?>" data-dak-pack-offers="<?php echo esc_attr( wp_json_encode( $dak_show_lab ? $dak_offers : array( $dak_package['lab_id'] => $dak_offers[ $dak_package['lab_id'] ] ) ) ); ?>" data-search="<?php echo esc_attr( mb_strtolower( $dak_package['name'] . ' ' . $dak_package['description'] . ' ' . implode( ' ', $dak_package['test_names'] ) ) ); ?>">
			<div class="dak-labs-package-head">
				<span class="dak-labs-package-icon"><?php echo $icons['box']; ?></span>
				<div>
					<strong><?php echo esc_html( $dak_package['name'] ); ?></strong>
					<?php if ( $dak_show_lab && $dak_one ) : ?>
						<a href="<?php echo esc_url( $dak_package['lab_url'] ); ?>"><?php echo esc_html( $dak_package['lab_name'] ); ?></a>
					<?php elseif ( $dak_show_lab ) : ?>
						<span class="dak-labs-package-labs" data-dak-pack-count><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'Offered by %d lab', 'Offered by %d labs', $dak_package['labs'], 'doctor-ak-portal' ), $dak_package['labs'] ) ); ?></span>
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
			<p class="dak-labs-package-save" data-dak-pack-save<?php echo $dak_save > 0 ? '' : ' hidden'; ?>>
				<?php
				echo esc_html(
					$dak_one
						/* translators: %d: percent. */
						? sprintf( __( 'Save %d%% vs booking these tests separately', 'doctor-ak-portal' ), $dak_save )
						/* translators: %d: percent. */
						: sprintf( __( 'Save up to %d%% vs booking these tests separately', 'doctor-ak-portal' ), $dak_save )
				);
				?>
			</p>
			<div class="dak-labs-package-foot">
				<span class="dak-labs-package-price">
					<?php if ( $dak_one ) : ?>
						<strong><?php echo esc_html( Lab_Catalog::money( $dak_package['price'] ) ); ?></strong>
						<?php if ( $dak_package['original_price'] > 0 ) : ?>
							<s><?php echo esc_html( Lab_Catalog::money( $dak_package['original_price'] ) ); ?></s>
							<em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( '%d%% off', 'doctor-ak-portal' ), $dak_package['discount_percent'] ) ); ?></em>
						<?php endif; ?>
					<?php else : ?>
						<strong data-dak-pack-from><?php echo esc_html( sprintf( /* translators: %s: price. */ __( 'from %s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_package['from'] ) ) ); ?></strong>
					<?php endif; ?>
				</span>
				<a class="dak-button dak-button-primary dak-button-sm dak-labs-add-cart" href="<?php echo esc_url( $dak_package['lab_url'] ); ?>" data-dak-cart-add="package" data-package="<?php echo esc_attr( $dak_package['id'] ); ?>" data-lab="<?php echo esc_attr( $dak_one ? $dak_package['lab_id'] : 0 ); ?>"><span data-dak-cart-label><?php esc_html_e( 'Add to cart', 'doctor-ak-portal' ); ?></span><span class="dak-visually-hidden"> — <?php echo esc_html( $dak_package['name'] ); ?></span></a>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
<?php
// phpcs:enable

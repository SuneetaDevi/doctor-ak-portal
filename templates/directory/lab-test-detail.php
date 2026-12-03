<?php
/**
 * Template: one lab test — what it is, how to prepare, and every partner
 * lab's price side by side (Lab_Browse::render_test()).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $test         Lab_Catalog::test() — offers carry lab_url and book_url.
 * @var string $category_url The test's category page ('' when none).
 * @var array  $related      Other tests in the category: [ { name, from, url } ].
 * @var array  $packages     Packages including this test (Lab_Browse::packages_for_view()).
 * @var string $book_url     Book this test (cheapest lab preselected).
 * @var string $landing_url  Lab-tests page.
 * @var string $labs_url     All partner labs.
 * @var string $phone        Website phone number.
 * @var array  $icons        Inline SVG icons.
 * @var string $crumbs_html  Breadcrumb HTML (escaped).
 * @var string $schema_html  JSON-LD (escaped).
 */

use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_best = $test['offers'][0];
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; *_html are built escaped in Lab_Browse.
?>
<div class="dak-portal dak-labs-page dak-labs-browse">
	<?php echo $crumbs_html; ?>

	<header class="dak-labs-head">
		<div class="dak-labs-head-main">
			<?php if ( '' !== $test['category_label'] ) : ?>
				<?php if ( '' !== $category_url ) : ?>
					<a class="dak-labs-kicker" href="<?php echo esc_url( $category_url ); ?>"><?php echo $icons['flask']; ?><?php echo esc_html( $test['category_label'] ); ?></a>
				<?php else : ?>
					<span class="dak-labs-kicker"><?php echo $icons['flask']; ?><?php echo esc_html( $test['category_label'] ); ?></span>
				<?php endif; ?>
			<?php endif; ?>

			<h1><?php echo esc_html( $test['name'] ); ?></h1>

			<?php if ( $test['aliases'] ) : ?>
				<p class="dak-labs-aka">
					<?php
					/* translators: %s: other names. */
					echo esc_html( sprintf( __( 'Also known as %s', 'doctor-ak-portal' ), implode( ', ', $test['aliases'] ) ) );
					?>
				</p>
			<?php endif; ?>

			<ul class="dak-labs-facts">
				<?php if ( '' !== $test['sample_type_label'] ) : ?>
					<li><?php echo $icons['drop']; ?><?php echo esc_html( sprintf( /* translators: %s: sample type. */ __( '%s sample', 'doctor-ak-portal' ), $test['sample_type_label'] ) ); ?></li>
				<?php endif; ?>
				<?php if ( '' !== $test['report_time'] ) : ?>
					<li><?php echo $icons['clock']; ?><?php echo esc_html( sprintf( /* translators: %s: e.g. "Same day". */ __( 'Report: %s', 'doctor-ak-portal' ), $test['report_time'] ) ); ?></li>
				<?php endif; ?>
				<li><?php echo $icons[ $test['home'] ? 'home' : 'pin' ]; ?><?php echo esc_html( $test['home'] ? __( 'Home sampling available', 'doctor-ak-portal' ) : __( 'Lab visit', 'doctor-ak-portal' ) ); ?></li>
				<li><?php echo $icons['file']; ?><?php esc_html_e( 'Report in your patient portal', 'doctor-ak-portal' ); ?></li>
			</ul>
		</div>

		<aside class="dak-labs-pricebox" aria-label="<?php esc_attr_e( 'Price', 'doctor-ak-portal' ); ?>">
			<span class="dak-labs-pricebox-label"><?php echo esc_html( $test['labs'] > 1 ? __( 'From', 'doctor-ak-portal' ) : __( 'Price', 'doctor-ak-portal' ) ); ?></span>
			<span class="dak-labs-pricebox-amount">
				<strong><?php echo esc_html( Lab_Catalog::money( $test['from'] ) ); ?></strong>
				<?php if ( $dak_best['original_price'] > 0 ) : ?>
					<s><?php echo esc_html( Lab_Catalog::money( $dak_best['original_price'] ) ); ?></s>
				<?php endif; ?>
			</span>
			<span class="dak-labs-pricebox-sub">
				<?php
				echo esc_html(
					$test['labs'] > 1
						/* translators: %d: number of labs. */
						? sprintf( __( 'Compare %d partner labs', 'doctor-ak-portal' ), $test['labs'] )
						/* translators: %s: lab name. */
						: sprintf( __( 'At %s', 'doctor-ak-portal' ), $dak_best['lab_name'] )
				);
				?>
				<?php if ( $test['max_discount'] > 0 ) : ?>
					<em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( 'Up to %d%% off', 'doctor-ak-portal' ), $test['max_discount'] ) ); ?></em>
				<?php endif; ?>
			</span>
			<?php if ( $test['labs'] > 1 ) : ?>
				<a class="dak-button dak-button-primary dak-labs-pricebox-cta" href="#dak-labs-compare"><?php esc_html_e( 'Compare labs & book', 'doctor-ak-portal' ); ?></a>
			<?php else : ?>
				<a class="dak-button dak-button-primary dak-labs-pricebox-cta dak-labs-add-cart" href="<?php echo esc_url( $book_url ); ?>" data-dak-cart-add="test" data-test="<?php echo esc_attr( $test['id'] ); ?>" data-lab="<?php echo esc_attr( $test['offers'][0]['lab_id'] ); ?>"><span data-dak-cart-label><?php esc_html_e( 'Add to cart', 'doctor-ak-portal' ); ?></span></a>
			<?php endif; ?>
		</aside>
	</header>

	<?php if ( '' !== $test['preparation'] ) : ?>
		<div class="dak-labs-prepbox" role="note">
			<?php echo $icons['alert']; ?>
			<div>
				<strong><?php esc_html_e( 'How to prepare', 'doctor-ak-portal' ); ?></strong>
				<span><?php echo esc_html( $test['preparation'] ); ?></span>
			</div>
		</div>
	<?php endif; ?>

	<div class="dak-labs-browse-grid">
		<div class="dak-labs-browse-main">
			<section class="dak-labs-card" id="dak-labs-compare" aria-labelledby="dak-labs-compare-title">
				<h2 id="dak-labs-compare-title"><?php echo esc_html( $test['labs'] > 1 ? __( 'Compare prices', 'doctor-ak-portal' ) : __( 'Where to book', 'doctor-ak-portal' ) ); ?></h2>

				<ul class="dak-labs-offers">
					<?php foreach ( $test['offers'] as $dak_index => $dak_offer ) : ?>
						<li class="dak-labs-offer<?php echo 0 === $dak_index && $test['labs'] > 1 ? ' is-best' : ''; ?>">
							<a class="dak-labs-logo" href="<?php echo esc_url( $dak_offer['lab_url'] ); ?>" tabindex="-1" aria-hidden="true">
								<?php if ( '' !== $dak_offer['logo_url'] ) : ?>
									<img src="<?php echo esc_url( $dak_offer['logo_url'] ); ?>" alt="" width="48" height="48" loading="lazy">
								<?php else : ?>
									<span><?php echo esc_html( \DoctorAKPortal\Frontend\Lab_Browse::initials( $dak_offer['lab_name'] ) ); ?></span>
								<?php endif; ?>
							</a>
							<div class="dak-labs-offer-main">
								<a class="dak-labs-offer-name" href="<?php echo esc_url( $dak_offer['lab_url'] ); ?>"><?php echo esc_html( $dak_offer['lab_name'] ); ?></a>
								<?php if ( '' !== $dak_offer['place'] ) : ?>
									<span class="dak-labs-offer-place"><?php echo $icons['pin']; ?><?php echo esc_html( $dak_offer['place'] ); ?></span>
								<?php endif; ?>
								<span class="dak-labs-choice-tags">
									<?php if ( 0 === $dak_index && $test['labs'] > 1 ) : ?>
										<span class="dak-labs-tag is-best"><?php esc_html_e( 'Lowest price', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
									<?php if ( $dak_offer['home_sampling'] ) : ?>
										<span class="dak-labs-tag"><?php echo esc_html( $dak_offer['home_fee'] > 0 ? sprintf( /* translators: %s: fee. */ __( 'Home sampling +%s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_offer['home_fee'] ) ) : __( 'Free home sampling', 'doctor-ak-portal' ) ); ?></span>
									<?php else : ?>
										<span class="dak-labs-tag is-muted"><?php esc_html_e( 'Lab visit only', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</span>
							</div>
							<div class="dak-labs-offer-price">
								<strong><?php echo esc_html( Lab_Catalog::money( $dak_offer['price'] ) ); ?></strong>
								<?php if ( $dak_offer['original_price'] > 0 ) : ?>
									<span><s><?php echo esc_html( Lab_Catalog::money( $dak_offer['original_price'] ) ); ?></s> <em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( '%d%% off', 'doctor-ak-portal' ), $dak_offer['discount_percent'] ) ); ?></em></span>
								<?php endif; ?>
							</div>
							<a class="dak-button dak-button-primary dak-button-sm dak-labs-offer-book dak-labs-add-cart" href="<?php echo esc_url( $dak_offer['book_url'] ); ?>" data-dak-cart-add="test" data-test="<?php echo esc_attr( $test['id'] ); ?>" data-lab="<?php echo esc_attr( $dak_offer['lab_id'] ); ?>"><span data-dak-cart-label><?php esc_html_e( 'Add to cart', 'doctor-ak-portal' ); ?></span><span class="dak-visually-hidden"> — <?php echo esc_html( $dak_offer['lab_name'] ); ?></span></a>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="dak-labs-note"><?php esc_html_e( 'Prices are confirmed when you book. Pay at collection.', 'doctor-ak-portal' ); ?></p>
			</section>

			<?php if ( '' !== $test['description'] ) : ?>
				<section class="dak-labs-card dak-labs-prose" aria-labelledby="dak-labs-about-title">
					<h2 id="dak-labs-about-title"><?php echo esc_html( sprintf( /* translators: %s: test name. */ __( 'About the %s test', 'doctor-ak-portal' ), $test['name'] ) ); ?></h2>
					<?php echo wpautop( esc_html( $test['description'] ) ); ?>
				</section>
			<?php endif; ?>

			<?php if ( $packages ) : ?>
				<section class="dak-labs-card" aria-labelledby="dak-labs-packages-title">
					<h2 id="dak-labs-packages-title"><?php esc_html_e( 'Packages that include this test', 'doctor-ak-portal' ); ?></h2>
					<?php
					$dak_packages = $packages;
					include __DIR__ . '/lab-package-cards.php';
					?>
				</section>
			<?php endif; ?>
		</div>

		<aside class="dak-labs-browse-side">
			<?php if ( $related ) : ?>
				<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-related-title">
					<h2 id="dak-labs-related-title"><?php echo esc_html( sprintf( /* translators: %s: category. */ __( 'More %s tests', 'doctor-ak-portal' ), $test['category_label'] ) ); ?></h2>
					<ul class="dak-labs-linklist">
						<?php foreach ( $related as $dak_item ) : ?>
							<li><a href="<?php echo esc_url( $dak_item['url'] ); ?>"><span><?php echo esc_html( $dak_item['name'] ); ?></span><em><?php echo esc_html( sprintf( /* translators: %s: price. */ __( 'from %s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_item['from'] ) ) ); ?></em></a></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( '' !== $category_url ) : ?>
						<a class="dak-labs-more" href="<?php echo esc_url( $category_url ); ?>"><?php echo esc_html( sprintf( /* translators: %s: category. */ __( 'All %s tests', 'doctor-ak-portal' ), $test['category_label'] ) ); ?><?php echo $icons['arrow']; ?></a>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-how-title">
				<h2 id="dak-labs-how-title"><?php esc_html_e( 'How it works', 'doctor-ak-portal' ); ?></h2>
				<ol class="dak-labs-howlist">
					<li><span>1</span><?php esc_html_e( 'Pick a lab and book online', 'doctor-ak-portal' ); ?></li>
					<li><span>2</span><?php esc_html_e( 'Give your sample at the lab or at home', 'doctor-ak-portal' ); ?></li>
					<li><span>3</span><?php esc_html_e( 'Get your report in your patient portal', 'doctor-ak-portal' ); ?></li>
				</ol>
				<a class="dak-labs-more" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Browse all tests', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
			</section>
		</aside>
	</div>

	<?php echo $schema_html; ?>
</div>
<?php
// phpcs:enable

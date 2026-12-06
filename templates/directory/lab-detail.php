<?php
/**
 * Template: one partner lab — details, collection centres, every test it
 * offers with its price, and its packages (Lab_Browse::render_lab()).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $lab         Lab_Catalog::lab().
 * @var array  $rows        Tests at this lab: [ { id, name, aliases, category, category_label, sample, report, price, original_price, discount_percent, home_sampling, url, book_url } ].
 * @var array  $categories  slug => { label, count } — categories this lab covers.
 * @var array  $visit_hours Walk-in hours, e.g. [ "Mon – Sat: 8 am – 8 pm" ].
 * @var array  $home_hours  Home-collection hours (empty: none).
 * @var array|null $rating  { average, count } of published reviews.
 * @var array  $reviews     Latest published reviews.
 * @var array  $packages    This lab's packages.
 * @var string $landing_url Lab-tests page.
 * @var string $labs_url    All partner labs.
 * @var string $phone       Website phone number.
 * @var array  $icons       Inline SVG icons.
 * @var string $crumbs_html Breadcrumb HTML (escaped).
 * @var string $schema_html JSON-LD (escaped).
 */

use DoctorAKPortal\Frontend\Lab_Browse;
use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; *_html are built escaped in Lab_Browse.
?>
<div class="dak-portal dak-labs-page dak-labs-browse">
	<?php echo $crumbs_html; ?>

	<header class="dak-labs-head dak-labs-head-lab">
		<div class="dak-labs-head-main">
			<div class="dak-labs-lab-id">
				<span class="dak-labs-logo dak-labs-logo-lg">
					<?php if ( '' !== $lab['logo_url'] ) : ?>
						<img src="<?php echo esc_url( $lab['logo_url'] ); ?>" alt="<?php echo esc_attr( sprintf( /* translators: %s: lab name. */ __( '%s logo', 'doctor-ak-portal' ), $lab['name'] ) ); ?>" width="72" height="72">
					<?php else : ?>
						<span><?php echo esc_html( Lab_Browse::initials( $lab['name'] ) ); ?></span>
					<?php endif; ?>
				</span>
				<div>
					<span class="dak-labs-kicker"><?php echo $icons['flask']; ?><?php esc_html_e( 'Partner lab', 'doctor-ak-portal' ); ?></span>
					<h1><?php echo esc_html( $lab['name'] ); ?></h1>
					<?php if ( $rating ) : ?>
						<p class="dak-labs-rating">
							<?php echo Lab_Browse::stars_html( $rating['average'], sprintf( /* translators: %s: average rating. */ __( '%s out of 5 stars', 'doctor-ak-portal' ), number_format_i18n( $rating['average'], 1 ) ) ); ?>
							<strong><?php echo esc_html( number_format_i18n( $rating['average'], 1 ) ); ?></strong>
							<a href="#dak-labs-reviews-title"><?php echo esc_html( sprintf( /* translators: %d: number of reviews. */ _n( '%d review', '%d reviews', $rating['count'], 'doctor-ak-portal' ), $rating['count'] ) ); ?></a>
						</p>
					<?php endif; ?>
				</div>
			</div>

			<ul class="dak-labs-facts">
				<?php if ( '' !== $lab['place'] ) : ?>
					<li><?php echo $icons['pin']; ?><?php echo esc_html( $lab['place'] ); ?></li>
				<?php endif; ?>
				<li><?php echo $icons[ $lab['home'] ? 'home' : 'pin' ]; ?>
					<?php
					echo esc_html(
						$lab['home']
							? ( $lab['home_collection_fee'] > 0
								/* translators: %s: fee. */
								? sprintf( __( 'Home sampling +%s', 'doctor-ak-portal' ), Lab_Catalog::money( $lab['home_collection_fee'] ) )
								: __( 'Free home sampling', 'doctor-ak-portal' ) )
							: __( 'Lab visit only', 'doctor-ak-portal' )
					);
					?>
				</li>
				<?php if ( $visit_hours ) : ?>
					<li><?php echo $icons['clock']; ?><span><?php esc_html_e( 'Walk-in:', 'doctor-ak-portal' ); ?> <?php echo esc_html( implode( '; ', $visit_hours ) ); ?></span></li>
				<?php endif; ?>
				<?php if ( $lab['home'] && $home_hours ) : ?>
					<li><?php echo $icons['home']; ?><span><?php esc_html_e( 'Home collection:', 'doctor-ak-portal' ); ?> <?php echo esc_html( implode( '; ', $home_hours ) ); ?></span></li>
				<?php endif; ?>
				<?php if ( '' !== $lab['phone'] ) : ?>
					<li><?php echo $icons['phone']; ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $lab['phone'] ) ); ?>"><?php echo esc_html( $lab['phone'] ); ?></a></li>
				<?php endif; ?>
			</ul>
		</div>

		<aside class="dak-labs-pricebox dak-labs-statbox" aria-label="<?php esc_attr_e( 'At a glance', 'doctor-ak-portal' ); ?>">
			<div><strong><?php echo esc_html( number_format_i18n( $lab['tests'] ) ); ?></strong><span><?php echo esc_html( _n( 'test', 'tests', $lab['tests'], 'doctor-ak-portal' ) ); ?></span></div>
			<div><strong><?php echo esc_html( Lab_Catalog::money( $lab['from'] ) ); ?></strong><span><?php esc_html_e( 'lowest price', 'doctor-ak-portal' ); ?></span></div>
			<?php if ( $lab['max_discount'] > 0 ) : ?>
				<div><strong class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( '%d%%', 'doctor-ak-portal' ), $lab['max_discount'] ) ); ?></strong><span><?php esc_html_e( 'max. discount', 'doctor-ak-portal' ); ?></span></div>
			<?php endif; ?>
			<a class="dak-button dak-button-primary dak-labs-pricebox-cta" href="#dak-labs-lab-tests"><?php esc_html_e( 'See tests & prices', 'doctor-ak-portal' ); ?></a>
		</aside>
	</header>

	<div class="dak-labs-browse-grid">
		<div class="dak-labs-browse-main">
			<section class="dak-labs-card" id="dak-labs-lab-tests" aria-labelledby="dak-labs-lab-tests-title" data-dak-filter-scope>
				<h2 id="dak-labs-lab-tests-title"><?php echo esc_html( sprintf( /* translators: %s: lab name. */ __( 'Tests at %s', 'doctor-ak-portal' ), $lab['name'] ) ); ?></h2>

				<label class="dak-labs-search">
					<?php echo $icons['search']; ?>
					<span class="dak-visually-hidden"><?php esc_html_e( 'Search this lab’s tests', 'doctor-ak-portal' ); ?></span>
					<input type="search" data-dak-filter placeholder="<?php esc_attr_e( 'Search tests — e.g. CBC, sugar, thyroid', 'doctor-ak-portal' ); ?>" autocomplete="off">
				</label>

				<?php if ( count( $categories ) > 1 ) : ?>
					<div class="dak-labs-popular" role="group" aria-label="<?php esc_attr_e( 'Categories', 'doctor-ak-portal' ); ?>">
						<button type="button" class="dak-labs-chip is-on" data-dak-filter-cat="" aria-pressed="true"><?php esc_html_e( 'All', 'doctor-ak-portal' ); ?></button>
						<?php foreach ( $categories as $dak_slug => $dak_cat ) : ?>
							<button type="button" class="dak-labs-chip" data-dak-filter-cat="<?php echo esc_attr( $dak_slug ); ?>" aria-pressed="false"><?php echo esc_html( $dak_cat['label'] ); ?> <span>(<?php echo esc_html( number_format_i18n( $dak_cat['count'] ) ); ?>)</span></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<ul class="dak-labs-tests" data-dak-filter-list>
					<?php foreach ( $rows as $dak_row ) : ?>
						<li class="dak-labs-test" data-search="<?php echo esc_attr( mb_strtolower( $dak_row['name'] . ' ' . implode( ' ', $dak_row['aliases'] ) . ' ' . $dak_row['sample'] ) ); ?>" data-cat="<?php echo esc_attr( $dak_row['category'] ); ?>">
							<div class="dak-labs-test-main">
								<a class="dak-labs-test-link" href="<?php echo esc_url( $dak_row['url'] ); ?>"><?php echo esc_html( $dak_row['name'] ); ?></a>
								<span class="dak-labs-test-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_row['category_label'], $dak_row['sample'] ? sprintf( /* translators: %s: sample type. */ __( '%s sample', 'doctor-ak-portal' ), $dak_row['sample'] ) : '', $dak_row['report'] ? sprintf( /* translators: %s: e.g. "Same day". */ __( 'Report: %s', 'doctor-ak-portal' ), $dak_row['report'] ) : '', $dak_row['home_sampling'] ? __( 'Home sampling', 'doctor-ak-portal' ) : '' ) ) ) ); ?></span>
							</div>
							<div class="dak-labs-test-side">
								<span class="dak-labs-offer-price">
									<strong><?php echo esc_html( Lab_Catalog::money( $dak_row['price'] ) ); ?></strong>
									<?php if ( $dak_row['original_price'] > 0 ) : ?>
										<span><s><?php echo esc_html( Lab_Catalog::money( $dak_row['original_price'] ) ); ?></s> <em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( '%d%% off', 'doctor-ak-portal' ), $dak_row['discount_percent'] ) ); ?></em></span>
									<?php endif; ?>
								</span>
								<a class="dak-button dak-button-primary dak-button-sm dak-labs-add-cart" href="<?php echo esc_url( $dak_row['book_url'] ); ?>" data-dak-cart-add="test" data-test="<?php echo esc_attr( $dak_row['id'] ); ?>" data-lab="<?php echo esc_attr( $lab['id'] ); ?>"><span data-dak-cart-label><?php esc_html_e( 'Add', 'doctor-ak-portal' ); ?></span><span class="dak-visually-hidden"> — <?php echo esc_html( $dak_row['name'] ); ?></span></a>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="dak-labs-nomatch" data-dak-filter-empty hidden><?php esc_html_e( 'No tests match your search.', 'doctor-ak-portal' ); ?></p>
			</section>

			<?php if ( $packages ) : ?>
				<section class="dak-labs-card" aria-labelledby="dak-labs-packages-title">
					<h2 id="dak-labs-packages-title"><?php esc_html_e( 'Health packages', 'doctor-ak-portal' ); ?></h2>
					<?php
					$dak_packages = $packages;
					$dak_show_lab = false;
					include __DIR__ . '/lab-package-cards.php';
					?>
				</section>
			<?php endif; ?>
		</div>

		<aside class="dak-labs-browse-side">
			<?php if ( $lab['centres'] ) : ?>
				<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-centres-title">
					<h2 id="dak-labs-centres-title"><?php esc_html_e( 'Collection centres', 'doctor-ak-portal' ); ?></h2>
					<ul class="dak-labs-centres">
						<?php foreach ( $lab['centres'] as $dak_centre ) : ?>
							<li>
								<strong><?php echo esc_html( $dak_centre['name'] ); ?></strong>
								<?php if ( '' !== $dak_centre['address'] || '' !== $dak_centre['area'] ) : ?>
									<span><?php echo $icons['pin']; ?><?php echo esc_html( implode( ', ', array_filter( array( $dak_centre['address'], $dak_centre['area'] ) ) ) ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $dak_centre['phone'] ) : ?>
									<span><?php echo $icons['phone']; ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_centre['phone'] ) ); ?>"><?php echo esc_html( $dak_centre['phone'] ); ?></a></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( '' !== $lab['address'] && ! $lab['centres'] ) : ?>
				<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-address-title">
					<h2 id="dak-labs-address-title"><?php esc_html_e( 'Address', 'doctor-ak-portal' ); ?></h2>
					<p><?php echo esc_html( implode( ', ', array_filter( array( $lab['address'], $lab['city'] ) ) ) ); ?></p>
				</section>
			<?php endif; ?>

			<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-reviews-title">
				<h2 id="dak-labs-reviews-title"><?php esc_html_e( 'Patient reviews', 'doctor-ak-portal' ); ?></h2>
				<?php if ( $reviews ) : ?>
					<ul class="dak-labs-reviews">
						<?php foreach ( $reviews as $dak_review ) : ?>
							<li>
								<?php echo Lab_Browse::stars_html( $dak_review['rating'], sprintf( /* translators: %d: stars. */ _n( '%d star', '%d stars', $dak_review['rating'], 'doctor-ak-portal' ), $dak_review['rating'] ) ); ?>
								<?php if ( '' !== $dak_review['comment'] ) : ?>
									<p><?php echo esc_html( $dak_review['comment'] ); ?></p>
								<?php endif; ?>
								<span><?php esc_html_e( 'Verified patient', 'doctor-ak-portal' ); ?> · <?php echo esc_html( date_i18n( 'M Y', strtotime( $dak_review['created_at'] ) ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="dak-labs-muted"><?php esc_html_e( 'No reviews yet. Patients who book here can rate the lab after their sample is collected.', 'doctor-ak-portal' ); ?></p>
				<?php endif; ?>
			</section>

			<section class="dak-labs-card dak-labs-side-card" aria-labelledby="dak-labs-how-title">
				<h2 id="dak-labs-how-title"><?php esc_html_e( 'How it works', 'doctor-ak-portal' ); ?></h2>
				<ol class="dak-labs-howlist">
					<li><span>1</span><?php esc_html_e( 'Choose your tests and book online', 'doctor-ak-portal' ); ?></li>
					<li><span>2</span><?php echo esc_html( $lab['home'] ? __( 'Visit a centre or get sampled at home', 'doctor-ak-portal' ) : __( 'Visit the lab for your sample', 'doctor-ak-portal' ) ); ?></li>
					<li><span>3</span><?php esc_html_e( 'Get your report in your patient portal', 'doctor-ak-portal' ); ?></li>
				</ol>
				<a class="dak-labs-more" href="<?php echo esc_url( $labs_url ); ?>"><?php esc_html_e( 'Compare all partner labs', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
			</section>
		</aside>
	</div>

	<?php echo $schema_html; ?>
</div>
<?php
// phpcs:enable

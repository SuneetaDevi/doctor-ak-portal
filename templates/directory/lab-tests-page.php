<?php
/**
 * Template: the public "Book a lab test" page ([lab_tests]).
 *
 * A promotional header, then the health packages (first and featured: the
 * best value; before a city is chosen they show the lowest price at any
 * lab), then the first three booking steps on one page:
 * 1. every test, to add to the cart (search, popular chips, one-tap Add),
 *    with the partner labs below;
 * 2. the cart, priced from the lowest price, and on to /lab-tests/compare/
 *    to choose a lab (then checkout: method and time).
 * Custom package (Lab_Bundles): the first card under Health packages is
 * "Build your own package". Only choosing it (or "Book as a custom
 * package" in the cart) turns the discount on for the single tests in the
 * cart — never adding tests by itself. While it's on, a bar above the tests
 * and the cart show the tier reached and "add 2 more tests to save…".
 * There is no "where are you?" step: doctor-ak-lab-tests-page.js detects
 * the patient's location on arrival (device location → nearest city we
 * cover) and filters the page to that city from the JSON below, keeping the
 * cart (doctor-ak-lab-cart.js) in step. Until a city is known — or when it
 * can't be detected — everything shows, priced across all partner labs.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $catalog       Lab_Tests_Page::catalog() — { tests, labs }.
 * @var array|null $promo         Lab_Tests_Page::promo(), null when nothing is bookable.
 * @var int[]      $picked        Test IDs to add to the cart (?tests=, e.g. from a doctor's suggestion).
 * @var string     $compare_url   Compare labs (/lab-tests/compare/).
 * @var array      $cities        Lab_Geo::cities().
 * @var array      $package_data  Packages for the cart script: [ { id, name, offers: { lab_id: price }, tests } ].
 * @var string     $phone         The website's phone number.
 * @var int        $picked_lab    Lab to preselect (?lab=, from a test or lab page's Book link).
 * @var array      $categories    Categories with bookable tests: [ { label, count, url } ].
 * @var array      $test_urls     test_id => the test's own page.
 * @var array      $labs          Partner labs (Lab_Catalog::labs() + url, city_key).
 * @var int        $labs_total    How many partner labs take bookings.
 * @var string     $labs_url      All partner labs.
 * @var array      $packages      Up to six health packages.
 * @var array      $icons         Lab_Browse::icons().
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_icons = array(
	'flask'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5h4M8.5 2.5v5L4.2 15a1.5 1.5 0 0 0 1.3 2.3h9a1.5 1.5 0 0 0 1.3-2.3L11.5 7.5v-5"/><path d="M6 12.5h8"/></svg>',
	'home'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 10 3.5l7 6"/><path d="M5 8.2V16.5h10V8.2"/><path d="M8.3 16.5v-4.3h3.4v4.3"/></svg>',
	'pin'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/></svg>',
	'file'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11.5 2.5H6A1.5 1.5 0 0 0 4.5 4v12A1.5 1.5 0 0 0 6 17.5h8a1.5 1.5 0 0 0 1.5-1.5V6.5z"/><path d="M11.5 2.5v4h4"/><path d="M7.5 10.5h5M7.5 13.5h5"/></svg>',
	'tag'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg>',
	'wallet' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="5" width="15" height="11" rx="1.8"/><path d="M2.5 8.5h15"/><circle cx="14.2" cy="12" r="1"/></svg>',
	'search' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8.5" r="5.5"/><path d="M16.5 16.5l-3.6-3.6"/></svg>',
	'alert'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.2"/><path d="M10 6.5v4"/><path d="M10 13.5h.01"/></svg>',
	'check'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>',
);

$dak_money       = function ( $amount ) {
	return \DoctorAKPortal\Includes\Lab_Catalog::money( $amount );
};

// Custom package (Lab_Bundles): the patient's own choice of tests at one lab, for less.
$dak_bundles     = \DoctorAKPortal\Includes\Lab_Bundles::enabled() ? \DoctorAKPortal\Includes\Lab_Bundles::tiers() : array();
$dak_bundle_best = $dak_bundles ? end( $dak_bundles ) : null;
?>
<div class="dak-portal dak-labs-page" data-dak-labs-page>

	<section class="dak-labs-hero" aria-labelledby="dak-labs-title">
		<div class="dak-labs-hero-copy">
			<span class="dak-labs-eyebrow"><?php echo $dak_icons['flask']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1 id="dak-labs-title">
				<?php esc_html_e( 'Book lab tests', 'doctor-ak-portal' ); ?>
				<em><?php echo esc_html( $promo && $promo['home'] ? __( 'from home.', 'doctor-ak-portal' ) : __( 'in minutes.', 'doctor-ak-portal' ) ); ?></em>
			</h1>
			<p><?php esc_html_e( 'Compare our partner labs, choose a lab visit or home sample collection, and get your results right in your patient portal.', 'doctor-ak-portal' ); ?></p>

			<?php if ( $promo ) : ?>
				<ul class="dak-labs-perks">
					<?php if ( $promo['home'] ) : ?>
						<li><?php echo $dak_icons['home']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Home sample collection', 'doctor-ak-portal' ); ?></li>
					<?php endif; ?>
					<li><?php echo $dak_icons['tag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'Prices from %d partner lab', 'Compare %d partner labs', $promo['labs'], 'doctor-ak-portal' ), $promo['labs'] ) ); ?></li>
					<?php if ( $dak_bundle_best ) : ?>
						<li><?php echo $dak_icons['wallet']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( sprintf( /* translators: %d: percent off. */ __( 'Build your own package · up to %d%% off', 'doctor-ak-portal' ), $dak_bundle_best['percent'] ) ); ?></li>
					<?php endif; ?>
					<li><?php echo $dak_icons['file']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Results in your portal', 'doctor-ak-portal' ); ?></li>
					<li><?php echo $dak_icons['wallet']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Pay at collection', 'doctor-ak-portal' ); ?></li>
				</ul>

				<div class="dak-labs-hero-actions">
					<?php if ( $packages || $dak_bundles ) : ?>
						<a class="dak-button dak-button-primary dak-labs-hero-cta" href="#dak-labs-packages"><?php esc_html_e( 'See health packages', 'doctor-ak-portal' ); ?></a>
						<a class="dak-button dak-labs-hero-cta dak-labs-hero-cta-alt" href="#dak-labs-picker"><?php esc_html_e( 'Book single tests', 'doctor-ak-portal' ); ?></a>
					<?php else : ?>
						<a class="dak-button dak-button-primary dak-labs-hero-cta" href="#dak-labs-picker"><?php esc_html_e( 'Get started', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<span class="dak-labs-from">
						<?php
						/* translators: 1: number of tests, 2: lowest price. */
						echo esc_html( sprintf( __( '%1$d tests · from %2$s', 'doctor-ak-portal' ), $promo['tests'], $dak_money( $promo['from'] ) ) );
						?>
					</span>
				</div>
			<?php endif; ?>
		</div>

		<ol class="dak-labs-steps" aria-label="<?php esc_attr_e( 'How it works', 'doctor-ak-portal' ); ?>">
			<li><span>1</span><strong><?php echo esc_html( $packages ? __( 'Add a package or tests', 'doctor-ak-portal' ) : __( 'Add your tests', 'doctor-ak-portal' ) ); ?></strong><em><?php esc_html_e( 'Or the ones your doctor suggested', 'doctor-ak-portal' ); ?></em></li>
			<li><span>2</span><strong><?php esc_html_e( 'Compare nearby labs', 'doctor-ak-portal' ); ?></strong><em><?php esc_html_e( 'We find the labs near you automatically', 'doctor-ak-portal' ); ?></em></li>
			<li><span>3</span><strong><?php esc_html_e( 'Pick a time', 'doctor-ak-portal' ); ?></strong><em><?php esc_html_e( 'Lab visit or home collection', 'doctor-ak-portal' ); ?></em></li>
		</ol>
	</section>

	<?php if ( $promo && ( $packages || $dak_bundles ) ) : ?>
		<section class="dak-labs-section dak-labs-featured" id="dak-labs-packages" aria-labelledby="dak-labs-packages-title" data-dak-labs-packages>
			<div class="dak-labs-featured-head">
				<div class="dak-labs-featured-copy">
					<span class="dak-labs-featured-eyebrow"><?php echo $dak_icons['tag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Save more with packages', 'doctor-ak-portal' ); ?></span>
					<h2 id="dak-labs-packages-title" data-dak-labs-packages-title data-in="<?php echo esc_attr( __( 'Health packages in %s', 'doctor-ak-portal' ) ); ?>"><?php esc_html_e( 'Health packages', 'doctor-ak-portal' ); ?></h2>
					<p><?php echo esc_html( $dak_bundles ? __( 'Several tests bundled together cost less than booking each one. Add a ready-made package — or build your own — then choose your lab.', 'doctor-ak-portal' ) : __( 'Several tests bundled together cost less than booking each one. Add a package to your cart, then choose your lab.', 'doctor-ak-portal' ) ); ?></p>
					<p class="dak-labs-featured-hint" data-dak-labs-packages-hint><?php echo $dak_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Lowest prices across our partner labs. We’ll show the prices near you once we know your location.', 'doctor-ak-portal' ); ?></p>
				</div>
				<a class="dak-labs-featured-skip" href="#dak-labs-picker"><?php esc_html_e( 'Need single tests instead?', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>
			<?php
			$dak_packages     = $packages;
			$dak_custom_tiers = $dak_bundles; // "Build your own package" first.
			include __DIR__ . '/lab-package-cards.php';
			?>
		</section>
	<?php endif; ?>

	<?php if ( $promo && count( $categories ) > 1 ) : ?>
		<nav class="dak-labs-catnav" aria-label="<?php esc_attr_e( 'Browse tests by category', 'doctor-ak-portal' ); ?>">
			<span><?php esc_html_e( 'Browse by category:', 'doctor-ak-portal' ); ?></span>
			<?php foreach ( $categories as $dak_category ) : ?>
				<a class="dak-labs-chip" href="<?php echo esc_url( $dak_category['url'] ); ?>"><?php echo esc_html( $dak_category['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<?php if ( ! $promo ) : ?>
		<div class="dak-labs-empty">
			<h2><?php esc_html_e( 'Online lab test booking is coming soon', 'doctor-ak-portal' ); ?></h2>
			<?php if ( '' !== $phone ) : ?>
				<p>
					<?php esc_html_e( 'Meanwhile, call us to book a test:', 'doctor-ak-portal' ); ?>
					<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<script type="application/json" id="dak-labs-data"><?php echo wp_json_encode( array( 'tests' => $catalog['tests'], 'labs' => $catalog['labs'], 'picked' => $picked, 'lab' => $picked_lab, 'packages' => $package_data, 'cities' => \DoctorAKPortal\Includes\Lab_Geo::script_data() ), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>

		<?php // Where the patient is: detected automatically (no form). Shown once known. ?>
		<p class="dak-labs-locbar" id="dak-labs-location" data-dak-loc-summary hidden>
			<?php echo $dak_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'Showing tests and labs near', 'doctor-ak-portal' ); ?> <strong data-dak-loc-label></strong><em class="dak-labs-loc-auto" data-dak-loc-auto hidden> · <?php esc_html_e( 'detected from your location', 'doctor-ak-portal' ); ?></em></span>
			<button type="button" class="dak-labs-linkbtn" data-dak-loc-clear><?php esc_html_e( 'Show all cities', 'doctor-ak-portal' ); ?></button>
		</p>

		<div class="dak-labs-layout" data-dak-labs-after-loc>
			<section class="dak-labs-card" id="dak-labs-picker" aria-labelledby="dak-labs-pick-title">
				<h2 id="dak-labs-pick-title"><span class="dak-labs-num">1</span><span data-dak-labs-pick-heading><?php esc_html_e( 'Choose your tests', 'doctor-ak-portal' ); ?></span></h2>

				<label class="dak-labs-search">
					<?php echo $dak_icons['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="dak-visually-hidden"><?php esc_html_e( 'Search tests', 'doctor-ak-portal' ); ?></span>
					<input type="search" data-dak-labs-search placeholder="<?php esc_attr_e( 'Search tests — e.g. CBC, sugar, thyroid', 'doctor-ak-portal' ); ?>" autocomplete="off">
				</label>

				<?php if ( ! empty( $promo['popular'] ) ) : ?>
					<div class="dak-labs-popular" aria-label="<?php esc_attr_e( 'Popular tests', 'doctor-ak-portal' ); ?>">
						<span><?php esc_html_e( 'Popular:', 'doctor-ak-portal' ); ?></span>
						<?php foreach ( $catalog['tests'] as $test ) : ?>
							<?php if ( in_array( $test['name'], wp_list_pluck( $promo['popular'], 'name' ), true ) ) : ?>
								<button type="button" class="dak-labs-chip" data-dak-labs-toggle="<?php echo esc_attr( $test['id'] ); ?>" aria-pressed="false">+ <?php echo esc_html( $test['name'] ); ?></button>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( $dak_bundles ) : ?>
					<?php // Shown by doctor-ak-lab-tests-page.js while the patient is building a custom package. ?>
					<div class="dak-labs-custom-bar" data-dak-custom-bar aria-live="polite" hidden>
						<span class="dak-labs-bundle-icon" aria-hidden="true"><?php echo $dak_icons['tag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="dak-labs-custom-bar-text">
							<strong data-dak-custom-bar-title><?php esc_html_e( 'Building your custom package', 'doctor-ak-portal' ); ?></strong>
							<span data-dak-custom-bar-text></span>
							<span class="dak-labs-bundle-meter" aria-hidden="true"><span data-dak-custom-bar-fill></span></span>
						</span>
						<span class="dak-labs-custom-bar-actions">
							<a class="dak-button dak-button-primary dak-button-sm" href="#dak-labs-book" data-dak-custom-bar-go hidden><?php esc_html_e( 'Review package', 'doctor-ak-portal' ); ?></a>
							<button type="button" class="dak-labs-linkbtn" data-dak-custom-stop><?php esc_html_e( 'Cancel package', 'doctor-ak-portal' ); ?></button>
						</span>
					</div>
				<?php endif; ?>

				<ul class="dak-labs-tests" data-dak-labs-list>
					<?php foreach ( $catalog['tests'] as $test ) : ?>
						<li class="dak-labs-test" data-dak-labs-test="<?php echo esc_attr( $test['id'] ); ?>" data-search="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] . ' ' . $test['sample'] ) ); ?>">
							<div class="dak-labs-test-main">
								<?php if ( ! empty( $test_urls[ $test['id'] ] ) ) : ?>
									<a class="dak-labs-test-link" href="<?php echo esc_url( $test_urls[ $test['id'] ] ); ?>"><?php echo esc_html( $test['name'] ); ?></a>
								<?php else : ?>
									<strong><?php echo esc_html( $test['name'] ); ?></strong>
								<?php endif; ?>
								<span class="dak-labs-test-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $test['sample'] ? sprintf( /* translators: %s: sample type. */ __( '%s sample', 'doctor-ak-portal' ), $test['sample'] ) : '', $test['report'] ? sprintf( /* translators: %s: e.g. "Same day". */ __( 'Report: %s', 'doctor-ak-portal' ), $test['report'] ) : '' ) ) ) ); ?></span>
								<?php if ( '' !== $test['prep'] ) : ?>
									<span class="dak-labs-prep"><?php echo $dak_icons['alert']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( $test['prep'] ); ?></span>
								<?php endif; ?>
							</div>
							<div class="dak-labs-test-side">
								<span class="dak-labs-test-price">
									<?php
									/* translators: %s: lowest price. */
									echo esc_html( sprintf( __( 'from %s', 'doctor-ak-portal' ), $dak_money( $test['from'] ) ) );
									?>
								</span>
								<span class="dak-labs-test-labs"><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( '%d lab', '%d labs', $test['labs'], 'doctor-ak-portal' ), $test['labs'] ) ); ?></span>
								<button type="button" class="dak-labs-add" data-dak-labs-toggle="<?php echo esc_attr( $test['id'] ); ?>" aria-pressed="false" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Add %s', 'doctor-ak-portal' ), $test['name'] ) ); ?>"><?php esc_html_e( 'Add', 'doctor-ak-portal' ); ?></button>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="dak-labs-nomatch" data-dak-labs-nomatch hidden><?php esc_html_e( 'No tests match your search.', 'doctor-ak-portal' ); ?></p>
				<p class="dak-labs-nomatch dak-labs-packmatch" data-dak-labs-packmatch hidden><a href="#dak-labs-packages-title" data-dak-labs-packmatch-text></a></p>
				<p class="dak-labs-nomatch" data-dak-labs-nocity hidden><?php esc_html_e( 'None of our partner labs here offers online booking yet. Please try another city, or call us.', 'doctor-ak-portal' ); ?></p>
			</section>

			<section class="dak-labs-card dak-labs-book" id="dak-labs-book" aria-labelledby="dak-labs-book-title" data-dak-labs-book hidden>
				<h2 id="dak-labs-book-title"><span class="dak-labs-num">2</span><?php esc_html_e( 'Your cart', 'doctor-ak-portal' ); ?></h2>

				<ul class="dak-labs-picked" data-dak-labs-picked aria-label="<?php esc_attr_e( 'In your cart', 'doctor-ak-portal' ); ?>"></ul>

				<?php if ( $dak_bundles ) : ?>
					<?php // Filled by doctor-ak-lab-tests-page.js: the custom package chosen (tier reached, next one) — or, not chosen, the offer to book these tests as one. ?>
					<div class="dak-labs-bundle dak-labs-cart-bundle" data-dak-labs-bundle aria-live="polite" hidden>
						<span class="dak-labs-bundle-icon" aria-hidden="true"><?php echo $dak_icons['tag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="dak-labs-bundle-text">
							<strong data-dak-bundle-title></strong>
							<span data-dak-bundle-text></span>
							<span class="dak-labs-bundle-meter" aria-hidden="true"><span data-dak-bundle-fill></span></span>
							<span class="dak-labs-bundle-steps" data-dak-bundle-steps></span>
							<span class="dak-labs-bundle-actions">
								<button type="button" class="dak-button dak-button-primary dak-button-sm" data-dak-custom-start hidden><?php esc_html_e( 'Book as a custom package', 'doctor-ak-portal' ); ?></button>
								<button type="button" class="dak-labs-linkbtn" data-dak-custom-stop hidden><?php esc_html_e( 'Book as separate tests instead', 'doctor-ak-portal' ); ?></button>
							</span>
						</span>
					</div>
				<?php endif; ?>

				<div class="dak-labs-cartform" data-dak-labs-form>
					<p class="dak-labs-package-note" data-dak-labs-package-note hidden></p>
					<p class="dak-labs-labs-note" data-dak-labs-choices></p>

					<?php // Filled by doctor-ak-lab-tests-page.js: the labs that can take the whole cart, grouped by area. ?>
					<div class="dak-labs-labpick" data-dak-labs-labpick hidden>
						<h3 class="dak-labs-labpick-title"><?php esc_html_e( 'Choose a lab', 'doctor-ak-portal' ); ?></h3>
						<label class="dak-labs-search dak-labs-labsearch">
							<?php echo $dak_icons['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="dak-visually-hidden"><?php esc_html_e( 'Find a lab by city or area', 'doctor-ak-portal' ); ?></span>
							<input type="search" data-dak-labs-labsearch placeholder="<?php esc_attr_e( 'Type a city or area — e.g. Karachi, North Nazimabad', 'doctor-ak-portal' ); ?>" autocomplete="off">
						</label>
						<div class="dak-labs-labgroups" data-dak-labs-labgroups aria-live="polite"></div>
						<p class="dak-labs-nomatch" data-dak-labs-labnone hidden><?php esc_html_e( 'No lab here offers all of these tests. Remove a test from your cart, or type another area or city above to widen the search.', 'doctor-ak-portal' ); ?></p>
					</div>

					<div class="dak-labs-footer">
						<div class="dak-labs-total">
							<span data-dak-labs-total-label><?php esc_html_e( 'From', 'doctor-ak-portal' ); ?></span>
							<strong data-dak-labs-total>Rs. 0</strong>
							<span data-dak-labs-total-hint><?php esc_html_e( 'Lowest price nearby · compare labs next', 'doctor-ak-portal' ); ?></span>
						</div>
						<a class="dak-button dak-button-primary" data-dak-labs-checkout href="<?php echo esc_url( $compare_url ); ?>"><?php esc_html_e( 'Compare labs', 'doctor-ak-portal' ); ?></a>
					</div>
				</div>
			</section>
		</div>

		<?php if ( $labs ) : ?>
			<section class="dak-labs-section" aria-labelledby="dak-labs-partners-title" data-dak-labs-partners>
				<div class="dak-labs-section-head">
					<h2 id="dak-labs-partners-title" data-dak-labs-partners-title data-in="<?php echo esc_attr( __( 'Partner labs in %s', 'doctor-ak-portal' ) ); ?>"><?php esc_html_e( 'Our partner labs', 'doctor-ak-portal' ); ?></h2>
					<?php if ( '' !== $labs_url ) : ?>
						<a class="dak-labs-more" href="<?php echo esc_url( $labs_url ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'View %d lab', 'View all %d labs', $labs_total, 'doctor-ak-portal' ), $labs_total ) ); ?><?php echo $icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
				</div>
				<ul class="dak-labs-labgrid dak-labs-labgrid-compact">
					<?php foreach ( $labs as $dak_lab ) : ?>
						<li class="dak-labs-labcard" data-city="<?php echo esc_attr( $dak_lab['city_key'] ); ?>">
							<a class="dak-labs-labcard-link" href="<?php echo esc_url( $dak_lab['url'] ); ?>">
								<span class="dak-labs-logo">
									<?php if ( '' !== $dak_lab['logo_url'] ) : ?>
										<img src="<?php echo esc_url( $dak_lab['logo_url'] ); ?>" alt="" width="48" height="48" loading="lazy">
									<?php else : ?>
										<span><?php echo esc_html( \DoctorAKPortal\Frontend\Lab_Browse::initials( $dak_lab['name'] ) ); ?></span>
									<?php endif; ?>
								</span>
								<span class="dak-labs-labcard-title">
									<strong><?php echo esc_html( $dak_lab['name'] ); ?></strong>
									<span><?php echo esc_html( implode( ' · ', array_filter( array( $dak_lab['place'], sprintf( /* translators: %d: number of tests. */ _n( '%d test', '%d tests', $dak_lab['tests'], 'doctor-ak-portal' ), $dak_lab['tests'] ), $dak_lab['max_discount'] > 0 ? sprintf( /* translators: %d: percent. */ __( 'up to %d%% off', 'doctor-ak-portal' ), $dak_lab['max_discount'] ) : '' ) ) ) ); ?></span>
								</span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<div class="dak-labs-cart" data-dak-labs-cart hidden>
			<span class="dak-labs-cart-text" data-dak-labs-cart-text></span>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( $compare_url ); ?>" data-dak-labs-cart-go><?php esc_html_e( 'Compare labs', 'doctor-ak-portal' ); ?></a>
		</div>
	<?php endif; ?>
</div>

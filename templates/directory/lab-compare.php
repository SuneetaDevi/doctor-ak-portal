<?php
/**
 * Template: compare labs for the cart (/lab-tests/compare/).
 *
 * The patient's location and cart on top; then every lab in their city
 * that can take the whole cart, side by side (a horizontal row of columns
 * on wide screens, stacked cards on phones): total price, distance, rating,
 * home collection and lab-visit times. "Choose this lab" goes to checkout
 * with that lab. Labs missing some tests are listed underneath. There is
 * no location form: without a location yet, every lab shows and the page
 * script detects the patient's city and reloads with the labs there.
 *
 * doctor-ak-lab-tests-page.js re-sorts (price / distance / rating) and,
 * when the patient shares their device location, replaces the distances
 * with ones from where they are.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array|null $location     Lab_Geo::current().
 * @var array      $cities       Lab_Geo::cities().
 * @var array      $compare      Lab_Compare::build().
 * @var array      $quote        Lab_Cart::quote().
 * @var string     $compare_url  This page.
 * @var string     $checkout_url Checkout.
 * @var string     $landing_url  The lab-tests page.
 * @var string     $phone        The website's phone number.
 * @var array      $icons        Lab_Browse::icons().
 * @var string     $crumbs       Breadcrumb HTML.
 */

use DoctorAKPortal\Frontend\Lab_Browse;
use DoctorAKPortal\Includes\Lab_Catalog;
use DoctorAKPortal\Includes\Lab_Geo;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; $crumbs is built escaped by Lab_Browse::crumbs_html(); stars_html() escapes.

$dak_rows     = $compare['rows'];
$dak_covering = array_values(
	array_filter(
		$dak_rows,
		function ( $row ) {
			return $row['covers'];
		}
	)
);
$dak_partial  = array_values(
	array_filter(
		$dak_rows,
		function ( $row ) {
			return ! $row['covers'];
		}
	)
);
$dak_badges   = array(
	'cheapest' => __( 'Best price', 'doctor-ak-portal' ),
	'nearest'  => __( 'Nearest', 'doctor-ak-portal' ),
	'top'      => __( 'Top rated', 'doctor-ak-portal' ),
);
$dak_items    = array();

if ( $quote['package'] ) {
	$dak_items[] = $quote['package']['name'];
}

foreach ( $quote['tests'] as $dak_line ) {
	$dak_items[] = $dak_line['name'];
}

// Labs that can take the cart, grouped by area: the patient's own area
// first, then by name (each group keeps the cheapest-first order).
$dak_groups  = array();
$dak_my_area = $location ? (string) $location['area_name'] : '';

foreach ( $dak_covering as $dak_row ) {
	$dak_group = '' !== $dak_row['area_group'] ? $dak_row['area_group'] : __( 'Other areas', 'doctor-ak-portal' );

	$dak_groups[ $dak_group ][] = $dak_row;
}

uksort(
	$dak_groups,
	function ( $a, $b ) use ( $dak_my_area ) {
		$a_mine = '' !== $dak_my_area && 0 === strcasecmp( $a, $dak_my_area );
		$b_mine = '' !== $dak_my_area && 0 === strcasecmp( $b, $dak_my_area );

		return $a_mine === $b_mine ? strcasecmp( $a, $b ) : ( $a_mine ? -1 : 1 );
	}
);

$dak_place = $location ? Lab_Geo::label( $location ) : '';
$dak_tel   = '' !== $phone ? preg_replace( '/[^0-9+]/', '', $phone ) : '';
?>
<div class="dak-portal dak-labs-page dak-labs-browse dak-labs-compare" data-dak-compare>
	<?php echo $crumbs; ?>

	<header class="dak-labs-head dak-labs-co-head">
		<div class="dak-labs-head-text">
			<span class="dak-labs-kicker"><?php echo $icons['flask']; ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1><?php esc_html_e( 'Compare labs', 'doctor-ak-portal' ); ?></h1>
			<p>
				<?php
				echo esc_html(
					$location
						/* translators: %s: e.g. "Clifton, Karachi". */
						? sprintf( __( 'Labs near %s that offer everything in your cart — compare price, distance and patient ratings, then choose one.', 'doctor-ak-portal' ), $dak_place )
						: __( 'Labs that offer everything in your cart — compare price, distance and patient ratings, then choose one.', 'doctor-ak-portal' )
				);
				?>
			</p>
		</div>
		<ol class="dak-labs-progress" aria-label="<?php esc_attr_e( 'Booking steps', 'doctor-ak-portal' ); ?>">
			<li class="is-done"><span><?php echo $icons['check']; ?></span><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></li>
			<li class="is-current" aria-current="step"><span>2</span><?php esc_html_e( 'Choose a lab', 'doctor-ak-portal' ); ?></li>
			<li><span>3</span><?php esc_html_e( 'Time & confirm', 'doctor-ak-portal' ); ?></li>
		</ol>
	</header>

	<?php if ( $quote['dropped'] ) : ?>
		<div class="dak-alert dak-alert-info dak-labs-co-alert" role="status"><?php esc_html_e( 'Something in your cart can no longer be booked online, so we took it out.', 'doctor-ak-portal' ); ?></div>
	<?php endif; ?>

	<?php if ( ! $location ) : ?>
		<?php // For the page script: detect the patient's city (no form). ?>
		<script type="application/json" data-dak-loc-cities><?php echo wp_json_encode( Lab_Geo::script_data(), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	<?php endif; ?>

	<?php if ( ! $quote['count'] ) : ?>
		<section class="dak-labs-card dak-labs-co-empty">
			<span class="dak-labs-co-empty-icon"><?php echo $icons['cart']; ?></span>
			<h2><?php esc_html_e( 'Your cart is empty', 'doctor-ak-portal' ); ?></h2>
			<p><?php esc_html_e( 'Add the tests you need — or a health package — and we’ll compare the labs near you.', 'doctor-ak-portal' ); ?></p>
			<?php if ( '' !== $landing_url ) : ?>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( $landing_url ); ?>#dak-labs-picker"><?php esc_html_e( 'Browse lab tests', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</section>
	<?php else : ?>
		<script type="application/json" id="dak-compare-data">
		<?php
		echo wp_json_encode(
			array(
				'area' => $location && $location['area_point'] ? $location['area_point'] : null,
				'labs' => array_map(
					function ( $row ) {
						return array(
							'id'     => $row['id'],
							'points' => array_map(
								function ( $p ) {
									return array( $p['lat'], $p['lng'] );
								},
								$row['points']
							),
						);
					},
					$dak_rows
				),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);
		?>
		</script>

		<section class="dak-labs-cmp-bar" aria-label="<?php esc_attr_e( 'Your location and cart', 'doctor-ak-portal' ); ?>">
			<div class="dak-labs-cmp-bar-item">
				<?php echo $icons['pin']; ?>
				<span>
					<strong><?php echo esc_html( '' !== $dak_place ? $dak_place : __( 'All cities', 'doctor-ak-portal' ) ); ?></strong>
				</span>
			</div>
			<div class="dak-labs-cmp-bar-item">
				<?php echo $icons['cart']; ?>
				<span>
					<strong><?php echo esc_html( sprintf( /* translators: %d: number of items. */ _n( '%d item', '%d items', $quote['count'], 'doctor-ak-portal' ), $quote['count'] ) ); ?>:</strong>
					<?php echo esc_html( wp_trim_words( implode( ', ', $dak_items ), 18 ) ); ?>
					<a href="<?php echo esc_url( $landing_url ); ?>#dak-labs-book"><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></a>
				</span>
			</div>
		</section>

		<?php
		// Custom package (Lab_Bundles) — only when the patient chose "Build
		// your own package": the single tests in the cart, booked together at
		// whichever lab is chosen below.
		$dak_single = ! empty( $quote['custom'] ) ? count( $quote['tests'] ) : 0;
		$dak_tier   = \DoctorAKPortal\Includes\Lab_Bundles::tier( $dak_single );
		$dak_next   = \DoctorAKPortal\Includes\Lab_Bundles::next( $dak_single );
		?>
		<?php if ( $dak_single && ( $dak_tier || $dak_next ) ) : ?>
			<div class="dak-labs-bundle dak-labs-cmp-bundle <?php echo $dak_tier ? 'is-on' : 'is-hint'; ?>">
				<span class="dak-labs-bundle-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg></span>
				<span class="dak-labs-bundle-text">
					<?php if ( $dak_tier ) : ?>
						<strong><?php echo esc_html( \DoctorAKPortal\Includes\Lab_Bundles::label( $dak_tier['percent'] ) ); ?></strong>
						<span><?php echo esc_html( sprintf( /* translators: 1: number of tests, 2: percent off. */ __( 'Your %1$d tests are booked together at one lab, so the prices below already include %2$d%% off.', 'doctor-ak-portal' ), $dak_single, $dak_tier['percent'] ) ); ?></span>
					<?php else : ?>
						<strong><?php esc_html_e( 'Your custom package', 'doctor-ak-portal' ); ?></strong>
						<span><?php echo esc_html( \DoctorAKPortal\Includes\Lab_Bundles::summary() ); ?></span>
					<?php endif; ?>
					<?php if ( $dak_next ) : ?>
						<span class="dak-labs-bundle-next"><?php echo esc_html( \DoctorAKPortal\Includes\Lab_Bundles::nudge( $dak_next, false ) . '.' ); ?> <a href="<?php echo esc_url( $landing_url ); ?>#dak-labs-picker"><?php esc_html_e( 'Add tests', 'doctor-ak-portal' ); ?></a></span>
					<?php endif; ?>
				</span>
			</div>
		<?php endif; ?>

		<?php if ( $compare['outside'] ) : ?>
			<div class="dak-alert dak-alert-info dak-labs-co-alert" role="status"><?php esc_html_e( 'No lab in your city offers this health package yet — these labs elsewhere do.', 'doctor-ak-portal' ); ?></div>
		<?php endif; ?>

		<?php if ( ! $dak_covering ) : ?>
			<section class="dak-labs-card dak-labs-cmp-none">
				<h2><?php esc_html_e( 'No single lab here offers all of these tests', 'doctor-ak-portal' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						$dak_partial
							? __( 'One booking is with one lab. Remove the tests a lab doesn’t offer (below), or book them separately.', 'doctor-ak-portal' )
							: __( 'None of our partner labs in your city offers these tests yet. Try another area or city, or call us and we’ll help.', 'doctor-ak-portal' )
					);
					?>
				</p>
				<p class="dak-labs-co-more">
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $landing_url ); ?>#dak-labs-book"><?php esc_html_e( 'Edit my cart', 'doctor-ak-portal' ); ?></a>
					<?php if ( '' !== $dak_tel ) : ?>
						<a href="tel:<?php echo esc_attr( $dak_tel ); ?>"><?php echo $icons['phone']; ?><?php echo esc_html( $phone ); ?></a>
					<?php endif; ?>
				</p>
			</section>
		<?php else : ?>
			<div class="dak-labs-cmp-tools">
				<p class="dak-labs-cmp-count">
					<?php
					/* translators: 1: number of labs, 2: place. */
					echo esc_html( sprintf( _n( '%1$d lab in %2$s can do all your tests', '%1$d labs in %2$s can do all your tests', count( $dak_covering ), 'doctor-ak-portal' ), count( $dak_covering ), $location ? $location['city_name'] : '' ) );
					?>
				</p>
				<div class="dak-labs-cmp-sort" role="radiogroup" aria-label="<?php esc_attr_e( 'Sort labs by', 'doctor-ak-portal' ); ?>" data-dak-cmp-sort hidden>
					<span><?php esc_html_e( 'Sort:', 'doctor-ak-portal' ); ?></span>
					<label class="dak-labs-pill"><input type="radio" name="dak_cmp_sort" value="price" checked><span><?php esc_html_e( 'Best price', 'doctor-ak-portal' ); ?></span></label>
					<label class="dak-labs-pill"><input type="radio" name="dak_cmp_sort" value="distance"><span><?php esc_html_e( 'Nearest', 'doctor-ak-portal' ); ?></span></label>
					<label class="dak-labs-pill"><input type="radio" name="dak_cmp_sort" value="rating"><span><?php esc_html_e( 'Top rated', 'doctor-ak-portal' ); ?></span></label>
				</div>
				<button type="button" class="dak-button dak-button-secondary dak-button-sm dak-labs-loc-gps" data-dak-cmp-gps hidden><?php echo $icons['gps']; ?><?php esc_html_e( 'Use my location for exact distances', 'doctor-ak-portal' ); ?></button>
				<p class="dak-labs-loc-status" data-dak-cmp-status role="status" aria-live="polite"></p>
			</div>

			<?php if ( count( $dak_covering ) > 1 ) : ?>
				<label class="dak-labs-search dak-labs-cmp-filter">
					<?php echo $icons['search']; ?>
					<span class="dak-visually-hidden"><?php esc_html_e( 'Find a lab by area or name', 'doctor-ak-portal' ); ?></span>
					<input type="search" data-dak-cmp-filter placeholder="<?php esc_attr_e( 'Type an area or lab — e.g. North Nazimabad', 'doctor-ak-portal' ); ?>" autocomplete="off">
				</label>
			<?php endif; ?>

			<?php foreach ( $dak_groups as $dak_group_name => $dak_group_rows ) : ?>
			<section class="dak-labs-cmp-group" data-dak-cmp-group>
				<h2 class="dak-labs-cmp-group-title">
					<?php echo $icons['pin']; ?>
					<?php echo esc_html( $dak_group_name ); ?>
					<span><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( '%d lab', '%d labs', count( $dak_group_rows ), 'doctor-ak-portal' ), count( $dak_group_rows ) ) ); ?></span>
				</h2>
			<ol class="dak-labs-cmp" data-dak-cmp-list>
				<?php foreach ( $dak_group_rows as $dak_row ) : ?>
					<?php $dak_chosen = $compare['chosen'] === $dak_row['id']; ?>
					<li class="dak-labs-cmp-card<?php echo $dak_chosen ? ' is-chosen' : ''; ?>" data-dak-cmp-lab="<?php echo esc_attr( $dak_row['id'] ); ?>" data-search="<?php echo esc_attr( $dak_row['search'] ); ?>" data-price="<?php echo esc_attr( $dak_row['subtotal'] ); ?>" data-distance="<?php echo esc_attr( null === $dak_row['distance'] ? '' : $dak_row['distance'] ); ?>" data-rating="<?php echo esc_attr( null === $dak_row['rating_average'] ? '' : $dak_row['rating_average'] ); ?>" data-reviews="<?php echo esc_attr( $dak_row['rating_count'] ); ?>">
						<div class="dak-labs-cmp-badges">
							<?php foreach ( $dak_row['badges'] as $dak_badge ) : ?>
								<span class="dak-labs-tag is-best" data-dak-cmp-badge="<?php echo esc_attr( $dak_badge ); ?>"><?php echo esc_html( $dak_badges[ $dak_badge ] ); ?></span>
							<?php endforeach; ?>
							<?php if ( $dak_chosen ) : ?>
								<span class="dak-labs-tag"><?php esc_html_e( 'Your choice', 'doctor-ak-portal' ); ?></span>
							<?php endif; ?>
						</div>

						<div class="dak-labs-cmp-id">
							<span class="dak-labs-logo">
								<?php if ( '' !== $dak_row['logo_url'] ) : ?>
									<img src="<?php echo esc_url( $dak_row['logo_url'] ); ?>" alt="" width="44" height="44" loading="lazy">
								<?php else : ?>
									<span><?php echo esc_html( Lab_Browse::initials( $dak_row['name'] ) ); ?></span>
								<?php endif; ?>
							</span>
							<span>
								<strong><?php echo esc_html( $dak_row['name'] ); ?></strong>
								<?php if ( '' !== $dak_row['place'] ) : ?>
									<em><?php echo esc_html( $dak_row['place'] ); ?></em>
								<?php endif; ?>
								<?php if ( $dak_row['other_areas'] ) : ?>
									<em class="dak-labs-cmp-also"><?php echo esc_html( sprintf( /* translators: %s: area names. */ __( 'Also in: %s', 'doctor-ak-portal' ), implode( ', ', $dak_row['other_areas'] ) ) ); ?></em>
								<?php endif; ?>
							</span>
						</div>

						<dl class="dak-labs-cmp-facts">
							<div class="dak-labs-cmp-price">
								<dt><?php esc_html_e( 'Total for your tests', 'doctor-ak-portal' ); ?></dt>
								<dd>
									<strong><?php echo esc_html( Lab_Catalog::money( $dak_row['subtotal'] ) ); ?></strong>
									<?php if ( $dak_row['savings'] > 0 ) : ?>
										<span class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %s: amount. */ __( 'You save %s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_row['savings'] ) ) ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $dak_row['bundle_percent'] ) ) : ?>
										<span class="dak-labs-bundle-tag"><?php echo esc_html( \DoctorAKPortal\Includes\Lab_Bundles::label( $dak_row['bundle_percent'] ) ); ?></span>
									<?php endif; ?>
									<?php if ( null !== $dak_row['package_price'] ) : ?>
										<span class="dak-labs-cmp-pack">
											<?php
											/* translators: 1: package name, 2: price. */
											echo esc_html( sprintf( __( '%1$s: %2$s', 'doctor-ak-portal' ), $quote['package']['name'], Lab_Catalog::money( $dak_row['package_price'] ) ) );
											?>
											<?php if ( $dak_row['package_original'] > 0 ) : ?>
												<s><?php echo esc_html( Lab_Catalog::money( $dak_row['package_original'] ) ); ?></s>
											<?php endif; ?>
										</span>
									<?php endif; ?>
								</dd>
							</div>
							<div>
								<dt><?php echo $icons['route']; ?><?php esc_html_e( 'Distance', 'doctor-ak-portal' ); ?></dt>
								<dd data-dak-cmp-distance>
									<?php
									if ( null !== $dak_row['distance'] ) {
										echo esc_html(
											$dak_row['distance'] < 1
												/* translators: %s: area. */
												? sprintf( __( 'Under 1 km from %s', 'doctor-ak-portal' ), $location['area_name'] )
												/* translators: 1: km, 2: area. */
												: sprintf( __( '%1$s km from %2$s', 'doctor-ak-portal' ), number_format_i18n( $dak_row['distance'], 1 ), $location['area_name'] )
										);
									} elseif ( ! $dak_row['points'] ) {
										esc_html_e( 'Not on the map yet', 'doctor-ak-portal' );
									} else {
										esc_html_e( 'Choose your area or share your location', 'doctor-ak-portal' );
									}
									?>
									<?php if ( $dak_row['centres'] > 0 ) : ?>
										<span><?php echo esc_html( sprintf( /* translators: %d: number of centres. */ _n( '%d collection centre', '%d collection centres', $dak_row['centres'], 'doctor-ak-portal' ), $dak_row['centres'] ) ); ?></span>
									<?php endif; ?>
								</dd>
							</div>
							<div class="dak-labs-cmp-rating">
								<dt><?php echo $icons['star']; ?><?php esc_html_e( 'Patient rating', 'doctor-ak-portal' ); ?></dt>
								<dd>
									<?php if ( null !== $dak_row['rating_average'] ) : ?>
										<?php echo Lab_Browse::stars_html( $dak_row['rating_average'], sprintf( /* translators: %s: rating. */ __( '%s out of 5 stars', 'doctor-ak-portal' ), number_format_i18n( $dak_row['rating_average'], 1 ) ) ); ?>
										<strong><?php echo esc_html( number_format_i18n( $dak_row['rating_average'], 1 ) ); ?></strong>
										<span><?php echo esc_html( sprintf( /* translators: %d: number of reviews. */ _n( '(%d review)', '(%d reviews)', $dak_row['rating_count'], 'doctor-ak-portal' ), $dak_row['rating_count'] ) ); ?></span>
									<?php else : ?>
										<span class="dak-labs-muted"><?php esc_html_e( 'No reviews yet', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</dd>
							</div>
							<div>
								<dt><?php echo $icons['home']; ?><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></dt>
								<dd>
									<?php if ( $dak_row['home'] ) : ?>
										<strong><?php echo esc_html( $dak_row['home_fee'] > 0 ? '+' . Lab_Catalog::money( $dak_row['home_fee'] ) : __( 'Free', 'doctor-ak-portal' ) ); ?></strong>
										<?php if ( '' !== $dak_row['home_next'] ) : ?>
											<span><?php echo esc_html( sprintf( /* translators: %s: e.g. "Today, 3 – 4 pm". */ __( 'Next: %s', 'doctor-ak-portal' ), $dak_row['home_next'] ) ); ?></span>
										<?php endif; ?>
										<?php if ( false === $dak_row['serves_area'] ) : ?>
											<span class="dak-labs-warn"><?php esc_html_e( 'May not cover your area — the lab will confirm', 'doctor-ak-portal' ); ?></span>
										<?php endif; ?>
									<?php else : ?>
										<span class="dak-labs-muted"><?php esc_html_e( 'Not available', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</dd>
							</div>
							<div>
								<dt><?php echo $icons['clock']; ?><?php esc_html_e( 'Lab visit', 'doctor-ak-portal' ); ?></dt>
								<dd>
									<?php if ( '' !== $dak_row['visit_next'] ) : ?>
										<strong><?php echo esc_html( sprintf( /* translators: %s: e.g. "Today, 3 – 4 pm". */ __( 'Next: %s', 'doctor-ak-portal' ), $dak_row['visit_next'] ) ); ?></strong>
									<?php else : ?>
										<span class="dak-labs-muted"><?php esc_html_e( 'No times in the coming days', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
									<?php foreach ( $dak_row['visit_hours'] as $dak_hours ) : ?>
										<span><?php echo esc_html( $dak_hours ); ?></span>
									<?php endforeach; ?>
								</dd>
							</div>
						</dl>

						<form class="dak-labs-cmp-choose" method="get" action="<?php echo esc_url( $checkout_url ); ?>">
							<input type="hidden" name="lab" value="<?php echo esc_attr( $dak_row['id'] ); ?>">
							<button type="submit" class="dak-button <?php echo $dak_chosen || 1 === count( $dak_covering ) ? 'dak-button-primary' : 'dak-button-secondary'; ?>">
								<?php echo esc_html( $dak_chosen ? __( 'Continue with this lab', 'doctor-ak-portal' ) : __( 'Choose this lab', 'doctor-ak-portal' ) ); ?>
								<span class="dak-visually-hidden"> — <?php echo esc_html( $dak_row['name'] ); ?></span>
							</button>
						</form>
						<a class="dak-labs-cmp-more" href="<?php echo esc_url( $dak_row['url'] ); ?>"><?php esc_html_e( 'Lab details & reviews', 'doctor-ak-portal' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ol>
			</section>
			<?php endforeach; ?>
			<p class="dak-labs-nomatch" data-dak-cmp-filter-none hidden><?php esc_html_e( 'No lab here matches that area or name.', 'doctor-ak-portal' ); ?></p>
		<?php endif; ?>

		<?php if ( $dak_partial ) : ?>
			<details class="dak-labs-card dak-labs-cmp-partial"<?php echo $dak_covering ? '' : ' open'; ?>>
				<summary><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( '%d more lab offers some of your tests', '%d more labs offer some of your tests', count( $dak_partial ), 'doctor-ak-portal' ), count( $dak_partial ) ) ); ?></summary>
				<ul>
					<?php foreach ( $dak_partial as $dak_row ) : ?>
						<li>
							<strong><?php echo esc_html( $dak_row['name'] ); ?></strong>
							<span><?php echo esc_html( sprintf( /* translators: %s: test names. */ __( 'Doesn’t offer: %s', 'doctor-ak-portal' ), implode( ', ', $dak_row['missing'] ) ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>

		<p class="dak-labs-co-more dak-labs-cmp-foot">
			<?php esc_html_e( 'Prices are per lab for exactly the tests in your cart. You pay the lab at collection.', 'doctor-ak-portal' ); ?>
			<?php if ( '' !== $dak_tel ) : ?>
				<a href="tel:<?php echo esc_attr( $dak_tel ); ?>"><?php echo $icons['phone']; ?><?php echo esc_html( $phone ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</div>
<?php
// phpcs:enable

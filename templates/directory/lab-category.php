<?php
/**
 * Template: one lab-test category — its tests with their lowest prices
 * (Lab_Browse::render_category()).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $category    Lab_Catalog::category() — { slug, label, tests, from }.
 * @var array  $tests       Its tests (Lab_Catalog::tests() entries + url, book_url).
 * @var array  $others      Every category: [ { label, url, current } ].
 * @var string $landing_url Lab-tests page.
 * @var string $labs_url    All partner labs.
 * @var string $phone       Website phone number.
 * @var array  $icons       Inline SVG icons.
 * @var string $crumbs_html Breadcrumb HTML (escaped).
 * @var string $schema_html JSON-LD (escaped).
 */

use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; *_html are built escaped in Lab_Browse.
?>
<div class="dak-portal dak-labs-page dak-labs-browse">
	<?php echo $crumbs_html; ?>

	<header class="dak-labs-head dak-labs-head-simple">
		<div class="dak-labs-head-main">
			<span class="dak-labs-kicker"><?php echo $icons['flask']; ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1><?php echo esc_html( sprintf( /* translators: %s: category. */ __( '%s tests', 'doctor-ak-portal' ), $category['label'] ) ); ?></h1>
			<p class="dak-labs-aka">
				<?php
				/* translators: 1: number of tests, 2: lowest price. */
				echo esc_html( sprintf( _n( '%1$d test · from %2$s · compare prices across our partner labs', '%1$d tests · from %2$s · compare prices across our partner labs', $category['tests'], 'doctor-ak-portal' ), $category['tests'], Lab_Catalog::money( $category['from'] ) ) );
				?>
			</p>
		</div>
	</header>

	<?php if ( count( $others ) > 1 ) : ?>
		<nav class="dak-labs-catnav" aria-label="<?php esc_attr_e( 'Test categories', 'doctor-ak-portal' ); ?>">
			<?php foreach ( $others as $dak_other ) : ?>
				<a class="dak-labs-chip<?php echo $dak_other['current'] ? ' is-on' : ''; ?>" href="<?php echo esc_url( $dak_other['url'] ); ?>"<?php echo $dak_other['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $dak_other['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<section class="dak-labs-card dak-labs-browse-wide" aria-labelledby="dak-labs-cat-list-title" data-dak-filter-scope>
		<h2 id="dak-labs-cat-list-title" class="dak-visually-hidden"><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></h2>

		<?php if ( count( $tests ) > 8 ) : ?>
			<label class="dak-labs-search">
				<?php echo $icons['search']; ?>
				<span class="dak-visually-hidden"><?php esc_html_e( 'Search tests', 'doctor-ak-portal' ); ?></span>
				<input type="search" data-dak-filter placeholder="<?php esc_attr_e( 'Search these tests', 'doctor-ak-portal' ); ?>" autocomplete="off">
			</label>
		<?php endif; ?>

		<ul class="dak-labs-tests" data-dak-filter-list>
			<?php foreach ( $tests as $dak_test ) : ?>
				<li class="dak-labs-test" data-search="<?php echo esc_attr( mb_strtolower( $dak_test['name'] . ' ' . implode( ' ', $dak_test['aliases'] ) . ' ' . $dak_test['sample_type_label'] ) ); ?>">
					<div class="dak-labs-test-main">
						<a class="dak-labs-test-link" href="<?php echo esc_url( $dak_test['url'] ); ?>"><?php echo esc_html( $dak_test['name'] ); ?></a>
						<span class="dak-labs-test-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_test['aliases'] ? implode( ', ', array_slice( $dak_test['aliases'], 0, 3 ) ) : '', $dak_test['sample_type_label'] ? sprintf( /* translators: %s: sample type. */ __( '%s sample', 'doctor-ak-portal' ), $dak_test['sample_type_label'] ) : '', $dak_test['report_time'] ? sprintf( /* translators: %s: e.g. "Same day". */ __( 'Report: %s', 'doctor-ak-portal' ), $dak_test['report_time'] ) : '' ) ) ) ); ?></span>
						<?php if ( '' !== $dak_test['preparation'] ) : ?>
							<span class="dak-labs-prep"><?php echo $icons['alert']; ?><?php echo esc_html( $dak_test['preparation'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="dak-labs-test-side">
						<span class="dak-labs-offer-price">
							<strong><?php echo esc_html( sprintf( /* translators: %s: price. */ __( 'from %s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_test['from'] ) ) ); ?></strong>
							<span>
								<?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( '%d lab', '%d labs', $dak_test['labs'], 'doctor-ak-portal' ), $dak_test['labs'] ) ); ?>
								<?php if ( $dak_test['max_discount'] > 0 ) : ?>
									<em class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( 'up to %d%% off', 'doctor-ak-portal' ), $dak_test['max_discount'] ) ); ?></em>
								<?php endif; ?>
							</span>
						</span>
						<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $dak_test['url'] ); ?>"><?php echo esc_html( $dak_test['labs'] > 1 ? __( 'Compare', 'doctor-ak-portal' ) : __( 'View', 'doctor-ak-portal' ) ); ?></a>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="dak-labs-nomatch" data-dak-filter-empty hidden><?php esc_html_e( 'No tests match your search.', 'doctor-ak-portal' ); ?></p>
	</section>

	<p class="dak-labs-browse-foot">
		<a class="dak-labs-more" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Browse all tests', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
		<?php if ( '' !== $labs_url ) : ?>
			<a class="dak-labs-more" href="<?php echo esc_url( $labs_url ); ?>"><?php esc_html_e( 'Compare partner labs', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
		<?php endif; ?>
	</p>

	<?php echo $schema_html; ?>
</div>
<?php
// phpcs:enable

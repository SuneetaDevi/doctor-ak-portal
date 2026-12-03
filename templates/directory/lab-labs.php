<?php
/**
 * Template: every partner lab taking bookings (/lab-tests/labs/,
 * Lab_Browse::render_labs()).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $labs        Lab_Catalog::labs() entries + url, by name.
 * @var string $cities      Cities, e.g. "Karachi".
 * @var string $landing_url Lab-tests page.
 * @var string $labs_url    This page.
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

	<header class="dak-labs-head dak-labs-head-simple">
		<div class="dak-labs-head-main">
			<span class="dak-labs-kicker"><?php echo $icons['flask']; ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1><?php echo esc_html( '' !== $cities ? sprintf( /* translators: %s: cities. */ __( 'Partner labs in %s', 'doctor-ak-portal' ), $cities ) : __( 'Our partner labs', 'doctor-ak-portal' ) ); ?></h1>
			<p class="dak-labs-aka"><?php esc_html_e( 'Compare what each lab offers and charges, where its centres are and whether it samples at home — then book online.', 'doctor-ak-portal' ); ?></p>
		</div>
	</header>

	<?php if ( ! $labs ) : ?>
		<div class="dak-labs-empty">
			<h2><?php esc_html_e( 'Online lab test booking is coming soon', 'doctor-ak-portal' ); ?></h2>
			<?php if ( '' !== $phone ) : ?>
				<p><?php esc_html_e( 'Meanwhile, call us to book a test:', 'doctor-ak-portal' ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<ul class="dak-labs-labgrid">
			<?php foreach ( $labs as $dak_lab ) : ?>
				<li class="dak-labs-labcard">
					<a class="dak-labs-labcard-link" href="<?php echo esc_url( $dak_lab['url'] ); ?>">
						<span class="dak-labs-logo">
							<?php if ( '' !== $dak_lab['logo_url'] ) : ?>
								<img src="<?php echo esc_url( $dak_lab['logo_url'] ); ?>" alt="" width="48" height="48" loading="lazy">
							<?php else : ?>
								<span><?php echo esc_html( Lab_Browse::initials( $dak_lab['name'] ) ); ?></span>
							<?php endif; ?>
						</span>
						<span class="dak-labs-labcard-title">
							<strong><?php echo esc_html( $dak_lab['name'] ); ?></strong>
							<?php if ( '' !== $dak_lab['place'] ) : ?>
								<span><?php echo $icons['pin']; ?><?php echo esc_html( $dak_lab['place'] ); ?></span>
							<?php endif; ?>
						</span>
					</a>
					<dl class="dak-labs-labcard-stats">
						<div><dt><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $dak_lab['tests'] ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'From', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( Lab_Catalog::money( $dak_lab['from'] ) ); ?></dd></div>
						<?php if ( $dak_lab['max_discount'] > 0 ) : ?>
							<div><dt><?php esc_html_e( 'Discount', 'doctor-ak-portal' ); ?></dt><dd class="dak-labs-off"><?php echo esc_html( sprintf( /* translators: %d: percent. */ __( 'up to %d%%', 'doctor-ak-portal' ), $dak_lab['max_discount'] ) ); ?></dd></div>
						<?php endif; ?>
					</dl>
					<span class="dak-labs-choice-tags">
						<?php if ( $dak_lab['home'] ) : ?>
							<span class="dak-labs-tag"><?php echo esc_html( $dak_lab['home_collection_fee'] > 0 ? sprintf( /* translators: %s: fee. */ __( 'Home sampling +%s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_lab['home_collection_fee'] ) ) : __( 'Free home sampling', 'doctor-ak-portal' ) ); ?></span>
						<?php else : ?>
							<span class="dak-labs-tag is-muted"><?php esc_html_e( 'Lab visit only', 'doctor-ak-portal' ); ?></span>
						<?php endif; ?>
						<?php if ( count( $dak_lab['centres'] ) > 0 ) : ?>
							<span class="dak-labs-tag"><?php echo esc_html( sprintf( /* translators: %d: number of centres. */ _n( '%d centre', '%d centres', count( $dak_lab['centres'] ), 'doctor-ak-portal' ), count( $dak_lab['centres'] ) ) ); ?></span>
						<?php endif; ?>
					</span>
					<a class="dak-labs-more" href="<?php echo esc_url( $dak_lab['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: lab name. */ __( 'Tests and prices at %s', 'doctor-ak-portal' ), $dak_lab['name'] ) ); ?>"><?php esc_html_e( 'Tests & prices', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<p class="dak-labs-browse-foot">
		<a class="dak-labs-more" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Browse all tests', 'doctor-ak-portal' ); ?><?php echo $icons['arrow']; ?></a>
	</p>

	<?php echo $schema_html; ?>
</div>
<?php
// phpcs:enable

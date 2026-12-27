<?php
/**
 * Template: Service row — a wide, stacked card with the copy on one side and
 * the service photo on the other. Used both by the home page's own services
 * section and by the standalone [services_directory] page
 * (Services_Directory::render()), so the two match.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var int    $id           Representative Services row ID for this service name (see Services::grouped_active_for_public_directory()).
 * @var string $name         Service name.
 * @var string $description  Full description — may contain rich-text HTML (bold/italic/lists/links) from the admin's formatting toolbar (excerpted to plain text below), or '' if the admin hasn't added one.
 * @var string $price_label  Formatted price, e.g. "PKR 5,000" or "From PKR 5,000" (varies by doctor) or "Free".
 * @var int    $doctor_count How many doctors offer this service.
 * @var string $image_url    Service image URL, or '' if none uploaded.
 * @var string $profile_url  URL of this service's [service_profile_view] page.
 * @var string $category       Service category slug, or '' if uncategorized. Only present when rendered by Services_Directory (the home page's own services section doesn't pass it).
 * @var string $category_label Service category display label, or ''. Same availability note as $category.
 * @var int    $discount_percent Largest discount currently active across its doctors (0 = none).
 * @var bool   $home_service     A nurse can do it at the patient's home (see Services::grouped_active_for_public_directory()).
 */

// Not every caller of this shared card partial passes category data (the
// home page's own services section doesn't) — default so this stays a
// plain listing there instead of a notice.
$category       = isset( $category ) ? $category : '';
$category_label = isset( $category_label ) ? $category_label : '';
$dak_discount   = isset( $discount_percent ) ? (int) $discount_percent : 0;
$dak_providers  = isset( $doctor_count ) ? (int) $doctor_count : 1;
$dak_at_home    = ! empty( $home_service ) && empty( $requires_doctor );

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_home_service_icons = array(
	'image'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="3.5" width="15" height="13" rx="1.5"/><circle cx="7" cy="8" r="1.5"/><path d="M17.5 13.5l-4-4-3 3-2.5-2.5-5 5"/></svg>',
	'tag'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg>',
	'user'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="7" r="3.2"/><path d="M3.5 17c1-3.5 4-5 6.5-5s5.5 1.5 6.5 5"/></svg>',
	'pulse'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 16.2S3.8 12.4 3.8 8.1A3.1 3.1 0 0 1 10 6.3a3.1 3.1 0 0 1 6.2 1.8c0 4.3-6.2 8.1-6.2 8.1z"/><path d="M6.5 10h2l1-2 1.5 4 1-2h1.5"/></svg>',
	'arrow'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 10h12"/><path d="M11 5.5l4.5 4.5-4.5 4.5"/></svg>',
	'home'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.2 10 3.5l7 5.7"/><path d="M5 8v8.5h10V8"/><path d="M8.3 16.5v-4.3h3.4v4.3"/></svg>',
);

// $description may contain rich-text HTML (bold/italic/lists/links) from the
// admin's formatting toolbar — strip it down to plain text before trimming
// to a word count, so the excerpt never mid-cuts a tag.
$dak_home_service_excerpt = wp_trim_words( wp_strip_all_tags( str_replace( '<', ' <', $description ) ), 22 );
?>
<article class="dak-home-service-row" data-search-name="<?php echo esc_attr( mb_strtolower( $name ) ); ?>" data-search-category="<?php echo esc_attr( $category ); ?>">
	<div class="dak-home-service-row-body">
		<span class="dak-home-service-row-icon" aria-hidden="true"><?php echo $dak_home_service_icons['pulse']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<h3><?php echo esc_html( $name ); ?></h3>

		<?php if ( '' !== $dak_home_service_excerpt ) : ?>
			<p><?php echo esc_html( $dak_home_service_excerpt ); ?></p>
		<?php endif; ?>

		<div class="dak-home-service-row-meta">
			<?php if ( '' !== $category_label ) : ?>
				<span class="dak-home-service-row-chip dak-home-service-row-chip-category"><?php echo esc_html( $category_label ); ?></span>
			<?php endif; ?>

			<?php if ( $dak_at_home ) : ?>
				<span class="dak-home-service-row-chip dak-home-service-row-chip-home">
					<span aria-hidden="true"><?php echo $dak_home_service_icons['home']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php esc_html_e( 'Home service', 'doctor-ak-portal' ); ?>
				</span>
			<?php endif; ?>

			<span class="dak-home-service-row-chip">
				<span aria-hidden="true"><?php echo $dak_home_service_icons['tag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php echo esc_html( $price_label ); ?>
			</span>

			<?php if ( $doctor_count > 0 ) : ?>
				<span class="dak-home-service-row-chip">
					<span aria-hidden="true"><?php echo $dak_home_service_icons['user']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of doctors offering this service. */
							_n( '%d specialist', '%d specialists', $doctor_count, 'doctor-ak-portal' ),
							$doctor_count
						)
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<a class="dak-home-service-row-link" href="<?php echo esc_url( $profile_url ); ?>">
			<span class="dak-home-service-row-link-text"><?php esc_html_e( 'Learn more', 'doctor-ak-portal' ); ?></span>
			<?php echo $dak_home_service_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>
	</div>

	<div class="dak-home-service-row-media">
		<?php if ( $image_url ) : ?>
			<img src="<?php echo esc_url( $image_url ); ?>" alt="">
		<?php else : ?>
			<span class="dak-home-service-row-placeholder" aria-hidden="true"><?php echo $dak_home_service_icons['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		<?php endif; ?>

		<?php if ( $dak_discount > 0 ) : ?>
			<?php require __DIR__ . '/service-discount-tag.php'; ?>
		<?php endif; ?>
	</div>
</article>

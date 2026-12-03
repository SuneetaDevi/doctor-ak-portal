<?php
/**
 * Template: a lab test / lab / category that can't be booked right now.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string $message     What isn't available.
 * @var string $landing_url Lab-tests page.
 * @var string $labs_url    All partner labs.
 * @var string $phone       Website phone number.
 * @var array  $icons       Inline SVG icons.
 * @var string $crumbs_html Breadcrumb HTML (escaped).
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="dak-portal dak-labs-page dak-labs-browse">
	<?php echo $crumbs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped in Lab_Browse. ?>
	<div class="dak-labs-empty">
		<h1><?php echo esc_html( $message ); ?></h1>
		<p>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Browse lab tests', 'doctor-ak-portal' ); ?></a>
			<?php if ( '' !== $phone ) : ?>
				<a class="dak-button dak-button-secondary" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: phone number. */ __( 'Call %s', 'doctor-ak-portal' ), $phone ) ); ?></a>
			<?php endif; ?>
		</p>
	</div>
</div>

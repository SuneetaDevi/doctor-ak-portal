<?php
/**
 * Template: lab portal → Reviews (Lab_Portal). The lab's published reviews
 * — shown as "Verified patient", never with a name.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $lab     The lab.
 * @var array|null $rating  { average, count }.
 * @var array      $reviews Lab_Reviews::for_lab().
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="dak-form-card dak-form-card-padded dak-lab-portal-reviews">
	<?php if ( $rating ) : ?>
		<p class="dak-lab-portal-rating">
			<strong><?php echo esc_html( number_format_i18n( $rating['average'], 1 ) ); ?></strong>
			<span class="dak-lab-admin-stars" aria-hidden="true"><?php echo esc_html( str_repeat( '★', (int) round( $rating['average'] ) ) . str_repeat( '☆', 5 - (int) round( $rating['average'] ) ) ); ?></span>
			<span><?php echo esc_html( sprintf( /* translators: %d: number of reviews. */ _n( 'from %d review', 'from %d reviews', $rating['count'], 'doctor-ak-portal' ), $rating['count'] ) ); ?></span>
		</p>
	<?php endif; ?>

	<?php if ( empty( $reviews ) ) : ?>
		<p class="dak-empty-state"><?php esc_html_e( 'No reviews yet. Patients can rate your lab once their sample has been collected.', 'doctor-ak-portal' ); ?></p>
	<?php else : ?>
		<ul class="dak-lab-portal-review-list">
			<?php foreach ( $reviews as $dak_review ) : ?>
				<li>
					<span class="dak-lab-admin-stars" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: stars. */ _n( '%d star', '%d stars', $dak_review['rating'], 'doctor-ak-portal' ), $dak_review['rating'] ) ); ?>"><?php echo esc_html( str_repeat( '★', $dak_review['rating'] ) . str_repeat( '☆', 5 - $dak_review['rating'] ) ); ?></span>
					<?php if ( '' !== $dak_review['comment'] ) : ?>
						<p><?php echo esc_html( $dak_review['comment'] ); ?></p>
					<?php endif; ?>
					<span class="dak-lab-admin-sub"><?php esc_html_e( 'Verified patient', 'doctor-ak-portal' ); ?> · <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $dak_review['created_at'] ) ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>

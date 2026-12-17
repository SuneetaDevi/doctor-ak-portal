<?php
/**
 * Template: the lab review form a patient reaches from their "How was your
 * lab test?" email, at the top of the booking's page. A plain HTML form
 * (real radio buttons, no script needed): the rating from the email link is
 * only preselected — nothing is saved until the patient presses Submit.
 * Also covers the link's other states: submitted, already used, already
 * reviewed, expired, invalid, no longer reviewable, and opened while signed
 * in to a different account.
 *
 * Shown without logging in, so it names only the lab and the date — never
 * the tests.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $review    Lab_Review_Requests::page_context() output.
 * @var string $login_url Log in, then back to this booking; or ''.
 */

use DoctorAKPortal\Includes\Lab_Review_Requests;
use DoctorAKPortal\Includes\Lab_Reviews;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_rv     = $review;
$dak_status = $dak_rv['status'];
$dak_lab    = '' !== $dak_rv['lab_name'] ? $dak_rv['lab_name'] : __( 'the lab', 'doctor-ak-portal' );
$dak_errors = array(
	'error_rating'  => __( 'Please choose a rating from 1 to 5 stars.', 'doctor-ak-portal' ),
	'error_save'    => __( 'Your review couldn’t be saved. Please try again.', 'doctor-ak-portal' ),
	'error_expired' => __( 'This review link is no longer valid, so your review wasn’t saved.', 'doctor-ak-portal' ),
	'error_session' => __( 'Your session expired before the review was sent. Please try again.', 'doctor-ak-portal' ),
);
?>
<section class="dak-labs-card dak-labs-review-request" id="<?php echo esc_attr( Lab_Review_Requests::PANEL_ANCHOR ); ?>" aria-labelledby="dak-lab-review-title" tabindex="-1">
	<?php if ( 'valid' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title">
			<?php
			/* translators: %s: lab name. */
			echo esc_html( sprintf( __( 'How was %s?', 'doctor-ak-portal' ), $dak_lab ) );
			?>
		</h2>
		<?php if ( '' !== $dak_rv['date_label'] ) : ?>
			<p class="dak-labs-review-request-summary">
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Your lab tests · %s', 'doctor-ak-portal' ), $dak_rv['date_label'] ) );
				?>
			</p>
		<?php endif; ?>

		<?php if ( '' !== $dak_rv['error'] && isset( $dak_errors[ $dak_rv['error'] ] ) ) : ?>
			<div class="dak-alert dak-alert-error" role="alert"><?php echo esc_html( $dak_errors[ $dak_rv['error'] ] ); ?></div>
		<?php endif; ?>

		<form class="dak-labs-review-request-form" method="post" action="<?php echo esc_url( $dak_rv['action_url'] ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Lab_Review_Requests::SUBMIT_ACTION ); ?>">
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $dak_rv['order_id'] ); ?>">
			<input type="hidden" name="_dak_lab_review_nonce" value="<?php echo esc_attr( $dak_rv['nonce'] ); ?>">

			<fieldset class="dak-labs-review-request-rating">
				<legend><?php esc_html_e( 'Your rating', 'doctor-ak-portal' ); ?></legend>
				<div class="dak-labs-review-request-stars">
					<?php for ( $dak_i = 1; $dak_i <= 5; $dak_i++ ) : ?>
						<input type="radio" id="dak-lrr-star-<?php echo esc_attr( $dak_i ); ?>" name="rating" value="<?php echo esc_attr( $dak_i ); ?>" <?php checked( $dak_rv['rating'], $dak_i ); ?> required>
						<label for="dak-lrr-star-<?php echo esc_attr( $dak_i ); ?>">
							<span aria-hidden="true">&#9733;</span>
							<span class="dak-visually-hidden">
								<?php
								/* translators: %d: number of stars. */
								echo esc_html( sprintf( _n( '%d star', '%d stars', $dak_i, 'doctor-ak-portal' ), $dak_i ) );
								?>
							</span>
						</label>
					<?php endfor; ?>
				</div>
				<p class="dak-labs-review-request-hint"><?php esc_html_e( '1 = poor, 5 = excellent. You can change the rating before submitting.', 'doctor-ak-portal' ); ?></p>
			</fieldset>

			<label class="dak-labs-review-request-label" for="dak-lrr-comment"><?php esc_html_e( 'Your review (optional)', 'doctor-ak-portal' ); ?></label>
			<textarea id="dak-lrr-comment" name="comment" rows="4" maxlength="<?php echo esc_attr( Lab_Reviews::COMMENT_MAX ); ?>" placeholder="<?php esc_attr_e( 'Booking, waiting time, sample collection, the report…', 'doctor-ak-portal' ); ?>"></textarea>

			<p class="dak-labs-review-request-hint"><?php esc_html_e( 'Your rating and review are shown on the lab’s page as “Verified patient” — never with your name. Please don’t include personal or medical details.', 'doctor-ak-portal' ); ?></p>

			<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Submit review', 'doctor-ak-portal' ); ?></button>
		</form>

	<?php elseif ( 'submitted' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'Thank you for your review', 'doctor-ak-portal' ); ?></h2>
		<p role="status">
			<?php
			/* translators: %s: lab name. */
			echo esc_html( sprintf( __( 'Your feedback has been submitted and now helps other patients choose %s.', 'doctor-ak-portal' ), $dak_lab ) );
			?>
		</p>

	<?php elseif ( 'used' === $dak_status || 'reviewed' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'Review already submitted', 'doctor-ak-portal' ); ?></h2>
		<p><?php esc_html_e( 'This booking has already been reviewed. Thank you for your feedback.', 'doctor-ak-portal' ); ?></p>

	<?php elseif ( 'wrong_account' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'This link is for a different account', 'doctor-ak-portal' ); ?></h2>
		<p><?php esc_html_e( 'You’re signed in as someone other than the patient this review link was sent to. Sign out and open the link again to leave the review.', 'doctor-ak-portal' ); ?></p>

	<?php elseif ( 'expired' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'This review link has expired', 'doctor-ak-portal' ); ?></h2>
		<p>
			<?php
			/* translators: %d: number of days. */
			echo esc_html( sprintf( __( 'Review links work for %d days. You can still rate the lab from “Lab tests” in your patient portal.', 'doctor-ak-portal' ), Lab_Review_Requests::TOKEN_TTL_DAYS ) );
			?>
		</p>
		<?php if ( '' !== $login_url && ! is_user_logged_in() ) : ?>
			<p><a class="dak-button dak-button-secondary" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'doctor-ak-portal' ); ?></a></p>
		<?php endif; ?>

	<?php elseif ( 'ineligible' === $dak_status ) : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'This booking can’t be reviewed', 'doctor-ak-portal' ); ?></h2>
		<p><?php esc_html_e( 'Reviews are for bookings whose sample was collected, and this one no longer is (it may have been cancelled). If you think this is a mistake, please contact us.', 'doctor-ak-portal' ); ?></p>

	<?php else : ?>
		<h2 id="dak-lab-review-title"><?php esc_html_e( 'This review link isn’t valid', 'doctor-ak-portal' ); ?></h2>
		<p><?php esc_html_e( 'Please use the link from your most recent email exactly as it was sent. You can also rate the lab from “Lab tests” in your patient portal.', 'doctor-ak-portal' ); ?></p>
	<?php endif; ?>
</section>

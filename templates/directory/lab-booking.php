<?php
/**
 * Template: a lab-test booking's confirmation (/lab-tests/booking/LT-…/).
 *
 * Only for the account that booked (and lab staff); anyone else is asked to
 * log in or told the booking can't be found — the page never says whether
 * a booking number exists.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string     $state        'ok' | 'login' | 'missing'.
 * @var array|null $order        Lab_Orders::find().
 * @var array|null $lab          Labs::find().
 * @var array      $centres      The lab's collection centres.
 * @var array      $preparation  [ [ test name, preparation ] ].
 * @var bool       $just_booked  Arrived straight from checkout.
 * @var string     $when         "Monday 7 December, Morning (8 am – 12 pm)".
 * @var string     $portal_url   The patient's Lab Tests tab, or ''.
 * @var string     $login_url    Log in, then back here.
 * @var string     $landing_url  The lab-tests page.
 * @var string     $phone        The website's phone number.
 * @var array      $icons        Lab_Browse::icons().
 * @var callable   $money        Lab_Catalog::money.
 * @var array      $parts        One booking with several labs: every lab's order (with lab_name, lab_place, when_label, url); else empty.
 * @var string     $pay_result   Back from the gateway: 'paid' | 'failed' | 'pending', 'unstarted' (Pay now couldn't start), or ''.
 * @var string     $pay_error    Why Pay now couldn't start, or ''.
 * @var bool       $can_pay      Something in this booking can be paid online now.
 * @var float      $pay_amount   What "Pay now" charges (every unpaid lab part).
 * @var string     $pay_nonce    Nonce for doctor_ak_lab_pay.
 * @var string     $ajax_url     admin-ajax.php.
 * @var array|null $review       Lab_Review_Requests::page_context() — a review link from an email was opened; else null.
 * @var string     $review_html  Pre-rendered lab-review-request-panel.php, or ''.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG.
$dak_tel = '' !== $phone ? preg_replace( '/[^0-9+]/', '', $phone ) : '';

/**
 * A payment badge for an order (paid / unpaid / failed / refunded).
 *
 * @param array $dak_o Order.
 * @return string HTML.
 */
$dak_pay_badge = function ( array $dak_o ) {
	$dak_class = array(
		'paid'     => 'is-paid',
		'failed'   => 'is-failed',
		'refunded' => 'is-refunded',
	);

	return '<span class="dak-labs-pay-badge ' . esc_attr( isset( $dak_class[ $dak_o['payment_status'] ] ) ? $dak_class[ $dak_o['payment_status'] ] : 'is-unpaid' ) . '">' . esc_html( $dak_o['payment_status_label'] ) . '</span>';
};
?>
<div class="dak-portal dak-labs-page dak-labs-browse dak-labs-booked">
	<?php
	// From a "How was your lab test?" email: the review form, first — it
	// works without logging in (the booking details below still need it).
	if ( ! empty( $review_html ) ) {
		echo $review_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output.
	}
	?>
	<?php if ( 'ok' !== $state && ! empty( $review_html ) && 'login' === $state ) : ?>
		<p class="dak-labs-review-request-login">
			<?php esc_html_e( 'To see this booking’s details and results, log in to your account.', 'doctor-ak-portal' ); ?>
			<?php if ( '' !== $login_url ) : ?>
				<a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</p>
	<?php elseif ( 'ok' !== $state ) : ?>
		<section class="dak-labs-card dak-labs-co-empty">
			<span class="dak-labs-co-empty-icon"><?php echo $icons['lock']; ?></span>
			<?php if ( 'login' === $state ) : ?>
				<h1><?php esc_html_e( 'Log in to see this booking', 'doctor-ak-portal' ); ?></h1>
				<p><?php esc_html_e( 'Booking details are only shown to the account that made the booking.', 'doctor-ak-portal' ); ?></p>
				<?php if ( '' !== $login_url ) : ?>
					<a class="dak-button dak-button-primary" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'doctor-ak-portal' ); ?></a>
				<?php endif; ?>
			<?php else : ?>
				<h1><?php esc_html_e( 'Booking not found', 'doctor-ak-portal' ); ?></h1>
				<p><?php esc_html_e( 'We couldn’t find this booking on your account. Your bookings are listed under Lab Tests in your patient portal.', 'doctor-ak-portal' ); ?></p>
				<?php if ( '' !== $landing_url ) : ?>
					<a class="dak-button dak-button-primary" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Book lab tests', 'doctor-ak-portal' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
		</section>
	<?php else : ?>
		<section class="dak-labs-card dak-labs-booked-hero" aria-labelledby="dak-booked-title">
			<span class="dak-labs-booked-check"><?php echo $icons['check']; ?></span>
			<div>
				<h1 id="dak-booked-title"><?php echo esc_html( $just_booked ? __( 'Your lab tests are booked', 'doctor-ak-portal' ) : __( 'Your lab test booking', 'doctor-ak-portal' ) ); ?></h1>
				<p>
					<?php esc_html_e( 'Booking number', 'doctor-ak-portal' ); ?>
					<strong class="dak-labs-booked-ref"><?php echo esc_html( $order['booking_ref'] ); ?></strong>
					<span class="dak-labs-booked-status"><?php echo esc_html( $order['status_label'] ); ?></span>
				</p>
				<p class="dak-labs-booked-print">
					<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::url( $order['id'] ) ); ?>" target="_blank" rel="noopener"><?php echo $icons['file']; ?><?php esc_html_e( 'Print booking slip', 'doctor-ak-portal' ); ?></a>
				</p>
				<?php if ( $just_booked ) : ?>
					<p class="dak-labs-booked-sub">
						<?php
						echo esc_html(
							'' !== $order['phone']
								/* translators: %s: phone number. */
								? sprintf( __( 'We’ve emailed you the details. The lab may call you on %s to confirm the time.', 'doctor-ak-portal' ), $order['phone'] )
								: __( 'We’ve emailed you the details.', 'doctor-ak-portal' )
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</section>

		<?php if ( 'paid' === $pay_result && 'paid' === $order['payment_status'] ) : ?>
			<div class="dak-alert dak-alert-success dak-labs-co-alert" role="status"><?php echo esc_html( sprintf( /* translators: %s: amount. */ __( 'Payment received — thank you. %s paid online; nothing to pay at collection.', 'doctor-ak-portal' ), call_user_func( $money, $order['total'] ) ) ); ?></div>
		<?php elseif ( 'failed' === $pay_result ) : ?>
			<div class="dak-alert dak-alert-error dak-labs-co-alert" role="alert"><?php esc_html_e( 'Your payment didn’t go through, so nothing was charged. Your booking is still confirmed — you can try again below, or pay at collection.', 'doctor-ak-portal' ); ?></div>
		<?php elseif ( 'unstarted' === $pay_result ) : ?>
			<div class="dak-alert dak-alert-error dak-labs-co-alert" role="alert"><?php echo esc_html( trim( __( 'Your booking is confirmed, but online payment couldn’t start.', 'doctor-ak-portal' ) . ' ' . $pay_error . ' ' . __( 'You can try again below, or pay at collection.', 'doctor-ak-portal' ) ) ); ?></div>
		<?php elseif ( '' !== $pay_result && 'paid' !== $order['payment_status'] ) : ?>
			<div class="dak-alert dak-alert-info dak-labs-co-alert" role="status"><?php esc_html_e( 'We’re still confirming your payment with the bank. If money was taken, this page will show “Paid” in a few minutes — please don’t pay again yet.', 'doctor-ak-portal' ); ?></div>
		<?php endif; ?>

		<div class="dak-labs-co-grid">
			<div class="dak-labs-co-main">
				<?php if ( count( $parts ) > 1 ) : ?>
					<?php // One booking, several labs: a separate collection (and payment) at each. ?>
					<section class="dak-labs-card dak-labs-booked-parts" aria-labelledby="dak-booked-parts-title">
						<h2 id="dak-booked-parts-title"><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'This booking is with %d lab', 'This booking is with %d labs', count( $parts ), 'doctor-ak-portal' ), count( $parts ) ) ); ?></h2>
						<p class="dak-labs-co-hint"><?php esc_html_e( 'Each lab collects its own sample — one visit or home collection at each. Any part not paid online is paid to that lab at collection.', 'doctor-ak-portal' ); ?></p>
						<ol class="dak-labs-booked-partlist">
							<?php foreach ( $parts as $dak_part ) : ?>
								<li class="<?php echo $dak_part['id'] === $order['id'] ? 'is-current' : ''; ?>">
									<div>
										<strong><?php echo esc_html( $dak_part['lab_name'] ); ?></strong>
										<span><?php echo esc_html( $dak_part['when_label'] ); ?> · <?php echo esc_html( 'home' === $dak_part['collection'] ? __( 'Home collection', 'doctor-ak-portal' ) : $dak_part['lab_place'] ); ?></span>
										<span><?php echo esc_html( implode( ', ', wp_list_pluck( $dak_part['items'], 'test_name' ) ) ); ?></span>
									</div>
									<div class="dak-labs-booked-partside">
										<strong><?php echo esc_html( call_user_func( $money, $dak_part['total'] ) ); ?></strong>
										<?php echo $dak_pay_badge( $dak_part ); ?>
										<?php if ( $dak_part['id'] === $order['id'] ) : ?>
											<span><?php echo esc_html( $dak_part['booking_ref'] ); ?></span>
										<?php else : ?>
											<a href="<?php echo esc_url( $dak_part['url'] ); ?>"><?php echo esc_html( $dak_part['booking_ref'] ); ?></a>
										<?php endif; ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
						<p class="dak-labs-booked-grand"><span><?php esc_html_e( 'Total for all labs', 'doctor-ak-portal' ); ?></span><strong><?php echo esc_html( call_user_func( $money, array_sum( wp_list_pluck( $parts, 'total' ) ) ) ); ?></strong></p>
					</section>
				<?php endif; ?>

				<section class="dak-labs-card" aria-labelledby="dak-booked-details-title">
					<h2 id="dak-booked-details-title"><?php esc_html_e( 'Booking details', 'doctor-ak-portal' ); ?></h2>
					<dl class="dak-labs-booked-facts">
						<div><dt><?php echo $icons['flask']; ?><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $lab ? $lab['name'] : '' ); ?><?php echo $lab && '' !== $lab['phone'] ? '<span>' . esc_html( $lab['phone'] ) . '</span>' : ''; ?></dd></div>
						<div><dt><?php echo $icons['cal']; ?><?php esc_html_e( 'When', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $when ); ?></dd></div>
						<?php if ( 'home' === $order['collection'] ) : ?>
							<div><dt><?php echo $icons['home']; ?><?php esc_html_e( 'Home sample collection', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $order['address'] ); ?></dd></div>
						<?php else : ?>
							<div>
								<dt><?php echo $icons['pin']; ?><?php esc_html_e( 'Lab visit', 'doctor-ak-portal' ); ?></dt>
								<dd>
									<?php echo esc_html( $lab ? \DoctorAKPortal\Includes\Labs::place_label( $lab ) : '' ); ?>
									<?php if ( $centres ) : ?>
										<span><?php echo esc_html( sprintf( /* translators: %s: centre names. */ __( 'Or any of its centres: %s', 'doctor-ak-portal' ), implode( ', ', wp_list_pluck( $centres, 'name' ) ) ) ); ?></span>
									<?php endif; ?>
								</dd>
							</div>
						<?php endif; ?>
						<div>
							<dt><?php echo $icons['wallet']; ?><?php esc_html_e( 'Payment', 'doctor-ak-portal' ); ?></dt>
							<dd>
								<?php echo esc_html( call_user_func( $money, $order['total'] ) ); ?> <?php echo $dak_pay_badge( $order ); ?>
								<span>
									<?php
									if ( 'paid' === $order['payment_status'] ) {
										echo esc_html( 'online' === $order['payment_method'] ? __( 'Paid online.', 'doctor-ak-portal' ) : __( 'Paid at collection.', 'doctor-ak-portal' ) );
									} elseif ( 'refunded' === $order['payment_status'] ) {
										esc_html_e( 'Your online payment was refunded.', 'doctor-ak-portal' );
									} elseif ( 'later' === $order['payment_method'] ) {
										esc_html_e( 'Pay online before your collection, or pay the lab at collection.', 'doctor-ak-portal' );
									} else {
										esc_html_e( 'Pay at collection.', 'doctor-ak-portal' );
									}
									?>
								</span>
							</dd>
						</div>
					</dl>
					<?php if ( $can_pay && 'paid' !== $pay_result ) : ?>
						<div class="dak-labs-pay-now">
							<button type="button" class="dak-button dak-button-primary" data-dak-lab-pay="<?php echo esc_attr( $order['id'] ); ?>" data-nonce="<?php echo esc_attr( $pay_nonce ); ?>" data-ajax="<?php echo esc_url( $ajax_url ); ?>">
								<?php
								/* translators: %s: amount. */
								echo esc_html( sprintf( __( 'Pay now — %s', 'doctor-ak-portal' ), call_user_func( $money, $pay_amount ) ) );
								?>
							</button>
							<?php if ( count( $parts ) > 1 ) : ?>
								<small><?php esc_html_e( 'Pays every unpaid lab in this booking at once.', 'doctor-ak-portal' ); ?></small>
							<?php endif; ?>
							<p class="dak-labs-pay-error" data-dak-lab-pay-error role="alert" hidden></p>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $order['patient_notes'] ) : ?>
						<p class="dak-labs-booked-notes"><strong><?php esc_html_e( 'Your notes:', 'doctor-ak-portal' ); ?></strong> <?php echo esc_html( $order['patient_notes'] ); ?></p>
					<?php endif; ?>
				</section>

				<?php if ( $preparation ) : ?>
					<section class="dak-labs-prepbox" aria-labelledby="dak-booked-prep-title">
						<h2 id="dak-booked-prep-title"><?php echo $icons['alert']; ?><?php esc_html_e( 'Before your tests', 'doctor-ak-portal' ); ?></h2>
						<ul>
							<?php foreach ( $preparation as $dak_prep ) : ?>
								<li><strong><?php echo esc_html( $dak_prep[0] ); ?>:</strong> <?php echo esc_html( $dak_prep[1] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>

				<section class="dak-labs-card" aria-labelledby="dak-booked-next-title">
					<h2 id="dak-booked-next-title"><?php esc_html_e( 'What happens next', 'doctor-ak-portal' ); ?></h2>
					<ol class="dak-labs-howlist">
						<li><span>1</span><p><strong><?php esc_html_e( 'The lab confirms', 'doctor-ak-portal' ); ?></strong><em><?php esc_html_e( 'They may call you to confirm the time.', 'doctor-ak-portal' ); ?></em></p></li>
						<li><span>2</span><p><strong><?php echo esc_html( 'home' === $order['collection'] ? __( 'Sample collected at home', 'doctor-ak-portal' ) : __( 'Visit the lab', 'doctor-ak-portal' ) ); ?></strong><em><?php esc_html_e( 'Pay at collection.', 'doctor-ak-portal' ); ?></em></p></li>
						<li><span>3</span><p><strong><?php esc_html_e( 'Results online', 'doctor-ak-portal' ); ?></strong><em><?php esc_html_e( 'Your report appears in your patient portal when it’s ready.', 'doctor-ak-portal' ); ?></em></p></li>
					</ol>
				</section>
			</div>

			<aside class="dak-labs-card dak-labs-co-summary" aria-labelledby="dak-booked-summary-title">
				<h2 id="dak-booked-summary-title"><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></h2>
				<?php if ( '' !== $order['package_name'] ) : ?>
					<p class="dak-labs-co-at"><?php echo $icons['box']; ?><span><?php echo esc_html( $order['package_name'] ); ?> · <?php echo esc_html( call_user_func( $money, $order['package_price'] ) ); ?></span></p>
				<?php endif; ?>
				<ul class="dak-labs-co-lines">
					<?php foreach ( $order['items'] as $dak_item ) : ?>
						<li class="dak-labs-co-line">
							<div class="dak-labs-co-line-name">
								<strong><?php echo esc_html( $dak_item['test_name'] ); ?></strong>
								<?php if ( '' !== $dak_item['note'] ) : ?>
									<span><?php echo esc_html( sprintf( /* translators: %s: package name. */ __( 'In %s', 'doctor-ak-portal' ), $dak_item['note'] ) ); ?></span>
								<?php endif; ?>
							</div>
							<span class="dak-labs-co-line-price"><?php echo $dak_item['price'] > 0 ? esc_html( call_user_func( $money, $dak_item['price'] ) ) : ''; ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<dl class="dak-labs-co-totals">
					<?php if ( $order['home_fee'] > 0 ) : ?>
						<div><dt><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( call_user_func( $money, $order['home_fee'] ) ); ?></dd></div>
					<?php endif; ?>
					<div class="dak-labs-co-total"><dt><?php esc_html_e( 'Total', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( call_user_func( $money, $order['total'] ) ); ?></dd></div>
				</dl>
				<div class="dak-labs-booked-actions">
					<?php if ( '' !== $portal_url ) : ?>
						<a class="dak-button dak-button-primary" href="<?php echo esc_url( $portal_url ); ?>"><?php esc_html_e( 'View in my patient portal', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $landing_url ) : ?>
						<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Book more tests', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $dak_tel ) : ?>
					<p class="dak-labs-co-more"><?php esc_html_e( 'Need to change something?', 'doctor-ak-portal' ); ?> <a href="tel:<?php echo esc_attr( $dak_tel ); ?>"><?php echo $icons['phone']; ?><?php echo esc_html( $phone ); ?></a></p>
				<?php endif; ?>
			</aside>
		</div>
	<?php endif; ?>
</div>
<?php
// phpcs:enable

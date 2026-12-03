<?php
/**
 * Template: lab-test checkout (/lab-tests/checkout/).
 *
 * The cart priced by the server on the side; the booking form — lab,
 * lab visit or home collection, day and time, phone and notes — in the
 * main column. Visitors see their cart and are asked to log in or create
 * an account (the cart is kept). doctor-ak-lab-tests-page.js switches labs,
 * days and totals in place; the server checks everything again.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $quote        Lab_Cart::quote().
 * @var array  $labs         lab_id => { id, name, place, logo_url, subtotal, home, homeFee, days }.
 * @var array  $windows      Time windows, slug => label.
 * @var bool   $guest        Not logged in.
 * @var string $user_name    Account name.
 * @var string $user_email   Account email.
 * @var string $login_url    Log in, then back here.
 * @var string $register_url Create an account, then back here.
 * @var string $landing_url  The lab-tests page.
 * @var string $checkout_url This page.
 * @var array  $values       Form values { collection, address, date, time_window, phone, notes }.
 * @var string $error        Why the last submission didn't go through, or ''.
 * @var string $token        One-time form token (a resubmitted form goes to its booking).
 * @var string $phone        The website's phone number.
 * @var array  $icons        Lab_Browse::icons().
 * @var string $crumbs       Breadcrumb HTML.
 */

use DoctorAKPortal\Frontend\Lab_Checkout;
use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; $crumbs is built escaped by Lab_Browse::crumbs_html().

$dak_lab     = $quote['lab'];
$dak_choice  = $dak_lab && isset( $labs[ $dak_lab['id'] ] ) ? $labs[ $dak_lab['id'] ] : null;
$dak_days    = $dak_choice ? $dak_choice['days'] : array();
$dak_home_ok = $dak_choice && $dak_choice['home'];
$dak_is_home = $dak_home_ok && 'home' === $values['collection'];
$dak_fee     = $dak_choice ? $dak_choice['homeFee'] : 0.0;

// The day and time to start with: as sent, else the first open ones.
$dak_day_values = wp_list_pluck( $dak_days, 'value' );
$dak_date       = in_array( $values['date'], $dak_day_values, true ) ? $values['date'] : ( $dak_days ? $dak_days[0]['value'] : '' );
$dak_day_open   = array();

foreach ( $dak_days as $dak_day ) {
	if ( $dak_day['value'] === $dak_date ) {
		$dak_day_open = $dak_day['windows'];
	}
}

$dak_window = in_array( $values['time_window'], $dak_day_open, true ) ? $values['time_window'] : ( $dak_day_open ? $dak_day_open[0] : '' );
$dak_total  = $quote['subtotal'] + ( $dak_is_home ? $dak_fee : 0 );
$dak_tel    = '' !== $phone ? preg_replace( '/[^0-9+]/', '', $phone ) : '';
?>
<div class="dak-portal dak-labs-page dak-labs-browse dak-labs-checkout" data-dak-checkout>
	<?php echo $crumbs; ?>

	<header class="dak-labs-head dak-labs-co-head">
		<div class="dak-labs-head-text">
			<span class="dak-labs-kicker"><?php echo $icons['cart']; ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1><?php esc_html_e( 'Checkout', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'Check your tests, choose where and when, and confirm. You pay at collection.', 'doctor-ak-portal' ); ?></p>
		</div>
	</header>

	<?php if ( '' !== $error ) : ?>
		<div class="dak-alert dak-alert-error dak-labs-co-alert" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php endif; ?>

	<?php if ( $quote['dropped'] ) : ?>
		<div class="dak-alert dak-alert-info dak-labs-co-alert" role="status"><?php esc_html_e( 'Something in your cart can no longer be booked online, so we took it out.', 'doctor-ak-portal' ); ?></div>
	<?php endif; ?>

	<?php if ( ! $quote['count'] ) : ?>
		<section class="dak-labs-card dak-labs-co-empty">
			<span class="dak-labs-co-empty-icon"><?php echo $icons['cart']; ?></span>
			<h2><?php esc_html_e( 'Your cart is empty', 'doctor-ak-portal' ); ?></h2>
			<p><?php esc_html_e( 'Add the tests you need — or a health package — and come back here to book.', 'doctor-ak-portal' ); ?></p>
			<?php if ( '' !== $landing_url ) : ?>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( 'Browse lab tests', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</section>
	<?php else : ?>
		<script type="application/json" id="dak-checkout-data"><?php echo wp_json_encode( array( 'labs' => (object) $labs, 'windows' => $windows ), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>

		<div class="dak-labs-co-grid">
			<div class="dak-labs-co-main">
				<?php if ( $guest ) : ?>
					<section class="dak-labs-card dak-labs-co-login" aria-labelledby="dak-co-login-title">
						<span class="dak-labs-co-login-icon"><?php echo $icons['lock']; ?></span>
						<h2 id="dak-co-login-title"><?php esc_html_e( 'Log in to book', 'doctor-ak-portal' ); ?></h2>
						<p><?php esc_html_e( 'Booking needs a free patient account, so your results can go straight to your patient portal. Your cart is saved — you’ll come back here after logging in.', 'doctor-ak-portal' ); ?></p>
						<div class="dak-labs-co-login-actions">
							<?php if ( '' !== $login_url ) : ?>
								<a class="dak-button dak-button-primary" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'doctor-ak-portal' ); ?></a>
							<?php endif; ?>
							<?php if ( '' !== $register_url ) : ?>
								<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Create an account', 'doctor-ak-portal' ); ?></a>
							<?php endif; ?>
						</div>
					</section>
				<?php else : ?>
					<form class="dak-labs-card dak-labs-co-form" id="dak-checkout-form" method="post" action="<?php echo esc_url( $checkout_url ); ?>" data-dak-checkout-form>
						<input type="hidden" name="dak_lab_checkout" value="1">
						<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
						<input type="hidden" name="expected_subtotal" value="<?php echo esc_attr( number_format( $dak_choice ? $dak_choice['subtotal'] : $quote['subtotal'], 2, '.', '' ) ); ?>" data-dak-co-expected>
						<?php wp_nonce_field( Lab_Checkout::NONCE_ACTION, '_dak_lab_nonce', false ); ?>

						<fieldset class="dak-labs-step">
							<legend><span class="dak-labs-num">1</span><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></legend>
							<?php if ( ! $dak_choice ) : ?>
								<p class="dak-labs-nolab">
									<?php
									echo esc_html(
										$quote['missing']
											/* translators: 1: lab name, 2: test names. */
											? sprintf( __( '%1$s doesn’t offer: %2$s. Remove them to book this package, or book them separately.', 'doctor-ak-portal' ), $dak_lab ? $dak_lab['name'] : '', implode( ', ', $quote['missing'] ) )
											: __( 'No single lab offers all of these tests. Remove one to continue.', 'doctor-ak-portal' )
									);
									?>
								</p>
							<?php elseif ( 1 === count( $labs ) ) : ?>
								<input type="hidden" name="lab_id" value="<?php echo esc_attr( $dak_choice['id'] ); ?>">
								<div class="dak-labs-co-lab">
									<strong><?php echo esc_html( $dak_choice['name'] ); ?></strong>
									<?php if ( '' !== $dak_choice['place'] ) : ?>
										<span><?php echo $icons['pin']; ?><?php echo esc_html( $dak_choice['place'] ); ?></span>
									<?php endif; ?>
									<?php if ( $quote['package'] ) : ?>
										<em><?php esc_html_e( 'Your package is with this lab, so the whole booking is too.', 'doctor-ak-portal' ); ?></em>
									<?php endif; ?>
								</div>
							<?php else : ?>
								<p class="dak-labs-co-hint"><?php esc_html_e( 'These labs offer everything in your cart. One booking is with one lab.', 'doctor-ak-portal' ); ?></p>
								<div class="dak-labs-choices">
									<?php foreach ( $labs as $dak_option ) : ?>
										<label class="dak-labs-choice">
											<input type="radio" name="lab_id" value="<?php echo esc_attr( $dak_option['id'] ); ?>"<?php checked( $dak_option['id'], $dak_choice['id'] ); ?>>
											<span class="dak-labs-choice-body">
												<span class="dak-labs-choice-top">
													<strong><?php echo esc_html( $dak_option['name'] ); ?></strong>
													<span class="dak-labs-choice-price"><?php echo esc_html( Lab_Catalog::money( $dak_option['subtotal'] ) ); ?></span>
												</span>
												<span class="dak-labs-choice-place"><?php echo esc_html( $dak_option['place'] ); ?></span>
												<span class="dak-labs-choice-tags">
													<?php if ( $dak_option['home'] ) : ?>
														<span class="dak-labs-tag"><?php echo esc_html( $dak_option['homeFee'] > 0 ? sprintf( /* translators: %s: fee. */ __( 'Home collection +%s', 'doctor-ak-portal' ), Lab_Catalog::money( $dak_option['homeFee'] ) ) : __( 'Free home collection', 'doctor-ak-portal' ) ); ?></span>
													<?php else : ?>
														<span class="dak-labs-tag is-muted"><?php esc_html_e( 'Lab visit only', 'doctor-ak-portal' ); ?></span>
													<?php endif; ?>
												</span>
											</span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</fieldset>

						<?php if ( $dak_choice ) : ?>
							<fieldset class="dak-labs-step">
								<legend><span class="dak-labs-num">2</span><?php esc_html_e( 'Where', 'doctor-ak-portal' ); ?></legend>
								<div class="dak-labs-pills">
									<label class="dak-labs-pill"><input type="radio" name="collection" value="lab"<?php checked( ! $dak_is_home ); ?>><span><?php echo $icons['pin']; ?><?php esc_html_e( 'Visit the lab', 'doctor-ak-portal' ); ?></span></label>
									<label class="dak-labs-pill">
										<input type="radio" name="collection" value="home"<?php checked( $dak_is_home ); ?><?php disabled( ! $dak_home_ok ); ?> data-dak-co-home>
										<span><?php echo $icons['home']; ?><?php esc_html_e( 'Home sample collection', 'doctor-ak-portal' ); ?> <em data-dak-co-home-fee><?php echo esc_html( $dak_fee > 0 ? '+' . Lab_Catalog::money( $dak_fee ) : __( 'free', 'doctor-ak-portal' ) ); ?></em></span>
									</label>
								</div>
								<p class="dak-labs-co-hint" data-dak-co-no-home<?php echo $dak_home_ok ? ' hidden' : ''; ?>><?php esc_html_e( 'Home sample collection isn’t available for this booking — please visit the lab.', 'doctor-ak-portal' ); ?></p>
								<div class="dak-field dak-labs-address" data-dak-co-address<?php echo $dak_is_home ? '' : ' hidden'; ?>>
									<label for="dak-co-address"><?php esc_html_e( 'Address for sample collection', 'doctor-ak-portal' ); ?></label>
									<textarea id="dak-co-address" name="address" rows="2" maxlength="255" autocomplete="street-address" placeholder="<?php esc_attr_e( 'House, street, area, city', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $values['address'] ); ?></textarea>
								</div>
							</fieldset>

							<fieldset class="dak-labs-step">
								<legend><span class="dak-labs-num">3</span><?php esc_html_e( 'When', 'doctor-ak-portal' ); ?></legend>
								<?php if ( ! $dak_days ) : ?>
									<p class="dak-labs-nolab" data-dak-co-nodays><?php esc_html_e( 'This lab has no open days in the next two weeks. Please choose another lab or call us.', 'doctor-ak-portal' ); ?></p>
								<?php endif; ?>
								<div class="dak-labs-pills dak-labs-days" data-dak-co-days role="radiogroup" aria-label="<?php esc_attr_e( 'Day', 'doctor-ak-portal' ); ?>">
									<?php foreach ( $dak_days as $dak_day ) : ?>
										<label class="dak-labs-pill"><input type="radio" name="date" value="<?php echo esc_attr( $dak_day['value'] ); ?>" data-windows="<?php echo esc_attr( implode( ',', $dak_day['windows'] ) ); ?>"<?php checked( $dak_day['value'], $dak_date ); ?>><span><?php echo esc_html( $dak_day['label'] ); ?></span></label>
									<?php endforeach; ?>
								</div>
								<div class="dak-labs-pills" data-dak-co-windows role="radiogroup" aria-label="<?php esc_attr_e( 'Time', 'doctor-ak-portal' ); ?>">
									<?php foreach ( $windows as $dak_slug => $dak_label ) : ?>
										<label class="dak-labs-pill"><input type="radio" name="time_window" value="<?php echo esc_attr( $dak_slug ); ?>"<?php checked( $dak_slug, $dak_window ); ?><?php disabled( ! in_array( $dak_slug, $dak_day_open, true ) ); ?>><span><?php echo esc_html( $dak_label ); ?></span></label>
									<?php endforeach; ?>
								</div>
							</fieldset>

							<fieldset class="dak-labs-step">
								<legend><span class="dak-labs-num">4</span><?php esc_html_e( 'Your details', 'doctor-ak-portal' ); ?></legend>
								<p class="dak-labs-co-who"><?php echo $icons['user']; ?><span><?php echo esc_html( sprintf( /* translators: 1: name, 2: email. */ __( 'Booking for %1$s (%2$s)', 'doctor-ak-portal' ), $user_name, $user_email ) ); ?></span></p>
								<div class="dak-field">
									<label for="dak-co-phone"><?php esc_html_e( 'Mobile number', 'doctor-ak-portal' ); ?></label>
									<input type="tel" id="dak-co-phone" name="phone" value="<?php echo esc_attr( $values['phone'] ); ?>" autocomplete="tel" inputmode="tel" maxlength="20" required aria-describedby="dak-co-phone-help">
									<small id="dak-co-phone-help"><?php esc_html_e( 'The lab may call to confirm the time.', 'doctor-ak-portal' ); ?></small>
								</div>
								<div class="dak-field">
									<label for="dak-co-notes"><?php esc_html_e( 'Notes for the lab (optional)', 'doctor-ak-portal' ); ?></label>
									<textarea id="dak-co-notes" name="notes" rows="2" maxlength="500" placeholder="<?php esc_attr_e( 'e.g. a landmark, or the best time to call', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $values['notes'] ); ?></textarea>
								</div>
							</fieldset>
						<?php endif; ?>
					</form>
				<?php endif; ?>
			</div>

			<aside class="dak-labs-card dak-labs-co-summary" aria-labelledby="dak-co-summary-title">
				<h2 id="dak-co-summary-title"><?php esc_html_e( 'Order summary', 'doctor-ak-portal' ); ?></h2>
				<?php if ( $dak_lab ) : ?>
					<p class="dak-labs-co-at" data-dak-co-lab-name><?php echo $icons['flask']; ?><span><?php echo esc_html( $dak_lab['name'] ); ?></span></p>
				<?php endif; ?>

				<ul class="dak-labs-co-lines">
					<?php if ( $quote['package'] ) : ?>
						<li class="dak-labs-co-line is-package">
							<div class="dak-labs-co-line-name">
								<strong><?php echo esc_html( $quote['package']['name'] ); ?></strong>
								<details>
									<summary><?php echo esc_html( sprintf( /* translators: %d: number of tests. */ _n( 'Package · %d test', 'Package · %d tests', count( $quote['package']['test_names'] ), 'doctor-ak-portal' ), count( $quote['package']['test_names'] ) ) ); ?></summary>
									<ul>
										<?php foreach ( $quote['package']['test_names'] as $dak_name ) : ?>
											<li><?php echo esc_html( $dak_name ); ?></li>
										<?php endforeach; ?>
									</ul>
								</details>
							</div>
							<span class="dak-labs-co-line-price">
								<?php echo esc_html( Lab_Catalog::money( $quote['package']['price'] ) ); ?>
								<?php if ( $quote['package']['original_price'] > 0 ) : ?>
									<s><?php echo esc_html( Lab_Catalog::money( $quote['package']['original_price'] ) ); ?></s>
								<?php endif; ?>
							</span>
							<button type="button" class="dak-labs-co-remove" data-dak-co-remove="package" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: package name. */ __( 'Remove %s', 'doctor-ak-portal' ), $quote['package']['name'] ) ); ?>"><?php echo $icons['x']; ?></button>
						</li>
					<?php endif; ?>
					<?php foreach ( $quote['tests'] as $dak_line ) : ?>
						<li class="dak-labs-co-line<?php echo $dak_line['available'] || ! $dak_lab ? '' : ' is-missing'; ?>" data-dak-co-test="<?php echo esc_attr( $dak_line['id'] ); ?>">
							<div class="dak-labs-co-line-name">
								<strong><?php echo esc_html( $dak_line['name'] ); ?></strong>
								<span><?php echo esc_html( $dak_line['available'] || ! $dak_lab ? implode( ' · ', array_filter( array( $dak_line['sample'], $dak_line['report'] ) ) ) : __( 'Not offered by this lab', 'doctor-ak-portal' ) ); ?></span>
							</div>
							<span class="dak-labs-co-line-price">
								<?php if ( $dak_line['available'] ) : ?>
									<?php echo esc_html( Lab_Catalog::money( $dak_line['price'] ) ); ?>
									<?php if ( $dak_line['original_price'] > 0 ) : ?>
										<s><?php echo esc_html( Lab_Catalog::money( $dak_line['original_price'] ) ); ?></s>
									<?php endif; ?>
								<?php endif; ?>
							</span>
							<button type="button" class="dak-labs-co-remove" data-dak-co-remove="test" data-test="<?php echo esc_attr( $dak_line['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Remove %s', 'doctor-ak-portal' ), $dak_line['name'] ) ); ?>"><?php echo $icons['x']; ?></button>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php if ( count( $labs ) > 1 ) : ?>
					<p class="dak-labs-co-hint"><?php esc_html_e( 'Prices shown are at the lab you’ve chosen.', 'doctor-ak-portal' ); ?></p>
				<?php endif; ?>

				<dl class="dak-labs-co-totals">
					<div><dt><?php esc_html_e( 'Subtotal', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-subtotal><?php echo esc_html( Lab_Catalog::money( $dak_choice ? $dak_choice['subtotal'] : $quote['subtotal'] ) ); ?></dd></div>
					<div data-dak-co-fee-row<?php echo $dak_is_home ? '' : ' hidden'; ?>><dt><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-fee><?php echo esc_html( $dak_fee > 0 ? Lab_Catalog::money( $dak_fee ) : __( 'Free', 'doctor-ak-portal' ) ); ?></dd></div>
					<?php if ( $quote['savings'] > 0 && 1 >= count( $labs ) ) : ?>
						<div class="dak-labs-co-save"><dt><?php esc_html_e( 'You save', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( Lab_Catalog::money( $quote['savings'] ) ); ?></dd></div>
					<?php endif; ?>
					<div class="dak-labs-co-total"><dt><?php esc_html_e( 'Total', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-total><?php echo esc_html( Lab_Catalog::money( $dak_total ) ); ?></dd></div>
				</dl>

				<?php if ( ! $guest && $dak_choice ) : ?>
					<button type="submit" form="dak-checkout-form" class="dak-button dak-button-primary dak-labs-co-submit" data-dak-co-submit<?php disabled( ! $dak_days ); ?>><?php esc_html_e( 'Confirm booking', 'doctor-ak-portal' ); ?></button>
				<?php endif; ?>

				<ul class="dak-labs-co-assure">
					<li><?php echo $icons['wallet']; ?><?php esc_html_e( 'Pay at collection — nothing to pay now.', 'doctor-ak-portal' ); ?></li>
					<li><?php echo $icons['file']; ?><?php esc_html_e( 'Results in your patient portal.', 'doctor-ak-portal' ); ?></li>
					<li><?php echo $icons['lock']; ?><?php esc_html_e( 'Your details go only to the lab doing your tests.', 'doctor-ak-portal' ); ?></li>
				</ul>

				<?php if ( $quote['preparation'] ) : ?>
					<div class="dak-labs-prepbox">
						<h3><?php echo $icons['alert']; ?><?php esc_html_e( 'Before your tests', 'doctor-ak-portal' ); ?></h3>
						<ul>
							<?php foreach ( $quote['preparation'] as $dak_prep ) : ?>
								<li><?php echo esc_html( $dak_prep ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<p class="dak-labs-co-more">
					<?php if ( '' !== $landing_url ) : ?>
						<a href="<?php echo esc_url( $landing_url ); ?>"><?php esc_html_e( '+ Add more tests', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $dak_tel ) : ?>
						<a href="tel:<?php echo esc_attr( $dak_tel ); ?>"><?php echo $icons['phone']; ?><?php echo esc_html( $phone ); ?></a>
					<?php endif; ?>
				</p>
			</aside>
		</div>
	<?php endif; ?>
</div>
<?php
// phpcs:enable

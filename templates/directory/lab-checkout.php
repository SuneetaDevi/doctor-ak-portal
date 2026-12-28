<?php
/**
 * Template: lab-test checkout (/lab-tests/checkout/).
 *
 * The lab chosen on the compare page; how to give the sample (lab visit or
 * home collection); a day and a time slot from that lab's hours for that
 * method; phone and notes. The cart, priced by the server, on the side.
 * Visitors see their cart and are asked to log in or create an account
 * (the cart is kept). doctor-ak-lab-tests-page.js swaps the days and slots
 * when the method changes; the server checks everything again.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $quote        Lab_Cart::quote().
 * @var array|null $lab          The chosen lab (null: none can take the cart).
 * @var array|null $rating       { average, count } of the lab's reviews.
 * @var array      $methods      'lab'|'home' => { available, days: Lab_Hours::days(), hours: string[], fee, reason?, serves? }.
 * @var array|null $location     Lab_Geo::current().
 * @var bool       $guest        Not logged in.
 * @var string     $user_name    Account name.
 * @var string     $user_email   Account email.
 * @var string     $login_url    Log in, then back here.
 * @var string     $register_url Create an account, then back here.
 * @var string     $landing_url  The lab-tests page.
 * @var string     $compare_url  Compare labs.
 * @var string     $checkout_url This page.
 * @var array      $values       Form values { collection, address, date, slot, phone, notes, patient_id }.
 * @var bool       $staff_booking Clinic staff (Lab Tests access) booking for a patient.
 * @var bool       $multi        The cart's tests are with more than one lab.
 * @var array      $groups       Several labs: [ { id, name, place, items: string[], lines, package, subtotal, methods } ].
 * @var array      $patients     Appointments::patient_picker_options(), for staff.
 * @var string     $error        Why the last submission didn't go through, or ''.
 * @var string     $token        One-time form token (a resubmitted form goes to its booking).
 * @var string     $phone        The website's phone number.
 * @var array      $icons        Lab_Browse::icons().
 * @var string     $crumbs       Breadcrumb HTML.
 */

use DoctorAKPortal\Frontend\Lab_Browse;
use DoctorAKPortal\Frontend\Lab_Checkout;
use DoctorAKPortal\Includes\Lab_Catalog;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG; $crumbs is built escaped by Lab_Browse::crumbs_html().

$dak_home_ok = $lab && $methods['home']['available'];
$dak_method  = $dak_home_ok && 'home' === $values['collection'] ? 'home' : 'lab';
$dak_is_home = 'home' === $dak_method;
$dak_fee     = $lab ? (float) $lab['home_collection_fee'] : 0.0;
$dak_days    = $lab ? $methods[ $dak_method ]['days'] : array();

// The day and slot to start with: as sent, else the first free ones.
$dak_date  = in_array( $values['date'], wp_list_pluck( $dak_days, 'value' ), true ) ? $values['date'] : ( $dak_days ? $dak_days[0]['value'] : '' );
$dak_slots = array();

foreach ( $dak_days as $dak_day ) {
	if ( $dak_day['value'] === $dak_date ) {
		$dak_slots = $dak_day['slots'];
	}
}

$dak_slot  = in_array( $values['slot'], wp_list_pluck( $dak_slots, 'value' ), true ) ? $values['slot'] : ( $dak_slots ? $dak_slots[0]['value'] : '' );
$dak_total = $quote['subtotal'] + ( $dak_is_home ? $dak_fee : 0 );
$dak_tel   = '' !== $phone ? preg_replace( '/[^0-9+]/', '', $phone ) : '';

/*
 * Custom package (Lab_Bundles), when the patient chose one ("Build your
 * own package"): the discount the single tests at one lab earn — and how
 * many more tests reach the next one. Nothing to show otherwise (the
 * quote's group bundle is null), for a lab with no single tests, or when
 * the discount is off.
 */
$dak_bundle_box = function ( $bundle ) use ( $landing_url ) {
	if ( ! $bundle || ( ! $bundle['percent'] && ( ! $bundle['next'] || $bundle['count'] < 1 ) ) ) {
		return '';
	}

	$on    = $bundle['percent'] > 0;
	$nudge = \DoctorAKPortal\Includes\Lab_Bundles::nudge( $bundle['next'] );
	$html  = '<div class="dak-labs-bundle' . ( $on ? ' is-on' : ' is-hint' ) . '">';
	$html .= '<span class="dak-labs-bundle-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg></span>';
	$html .= '<span class="dak-labs-bundle-text">';

	if ( $on ) {
		$html .= '<strong>' . esc_html( \DoctorAKPortal\Includes\Lab_Bundles::label( $bundle['percent'] ) ) . '</strong>';
		/* translators: 1: number of tests, 2: amount saved. */
		$html .= '<span>' . esc_html( sprintf( _n( '%1$d test from this lab — you save %2$s.', '%1$d tests from this lab — you save %2$s.', $bundle['count'], 'doctor-ak-portal' ), $bundle['count'], Lab_Catalog::money( $bundle['saving'] ) ) ) . '</span>';
	} else {
		$html .= '<strong>' . esc_html__( 'Your custom package', 'doctor-ak-portal' ) . '</strong>';
	}

	if ( '' !== $nudge ) {
		$html .= '<span class="dak-labs-bundle-next">' . esc_html( $nudge . '.' ) . ( '' !== $landing_url ? ' <a href="' . esc_url( $landing_url . '#dak-labs-picker' ) . '">' . esc_html__( 'Add tests', 'doctor-ak-portal' ) . '</a>' : '' ) . '</span>';
	}

	return $html . '</span></div>';
};
?>
<div class="dak-portal dak-labs-page dak-labs-browse dak-labs-checkout" data-dak-checkout>
	<?php echo $crumbs; ?>

	<header class="dak-labs-head dak-labs-co-head">
		<div class="dak-labs-head-text">
			<span class="dak-labs-kicker"><?php echo $icons['cart']; ?><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></span>
			<h1><?php esc_html_e( 'Checkout', 'doctor-ak-portal' ); ?></h1>
			<p><?php echo esc_html( ! empty( $online_payment ) ? __( 'Choose how to give your sample and when, then pay now online, later, or at collection.', 'doctor-ak-portal' ) : __( 'Choose how to give your sample and when, and confirm. You pay at collection.', 'doctor-ak-portal' ) ); ?></p>
		</div>
		<ol class="dak-labs-progress" aria-label="<?php esc_attr_e( 'Booking steps', 'doctor-ak-portal' ); ?>">
			<li class="is-done"><span><?php echo $icons['check']; ?></span><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></li>
			<li class="is-done"><span><?php echo $icons['check']; ?></span><?php esc_html_e( 'Choose a lab', 'doctor-ak-portal' ); ?></li>
			<li class="is-current" aria-current="step"><span>3</span><?php esc_html_e( 'Time & confirm', 'doctor-ak-portal' ); ?></li>
		</ol>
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
		<script type="application/json" id="dak-checkout-data"><?php echo wp_json_encode( ! empty( $multi ) ? array( 'multi' => true, 'labs' => (object) array_column( $groups, null, 'id' ), 'subtotal' => $quote['subtotal'] ) : array( 'methods' => $methods, 'subtotal' => $quote['subtotal'], 'homeFee' => $dak_fee ), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>

		<div class="dak-labs-co-grid">
			<div class="dak-labs-co-main">
				<?php if ( $lab && empty( $multi ) ) : ?>
					<section class="dak-labs-card dak-labs-co-chosen" aria-labelledby="dak-co-lab-title">
						<span class="dak-labs-logo">
							<?php if ( '' !== $lab['logo_url'] ) : ?>
								<img src="<?php echo esc_url( $lab['logo_url'] ); ?>" alt="" width="44" height="44">
							<?php else : ?>
								<span><?php echo esc_html( Lab_Browse::initials( $lab['name'] ) ); ?></span>
							<?php endif; ?>
						</span>
						<div>
							<span class="dak-labs-co-chosen-kicker"><?php esc_html_e( 'Your lab', 'doctor-ak-portal' ); ?></span>
							<h2 id="dak-co-lab-title"><?php echo esc_html( $lab['name'] ); ?></h2>
							<p>
								<?php echo esc_html( \DoctorAKPortal\Includes\Labs::place_label( $lab ) ); ?>
								<?php if ( $rating ) : ?>
									· <?php echo Lab_Browse::stars_html( $rating['average'], sprintf( /* translators: %s: rating. */ __( '%s out of 5 stars', 'doctor-ak-portal' ), number_format_i18n( $rating['average'], 1 ) ) ); ?> <?php echo esc_html( number_format_i18n( $rating['average'], 1 ) ); ?>
								<?php endif; ?>
							</p>
							<?php if ( $quote['package'] && $quote['package_labs'] < 2 ) : ?>
								<em><?php esc_html_e( 'Your package is with this lab, so the whole booking is too.', 'doctor-ak-portal' ); ?></em>
							<?php endif; ?>
						</div>
						<?php if ( ( ! $quote['package'] || $quote['package_labs'] > 1 ) && '' !== $compare_url ) : ?>
							<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $compare_url ); ?>"><?php esc_html_e( 'Compare prices for these tests at other labs', 'doctor-ak-portal' ); ?></a>
						<?php endif; ?>
					</section>
				<?php endif; ?>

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
				<?php elseif ( ! empty( $multi ) ) : ?>
					<?php // Several labs: one booking, a separate collection at each — how and when for each lab. ?>
					<form class="dak-labs-card dak-labs-co-form dak-labs-co-multi" id="dak-checkout-form" method="post" action="<?php echo esc_url( $checkout_url ); ?>" data-dak-checkout-form data-dak-co-multi>
						<input type="hidden" name="dak_lab_checkout" value="1">
						<input type="hidden" name="multi" value="1">
						<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
						<input type="hidden" name="expected_subtotal" value="<?php echo esc_attr( number_format( $quote['subtotal'], 2, '.', '' ) ); ?>">
						<?php wp_nonce_field( Lab_Checkout::NONCE_ACTION, '_dak_lab_nonce', false ); ?>

						<p class="dak-labs-co-multi-note" role="status">
							<?php echo $icons['flask']; ?>
							<span>
								<strong><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'You’re booking with %d lab', 'You’re booking with %d labs', count( $groups ), 'doctor-ak-portal' ), count( $groups ) ) ); ?></strong>
								<?php echo esc_html( ! empty( $online_payment ) ? __( 'Each lab collects its own sample, so choose how and when for each one. It’s one booking — a separate visit (or home collection) at each lab; pay online for all of it at once, or each lab at collection.', 'doctor-ak-portal' ) : __( 'Each lab collects its own sample, so choose how and when for each one. It’s one booking — a separate visit (or home collection) and payment at each lab.', 'doctor-ak-portal' ) ); ?>
							</span>
						</p>

						<?php foreach ( $groups as $dak_gi => $dak_group ) : ?>
							<?php
							$dak_g_home  = $dak_group['methods']['home']['available'] && 'home' === ( isset( $values['schedule'][ $dak_group['id'] ]['collection'] ) ? $values['schedule'][ $dak_group['id'] ]['collection'] : '' );
							$dak_g_days  = $dak_group['methods'][ $dak_g_home ? 'home' : 'lab' ]['days'];
							$dak_g_slots = $dak_g_days ? $dak_g_days[0]['slots'] : array();
							$dak_g_name  = 'schedule[' . $dak_group['id'] . ']';
							?>
							<fieldset class="dak-labs-step dak-labs-co-labstep" data-dak-co-lab="<?php echo esc_attr( $dak_group['id'] ); ?>">
								<legend><span class="dak-labs-num"><?php echo esc_html( $dak_gi + 1 ); ?></span><?php echo esc_html( $dak_group['name'] ); ?></legend>
								<p class="dak-labs-co-labinfo">
									<span><?php echo $icons['pin']; ?><?php echo esc_html( $dak_group['place'] ); ?></span>
									<span><?php echo esc_html( implode( ', ', $dak_group['items'] ) ); ?> · <strong><?php echo esc_html( Lab_Catalog::money( $dak_group['subtotal'] ) ); ?></strong></span>
								</p>
								<div class="dak-labs-pills dak-labs-co-methods" role="radiogroup" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: lab name. */ __( 'How to give your sample at %s', 'doctor-ak-portal' ), $dak_group['name'] ) ); ?>">
									<label class="dak-labs-pill"><input type="radio" name="<?php echo esc_attr( $dak_g_name ); ?>[collection]" value="lab"<?php checked( ! $dak_g_home ); ?>><span><?php echo $icons['pin']; ?><?php esc_html_e( 'Visit the lab', 'doctor-ak-portal' ); ?></span></label>
									<label class="dak-labs-pill<?php echo $dak_group['methods']['home']['available'] ? '' : ' is-unavailable'; ?>" title="<?php echo esc_attr( $dak_group['methods']['home']['available'] ? '' : $dak_group['methods']['home']['reason'] ); ?>">
										<input type="radio" name="<?php echo esc_attr( $dak_g_name ); ?>[collection]" value="home"<?php checked( $dak_g_home ); ?><?php disabled( ! $dak_group['methods']['home']['available'] ); ?>>
										<span><?php echo $icons['home']; ?>
										<?php
										echo esc_html(
											$dak_group['methods']['home']['available']
												/* translators: %s: home collection fee, or "free". */
												? sprintf( __( 'Home collection (%s)', 'doctor-ak-portal' ), $dak_group['methods']['home']['fee'] > 0 ? '+' . Lab_Catalog::money( $dak_group['methods']['home']['fee'] ) : __( 'free', 'doctor-ak-portal' ) )
												: __( 'No home collection', 'doctor-ak-portal' )
										);
										?>
										</span>
									</label>
								</div>
								<p class="dak-labs-nolab" data-dak-co-nodays<?php echo $dak_g_days ? ' hidden' : ''; ?>><?php esc_html_e( 'No free times in the coming days for this option. Please choose the other option, or call us.', 'doctor-ak-portal' ); ?></p>
								<div class="dak-labs-pills dak-labs-days" data-dak-co-days role="radiogroup" aria-label="<?php esc_attr_e( 'Day', 'doctor-ak-portal' ); ?>">
									<?php foreach ( $dak_g_days as $dak_i => $dak_day ) : ?>
										<label class="dak-labs-pill"><input type="radio" name="<?php echo esc_attr( $dak_g_name ); ?>[date]" value="<?php echo esc_attr( $dak_day['value'] ); ?>"<?php checked( 0, $dak_i ); ?>><span><?php echo esc_html( $dak_day['label'] ); ?></span></label>
									<?php endforeach; ?>
								</div>
								<div class="dak-labs-pills dak-labs-slots" data-dak-co-slots role="radiogroup" aria-label="<?php esc_attr_e( 'Time', 'doctor-ak-portal' ); ?>">
									<?php foreach ( $dak_g_slots as $dak_i => $dak_s ) : ?>
										<label class="dak-labs-pill"><input type="radio" name="<?php echo esc_attr( $dak_g_name ); ?>[slot]" value="<?php echo esc_attr( $dak_s['value'] ); ?>"<?php checked( 0, $dak_i ); ?>><span><?php echo esc_html( $dak_s['label'] ); ?></span></label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						<?php endforeach; ?>

						<div class="dak-field dak-labs-address" data-dak-co-address hidden>
							<label for="dak-co-address"><?php esc_html_e( 'Address for home sample collection', 'doctor-ak-portal' ); ?></label>
							<textarea id="dak-co-address" name="address" rows="2" maxlength="255" autocomplete="street-address" placeholder="<?php esc_attr_e( 'House, street, area, city', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $values['address'] ); ?></textarea>
						</div>

						<?php
						$dak_details_step = count( $groups ) + 1;
						include __DIR__ . '/lab-checkout-details.php';
						?>
					</form>
				<?php elseif ( ! $lab ) : ?>
					<section class="dak-labs-card">
						<p class="dak-labs-nolab"><?php esc_html_e( 'No single lab can take everything in your cart. Please compare labs, or remove a test.', 'doctor-ak-portal' ); ?></p>
						<a class="dak-button dak-button-primary" href="<?php echo esc_url( $compare_url ); ?>"><?php esc_html_e( 'Compare labs', 'doctor-ak-portal' ); ?></a>
					</section>
				<?php else : ?>
					<form class="dak-labs-card dak-labs-co-form" id="dak-checkout-form" method="post" action="<?php echo esc_url( $checkout_url ); ?>" data-dak-checkout-form>
						<input type="hidden" name="dak_lab_checkout" value="1">
						<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
						<input type="hidden" name="lab_id" value="<?php echo esc_attr( $lab['id'] ); ?>">
						<input type="hidden" name="expected_subtotal" value="<?php echo esc_attr( number_format( $quote['subtotal'], 2, '.', '' ) ); ?>" data-dak-co-expected>
						<?php wp_nonce_field( Lab_Checkout::NONCE_ACTION, '_dak_lab_nonce', false ); ?>

						<fieldset class="dak-labs-step">
							<legend><span class="dak-labs-num">1</span><?php esc_html_e( 'How will you give your sample?', 'doctor-ak-portal' ); ?></legend>
							<div class="dak-labs-methods">
								<label class="dak-labs-method">
									<input type="radio" name="collection" value="lab"<?php checked( ! $dak_is_home ); ?>>
									<span class="dak-labs-method-body">
										<span class="dak-labs-method-title"><?php echo $icons['pin']; ?><?php esc_html_e( 'Visit the lab', 'doctor-ak-portal' ); ?></span>
										<span class="dak-labs-method-price"><?php esc_html_e( 'No extra charge', 'doctor-ak-portal' ); ?></span>
										<?php foreach ( $methods['lab']['hours'] as $dak_hours ) : ?>
											<span class="dak-labs-method-meta"><?php echo esc_html( $dak_hours ); ?></span>
										<?php endforeach; ?>
									</span>
								</label>
								<label class="dak-labs-method<?php echo $dak_home_ok ? '' : ' is-unavailable'; ?>">
									<input type="radio" name="collection" value="home"<?php checked( $dak_is_home ); ?><?php disabled( ! $dak_home_ok ); ?> data-dak-co-home>
									<span class="dak-labs-method-body">
										<span class="dak-labs-method-title"><?php echo $icons['home']; ?><?php esc_html_e( 'Home sample collection', 'doctor-ak-portal' ); ?></span>
										<?php if ( $dak_home_ok ) : ?>
											<span class="dak-labs-method-price" data-dak-co-home-fee><?php echo esc_html( $dak_fee > 0 ? '+' . Lab_Catalog::money( $dak_fee ) : __( 'Free', 'doctor-ak-portal' ) ); ?></span>
											<?php foreach ( $methods['home']['hours'] as $dak_hours ) : ?>
												<span class="dak-labs-method-meta"><?php echo esc_html( $dak_hours ); ?></span>
											<?php endforeach; ?>
											<?php if ( false === $methods['home']['serves'] ) : ?>
												<span class="dak-labs-warn"><?php esc_html_e( 'This lab may not cover your area — they’ll confirm when they call.', 'doctor-ak-portal' ); ?></span>
											<?php endif; ?>
										<?php else : ?>
											<span class="dak-labs-method-meta"><?php echo esc_html( $methods['home']['reason'] ); ?></span>
										<?php endif; ?>
									</span>
								</label>
							</div>
							<div class="dak-field dak-labs-address" data-dak-co-address<?php echo $dak_is_home ? '' : ' hidden'; ?>>
								<label for="dak-co-address"><?php esc_html_e( 'Address for sample collection', 'doctor-ak-portal' ); ?></label>
								<textarea id="dak-co-address" name="address" rows="2" maxlength="255" autocomplete="street-address" placeholder="<?php esc_attr_e( 'House, street, area, city', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $values['address'] ); ?></textarea>
							</div>
						</fieldset>

						<fieldset class="dak-labs-step">
							<legend><span class="dak-labs-num">2</span><?php esc_html_e( 'When', 'doctor-ak-portal' ); ?></legend>
							<p class="dak-labs-nolab" data-dak-co-nodays<?php echo $dak_days ? ' hidden' : ''; ?>><?php esc_html_e( 'No free times in the coming days for this option. Please choose the other option, another lab, or call us.', 'doctor-ak-portal' ); ?></p>
							<div class="dak-labs-pills dak-labs-days" data-dak-co-days role="radiogroup" aria-label="<?php esc_attr_e( 'Day', 'doctor-ak-portal' ); ?>">
								<?php foreach ( $dak_days as $dak_day ) : ?>
									<label class="dak-labs-pill"><input type="radio" name="date" value="<?php echo esc_attr( $dak_day['value'] ); ?>"<?php checked( $dak_day['value'], $dak_date ); ?>><span><?php echo esc_html( $dak_day['label'] ); ?></span></label>
								<?php endforeach; ?>
							</div>
							<div class="dak-labs-pills dak-labs-slots" data-dak-co-slots role="radiogroup" aria-label="<?php esc_attr_e( 'Time', 'doctor-ak-portal' ); ?>">
								<?php foreach ( $dak_slots as $dak_s ) : ?>
									<label class="dak-labs-pill"><input type="radio" name="slot" value="<?php echo esc_attr( $dak_s['value'] ); ?>"<?php checked( $dak_s['value'], $dak_slot ); ?>><span><?php echo esc_html( $dak_s['label'] ); ?></span></label>
								<?php endforeach; ?>
							</div>
						</fieldset>

						<?php
						$dak_details_step = 3;
						include __DIR__ . '/lab-checkout-details.php';
						?>
					</form>
				<?php endif; ?>
			</div>
			<aside class="dak-labs-card dak-labs-co-summary" aria-labelledby="dak-co-summary-title">
				<h2 id="dak-co-summary-title"><?php esc_html_e( 'Order summary', 'doctor-ak-portal' ); ?></h2>
				<?php if ( ! empty( $multi ) ) : ?>
					<p class="dak-labs-co-at"><?php echo $icons['flask']; ?><span><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( '%d lab · one collection', '%d labs · a separate collection at each', count( $groups ), 'doctor-ak-portal' ), count( $groups ) ) ); ?></span></p>
					<?php foreach ( $groups as $dak_group ) : ?>
						<div class="dak-labs-co-labgroup">
							<p class="dak-labs-co-labgroup-head"><strong><?php echo esc_html( $dak_group['name'] ); ?></strong><span><?php echo esc_html( Lab_Catalog::money( $dak_group['subtotal'] ) ); ?></span></p>
							<ul class="dak-labs-co-lines">
								<?php if ( $dak_group['package'] ) : ?>
									<li class="dak-labs-co-line is-package">
										<div class="dak-labs-co-line-name"><strong><?php echo esc_html( $dak_group['package']['name'] ); ?></strong><span><?php esc_html_e( 'Health package', 'doctor-ak-portal' ); ?></span></div>
										<span class="dak-labs-co-line-price"><?php echo esc_html( Lab_Catalog::money( $dak_group['package']['price'] ) ); ?></span>
										<button type="button" class="dak-labs-co-remove" data-dak-co-remove="package" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: package name. */ __( 'Remove %s', 'doctor-ak-portal' ), $dak_group['package']['name'] ) ); ?>"><?php echo $icons['x']; ?></button>
									</li>
								<?php endif; ?>
								<?php foreach ( $dak_group['lines'] as $dak_line ) : ?>
									<li class="dak-labs-co-line" data-dak-co-test="<?php echo esc_attr( $dak_line['id'] ); ?>">
										<div class="dak-labs-co-line-name"><strong><?php echo esc_html( $dak_line['name'] ); ?></strong><span><?php echo esc_html( implode( ' · ', array_filter( array( $dak_line['sample'], $dak_line['report'] ) ) ) ); ?></span></div>
										<span class="dak-labs-co-line-price">
											<?php echo esc_html( Lab_Catalog::money( $dak_line['price'] ) ); ?>
											<?php if ( $dak_line['original_price'] > $dak_line['price'] ) : ?>
												<s><?php echo esc_html( Lab_Catalog::money( $dak_line['original_price'] ) ); ?></s>
											<?php endif; ?>
										</span>
										<button type="button" class="dak-labs-co-remove" data-dak-co-remove="test" data-test="<?php echo esc_attr( $dak_line['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Remove %s', 'doctor-ak-portal' ), $dak_line['name'] ) ); ?>"><?php echo $icons['x']; ?></button>
									</li>
								<?php endforeach; ?>
							</ul>
							<?php echo $dak_bundle_box( isset( $dak_group['bundle'] ) ? $dak_group['bundle'] : null ); ?>
						</div>
					<?php endforeach; ?>
				<?php elseif ( $lab ) : ?>
					<p class="dak-labs-co-at" data-dak-co-lab-name><?php echo $icons['flask']; ?><span><?php echo esc_html( $lab['name'] ); ?></span></p>
				<?php endif; ?>

				<?php if ( empty( $multi ) ) : ?>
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
						<li class="dak-labs-co-line<?php echo $dak_line['available'] || ! $lab ? '' : ' is-missing'; ?>" data-dak-co-test="<?php echo esc_attr( $dak_line['id'] ); ?>">
							<div class="dak-labs-co-line-name">
								<strong><?php echo esc_html( $dak_line['name'] ); ?></strong>
								<span><?php echo esc_html( $dak_line['available'] || ! $lab ? implode( ' · ', array_filter( array( $dak_line['sample'], $dak_line['report'] ) ) ) : __( 'Not offered by this lab', 'doctor-ak-portal' ) ); ?></span>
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
				<?php echo $lab ? $dak_bundle_box( isset( $quote['bundle'] ) ? $quote['bundle'] : null ) : ''; ?>
				<?php endif; ?>

				<dl class="dak-labs-co-totals">
					<div><dt><?php esc_html_e( 'Subtotal', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-subtotal><?php echo esc_html( Lab_Catalog::money( $quote['subtotal'] ) ); ?></dd></div>
					<div data-dak-co-fee-row<?php echo $dak_is_home ? '' : ' hidden'; ?>><dt><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-fee><?php echo esc_html( $dak_fee > 0 ? Lab_Catalog::money( $dak_fee ) : __( 'Free', 'doctor-ak-portal' ) ); ?></dd></div>
					<?php if ( $quote['savings'] > 0 ) : ?>
						<div class="dak-labs-co-save"><dt><?php esc_html_e( 'You save', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( Lab_Catalog::money( $quote['savings'] ) ); ?></dd></div>
					<?php endif; ?>
					<div class="dak-labs-co-total"><dt><?php esc_html_e( 'Total', 'doctor-ak-portal' ); ?></dt><dd data-dak-co-total><?php echo esc_html( Lab_Catalog::money( $dak_total ) ); ?></dd></div>
				</dl>

				<?php if ( ! $guest && ! empty( $multi ) ) : ?>
					<button type="submit" form="dak-checkout-form" class="dak-button dak-button-primary dak-labs-co-submit" data-dak-co-submit data-label-pay="<?php esc_attr_e( 'Confirm & pay now', 'doctor-ak-portal' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of labs. */ _n( 'Confirm booking with %d lab', 'Confirm booking with %d labs', count( $groups ), 'doctor-ak-portal' ), count( $groups ) ) ); ?></button>
				<?php elseif ( ! $guest && $lab ) : ?>
					<button type="submit" form="dak-checkout-form" class="dak-button dak-button-primary dak-labs-co-submit" data-dak-co-submit data-label-pay="<?php esc_attr_e( 'Confirm & pay now', 'doctor-ak-portal' ); ?>"<?php disabled( ! $dak_days ); ?>><?php esc_html_e( 'Confirm booking', 'doctor-ak-portal' ); ?></button>
				<?php endif; ?>

				<ul class="dak-labs-co-assure">
					<li><?php echo $icons['wallet']; ?><?php echo esc_html( ! empty( $online_payment ) ? __( 'Pay online now or later — or at collection.', 'doctor-ak-portal' ) : __( 'Pay at collection — nothing to pay now.', 'doctor-ak-portal' ) ); ?></li>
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

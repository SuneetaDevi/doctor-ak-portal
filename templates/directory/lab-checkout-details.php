<?php
/**
 * Partial: the checkout's last step — who the booking is for (clinic staff
 * choose the patient), mobile number and notes. Included by lab-checkout.php
 * for both the one-lab and the several-labs form, with $dak_details_step
 * (its step number) set.
 *
 * @package DoctorAKPortal\Templates
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $icons are fixed SVG.
?>
<fieldset class="dak-labs-step">
	<?php if ( ! empty( $staff_booking ) ) : ?>
		<?php // Clinic staff book for a patient: the order is the patient's, never the staff member's own. ?>
		<legend><span class="dak-labs-num"><?php echo esc_html( $dak_details_step ); ?></span><?php esc_html_e( 'Patient', 'doctor-ak-portal' ); ?></legend>
		<div class="dak-field dak-labs-co-patient">
			<label for="dak-co-patient"><?php esc_html_e( 'Who is this booking for?', 'doctor-ak-portal' ); ?></label>
			<select id="dak-co-patient" name="patient_id" class="dak-select-searchable" required data-placeholder="<?php esc_attr_e( 'Search by P number, name or phone…', 'doctor-ak-portal' ); ?>" data-dak-co-patient aria-describedby="dak-co-patient-help">
				<option value=""><?php esc_html_e( '— Choose a patient —', 'doctor-ak-portal' ); ?></option>
				<?php foreach ( $patients as $dak_patient_id => $dak_patient ) : ?>
					<option value="<?php echo esc_attr( $dak_patient_id ); ?>" data-search="<?php echo esc_attr( $dak_patient['search'] ); ?>" data-phone="<?php echo esc_attr( $dak_patient['phone'] ); ?>"<?php selected( (int) $values['patient_id'], (int) $dak_patient_id ); ?>><?php echo esc_html( $dak_patient['number'] . ' · ' . $dak_patient['name'] . ( '' !== $dak_patient['phone'] ? ' · ' . $dak_patient['phone'] : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<small id="dak-co-patient-help"><?php echo esc_html( sprintf( /* translators: %s: staff member's name. */ __( 'You’re signed in as clinic staff (%s). The booking goes to the patient you choose — it shows in their portal and they’re notified.', 'doctor-ak-portal' ), $user_name ) ); ?></small>
		</div>
	<?php else : ?>
	<legend><span class="dak-labs-num"><?php echo esc_html( $dak_details_step ); ?></span><?php esc_html_e( 'Your details', 'doctor-ak-portal' ); ?></legend>
	<p class="dak-labs-co-who"><?php echo $icons['user']; ?><span><?php echo esc_html( sprintf( /* translators: 1: name, 2: email. */ __( 'Booking for %1$s (%2$s)', 'doctor-ak-portal' ), $user_name, $user_email ) ); ?></span></p>
	<?php endif; ?>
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

<?php
// Payment: at collection, or online now / later (only when the gateway is set up).
$dak_pay_options = array(
	'collection' => array( $icons['wallet'], __( 'Pay at collection', 'doctor-ak-portal' ), __( 'Pay the lab in cash when your sample is taken.', 'doctor-ak-portal' ) ),
);

if ( ! empty( $online_payment ) ) {
	if ( empty( $staff_booking ) ) {
		$dak_pay_options = array_merge(
			array( 'now' => array( $icons['lock'], __( 'Pay now', 'doctor-ak-portal' ), __( 'Pay securely online (card, mobile wallet or bank) — nothing to pay at collection.', 'doctor-ak-portal' ) ) ),
			$dak_pay_options
		);
	}

	$dak_pay_options['later'] = array( $icons['file'], __( 'Pay later', 'doctor-ak-portal' ), empty( $staff_booking ) ? __( 'Book now and pay online from your patient portal before your collection.', 'doctor-ak-portal' ) : __( 'The patient pays online from their portal (or at collection).', 'doctor-ak-portal' ) );
}

$dak_pay_value = isset( $dak_pay_options[ $values['payment'] ] ) ? $values['payment'] : array_key_first( $dak_pay_options );
?>
<fieldset class="dak-labs-step dak-labs-co-payment" data-dak-co-payment>
	<legend><span class="dak-labs-num"><?php echo esc_html( $dak_details_step + 1 ); ?></span><?php esc_html_e( 'Payment', 'doctor-ak-portal' ); ?></legend>
	<div class="dak-labs-methods dak-labs-pay-methods">
		<?php foreach ( $dak_pay_options as $dak_pay_key => $dak_pay ) : ?>
			<label class="dak-labs-method">
				<input type="radio" name="payment" value="<?php echo esc_attr( $dak_pay_key ); ?>"<?php checked( $dak_pay_value, $dak_pay_key ); ?>>
				<span class="dak-labs-method-body">
					<span class="dak-labs-method-title"><?php echo $dak_pay[0]; ?><?php echo esc_html( $dak_pay[1] ); ?></span>
					<span class="dak-labs-method-meta"><?php echo esc_html( $dak_pay[2] ); ?></span>
				</span>
			</label>
		<?php endforeach; ?>
	</div>
	<?php if ( ! empty( $online_payment ) && empty( $staff_booking ) ) : ?>
		<small class="dak-labs-pay-hint"><?php esc_html_e( 'Online payment needs a valid Pakistani mobile number (03xx…) above.', 'doctor-ak-portal' ); ?></small>
	<?php endif; ?>
</fieldset>
<?php
// phpcs:enable

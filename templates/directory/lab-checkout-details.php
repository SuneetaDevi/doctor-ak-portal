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
// phpcs:enable

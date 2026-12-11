<?php
/**
 * Template: staff's "Book lab tests" dialog (Dashboard → Lab Tests →
 * Orders, and Patients → "Book lab", which lands with ?book_patient=ID).
 *
 * Find the patient (P number, name or phone) → add tests and health
 * packages → a partner lab for each (prices, filtered by city and area —
 * the shared "Choose a lab" dialog) → either book a time now (lab visit or
 * home collection, a day and time slot per lab, phone, paid or pay at
 * collection) or send the tests to the patient to book themselves. The
 * booking belongs to the patient: it's in their portal's Lab tests tab and
 * they're told about it. Driven by doctor-ak-admin-lab-booking.js; saved by
 * Admin_Labs::handle_book_ajax().
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array $dak_booking  Admin_Labs::booking_data().
 * @var int   $book_patient Patient to preselect (0 = none).
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_book_patient = isset( $book_patient ) ? (int) $book_patient : 0;
?>
<div class="dak-portal dak-modal dak-lab-book-modal" id="dak-lab-book-modal" aria-hidden="true" data-lab-book-modal data-book-patient="<?php echo esc_attr( $dak_book_patient ); ?>">
	<div class="dak-modal-overlay" data-lab-book-close></div>

	<div class="dak-modal-dialog dak-modal-dialog-form" role="dialog" aria-modal="true" aria-labelledby="dak-lab-book-title">
		<div class="dak-modal-header">
			<h2 id="dak-lab-book-title"><?php esc_html_e( 'Book lab tests for a patient', 'doctor-ak-portal' ); ?></h2>
			<p class="dak-modal-subtitle"><?php esc_html_e( 'The booking is the patient’s — it shows in their portal’s Lab tests tab and they’re notified.', 'doctor-ak-portal' ); ?></p>
			<button type="button" class="dak-modal-close" data-lab-book-close aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>
		</div>

		<form class="dak-lab-book-form" data-lab-book-form novalidate>
			<div class="dak-modal-body">
				<script type="application/json" data-lab-book-data>
				<?php
				echo wp_json_encode(
					array(
						'tests'    => $dak_booking['tests'],
						'packages' => $dak_booking['packages'],
						'labs'     => $dak_booking['labs'],
					),
					JSON_HEX_TAG | JSON_HEX_AMP
				);
				?>
				</script>

				<fieldset class="dak-form-section">
					<legend><span class="dak-lab-step-num">1</span><?php esc_html_e( 'Patient', 'doctor-ak-portal' ); ?></legend>
					<div class="dak-field">
						<label for="dak-lab-book-patient"><?php esc_html_e( 'Registered patient', 'doctor-ak-portal' ); ?></label>
						<select id="dak-lab-book-patient" name="patient_id" class="dak-select-searchable" data-placeholder="<?php esc_attr_e( 'Search by P number, name or phone…', 'doctor-ak-portal' ); ?>" required>
							<option value=""><?php esc_html_e( '— Choose a patient —', 'doctor-ak-portal' ); ?></option>
							<?php foreach ( $dak_booking['patients'] as $dak_patient_id => $dak_patient ) : ?>
								<option
									value="<?php echo esc_attr( $dak_patient_id ); ?>"
									data-search="<?php echo esc_attr( $dak_patient['search'] ); ?>"
									data-patient-number="<?php echo esc_attr( $dak_patient['number'] ); ?>"
									data-patient-name="<?php echo esc_attr( $dak_patient['name'] ); ?>"
									data-patient-phone="<?php echo esc_attr( $dak_patient['phone'] ); ?>"
									<?php selected( $dak_book_patient, (int) $dak_patient_id ); ?>
								><?php echo esc_html( $dak_patient['number'] . ' · ' . $dak_patient['name'] . ( '' !== $dak_patient['phone'] ? ' · ' . $dak_patient['phone'] : '' ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="dak-field-hint"><?php esc_html_e( 'Find them by P number (e.g. P-041), name or phone. Not registered yet? Add them under Patients first.', 'doctor-ak-portal' ); ?></p>
					</div>
				</fieldset>

				<fieldset class="dak-form-section">
					<legend><span class="dak-lab-step-num">2</span><?php esc_html_e( 'Tests and a lab for each', 'doctor-ak-portal' ); ?></legend>
					<div class="dak-field dak-lab-book-finder">
						<label for="dak-lab-book-search"><?php esc_html_e( 'Add a test or health package', 'doctor-ak-portal' ); ?></label>
						<input type="search" id="dak-lab-book-search" data-lab-book-search autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. CBC, thyroid, fever panel', 'doctor-ak-portal' ); ?>" aria-controls="dak-lab-book-results">
						<ul class="dak-lab-book-results" id="dak-lab-book-results" data-lab-book-results hidden></ul>
					</div>

					<ul class="dak-lab-book-items" data-lab-book-items aria-live="polite"></ul>
					<p class="dak-field-hint" data-lab-book-empty><?php esc_html_e( 'No tests added yet.', 'doctor-ak-portal' ); ?></p>
					<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-lab-book-auto hidden><?php esc_html_e( 'Choose the cheapest labs for me', 'doctor-ak-portal' ); ?></button>
				</fieldset>

				<fieldset class="dak-form-section">
					<legend><span class="dak-lab-step-num">3</span><?php esc_html_e( 'Book a time, or let the patient book', 'doctor-ak-portal' ); ?></legend>
					<div class="dak-lab-pills">
						<label class="dak-lab-pill"><input type="radio" name="mode" value="book" checked><span><?php esc_html_e( 'Book a time now', 'doctor-ak-portal' ); ?></span></label>
						<label class="dak-lab-pill"><input type="radio" name="mode" value="suggest"><span><?php esc_html_e( 'Suggest only — the patient books', 'doctor-ak-portal' ); ?></span></label>
					</div>
					<p class="dak-field-hint" data-lab-book-suggest-hint hidden><?php esc_html_e( 'The tests (and any labs you chose) go to the patient’s Lab tests tab as “To book”. They choose the time. Health packages can only be booked here.', 'doctor-ak-portal' ); ?></p>

					<div data-lab-book-when>
						<div class="dak-lab-split-labs" data-lab-book-labs></div>

						<div class="dak-field dak-hidden" data-lab-book-address>
							<label for="dak-lab-book-address"><?php esc_html_e( 'Address for home sample collection', 'doctor-ak-portal' ); ?></label>
							<textarea id="dak-lab-book-address" name="address" rows="2" placeholder="<?php esc_attr_e( 'House, street, area, city', 'doctor-ak-portal' ); ?>"></textarea>
						</div>

						<div class="dak-field-row">
							<div class="dak-field">
								<label for="dak-lab-book-phone"><?php esc_html_e( 'Mobile number the lab can call', 'doctor-ak-portal' ); ?></label>
								<input type="tel" id="dak-lab-book-phone" name="phone" autocomplete="off" placeholder="03XXXXXXXXX">
							</div>
							<div class="dak-field">
								<span class="dak-field-label" id="dak-lab-book-paid-label"><?php esc_html_e( 'Payment', 'doctor-ak-portal' ); ?></span>
								<div class="dak-lab-pills" role="radiogroup" aria-labelledby="dak-lab-book-paid-label">
									<label class="dak-lab-pill"><input type="radio" name="paid" value="0" checked><span><?php esc_html_e( 'Pay at collection', 'doctor-ak-portal' ); ?></span></label>
									<label class="dak-lab-pill"><input type="radio" name="paid" value="1"><span><?php esc_html_e( 'Already paid', 'doctor-ak-portal' ); ?></span></label>
								</div>
							</div>
						</div>
					</div>

					<div class="dak-field">
						<label for="dak-lab-book-notes"><?php esc_html_e( 'Note (optional)', 'doctor-ak-portal' ); ?></label>
						<textarea id="dak-lab-book-notes" name="notes" rows="2" maxlength="500" placeholder="<?php esc_attr_e( 'For the lab, or for the patient when they book', 'doctor-ak-portal' ); ?>"></textarea>
					</div>
				</fieldset>

				<div class="dak-alert dak-alert-error dak-hidden" data-lab-book-error role="alert"></div>
			</div>

			<div class="dak-modal-footer dak-lab-book-footer">
				<div class="dak-lab-total">
					<span><?php esc_html_e( 'Total', 'doctor-ak-portal' ); ?></span>
					<strong data-lab-book-total>PKR 0</strong>
					<span class="dak-lab-total-note" data-lab-book-total-note></span>
				</div>
				<button type="button" class="dak-button dak-button-secondary" data-lab-book-close><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></button>
				<button type="submit" class="dak-button dak-button-primary" data-lab-book-submit><?php esc_html_e( 'Book', 'doctor-ak-portal' ); ?></button>
			</div>
		</form>
	</div>
</div>

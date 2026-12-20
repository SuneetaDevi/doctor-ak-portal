<?php
/**
 * Template: Dashboard "Settings" tab/section content, shared by the Admin,
 * Doctor, Receptionist and Patient dashboards — each account's own
 * notification email preferences (whether *they* personally receive
 * "appointment booked"/"payment received"/"cancelled" emails for
 * appointments involving them — a per-account choice, see
 * Notifications::user_wants(), not a clinic-wide switch). The light/dark
 * toggle lives in the public site header now (see templates/site-header.php)
 * — the dashboards no longer have a separate one.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var bool $notify_booking       Whether the current account receives "appointment booked" emails. Defaults true if unset.
 * @var bool $notify_paid          Whether the current account receives "payment received" emails. Defaults true if unset.
 * @var bool $notify_cancelled     Whether the current account receives "cancellation" emails. Defaults true if unset.
 * @var bool $notify_announcements Whether the current account receives "new blog post/service" announcement emails. Defaults true if unset.
 * @var bool|null $notify_review_request Whether the current patient receives "How was your appointment?" emails — only the patient dashboard passes it; the toggle is hidden otherwise.
 * @var bool|null $notify_whatsapp      Whether the current patient receives WhatsApp messages — only the patient dashboard passes it, and only while WhatsApp sending is on; hidden otherwise.
 * @var array|null $whatsapp_number     Patient's "WhatsApp number" card { display: string, verified: bool, profile_url: string } — only while WhatsApp codes work; hidden otherwise.
 * @var bool $show_save_button     Whether to render this section's own "Save preferences" button. Defaults true; the admin dashboard's Settings page passes false and saves this alongside Clinic Branding via its own single "Save Settings" button instead (see admin-settings-section.php).
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notify_booking       = isset( $notify_booking ) ? $notify_booking : true;
$notify_paid          = isset( $notify_paid ) ? $notify_paid : true;
$notify_cancelled     = isset( $notify_cancelled ) ? $notify_cancelled : true;
$notify_announcements = isset( $notify_announcements ) ? $notify_announcements : true;
$show_save_button     = ! isset( $show_save_button ) || $show_save_button;
$notify_review_request = isset( $notify_review_request ) ? $notify_review_request : null;
$notify_whatsapp       = isset( $notify_whatsapp ) ? $notify_whatsapp : null;
$whatsapp_number       = isset( $whatsapp_number ) && is_array( $whatsapp_number ) ? $whatsapp_number : null;
?>
<div class="dak-settings-section" id="dak-notification-preferences-form">
	<h2><?php esc_html_e( 'Notifications', 'doctor-ak-portal' ); ?></h2>
	<p class="dak-settings-section-subtitle"><?php esc_html_e( "These control only your own account — no one else's notifications are affected.", 'doctor-ak-portal' ); ?></p>

	<div class="dak-alert dak-alert-error dak-hidden" id="dak-notification-preferences-error" role="alert"></div>
	<div class="dak-alert dak-alert-success dak-hidden" id="dak-notification-preferences-success" role="status"></div>

	<div class="dak-settings-row">
		<div class="dak-settings-row-text">
			<strong><?php esc_html_e( 'Appointment booked', 'doctor-ak-portal' ); ?></strong>
			<p><?php esc_html_e( 'Email me when an appointment involving me is booked.', 'doctor-ak-portal' ); ?></p>
		</div>
		<label class="dak-toggle-switch">
			<input type="checkbox" id="dak-notify-booking" aria-label="<?php esc_attr_e( 'Appointment booked', 'doctor-ak-portal' ); ?>" <?php checked( $notify_booking ); ?>>
			<span></span>
		</label>
	</div>

	<div class="dak-settings-row">
		<div class="dak-settings-row-text">
			<strong><?php esc_html_e( 'Payment received', 'doctor-ak-portal' ); ?></strong>
			<p><?php esc_html_e( 'Email me when payment is completed for an appointment involving me.', 'doctor-ak-portal' ); ?></p>
		</div>
		<label class="dak-toggle-switch">
			<input type="checkbox" id="dak-notify-paid" aria-label="<?php esc_attr_e( 'Payment received', 'doctor-ak-portal' ); ?>" <?php checked( $notify_paid ); ?>>
			<span></span>
		</label>
	</div>

	<div class="dak-settings-row">
		<div class="dak-settings-row-text">
			<strong><?php esc_html_e( 'Cancellations', 'doctor-ak-portal' ); ?></strong>
			<p><?php esc_html_e( 'Email me when an appointment involving me is cancelled.', 'doctor-ak-portal' ); ?></p>
		</div>
		<label class="dak-toggle-switch">
			<input type="checkbox" id="dak-notify-cancelled" aria-label="<?php esc_attr_e( 'Cancellations', 'doctor-ak-portal' ); ?>" <?php checked( $notify_cancelled ); ?>>
			<span></span>
		</label>
	</div>

	<div class="dak-settings-row">
		<div class="dak-settings-row-text">
			<strong><?php esc_html_e( 'Announcements', 'doctor-ak-portal' ); ?></strong>
			<p><?php esc_html_e( 'Email me when a new blog post or service is added.', 'doctor-ak-portal' ); ?></p>
		</div>
		<label class="dak-toggle-switch">
			<input type="checkbox" id="dak-notify-announcements" aria-label="<?php esc_attr_e( 'Announcements', 'doctor-ak-portal' ); ?>" <?php checked( $notify_announcements ); ?>>
			<span></span>
		</label>
	</div>

	<?php if ( null !== $notify_review_request ) : ?>
		<div class="dak-settings-row">
			<div class="dak-settings-row-text">
				<strong><?php esc_html_e( 'Review requests', 'doctor-ak-portal' ); ?></strong>
				<p><?php esc_html_e( 'After a completed appointment or lab test, email me once to ask how it went.', 'doctor-ak-portal' ); ?></p>
			</div>
			<label class="dak-toggle-switch">
				<input type="checkbox" id="dak-notify-review-request" aria-label="<?php esc_attr_e( 'Review requests', 'doctor-ak-portal' ); ?>" <?php checked( $notify_review_request ); ?>>
				<span></span>
			</label>
		</div>
	<?php endif; ?>

	<?php if ( null !== $notify_whatsapp ) : ?>
		<div class="dak-settings-row">
			<div class="dak-settings-row-text">
				<strong><?php esc_html_e( 'WhatsApp messages', 'doctor-ak-portal' ); ?></strong>
				<p><?php esc_html_e( 'Send my appointment updates, reminders and lab bookings on WhatsApp too.', 'doctor-ak-portal' ); ?></p>
			</div>
			<label class="dak-toggle-switch">
				<input type="checkbox" id="dak-notify-whatsapp" aria-label="<?php esc_attr_e( 'WhatsApp messages', 'doctor-ak-portal' ); ?>" <?php checked( $notify_whatsapp ); ?>>
				<span></span>
			</label>
		</div>
	<?php endif; ?>

	<?php if ( $show_save_button ) : ?>
		<button type="button" class="dak-button dak-button-primary" id="dak-notification-preferences-save">
			<span class="dak-button-label"><?php esc_html_e( 'Save preferences', 'doctor-ak-portal' ); ?></span>
		</button>
	<?php endif; ?>
</div>

<?php if ( null !== $whatsapp_number ) : ?>
	<div class="dak-settings-section dak-wa-verify" id="dak-wa-verify">
		<h2><?php esc_html_e( 'WhatsApp number', 'doctor-ak-portal' ); ?></h2>
		<p class="dak-settings-section-subtitle"><?php esc_html_e( 'Verify your number to log in with a code sent on WhatsApp — no password needed.', 'doctor-ak-portal' ); ?></p>

		<div class="dak-alert dak-alert-error dak-hidden" id="dak-wa-verify-error" role="alert"></div>
		<div class="dak-alert dak-alert-success dak-hidden" id="dak-wa-verify-success" role="status"></div>

		<div class="dak-settings-row">
			<div class="dak-settings-row-text">
				<?php if ( '' === $whatsapp_number['display'] ) : ?>
					<strong><?php esc_html_e( 'No phone number yet', 'doctor-ak-portal' ); ?></strong>
					<p>
						<?php esc_html_e( 'Add your mobile number in your profile first.', 'doctor-ak-portal' ); ?>
						<?php if ( ! empty( $whatsapp_number['profile_url'] ) ) : ?>
							<a href="<?php echo esc_url( $whatsapp_number['profile_url'] ); ?>"><?php esc_html_e( 'Edit profile', 'doctor-ak-portal' ); ?></a>
						<?php endif; ?>
					</p>
				<?php else : ?>
					<strong><?php echo esc_html( $whatsapp_number['display'] ); ?></strong>
					<p id="dak-wa-verify-state">
						<?php echo esc_html( $whatsapp_number['verified'] ? __( 'Verified — you can log in with a WhatsApp code.', 'doctor-ak-portal' ) : __( 'Not verified yet.', 'doctor-ak-portal' ) ); ?>
					</p>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $whatsapp_number['display'] && ! $whatsapp_number['verified'] ) : ?>
				<button type="button" class="dak-button dak-button-secondary dak-button-sm" id="dak-wa-verify-send">
					<span class="dak-button-label"><?php esc_html_e( 'Send code', 'doctor-ak-portal' ); ?></span>
				</button>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $whatsapp_number['display'] && ! $whatsapp_number['verified'] ) : ?>
			<div class="dak-wa-verify-step dak-hidden" id="dak-wa-verify-step">
				<div class="dak-field">
					<label for="dak-wa-verify-code"><?php esc_html_e( '6-digit code', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-wa-verify-code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" spellcheck="false">
				</div>
				<button type="button" class="dak-button dak-button-primary" id="dak-wa-verify-check">
					<span class="dak-button-label"><?php esc_html_e( 'Verify', 'doctor-ak-portal' ); ?></span>
				</button>
			</div>
		<?php endif; ?>
	</div>
<?php endif; ?>

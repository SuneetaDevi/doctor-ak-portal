<?php
/**
 * Template: "Log in with a WhatsApp code" on the login page — shown only
 * while WhatsApp codes work (see Login_Handler::handle_whatsapp_send() /
 * handle_whatsapp_login() and assets/js/doctor-ak-whatsapp-login.js).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string $redirect_to Same-site URL to return to after login, or ''.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$redirect_to = isset( $redirect_to ) ? $redirect_to : '';
$loader      = new \DoctorAKPortal\Includes\Template_Loader();
?>
<div class="dak-wa-login">
	<p class="dak-wa-login-or" aria-hidden="true"><span><?php esc_html_e( 'or', 'doctor-ak-portal' ); ?></span></p>

	<button type="button" class="dak-button dak-button-secondary dak-button-block" id="dak-wa-login-open" aria-controls="dak-wa-login-form" aria-expanded="false">
		<span class="dak-button-label"><?php esc_html_e( 'Log in with a WhatsApp code', 'doctor-ak-portal' ); ?></span>
	</button>

	<form id="dak-wa-login-form" class="dak-acct-form dak-hidden" novalidate>
		<?php if ( '' !== $redirect_to ) : ?>
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
		<?php endif; ?>

		<p class="dak-acct-hint"><?php esc_html_e( 'For patients who have verified their WhatsApp number in Settings. We’ll send a 6-digit code to WhatsApp.', 'doctor-ak-portal' ); ?></p>

		<div class="dak-field">
			<label for="dak-wa-login-phone-number"><?php esc_html_e( 'WhatsApp number', 'doctor-ak-portal' ); ?></label>
			<?php
			echo $loader->get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its own output.
				'partials/phone-field.php',
				array(
					'id_prefix' => 'dak-wa-login-phone',
					'dial_code' => \DoctorAKPortal\Includes\Phone::DEFAULT_DIAL_CODE,
					'number'    => '',
					'required'  => true,
				)
			);
			?>
			<span class="dak-field-error" data-field="phone_number"></span>
		</div>

		<div class="dak-field dak-hidden" data-wa-step="code">
			<label for="dak-wa-login-code"><?php esc_html_e( '6-digit code', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-wa-login-code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" spellcheck="false">
			<span class="dak-field-error" data-field="code"></span>
		</div>

		<div class="dak-acct-row dak-hidden" data-wa-step="code">
			<label class="dak-checkbox">
				<input type="checkbox" name="remember" value="1">
				<span><?php esc_html_e( 'Remember me', 'doctor-ak-portal' ); ?></span>
			</label>
			<button type="button" class="dak-link-button dak-acct-link" id="dak-wa-login-resend"><?php esc_html_e( 'Send a new code', 'doctor-ak-portal' ); ?></button>
		</div>

		<button type="submit" class="dak-button dak-button-primary dak-button-block dak-acct-submit" id="dak-wa-login-submit">
			<span class="dak-button-label"><?php esc_html_e( 'Send code', 'doctor-ak-portal' ); ?></span>
		</button>

		<p class="dak-wa-login-back">
			<button type="button" class="dak-link-button dak-acct-link" id="dak-wa-login-back"><?php esc_html_e( 'Use my password instead', 'doctor-ak-portal' ); ?></button>
		</p>
	</form>
</div>

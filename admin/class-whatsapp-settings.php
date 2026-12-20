<?php
/**
 * Settings → WhatsApp admin page.
 *
 * @package DoctorAKPortal\Admin
 */

namespace DoctorAKPortal\Admin;

use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Whatsapp;
use DoctorAKPortal\Includes\Whatsapp_Queue;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Whatsapp_Settings
 *
 * Connects the clinic's WhatsApp Business number to the site and controls
 * which WhatsApp messages are sent:
 * - "Connect WhatsApp Business number" opens Meta's Embedded Signup popup
 *   (needs the Meta app's App ID, App secret and Embedded Signup
 *   configuration ID saved first); the number keeps working in the
 *   WhatsApp Business app on the phone.
 * - For testing (Meta's free test number), the Phone number ID, WhatsApp
 *   Business Account ID and an access token can be entered by hand.
 * - A switch per message type, its template name, and the template
 *   language; a test send; the recent-messages log (no message text).
 */
class Whatsapp_Settings {

	const PAGE        = 'doctor-ak-whatsapp-settings';
	const GROUP       = 'doctor_ak_whatsapp_settings';
	const NONCE       = 'doctor_ak_whatsapp_admin';
	const AJAX_CONNECT = 'doctor_ak_whatsapp_connect';

	/**
	 * Registers the settings page under Settings.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'WhatsApp', 'doctor-ak-portal' ),
			__( 'WhatsApp', 'doctor-ak-portal' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers each option with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			Whatsapp::OPTION_ENABLED,
			array(
				'sanitize_callback' => array( $this, 'sanitize_flag' ),
				'default'           => '0',
			)
		);
		register_setting( self::GROUP, Whatsapp::OPTION_APP_ID, array( 'sanitize_callback' => array( $this, 'sanitize_digits' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_CONFIG_ID, array( 'sanitize_callback' => array( $this, 'sanitize_digits' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_PHONE_NUMBER_ID, array( 'sanitize_callback' => array( $this, 'sanitize_digits' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_WABA_ID, array( 'sanitize_callback' => array( $this, 'sanitize_digits' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_APP_SECRET, array( 'sanitize_callback' => array( $this, 'sanitize_app_secret' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_TOKEN, array( 'sanitize_callback' => array( $this, 'sanitize_token' ) ) );
		register_setting(
			self::GROUP,
			Whatsapp::OPTION_LANGUAGE,
			array(
				'sanitize_callback' => array( $this, 'sanitize_language' ),
				'default'           => 'en',
			)
		);
		register_setting( self::GROUP, Whatsapp::OPTION_TEMPLATES, array( 'sanitize_callback' => array( $this, 'sanitize_templates' ) ) );
		register_setting( self::GROUP, Whatsapp::OPTION_TOGGLES, array( 'sanitize_callback' => array( $this, 'sanitize_toggles' ) ) );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string '1' or '0'.
	 */
	public function sanitize_flag( $value ) {
		return '1' === (string) $value ? '1' : '0';
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string Digits only.
	 */
	public function sanitize_digits( $value ) {
		return preg_replace( '/\D/', '', (string) $value );
	}

	/**
	 * A secret is never shown again: a blank field keeps the saved one.
	 *
	 * @param mixed  $value  Raw value.
	 * @param string $option Option name.
	 * @return string
	 */
	private function keep_secret( $value, $option ) {
		$value = trim( (string) $value );

		return '' === $value ? (string) get_option( $option, '' ) : preg_replace( '/[^A-Za-z0-9_\-\.|]/', '', $value );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_app_secret( $value ) {
		return $this->keep_secret( $value, Whatsapp::OPTION_APP_SECRET );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_token( $value ) {
		return $this->keep_secret( $value, Whatsapp::OPTION_TOKEN );
	}

	/**
	 * @param mixed $value Raw value.
	 * @return string e.g. 'en', 'en_US', 'ur'.
	 */
	public function sanitize_language( $value ) {
		$value = trim( (string) $value );

		return preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $value ) ? $value : 'en';
	}

	/**
	 * @param mixed $value Raw value.
	 * @return array type => template name.
	 */
	public function sanitize_templates( $value ) {
		$clean = array();
		$value = is_array( $value ) ? $value : array();

		foreach ( array_keys( Whatsapp::message_types() ) as $type ) {
			// Meta template names: lowercase letters, digits and underscores.
			$name = isset( $value[ $type ] ) ? strtolower( trim( (string) $value[ $type ] ) ) : '';
			$name = preg_replace( '/[^a-z0-9_]/', '', preg_replace( '/[\s\-]+/', '_', $name ) );

			if ( '' !== $name ) {
				$clean[ $type ] = substr( $name, 0, 100 );
			}
		}

		return $clean;
	}

	/**
	 * @param mixed $value Raw value.
	 * @return array type => '1'|'0'.
	 */
	public function sanitize_toggles( $value ) {
		$clean = array();
		$value = is_array( $value ) ? $value : array();

		foreach ( array_keys( Whatsapp::message_types() ) as $type ) {
			$clean[ $type ] = isset( $value[ $type ] ) && '1' === (string) $value[ $type ] ? '1' : '0';
		}

		return $clean;
	}

	/**
	 * Loads the Embedded Signup script on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'doctor-ak-portal-whatsapp-admin',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-whatsapp-admin.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-whatsapp-admin.js' ),
			true
		);

		wp_localize_script(
			'doctor-ak-portal-whatsapp-admin',
			'dakWhatsappAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'action'       => self::AJAX_CONNECT,
				'nonce'        => wp_create_nonce( self::NONCE ),
				'appId'        => Whatsapp::app_id(),
				'configId'     => Whatsapp::config_id(),
				'graphVersion' => Whatsapp::graph_version(),
				'i18n'         => array(
					'connecting' => __( 'Connecting…', 'doctor-ak-portal' ),
					'cancelled'  => __( 'The Meta window was closed before signup finished.', 'doctor-ak-portal' ),
					'atStep'     => __( 'Stopped at:', 'doctor-ak-portal' ),
					'failed'     => __( 'Something went wrong. Please try again.', 'doctor-ak-portal' ),
					'sdkFailed'  => __( 'Couldn’t load Meta’s sign-in script. Check that nothing is blocking connect.facebook.net and reload.', 'doctor-ak-portal' ),
				),
			)
		);
	}

	/**
	 * AJAX: finishes Embedded Signup with the popup's code and IDs.
	 *
	 * @return void
	 */
	public function handle_connect() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'doctor-ak-portal' ) ), 403 );
		}

		$result = Whatsapp::complete_signup(
			isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '',
			isset( $_POST['phone_number_id'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_number_id'] ) ) : '',
			isset( $_POST['waba_id'] ) ? sanitize_text_field( wp_unslash( $_POST['waba_id'] ) ) : ''
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$number = $result['status']['display_number'];

		wp_send_json_success(
			array(
				'message' => '' !== $result['warning']
					? $result['warning']
					/* translators: %s: phone number. */
					: sprintf( __( 'Connected %s. Turn on “Send WhatsApp messages” below when you’re ready.', 'doctor-ak-portal' ), '' !== $number ? $number : __( 'the number', 'doctor-ak-portal' ) ),
			)
		);
	}

	/**
	 * admin-post: "Check connection", "Forget connection" and "Send test".
	 *
	 * @return void
	 */
	public function handle_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'doctor-ak-portal' ), 403 );
		}

		check_admin_referer( self::NONCE );

		$do     = isset( $_POST['dak_wa_do'] ) ? sanitize_key( wp_unslash( $_POST['dak_wa_do'] ) ) : '';
		$notice = array(
			'type' => 'success',
			'text' => '',
		);

		if ( 'refresh' === $do ) {
			$status = Whatsapp::refresh_status();
			$notice = is_wp_error( $status )
				? array( 'type' => 'error', 'text' => $status->get_error_message() )
				: array( 'type' => 'success', 'text' => __( 'Connection checked.', 'doctor-ak-portal' ) );
		} elseif ( 'forget' === $do ) {
			Whatsapp::forget();
			$notice['text'] = __( 'The connection was removed from this site. Sending has stopped.', 'doctor-ak-portal' );
		} elseif ( 'test' === $do ) {
			$notice = $this->send_test(
				isset( $_POST['dak_wa_test_to'] ) ? sanitize_text_field( wp_unslash( $_POST['dak_wa_test_to'] ) ) : '',
				isset( $_POST['dak_wa_test_template'] ) ? sanitize_text_field( wp_unslash( $_POST['dak_wa_test_template'] ) ) : '',
				isset( $_POST['dak_wa_test_language'] ) ? sanitize_text_field( wp_unslash( $_POST['dak_wa_test_language'] ) ) : ''
			);
		}

		set_transient( 'dak_wa_admin_notice_' . get_current_user_id(), $notice, 60 );

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Sends a test message. Templates of this site get sample values.
	 *
	 * @param string $to       Number.
	 * @param string $template Template name.
	 * @param string $language Language code.
	 * @return array Notice { type, text }.
	 */
	private function send_test( $to, $template, $language ) {
		$to       = Whatsapp::normalize( $to );
		$template = preg_replace( '/[^a-z0-9_]/', '', strtolower( $template ) );
		$language = $this->sanitize_language( $language );

		if ( '' === $to || '' === $template ) {
			return array(
				'type' => 'error',
				'text' => __( 'Enter a number and a template name.', 'doctor-ak-portal' ),
			);
		}

		$params = array();
		$code   = null;
		$type   = 'test';

		foreach ( Whatsapp::message_types() as $key => $info ) {
			if ( Whatsapp::template_name( $key ) === $template ) {
				$type = $key;

				if ( 'login_code' === $key ) {
					$code   = '123456';
					$params = array( $code );
				} else {
					for ( $i = 1; $i <= $info['params']; $i++ ) {
						/* translators: %d: variable number. */
						$params[] = sprintf( __( 'Test %d', 'doctor-ak-portal' ), $i );
					}
				}
				break;
			}
		}

		$result = Whatsapp::send_template( $to, $template, $params, $code, $language );

		if ( is_wp_error( $result ) ) {
			Whatsapp_Queue::log( $to, $type, $template, 'failed', '', $result->get_error_message() );

			return array(
				'type' => 'error',
				/* translators: %s: error from Meta. */
				'text' => sprintf( __( 'Meta refused the test message: %s', 'doctor-ak-portal' ), $result->get_error_message() ),
			);
		}

		Whatsapp_Queue::log( $to, $type, $template, 'sent', $result );

		return array(
			'type' => 'success',
			'text' => __( 'Test message accepted by Meta. The log below updates when it’s delivered.', 'doctor-ak-portal' ),
		);
	}

	/**
	 * A small admin-post form with one button.
	 *
	 * @param string $do      Action.
	 * @param string $label   Button label.
	 * @param string $class   Button class.
	 * @param string $confirm Confirmation text, or ''.
	 * @return void
	 */
	private function action_button( $do, $label, $class = 'button', $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 8px 8px 0;"<?php echo '' !== $confirm ? ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : ''; ?>>
			<input type="hidden" name="action" value="doctor_ak_whatsapp_admin">
			<input type="hidden" name="dak_wa_do" value="<?php echo esc_attr( $do ); ?>">
			<?php wp_nonce_field( self::NONCE ); ?>
			<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status      = Whatsapp::status();
		$configured  = Whatsapp::is_configured();
		$notice      = get_transient( 'dak_wa_admin_notice_' . get_current_user_id() );
		$types       = Whatsapp::message_types();
		$templates   = get_option( Whatsapp::OPTION_TEMPLATES, array() );
		$templates   = is_array( $templates ) ? $templates : array();
		$enabled     = '1' === (string) get_option( Whatsapp::OPTION_ENABLED, '0' );
		$has_secret  = '' !== Whatsapp::app_secret();
		$has_token   = '' !== Whatsapp::token();
		$can_connect = '' !== Whatsapp::app_id() && '' !== Whatsapp::config_id() && $has_secret;

		delete_transient( 'dak_wa_admin_notice_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WhatsApp', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'Send patients appointment updates, reminders, lab booking confirmations and login codes on WhatsApp from the clinic’s own number. The number keeps working in the WhatsApp Business app on the clinic phone.', 'doctor-ak-portal' ); ?></p>

			<?php if ( is_array( $notice ) && '' !== $notice['text'] ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Connection', 'doctor-ak-portal' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
					<td>
						<?php if ( ! $configured ) : ?>
							<strong><?php esc_html_e( 'Not connected', 'doctor-ak-portal' ); ?></strong>
						<?php elseif ( ! empty( $status['disconnected'] ) ) : ?>
							<strong style="color:#b32d2e;"><?php esc_html_e( 'Disconnected by Meta — messages have stopped', 'doctor-ak-portal' ); ?></strong>
							<p class="description">
								<?php
								printf(
									/* translators: 1: reason, 2: date and time. */
									esc_html__( 'Reason: %1$s (%2$s). Open WhatsApp Business on the clinic phone, then connect the number again.', 'doctor-ak-portal' ),
									esc_html( '' !== $status['disconnect_reason'] ? $status['disconnect_reason'] : __( 'not given', 'doctor-ak-portal' ) ),
									esc_html( $status['disconnected_at'] )
								);
								?>
							</p>
						<?php else : ?>
							<strong style="color:#008a20;"><?php esc_html_e( 'Connected', 'doctor-ak-portal' ); ?></strong>
							<?php if ( ! $enabled ) : ?>
								— <?php esc_html_e( 'sending is switched off below', 'doctor-ak-portal' ); ?>
							<?php endif; ?>
						<?php endif; ?>

						<?php if ( $configured ) : ?>
							<p class="description">
								<?php
								echo esc_html(
									implode(
										' · ',
										array_filter(
											array(
												$status['display_number'],
												$status['verified_name'],
												'' !== $status['quality'] ? sprintf( /* translators: %s: GREEN, YELLOW or RED. */ __( 'Quality: %s', 'doctor-ak-portal' ), $status['quality'] ) : '',
												$status['is_on_biz_app'] ? __( 'Also on the WhatsApp Business app', 'doctor-ak-portal' ) : '',
												0 === (int) $status['token_expires'] ? __( 'Token never expires', 'doctor-ak-portal' ) : ( (int) $status['token_expires'] > 1 ? sprintf( /* translators: %s: date. */ __( 'Token expires %s', 'doctor-ak-portal' ), wp_date( 'j M Y', (int) $status['token_expires'] ) ) : ( 1 === (int) $status['token_expires'] ? __( 'Token no longer valid', 'doctor-ak-portal' ) : '' ) ),
												'' !== $status['checked_at'] ? sprintf( /* translators: %s: date and time. */ __( 'Checked %s', 'doctor-ak-portal' ), $status['checked_at'] ) : '',
											)
										)
									)
								);
								?>
							</p>
							<?php if ( '' !== $status['error'] ) : ?>
								<p class="description" style="color:#b32d2e;"><?php echo esc_html( $status['error'] ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Clinic number', 'doctor-ak-portal' ); ?></th>
					<td>
						<?php if ( $can_connect ) : ?>
							<button type="button" class="button button-primary" id="dak-wa-connect" disabled><?php echo esc_html( $configured ? __( 'Connect again', 'doctor-ak-portal' ) : __( 'Connect WhatsApp Business number', 'doctor-ak-portal' ) ); ?></button>
							<p class="description"><?php esc_html_e( 'Opens Meta’s window. Choose “Connect your existing WhatsApp Business app”, enter the clinic number, then scan the QR code with WhatsApp Business on the clinic phone. Keep the phone app open at least once every 14 days.', 'doctor-ak-portal' ); ?></p>
							<p id="dak-wa-connect-result" class="description" role="status" aria-live="polite"></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Save the App ID, App secret and Embedded Signup configuration ID below to get the connect button. For testing, you can instead enter the Phone number ID, Account ID and access token of Meta’s test number.', 'doctor-ak-portal' ); ?></p>
						<?php endif; ?>
						<div style="margin-top:12px;">
							<?php
							if ( $configured ) {
								$this->action_button( 'refresh', __( 'Check connection', 'doctor-ak-portal' ) );
								$this->action_button( 'forget', __( 'Forget connection', 'doctor-ak-portal' ), 'button button-link-delete', __( 'Remove the WhatsApp connection from this site? Messages and login codes stop until it is connected again.', 'doctor-ak-portal' ) );
							}
							?>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Webhook', 'doctor-ak-portal' ); ?></th>
					<td>
						<p><?php esc_html_e( 'In the Meta app: WhatsApp → Configuration → Webhook. Callback URL:', 'doctor-ak-portal' ); ?><br><code><?php echo esc_html( Whatsapp::webhook_url() ); ?></code></p>
						<p><?php esc_html_e( 'Verify token:', 'doctor-ak-portal' ); ?><br><code><?php echo esc_html( Whatsapp::verify_token() ); ?></code></p>
						<p class="description"><?php esc_html_e( 'Subscribe to the “messages” and “account_update” fields. Incoming chats are ignored; only delivery updates and disconnect alerts are used.', 'doctor-ak-portal' ); ?></p>
					</td>
				</tr>
			</table>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Messages', 'doctor-ak-portal' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send WhatsApp messages', 'doctor-ak-portal' ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( Whatsapp::OPTION_ENABLED ); ?>" value="0">
							<label><input type="checkbox" name="<?php echo esc_attr( Whatsapp::OPTION_ENABLED ); ?>" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'On', 'doctor-ak-portal' ); ?></label>
							<p class="description"><?php esc_html_e( 'The main switch. Turn it on only after the templates below are approved in Meta.', 'doctor-ak-portal' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dak-wa-language"><?php esc_html_e( 'Template language', 'doctor-ak-portal' ); ?></label></th>
						<td>
							<input type="text" class="small-text" id="dak-wa-language" name="<?php echo esc_attr( Whatsapp::OPTION_LANGUAGE ); ?>" value="<?php echo esc_attr( Whatsapp::language() ); ?>">
							<p class="description"><?php esc_html_e( 'Exactly as chosen when the templates were created in Meta — usually “en” (English) or “en_US” (English US).', 'doctor-ak-portal' ); ?></p>
						</td>
					</tr>
				</table>

				<table class="widefat striped" style="max-width:900px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Message', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'On', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'Template name in Meta', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'Variables', 'doctor-ak-portal' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $types as $type => $info ) : ?>
							<tr>
								<td><?php echo esc_html( $info['label'] ); ?></td>
								<td>
									<input type="hidden" name="<?php echo esc_attr( Whatsapp::OPTION_TOGGLES . '[' . $type . ']' ); ?>" value="0">
									<input type="checkbox" name="<?php echo esc_attr( Whatsapp::OPTION_TOGGLES . '[' . $type . ']' ); ?>" value="1" aria-label="<?php echo esc_attr( $info['label'] ); ?>" <?php checked( Whatsapp::type_enabled( $type ) ); ?>>
								</td>
								<td><input type="text" class="regular-text" name="<?php echo esc_attr( Whatsapp::OPTION_TEMPLATES . '[' . $type . ']' ); ?>" value="<?php echo esc_attr( isset( $templates[ $type ] ) ? $templates[ $type ] : '' ); ?>" placeholder="<?php echo esc_attr( $info['template'] ); ?>"></td>
								<td><?php echo esc_html( (string) $info['params'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Leave a template name empty to use the suggested name. Each template must have exactly the number of variables shown, in the order given in the setup guide. “Verification and login codes” must be an Authentication template with a “Copy code” button.', 'doctor-ak-portal' ); ?></p>

				<h2><?php esc_html_e( 'Meta app', 'doctor-ak-portal' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dak-wa-app-id"><?php esc_html_e( 'App ID', 'doctor-ak-portal' ); ?></label></th>
						<td><input type="text" class="regular-text" id="dak-wa-app-id" name="<?php echo esc_attr( Whatsapp::OPTION_APP_ID ); ?>" value="<?php echo esc_attr( (string) get_option( Whatsapp::OPTION_APP_ID, '' ) ); ?>" autocomplete="off" inputmode="numeric"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dak-wa-app-secret"><?php esc_html_e( 'App secret', 'doctor-ak-portal' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="dak-wa-app-secret" name="<?php echo esc_attr( Whatsapp::OPTION_APP_SECRET ); ?>" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $has_secret ? __( 'Saved — leave empty to keep it', 'doctor-ak-portal' ) : '' ); ?>">
							<p class="description"><?php esc_html_e( 'Meta app → App settings → Basic. Used to finish the connection and to check that webhooks really come from Meta. Never shown again after saving.', 'doctor-ak-portal' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dak-wa-config-id"><?php esc_html_e( 'Embedded Signup configuration ID', 'doctor-ak-portal' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="dak-wa-config-id" name="<?php echo esc_attr( Whatsapp::OPTION_CONFIG_ID ); ?>" value="<?php echo esc_attr( (string) get_option( Whatsapp::OPTION_CONFIG_ID, '' ) ); ?>" autocomplete="off" inputmode="numeric">
							<p class="description"><?php esc_html_e( 'Meta app → Facebook Login for Business → Configurations.', 'doctor-ak-portal' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Number details', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Filled in automatically by “Connect”. Enter them by hand only for testing with Meta’s test number (Meta app → WhatsApp → API Setup).', 'doctor-ak-portal' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dak-wa-phone-id"><?php esc_html_e( 'Phone number ID', 'doctor-ak-portal' ); ?></label></th>
						<td><input type="text" class="regular-text" id="dak-wa-phone-id" name="<?php echo esc_attr( Whatsapp::OPTION_PHONE_NUMBER_ID ); ?>" value="<?php echo esc_attr( Whatsapp::phone_number_id() ); ?>" autocomplete="off" inputmode="numeric"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dak-wa-waba-id"><?php esc_html_e( 'WhatsApp Business Account ID', 'doctor-ak-portal' ); ?></label></th>
						<td><input type="text" class="regular-text" id="dak-wa-waba-id" name="<?php echo esc_attr( Whatsapp::OPTION_WABA_ID ); ?>" value="<?php echo esc_attr( Whatsapp::waba_id() ); ?>" autocomplete="off" inputmode="numeric"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dak-wa-token"><?php esc_html_e( 'Access token', 'doctor-ak-portal' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="dak-wa-token" name="<?php echo esc_attr( Whatsapp::OPTION_TOKEN ); ?>" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $has_token ? __( 'Saved — leave empty to keep it', 'doctor-ak-portal' ) : '' ); ?>">
							<?php if ( defined( 'DOCTOR_AK_WA_TOKEN' ) ) : ?>
								<p class="description"><?php esc_html_e( 'Set in wp-config.php (DOCTOR_AK_WA_TOKEN) — that one is used.', 'doctor-ak-portal' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'For testing, use a System User token (Meta Business settings → System users) — the temporary token on the API Setup page stops working after 24 hours.', 'doctor-ak-portal' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php if ( $configured ) : ?>
				<h2><?php esc_html_e( 'Send a test message', 'doctor-ak-portal' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="doctor_ak_whatsapp_admin">
					<input type="hidden" name="dak_wa_do" value="test">
					<?php wp_nonce_field( self::NONCE ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="dak-wa-test-to"><?php esc_html_e( 'To', 'doctor-ak-portal' ); ?></label></th>
							<td><input type="tel" class="regular-text" id="dak-wa-test-to" name="dak_wa_test_to" placeholder="+923001234567" required></td>
						</tr>
						<tr>
							<th scope="row"><label for="dak-wa-test-template"><?php esc_html_e( 'Template', 'doctor-ak-portal' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="dak-wa-test-template" name="dak_wa_test_template" value="hello_world" required>
								<input type="text" class="small-text" name="dak_wa_test_language" value="en_US" aria-label="<?php esc_attr_e( 'Language', 'doctor-ak-portal' ); ?>">
								<p class="description"><?php esc_html_e( '“hello_world” (en_US) is Meta’s ready-made sample. Any of the template names above is sent with sample values. With the test number, the “To” number must be added as a recipient on Meta’s API Setup page first.', 'doctor-ak-portal' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Send test', 'doctor-ak-portal' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Recent messages', 'doctor-ak-portal' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %d: days. */
					esc_html__( 'The last 50. Only the number, the message type and its delivery status are kept — never the message text — and entries are deleted after %d days.', 'doctor-ak-portal' ),
					(int) Whatsapp_Queue::LOG_DAYS
				);
				?>
			</p>
			<?php $rows = Whatsapp_Queue::recent( 50 ); ?>
			<?php if ( empty( $rows ) ) : ?>
				<p><?php esc_html_e( 'Nothing sent yet.', 'doctor-ak-portal' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:1100px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'To', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'Message', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th><?php esc_html_e( 'Problem', 'doctor-ak-portal' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( get_date_from_gmt( $row['updated_at'], 'j M Y, H:i' ) ); ?></td>
								<td><?php echo esc_html( Whatsapp::mask( $row['recipient'] ) ); ?></td>
								<td><?php echo esc_html( isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ]['label'] : $row['type'] ); ?> <code><?php echo esc_html( $row['template'] ); ?></code></td>
								<td><?php echo esc_html( ucfirst( $row['status'] ) ); ?></td>
								<td><?php echo esc_html( $row['error'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}

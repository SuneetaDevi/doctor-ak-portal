<?php
/**
 * Partial: on a doctor's Clinics / Services / Video Consultation tab, the
 * changes they've sent that are waiting for an administrator's approval
 * (with a Withdraw button), and recently approved/rejected ones.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $change_pending    Pending requests (with 'title' and 'diff'), see Admin_Doctor_Changes::doctor_tab_context().
 * @var array  $change_recent     Recently reviewed requests (with 'title').
 * @var string $change_notice     'withdrawn', 'withdraw_failed' or ''.
 * @var string $change_action_url admin-post.php URL.
 * @var string $change_nonce      Withdraw nonce.
 * @var string $change_return_url This tab's URL.
 */

use DoctorAKPortal\Frontend\Admin_Doctor_Changes;
use DoctorAKPortal\Includes\Dashboard_Format;
use DoctorAKPortal\Includes\Doctor_Change_Requests;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="dak-change-intro">
	<?php esc_html_e( 'Anything you add, edit or remove here is checked by an administrator first. Patients keep seeing your current details until it’s approved.', 'doctor-ak-portal' ); ?>
</p>

<?php if ( 'withdrawn' === $change_notice ) : ?>
	<div class="dak-alert dak-alert-success" role="status"><?php esc_html_e( 'Change withdrawn. Nothing was changed.', 'doctor-ak-portal' ); ?></div>
<?php elseif ( 'withdraw_failed' === $change_notice ) : ?>
	<div class="dak-alert dak-alert-error" role="alert"><?php esc_html_e( 'That change has already been reviewed, so it can’t be withdrawn.', 'doctor-ak-portal' ); ?></div>
<?php endif; ?>

<?php if ( ! empty( $change_pending ) ) : ?>
	<section class="dak-results dak-change-pending" aria-labelledby="dak-change-pending-title">
		<div class="dak-results-tools">
			<h2 class="dak-results-title" id="dak-change-pending-title"><?php esc_html_e( 'Waiting for approval', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $change_pending ) ) ); ?></span></h2>
		</div>
		<div class="dak-change-list">
			<?php foreach ( $change_pending as $dak_change ) : ?>
				<article class="dak-change-card is-pending" id="dak-change-<?php echo esc_attr( $dak_change['id'] ); ?>">
					<header class="dak-change-card-head">
						<div class="dak-change-card-title">
							<span class="dak-change-kind"><?php echo esc_html( $dak_change['title'] ); ?></span>
							<strong><?php echo esc_html( $dak_change['summary'] ); ?></strong>
							<span class="dak-change-meta"><?php echo esc_html( sprintf( /* translators: %s: date/time. */ __( 'Sent %s', 'doctor-ak-portal' ), Dashboard_Format::datetime( $dak_change['submitted_at'] ) ) ); ?></span>
						</div>
						<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Pending review', 'doctor-ak-portal' ); ?></span>
					</header>

					<details class="dak-change-details">
						<summary><?php esc_html_e( 'What will change', 'doctor-ak-portal' ); ?></summary>
						<?php require __DIR__ . '/change-request-diff.php'; ?>
					</details>

					<div class="dak-change-card-actions">
						<form method="post" action="<?php echo esc_url( $change_action_url ); ?>" onsubmit="return window.confirm( this.getAttribute( 'data-confirm' ) );" data-confirm="<?php esc_attr_e( 'Withdraw this change? Nothing will be changed on the website.', 'doctor-ak-portal' ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( Admin_Doctor_Changes::WITHDRAW_ACTION ); ?>">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $change_nonce ); ?>">
							<input type="hidden" name="return" value="<?php echo esc_url( $change_return_url ); ?>">
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $dak_change['id'] ); ?>">
							<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Withdraw', 'doctor-ak-portal' ); ?></button>
						</form>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! empty( $change_recent ) ) : ?>
	<details class="dak-change-recent">
		<summary><?php echo esc_html( sprintf( /* translators: %d: number of changes. */ _n( 'Recently reviewed (%d)', 'Recently reviewed (%d)', count( $change_recent ), 'doctor-ak-portal' ), count( $change_recent ) ) ); ?></summary>
		<ul class="dak-change-recent-list">
			<?php foreach ( $change_recent as $dak_change ) : ?>
				<?php $dak_approved = Doctor_Change_Requests::STATUS_APPROVED === $dak_change['status']; ?>
				<li>
					<span class="dak-status-pill <?php echo $dak_approved ? 'dak-status-pill-is-active' : 'dak-status-pill-is-cancelled'; ?>"><?php echo esc_html( $dak_approved ? __( 'Approved', 'doctor-ak-portal' ) : __( 'Rejected', 'doctor-ak-portal' ) ); ?></span>
					<span><?php echo esc_html( $dak_change['title'] . ': ' . $dak_change['summary'] ); ?></span>
					<span class="dak-change-meta"><?php echo esc_html( Dashboard_Format::datetime( $dak_change['reviewed_at'] ) ); ?></span>
					<?php if ( ! $dak_approved && '' !== $dak_change['admin_note'] ) : ?>
						<span class="dak-change-note"><?php echo esc_html( sprintf( /* translators: %s: reason. */ __( 'Reason: %s', 'doctor-ak-portal' ), $dak_change['admin_note'] ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</details>
<?php endif; ?>

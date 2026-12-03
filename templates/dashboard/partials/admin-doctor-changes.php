<?php
/**
 * Template: Admin dashboard "Profile Changes" section — clinic, session,
 * service and video-price changes doctors submitted, to approve or reject.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $rows        Requests, see Admin_Doctor_Changes::section_html().
 * @var array  $counts      Status => count.
 * @var array  $statuses    Status => label.
 * @var array  $doctors     Doctor ID => name.
 * @var array  $filters     'status' ('' = all) and 'doctor_id'.
 * @var array  $filter_args Query args that reproduce the current filters.
 * @var string $notice      'approved', 'rejected', 'error' or ''.
 * @var string $error       Error message for the 'error' notice.
 * @var string $section_url Section URL.
 * @var string $return_url  Where the review forms send the admin back to.
 * @var string $action_url  admin-post.php URL.
 * @var string $nonce       Review nonce.
 */

use DoctorAKPortal\Frontend\Admin_Doctor_Changes;
use DoctorAKPortal\Includes\Dashboard_Format;
use DoctorAKPortal\Includes\Doctor_Change_Requests;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_notices = array(
	'approved' => array( 'success', __( 'Change approved. It is now live on the website.', 'doctor-ak-portal' ) ),
	'rejected' => array( 'success', __( 'Change rejected. The doctor has been told, and nothing on the website changed.', 'doctor-ak-portal' ) ),
	'error'    => array( 'error', '' !== $error ? $error : __( 'That didn’t work. Please try again.', 'doctor-ak-portal' ) ),
);

$dak_pill = array(
	Doctor_Change_Requests::STATUS_PENDING   => 'dak-status-pill-is-pending',
	Doctor_Change_Requests::STATUS_APPROVED  => 'dak-status-pill-is-active',
	Doctor_Change_Requests::STATUS_REJECTED  => 'dak-status-pill-is-cancelled',
	Doctor_Change_Requests::STATUS_WITHDRAWN => 'dak-status-pill-is-neutral',
);

$dak_tab_url = function ( $status ) use ( $section_url, $filters ) {
	$args = $filters['doctor_id'] ? array( 'doctor_id' => $filters['doctor_id'] ) : array();

	if ( Doctor_Change_Requests::STATUS_PENDING !== $status ) {
		$args['status'] = '' === $status ? 'all' : $status;
	}

	return add_query_arg( $args, $section_url );
};

$dak_tabs = array( Doctor_Change_Requests::STATUS_PENDING => $statuses[ Doctor_Change_Requests::STATUS_PENDING ] )
	+ array_diff_key( $statuses, array( Doctor_Change_Requests::STATUS_PENDING => true ) )
	+ array( '' => __( 'All', 'doctor-ak-portal' ) );
?>
<div class="dak-list-page dak-admin-reviews dak-doctor-changes">
	<div class="dak-page-head">
		<div>
			<h1><?php esc_html_e( 'Profile Changes', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'Clinics, weekly sessions, services and video pricing that doctors have added, edited or removed. Nothing changes on the website until you approve it.', 'doctor-ak-portal' ); ?></p>
		</div>
	</div>

	<?php if ( isset( $dak_notices[ $notice ] ) ) : ?>
		<div class="dak-alert dak-alert-<?php echo esc_attr( $dak_notices[ $notice ][0] ); ?>" role="status"><?php echo esc_html( $dak_notices[ $notice ][1] ); ?></div>
	<?php endif; ?>

	<nav class="dak-tabs dak-admin-reviews-tabs" aria-label="<?php esc_attr_e( 'Change status', 'doctor-ak-portal' ); ?>">
		<?php foreach ( $dak_tabs as $dak_slug => $dak_label ) : ?>
			<?php
			$dak_slug   = (string) $dak_slug;
			$dak_active = $dak_slug === $filters['status'];
			$dak_count  = '' === $dak_slug ? array_sum( $counts ) : $counts[ $dak_slug ];
			?>
			<a class="dak-tab<?php echo $dak_active ? ' is-active' : ''; ?><?php echo Doctor_Change_Requests::STATUS_PENDING === $dak_slug && $dak_count > 0 ? ' has-pending' : ''; ?>" href="<?php echo esc_url( $dak_tab_url( $dak_slug ) ); ?>"<?php echo $dak_active ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $dak_label ); ?><span class="dak-admin-reviews-tab-count"><?php echo esc_html( number_format_i18n( $dak_count ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="dak-list-toolbar">
		<form method="get" action="<?php echo esc_url( $section_url ); ?>" class="dak-list-filters" aria-label="<?php esc_attr_e( 'Filter changes', 'doctor-ak-portal' ); ?>">
			<input type="hidden" name="section" value="<?php echo esc_attr( Admin_Doctor_Changes::SECTION ); ?>">
			<?php if ( Doctor_Change_Requests::STATUS_PENDING !== $filters['status'] ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( '' === $filters['status'] ? 'all' : $filters['status'] ); ?>">
			<?php endif; ?>
			<div class="dak-field">
				<label for="dak-doctor-changes-doctor"><?php esc_html_e( 'Doctor', 'doctor-ak-portal' ); ?></label>
				<select id="dak-doctor-changes-doctor" name="doctor_id" class="dak-select-searchable" data-placeholder="<?php esc_attr_e( 'Search doctors…', 'doctor-ak-portal' ); ?>">
					<option value="0"><?php esc_html_e( 'All doctors', 'doctor-ak-portal' ); ?></option>
					<?php foreach ( $doctors as $dak_doc_id => $dak_doc_name ) : ?>
						<option value="<?php echo esc_attr( $dak_doc_id ); ?>" <?php selected( $filters['doctor_id'], $dak_doc_id ); ?>><?php echo esc_html( $dak_doc_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="dak-list-filter-actions">
				<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Apply', 'doctor-ak-portal' ); ?></button>
				<?php if ( $filters['doctor_id'] ) : ?>
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( remove_query_arg( 'doctor_id', $dak_tab_url( $filters['status'] ) ) ); ?>"><?php esc_html_e( 'Clear', 'doctor-ak-portal' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
	</div>

	<section class="dak-results" aria-labelledby="dak-doctor-changes-title">
		<div class="dak-results-tools">
			<h2 class="dak-results-title" id="dak-doctor-changes-title"><?php echo esc_html( '' === $filters['status'] ? __( 'All changes', 'doctor-ak-portal' ) : $statuses[ $filters['status'] ] ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?></span></h2>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<p class="dak-empty-state">
				<?php
				echo esc_html(
					Doctor_Change_Requests::STATUS_PENDING === $filters['status']
						? __( 'Nothing waiting for approval.', 'doctor-ak-portal' )
						: __( 'No changes match these filters.', 'doctor-ak-portal' )
				);
				?>
			</p>
		<?php else : ?>
			<div class="dak-change-list">
				<?php foreach ( $rows as $dak_change ) : ?>
					<article class="dak-change-card is-<?php echo esc_attr( $dak_change['status'] ); ?>" id="dak-doctor-change-<?php echo esc_attr( $dak_change['id'] ); ?>">
						<header class="dak-change-card-head">
							<div class="dak-change-card-title">
								<span class="dak-change-kind"><?php echo esc_html( $dak_change['title'] ); ?></span>
								<strong><?php echo esc_html( $dak_change['summary'] ); ?></strong>
								<span class="dak-change-meta">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: doctor name, 2: date/time. */
											__( 'Dr. %1$s · sent %2$s', 'doctor-ak-portal' ),
											'' !== $dak_change['doctor_name'] ? $dak_change['doctor_name'] : __( '(deleted account)', 'doctor-ak-portal' ),
											Dashboard_Format::datetime( $dak_change['submitted_at'] )
										)
									);
									?>
								</span>
							</div>
							<span class="dak-status-pill <?php echo esc_attr( isset( $dak_pill[ $dak_change['status'] ] ) ? $dak_pill[ $dak_change['status'] ] : 'dak-status-pill-is-neutral' ); ?>"><?php echo esc_html( isset( $statuses[ $dak_change['status'] ] ) ? $statuses[ $dak_change['status'] ] : $dak_change['status'] ); ?></span>
						</header>

						<?php require __DIR__ . '/change-request-diff.php'; ?>

						<?php if ( Doctor_Change_Requests::STATUS_PENDING === $dak_change['status'] ) : ?>
							<div class="dak-change-card-actions">
								<form method="post" action="<?php echo esc_url( $action_url ); ?>">
									<input type="hidden" name="action" value="<?php echo esc_attr( Admin_Doctor_Changes::REVIEW_ACTION ); ?>">
									<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
									<input type="hidden" name="return" value="<?php echo esc_url( $return_url ); ?>">
									<input type="hidden" name="request_id" value="<?php echo esc_attr( $dak_change['id'] ); ?>">
									<input type="hidden" name="decision" value="approve">
									<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Approve', 'doctor-ak-portal' ); ?></button>
								</form>
								<details class="dak-change-reject">
									<summary class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Reject…', 'doctor-ak-portal' ); ?></summary>
									<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="dak-change-reject-form">
										<input type="hidden" name="action" value="<?php echo esc_attr( Admin_Doctor_Changes::REVIEW_ACTION ); ?>">
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
										<input type="hidden" name="return" value="<?php echo esc_url( $return_url ); ?>">
										<input type="hidden" name="request_id" value="<?php echo esc_attr( $dak_change['id'] ); ?>">
										<input type="hidden" name="decision" value="reject">
										<label for="dak-change-note-<?php echo esc_attr( $dak_change['id'] ); ?>"><?php esc_html_e( 'Reason (sent to the doctor)', 'doctor-ak-portal' ); ?></label>
										<textarea id="dak-change-note-<?php echo esc_attr( $dak_change['id'] ); ?>" name="admin_note" rows="2" maxlength="500"></textarea>
										<button type="submit" class="dak-button dak-button-danger dak-button-sm"><?php esc_html_e( 'Reject change', 'doctor-ak-portal' ); ?></button>
									</form>
								</details>
							</div>
						<?php elseif ( in_array( $dak_change['status'], array( Doctor_Change_Requests::STATUS_APPROVED, Doctor_Change_Requests::STATUS_REJECTED ), true ) ) : ?>
							<p class="dak-change-outcome">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: Approved/Rejected, 2: reviewer name, 3: date/time. */
										__( '%1$s by %2$s on %3$s', 'doctor-ak-portal' ),
										$statuses[ $dak_change['status'] ],
										'' !== $dak_change['reviewer_name'] ? $dak_change['reviewer_name'] : __( 'an administrator', 'doctor-ak-portal' ),
										Dashboard_Format::datetime( $dak_change['reviewed_at'] )
									)
								);
								?>
								<?php if ( '' !== $dak_change['admin_note'] ) : ?>
									<br><span class="dak-change-note"><?php echo esc_html( sprintf( /* translators: %s: reason. */ __( 'Reason: %s', 'doctor-ak-portal' ), $dak_change['admin_note'] ) ); ?></span>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>
</div>

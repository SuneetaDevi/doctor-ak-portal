<?php
/**
 * Template: Dashboard → Labs (Admin_Lab_Directory). Labs' changes waiting
 * for approval (administrators), then every partner lab — contact
 * details, centres, hours, home collection, activity, rating — with links
 * to edit it, see its bookings and (administrators) manage its lab-portal
 * logins.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $labs        Rows: { lab, centres, visit_hours, home_hours, tests, to_collect, bookings, rating, staff_count, staff, pending, edit_url, bookings_url, page_url }.
 * @var array  $requests    Pending changes: { id, lab_name, sender, date, summary }.
 * @var bool   $manage      Administrator (logins and approvals).
 * @var int    $open        Lab whose logins panel is open.
 * @var string $search      Search text.
 * @var string $notice      Notice slug.
 * @var string $error       Error message.
 * @var string $section_url This section.
 * @var string $post_url    admin-post.php.
 * @var string $nonce       Nonce.
 * @var array  $actions     { staff, review }.
 * @var string $portal_url  The lab portal page.
 * @var string $add_lab_url Add a lab.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_notices = array(
	'staff_added'     => __( 'Lab login added. They’ve been emailed a link to set their password.', 'doctor-ak-portal' ),
	'staff_disabled'  => __( 'Login disabled — they’ve been logged out.', 'doctor-ak-portal' ),
	'staff_enabled'   => __( 'Login enabled again.', 'doctor-ak-portal' ),
	'staff_removed'   => __( 'Login removed.', 'doctor-ak-portal' ),
	'change_approved' => __( 'Changes approved — they’re live on the website.', 'doctor-ak-portal' ),
	'change_rejected' => __( 'Changes rejected. The lab has been told.', 'doctor-ak-portal' ),
);
$dak_hidden  = '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">';
$dak_money   = function ( $amount ) {
	return \DoctorAKPortal\Includes\Lab_Catalog::money( $amount );
};
?>
<div class="dak-list-page dak-admin-labs dak-lab-directory">
	<div class="dak-page-head">
		<div>
			<h1><?php esc_html_e( 'Labs', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'Every partner lab with its contact details, hours and bookings — and the logins labs use for their own portal.', 'doctor-ak-portal' ); ?></p>
		</div>
		<?php if ( $manage && '' !== $add_lab_url ) : ?>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( $add_lab_url ); ?>"><?php esc_html_e( '+ Add lab', 'doctor-ak-portal' ); ?></a>
		<?php endif; ?>
	</div>

	<?php if ( '' !== $error ) : ?>
		<div class="dak-alert dak-alert-error" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php elseif ( isset( $dak_notices[ $notice ] ) ) : ?>
		<div class="dak-alert dak-alert-success" role="status"><?php echo esc_html( $dak_notices[ $notice ] ); ?></div>
	<?php endif; ?>

	<?php if ( $requests ) : ?>
		<section class="dak-form-card dak-form-card-padded dak-lab-dir-requests" aria-labelledby="dak-lab-dir-requests-title">
			<h2 id="dak-lab-dir-requests-title"><?php echo esc_html( sprintf( /* translators: %d: number of requests. */ _n( '%d lab change waiting for approval', '%d lab changes waiting for approval', count( $requests ), 'doctor-ak-portal' ), count( $requests ) ) ); ?></h2>
			<?php foreach ( $requests as $dak_request ) : ?>
				<article class="dak-lab-dir-request">
					<header>
						<strong><?php echo esc_html( $dak_request['lab_name'] ); ?></strong>
						<span class="dak-lab-admin-sub"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_request['sender'], $dak_request['date'] ) ) ) ); ?></span>
					</header>
					<ul>
						<?php foreach ( $dak_request['summary'] as $dak_line ) : ?>
							<li><?php echo esc_html( $dak_line ); ?></li>
						<?php endforeach; ?>
						<?php if ( ! $dak_request['summary'] ) : ?>
							<li><?php esc_html_e( 'No differences from the lab’s current details any more.', 'doctor-ak-portal' ); ?></li>
						<?php endif; ?>
					</ul>
					<div class="dak-lab-dir-request-actions">
						<form method="post" action="<?php echo esc_url( $post_url ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['review'] ); ?>">
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $dak_request['id'] ); ?>">
							<input type="hidden" name="do" value="approve">
							<?php echo $dak_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
							<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Approve', 'doctor-ak-portal' ); ?></button>
						</form>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-dir-reject">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['review'] ); ?>">
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $dak_request['id'] ); ?>">
							<input type="hidden" name="do" value="reject">
							<?php echo $dak_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
							<label class="dak-visually-hidden" for="dak-lab-dir-note-<?php echo esc_attr( $dak_request['id'] ); ?>"><?php esc_html_e( 'Reason (shown to the lab)', 'doctor-ak-portal' ); ?></label>
							<input type="text" id="dak-lab-dir-note-<?php echo esc_attr( $dak_request['id'] ); ?>" name="note" maxlength="500" placeholder="<?php esc_attr_e( 'Reason (shown to the lab)', 'doctor-ak-portal' ); ?>">
							<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Reject', 'doctor-ak-portal' ); ?></button>
						</form>
					</div>
				</article>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<form class="dak-lab-search" method="get" action="<?php echo esc_url( $section_url ); ?>">
		<?php foreach ( wp_parse_args( (string) wp_parse_url( $section_url, PHP_URL_QUERY ) ) as $dak_key => $dak_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $dak_key ); ?>" value="<?php echo esc_attr( $dak_value ); ?>">
		<?php endforeach; ?>
		<input type="search" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search labs by name, city, area or phone…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search labs', 'doctor-ak-portal' ); ?>">
		<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Search', 'doctor-ak-portal' ); ?></button>
	</form>

	<?php if ( empty( $labs ) ) : ?>
		<p class="dak-empty-state"><?php echo esc_html( '' !== $search ? __( 'No labs match your search.', 'doctor-ak-portal' ) : __( 'No partner labs yet.', 'doctor-ak-portal' ) ); ?></p>
	<?php endif; ?>

	<div class="dak-lab-dir-grid">
		<?php foreach ( $labs as $dak_row ) : ?>
			<?php $dak_lab = $dak_row['lab']; ?>
			<article class="dak-form-card dak-lab-dir-card<?php echo $dak_lab['active'] ? '' : ' is-off'; ?>" id="dak-lab-<?php echo esc_attr( $dak_lab['id'] ); ?>">
				<header class="dak-lab-dir-head">
					<span class="dak-lab-dir-logo">
						<?php if ( '' !== $dak_lab['logo_url'] ) : ?>
							<img src="<?php echo esc_url( $dak_lab['logo_url'] ); ?>" alt="" width="44" height="44">
						<?php else : ?>
							<?php echo esc_html( \DoctorAKPortal\Frontend\Lab_Browse::initials( $dak_lab['name'] ) ); ?>
						<?php endif; ?>
					</span>
					<div>
						<h2><?php echo esc_html( $dak_lab['name'] ); ?></h2>
						<span class="dak-lab-admin-sub"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_lab['city'], implode( ', ', $dak_lab['areas'] ) ) ) ) ); ?></span>
					</div>
					<span class="dak-lab-dir-pills">
						<span class="dak-status-pill <?php echo $dak_lab['active'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( $dak_lab['active'] ? __( 'Active', 'doctor-ak-portal' ) : __( 'Off', 'doctor-ak-portal' ) ); ?></span>
						<?php if ( $dak_row['pending'] ) : ?>
							<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Changes waiting', 'doctor-ak-portal' ); ?></span>
						<?php endif; ?>
					</span>
				</header>

				<dl class="dak-lab-dir-facts">
					<div>
						<dt><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></dt>
						<dd><?php if ( '' !== $dak_lab['phone'] ) : ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_lab['phone'] ) ); ?>"><?php echo esc_html( $dak_lab['phone'] ); ?></a><?php else : ?>—<?php endif; ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Address', 'doctor-ak-portal' ); ?></dt>
						<dd>
							<?php echo esc_html( '' !== $dak_lab['address'] ? $dak_lab['address'] : '—' ); ?>
							<?php if ( null !== $dak_lab['latitude'] ) : ?>
								<a href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $dak_lab['latitude'] . ',' . $dak_lab['longitude'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map', 'doctor-ak-portal' ); ?></a>
							<?php else : ?>
								<span class="dak-lab-admin-warn"><?php esc_html_e( 'No map point', 'doctor-ak-portal' ); ?></span>
							<?php endif; ?>
						</dd>
					</div>
					<?php if ( $dak_row['centres'] ) : ?>
						<div>
							<dt><?php esc_html_e( 'Centres', 'doctor-ak-portal' ); ?></dt>
							<dd>
								<?php foreach ( $dak_row['centres'] as $dak_centre ) : ?>
									<span class="dak-lab-dir-line"><?php echo esc_html( implode( ' — ', array_filter( array( $dak_centre['name'], implode( ', ', array_filter( array( $dak_centre['address'], $dak_centre['area'] ) ) ), $dak_centre['phone'] ) ) ) ); ?></span>
								<?php endforeach; ?>
							</dd>
						</div>
					<?php endif; ?>
					<div>
						<dt><?php esc_html_e( 'Walk-in', 'doctor-ak-portal' ); ?></dt>
						<dd><?php echo esc_html( $dak_row['visit_hours'] ? implode( '; ', $dak_row['visit_hours'] ) : __( 'No hours set', 'doctor-ak-portal' ) ); ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></dt>
						<dd>
							<?php if ( $dak_lab['home_collection'] ) : ?>
								<?php echo esc_html( ( $dak_lab['home_collection_fee'] > 0 ? '+' . $dak_money( $dak_lab['home_collection_fee'] ) : __( 'Free', 'doctor-ak-portal' ) ) . ( $dak_row['home_hours'] ? ' · ' . implode( '; ', $dak_row['home_hours'] ) : '' ) ); ?>
							<?php else : ?>
								<?php esc_html_e( 'No', 'doctor-ak-portal' ); ?>
							<?php endif; ?>
						</dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Activity', 'doctor-ak-portal' ); ?></dt>
						<dd>
							<?php
							echo esc_html(
								implode(
									' · ',
									array_filter(
										array(
											/* translators: %d: number of tests. */
											sprintf( _n( '%d test priced', '%d tests priced', $dak_row['tests'], 'doctor-ak-portal' ), $dak_row['tests'] ),
											/* translators: %d: number of bookings. */
											sprintf( _n( '%d booking', '%d bookings', $dak_row['bookings'], 'doctor-ak-portal' ), $dak_row['bookings'] ),
											/* translators: %d: number of bookings. */
											$dak_row['to_collect'] > 0 ? sprintf( __( '%d to collect', 'doctor-ak-portal' ), $dak_row['to_collect'] ) : '',
											/* translators: 1: rating, 2: number of reviews. */
											$dak_row['rating'] ? sprintf( __( '%1$s ★ (%2$d)', 'doctor-ak-portal' ), number_format_i18n( $dak_row['rating']['average'], 1 ), $dak_row['rating']['count'] ) : '',
											/* translators: 1: platform share %. */
											$manage && $dak_lab['share_percent'] > 0 ? sprintf( __( 'Platform share %s%%', 'doctor-ak-portal' ), rtrim( rtrim( number_format( $dak_lab['share_percent'], 2, '.', '' ), '0' ), '.' ) ) : '',
										)
									)
								)
							);
							?>
						</dd>
					</div>
				</dl>

				<div class="dak-lab-dir-actions">
					<?php if ( '' !== $dak_row['edit_url'] && \DoctorAKPortal\Frontend\Admin_Labs::can_manage() ) : ?>
						<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $dak_row['edit_url'] ); ?>"><?php esc_html_e( 'Edit lab & prices', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $dak_row['bookings_url'] ) : ?>
						<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $dak_row['bookings_url'] ); ?>"><?php esc_html_e( 'Bookings', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( $dak_lab['active'] && '' !== $dak_row['page_url'] ) : ?>
						<a class="dak-text-action" href="<?php echo esc_url( $dak_row['page_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Public page', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( $manage ) : ?>
						<a class="dak-text-action" href="<?php echo esc_url( $open === $dak_lab['id'] ? $section_url . '#dak-lab-' . $dak_lab['id'] : add_query_arg( 'lab', $dak_lab['id'], $section_url ) . '#dak-lab-' . $dak_lab['id'] ); ?>">
							<?php echo esc_html( sprintf( /* translators: %d: number of logins. */ _n( 'Lab portal logins (%d)', 'Lab portal logins (%d)', $dak_row['staff_count'], 'doctor-ak-portal' ), $dak_row['staff_count'] ) ); ?>
						</a>
					<?php endif; ?>
				</div>

				<?php if ( $manage && $open === $dak_lab['id'] ) : ?>
					<section class="dak-lab-dir-staff" aria-labelledby="dak-lab-staff-<?php echo esc_attr( $dak_lab['id'] ); ?>">
						<h3 id="dak-lab-staff-<?php echo esc_attr( $dak_lab['id'] ); ?>"><?php esc_html_e( 'Lab portal logins', 'doctor-ak-portal' ); ?></h3>
						<p class="dak-field-hint">
							<?php esc_html_e( 'Staff of this lab log in to their own portal: their bookings, results uploads, reviews, payouts, and changes to their details and prices (which you approve here).', 'doctor-ak-portal' ); ?>
							<?php if ( '' !== $portal_url ) : ?>
								<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Portal address', 'doctor-ak-portal' ); ?></a>
							<?php endif; ?>
						</p>

						<?php if ( $dak_row['staff'] ) : ?>
							<ul class="dak-lab-dir-staff-list">
								<?php foreach ( $dak_row['staff'] as $dak_staff ) : ?>
									<li>
										<span>
											<strong><?php echo esc_html( $dak_staff['name'] ); ?></strong>
											<span class="dak-lab-admin-sub"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_staff['email'], $dak_staff['phone'] ) ) ) ); ?></span>
										</span>
										<?php if ( $dak_staff['disabled'] ) : ?>
											<span class="dak-status-pill dak-status-pill-is-neutral"><?php esc_html_e( 'Disabled', 'doctor-ak-portal' ); ?></span>
										<?php endif; ?>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>">
											<input type="hidden" name="action" value="<?php echo esc_attr( $actions['staff'] ); ?>">
											<input type="hidden" name="lab_id" value="<?php echo esc_attr( $dak_lab['id'] ); ?>">
											<input type="hidden" name="user_id" value="<?php echo esc_attr( $dak_staff['id'] ); ?>">
											<input type="hidden" name="do" value="<?php echo esc_attr( $dak_staff['disabled'] ? 'enable' : 'disable' ); ?>">
											<?php echo $dak_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
											<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php echo esc_html( $dak_staff['disabled'] ? __( 'Enable', 'doctor-ak-portal' ) : __( 'Disable', 'doctor-ak-portal' ) ); ?></button>
										</form>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Remove this lab login? They will no longer be able to log in.', 'doctor-ak-portal' ) ); ?>');">
											<input type="hidden" name="action" value="<?php echo esc_attr( $actions['staff'] ); ?>">
											<input type="hidden" name="lab_id" value="<?php echo esc_attr( $dak_lab['id'] ); ?>">
											<input type="hidden" name="user_id" value="<?php echo esc_attr( $dak_staff['id'] ); ?>">
											<input type="hidden" name="do" value="remove">
											<?php echo $dak_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
											<button type="submit" class="dak-text-action dak-lab-cancel"><?php esc_html_e( 'Remove', 'doctor-ak-portal' ); ?></button>
										</form>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php else : ?>
							<p class="dak-empty-state"><?php esc_html_e( 'No logins for this lab yet.', 'doctor-ak-portal' ); ?></p>
						<?php endif; ?>

						<form class="dak-lab-dir-add" method="post" action="<?php echo esc_url( $post_url ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['staff'] ); ?>">
							<input type="hidden" name="lab_id" value="<?php echo esc_attr( $dak_lab['id'] ); ?>">
							<input type="hidden" name="do" value="add">
							<?php echo $dak_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
							<div class="dak-field-row">
								<div class="dak-field">
									<label for="dak-ls-first-<?php echo esc_attr( $dak_lab['id'] ); ?>"><?php esc_html_e( 'First name', 'doctor-ak-portal' ); ?></label>
									<input type="text" id="dak-ls-first-<?php echo esc_attr( $dak_lab['id'] ); ?>" name="first_name" required>
								</div>
								<div class="dak-field">
									<label for="dak-ls-last-<?php echo esc_attr( $dak_lab['id'] ); ?>"><?php esc_html_e( 'Last name', 'doctor-ak-portal' ); ?></label>
									<input type="text" id="dak-ls-last-<?php echo esc_attr( $dak_lab['id'] ); ?>" name="last_name">
								</div>
							</div>
							<div class="dak-field-row">
								<div class="dak-field">
									<label for="dak-ls-email-<?php echo esc_attr( $dak_lab['id'] ); ?>"><?php esc_html_e( 'Email (the login link goes here)', 'doctor-ak-portal' ); ?></label>
									<input type="email" id="dak-ls-email-<?php echo esc_attr( $dak_lab['id'] ); ?>" name="email" required>
								</div>
								<div class="dak-field">
									<label for="dak-ls-phone-<?php echo esc_attr( $dak_lab['id'] ); ?>"><?php esc_html_e( 'Phone (optional)', 'doctor-ak-portal' ); ?></label>
									<input type="tel" id="dak-ls-phone-<?php echo esc_attr( $dak_lab['id'] ); ?>" name="phone">
								</div>
							</div>
							<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Add lab login', 'doctor-ak-portal' ); ?></button>
						</form>
					</section>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
</div>

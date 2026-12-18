<?php
/**
 * Template: lab portal → Bookings (Lab_Portal). The lab's own bookings by
 * status, each with who, how to reach them, the tests, when and where,
 * and the actions the lab takes: sample collected, payment, results.
 * Same card styles as Dashboard → Lab Tests → Orders.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $lab      The lab.
 * @var string $status   booked | collected | ready | cancelled | all.
 * @var string $search   Patient search.
 * @var int    $page     Page.
 * @var int    $pages    Pages.
 * @var array  $counts   Counts by status.
 * @var array  $orders   Lab_Portal::order_view() rows.
 * @var string $url      The portal's Bookings URL.
 * @var string $post_url admin-post.php.
 * @var string $nonce    Nonce.
 * @var array  $actions  { order, upload, changes }.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_money  = function ( $amount ) {
	return \DoctorAKPortal\Includes\Lab_Catalog::money( $amount );
};
$dak_tabs   = array(
	'booked'    => __( 'To collect', 'doctor-ak-portal' ),
	'collected' => __( 'Awaiting results', 'doctor-ak-portal' ),
	'ready'     => __( 'Results ready', 'doctor-ak-portal' ),
	'cancelled' => __( 'Cancelled', 'doctor-ak-portal' ),
	'all'       => __( 'All', 'doctor-ak-portal' ),
);
$dak_pill   = array(
	'booked'    => 'dak-status-pill-is-confirmed',
	'collected' => 'dak-status-pill-is-checked-in',
	'ready'     => 'dak-status-pill-is-active',
	'cancelled' => 'dak-status-pill-is-neutral',
);
$dak_hidden = function ( $order_id ) use ( $nonce, $status, $search ) {
	return '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">'
		. '<input type="hidden" name="order_id" value="' . esc_attr( $order_id ) . '">'
		. '<input type="hidden" name="return_status" value="' . esc_attr( $status ) . '">'
		. '<input type="hidden" name="return_search" value="' . esc_attr( $search ) . '">';
};
$dak_total_all = 0;

foreach ( array( 'booked', 'collected', 'ready', 'cancelled' ) as $dak_s ) {
	$dak_total_all += isset( $counts[ $dak_s ] ) ? (int) $counts[ $dak_s ] : 0;
}
?>
<div class="dak-admin-labs dak-lab-portal-bookings">
	<nav class="dak-lab-status-tabs" aria-label="<?php esc_attr_e( 'Booking status', 'doctor-ak-portal' ); ?>">
		<?php foreach ( $dak_tabs as $dak_slug => $dak_label ) : ?>
			<?php $dak_count = 'all' === $dak_slug ? $dak_total_all : ( isset( $counts[ $dak_slug ] ) ? (int) $counts[ $dak_slug ] : 0 ); ?>
			<a class="dak-lab-status-tab<?php echo $dak_slug === $status ? ' is-active' : ''; ?><?php echo 'booked' === $dak_slug && $dak_count > 0 ? ' has-work' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $dak_slug, $url ) ); ?>"<?php echo $dak_slug === $status ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $dak_label ); ?>
				<span><?php echo esc_html( number_format_i18n( $dak_count ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<form class="dak-lab-search" method="get" action="<?php echo esc_url( $url ); ?>">
		<?php foreach ( wp_parse_args( (string) wp_parse_url( $url, PHP_URL_QUERY ) ) as $dak_key => $dak_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $dak_key ); ?>" value="<?php echo esc_attr( $dak_value ); ?>">
		<?php endforeach; ?>
		<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<input type="search" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search patient name or phone…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search patient name or phone', 'doctor-ak-portal' ); ?>">
		<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Search', 'doctor-ak-portal' ); ?></button>
	</form>

	<?php if ( empty( $orders ) ) : ?>
		<p class="dak-empty-state"><?php echo esc_html( 'booked' === $status && '' === $search ? __( 'No samples waiting to be collected.', 'doctor-ak-portal' ) : __( 'No bookings here.', 'doctor-ak-portal' ) ); ?></p>
	<?php endif; ?>

	<div class="dak-lab-admin-orders">
		<?php foreach ( $orders as $order ) : ?>
			<article class="dak-lab-admin-order is-<?php echo esc_attr( $order['status'] ); ?>">
				<div class="dak-lab-admin-col dak-lab-admin-who">
					<strong><?php echo esc_html( $order['patient_name'] ); ?></strong>
					<?php if ( '' !== $order['phone'] ) : ?>
						<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $order['phone'] ) ); ?>"><?php echo esc_html( $order['phone'] ); ?></a>
					<?php endif; ?>
					<span class="dak-lab-admin-sub"><?php echo esc_html( $order['ref'] ); ?></span>
				</div>

				<div class="dak-lab-admin-col dak-lab-admin-tests">
					<?php if ( '' !== $order['package_name'] ) : ?>
						<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: 1: package name, 2: price. */ __( 'Package: %1$s (%2$s)', 'doctor-ak-portal' ), $order['package_name'], $dak_money( $order['package_price'] ) ) ); ?></span>
					<?php endif; ?>
					<ul>
						<?php foreach ( $order['items'] as $dak_item ) : ?>
							<li><?php echo esc_html( $dak_item['name'] ); ?><?php if ( $dak_item['price'] > 0 ) : ?> <span><?php echo esc_html( $dak_money( $dak_item['price'] ) ); ?></span><?php endif; ?></li>
						<?php endforeach; ?>
					</ul>
				</div>

				<div class="dak-lab-admin-col dak-lab-admin-when">
					<strong><?php echo esc_html( $order['when'] ); ?></strong>
					<span class="dak-lab-admin-where<?php echo 'home' === $order['collection'] ? ' is-home' : ''; ?>">
						<?php echo esc_html( 'home' === $order['collection'] ? __( 'Home collection', 'doctor-ak-portal' ) . ( '' !== $order['address'] ? ': ' . $order['address'] : '' ) : __( 'Lab visit', 'doctor-ak-portal' ) ); ?>
					</span>
					<?php if ( '' !== $order['notes'] ) : ?>
						<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: the patient's note. */ __( 'Patient’s note: %s', 'doctor-ak-portal' ), $order['notes'] ) ); ?></span>
					<?php endif; ?>
				</div>

				<div class="dak-lab-admin-col dak-lab-admin-money">
					<?php if ( $order['total'] > 0 ) : ?>
						<strong><?php echo esc_html( $dak_money( $order['total'] ) ); ?></strong>
						<span class="dak-status-pill <?php echo $order['is_paid'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-pending'; ?>"><?php echo esc_html( $order['is_paid'] ? ( ! empty( $order['paid_online'] ) ? __( 'Paid online — nothing to collect', 'doctor-ak-portal' ) : __( 'Paid', 'doctor-ak-portal' ) ) : __( 'Collect payment', 'doctor-ak-portal' ) ); ?></span>
					<?php endif; ?>
					<span class="dak-status-pill <?php echo esc_attr( isset( $dak_pill[ $order['status'] ] ) ? $dak_pill[ $order['status'] ] : 'dak-status-pill-is-neutral' ); ?>"><?php echo esc_html( $order['status_label'] ); ?></span>
				</div>

				<div class="dak-lab-admin-col dak-lab-admin-actions">
					<?php if ( 'booked' === $order['status'] ) : ?>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
							<input type="hidden" name="do" value="collected">
							<?php echo $dak_hidden( $order['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
							<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Sample collected', 'doctor-ak-portal' ); ?></button>
						</form>
					<?php endif; ?>

					<?php if ( in_array( $order['status'], array( 'booked', 'collected', 'ready' ), true ) ) : ?>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>" enctype="multipart/form-data" class="dak-lab-upload">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['upload'] ); ?>">
							<?php echo $dak_hidden( $order['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
							<label class="dak-button dak-button-<?php echo 'collected' === $order['status'] ? 'primary' : 'secondary'; ?> dak-button-sm dak-lab-upload-button">
								<?php echo esc_html( 'ready' === $order['status'] ? __( 'Replace results', 'doctor-ak-portal' ) : __( 'Upload results', 'doctor-ak-portal' ) ); ?>
								<input type="file" name="results" accept="application/pdf,image/jpeg,image/png,image/webp" class="dak-visually-hidden" onchange="this.form.submit()">
							</label>
						</form>
					<?php endif; ?>

					<?php if ( '' !== $order['report_url'] ) : ?>
						<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $order['report_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View results', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>

					<?php if ( ! empty( $order['slip_url'] ) ) : ?>
						<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $order['slip_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print slip', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>

					<?php if ( $order['total'] > 0 && ! $order['is_paid'] && 'cancelled' !== $order['status'] ) : ?>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
							<input type="hidden" name="do" value="paid">
							<?php echo $dak_hidden( $order['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
							<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Mark paid', 'doctor-ak-portal' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>

	<?php if ( $pages > 1 ) : ?>
		<nav class="dak-lab-pagination" aria-label="<?php esc_attr_e( 'Pages', 'doctor-ak-portal' ); ?>">
			<?php for ( $dak_n = 1; $dak_n <= $pages; $dak_n++ ) : ?>
				<a class="<?php echo $dak_n === $page ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'status' => $status, 'search' => $search, 'lpage' => $dak_n > 1 ? $dak_n : '' ) ), $url ) ); ?>"<?php echo $dak_n === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $dak_n ); ?></a>
			<?php endfor; ?>
		</nav>
	<?php endif; ?>
</div>

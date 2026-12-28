<?php
/**
 * Template: Dashboard → Lab Tests (Admin_Labs::section_html()).
 *
 * Views: orders (default — booked tests to collect, results to upload),
 * labs (partner labs) and lab (add/edit a lab: location and map point,
 * platform share, walk-in and home-collection hours, centres, and its price
 * — and optional share — for each test), tests (the catalog doctors pick
 * from) and test (add/edit a test), packages, prices (CSV), and reviews
 * (patients' lab reviews, to hide or show).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string $view         'orders' | 'labs' | 'lab' | 'tests' | 'test' | 'packages' | 'package' | 'package_migrate' | 'prices' | 'reviews'.
 * @var string $notice       Success notice slug, or ''.
 * @var string $error        Error message, or ''.
 * @var string $detail       Extra text for the success notice, or ''.
 * @var string $nonce_action Nonce action for every form.
 * @var string $post_url     admin-post.php URL.
 * @var array  $urls         { orders, labs, tests, packages, prices, reviews } view URLs.
 * @var array  $actions      { order, upload, lab, lab_delete, test, package, categories, csv_export, csv_upload, csv_apply, demo, review } admin-post actions.
 * @var array  $counts       Lab_Orders::status_counts().
 * @var bool   $demo         Whether the demo data is installed.
 */

use DoctorAKPortal\Includes\Lab_Orders;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_notices = array(
	'collected'  => __( 'Marked as sample collected.', 'doctor-ak-portal' ),
	'paid'       => __( 'Payment recorded.', 'doctor-ak-portal' ),
	'refunded'   => __( 'Refund sent through the payment gateway.', 'doctor-ak-portal' ),
	'cash_refunded' => __( 'Cash refund recorded. Billing has taken the booking off the lab’s balance.', 'doctor-ak-portal' ),
	'settings_saved' => __( 'Booking settings saved.', 'doctor-ak-portal' ),
	'cancelled'  => __( 'Order cancelled.', 'doctor-ak-portal' ),
	'uploaded'   => __( 'Results uploaded. The patient and doctor have been notified.', 'doctor-ak-portal' ),
	'lab_saved'  => __( 'Lab saved.', 'doctor-ak-portal' ),
	'test_saved' => __( 'Test saved.', 'doctor-ak-portal' ),
	'package_saved'    => __( 'Package saved.', 'doctor-ak-portal' ),
	'package_duplicated'  => __( 'Package copied. This is the copy — it’s switched off until you’ve checked it and ticked Active.', 'doctor-ak-portal' ),
	'package_activated'   => __( 'Package switched on.', 'doctor-ak-portal' ),
	'package_deactivated' => __( 'Package switched off. Patients no longer see it; its labs and prices are kept.', 'doctor-ak-portal' ),
	'packages_migrated'   => __( 'Packages migrated.', 'doctor-ak-portal' ),
	'categories_saved' => __( 'Categories saved.', 'doctor-ak-portal' ),
	'csv_read'         => __( 'File read. Check which column is which, then continue to the preview.', 'doctor-ak-portal' ),
	'csv_preview'      => __( 'Check the changes below, choose what to do with new tests and categories, then import.', 'doctor-ak-portal' ),
	'csv_imported'     => __( 'Prices imported.', 'doctor-ak-portal' ),
	'demo_installed'   => __( 'Demo data installed.', 'doctor-ak-portal' ),
	'demo_removed'     => __( 'Demo data removed.', 'doctor-ak-portal' ),
	'lab_deleted'      => __( 'Lab deleted.', 'doctor-ak-portal' ),
	'review_updated'   => __( 'Review updated.', 'doctor-ak-portal' ),
	'lab_booked'       => __( 'Lab tests booked. The patient has been notified and can see them in their portal.', 'doctor-ak-portal' ),
	'lab_suggested'    => __( 'Tests sent to the patient to book. They’ve been notified.', 'doctor-ak-portal' ),
);
$detail = isset( $detail ) ? (string) $detail : '';

$dak_nonce = wp_create_nonce( $nonce_action );
$dak_money = function ( $amount ) {
	return 'PKR ' . number_format_i18n( (float) $amount );
};
// Shares can have paisa: show them rather than round.
$dak_exact = function ( $amount ) {
	return 'PKR ' . number_format_i18n( (float) $amount, floor( (float) $amount ) === (float) $amount ? 0 : 2 );
};
$dak_pill  = array(
	'suggested' => 'dak-status-pill-is-pending',
	'booked'    => 'dak-status-pill-is-confirmed',
	'collected' => 'dak-status-pill-is-checked-in',
	'ready'     => 'dak-status-pill-is-active',
	'cancelled' => 'dak-status-pill-is-neutral',
);
$dak_sections = array(
	'labs'     => 'labs',
	'lab'      => 'labs',
	'tests'    => 'tests',
	'test'     => 'tests',
	'packages' => 'packages',
	'package'  => 'packages',
	'package_migrate' => 'packages',
	'prices'   => 'prices',
	'reviews'  => 'reviews',
);
$dak_section  = isset( $dak_sections[ $view ] ) ? $dak_sections[ $view ] : 'orders';
$dak_hidden_nonce = '<input type="hidden" name="_wpnonce" value="' . esc_attr( $dak_nonce ) . '">';
?>
<div class="dak-list-page dak-admin-labs">
	<div class="dak-page-head">
		<div>
			<h1><?php esc_html_e( 'Lab Tests', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'Doctors suggest tests at a visit; patients book them with a partner lab. Collect samples, record payment and upload results here.', 'doctor-ak-portal' ); ?></p>
		</div>
		<?php if ( 'labs' === $view ) : ?>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'lab', $urls['labs'] ) ); ?>"><?php esc_html_e( '+ Add lab', 'doctor-ak-portal' ); ?></a>
		<?php elseif ( 'tests' === $view ) : ?>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'test', $urls['tests'] ) ); ?>"><?php esc_html_e( '+ Add test', 'doctor-ak-portal' ); ?></a>
		<?php elseif ( 'packages' === $view ) : ?>
			<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'package', $urls['packages'] ) ); ?>"><?php esc_html_e( '+ Add package', 'doctor-ak-portal' ); ?></a>
		<?php elseif ( 'orders' === $view && ! empty( $booking ) ) : ?>
			<button type="button" class="dak-button dak-button-primary" data-lab-book-open><?php esc_html_e( '+ Book lab test', 'doctor-ak-portal' ); ?></button>
		<?php endif; ?>
	</div>

	<nav class="dak-tabs dak-admin-labs-views" aria-label="<?php esc_attr_e( 'Lab Tests sections', 'doctor-ak-portal' ); ?>">
		<a class="dak-tab<?php echo 'orders' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['orders'] ); ?>"<?php echo 'orders' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Orders', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'labs' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['labs'] ); ?>"<?php echo 'labs' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Partner labs & prices', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'tests' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['tests'] ); ?>"<?php echo 'tests' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Test catalog', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'packages' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['packages'] ); ?>"<?php echo 'packages' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Packages', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'prices' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['prices'] ); ?>"<?php echo 'prices' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Prices (CSV)', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'reviews' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['reviews'] ); ?>"<?php echo 'reviews' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Reviews', 'doctor-ak-portal' ); ?></a>
	</nav>

	<?php if ( '' !== $error ) : ?>
		<div class="dak-alert dak-alert-error" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php elseif ( isset( $dak_notices[ $notice ] ) ) : ?>
		<div class="dak-alert dak-alert-success" role="status"><?php echo esc_html( trim( $dak_notices[ $notice ] . ' ' . $detail ) ); ?></div>
	<?php endif; ?>

	<?php if ( 'orders' === $view ) : ?>
		<?php
		// One lab's orders (Dashboard → Labs → Bookings): keep the filter on every link.
		$lab_filter    = isset( $lab_filter ) ? (string) $lab_filter : '';
		$lab_filter_id = isset( $lab_filter_id ) ? (int) $lab_filter_id : 0;
		$payment       = isset( $payment ) ? (string) $payment : '';
		$dak_all_labs  = $urls['orders'];

		if ( $lab_filter_id > 0 ) {
			$urls['orders'] = add_query_arg( 'lab', $lab_filter_id, $urls['orders'] );
		}

		$dak_no_pay_url = $urls['orders'];

		// The Paid / Unpaid filter sticks across the status tabs, search and pages.
		if ( '' !== $payment ) {
			$urls['orders'] = add_query_arg( 'payment', $payment, $urls['orders'] );
		}

		$dak_pay_pill = array(
			'paid'     => 'dak-status-pill-is-active',
			'unpaid'   => 'dak-status-pill-is-pending',
			'failed'   => 'dak-status-pill-is-cancelled',
			'refunded' => 'dak-status-pill-is-neutral',
		);
		?>
		<?php if ( '' !== $lab_filter ) : ?>
			<p class="dak-alert dak-alert-info">
				<?php echo esc_html( sprintf( /* translators: %s: lab name. */ __( 'Showing bookings for %s.', 'doctor-ak-portal' ), $lab_filter ) ); ?>
				<a href="<?php echo esc_url( $dak_all_labs ); ?>"><?php esc_html_e( 'Show all labs', 'doctor-ak-portal' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
		$dak_status_tabs = array(
			'booked'    => __( 'To collect', 'doctor-ak-portal' ),
			'collected' => __( 'Awaiting results', 'doctor-ak-portal' ),
			'ready'     => __( 'Results ready', 'doctor-ak-portal' ),
			'suggested' => __( 'Not booked yet', 'doctor-ak-portal' ),
			'cancelled' => __( 'Cancelled', 'doctor-ak-portal' ),
			'all'       => __( 'All', 'doctor-ak-portal' ),
		);
		?>
		<nav class="dak-lab-status-tabs" aria-label="<?php esc_attr_e( 'Order status', 'doctor-ak-portal' ); ?>">
			<?php foreach ( $dak_status_tabs as $dak_slug => $dak_label ) : ?>
				<?php $dak_count = 'all' === $dak_slug ? array_sum( $counts ) : $counts[ $dak_slug ]; ?>
				<a class="dak-lab-status-tab<?php echo $dak_slug === $status ? ' is-active' : ''; ?><?php echo 'booked' === $dak_slug && $dak_count > 0 ? ' has-work' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'status' => $dak_slug, 'search' => $search ) ), $urls['orders'] ) ); ?>"<?php echo $dak_slug === $status ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $dak_label ); ?>
					<span><?php echo esc_html( number_format_i18n( $dak_count ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<form class="dak-lab-search" method="get" action="<?php echo esc_url( $urls['orders'] ); ?>">
			<?php foreach ( wp_parse_args( wp_parse_url( $urls['orders'], PHP_URL_QUERY ) ) as $dak_key => $dak_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $dak_key ); ?>" value="<?php echo esc_attr( $dak_value ); ?>">
			<?php endforeach; ?>
			<?php // A new search looks through every status (the tabs then narrow it down). ?>
			<input type="hidden" name="status" value="all">
			<input type="search" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, phone, P-number or booking no.…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search lab orders by patient name, phone, P-number or booking number', 'doctor-ak-portal' ); ?>">
			<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Search', 'doctor-ak-portal' ); ?></button>
			<?php if ( '' !== $search ) : ?>
				<a class="dak-text-action" href="<?php echo esc_url( add_query_arg( 'status', $status, $urls['orders'] ) ); ?>"><?php esc_html_e( 'Clear', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</form>

		<nav class="dak-lab-pay-filter" aria-label="<?php esc_attr_e( 'Payment', 'doctor-ak-portal' ); ?>">
			<span><?php esc_html_e( 'Payment:', 'doctor-ak-portal' ); ?></span>
			<?php foreach ( array( '' => __( 'All', 'doctor-ak-portal' ), 'paid' => __( 'Paid', 'doctor-ak-portal' ), 'unpaid' => __( 'Unpaid', 'doctor-ak-portal' ) ) as $dak_pay_key => $dak_pay_label ) : ?>
				<a class="dak-lab-status-tab<?php echo $dak_pay_key === $payment ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'status' => $status, 'search' => $search, 'payment' => $dak_pay_key ) ), $dak_no_pay_url ) ); ?>"<?php echo $dak_pay_key === $payment ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $dak_pay_label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php if ( empty( $orders ) ) : ?>
			<p class="dak-empty-state">
				<?php
				if ( '' !== $search ) {
					/* translators: %s: what was searched for. */
					echo esc_html( sprintf( __( 'No lab orders match “%s”.', 'doctor-ak-portal' ), $search ) );
				} else {
					echo esc_html(
						'booked' === $status
							? __( 'No samples waiting to be collected.', 'doctor-ak-portal' )
							: __( 'No lab orders here.', 'doctor-ak-portal' )
					);
				}
				?>
			</p>
		<?php endif; ?>

		<div class="dak-lab-admin-orders">
			<?php foreach ( $orders as $order ) : ?>
				<?php
				$dak_hidden = function () use ( $order, $status, $search, $dak_nonce, $payment ) {
					return '<input type="hidden" name="_wpnonce" value="' . esc_attr( $dak_nonce ) . '">'
						. '<input type="hidden" name="order_id" value="' . esc_attr( $order['id'] ) . '">'
						. '<input type="hidden" name="return_status" value="' . esc_attr( $status ) . '">'
						. '<input type="hidden" name="return_search" value="' . esc_attr( $search ) . '">'
						. '<input type="hidden" name="return_payment" value="' . esc_attr( $payment ) . '">';
				};
				?>
				<article class="dak-lab-admin-order is-<?php echo esc_attr( $order['status'] ); ?>">
					<div class="dak-lab-admin-col dak-lab-admin-who">
						<strong><?php echo esc_html( $order['patient_name'] ); ?></strong>
						<?php $dak_order_phone = '' !== $order['phone'] ? $order['phone'] : $order['patient_phone']; ?>
						<?php if ( '' !== $dak_order_phone ) : ?>
							<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_order_phone ) ); ?>"><?php echo esc_html( $dak_order_phone ); ?></a>
						<?php endif; ?>
						<?php if ( ! empty( $order['patient_number'] ) ) : ?>
							<span class="dak-lab-admin-sub"><?php echo esc_html( $order['patient_number'] ); ?></span>
						<?php endif; ?>
						<span class="dak-lab-admin-sub">
							<?php
							echo esc_html(
								'' !== $order['booking_ref'] && ! empty( $order['booked_by_name'] )
									/* translators: 1: booking number, 2: staff member's name. */
									? sprintf( __( '%1$s · Booked by %2$s', 'doctor-ak-portal' ), $order['booking_ref'], $order['booked_by_name'] )
									: ( '' !== $order['booking_ref'] && '' !== $order['doctor_name']
									/* translators: 1: booking number, 2: doctor name. */
									? sprintf( __( '%1$s · Suggested by Dr. %2$s', 'doctor-ak-portal' ), $order['booking_ref'], $order['doctor_name'] )
									: ( '' !== $order['booking_ref']
									/* translators: %s: booking number. */
									? sprintf( __( '%s · Booked online', 'doctor-ak-portal' ), $order['booking_ref'] )
									: ( '' !== $order['doctor_name']
									? sprintf(
										/* translators: 1: order number, 2: doctor name. */
										__( 'LAB-%1$04d · Dr. %2$s', 'doctor-ak-portal' ),
										$order['id'],
										$order['doctor_name']
									)
									: sprintf(
										/* translators: %d: order number. */
										__( 'LAB-%04d · Booked online by the patient', 'doctor-ak-portal' ),
										$order['id']
									) ) ) )
							);
							?>
						</span>
						<?php if ( ! empty( $order['group_size'] ) && $order['group_size'] > 1 ) : ?>
							<span class="dak-lab-tag-group"><?php echo esc_html( sprintf( /* translators: 1: booking number, 2: number of labs. */ __( 'Part of %1$s · %2$d labs', 'doctor-ak-portal' ), $order['group_ref'], $order['group_size'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( Lab_Orders::STATUS_SUGGESTED === $order['status'] && ! empty( $order['chosen_labs'] ) ) : ?>
							<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: lab names. */ __( 'Lab chosen: %s', 'doctor-ak-portal' ), implode( ', ', $order['chosen_labs'] ) ) ); ?></span>
						<?php endif; ?>
					</div>

					<div class="dak-lab-admin-col dak-lab-admin-tests">
						<?php if ( '' !== $order['package_name'] ) : ?>
							<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: 1: package name, 2: price. */ __( 'Package: %1$s (%2$s)', 'doctor-ak-portal' ), $order['package_name'], $dak_money( $order['package_price'] ) ) ); ?></span>
						<?php endif; ?>
						<ul>
							<?php foreach ( $order['items'] as $item ) : ?>
								<li><?php echo esc_html( $item['test_name'] ); ?><?php if ( $item['price'] > 0 ) : ?> <span><?php echo esc_html( $dak_money( $item['price'] ) ); ?></span><?php endif; ?></li>
							<?php endforeach; ?>
						</ul>
					</div>

					<div class="dak-lab-admin-col dak-lab-admin-when">
						<?php if ( '' !== $order['lab_name'] ) : ?>
							<strong><?php echo esc_html( $order['lab_name'] ); ?></strong>
							<span><?php echo esc_html( $order['visit_label'] . ' · ' . $order['time_window_label'] ); ?></span>
							<span class="dak-lab-admin-where<?php echo 'home' === $order['collection'] ? ' is-home' : ''; ?>">
								<?php echo esc_html( 'home' === $order['collection'] ? __( 'Home collection', 'doctor-ak-portal' ) . ( '' !== $order['address'] ? ': ' . $order['address'] : '' ) : __( 'Lab visit', 'doctor-ak-portal' ) ); ?>
							</span>
							<?php if ( '' !== $order['patient_notes'] ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( $order['patient_notes'] ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							<span class="dak-lab-admin-sub"><?php esc_html_e( 'Not booked yet', 'doctor-ak-portal' ); ?></span>
						<?php endif; ?>
					</div>

					<div class="dak-lab-admin-col dak-lab-admin-money">
						<?php if ( $order['total'] > 0 ) : ?>
							<strong><?php echo esc_html( $dak_money( $order['total'] ) ); ?></strong>
							<?php if ( $order['share_amount'] > 0 ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: 1: platform share, 2: lab's share. */ __( 'Platform %1$s · Lab %2$s', 'doctor-ak-portal' ),$dak_exact( $order['share_amount'] ), $dak_exact( $order['lab_amount'] ) ) ); ?></span>
							<?php endif; ?>
							<?php // Payment status, apart from the sample status below — and how it was / will be paid. ?>
							<span class="dak-status-pill <?php echo esc_attr( isset( $dak_pay_pill[ $order['payment_status'] ] ) ? $dak_pay_pill[ $order['payment_status'] ] : 'dak-status-pill-is-pending' ); ?>"><?php echo esc_html( $order['payment_status_label'] ); ?></span>
							<?php if ( '' !== $order['payment_method_label'] ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( $order['payment_method_label'] ); ?><?php echo '' !== $order['paid_at'] ? ' · ' . esc_html( \DoctorAKPortal\Includes\Dashboard_Format::datetime( $order['paid_at'] ) ) : ''; ?></span>
							<?php endif; ?>
							<?php if ( 'online' === $order['payment_method'] && '' !== $order['payment_ref'] ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: payment reference. */ __( 'Ref %s', 'doctor-ak-portal' ), $order['payment_ref'] ) ); ?></span>
							<?php endif; ?>
							<?php // A refund: when, who refunded / recorded it, and why. ?>
							<?php if ( '' !== Lab_Orders::refund_line( $order ) ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( Lab_Orders::refund_line( $order ) ); ?></span>
							<?php endif; ?>
							<?php if ( Lab_Orders::PAYMENT_REFUNDED === $order['payment_status'] && '' !== $order['refund_reason'] ) : ?>
								<span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: refund reason. */ __( 'Reason: %s', 'doctor-ak-portal' ), $order['refund_reason'] ) ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
						<span class="dak-status-pill <?php echo esc_attr( $dak_pill[ $order['status'] ] ); ?>"><?php echo esc_html( $order['status_label'] ); ?></span>
					</div>

					<div class="dak-lab-admin-col dak-lab-admin-actions">
						<?php if ( Lab_Orders::STATUS_BOOKED === $order['status'] ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="collected">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Sample collected', 'doctor-ak-portal' ); ?></button>
							</form>
						<?php endif; ?>

						<?php if ( in_array( $order['status'], array( Lab_Orders::STATUS_BOOKED, Lab_Orders::STATUS_COLLECTED, Lab_Orders::STATUS_READY ), true ) ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>" enctype="multipart/form-data" class="dak-lab-upload">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['upload'] ); ?>">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<label class="dak-button dak-button-<?php echo Lab_Orders::STATUS_COLLECTED === $order['status'] ? 'primary' : 'secondary'; ?> dak-button-sm dak-lab-upload-button">
									<?php echo esc_html( Lab_Orders::STATUS_READY === $order['status'] ? __( 'Replace results', 'doctor-ak-portal' ) : __( 'Upload results', 'doctor-ak-portal' ) ); ?>
									<input type="file" name="results" accept="application/pdf,image/jpeg,image/png,image/webp" class="dak-visually-hidden" onchange="this.form.submit()">
								</label>
							</form>
						<?php endif; ?>

						<?php if ( '' !== $order['report_url'] ) : ?>
							<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $order['report_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View results', 'doctor-ak-portal' ); ?></a>
						<?php endif; ?>

						<?php if ( \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::has_slip( $order ) ) : ?>
							<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( \DoctorAKPortal\Includes\Lab_Booking_Slip_Pdf::url( $order['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print slip', 'doctor-ak-portal' ); ?></a>
						<?php endif; ?>

						<?php if ( $order['total'] > 0 && in_array( $order['payment_status'], array( Lab_Orders::PAYMENT_UNPAID, Lab_Orders::PAYMENT_FAILED ), true ) && ! in_array( $order['status'], array( Lab_Orders::STATUS_CANCELLED, Lab_Orders::STATUS_SUGGESTED ), true ) ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="paid">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<button type="submit" class="dak-button dak-button-secondary dak-button-sm" title="<?php esc_attr_e( 'Record a cash payment', 'doctor-ak-portal' ); ?>"><?php esc_html_e( 'Mark paid (cash)', 'doctor-ak-portal' ); ?></button>
							</form>
						<?php endif; ?>

						<?php if ( \DoctorAKPortal\Includes\Lab_Payments::can_refund( $order ) ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-refund" onsubmit="return window.confirm('<?php echo esc_js( sprintf( /* translators: %s: amount. */ __( 'Refund %s to the patient through the payment gateway? This can’t be undone.', 'doctor-ak-portal' ), $dak_money( $order['total'] ) ) ); ?>');">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="refund">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<input type="text" name="reason" maxlength="200" placeholder="<?php esc_attr_e( 'Reason (optional)', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Refund reason', 'doctor-ak-portal' ); ?>">
								<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Refund online payment', 'doctor-ak-portal' ); ?></button>
							</form>
						<?php endif; ?>

						<?php // Paid in cash, then cancelled: whoever took the cash (the lab, or our desk) hands it back; this records it. ?>
						<?php if ( Lab_Orders::can_refund_cash( $order ) ) : ?>
							<?php
							$dak_cash_holder = \DoctorAKPortal\Includes\Lab_Ledger::BY_PLATFORM === \DoctorAKPortal\Includes\Lab_Ledger::collected_by( $order )
								/* translators: %s: amount. */
								? __( 'Record that our desk gave the patient back %s in cash? Billing will take this booking off the lab’s balance. This can’t be undone.', 'doctor-ak-portal' )
								/* translators: %s: amount. */
								: __( 'Record that the lab gave the patient back %s in cash? Billing will take this booking off the lab’s balance. This can’t be undone.', 'doctor-ak-portal' );
							?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-refund" onsubmit="return window.confirm('<?php echo esc_js( sprintf( $dak_cash_holder, $dak_money( $order['total'] ) ) ); ?>');">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="cash_refund">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<?php // Required: the reason is the cash refund's only record of why (the person recording it is saved too). ?>
								<input type="text" name="reason" maxlength="200" required placeholder="<?php esc_attr_e( 'Reason (required)', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Cash refund reason', 'doctor-ak-portal' ); ?>">
								<button type="submit" class="dak-button dak-button-secondary dak-button-sm" title="<?php esc_attr_e( 'The patient got their cash back', 'doctor-ak-portal' ); ?>"><?php esc_html_e( 'Cash refunded', 'doctor-ak-portal' ); ?></button>
							</form>
						<?php endif; ?>

						<?php if ( ! in_array( $order['status'], array( Lab_Orders::STATUS_READY, Lab_Orders::STATUS_CANCELLED ), true ) ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Cancel this lab order?', 'doctor-ak-portal' ) ); ?>');">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="cancel">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<button type="submit" class="dak-text-action dak-lab-cancel"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>

		<?php if ( $pages > 1 ) : ?>
			<nav class="dak-lab-pagination" aria-label="<?php esc_attr_e( 'Pages', 'doctor-ak-portal' ); ?>">
				<?php for ( $dak_n = 1; $dak_n <= $pages; $dak_n++ ) : ?>
					<a class="<?php echo $dak_n === $page ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'status' => $status, 'search' => $search, 'lpage' => $dak_n > 1 ? $dak_n : '' ) ), $urls['orders'] ) ); ?>"<?php echo $dak_n === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $dak_n ); ?></a>
				<?php endfor; ?>
			</nav>
		<?php endif; ?>

		<?php if ( ! empty( $booking ) ) : ?>
			<?php
			// Staff book lab tests for a patient (also opened from Patients → "Book lab").
			$dak_booking = $booking;
			include DOCTOR_AK_PORTAL_PATH . 'templates/modal/admin-lab-booking-modal.php';
			include DOCTOR_AK_PORTAL_PATH . 'templates/modal/lab-picker-modal.php';
			?>
		<?php endif; ?>

	<?php elseif ( 'labs' === $view ) : ?>

		<div class="dak-lab-demo">
			<div>
				<strong><?php echo esc_html( $demo ? __( 'Demo data is installed', 'doctor-ak-portal' ) : __( 'Try it with demo data', 'doctor-ak-portal' ) ); ?></strong>
				<span><?php echo esc_html( $demo ? __( 'Four made-up “Demo” labs with tests, prices, centres and packages. Remove them before going live — your own labs and tests are never touched.', 'doctor-ak-portal' ) : __( 'Adds four made-up “Demo” labs, about 40 common tests, prices, centres and packages, so you can try the whole booking flow. One click removes them again.', 'doctor-ak-portal' ) ); ?></span>
			</div>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>"<?php echo $demo ? ' onsubmit="return window.confirm(\'' . esc_js( __( 'Remove all demo labs, their prices, centres and packages, and the demo tests no real lab uses?', 'doctor-ak-portal' ) ) . '\');"' : ''; ?>>
				<input type="hidden" name="action" value="<?php echo esc_attr( $actions['demo'] ); ?>">
				<input type="hidden" name="do" value="<?php echo esc_attr( $demo ? 'remove' : 'install' ); ?>">
				<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php echo esc_html( $demo ? __( 'Remove demo data', 'doctor-ak-portal' ) : __( 'Install demo data', 'doctor-ak-portal' ) ); ?></button>
			</form>
		</div>

		<?php
		// The booking calendar: how far ahead, and clinic-wide holidays.
		$dak_booking_settings = isset( $booking_settings ) ? $booking_settings : array( 'ahead_days' => 7, 'holidays' => array() );
		$dak_holiday_lines    = array();

		foreach ( $dak_booking_settings['holidays'] as $dak_hol_date => $dak_hol_name ) {
			$dak_holiday_lines[] = trim( $dak_hol_date . ' ' . $dak_hol_name );
		}
		?>
		<details class="dak-lab-settings"<?php echo 'settings_saved' === $notice ? ' open' : ''; ?>>
			<summary>
				<strong><?php esc_html_e( 'Booking settings', 'doctor-ak-portal' ); ?></strong>
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of days, 2: number of holidays. */
							_n( 'Patients book up to %1$d day ahead · %2$s', 'Patients book up to %1$d days ahead · %2$s', $dak_booking_settings['ahead_days'], 'doctor-ak-portal' ),
							$dak_booking_settings['ahead_days'],
							/* translators: %d: number of holidays. */
							sprintf( _n( '%d holiday', '%d holidays', count( $dak_holiday_lines ), 'doctor-ak-portal' ), count( $dak_holiday_lines ) )
						)
					);

					$dak_bundle_summary = \DoctorAKPortal\Includes\Lab_Bundles::summary();
					/* translators: %s: e.g. "3+ tests 5% off · 5+ tests 10% off". */
					echo esc_html( ' · ' . ( '' !== $dak_bundle_summary ? sprintf( __( 'Custom package: %s', 'doctor-ak-portal' ), $dak_bundle_summary ) : __( 'Custom package discount off', 'doctor-ak-portal' ) ) );
					?>
				</span>
			</summary>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-settings-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( $actions['settings'] ); ?>">
				<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<div class="dak-field">
					<label for="dak-lab-ahead"><?php esc_html_e( 'How many days ahead can patients book?', 'doctor-ak-portal' ); ?></label>
					<input type="number" id="dak-lab-ahead" name="ahead_days" min="0" max="<?php echo esc_attr( \DoctorAKPortal\Includes\Lab_Orders::BOOK_AHEAD_DAYS ); ?>" value="<?php echo esc_attr( $dak_booking_settings['ahead_days'] ); ?>" required aria-describedby="dak-lab-ahead-help">
					<small id="dak-lab-ahead-help"><?php esc_html_e( 'From today up to this many days ahead (7 = today and the next 7 days). 0 = today only.', 'doctor-ak-portal' ); ?></small>
				</div>
				<div class="dak-field" data-dak-date-list data-with-name>
					<label for="dak-lab-holidays"><?php esc_html_e( 'Clinic holidays — no lab takes bookings on these days', 'doctor-ak-portal' ); ?></label>
					<textarea id="dak-lab-holidays" name="holidays" rows="4" placeholder="2026-12-25 Christmas" aria-describedby="dak-lab-holidays-help"><?php echo esc_textarea( implode( "\n", $dak_holiday_lines ) ); ?></textarea>
					<small id="dak-lab-holidays-help"><?php esc_html_e( 'One per line: the date (YYYY-MM-DD) and an optional name. A single lab’s own closed days are set on that lab (Edit → Closed dates).', 'doctor-ak-portal' ); ?></small>
				</div>
				<?php
				// Custom package discount (Lab_Bundles): up to MAX_TIERS rows, blank ones to fill in.
				$dak_bundle_rows = isset( $dak_booking_settings['bundles'] ) ? $dak_booking_settings['bundles'] : array();
				$dak_bundle_rows = array_pad( $dak_bundle_rows, \DoctorAKPortal\Includes\Lab_Bundles::MAX_TIERS, array( 'min' => '', 'percent' => '' ) );
				?>
				<fieldset class="dak-field dak-lab-bundles">
					<input type="hidden" name="bundle_form" value="1">
					<legend><?php esc_html_e( 'Custom package discount', 'doctor-ak-portal' ); ?></legend>
					<label class="dak-lab-bundles-toggle">
						<input type="checkbox" name="bundles_enabled" value="1"<?php checked( ! empty( $dak_booking_settings['bundles_on'] ) ); ?>>
						<span><?php esc_html_e( 'Give patients a discount when they book several single tests at the same lab', 'doctor-ak-portal' ); ?></span>
					</label>
					<table class="dak-lab-bundles-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Tests at one lab (at least)', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Discount', 'doctor-ak-portal' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $dak_bundle_rows as $dak_bi => $dak_bundle ) : ?>
								<tr>
									<td><input type="number" name="bundle_min[]" min="<?php echo esc_attr( \DoctorAKPortal\Includes\Lab_Bundles::MIN_TESTS ); ?>" max="<?php echo esc_attr( \DoctorAKPortal\Includes\Lab_Cart::MAX_TESTS ); ?>" value="<?php echo esc_attr( $dak_bundle['min'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: row number. */ __( 'Tier %d: number of tests', 'doctor-ak-portal' ), $dak_bi + 1 ) ); ?>"> <span><?php esc_html_e( 'tests', 'doctor-ak-portal' ); ?></span></td>
									<td><input type="number" name="bundle_percent[]" min="1" max="<?php echo esc_attr( \DoctorAKPortal\Includes\Lab_Bundles::MAX_PERCENT ); ?>" value="<?php echo esc_attr( $dak_bundle['percent'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: row number. */ __( 'Tier %d: percent off', 'doctor-ak-portal' ), $dak_bi + 1 ) ); ?>"> <span><?php esc_html_e( '% off', 'doctor-ak-portal' ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<small><?php esc_html_e( 'Patients see it as “build your own package”: e.g. 3 tests 5% off, 5 tests 10% off. Only single tests booked at the same lab count — a health package’s tests never do. The best tier reached comes off each of those tests’ price (on top of any offer the lab runs), so the platform’s share and the lab’s share are both reduced in proportion. Leave a row empty to remove it.', 'doctor-ak-portal' ); ?></small>
				</fieldset>
				<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Save booking settings', 'doctor-ak-portal' ); ?></button>
			</form>
		</details>

		<?php if ( empty( $labs ) ) : ?>
			<div class="dak-lab-setup">
				<h2><?php esc_html_e( 'Add your first partner lab', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Add the labs you work with and what each charges per test. Patients compare them and book the one they want. Add your tests in the Test catalog first, so you can price them.', 'doctor-ak-portal' ); ?></p>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'lab', $urls['labs'] ) ); ?>"><?php esc_html_e( '+ Add lab', 'doctor-ak-portal' ); ?></a>
			</div>
		<?php else : ?>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tests priced', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Platform share', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rating', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $labs as $lab ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>">
									<span class="dak-lab-name-cell">
										<?php if ( '' !== $lab['logo_url'] ) : ?>
											<img src="<?php echo esc_url( $lab['logo_url'] ); ?>" alt="" width="36" height="36">
										<?php endif; ?>
										<span>
											<strong><?php echo esc_html( $lab['name'] ); ?></strong>
											<?php if ( $lab['is_demo'] ) : ?>
												<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Demo', 'doctor-ak-portal' ); ?></span>
											<?php endif; ?>
											<br><span class="dak-lab-admin-sub"><?php echo esc_html( implode( ' · ', array_filter( array( implode( ', ', $lab['areas'] ), $lab['city'] ) ) ) ); ?></span>
											<?php if ( null === $lab['latitude'] ) : ?>
												<br><span class="dak-lab-admin-sub dak-lab-admin-warn"><?php esc_html_e( 'No map point — patients won’t see a distance', 'doctor-ak-portal' ); ?></span>
											<?php endif; ?>
											<br><span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: lab slug used in CSV files. */ __( 'Slug (for CSV): %s', 'doctor-ak-portal' ), $lab['slug'] ) ); ?></span>
										</span>
									</span>
								</td>
								<td data-label="<?php esc_attr_e( 'Tests priced', 'doctor-ak-portal' ); ?>"><?php echo esc_html( number_format_i18n( isset( $offered[ $lab['id'] ] ) ? $offered[ $lab['id'] ] : 0 ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Platform share', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $lab['share_percent'] > 0 ? rtrim( rtrim( number_format( $lab['share_percent'], 2, '.', '' ), '0' ), '.' ) . '%' : '—' ); ?></td>
								<td data-label="<?php esc_attr_e( 'Rating', 'doctor-ak-portal' ); ?>"><?php echo ! empty( $ratings[ $lab['id'] ] ) ? esc_html( sprintf( /* translators: 1: average, 2: count. */ __( '%1$s ★ (%2$d)', 'doctor-ak-portal' ), number_format_i18n( $ratings[ $lab['id'] ]['average'], 1 ), $ratings[ $lab['id'] ]['count'] ) ) : '—'; ?></td>
								<td data-label="<?php esc_attr_e( 'Home collection', 'doctor-ak-portal' ); ?>">
									<?php
									echo esc_html(
										$lab['home_collection']
											? ( $lab['home_collection_fee'] > 0 ? sprintf( /* translators: %s: fee. */ __( 'Yes, +%s', 'doctor-ak-portal' ), $dak_money( $lab['home_collection_fee'] ) ) : __( 'Yes, free', 'doctor-ak-portal' ) )
											: __( 'No', 'doctor-ak-portal' )
									);
									?>
								</td>
								<td data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $lab['active'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( $lab['active'] ? __( 'Active', 'doctor-ak-portal' ) : __( 'Off', 'doctor-ak-portal' ) ); ?></span></td>
								<td class="dak-col-actions"><a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( add_query_arg( array( 'view' => 'lab', 'id' => $lab['id'] ), $urls['labs'] ) ); ?>"><?php esc_html_e( 'Edit & prices', 'doctor-ak-portal' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

	<?php elseif ( 'lab' === $view ) : ?>

		<?php
		$dak_centres = ! empty( $centres ) ? $centres : array();
		// Two empty rows to add centres; more appear by saving and coming back.
		$dak_centres[] = array( 'id' => 0, 'name' => '', 'area' => '', 'address' => '', 'phone' => '', 'latitude' => null, 'longitude' => null );
		$dak_centres[] = array( 'id' => 0, 'name' => '', 'area' => '', 'address' => '', 'phone' => '', 'latitude' => null, 'longitude' => null );
		// Hours to show: the lab's, or Mon–Sat 8 am – 8 pm for a new lab.
		$dak_hours = array(
			'lab'  => $lab ? $lab['visit_hours'] : \DoctorAKPortal\Includes\Lab_Hours::defaults(),
			'home' => $lab ? $lab['home_hours'] : array(),
		);
		$dak_coords = $lab && null !== $lab['latitude'] ? $lab['latitude'] . ', ' . $lab['longitude'] : '';
		?>
		<form class="dak-form-card dak-form-card-padded dak-lab-form" method="post" action="<?php echo esc_url( $post_url ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( $actions['lab'] ); ?>">
			<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<input type="hidden" name="id" value="<?php echo esc_attr( $lab ? $lab['id'] : 0 ); ?>">

			<h2><?php echo esc_html( $lab ? __( 'Edit lab', 'doctor-ak-portal' ) : __( 'Add lab', 'doctor-ak-portal' ) ); ?></h2>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-lab-name"><?php esc_html_e( 'Lab name', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-name" name="name" required value="<?php echo esc_attr( $lab ? $lab['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. City Diagnostics', 'doctor-ak-portal' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-lab-phone"><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></label>
					<input type="tel" id="dak-lab-phone" name="phone" value="<?php echo esc_attr( $lab ? $lab['phone'] : '' ); ?>" placeholder="03XXXXXXXXX">
				</div>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-lab-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-city" name="city" required list="dak-lab-city-list" value="<?php echo esc_attr( $lab ? $lab['city'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Karachi', 'doctor-ak-portal' ); ?>" aria-describedby="dak-lab-city-help">
					<datalist id="dak-lab-city-list">
						<?php foreach ( $city_options as $dak_city_option ) : ?>
							<option value="<?php echo esc_attr( $dak_city_option ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<small id="dak-lab-city-help" class="dak-field-hint"><?php esc_html_e( 'Patients pick their city first and see only the labs in it — spell it the same for every lab in that city.', 'doctor-ak-portal' ); ?></small>
				</div>
				<div class="dak-field">
					<label for="dak-lab-areas"><?php esc_html_e( 'Areas served for home collection (comma separated; blank = whole city)', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-areas" name="areas" value="<?php echo esc_attr( $lab ? implode( ', ', $lab['areas'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Clifton, DHA, Saddar', 'doctor-ak-portal' ); ?>">
				</div>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-lab-address"><?php esc_html_e( 'Main address', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-address" name="address" value="<?php echo esc_attr( $lab ? $lab['address'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Block 13-D, Gulshan-e-Iqbal', 'doctor-ak-portal' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-lab-area"><?php esc_html_e( 'Area of the main address', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-area" name="area" list="dak-lab-area-list" value="<?php echo esc_attr( $lab ? $lab['area'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Gulshan-e-Iqbal', 'doctor-ak-portal' ); ?>" aria-describedby="dak-lab-area-help">
					<datalist id="dak-lab-area-list">
						<?php foreach ( isset( $area_options ) ? (array) $area_options : array() as $dak_area_option ) : ?>
							<option value="<?php echo esc_attr( $dak_area_option ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<small id="dak-lab-area-help" class="dak-field-hint"><?php esc_html_e( 'Patients filter labs by city and area. Collection centres keep their own area below.', 'doctor-ak-portal' ); ?></small>
				</div>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-lab-coords"><?php esc_html_e( 'Map point of the main address (latitude, longitude)', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-coords" name="coordinates" value="<?php echo esc_attr( $dak_coords ); ?>" placeholder="24.8138, 67.0299" inputmode="decimal" aria-describedby="dak-lab-coords-help">
					<small id="dak-lab-coords-help" class="dak-field-hint"><?php esc_html_e( 'In Google Maps, right-click the lab and click the numbers to copy them. Used to show patients how far the lab is.', 'doctor-ak-portal' ); ?></small>
				</div>
				<div class="dak-field">
					<label for="dak-lab-share"><?php esc_html_e( 'Platform share (%)', 'doctor-ak-portal' ); ?></label>
					<input type="number" id="dak-lab-share" name="share_percent" min="0" max="100" step="0.01" inputmode="decimal" value="<?php echo esc_attr( $lab ? (float) $lab['share_percent'] : 0 ); ?>" aria-describedby="dak-lab-share-help">
					<small id="dak-lab-share-help" class="dak-field-hint"><?php esc_html_e( 'What the platform keeps of each test’s price; the lab keeps the rest and the home-collection fee. A test can have its own share in the price list below.', 'doctor-ak-portal' ); ?></small>
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-lab-logo"><?php esc_html_e( 'Logo (square JPG/PNG/WebP, under 5 MB)', 'doctor-ak-portal' ); ?></label>
				<div class="dak-lab-logo-field">
					<?php if ( $lab && '' !== $lab['logo_url'] ) : ?>
						<img src="<?php echo esc_url( $lab['logo_url'] ); ?>" alt="" width="56" height="56">
					<?php endif; ?>
					<input type="file" id="dak-lab-logo" name="logo" accept="image/jpeg,image/png,image/webp">
					<?php if ( $lab && '' !== $lab['logo_url'] ) : ?>
						<label class="dak-lab-check"><input type="checkbox" name="remove_logo" value="1"> <span><?php esc_html_e( 'Remove logo', 'doctor-ak-portal' ); ?></span></label>
					<?php endif; ?>
				</div>
			</div>

			<div class="dak-field-row">
				<label class="dak-lab-check">
					<input type="checkbox" name="home_collection" value="1"<?php checked( $lab && $lab['home_collection'] ); ?>>
					<span><?php esc_html_e( 'Collects samples at home', 'doctor-ak-portal' ); ?></span>
				</label>
				<div class="dak-field">
					<label for="dak-lab-home-fee"><?php esc_html_e( 'Home collection fee (Rs.)', 'doctor-ak-portal' ); ?></label>
					<input type="number" id="dak-lab-home-fee" name="home_collection_fee" min="0" step="1" value="<?php echo esc_attr( $lab ? (float) $lab['home_collection_fee'] : 0 ); ?>">
				</div>
			</div>

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Hours', 'doctor-ak-portal' ); ?></h3>
			<p class="dak-field-hint"><?php esc_html_e( 'Patients can only book times inside these hours: walk-in for a lab visit, home collection for a home visit. Untick a day to close it.', 'doctor-ak-portal' ); ?></p>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table dak-lab-hours">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Day', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Walk-in (lab visit)', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $days as $dak_day => $dak_day_label ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $dak_day_label ); ?></th>
								<?php foreach ( array( 'lab', 'home' ) as $dak_method ) : ?>
									<?php
									$dak_range = isset( $dak_hours[ $dak_method ][ $dak_day ] ) ? $dak_hours[ $dak_method ][ $dak_day ] : null;
									$dak_name  = 'hours[' . $dak_method . '][' . $dak_day . ']';
									$dak_what  = 'lab' === $dak_method ? __( 'Walk-in', 'doctor-ak-portal' ) : __( 'Home collection', 'doctor-ak-portal' );
									?>
									<td data-label="<?php echo esc_attr( $dak_what ); ?>">
										<span class="dak-lab-hours-cell">
											<label class="dak-lab-check"><input type="checkbox" name="<?php echo esc_attr( $dak_name ); ?>[on]" value="1"<?php checked( null !== $dak_range ); ?>> <span class="dak-visually-hidden"><?php echo esc_html( sprintf( /* translators: 1: e.g. "Walk-in", 2: day. */ __( '%1$s open on %2$s', 'doctor-ak-portal' ), $dak_what, $dak_day_label ) ); ?></span></label>
											<input type="time" name="<?php echo esc_attr( $dak_name ); ?>[open]" value="<?php echo esc_attr( $dak_range ? $dak_range[0] : '08:00' ); ?>" step="900" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: e.g. "Walk-in", 2: day. */ __( '%1$s opens on %2$s', 'doctor-ak-portal' ), $dak_what, $dak_day_label ) ); ?>">
											<span aria-hidden="true">–</span>
											<input type="time" name="<?php echo esc_attr( $dak_name ); ?>[close]" value="<?php echo esc_attr( $dak_range ? $dak_range[1] : ( 'lab' === $dak_method ? '20:00' : '13:00' ) ); ?>" step="900" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: e.g. "Walk-in", 2: day. */ __( '%1$s closes on %2$s', 'doctor-ak-portal' ), $dak_what, $dak_day_label ) ); ?>">
										</span>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="dak-field">
				<label for="dak-lab-slot"><?php esc_html_e( 'Booking slot length', 'doctor-ak-portal' ); ?></label>
				<select id="dak-lab-slot" name="slot_minutes">
					<?php foreach ( \DoctorAKPortal\Includes\Lab_Hours::SLOT_LENGTHS as $dak_len ) : ?>
						<option value="<?php echo esc_attr( $dak_len ); ?>"<?php selected( $dak_len, $lab ? $lab['slot_minutes'] : \DoctorAKPortal\Includes\Lab_Hours::DEFAULT_SLOT ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'doctor-ak-portal' ), $dak_len ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="dak-field" data-dak-date-list>
				<label for="dak-lab-blocked"><?php esc_html_e( 'Closed dates — days this lab takes no bookings', 'doctor-ak-portal' ); ?></label>
				<textarea id="dak-lab-blocked" name="blocked_dates" rows="3" placeholder="2026-12-25" aria-describedby="dak-lab-blocked-help"><?php echo esc_textarea( $lab ? implode( "\n", $lab['blocked_dates'] ) : '' ); ?></textarea>
				<small id="dak-lab-blocked-help"><?php esc_html_e( 'Clinic-wide holidays (Partner labs → Booking settings) apply to every lab already — add only this lab’s extra closed days here.', 'doctor-ak-portal' ); ?></small>
			</div>

			<label class="dak-lab-check">
				<input type="checkbox" name="active" value="1"<?php checked( ! $lab || $lab['active'] ); ?>>
				<span><?php esc_html_e( 'Active — patients can book this lab', 'doctor-ak-portal' ); ?></span>
			</label>

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Collection centres', 'doctor-ak-portal' ); ?></h3>
			<p class="dak-field-hint"><?php esc_html_e( 'Where patients can go to give a sample. Clear a centre’s name to remove it; save to get more empty rows.', 'doctor-ak-portal' ); ?></p>
			<div class="dak-lab-centres">
				<?php foreach ( $dak_centres as $dak_i => $dak_centre ) : ?>
					<div class="dak-lab-centre">
						<input type="hidden" name="centres[<?php echo esc_attr( $dak_i ); ?>][id]" value="<?php echo esc_attr( $dak_centre['id'] ); ?>">
						<input type="text" name="centres[<?php echo esc_attr( $dak_i ); ?>][name]" value="<?php echo esc_attr( $dak_centre['name'] ); ?>" placeholder="<?php esc_attr_e( 'Centre name', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Centre name', 'doctor-ak-portal' ); ?>">
						<input type="text" name="centres[<?php echo esc_attr( $dak_i ); ?>][area]" value="<?php echo esc_attr( $dak_centre['area'] ); ?>" placeholder="<?php esc_attr_e( 'Area', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Area', 'doctor-ak-portal' ); ?>">
						<input type="text" name="centres[<?php echo esc_attr( $dak_i ); ?>][address]" value="<?php echo esc_attr( $dak_centre['address'] ); ?>" placeholder="<?php esc_attr_e( 'Address', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Address', 'doctor-ak-portal' ); ?>">
						<input type="tel" name="centres[<?php echo esc_attr( $dak_i ); ?>][phone]" value="<?php echo esc_attr( $dak_centre['phone'] ); ?>" placeholder="<?php esc_attr_e( 'Phone', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Phone', 'doctor-ak-portal' ); ?>">
						<input type="text" name="centres[<?php echo esc_attr( $dak_i ); ?>][coordinates]" value="<?php echo esc_attr( isset( $dak_centre['latitude'] ) && null !== $dak_centre['latitude'] ? $dak_centre['latitude'] . ', ' . $dak_centre['longitude'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Map point (lat, lng)', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Map point (latitude, longitude)', 'doctor-ak-portal' ); ?>" inputmode="decimal">
					</div>
				<?php endforeach; ?>
			</div>

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Price per test', 'doctor-ak-portal' ); ?></h3>
			<p class="dak-field-hint"><?php esc_html_e( 'Leave a test’s price blank if this lab doesn’t offer it. “Was” is the original price, shown struck through. “Share %” overrides the lab’s platform share for that test (blank = the lab’s). For hundreds of tests, use Prices (CSV).', 'doctor-ak-portal' ); ?></p>

			<?php if ( empty( $tests ) ) : ?>
				<p class="dak-empty-state">
					<?php esc_html_e( 'No tests in the catalog yet.', 'doctor-ak-portal' ); ?>
					<a href="<?php echo esc_url( add_query_arg( 'view', 'test', $urls['tests'] ) ); ?>"><?php esc_html_e( 'Add a test', 'doctor-ak-portal' ); ?></a>
				</p>
			<?php else : ?>
				<input type="search" class="dak-lab-price-filter" placeholder="<?php esc_attr_e( 'Filter tests…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Filter tests', 'doctor-ak-portal' ); ?>" oninput="var q=this.value.toLowerCase();this.parentNode.querySelectorAll('[data-lab-price-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-lab-price-row').indexOf(q)===-1;});">
				<div class="dak-lab-prices dak-lab-prices-rich">
					<?php foreach ( $tests as $test ) : ?>
						<?php $dak_row = isset( $prices[ $test['id'] ] ) ? $prices[ $test['id'] ] : null; ?>
						<div class="dak-lab-price" data-lab-price-row="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] ) ); ?>">
							<span class="dak-lab-price-name">
								<?php echo esc_html( $test['name'] ); ?>
								<?php if ( ! $test['active'] ) : ?>
									<em><?php esc_html_e( '(off)', 'doctor-ak-portal' ); ?></em>
								<?php endif; ?>
							</span>
							<span class="dak-lab-price-inputs">
								<label class="dak-lab-price-input">
									<span><?php esc_html_e( 'Rs.', 'doctor-ak-portal' ); ?></span>
									<input type="number" name="prices[<?php echo esc_attr( $test['id'] ); ?>][price]" min="0" step="1" inputmode="numeric" value="<?php echo $dak_row ? esc_attr( (float) $dak_row['price'] ) : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Price for %s', 'doctor-ak-portal' ), $test['name'] ) ); ?>">
								</label>
								<label class="dak-lab-price-input">
									<span><?php esc_html_e( 'Was', 'doctor-ak-portal' ); ?></span>
									<input type="number" name="prices[<?php echo esc_attr( $test['id'] ); ?>][original_price]" min="0" step="1" inputmode="numeric" value="<?php echo $dak_row && $dak_row['original_price'] > 0 ? esc_attr( (float) $dak_row['original_price'] ) : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Original price for %s', 'doctor-ak-portal' ), $test['name'] ) ); ?>">
								</label>
								<label class="dak-lab-price-input dak-lab-price-share">
									<span><?php esc_html_e( 'Share %', 'doctor-ak-portal' ); ?></span>
									<input type="number" name="prices[<?php echo esc_attr( $test['id'] ); ?>][share_percent]" min="0" max="100" step="0.01" inputmode="decimal" value="<?php echo $dak_row && null !== $dak_row['share_percent'] ? esc_attr( (float) $dak_row['share_percent'] ) : ''; ?>" placeholder="<?php echo esc_attr( $lab ? (float) $lab['share_percent'] : '' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Platform share for %s (blank: the lab’s)', 'doctor-ak-portal' ), $test['name'] ) ); ?>">
								</label>
								<label class="dak-lab-check dak-lab-price-flag" title="<?php esc_attr_e( 'Home sampling available for this test', 'doctor-ak-portal' ); ?>">
									<input type="checkbox" name="prices[<?php echo esc_attr( $test['id'] ); ?>][home_sampling]" value="1"<?php checked( ! $dak_row || $dak_row['home_sampling'] ); ?>>
									<span><?php esc_html_e( 'Home', 'doctor-ak-portal' ); ?></span>
								</label>
								<label class="dak-lab-check dak-lab-price-flag" title="<?php esc_attr_e( 'Offered — untick to hide it without losing the price', 'doctor-ak-portal' ); ?>">
									<input type="checkbox" name="prices[<?php echo esc_attr( $test['id'] ); ?>][active]" value="1"<?php checked( ! $dak_row || $dak_row['active'] ); ?>>
									<span><?php esc_html_e( 'On', 'doctor-ak-portal' ); ?></span>
								</label>
							</span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="dak-lab-form-actions">
				<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Save lab', 'doctor-ak-portal' ); ?></button>
				<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['labs'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
			</div>
		</form>

		<?php if ( $lab ) : ?>
			<form class="dak-lab-delete" method="post" action="<?php echo esc_url( $post_url ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Delete this lab with its prices, centres and packages? This can’t be undone.', 'doctor-ak-portal' ) ); ?>');">
				<input type="hidden" name="action" value="<?php echo esc_attr( $actions['lab_delete'] ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( $lab['id'] ); ?>">
				<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<button type="submit" class="dak-text-action dak-lab-cancel"><?php esc_html_e( 'Delete this lab', 'doctor-ak-portal' ); ?></button>
				<span class="dak-field-hint"><?php esc_html_e( 'Only a lab that was never booked can be deleted; otherwise untick “Active”.', 'doctor-ak-portal' ); ?></span>
			</form>
		<?php endif; ?>

	<?php elseif ( 'tests' === $view ) : ?>

		<?php if ( empty( $tests ) ) : ?>
			<div class="dak-lab-setup">
				<h2><?php esc_html_e( 'Build your test catalog', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Add the tests doctors can suggest and patients can book (e.g. CBC, Lipid Profile, HbA1c), with other names, the sample, how to prepare and when the report is ready. Then price them for each partner lab — or import a lab’s whole price list in Prices (CSV).', 'doctor-ak-portal' ); ?></p>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'test', $urls['tests'] ) ); ?>"><?php esc_html_e( '+ Add test', 'doctor-ak-portal' ); ?></a>
			</div>
		<?php else : ?>
			<input type="search" class="dak-lab-price-filter" placeholder="<?php esc_attr_e( 'Filter tests…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Filter tests', 'doctor-ak-portal' ); ?>" oninput="var q=this.value.toLowerCase();document.querySelectorAll('[data-lab-test-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-lab-test-row').indexOf(q)===-1;});">
			<div class="dak-data-table-wrap">
				<table class="dak-data-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Test', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Category', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Sample', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Preparation', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Report', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $tests as $test ) : ?>
							<tr data-lab-test-row="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] . ' ' . $test['category_label'] ) ); ?>">
								<td data-label="<?php esc_attr_e( 'Test', 'doctor-ak-portal' ); ?>">
									<strong><?php echo esc_html( $test['name'] ); ?></strong>
									<?php if ( $test['is_demo'] ) : ?>
										<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Demo', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $test['keywords'] ) : ?>
										<br><span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: other names. */ __( 'Also: %s', 'doctor-ak-portal' ), $test['keywords'] ) ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Category', 'doctor-ak-portal' ); ?>"><?php echo esc_html( '' !== $test['category_label'] ? $test['category_label'] : '—' ); ?><br><span class="dak-lab-admin-sub"><?php echo esc_html( $test['test_type_label'] ); ?></span></td>
								<td data-label="<?php esc_attr_e( 'Sample', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $test['sample_type_label'] ); ?></td>
								<td data-label="<?php esc_attr_e( 'Preparation', 'doctor-ak-portal' ); ?>"><?php echo esc_html( '' !== $test['preparation'] ? $test['preparation'] : '—' ); ?></td>
								<td data-label="<?php esc_attr_e( 'Report', 'doctor-ak-portal' ); ?>"><?php echo esc_html( '' !== $test['report_time'] ? $test['report_time'] : '—' ); ?></td>
								<td data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $test['active'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( $test['active'] ? __( 'Active', 'doctor-ak-portal' ) : __( 'Off', 'doctor-ak-portal' ) ); ?></span></td>
								<td class="dak-col-actions"><a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( add_query_arg( array( 'view' => 'test', 'id' => $test['id'] ), $urls['tests'] ) ); ?>"><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<details class="dak-form-card dak-form-card-padded dak-lab-categories">
			<summary><?php esc_html_e( 'Edit categories', 'doctor-ak-portal' ); ?></summary>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( $actions['categories'] ); ?>">
				<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<p class="dak-field-hint"><?php esc_html_e( 'One category per line, in the order shown to patients, as “slug | Name”. Keep a line’s slug to rename it without breaking tests or links; add a line with just a name for a new category.', 'doctor-ak-portal' ); ?></p>
				<textarea name="categories" rows="10" aria-label="<?php esc_attr_e( 'Categories', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $categories_text ); ?></textarea>
				<div class="dak-lab-form-actions">
					<button type="submit" class="dak-button dak-button-primary dak-button-sm"><?php esc_html_e( 'Save categories', 'doctor-ak-portal' ); ?></button>
				</div>
			</form>
		</details>

	<?php elseif ( 'test' === $view ) : ?>

		<form class="dak-form-card dak-form-card-padded dak-lab-form" method="post" action="<?php echo esc_url( $post_url ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $actions['test'] ); ?>">
			<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<input type="hidden" name="id" value="<?php echo esc_attr( $test ? $test['id'] : 0 ); ?>">

			<h2><?php echo esc_html( $test ? __( 'Edit test', 'doctor-ak-portal' ) : __( 'Add test', 'doctor-ak-portal' ) ); ?></h2>

			<div class="dak-field">
				<label for="dak-test-name"><?php esc_html_e( 'Test name', 'doctor-ak-portal' ); ?></label>
				<input type="text" id="dak-test-name" name="name" required value="<?php echo esc_attr( $test ? $test['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Complete Blood Count (CBC)', 'doctor-ak-portal' ); ?>">
			</div>

			<div class="dak-field">
				<label for="dak-test-keywords"><?php esc_html_e( 'Also known as (comma separated — patients can search these)', 'doctor-ak-portal' ); ?></label>
				<input type="text" id="dak-test-keywords" name="keywords" value="<?php echo esc_attr( $test ? $test['keywords'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. CBC, Blood CP, blood count', 'doctor-ak-portal' ); ?>">
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-test-category"><?php esc_html_e( 'Category', 'doctor-ak-portal' ); ?></label>
					<select id="dak-test-category" name="category">
						<option value=""><?php esc_html_e( '— None —', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $categories as $dak_slug => $dak_label ) : ?>
							<option value="<?php echo esc_attr( $dak_slug ); ?>"<?php selected( $test ? $test['category'] : '', $dak_slug ); ?>><?php echo esc_html( $dak_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="dak-field">
					<label for="dak-test-type"><?php esc_html_e( 'Type', 'doctor-ak-portal' ); ?></label>
					<select id="dak-test-type" name="test_type">
						<?php foreach ( $types as $dak_slug => $dak_label ) : ?>
							<option value="<?php echo esc_attr( $dak_slug ); ?>"<?php selected( $test ? $test['test_type'] : 'pathology', $dak_slug ); ?>><?php echo esc_html( $dak_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="dak-field">
					<label for="dak-test-sample"><?php esc_html_e( 'Sample', 'doctor-ak-portal' ); ?></label>
					<select id="dak-test-sample" name="sample_type">
						<?php foreach ( $sample_types as $dak_slug => $dak_label ) : ?>
							<option value="<?php echo esc_attr( $dak_slug ); ?>"<?php selected( $test ? $test['sample_type'] : 'blood', $dak_slug ); ?>><?php echo esc_html( $dak_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-test-prep"><?php esc_html_e( 'Preparation (shown to the patient)', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-test-prep" name="preparation" value="<?php echo esc_attr( $test ? $test['preparation'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Fasting 10–12 hours, water allowed', 'doctor-ak-portal' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-test-report"><?php esc_html_e( 'Report ready in', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-test-report" name="report_time" value="<?php echo esc_attr( $test ? $test['report_time'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Same day', 'doctor-ak-portal' ); ?>">
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-test-description"><?php esc_html_e( 'What it’s for (shown on the test’s page)', 'doctor-ak-portal' ); ?></label>
				<textarea id="dak-test-description" name="description" rows="3" placeholder="<?php esc_attr_e( 'e.g. Checks red cells, white cells and platelets — screens for anaemia and infection.', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $test ? $test['description'] : '' ); ?></textarea>
			</div>

			<label class="dak-lab-check">
				<input type="checkbox" name="active" value="1"<?php checked( ! $test || $test['active'] ); ?>>
				<span><?php esc_html_e( 'Active — doctors can suggest and patients can book this test', 'doctor-ak-portal' ); ?></span>
			</label>

			<div class="dak-lab-form-actions">
				<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Save test', 'doctor-ak-portal' ); ?></button>
				<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['tests'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
			</div>
		</form>

	<?php elseif ( 'packages' === $view ) : ?>

		<?php if ( ! empty( $legacy ) ) : ?>
			<div class="dak-alert dak-alert-info dak-lab-pack-legacy" role="status">
				<span>
					<?php
					/* translators: %d: number of packages. */
					echo esc_html( sprintf( _n( '%d package still uses the old one-lab setup. It keeps working as it is.', '%d packages still use the old one-lab setup. They keep working as they are.', $legacy, 'doctor-ak-portal' ), $legacy ) );
					?>
					<?php esc_html_e( 'Migrating merges packages with the same name and tests into one package offered by several labs — you see exactly what will change first.', 'doctor-ak-portal' ); ?>
				</span>
				<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( add_query_arg( 'view', 'package_migrate', $urls['packages'] ) ); ?>"><?php esc_html_e( 'Migrate packages', 'doctor-ak-portal' ); ?></a>
			</div>
		<?php endif; ?>

		<?php if ( empty( $packages ) ) : ?>
			<div class="dak-lab-setup">
				<h2><?php esc_html_e( 'Add health packages', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'A package is a set of tests from the catalog at one price — e.g. a full body checkup. Add it once, then add each lab that offers it with that lab’s own price. Patients see one card per package, “from” the lowest price near them.', 'doctor-ak-portal' ); ?></p>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'package', $urls['packages'] ) ); ?>"><?php esc_html_e( '+ Add package', 'doctor-ak-portal' ); ?></a>
			</div>
		<?php else : ?>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table dak-lab-pack-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Package', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Labs & prices', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $packages as $package ) : ?>
							<?php
							$dak_live   = array_values(
								array_filter(
									$package['offers'],
									function ( $offer ) {
										return $offer['active'];
									}
								)
							);
							$dak_prices = wp_list_pluck( $dak_live, 'price' );
							$dak_warn   = isset( $warnings[ $package['id'] ] ) ? $warnings[ $package['id'] ] : null;
							$dak_tnames = array_values( array_filter( array_map( function ( $test_id ) use ( $tests ) { return isset( $tests[ $test_id ] ) ? $tests[ $test_id ]['name'] : ''; }, $package['test_ids'] ) ) );
							$dak_lnames = array_map(
								function ( $offer ) use ( $labs ) {
									return isset( $labs[ $offer['lab_id'] ] ) ? $labs[ $offer['lab_id'] ]['name'] : '—';
								},
								$dak_live
							);
							?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Package', 'doctor-ak-portal' ); ?>">
									<strong class="dak-lab-pack-name"><?php echo esc_html( $package['name'] ); ?></strong>
									<?php if ( '' !== $package['category'] ) : ?>
										<span class="dak-lab-admin-sub dak-lab-pack-cat"><?php echo esc_html( $package['category'] ); ?></span>
									<?php endif; ?>
									<?php if ( $package['is_demo'] || $package['legacy'] || ( $dak_warn && $dak_warn['count'] ) ) : ?>
										<span class="dak-lab-pack-flags">
											<?php if ( $package['is_demo'] ) : ?>
												<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Demo', 'doctor-ak-portal' ); ?></span>
											<?php endif; ?>
											<?php if ( $package['legacy'] ) : ?>
												<span class="dak-status-pill dak-status-pill-is-neutral" title="<?php esc_attr_e( 'Uses the old one-lab setup until you run Migrate packages.', 'doctor-ak-portal' ); ?>"><?php esc_html_e( 'Not migrated', 'doctor-ak-portal' ); ?></span>
											<?php endif; ?>
											<?php if ( $dak_warn && $dak_warn['count'] ) : ?>
												<span class="dak-status-pill dak-status-pill-is-cancelled" title="<?php esc_attr_e( 'Open the package to see what needs checking.', 'doctor-ak-portal' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of warnings. */ _n( '%d warning', '%d warnings', $dak_warn['count'], 'doctor-ak-portal' ), $dak_warn['count'] ) ); ?></span>
											<?php endif; ?>
										</span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Labs & prices', 'doctor-ak-portal' ); ?>">
									<?php if ( $dak_live ) : ?>
										<span class="dak-lab-pack-price"><?php echo esc_html( min( $dak_prices ) === max( $dak_prices ) ? $dak_money( min( $dak_prices ) ) : $dak_money( min( $dak_prices ) ) . ' – ' . number_format_i18n( max( $dak_prices ) ) ); ?></span>
										<span class="dak-lab-admin-sub dak-lab-pack-labs" title="<?php echo esc_attr( implode( ', ', $dak_lnames ) ); ?>">
											<?php
											echo esc_html(
												1 === count( $dak_lnames )
													? $dak_lnames[0]
													/* translators: %d: number of labs. */
													: sprintf( _n( '%d lab', '%d labs', count( $dak_lnames ), 'doctor-ak-portal' ), count( $dak_lnames ) ) . ' · ' . implode( ', ', $dak_lnames )
											);
											?>
										</span>
									<?php else : ?>
										<span class="dak-lab-admin-sub"><?php esc_html_e( 'No lab offers it yet', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Tests', 'doctor-ak-portal' ); ?>">
									<span class="dak-lab-pack-count"><?php echo esc_html( sprintf( /* translators: %d: number of tests. */ _n( '%d test', '%d tests', count( $dak_tnames ), 'doctor-ak-portal' ), count( $dak_tnames ) ) ); ?></span>
									<span class="dak-lab-admin-sub dak-lab-pack-tests" title="<?php echo esc_attr( implode( ', ', $dak_tnames ) ); ?>"><?php echo esc_html( implode( ', ', $dak_tnames ) ); ?></span>
								</td>
								<td data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $package['active'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( $package['active'] ? __( 'Active', 'doctor-ak-portal' ) : __( 'Inactive', 'doctor-ak-portal' ) ); ?></span></td>
								<td class="dak-col-actions" data-label="<?php esc_attr_e( 'Actions', 'doctor-ak-portal' ); ?>">
									<div class="dak-row-actions dak-lab-pack-actions">
										<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( add_query_arg( array( 'view' => 'package', 'id' => $package['id'] ), $urls['packages'] ) ); ?>"><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></a>
										<details class="dak-row-menu">
											<summary class="dak-row-menu-toggle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: package name. */ __( 'More actions for %s', 'doctor-ak-portal' ), $package['name'] ) ); ?>"><?php esc_html_e( 'More', 'doctor-ak-portal' ); ?></summary>
											<div class="dak-row-menu-panel" role="menu">
												<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-pack-menu-form">
													<input type="hidden" name="action" value="<?php echo esc_attr( $actions['package_duplicate'] ); ?>">
													<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
													<input type="hidden" name="id" value="<?php echo esc_attr( $package['id'] ); ?>">
													<button type="submit" class="dak-row-menu-item" role="menuitem"><?php esc_html_e( 'Duplicate', 'doctor-ak-portal' ); ?></button>
													<button type="submit" class="dak-row-menu-item" role="menuitem" name="with_offers" value="1"><?php esc_html_e( 'Duplicate with labs & prices', 'doctor-ak-portal' ); ?></button>
												</form>
												<hr class="dak-row-menu-sep">
												<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-pack-menu-form">
													<input type="hidden" name="action" value="<?php echo esc_attr( $actions['package_active'] ); ?>">
													<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
													<input type="hidden" name="id" value="<?php echo esc_attr( $package['id'] ); ?>">
													<input type="hidden" name="active" value="<?php echo $package['active'] ? '0' : '1'; ?>">
													<button type="submit" class="dak-row-menu-item<?php echo $package['active'] ? ' is-danger' : ''; ?>" role="menuitem"><?php echo esc_html( $package['active'] ? __( 'Deactivate', 'doctor-ak-portal' ) : __( 'Activate', 'doctor-ak-portal' ) ); ?></button>
												</form>
											</div>
										</details>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

	<?php elseif ( 'package' === $view ) : ?>

		<?php
		$dak_selected  = $package ? $package['test_ids'] : array();
		$dak_offers    = $package ? $package['offers'] : array();
		$dak_warnings  = isset( $warnings ) && is_array( $warnings ) ? $warnings : array( 'inactive' => array(), 'by_lab' => array() );
		$dak_lab_names = array();

		foreach ( $labs as $dak_lab ) {
			$dak_lab_names[ $dak_lab['id'] ] = $dak_lab['name'] . ( $dak_lab['active'] ? '' : ' (' . __( 'off', 'doctor-ak-portal' ) . ')' );
		}

		$dak_test_names = array_column( $tests, 'name', 'id' );

		/**
		 * One "Labs offering this package" row.
		 *
		 * @param string     $index Row index (or the template placeholder).
		 * @param array|null $offer The offering, or null for an empty row.
		 */
		$dak_offer_row = function ( $index, $offer ) use ( $dak_lab_names, $dak_warnings ) {
			$lab_id  = $offer ? (int) $offer['lab_id'] : 0;
			$missing = $lab_id && isset( $dak_warnings['by_lab'][ $lab_id ] ) ? $dak_warnings['by_lab'][ $lab_id ] : array();
			?>
			<tr data-offer-row>
				<td class="dak-lab-pack-col-lab" data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>">
					<select class="dak-lab-pack-control" name="offers[<?php echo esc_attr( $index ); ?>][lab_id]" data-offer-lab aria-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>">
						<option value=""><?php esc_html_e( '— Choose a lab —', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $dak_lab_names as $dak_id => $dak_name ) : ?>
							<option value="<?php echo esc_attr( $dak_id ); ?>"<?php selected( $lab_id, $dak_id ); ?>><?php echo esc_html( $dak_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<div class="dak-lab-admin-sub dak-lab-pack-info" data-offer-info aria-live="polite"></div>
					<?php if ( $missing ) : ?>
						<div class="dak-lab-pack-missing" data-offer-missing-server>
							<?php
							/* translators: %s: test names. */
							echo esc_html( sprintf( __( 'Warning: this lab doesn’t list %s in its prices.', 'doctor-ak-portal' ), implode( ', ', $missing ) ) );
							?>
						</div>
					<?php endif; ?>
				</td>
				<td data-label="<?php esc_attr_e( 'Price (Rs.)', 'doctor-ak-portal' ); ?>"><input type="number" class="dak-lab-pack-control" name="offers[<?php echo esc_attr( $index ); ?>][price]" min="1" step="1" data-offer-price value="<?php echo $offer ? esc_attr( (float) $offer['price'] ) : ''; ?>" placeholder="0" aria-label="<?php esc_attr_e( 'Price (Rs.)', 'doctor-ak-portal' ); ?>"></td>
				<td data-label="<?php esc_attr_e( 'Was (Rs.)', 'doctor-ak-portal' ); ?>"><input type="number" class="dak-lab-pack-control" name="offers[<?php echo esc_attr( $index ); ?>][original_price]" min="0" step="1" value="<?php echo $offer && $offer['original_price'] > 0 ? esc_attr( (float) $offer['original_price'] ) : ''; ?>" placeholder="<?php esc_attr_e( 'Optional', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Was price (Rs.)', 'doctor-ak-portal' ); ?>"></td>
				<td class="dak-lab-pack-col-check" data-label="<?php esc_attr_e( 'Home sampling', 'doctor-ak-portal' ); ?>"><input type="checkbox" name="offers[<?php echo esc_attr( $index ); ?>][home_sampling]" value="1"<?php checked( ! $offer || $offer['home_sampling'] ); ?> aria-label="<?php esc_attr_e( 'Home sampling', 'doctor-ak-portal' ); ?>"></td>
				<td class="dak-lab-pack-col-check" data-label="<?php esc_attr_e( 'Active', 'doctor-ak-portal' ); ?>"><input type="checkbox" name="offers[<?php echo esc_attr( $index ); ?>][active]" value="1"<?php checked( ! $offer || $offer['active'] ); ?> aria-label="<?php esc_attr_e( 'Active', 'doctor-ak-portal' ); ?>"></td>
				<td class="dak-col-actions"><button type="button" class="dak-lab-pack-remove" data-offer-remove aria-label="<?php esc_attr_e( 'Remove this lab', 'doctor-ak-portal' ); ?>" title="<?php esc_attr_e( 'Remove this lab', 'doctor-ak-portal' ); ?>">×</button></td>
			</tr>
			<?php
		};
		?>
		<script type="application/json" data-lab-pack-data><?php echo wp_json_encode( array( 'prices' => (object) $matrix, 'tests' => (object) $dak_test_names ), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		<form class="dak-form-card dak-form-card-padded dak-lab-form dak-lab-pack-form" method="post" action="<?php echo esc_url( $post_url ); ?>" data-lab-pack-form>
			<input type="hidden" name="action" value="<?php echo esc_attr( $actions['package'] ); ?>">
			<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<input type="hidden" name="id" value="<?php echo esc_attr( $package ? $package['id'] : 0 ); ?>">

			<div class="dak-lab-pack-formhead">
				<h2><?php echo esc_html( $package ? __( 'Edit package', 'doctor-ak-portal' ) : __( 'Add package', 'doctor-ak-portal' ) ); ?></h2>
				<p class="dak-lab-admin-sub"><?php esc_html_e( 'Set the package up once, then add each lab that offers it at its own price.', 'doctor-ak-portal' ); ?></p>
			</div>

			<?php if ( $package && $package['legacy'] ) : ?>
				<div class="dak-alert dak-alert-info" role="status"><?php esc_html_e( 'This package still uses the old one-lab setup. Saving it here moves its lab into “Labs offering this package” below (Packages → Migrate packages does this for all of them, and merges duplicates).', 'doctor-ak-portal' ); ?></div>
			<?php endif; ?>

			<?php if ( ! empty( $dak_warnings['inactive'] ) ) : ?>
				<div class="dak-alert dak-alert-error" role="alert">
					<?php
					/* translators: %s: test names. */
					echo esc_html( sprintf( __( 'Switched off in the test catalog: %s. The package still lists them and its prices haven’t been changed — remove them from the package or switch them back on.', 'doctor-ak-portal' ), implode( ', ', $dak_warnings['inactive'] ) ) );
					?>
				</div>
			<?php endif; ?>

			<section class="dak-lab-pack-section">
				<div class="dak-lab-pack-section-head">
					<div>
						<h3><?php esc_html_e( 'Package details', 'doctor-ak-portal' ); ?></h3>
						<p class="dak-lab-admin-sub"><?php esc_html_e( 'What patients see on the package card.', 'doctor-ak-portal' ); ?></p>
					</div>
				</div>

				<div class="dak-field-row">
					<div class="dak-field">
						<label for="dak-package-name"><?php esc_html_e( 'Package name', 'doctor-ak-portal' ); ?></label>
						<input type="text" id="dak-package-name" name="name" required value="<?php echo esc_attr( $package ? $package['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Full Body Checkup', 'doctor-ak-portal' ); ?>">
					</div>
					<div class="dak-field">
						<label for="dak-package-category"><?php esc_html_e( 'Category or who it’s for', 'doctor-ak-portal' ); ?> <span class="dak-optional"><?php esc_html_e( '(optional)', 'doctor-ak-portal' ); ?></span></label>
						<input type="text" id="dak-package-category" name="category" maxlength="60" value="<?php echo esc_attr( $package ? $package['category'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Women, Seniors, Diabetes', 'doctor-ak-portal' ); ?>">
					</div>
				</div>

				<div class="dak-field">
					<label for="dak-package-description"><?php esc_html_e( 'Short description', 'doctor-ak-portal' ); ?> <span class="dak-optional"><?php esc_html_e( '(optional)', 'doctor-ak-portal' ); ?></span></label>
					<textarea id="dak-package-description" name="description" rows="2" placeholder="<?php esc_attr_e( 'e.g. A yearly check of blood count, liver, kidneys and thyroid.', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $package ? $package['description'] : '' ); ?></textarea>
				</div>

				<label class="dak-lab-pack-switch">
					<input type="checkbox" name="active" value="1"<?php checked( ! $package || $package['active'] ); ?>>
					<span>
						<strong><?php esc_html_e( 'Active', 'doctor-ak-portal' ); ?></strong>
						<span class="dak-lab-admin-sub"><?php esc_html_e( 'Shown to patients, at the labs switched on below.', 'doctor-ak-portal' ); ?></span>
					</span>
				</label>
			</section>

			<section class="dak-lab-pack-section">
				<div class="dak-lab-pack-section-head">
					<div>
						<h3><?php esc_html_e( 'Tests in this package', 'doctor-ak-portal' ); ?></h3>
						<p class="dak-lab-admin-sub"><?php esc_html_e( 'Pick at least two from the test catalog.', 'doctor-ak-portal' ); ?></p>
					</div>
					<span class="dak-lab-pack-count" data-lab-pack-count aria-live="polite"></span>
				</div>

				<div class="dak-field dak-lab-pack-filter">
					<input type="search" placeholder="<?php esc_attr_e( 'Search tests…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search tests', 'doctor-ak-portal' ); ?>" oninput="var q=this.value.toLowerCase();this.form.querySelectorAll('[data-lab-price-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-lab-price-row').indexOf(q)===-1;});">
				</div>

				<div class="dak-lab-pack-tests-grid">
					<?php foreach ( $tests as $test ) : ?>
						<label class="dak-lab-pack-test<?php echo $test['active'] ? '' : ' is-off'; ?>" data-lab-price-row="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] ) ); ?>">
							<input type="checkbox" name="test_ids[]" value="<?php echo esc_attr( $test['id'] ); ?>"<?php checked( in_array( $test['id'], $dak_selected, true ) ); ?> data-lab-pack-test>
							<span><?php echo esc_html( $test['name'] ); ?><?php echo $test['active'] ? '' : ' <em>(' . esc_html__( 'switched off', 'doctor-ak-portal' ) . ')</em>'; ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="dak-lab-pack-section">
				<div class="dak-lab-pack-section-head">
					<div>
						<h3><?php esc_html_e( 'Labs offering this package', 'doctor-ak-portal' ); ?></h3>
						<p class="dak-lab-admin-sub"><?php esc_html_e( 'Each lab sells it at its own price. Choose a lab to see what the tests cost there separately, a suggested price, and any test it doesn’t list.', 'doctor-ak-portal' ); ?></p>
					</div>
				</div>

				<div class="dak-lab-pack-offers-wrap">
					<table class="dak-data-table dak-lab-pack-offers">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Price (Rs.)', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Was (Rs.)', 'doctor-ak-portal' ); ?></th>
								<th scope="col" class="dak-lab-pack-col-check"><?php esc_html_e( 'Home sampling', 'doctor-ak-portal' ); ?></th>
								<th scope="col" class="dak-lab-pack-col-check"><?php esc_html_e( 'Active', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Remove', 'doctor-ak-portal' ); ?></span></th>
							</tr>
						</thead>
						<tbody data-offer-rows>
							<?php
							foreach ( array_values( $dak_offers ) as $dak_i => $dak_offer ) {
								$dak_offer_row( (string) $dak_i, $dak_offer );
							}

							if ( ! $dak_offers ) {
								$dak_offer_row( '0', null );
							}
							?>
						</tbody>
					</table>
				</div>
				<template data-offer-template><?php $dak_offer_row( '__i__', null ); ?></template>
				<button type="button" class="dak-button dak-button-secondary dak-button-sm dak-lab-pack-add" data-offer-add><?php esc_html_e( '+ Add another lab', 'doctor-ak-portal' ); ?></button>
			</section>

			<div class="dak-lab-form-actions dak-lab-pack-footer">
				<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Save package', 'doctor-ak-portal' ); ?></button>
				<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['packages'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
				<?php if ( $package ) : ?>
					<details class="dak-row-menu dak-lab-pack-savedup">
						<summary class="dak-row-menu-toggle"><?php esc_html_e( 'Save & duplicate', 'doctor-ak-portal' ); ?></summary>
						<div class="dak-row-menu-panel" role="menu">
							<button type="submit" class="dak-row-menu-item" role="menuitem" name="then_duplicate" value="1"><?php esc_html_e( 'Save, then duplicate', 'doctor-ak-portal' ); ?></button>
							<button type="submit" class="dak-row-menu-item" role="menuitem" name="then_duplicate" value="2"><?php esc_html_e( 'Save, then duplicate with labs & prices', 'doctor-ak-portal' ); ?></button>
						</div>
					</details>
				<?php endif; ?>
			</div>
		</form>

	<?php elseif ( 'package_migrate' === $view ) : ?>

		<?php
		$dak_lab_name = function ( $lab_id ) use ( $labs ) {
			return isset( $labs[ $lab_id ] ) ? $labs[ $lab_id ]['name'] : sprintf( /* translators: %d: lab ID. */ __( 'Lab #%d (deleted)', 'doctor-ak-portal' ), $lab_id );
		};
		$dak_offer_text = function ( $package ) use ( $dak_lab_name, $dak_money ) {
			$out = array();

			foreach ( $package['offers'] as $offer ) {
				$out[] = $dak_lab_name( $offer['lab_id'] ) . ' · ' . $dak_money( $offer['price'] ) . ( $offer['original_price'] > 0 ? ' (' . __( 'was', 'doctor-ak-portal' ) . ' ' . $dak_money( $offer['original_price'] ) . ')' : '' );
			}

			return $out ? implode( '; ', $out ) : __( 'No lab', 'doctor-ak-portal' );
		};
		$dak_nothing = ! $plan['merge'] && ! $plan['singles'];
		?>
		<div class="dak-form-card dak-form-card-padded dak-lab-form dak-lab-pack-migrate">
			<h2><?php esc_html_e( 'Migrate packages', 'doctor-ak-portal' ); ?></h2>
			<p><?php esc_html_e( 'Nothing has changed yet. This is what “Run migration” will do:', 'doctor-ak-portal' ); ?></p>
			<ul class="dak-lab-pack-rules">
				<li><?php esc_html_e( 'Old one-lab packages with the same name and exactly the same tests become one package, with each of their labs as an offering at its current price. The oldest one (lowest ID) is kept; the others are marked as merged into it — not deleted. Packages already set up with several labs (or copied since) are left as they are.', 'doctor-ak-portal' ); ?></li>
				<li><?php esc_html_e( 'Every other package keeps its one lab, moved into “Labs offering this package” at the same price.', 'doctor-ak-portal' ); ?></li>
				<li><?php esc_html_e( 'Past bookings aren’t touched — they keep the package name, lab and price they were booked with. Carts and links to a merged package go to the package it was merged into.', 'doctor-ak-portal' ); ?></li>
			</ul>

			<?php if ( $dak_nothing && ! $plan['conflicts'] ) : ?>
				<div class="dak-alert dak-alert-success" role="status"><?php esc_html_e( 'All packages already use lab offerings and there’s nothing to merge.', 'doctor-ak-portal' ); ?></div>
			<?php endif; ?>

			<?php if ( $plan['merge'] ) : ?>
				<h3 class="dak-lab-form-sub"><?php echo esc_html( sprintf( /* translators: %d: number of groups. */ _n( 'Will be merged — %d group', 'Will be merged — %d groups', count( $plan['merge'] ), 'doctor-ak-portal' ), count( $plan['merge'] ) ) ); ?></h3>
				<div class="dak-data-table-wrap">
					<table class="dak-data-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Package', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Merging', 'doctor-ak-portal' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Becomes', 'doctor-ak-portal' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $plan['merge'] as $dak_group ) : ?>
								<tr>
									<td data-label="<?php esc_attr_e( 'Package', 'doctor-ak-portal' ); ?>">
										<strong><?php echo esc_html( $dak_group['name'] ); ?></strong>
										<br><span class="dak-lab-admin-sub"><?php echo esc_html( implode( ', ', array_map( function ( $test_id ) use ( $tests ) { return isset( $tests[ $test_id ] ) ? $tests[ $test_id ]['name'] : '#' . $test_id; }, $dak_group['test_ids'] ) ) ); ?></span>
									</td>
									<td data-label="<?php esc_attr_e( 'Merging', 'doctor-ak-portal' ); ?>">
										<ul class="dak-lab-pack-members">
											<?php foreach ( $dak_group['members'] as $dak_member ) : ?>
												<li>
													<?php echo esc_html( sprintf( '#%d', $dak_member['id'] ) ); ?>
													<?php echo esc_html( $dak_offer_text( $dak_member ) ); ?>
													<?php echo $dak_member['active'] ? '' : ' <span class="dak-status-pill dak-status-pill-is-neutral">' . esc_html__( 'Off', 'doctor-ak-portal' ) . '</span>'; ?>
													<?php echo $dak_member['id'] === $dak_group['keep_id'] ? ' <strong>' . esc_html__( '(kept)', 'doctor-ak-portal' ) . '</strong>' : ''; ?>
												</li>
											<?php endforeach; ?>
										</ul>
									</td>
									<td data-label="<?php esc_attr_e( 'Becomes', 'doctor-ak-portal' ); ?>">
										<?php
										$dak_all_offers = array();

										foreach ( $dak_group['members'] as $dak_member ) {
											$dak_all_offers = array_merge( $dak_all_offers, $dak_member['offers'] );
										}

										echo esc_html(
											sprintf(
												/* translators: 1: package ID, 2: number of labs. */
												_n( 'Package #%1$d offered by %2$d lab', 'Package #%1$d offered by %2$d labs', count( $dak_all_offers ), 'doctor-ak-portal' ),
												$dak_group['keep_id'],
												count( $dak_all_offers )
											)
										);
										?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<?php if ( $plan['conflicts'] ) : ?>
				<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Not merged — please sort these out by hand', 'doctor-ak-portal' ); ?></h3>
				<p class="dak-lab-admin-sub"><?php esc_html_e( 'These packages share a name and tests, but two of them are at the same lab, so it isn’t clear which price is right. Each keeps its own lab for now; edit them afterwards (remove the duplicate lab, then delete or switch off the extra package).', 'doctor-ak-portal' ); ?></p>
				<ul class="dak-lab-pack-members">
					<?php foreach ( $plan['conflicts'] as $dak_group ) : ?>
						<li>
							<strong><?php echo esc_html( $dak_group['name'] ); ?></strong> —
							<?php
							/* translators: %s: lab names. */
							echo esc_html( sprintf( __( 'same lab twice: %s', 'doctor-ak-portal' ), implode( ', ', array_map( $dak_lab_name, $dak_group['labs'] ) ) ) );
							?>
							<ul>
								<?php foreach ( $dak_group['members'] as $dak_member ) : ?>
									<li><a href="<?php echo esc_url( add_query_arg( array( 'view' => 'package', 'id' => $dak_member['id'] ), $urls['packages'] ) ); ?>"><?php echo esc_html( sprintf( '#%d', $dak_member['id'] ) ); ?></a> <?php echo esc_html( $dak_offer_text( $dak_member ) ); ?></li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( $plan['singles'] ) : ?>
				<details class="dak-lab-pack-singles">
					<summary><?php echo esc_html( sprintf( /* translators: %d: number of packages. */ _n( '%d package keeps its one lab as an offering', '%d packages keep their one lab as an offering', count( $plan['singles'] ), 'doctor-ak-portal' ), count( $plan['singles'] ) ) ); ?></summary>
					<ul class="dak-lab-pack-members">
						<?php foreach ( $plan['singles'] as $dak_member ) : ?>
							<li><?php echo esc_html( sprintf( '#%d %s — %s', $dak_member['id'], $dak_member['name'], $dak_offer_text( $dak_member ) ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>

			<?php if ( ! $dak_nothing ) : ?>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-pack-run">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['package_migrate'] ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<label class="dak-lab-check">
						<input type="checkbox" name="confirm" value="1" required>
						<span><?php esc_html_e( 'I’ve checked the list above.', 'doctor-ak-portal' ); ?></span>
					</label>
					<div class="dak-lab-form-actions">
						<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Run migration', 'doctor-ak-portal' ); ?></button>
						<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['packages'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
					</div>
				</form>
			<?php else : ?>
				<p><a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['packages'] ); ?>"><?php esc_html_e( 'Back to packages', 'doctor-ak-portal' ); ?></a></p>
			<?php endif; ?>
		</div>

	<?php elseif ( 'prices' === $view ) : ?>
		<?php
		$import      = isset( $import ) && is_array( $import ) ? $import : null;
		$import_step = isset( $import_step ) ? $import_step : 'map';
		$dak_plan    = $import && ! empty( $import['plan'] ) && 'preview' === $import_step ? $import['plan'] : null;
		$dak_labs_by = array_column( $labs, null, 'id' );
		?>

		<div class="dak-lab-csv">
			<section class="dak-form-card dak-form-card-padded">
				<h2><?php esc_html_e( 'Import a price list', 'doctor-ak-portal' ); ?></h2>
				<p class="dak-field-hint"><?php esc_html_e( 'Upload the lab’s own file — CSV or Excel (.xlsx), with its own column headings. Choose the lab it’s for, and the file doesn’t need a lab column. You’ll match the columns and check every change before anything is saved; nothing missing from the file is deleted.', 'doctor-ak-portal' ); ?></p>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" enctype="multipart/form-data" class="dak-lab-csv-upload">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_upload'] ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<div class="dak-field">
						<label for="dak-csv-lab"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></label>
						<select id="dak-csv-lab" name="lab_id" aria-describedby="dak-csv-lab-help">
							<option value="0"><?php esc_html_e( '— Several labs: use the file’s lab column —', 'doctor-ak-portal' ); ?></option>
							<?php foreach ( $labs as $dak_lab ) : ?>
								<option value="<?php echo esc_attr( $dak_lab['id'] ); ?>"<?php selected( $import ? (int) $import['lab_id'] : 0, (int) $dak_lab['id'] ); ?>><?php echo esc_html( $dak_lab['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<small id="dak-csv-lab-help"><?php esc_html_e( 'Every row is imported for this lab. Leave it on “Several labs” only if the file has a column with each row’s lab (its name or slug).', 'doctor-ak-portal' ); ?></small>
					</div>
					<div class="dak-field">
						<label for="dak-csv-file"><?php esc_html_e( 'File', 'doctor-ak-portal' ); ?></label>
						<input type="file" id="dak-csv-file" name="csv" accept=".csv,.xlsx,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
					</div>
					<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Read file', 'doctor-ak-portal' ); ?></button>
				</form>

				<details class="dak-lab-csv-help">
					<summary><?php esc_html_e( 'What the file can contain', 'doctor-ak-portal' ); ?></summary>
					<ul>
						<li><?php esc_html_e( 'Needed: a test name and a price on every row (any headings — e.g. “Test Name”, “Investigation”, “Rate”, “Charges”). Prices like “Rs. 1,500/-” are fine.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Optional: original price / MRP (shown struck through), category, other names, sample type, report time, preparation, description / what it’s for, home sampling and active (yes/no).', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Tests are matched by name or other names (aliases). A test we don’t have yet can be added, matched to one we have, or skipped — you choose in the preview. A new category is listed for you to confirm.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'An existing test’s details are only filled in where empty — your catalog text is never overwritten.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Files: CSV (UTF-8, with or without BOM; Excel’s “Unicode text” too) or Excel .xlsx (the first sheet). Title rows above the headings are skipped.', 'doctor-ak-portal' ); ?></li>
						<li><?php esc_html_e( 'Health package prices (optional): a row with type “package”, the package name, the lab, price, original price and active sets that lab’s price for the package (adding the lab to it if it isn’t there yet). The package itself — its name and tests — must already exist in Packages; rows for unknown packages are skipped and listed. Leave type empty or “test” for test rows.', 'doctor-ak-portal' ); ?></li>
						<?php if ( ! empty( $labs ) ) : ?>
							<li><?php esc_html_e( 'Lab names / slugs for a lab column:', 'doctor-ak-portal' ); ?> <?php echo esc_html( implode( ', ', array_map( function ( $dak_l ) { return $dak_l['name'] . ' (' . $dak_l['slug'] . ')'; }, $labs ) ) ); ?></li>
						<?php endif; ?>
					</ul>
				</details>
			</section>

			<section class="dak-form-card dak-form-card-padded">
				<h2><?php esc_html_e( 'Template and export', 'doctor-ak-portal' ); ?></h2>
				<p class="dak-field-hint"><?php esc_html_e( 'The template has every column we read, with example rows (three tests and one health package row). The export is every lab’s current test and package prices in the same format — edit it in Excel or Google Sheets and import it back.', 'doctor-ak-portal' ); ?></p>
				<p class="dak-field-hint"><code><?php echo esc_html( implode( ', ', \DoctorAKPortal\Includes\Lab_Price_Csv::COLUMNS ) ); ?></code></p>
				<div class="dak-lab-csv-downloads">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_template'] ); ?>">
						<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
						<button type="submit" class="dak-button dak-button-secondary"><?php esc_html_e( 'Download template', 'doctor-ak-portal' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( $post_url ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_export'] ); ?>">
						<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
						<button type="submit" class="dak-button dak-button-secondary"><?php esc_html_e( 'Export current prices', 'doctor-ak-portal' ); ?></button>
					</form>
				</div>
			</section>
		</div>

		<?php if ( $import && ! $dak_plan ) : ?>
			<?php // Step 2: which column is which. ?>
			<section class="dak-form-card dak-form-card-padded dak-lab-csv-preview">
				<h2><?php esc_html_e( 'Match the columns', 'doctor-ak-portal' ); ?></h2>
				<p class="dak-field-hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: file name, 2: number of rows, 3: lab name or "the lab column". */
							__( '%1$s — %2$d rows, for %3$s. We’ve guessed what each column is (and remember your choices for this lab next time). Check them, then continue to the preview.', 'doctor-ak-portal' ),
							$import['file'],
							count( $import['rows'] ),
							$import['lab_id'] && isset( $dak_labs_by[ $import['lab_id'] ] ) ? $dak_labs_by[ $import['lab_id'] ]['name'] : __( 'the lab named on each row', 'doctor-ak-portal' )
						)
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_map'] ); ?>">
					<input type="hidden" name="import" value="<?php echo esc_attr( $key ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<div class="dak-data-table-wrap">
						<table class="dak-data-table dak-lab-csv-map">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Column in the file', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Example', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Import as', 'doctor-ak-portal' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php $dak_sample = array_slice( $import['rows'], 0, 3 ); ?>
								<?php foreach ( $import['headers'] as $dak_col => $dak_heading ) : ?>
									<?php
									$dak_examples = array_filter(
										array_map(
											function ( $dak_r ) use ( $dak_col ) {
												return isset( $dak_r[ $dak_col ] ) ? trim( (string) $dak_r[ $dak_col ] ) : '';
											},
											$dak_sample
										),
										'strlen'
									);
									?>
									<tr>
										<th scope="row" data-label="<?php esc_attr_e( 'Column', 'doctor-ak-portal' ); ?>"><?php echo esc_html( '' !== $dak_heading ? $dak_heading : sprintf( /* translators: %d: column number. */ __( 'Column %d', 'doctor-ak-portal' ), $dak_col + 1 ) ); ?></th>
										<td data-label="<?php esc_attr_e( 'Example', 'doctor-ak-portal' ); ?>" class="dak-lab-admin-sub"><?php echo esc_html( mb_strimwidth( implode( ' · ', $dak_examples ), 0, 80, '…' ) ); ?></td>
										<td data-label="<?php esc_attr_e( 'Import as', 'doctor-ak-portal' ); ?>">
											<select name="map[<?php echo esc_attr( $dak_col ); ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: column heading. */ __( 'Import “%s” as', 'doctor-ak-portal' ), $dak_heading ) ); ?>">
												<?php foreach ( $fields as $dak_field => $dak_field_label ) : ?>
													<?php if ( 'lab' === $dak_field && $import['lab_id'] ) { continue; } ?>
													<option value="<?php echo esc_attr( $dak_field ); ?>"<?php selected( isset( $import['mapping'][ $dak_col ] ) ? $import['mapping'][ $dak_col ] : '', $dak_field ); ?>><?php echo esc_html( $dak_field_label ); ?></option>
												<?php endforeach; ?>
											</select>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<div class="dak-lab-form-actions">
						<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Continue to preview', 'doctor-ak-portal' ); ?></button>
						<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['prices'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
					</div>
				</form>
			</section>
		<?php elseif ( $dak_plan ) : ?>
			<?php
			// Step 3: the preview.
			$dak_c       = $dak_plan['counts'];
			$dak_changes = array_values(
				array_filter(
					$dak_plan['rows'],
					function ( $row ) {
						return 'unchanged' !== $row['change'];
					}
				)
			);
			$dak_pack_rows    = isset( $dak_plan['package_rows'] ) ? $dak_plan['package_rows'] : array();
			$dak_pack_changes = array_values(
				array_filter(
					$dak_pack_rows,
					function ( $row ) {
						return 'unchanged' !== $row['change'];
					}
				)
			);
			$dak_err_groups = array();

			foreach ( $dak_plan['errors'] as $dak_err ) {
				$dak_err_groups[ $dak_err['code'] ] = isset( $dak_err_groups[ $dak_err['code'] ] ) ? $dak_err_groups[ $dak_err['code'] ] + 1 : 1;
			}

			$dak_err_labels = array(
				'lab'       => __( 'lab not recognised', 'doctor-ak-portal' ),
				'test'      => __( 'no test name', 'doctor-ak-portal' ),
				'price'     => __( 'price missing or not a number', 'doctor-ak-portal' ),
				'duplicate' => __( 'repeated rows', 'doctor-ak-portal' ),
				'package'   => __( 'package not found', 'doctor-ak-portal' ),
			);
			?>
			<section class="dak-form-card dak-form-card-padded dak-lab-csv-preview">
				<h2><?php esc_html_e( 'Check and import', 'doctor-ak-portal' ); ?></h2>
				<ul class="dak-lab-csv-counts">
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['added'] ) ); ?></strong> <?php esc_html_e( 'new prices', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['updated'] ) ); ?></strong> <?php esc_html_e( 'price changes', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['unchanged'] ) ); ?></strong> <?php esc_html_e( 'unchanged', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['new_tests'] ) ); ?></strong> <?php esc_html_e( 'tests not in the catalog', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['new_categories'] ) ); ?></strong> <?php esc_html_e( 'new categories', 'doctor-ak-portal' ); ?></li>
					<?php if ( $dak_pack_rows ) : ?>
						<li><strong><?php echo esc_html( number_format_i18n( count( $dak_pack_changes ) ) ); ?></strong> <?php esc_html_e( 'package prices to add or change', 'doctor-ak-portal' ); ?></li>
					<?php endif; ?>
					<li class="<?php echo $dak_c['errors'] > 0 ? 'has-errors' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $dak_c['errors'] ) ); ?></strong> <?php esc_html_e( 'rows will be skipped', 'doctor-ak-portal' ); ?></li>
				</ul>
				<p class="dak-field-hint"><a href="<?php echo esc_url( add_query_arg( 'import', $key, $urls['prices'] ) ); ?>"><?php esc_html_e( '← Change the column matching', 'doctor-ak-portal' ); ?></a></p>

				<form method="post" action="<?php echo esc_url( $post_url ); ?>" id="dak-csv-apply">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_apply'] ); ?>">
					<input type="hidden" name="import" value="<?php echo esc_attr( $key ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>

					<?php if ( ! empty( $dak_plan['new_categories'] ) ) : ?>
						<fieldset class="dak-lab-csv-block">
							<legend><?php esc_html_e( 'New categories', 'doctor-ak-portal' ); ?></legend>
							<p class="dak-field-hint"><?php esc_html_e( 'These categories aren’t in the list yet. Ticked ones are created; untick one to import its tests without a category.', 'doctor-ak-portal' ); ?></p>
							<?php foreach ( $dak_plan['new_categories'] as $dak_slug => $dak_label ) : ?>
								<label class="dak-lab-check">
									<input type="hidden" name="new_category[<?php echo esc_attr( $dak_slug ); ?>]" value="0">
									<input type="checkbox" name="new_category[<?php echo esc_attr( $dak_slug ); ?>]" value="1" checked>
									<span><?php echo esc_html( $dak_label ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
					<?php endif; ?>

					<?php if ( ! empty( $dak_plan['new_tests'] ) ) : ?>
						<fieldset class="dak-lab-csv-block">
							<legend><?php esc_html_e( 'Tests not in the catalog', 'doctor-ak-portal' ); ?></legend>
							<p class="dak-field-hint"><?php esc_html_e( 'No test with these names (or other names) yet. Add each as a new test, match it to a test we already have (if it’s the same test under another name), or skip it.', 'doctor-ak-portal' ); ?></p>
							<div class="dak-data-table-wrap">
								<table class="dak-data-table">
									<thead>
										<tr>
											<th scope="col"><?php esc_html_e( 'Name in the file', 'doctor-ak-portal' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Rows', 'doctor-ak-portal' ); ?></th>
											<th scope="col"><?php esc_html_e( 'What to do', 'doctor-ak-portal' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( array_slice( $dak_plan['new_tests'], 0, 300, true ) as $dak_tkey => $dak_new ) : ?>
											<tr>
												<th scope="row" data-label="<?php esc_attr_e( 'Name', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_new['name'] ); ?><span class="dak-lab-admin-sub"> · <?php echo esc_html( implode( ', ', $dak_new['labs'] ) ); ?></span></th>
												<td data-label="<?php esc_attr_e( 'Rows', 'doctor-ak-portal' ); ?>"><?php echo esc_html( number_format_i18n( $dak_new['rows'] ) ); ?></td>
												<td data-label="<?php esc_attr_e( 'What to do', 'doctor-ak-portal' ); ?>">
													<select name="new_test[<?php echo esc_attr( $dak_tkey ); ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'What to do with “%s”', 'doctor-ak-portal' ), $dak_new['name'] ) ); ?>">
														<option value="create"><?php esc_html_e( 'Create new test', 'doctor-ak-portal' ); ?></option>
														<?php foreach ( $dak_new['suggestions'] as $dak_sug ) : ?>
															<option value="<?php echo esc_attr( 'match:' . $dak_sug['id'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: existing test name. */ __( 'Same as “%s”', 'doctor-ak-portal' ), $dak_sug['name'] ) ); ?></option>
														<?php endforeach; ?>
														<option value="skip"><?php esc_html_e( 'Skip (don’t import)', 'doctor-ak-portal' ); ?></option>
													</select>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
							<?php if ( count( $dak_plan['new_tests'] ) > 300 ) : ?>
								<p class="dak-field-hint"><?php echo esc_html( sprintf( /* translators: %d: count. */ __( '…and %d more, which will be created as new tests.', 'doctor-ak-portal' ), count( $dak_plan['new_tests'] ) - 300 ) ); ?></p>
							<?php endif; ?>
						</fieldset>
					<?php endif; ?>
				</form>

				<?php if ( ! empty( $dak_plan['errors'] ) ) : ?>
					<div class="dak-lab-csv-block dak-lab-csv-errors">
						<h3><?php esc_html_e( 'Rows that will be skipped', 'doctor-ak-portal' ); ?></h3>
						<p class="dak-field-hint">
							<?php
							echo esc_html(
								implode(
									' · ',
									array_map(
										function ( $dak_code, $dak_n ) use ( $dak_err_labels ) {
											return $dak_n . ' ' . ( isset( $dak_err_labels[ $dak_code ] ) ? $dak_err_labels[ $dak_code ] : $dak_code );
										},
										array_keys( $dak_err_groups ),
										$dak_err_groups
									)
								)
							);
							?>
							— <?php esc_html_e( 'fix them in the file and import it again (rows already imported are simply left unchanged), or change the column matching above.', 'doctor-ak-portal' ); ?>
						</p>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-csv-skipped-dl">
							<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_skipped'] ); ?>">
							<input type="hidden" name="import" value="<?php echo esc_attr( $key ); ?>">
							<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
							<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Download skipped rows (CSV)', 'doctor-ak-portal' ); ?></button>
						</form>
						<div class="dak-data-table-wrap">
							<table class="dak-data-table">
								<thead>
									<tr>
										<th scope="col"><?php esc_html_e( 'Line', 'doctor-ak-portal' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Why it’s skipped', 'doctor-ak-portal' ); ?></th>
										<th scope="col"><?php esc_html_e( 'How to fix it', 'doctor-ak-portal' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( array_slice( $dak_plan['errors'], 0, 200 ) as $dak_err ) : ?>
										<tr>
											<td data-label="<?php esc_attr_e( 'Line', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_err['line'] ); ?></td>
											<td data-label="<?php esc_attr_e( 'Why', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_err['message'] ); ?></td>
											<td data-label="<?php esc_attr_e( 'Fix', 'doctor-ak-portal' ); ?>" class="dak-lab-admin-sub"><?php echo esc_html( $dak_err['fix'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<?php if ( count( $dak_plan['errors'] ) > 200 ) : ?>
							<p class="dak-field-hint"><?php echo esc_html( sprintf( /* translators: %d: rows not shown. */ __( '…and %d more — download the skipped rows to see them all.', 'doctor-ak-portal' ), count( $dak_plan['errors'] ) - 200 ) ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $dak_changes ) ) : ?>
					<h3><?php esc_html_e( 'Price changes', 'doctor-ak-portal' ); ?></h3>
					<div class="dak-data-table-wrap">
						<table class="dak-data-table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Line', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Test', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Price', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Change', 'doctor-ak-portal' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_slice( $dak_changes, 0, 100 ) as $dak_row ) : ?>
									<tr>
										<td data-label="<?php esc_attr_e( 'Line', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['line'] ); ?></td>
										<td data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['lab_name'] ); ?></td>
										<td data-label="<?php esc_attr_e( 'Test', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['test_name'] ); ?><?php echo $dak_row['test_id'] ? '' : ' <span class="dak-status-pill dak-status-pill-is-pending">' . esc_html__( 'Not in catalog', 'doctor-ak-portal' ) . '</span>'; ?></td>
										<td data-label="<?php esc_attr_e( 'Price', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_money( $dak_row['price'] ) ); ?><?php echo $dak_row['original_price'] > 0 ? ' <s class="dak-lab-admin-sub">' . esc_html( $dak_money( $dak_row['original_price'] ) ) . '</s>' : ''; ?></td>
										<td data-label="<?php esc_attr_e( 'Change', 'doctor-ak-portal' ); ?>"><?php echo esc_html( 'added' === $dak_row['change'] ? __( 'New', 'doctor-ak-portal' ) : __( 'Update', 'doctor-ak-portal' ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php if ( count( $dak_changes ) > 100 ) : ?>
						<p class="dak-field-hint"><?php echo esc_html( sprintf( /* translators: %d: rows not shown. */ __( '…and %d more.', 'doctor-ak-portal' ), count( $dak_changes ) - 100 ) ); ?></p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( ! empty( $dak_pack_changes ) ) : ?>
					<h3><?php esc_html_e( 'Health package prices', 'doctor-ak-portal' ); ?></h3>
					<div class="dak-data-table-wrap">
						<table class="dak-data-table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Line', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Package', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Price', 'doctor-ak-portal' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Change', 'doctor-ak-portal' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_slice( $dak_pack_changes, 0, 100 ) as $dak_row ) : ?>
									<tr>
										<td data-label="<?php esc_attr_e( 'Line', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['line'] ); ?></td>
										<td data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['lab_name'] ); ?></td>
										<td data-label="<?php esc_attr_e( 'Package', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['package_name'] ); ?><?php echo $dak_row['active'] ? '' : ' <span class="dak-status-pill dak-status-pill-is-neutral">' . esc_html__( 'Off', 'doctor-ak-portal' ) . '</span>'; ?></td>
										<td data-label="<?php esc_attr_e( 'Price', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_money( $dak_row['price'] ) ); ?><?php echo $dak_row['original_price'] > 0 ? ' <s class="dak-lab-admin-sub">' . esc_html( $dak_money( $dak_row['original_price'] ) ) . '</s>' : ''; ?></td>
										<td data-label="<?php esc_attr_e( 'Change', 'doctor-ak-portal' ); ?>"><?php echo esc_html( 'added' === $dak_row['change'] ? __( 'Lab added to package', 'doctor-ak-portal' ) : __( 'Update', 'doctor-ak-portal' ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

				<div class="dak-lab-form-actions">
					<button type="submit" form="dak-csv-apply" class="dak-button dak-button-primary"<?php disabled( empty( $dak_changes ) && empty( $dak_pack_changes ) && 0 === $dak_c['new_tests'] && 0 === $dak_c['new_categories'] ); ?>><?php esc_html_e( 'Import', 'doctor-ak-portal' ); ?></button>
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['prices'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
				</div>
			</section>
		<?php elseif ( '' !== $key ) : ?>
			<div class="dak-alert dak-alert-error" role="alert"><?php esc_html_e( 'That import has expired. Please upload the file again.', 'doctor-ak-portal' ); ?></div>
		<?php endif; ?>

	<?php elseif ( 'reviews' === $view ) : ?>

		<p class="dak-field-hint"><?php esc_html_e( 'Patients can rate a lab once their sample has been collected — one review per booking, shown on the lab’s page and in the lab comparison as “Verified patient”. Hide a review that breaks your rules; it stops counting towards the lab’s rating.', 'doctor-ak-portal' ); ?></p>

		<nav class="dak-lab-status-tabs" aria-label="<?php esc_attr_e( 'Review status', 'doctor-ak-portal' ); ?>">
			<?php foreach ( array( '' => __( 'All', 'doctor-ak-portal' ) ) + $review_statuses as $dak_slug => $dak_label ) : ?>
				<a class="dak-lab-status-tab<?php echo $dak_slug === $review_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( '' === $dak_slug ? $urls['reviews'] : add_query_arg( 'rstatus', $dak_slug, $urls['reviews'] ) ); ?>"<?php echo $dak_slug === $review_status ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $dak_label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php if ( empty( $reviews ) ) : ?>
			<p class="dak-empty-state"><?php esc_html_e( 'No lab reviews yet.', 'doctor-ak-portal' ); ?></p>
		<?php else : ?>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rating', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Comment', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Patient', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $reviews as $dak_review ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>"><strong><?php echo esc_html( $dak_review['lab_name'] ); ?></strong><br><span class="dak-lab-admin-sub"><?php echo esc_html( $dak_review['booking'] . ' · ' . date_i18n( get_option( 'date_format' ), strtotime( $dak_review['created_at'] ) ) ); ?></span></td>
								<td data-label="<?php esc_attr_e( 'Rating', 'doctor-ak-portal' ); ?>"><span class="dak-lab-admin-stars" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: stars. */ _n( '%d star', '%d stars', $dak_review['rating'], 'doctor-ak-portal' ), $dak_review['rating'] ) ); ?>"><?php echo esc_html( str_repeat( '★', $dak_review['rating'] ) . str_repeat( '☆', 5 - $dak_review['rating'] ) ); ?></span></td>
								<td data-label="<?php esc_attr_e( 'Comment', 'doctor-ak-portal' ); ?>"><?php echo '' !== $dak_review['comment'] ? esc_html( $dak_review['comment'] ) : '—'; ?></td>
								<td data-label="<?php esc_attr_e( 'Patient', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_review['patient_name'] ); ?></td>
								<td data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo 'published' === $dak_review['status'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( isset( $review_statuses[ $dak_review['status'] ] ) ? $review_statuses[ $dak_review['status'] ] : $dak_review['status'] ); ?></span></td>
								<td class="dak-col-actions">
									<form method="post" action="<?php echo esc_url( $post_url ); ?>">
										<input type="hidden" name="action" value="<?php echo esc_attr( $actions['review'] ); ?>">
										<input type="hidden" name="review_id" value="<?php echo esc_attr( $dak_review['id'] ); ?>">
										<input type="hidden" name="status" value="<?php echo esc_attr( 'published' === $dak_review['status'] ? 'hidden' : 'published' ); ?>">
										<input type="hidden" name="return_rstatus" value="<?php echo esc_attr( $review_status ); ?>">
										<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
										<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php echo esc_html( 'published' === $dak_review['status'] ? __( 'Hide', 'doctor-ak-portal' ) : __( 'Show again', 'doctor-ak-portal' ) ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

	<?php endif; ?>
</div>

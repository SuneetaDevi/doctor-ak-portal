<?php
/**
 * Template: Dashboard → Lab Tests (Admin_Labs::section_html()).
 *
 * Views: orders (default — booked tests to collect, results to upload),
 * labs (partner labs) and lab (add/edit a lab and its price for each test),
 * tests (the catalog doctors pick from) and test (add/edit a test).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string $view         'orders' | 'labs' | 'lab' | 'tests' | 'test' | 'packages' | 'package' | 'prices'.
 * @var string $notice       Success notice slug, or ''.
 * @var string $error        Error message, or ''.
 * @var string $detail       Extra text for the success notice, or ''.
 * @var string $nonce_action Nonce action for every form.
 * @var string $post_url     admin-post.php URL.
 * @var array  $urls         { orders, labs, tests, packages, prices } view URLs.
 * @var array  $actions      { order, upload, lab, test, package, categories, csv_export, csv_upload, csv_apply, demo } admin-post actions.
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
	'cancelled'  => __( 'Order cancelled.', 'doctor-ak-portal' ),
	'uploaded'   => __( 'Results uploaded. The patient and doctor have been notified.', 'doctor-ak-portal' ),
	'lab_saved'  => __( 'Lab saved.', 'doctor-ak-portal' ),
	'test_saved' => __( 'Test saved.', 'doctor-ak-portal' ),
	'package_saved'    => __( 'Package saved.', 'doctor-ak-portal' ),
	'categories_saved' => __( 'Categories saved.', 'doctor-ak-portal' ),
	'csv_preview'      => __( 'File read. Check the changes below, then import.', 'doctor-ak-portal' ),
	'csv_imported'     => __( 'Prices imported.', 'doctor-ak-portal' ),
	'demo_installed'   => __( 'Demo data installed.', 'doctor-ak-portal' ),
	'demo_removed'     => __( 'Demo data removed.', 'doctor-ak-portal' ),
);
$detail = isset( $detail ) ? (string) $detail : '';

$dak_nonce = wp_create_nonce( $nonce_action );
$dak_money = function ( $amount ) {
	return 'PKR ' . number_format_i18n( (float) $amount );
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
	'prices'   => 'prices',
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
		<?php endif; ?>
	</div>

	<nav class="dak-tabs dak-admin-labs-views" aria-label="<?php esc_attr_e( 'Lab Tests sections', 'doctor-ak-portal' ); ?>">
		<a class="dak-tab<?php echo 'orders' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['orders'] ); ?>"<?php echo 'orders' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Orders', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'labs' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['labs'] ); ?>"<?php echo 'labs' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Partner labs & prices', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'tests' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['tests'] ); ?>"<?php echo 'tests' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Test catalog', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'packages' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['packages'] ); ?>"<?php echo 'packages' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Packages', 'doctor-ak-portal' ); ?></a>
		<a class="dak-tab<?php echo 'prices' === $dak_section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $urls['prices'] ); ?>"<?php echo 'prices' === $dak_section ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Prices (CSV)', 'doctor-ak-portal' ); ?></a>
	</nav>

	<?php if ( '' !== $error ) : ?>
		<div class="dak-alert dak-alert-error" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php elseif ( isset( $dak_notices[ $notice ] ) ) : ?>
		<div class="dak-alert dak-alert-success" role="status"><?php echo esc_html( trim( $dak_notices[ $notice ] . ' ' . $detail ) ); ?></div>
	<?php endif; ?>

	<?php if ( 'orders' === $view ) : ?>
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
				<a class="dak-lab-status-tab<?php echo $dak_slug === $status ? ' is-active' : ''; ?><?php echo 'booked' === $dak_slug && $dak_count > 0 ? ' has-work' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $dak_slug, $urls['orders'] ) ); ?>"<?php echo $dak_slug === $status ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $dak_label ); ?>
					<span><?php echo esc_html( number_format_i18n( $dak_count ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<form class="dak-lab-search" method="get" action="<?php echo esc_url( $urls['orders'] ); ?>">
			<?php foreach ( wp_parse_args( wp_parse_url( $urls['orders'], PHP_URL_QUERY ) ) as $dak_key => $dak_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $dak_key ); ?>" value="<?php echo esc_attr( $dak_value ); ?>">
			<?php endforeach; ?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
			<input type="search" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search patient name or phone…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search patient name or phone', 'doctor-ak-portal' ); ?>">
			<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Search', 'doctor-ak-portal' ); ?></button>
		</form>

		<?php if ( empty( $orders ) ) : ?>
			<p class="dak-empty-state">
				<?php
				echo esc_html(
					'booked' === $status && '' === $search
						? __( 'No samples waiting to be collected.', 'doctor-ak-portal' )
						: __( 'No lab orders here.', 'doctor-ak-portal' )
				);
				?>
			</p>
		<?php endif; ?>

		<div class="dak-lab-admin-orders">
			<?php foreach ( $orders as $order ) : ?>
				<?php
				$dak_hidden = function () use ( $order, $status, $search, $dak_nonce ) {
					return '<input type="hidden" name="_wpnonce" value="' . esc_attr( $dak_nonce ) . '">'
						. '<input type="hidden" name="order_id" value="' . esc_attr( $order['id'] ) . '">'
						. '<input type="hidden" name="return_status" value="' . esc_attr( $status ) . '">'
						. '<input type="hidden" name="return_search" value="' . esc_attr( $search ) . '">';
				};
				?>
				<article class="dak-lab-admin-order is-<?php echo esc_attr( $order['status'] ); ?>">
					<div class="dak-lab-admin-col dak-lab-admin-who">
						<strong><?php echo esc_html( $order['patient_name'] ); ?></strong>
						<?php $dak_order_phone = '' !== $order['phone'] ? $order['phone'] : $order['patient_phone']; ?>
						<?php if ( '' !== $dak_order_phone ) : ?>
							<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_order_phone ) ); ?>"><?php echo esc_html( $dak_order_phone ); ?></a>
						<?php endif; ?>
						<span class="dak-lab-admin-sub">
							<?php
							echo esc_html(
								'' !== $order['booking_ref']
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
									) )
							);
							?>
						</span>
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
							<span class="dak-status-pill <?php echo $order['is_paid'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-pending'; ?>"><?php echo esc_html( $order['is_paid'] ? __( 'Paid', 'doctor-ak-portal' ) : __( 'Pay at collection', 'doctor-ak-portal' ) ); ?></span>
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

						<?php if ( $order['total'] > 0 && ! $order['is_paid'] && Lab_Orders::STATUS_CANCELLED !== $order['status'] ) : ?>
							<form method="post" action="<?php echo esc_url( $post_url ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( $actions['order'] ); ?>">
								<input type="hidden" name="do" value="paid">
								<?php echo $dak_hidden(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?>
								<button type="submit" class="dak-button dak-button-secondary dak-button-sm"><?php esc_html_e( 'Mark paid', 'doctor-ak-portal' ); ?></button>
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
							<th scope="col"><?php esc_html_e( 'Discount', 'doctor-ak-portal' ); ?></th>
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
											<br><span class="dak-lab-admin-sub"><?php echo esc_html( sprintf( /* translators: %s: lab slug used in CSV files. */ __( 'Slug (for CSV): %s', 'doctor-ak-portal' ), $lab['slug'] ) ); ?></span>
										</span>
									</span>
								</td>
								<td data-label="<?php esc_attr_e( 'Tests priced', 'doctor-ak-portal' ); ?>"><?php echo esc_html( number_format_i18n( isset( $offered[ $lab['id'] ] ) ? $offered[ $lab['id'] ] : 0 ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Discount', 'doctor-ak-portal' ); ?>"><?php echo ! empty( $discounts[ $lab['id'] ] ) ? esc_html( sprintf( /* translators: %d: percent. */ __( 'Up to %d%% off', 'doctor-ak-portal' ), $discounts[ $lab['id'] ] ) ) : '—'; ?></td>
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
		$dak_centres[] = array( 'id' => 0, 'name' => '', 'area' => '', 'address' => '', 'phone' => '' );
		$dak_centres[] = array( 'id' => 0, 'name' => '', 'area' => '', 'address' => '', 'phone' => '' );
		$dak_days_set  = $lab ? $lab['open_days'] : array( 1, 2, 3, 4, 5, 6 );
		$dak_win_set   = $lab ? $lab['time_windows'] : array_keys( $time_windows );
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
					<input type="text" id="dak-lab-city" name="city" value="<?php echo esc_attr( $lab ? $lab['city'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Karachi', 'doctor-ak-portal' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-lab-areas"><?php esc_html_e( 'Areas served (comma separated)', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-lab-areas" name="areas" value="<?php echo esc_attr( $lab ? implode( ', ', $lab['areas'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Clifton, DHA, Saddar', 'doctor-ak-portal' ); ?>">
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-lab-address"><?php esc_html_e( 'Main address', 'doctor-ak-portal' ); ?></label>
				<input type="text" id="dak-lab-address" name="address" value="<?php echo esc_attr( $lab ? $lab['address'] : '' ); ?>">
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

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Booking days and times', 'doctor-ak-portal' ); ?></h3>
			<fieldset class="dak-lab-choices">
				<legend><?php esc_html_e( 'Open days', 'doctor-ak-portal' ); ?></legend>
				<?php foreach ( $days as $dak_day => $dak_day_label ) : ?>
					<label class="dak-lab-check"><input type="checkbox" name="open_days[]" value="<?php echo esc_attr( $dak_day ); ?>"<?php checked( in_array( $dak_day, $dak_days_set, true ) ); ?>> <span><?php echo esc_html( $dak_day_label ); ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<fieldset class="dak-lab-choices">
				<legend><?php esc_html_e( 'Time windows', 'doctor-ak-portal' ); ?></legend>
				<?php foreach ( $time_windows as $dak_win => $dak_win_label ) : ?>
					<label class="dak-lab-check"><input type="checkbox" name="time_windows[]" value="<?php echo esc_attr( $dak_win ); ?>"<?php checked( in_array( $dak_win, $dak_win_set, true ) ); ?>> <span><?php echo esc_html( $dak_win_label ); ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<div class="dak-field">
				<label for="dak-lab-blocked"><?php esc_html_e( 'Closed dates (YYYY-MM-DD, one per line — e.g. public holidays)', 'doctor-ak-portal' ); ?></label>
				<textarea id="dak-lab-blocked" name="blocked_dates" rows="3" placeholder="2026-12-25"><?php echo esc_textarea( $lab ? implode( "\n", $lab['blocked_dates'] ) : '' ); ?></textarea>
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
					</div>
				<?php endforeach; ?>
			</div>

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Price per test', 'doctor-ak-portal' ); ?></h3>
			<p class="dak-field-hint"><?php esc_html_e( 'Leave a test’s price blank if this lab doesn’t offer it. “Was” is the original price, shown struck through. For hundreds of tests, use Prices (CSV).', 'doctor-ak-portal' ); ?></p>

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

		<?php if ( empty( $packages ) ) : ?>
			<div class="dak-lab-setup">
				<h2><?php esc_html_e( 'Add health packages', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'A package is several tests from one lab at one price — e.g. a full body checkup. Patients see packages on the lab-tests page and can book them like a single test.', 'doctor-ak-portal' ); ?></p>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( add_query_arg( 'view', 'package', $urls['packages'] ) ); ?>"><?php esc_html_e( '+ Add package', 'doctor-ak-portal' ); ?></a>
			</div>
		<?php else : ?>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Package', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tests', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Price', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><span class="dak-visually-hidden"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $packages as $package ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Package', 'doctor-ak-portal' ); ?>">
									<strong><?php echo esc_html( $package['name'] ); ?></strong>
									<?php if ( $package['is_demo'] ) : ?>
										<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Demo', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>"><?php echo esc_html( isset( $labs[ $package['lab_id'] ] ) ? $labs[ $package['lab_id'] ]['name'] : '—' ); ?></td>
								<td data-label="<?php esc_attr_e( 'Tests', 'doctor-ak-portal' ); ?>"><span class="dak-lab-admin-sub"><?php echo esc_html( implode( ', ', array_map( function ( $test_id ) use ( $tests ) { return isset( $tests[ $test_id ] ) ? $tests[ $test_id ]['name'] : ''; }, $package['test_ids'] ) ) ); ?></span></td>
								<td data-label="<?php esc_attr_e( 'Price', 'doctor-ak-portal' ); ?>">
									<strong><?php echo esc_html( $dak_money( $package['price'] ) ); ?></strong>
									<?php if ( $package['original_price'] > 0 ) : ?>
										<br><s class="dak-lab-admin-sub"><?php echo esc_html( $dak_money( $package['original_price'] ) ); ?></s>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $package['active'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-neutral'; ?>"><?php echo esc_html( $package['active'] ? __( 'Active', 'doctor-ak-portal' ) : __( 'Off', 'doctor-ak-portal' ) ); ?></span></td>
								<td class="dak-col-actions"><a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( add_query_arg( array( 'view' => 'package', 'id' => $package['id'] ), $urls['packages'] ) ); ?>"><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

	<?php elseif ( 'package' === $view ) : ?>

		<?php $dak_selected = $package ? $package['test_ids'] : array(); ?>
		<form class="dak-form-card dak-form-card-padded dak-lab-form" method="post" action="<?php echo esc_url( $post_url ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $actions['package'] ); ?>">
			<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<input type="hidden" name="id" value="<?php echo esc_attr( $package ? $package['id'] : 0 ); ?>">

			<h2><?php echo esc_html( $package ? __( 'Edit package', 'doctor-ak-portal' ) : __( 'Add package', 'doctor-ak-portal' ) ); ?></h2>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-package-name"><?php esc_html_e( 'Package name', 'doctor-ak-portal' ); ?></label>
					<input type="text" id="dak-package-name" name="name" required value="<?php echo esc_attr( $package ? $package['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Full Body Checkup', 'doctor-ak-portal' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-package-lab"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></label>
					<select id="dak-package-lab" name="lab_id" required>
						<option value=""><?php esc_html_e( '— Choose a lab —', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $labs as $dak_lab ) : ?>
							<option value="<?php echo esc_attr( $dak_lab['id'] ); ?>"<?php selected( $package ? $package['lab_id'] : 0, $dak_lab['id'] ); ?>><?php echo esc_html( $dak_lab['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="dak-field-row">
				<div class="dak-field">
					<label for="dak-package-price"><?php esc_html_e( 'Package price (Rs.)', 'doctor-ak-portal' ); ?></label>
					<input type="number" id="dak-package-price" name="price" min="1" step="1" required value="<?php echo esc_attr( $package ? (float) $package['price'] : '' ); ?>">
				</div>
				<div class="dak-field">
					<label for="dak-package-original"><?php esc_html_e( 'Was (optional, shown struck through)', 'doctor-ak-portal' ); ?></label>
					<input type="number" id="dak-package-original" name="original_price" min="0" step="1" value="<?php echo $package && $package['original_price'] > 0 ? esc_attr( (float) $package['original_price'] ) : ''; ?>">
				</div>
			</div>

			<div class="dak-field">
				<label for="dak-package-description"><?php esc_html_e( 'Short description', 'doctor-ak-portal' ); ?></label>
				<textarea id="dak-package-description" name="description" rows="2"><?php echo esc_textarea( $package ? $package['description'] : '' ); ?></textarea>
			</div>

			<label class="dak-lab-check">
				<input type="checkbox" name="home_sampling" value="1"<?php checked( ! $package || $package['home_sampling'] ); ?>>
				<span><?php esc_html_e( 'Home sampling available', 'doctor-ak-portal' ); ?></span>
			</label>
			<label class="dak-lab-check">
				<input type="checkbox" name="active" value="1"<?php checked( ! $package || $package['active'] ); ?>>
				<span><?php esc_html_e( 'Active — shown to patients', 'doctor-ak-portal' ); ?></span>
			</label>

			<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Tests in this package', 'doctor-ak-portal' ); ?></h3>
			<input type="search" class="dak-lab-price-filter" placeholder="<?php esc_attr_e( 'Filter tests…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Filter tests', 'doctor-ak-portal' ); ?>" oninput="var q=this.value.toLowerCase();this.parentNode.querySelectorAll('[data-lab-price-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-lab-price-row').indexOf(q)===-1;});">
			<div class="dak-lab-prices">
				<?php foreach ( $tests as $test ) : ?>
					<label class="dak-lab-price dak-lab-check" data-lab-price-row="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] ) ); ?>">
						<input type="checkbox" name="test_ids[]" value="<?php echo esc_attr( $test['id'] ); ?>"<?php checked( in_array( $test['id'], $dak_selected, true ) ); ?>>
						<span class="dak-lab-price-name"><?php echo esc_html( $test['name'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="dak-lab-form-actions">
				<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Save package', 'doctor-ak-portal' ); ?></button>
				<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['packages'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
			</div>
		</form>

	<?php elseif ( 'prices' === $view ) : ?>

		<div class="dak-lab-csv">
			<section class="dak-form-card dak-form-card-padded">
				<h2><?php esc_html_e( 'Export prices', 'doctor-ak-portal' ); ?></h2>
				<p class="dak-field-hint"><?php esc_html_e( 'Download every lab’s prices as a CSV file. Use it as the template for imports: edit in Excel or Google Sheets, then import it below.', 'doctor-ak-portal' ); ?></p>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_export'] ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<button type="submit" class="dak-button dak-button-secondary"><?php esc_html_e( 'Download CSV', 'doctor-ak-portal' ); ?></button>
				</form>
			</section>

			<section class="dak-form-card dak-form-card-padded">
				<h2><?php esc_html_e( 'Import prices', 'doctor-ak-portal' ); ?></h2>
				<p class="dak-field-hint">
					<?php esc_html_e( 'Columns:', 'doctor-ak-portal' ); ?>
					<code>lab_slug, test_slug, test_name, category, aliases, price, original_price, home_sampling, active</code>.
					<?php esc_html_e( 'A test not in the catalog yet is added when its test_name is given. Nothing is changed until you confirm, and nothing missing from the file is deleted.', 'doctor-ak-portal' ); ?>
				</p>
				<?php if ( ! empty( $labs ) ) : ?>
					<p class="dak-field-hint"><?php esc_html_e( 'Lab slugs:', 'doctor-ak-portal' ); ?> <?php echo esc_html( implode( ', ', wp_list_pluck( $labs, 'slug' ) ) ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" enctype="multipart/form-data" class="dak-lab-csv-upload">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_upload'] ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<input type="file" name="csv" accept=".csv,text/csv" required aria-label="<?php esc_attr_e( 'CSV file', 'doctor-ak-portal' ); ?>">
					<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Check file', 'doctor-ak-portal' ); ?></button>
				</form>
			</section>
		</div>

		<?php if ( ! empty( $import ) ) : ?>
			<?php $dak_c = $import['counts']; ?>
			<section class="dak-form-card dak-form-card-padded dak-lab-csv-preview">
				<h2><?php esc_html_e( 'Ready to import', 'doctor-ak-portal' ); ?></h2>
				<ul class="dak-lab-csv-counts">
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['added'] ) ); ?></strong> <?php esc_html_e( 'new prices', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['updated'] ) ); ?></strong> <?php esc_html_e( 'price changes', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['unchanged'] ) ); ?></strong> <?php esc_html_e( 'unchanged', 'doctor-ak-portal' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $dak_c['new_tests'] ) ); ?></strong> <?php esc_html_e( 'new tests', 'doctor-ak-portal' ); ?></li>
					<li class="<?php echo $dak_c['errors'] > 0 ? 'has-errors' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $dak_c['errors'] ) ); ?></strong> <?php esc_html_e( 'rows skipped', 'doctor-ak-portal' ); ?></li>
				</ul>

				<?php if ( ! empty( $import['errors'] ) ) : ?>
					<details class="dak-lab-csv-errors" open>
						<summary><?php esc_html_e( 'Rows that will be skipped', 'doctor-ak-portal' ); ?></summary>
						<ul>
							<?php foreach ( array_slice( $import['errors'], 0, 200 ) as $dak_err ) : ?>
								<li><?php echo esc_html( sprintf( /* translators: 1: line number, 2: problem. */ __( 'Line %1$d: %2$s', 'doctor-ak-portal' ), $dak_err['line'], $dak_err['message'] ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>

				<?php
				$dak_changes = array_values(
					array_filter(
						$import['rows'],
						function ( $row ) {
							return 'unchanged' !== $row['change'];
						}
					)
				);
				?>
				<?php if ( ! empty( $dak_changes ) ) : ?>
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
										<td data-label="<?php esc_attr_e( 'Test', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['test_name'] ); ?><?php echo $dak_row['new_test'] ? ' <span class="dak-status-pill dak-status-pill-is-pending">' . esc_html__( 'New test', 'doctor-ak-portal' ) . '</span>' : ''; ?></td>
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

				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="dak-lab-form-actions">
					<input type="hidden" name="action" value="<?php echo esc_attr( $actions['csv_apply'] ); ?>">
					<input type="hidden" name="import" value="<?php echo esc_attr( $key ); ?>">
					<?php echo $dak_hidden_nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
					<button type="submit" class="dak-button dak-button-primary"<?php disabled( empty( $dak_changes ) && 0 === $dak_c['new_tests'] ); ?>><?php esc_html_e( 'Import these changes', 'doctor-ak-portal' ); ?></button>
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $urls['prices'] ); ?>"><?php esc_html_e( 'Cancel', 'doctor-ak-portal' ); ?></a>
				</form>
			</section>
		<?php elseif ( '' !== $key ) : ?>
			<div class="dak-alert dak-alert-error" role="alert"><?php esc_html_e( 'That import has expired. Please upload the file again.', 'doctor-ak-portal' ); ?></div>
		<?php endif; ?>

	<?php endif; ?>
</div>

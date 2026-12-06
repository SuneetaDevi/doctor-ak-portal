<?php
/**
 * Template: "Notifications" tab body — shared by the doctor, patient, and
 * admin dashboards, since the list/mark-read/grouping/filter behaviour is
 * identical for all three; only which rows they see (their own
 * recipient_id) differs. Grouped Facebook/Instagram-style into Today /
 * Yesterday / Earlier sections, with a date filter above them.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $notification_groups 'today'|'yesterday'|'earlier' => array of rows, see Notification_Center::group_by_recency().
 * @var string $appointments_url    Same-page URL of this viewer's own Appointments tab/section — clicking a notification tied to an appointment jumps straight to it there (via a #dak-appointment-{id} anchor). '' if this viewer has no Appointments tab.
 * @var string $selected_date       'YYYY-MM-DD', or '' if unfiltered.
 * @var int    $selected_doctor     Doctor filter (user ID), or 0.
 * @var string $selected_service    Service filter (name), or ''.
 * @var array  $filter_doctors      Doctor filter choices, id => name (empty: no doctor filter).
 * @var array  $filter_services     Service filter choices (names).
 * @var string $filter_field_name   Hidden field name the filter form must resubmit to stay on this tab/section — 'tab' (doctor/patient) or 'section' (admin).
 * @var string $filter_field_value  Hidden field value — always 'notifications'.
 * @var string $page_title          Optional heading to render above the filter bar. Doctor/patient dashboards render their own external heading instead and leave this empty; the admin dashboard (which has no such wrapper) passes one.
 * @var string $page_subtitle       Optional subtitle under $page_title.
 */

$page_title       = isset( $page_title ) ? $page_title : '';
$page_subtitle    = isset( $page_subtitle ) ? $page_subtitle : '';
$selected_doctor  = isset( $selected_doctor ) ? (int) $selected_doctor : 0;
$selected_service = isset( $selected_service ) ? (string) $selected_service : '';
$filter_doctors   = isset( $filter_doctors ) ? (array) $filter_doctors : array();
$filter_services  = isset( $filter_services ) ? (array) $filter_services : array();
$dak_filtered     = '' !== $selected_date || $selected_doctor > 0 || '' !== $selected_service;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_notification_icons = array(
	'booked'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4" width="15" height="13" rx="1.5"/><path d="M2.5 8h15"/><path d="M6 2.5v3M14 2.5v3"/></svg>',
	'cancelled' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 5l10 10M15 5L5 15"/></svg>',
	'paid'      => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l3.5 3.5L16 6"/></svg>',
	'completed' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l3.5 3.5L16 6"/></svg>',
	'lab'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5h4M8.5 2.5v5L4.2 15a1.5 1.5 0 0 0 1.3 2.3h9a1.5 1.5 0 0 0 1.3-2.3L11.5 7.5v-5"/><path d="M6 12.5h8"/></svg>',
	'doctor_registered' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="7" r="3"/><path d="M2.5 17c0-3 2.5-5 5.5-5s5.5 2 5.5 5"/><path d="M15.5 7.5v4M13.5 9.5h4"/></svg>',
	'doctor_approved'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.5"/><path d="M6.8 10.2l2.2 2.2 4.2-4.6"/></svg>',
	'refund_requested'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10a6 6 0 1 1 1.8 4.3"/><path d="M4 14v-3.5H7.5"/><path d="M10 6.5v4l2.5 1.5"/></svg>',
	'refund_processed'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10a6 6 0 1 1 1.8 4.3"/><path d="M4 14v-3.5H7.5"/><path d="M8 10l1.5 1.5L12.5 8"/></svg>',
	'profile_change'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3.5" width="12" height="14" rx="1.5"/><path d="M7.5 3.5V2.5h5v1"/><path d="M7.2 10.6l2 2 3.8-4.1"/></svg>',
	'rescheduled'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.2"/><path d="M10 6.2V10l2.8 1.8"/></svg>',
);

/**
 * Renders one notification's <li>, linking to its appointment (if any) via
 * a #dak-appointment-{id} anchor on the viewer's own Appointments tab.
 *
 * @param array  $notification    Row from Notification_Center::for_user().
 * @param string $appointments_url See file docblock.
 * @param array  $icons           Type slug => inline SVG markup.
 * @return void
 */
if ( ! function_exists( 'dak_render_notification_row' ) ) :
	function dak_render_notification_row( array $notification, $appointments_url, array $icons ) {
		$target = ( $notification['appointment_id'] > 0 && ! empty( $appointments_url ) )
			? $appointments_url . '#dak-appointment-' . $notification['appointment_id']
			: '';
		$tag    = '' !== $target ? 'a' : 'div';
		?>
		<li
			class="dak-notification-row <?php echo $notification['is_read'] ? '' : 'is-unread'; ?>"
			data-notification-id="<?php echo esc_attr( $notification['id'] ); ?>"
			<?php echo $notification['is_read'] ? '' : 'data-mark-read'; ?>
		>
			<<?php echo esc_html( $tag ); ?>
				class="dak-notification-row-link"
				<?php echo '' !== $target ? 'href="' . esc_url( $target ) . '"' : ''; ?>
			>
				<span class="dak-notification-icon is-<?php echo esc_attr( $notification['type'] ); ?>">
					<?php echo isset( $icons[ $notification['type'] ] ) ? $icons[ $notification['type'] ] : $icons['booked']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<span class="dak-notification-body">
					<?php if ( ! $notification['is_read'] ) : ?><span class="dak-visually-hidden"><?php esc_html_e( 'Unread:', 'doctor-ak-portal' ); ?> </span><?php endif; ?><span class="dak-notification-message"><?php echo esc_html( $notification['message'] ); ?></span>
					<?php if ( ! empty( $notification['added_by'] ) ) : ?>
						<span class="dak-notification-added-by is-<?php echo esc_attr( $notification['added_by_role'] ); ?>"><?php echo esc_html( $notification['added_by'] ); ?></span>
					<?php endif; ?>
					<span class="dak-notification-date"><?php echo esc_html( \DoctorAKPortal\Includes\Dashboard_Format::datetime( $notification['date'], $notification['date'] ) ); ?></span>
				</span>
				<?php if ( ! $notification['is_read'] ) : ?>
					<span class="dak-notification-dot" aria-hidden="true"></span>
				<?php endif; ?>
				<?php if ( '' !== $target ) : ?>
					<span class="dak-notification-chevron" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 4.5 13 10l-5.5 5.5"/></svg></span>
				<?php endif; ?>
			</<?php echo esc_html( $tag ); ?>>
		</li>
		<?php
	}
endif;

$dak_notification_section_labels = array(
	'today'     => __( 'Today', 'doctor-ak-portal' ),
	'yesterday' => __( 'Yesterday', 'doctor-ak-portal' ),
	'earlier'   => __( 'Earlier', 'doctor-ak-portal' ),
);

$dak_total_count = count( $notification_groups['today'] ) + count( $notification_groups['yesterday'] ) + count( $notification_groups['earlier'] );

$dak_has_unread = false;

foreach ( $notification_groups as $dak_group_rows ) {
	foreach ( $dak_group_rows as $dak_row ) {
		if ( ! $dak_row['is_read'] ) {
			$dak_has_unread = true;
			break 2;
		}
	}
}
?>
<?php
$dak_unread_count = 0;

foreach ( $notification_groups as $dak_group_rows ) {
	foreach ( $dak_group_rows as $dak_row ) {
		$dak_unread_count += $dak_row['is_read'] ? 0 : 1;
	}
}
?>
<div class="dak-list-page dak-notifications-page">
<?php if ( '' !== $page_title ) : ?>
	<div class="dak-page-head">
		<div>
			<h1><?php echo esc_html( $page_title ); ?></h1>
			<?php if ( '' !== $page_subtitle ) : ?>
				<p><?php echo esc_html( $page_subtitle ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied; the &middot; entity is deliberately not double-escaped by esc_html() so it still renders as a middle dot. ?></p>
			<?php endif; ?>
		</div>
	</div>
<?php endif; ?>

<section class="dak-results dak-notifications-card" aria-labelledby="dak-notifications-title">
	<div class="dak-results-tools">
		<div>
			<h2 class="dak-results-title" id="dak-notifications-title"><?php esc_html_e( 'Activity', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( $dak_total_count ) ); ?></span></h2>
			<p class="dak-results-subtitle">
				<?php
				echo esc_html(
					$dak_unread_count > 0
						/* translators: %d: number of unread notifications. */
						? sprintf( _n( 'Newest first · %d unread', 'Newest first · %d unread', $dak_unread_count, 'doctor-ak-portal' ), $dak_unread_count )
						: __( 'Newest first · all read', 'doctor-ak-portal' )
				);
				?>
			</p>
		</div>
		<div class="dak-results-tools-actions dak-notifications-card-actions">
			<form method="get" class="dak-notifications-filter-form dak-inline-filter">
				<input type="hidden" name="<?php echo esc_attr( $filter_field_name ); ?>" value="<?php echo esc_attr( $filter_field_value ); ?>">
				<label for="dak-notifications-filter-date"><?php esc_html_e( 'Date', 'doctor-ak-portal' ); ?></label>
				<input type="date" class="dak-compact-select" id="dak-notifications-filter-date" name="date" value="<?php echo esc_attr( $selected_date ); ?>" onchange="this.form.submit()">
				<?php if ( $filter_doctors ) : ?>
					<label for="dak-notifications-filter-doctor"><?php esc_html_e( 'Doctor', 'doctor-ak-portal' ); ?></label>
					<select class="dak-compact-select" id="dak-notifications-filter-doctor" name="doctor" onchange="this.form.submit()">
						<option value=""><?php esc_html_e( 'All doctors', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $filter_doctors as $dak_doctor_id => $dak_doctor_name ) : ?>
							<option value="<?php echo esc_attr( $dak_doctor_id ); ?>"<?php selected( $dak_doctor_id, $selected_doctor ); ?>><?php echo esc_html( sprintf( /* translators: %s: doctor's name. */ __( 'Dr. %s', 'doctor-ak-portal' ), $dak_doctor_name ) ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<?php if ( $filter_services ) : ?>
					<label for="dak-notifications-filter-service"><?php esc_html_e( 'Service', 'doctor-ak-portal' ); ?></label>
					<select class="dak-compact-select" id="dak-notifications-filter-service" name="service" onchange="this.form.submit()">
						<option value=""><?php esc_html_e( 'All services', 'doctor-ak-portal' ); ?></option>
						<?php foreach ( $filter_services as $dak_service_name ) : ?>
							<option value="<?php echo esc_attr( $dak_service_name ); ?>"<?php selected( $dak_service_name, $selected_service ); ?>><?php echo esc_html( $dak_service_name ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
				<?php if ( $dak_filtered ) : ?>
					<a class="dak-text-action" href="?<?php echo esc_attr( $filter_field_name ); ?>=<?php echo esc_attr( $filter_field_value ); ?>"><?php esc_html_e( 'Clear', 'doctor-ak-portal' ); ?></a>
				<?php endif; ?>
			</form>
			<?php if ( $dak_has_unread ) : ?>
				<button type="button" class="dak-text-action" id="dak-notifications-mark-all-read"><?php esc_html_e( 'Mark all as read', 'doctor-ak-portal' ); ?></button>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( 0 === $dak_total_count ) : ?>
		<p class="dak-empty-state">
			<?php
			echo $dak_filtered
				? esc_html__( 'No notifications match these filters.', 'doctor-ak-portal' )
				: esc_html__( 'No notifications yet.', 'doctor-ak-portal' );
			?>
		</p>
	<?php else : ?>
		<?php foreach ( $dak_notification_section_labels as $dak_group_key => $dak_group_label ) : ?>
			<?php if ( ! empty( $notification_groups[ $dak_group_key ] ) ) : ?>
				<div class="dak-notifications-group">
					<h3 class="dak-notifications-group-label"><?php echo esc_html( $dak_group_label ); ?><span class="dak-appt-section-count"><?php echo esc_html( count( $notification_groups[ $dak_group_key ] ) ); ?></span></h3>
					<ul class="dak-notifications-list">
						<?php foreach ( $notification_groups[ $dak_group_key ] as $dak_notification ) : ?>
							<?php dak_render_notification_row( $dak_notification, $appointments_url, $dak_notification_icons ); ?>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
</section>
</div>
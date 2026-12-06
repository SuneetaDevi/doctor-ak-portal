<?php
/**
 * Template: the lab portal ([lab_portal]) — a partner lab's own dashboard
 * (Lab_Portal). Same shell as the other dashboards: sidebar, top bar, page
 * head, then the open tab.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var \WP_User   $user                       The staff member.
 * @var array|null $lab                        Their lab (null: not linked yet).
 * @var string     $active_tab                 bookings | profile | reviews | payouts | notifications.
 * @var string     $notice                     Success notice slug, or ''.
 * @var string     $error                      Error message, or ''.
 * @var array      $urls                       Tab URLs.
 * @var string     $logout_url                 Log out.
 * @var int        $unread_notifications_count Unread notifications.
 * @var array      $counts                     The lab's booking counts by status.
 * @var string     $tab_html                   The open tab (escaped by its template).
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_name = trim( $user->first_name . ' ' . $user->last_name );
$dak_name = '' !== $dak_name ? $dak_name : $user->display_name;

$dak_icons = array(
	'calendar' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4" width="15" height="13" rx="1.5"/><path d="M2.5 8h15"/><path d="M6 2.5v3M14 2.5v3"/></svg>',
	'flask'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5h4M8.5 2.5v5L4.2 15a1.5 1.5 0 0 0 1.3 2.3h9a1.5 1.5 0 0 0 1.3-2.3L11.5 7.5v-5"/><path d="M6 12.5h8"/></svg>',
	'star'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.8l2.2 4.6 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L2.8 8.1l5-.7z"/></svg>',
	'wallet'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="5" width="15" height="11" rx="1.8"/><path d="M2.5 8.5h15"/><circle cx="14.2" cy="12" r="1"/></svg>',
	'bell'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8a5 5 0 0 1 10 0c0 3.2 1 4.3 1.5 5H3.5C4 12.3 5 11.2 5 8z"/><path d="M8.2 15.5a1.8 1.8 0 0 0 3.6 0"/></svg>',
);

$dak_heads = array(
	'bookings'      => array( __( 'Bookings', 'doctor-ak-portal' ), __( 'Your lab’s bookings — collect samples, record payment and upload results.', 'doctor-ak-portal' ) ),
	'profile'       => array( __( 'Lab details & prices', 'doctor-ak-portal' ), __( 'Changes are sent to the clinic for approval before they appear on the website.', 'doctor-ak-portal' ) ),
	'reviews'       => array( __( 'Reviews', 'doctor-ak-portal' ), __( 'What patients said after their tests.', 'doctor-ak-portal' ) ),
	'payouts'       => array( __( 'Payouts', 'doctor-ak-portal' ), __( 'Completed bookings by month, with the platform’s share and yours.', 'doctor-ak-portal' ) ),
	'notifications' => array( __( 'Notifications', 'doctor-ak-portal' ), __( 'New bookings and updates about your lab.', 'doctor-ak-portal' ) ),
);

$dak_notices = array(
	'collected'    => __( 'Marked as sample collected.', 'doctor-ak-portal' ),
	'paid'         => __( 'Payment recorded.', 'doctor-ak-portal' ),
	'uploaded'     => __( 'Results uploaded. The patient (and their doctor) have been told.', 'doctor-ak-portal' ),
	'changes_sent' => __( 'Your changes were sent for approval. They’ll appear on the website once the clinic approves them.', 'doctor-ak-portal' ),
);

$dak_to_collect = isset( $counts['booked'] ) ? (int) $counts['booked'] : 0;
$dak_loader     = new \DoctorAKPortal\Includes\Template_Loader();
?>
<div class="dak-portal dak-dashboard dak-lab-portal" data-role="lab">
	<button type="button" class="dak-dashboard-sidebar-toggle" id="dak-sidebar-toggle" aria-label="<?php esc_attr_e( 'Toggle navigation', 'doctor-ak-portal' ); ?>" aria-expanded="false" aria-controls="dak-dashboard-sidebar">
		<span></span><span></span><span></span>
	</button>

	<aside class="dak-dashboard-sidebar" id="dak-dashboard-sidebar">
		<div class="dak-sidebar-top-row">
			<button type="button" class="dak-sidebar-collapse-toggle" id="dak-sidebar-collapse-toggle" aria-label="<?php esc_attr_e( 'Collapse sidebar', 'doctor-ak-portal' ); ?>" aria-expanded="true" aria-controls="dak-dashboard-sidebar">
				<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 5 7 10l5.5 5"/></svg>
			</button>
		</div>

		<a class="dak-sidebar-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" title="<?php esc_attr_e( 'Go to home page', 'doctor-ak-portal' ); ?>">
			<span class="dak-sidebar-brand-logo">
				<?php if ( $lab && '' !== $lab['logo_url'] ) : ?>
					<img src="<?php echo esc_url( $lab['logo_url'] ); ?>" alt="">
				<?php else : ?>
					<?php echo $dak_icons['flask']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</span>
			<span class="dak-sidebar-brand-text">
				<strong><?php echo esc_html( $lab ? $lab['name'] : __( 'Lab portal', 'doctor-ak-portal' ) ); ?></strong>
				<span><?php esc_html_e( 'Lab portal', 'doctor-ak-portal' ); ?></span>
			</span>
		</a>

		<?php
		echo $dak_loader->get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output.
			'dashboard/partials/sidebar-identity.php',
			array(
				'name'       => $dak_name,
				'role_label' => __( 'Lab staff', 'doctor-ak-portal' ),
				'avatar_url' => '',
			)
		);
		?>

		<nav class="dak-dashboard-nav">
			<ul>
				<li class="<?php echo 'bookings' === $active_tab ? 'is-active' : ''; ?>"><a href="<?php echo esc_url( $urls['bookings'] ); ?>"><span class="dak-nav-icon"><?php echo $dak_icons['calendar']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Bookings', 'doctor-ak-portal' ); ?><?php if ( $dak_to_collect > 0 ) : ?><span class="dak-nav-badge" title="<?php esc_attr_e( 'To collect', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_to_collect ); ?></span><?php endif; ?></a></li>
				<li class="<?php echo 'profile' === $active_tab ? 'is-active' : ''; ?>"><a href="<?php echo esc_url( $urls['profile'] ); ?>"><span class="dak-nav-icon"><?php echo $dak_icons['flask']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Lab details & prices', 'doctor-ak-portal' ); ?></a></li>
				<li class="<?php echo 'reviews' === $active_tab ? 'is-active' : ''; ?>"><a href="<?php echo esc_url( $urls['reviews'] ); ?>"><span class="dak-nav-icon"><?php echo $dak_icons['star']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Reviews', 'doctor-ak-portal' ); ?></a></li>
				<li class="<?php echo 'payouts' === $active_tab ? 'is-active' : ''; ?>"><a href="<?php echo esc_url( $urls['payouts'] ); ?>"><span class="dak-nav-icon"><?php echo $dak_icons['wallet']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Payouts', 'doctor-ak-portal' ); ?></a></li>
				<li class="<?php echo 'notifications' === $active_tab ? 'is-active' : ''; ?>"><a href="<?php echo esc_url( $urls['notifications'] ); ?>"><span class="dak-nav-icon"><?php echo $dak_icons['bell']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php esc_html_e( 'Notifications', 'doctor-ak-portal' ); ?><?php if ( $unread_notifications_count > 0 ) : ?><?php echo $dak_loader->get_template( 'dashboard/partials/unread-badge.php', array( 'count' => $unread_notifications_count, 'class' => 'dak-nav-badge', 'id' => 'dak-notifications-badge' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output. ?><?php endif; ?></a></li>
			</ul>
		</nav>
		<?php echo $dak_loader->get_template( 'dashboard/partials/sidebar-footer.php', array( 'logout_url' => $logout_url ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output. ?>
	</aside>

	<main class="dak-dashboard-main">
		<header class="dak-dashboard-topbar">
			<?php
			echo $dak_loader->get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output.
				'dashboard/partials/topbar-actions.php',
				array(
					'notifications_url'          => $urls['notifications'],
					'unread_notifications_count' => $unread_notifications_count,
					'user'                       => $user,
					'avatar_url'                 => '',
					'profile_url'                => '',
					'logout_url'                 => $logout_url,
				)
			);
			?>
		</header>

		<div class="dak-page-head">
			<div>
				<h1><?php echo esc_html( $dak_heads[ $active_tab ][0] ); ?></h1>
				<p><?php echo esc_html( $dak_heads[ $active_tab ][1] ); ?></p>
			</div>
		</div>

		<?php if ( '' !== $error ) : ?>
			<div class="dak-alert dak-alert-error" role="alert"><?php echo esc_html( $error ); ?></div>
		<?php elseif ( isset( $dak_notices[ $notice ] ) ) : ?>
			<div class="dak-alert dak-alert-success" role="status"><?php echo esc_html( $dak_notices[ $notice ] ); ?></div>
		<?php endif; ?>

		<?php if ( ! $lab ) : ?>
			<div class="dak-form-card dak-form-card-padded">
				<p><?php esc_html_e( 'Your account isn’t linked to a lab yet. Please ask the clinic’s administrator to link it.', 'doctor-ak-portal' ); ?></p>
			</div>
		<?php else : ?>
			<?php echo $tab_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by our own templates, which escape their output. ?>
		<?php endif; ?>
	</main>
</div>

<?php
/**
 * Template: server-side pagination for the admin lists (Patients, Doctors,
 * Receptionists, All Users, Encounters) — 50 rows a page, every active
 * filter kept in the page links.
 *
 * @package DoctorAKPortal
 *
 * @var array  $pagination { total, per_page, page, pages } — see Admin_Dashboard::pagination_meta().
 * @var string $base_url   List URL with the current filters (no `paged`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $pagination ) || (int) $pagination['pages'] <= 1 || '' === (string) $base_url ) {
	return;
}

$dak_page  = (int) $pagination['page'];
$dak_pages = (int) $pagination['pages'];
$dak_first = ( $dak_page - 1 ) * (int) $pagination['per_page'] + 1;
$dak_last  = min( (int) $pagination['total'], $dak_page * (int) $pagination['per_page'] );
$dak_link  = function ( $page ) use ( $base_url ) {
	return 1 === $page ? remove_query_arg( 'paged', $base_url ) : add_query_arg( 'paged', $page, $base_url );
};

// Pages to show: first, last, and two either side of the current one.
$dak_numbers = array();

for ( $dak_n = 1; $dak_n <= $dak_pages; $dak_n++ ) {
	if ( 1 === $dak_n || $dak_pages === $dak_n || abs( $dak_n - $dak_page ) <= 2 ) {
		$dak_numbers[] = $dak_n;
	}
}
?>
<nav class="dak-pagination" aria-label="<?php esc_attr_e( 'Pages', 'doctor-ak-portal' ); ?>">
	<p class="dak-pagination-summary">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: first row number, 2: last row number, 3: total rows. */
				__( 'Showing %1$s–%2$s of %3$s', 'doctor-ak-portal' ),
				number_format_i18n( $dak_first ),
				number_format_i18n( $dak_last ),
				number_format_i18n( (int) $pagination['total'] )
			)
		);
		?>
	</p>
	<ul class="dak-pagination-list">
		<li>
			<?php if ( $dak_page > 1 ) : ?>
				<a class="dak-pagination-link" href="<?php echo esc_url( $dak_link( $dak_page - 1 ) ); ?>" rel="prev"><?php esc_html_e( '‹ Previous', 'doctor-ak-portal' ); ?></a>
			<?php else : ?>
				<span class="dak-pagination-link is-disabled" aria-disabled="true"><?php esc_html_e( '‹ Previous', 'doctor-ak-portal' ); ?></span>
			<?php endif; ?>
		</li>
		<?php $dak_prev = 0; ?>
		<?php foreach ( $dak_numbers as $dak_n ) : ?>
			<?php if ( $dak_prev && $dak_n - $dak_prev > 1 ) : ?>
				<li><span class="dak-pagination-gap" aria-hidden="true">…</span></li>
			<?php endif; ?>
			<li>
				<?php if ( $dak_n === $dak_page ) : ?>
					<span class="dak-pagination-link is-current" aria-current="page"><?php echo esc_html( number_format_i18n( $dak_n ) ); ?></span>
				<?php else : ?>
					<a class="dak-pagination-link" href="<?php echo esc_url( $dak_link( $dak_n ) ); ?>"><?php echo esc_html( number_format_i18n( $dak_n ) ); ?></a>
				<?php endif; ?>
			</li>
			<?php $dak_prev = $dak_n; ?>
		<?php endforeach; ?>
		<li>
			<?php if ( $dak_page < $dak_pages ) : ?>
				<a class="dak-pagination-link" href="<?php echo esc_url( $dak_link( $dak_page + 1 ) ); ?>" rel="next"><?php esc_html_e( 'Next ›', 'doctor-ak-portal' ); ?></a>
			<?php else : ?>
				<span class="dak-pagination-link is-disabled" aria-disabled="true"><?php esc_html_e( 'Next ›', 'doctor-ak-portal' ); ?></span>
			<?php endif; ?>
		</li>
	</ul>
</nav>

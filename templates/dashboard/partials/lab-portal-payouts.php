<?php
/**
 * Template: lab portal → Payouts (Lab_Portal). A month's completed
 * bookings (sample collected or results ready): the total charged, the
 * platform's share and the lab's share (the rest, home-collection fees
 * included).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array  $lab    The lab.
 * @var string $month  'Y-m'.
 * @var array  $months 'Y-m' => label, the last 12 months.
 * @var array  $rows   List of { ref, date, total, share, lab, is_paid, online, held }.
 * @var array  $totals { count, total, share, lab, unpaid, online_lab, cash_share }.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_money = function ( $amount ) {
	return 'Rs. ' . number_format_i18n( (float) $amount, floor( (float) $amount ) === (float) $amount ? 0 : 2 );
};
?>
<section class="dak-form-card dak-form-card-padded dak-lab-portal-payouts">
	<form method="get" class="dak-inline-filter">
		<input type="hidden" name="tab" value="payouts">
		<label for="dak-lp-month"><?php esc_html_e( 'Month', 'doctor-ak-portal' ); ?></label>
		<select id="dak-lp-month" name="month" class="dak-compact-select" onchange="this.form.submit()">
			<?php foreach ( $months as $dak_key => $dak_label ) : ?>
				<option value="<?php echo esc_attr( $dak_key ); ?>"<?php selected( $dak_key, $month ); ?>><?php echo esc_html( $dak_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</form>

	<dl class="dak-lab-portal-totals">
		<div><dt><?php esc_html_e( 'Completed bookings', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $totals['count'] ) ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Total charged', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $dak_money( $totals['total'] ) ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Platform share', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $dak_money( $totals['share'] ) ); ?></dd></div>
		<div class="is-main"><dt><?php esc_html_e( 'Your share', 'doctor-ak-portal' ); ?></dt><dd><?php echo esc_html( $dak_money( $totals['lab'] ) ); ?></dd></div>
	</dl>

	<?php if ( ! empty( $totals['online_lab'] ) ) : ?>
		<p class="dak-field-hint">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: amount the clinic owes the lab, 2: amount the lab owes the clinic. */
					__( 'Some patients paid online or at the clinic, so the clinic holds that money: we owe you %1$s for those bookings. For bookings paid to you at collection, you owe the platform share of %2$s.', 'doctor-ak-portal' ),
					$dak_money( $totals['online_lab'] ),
					$dak_money( $totals['cash_share'] )
				)
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( $totals['unpaid'] > 0 ) : ?>
		<p class="dak-field-hint"><?php echo esc_html( sprintf( /* translators: %d: number of bookings. */ _n( '%d of these isn’t marked paid yet.', '%d of these aren’t marked paid yet.', $totals['unpaid'], 'doctor-ak-portal' ), $totals['unpaid'] ) ); ?></p>
	<?php endif; ?>

	<?php if ( empty( $rows ) ) : ?>
		<p class="dak-empty-state"><?php esc_html_e( 'No completed bookings this month.', 'doctor-ak-portal' ); ?></p>
	<?php else : ?>
		<div class="dak-data-table-wrap">
			<table class="dak-data-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Booking', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Total', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Platform', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Yours', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Paid', 'doctor-ak-portal' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $dak_row ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Booking', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['ref'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Date', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_row['date'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Total', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_money( $dak_row['total'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Platform', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_money( $dak_row['share'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Yours', 'doctor-ak-portal' ); ?>"><strong><?php echo esc_html( $dak_money( $dak_row['lab'] ) ); ?></strong></td>
							<td data-label="<?php esc_attr_e( 'Paid', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $dak_row['is_paid'] ? 'dak-status-pill-is-active' : 'dak-status-pill-is-pending'; ?>"><?php echo esc_html( $dak_row['is_paid'] ? ( ! empty( $dak_row['online'] ) ? __( 'Paid online', 'doctor-ak-portal' ) : ( ! empty( $dak_row['held'] ) ? __( 'Paid at the clinic', 'doctor-ak-portal' ) : __( 'Paid', 'doctor-ak-portal' ) ) ) : __( 'Not yet', 'doctor-ak-portal' ) ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

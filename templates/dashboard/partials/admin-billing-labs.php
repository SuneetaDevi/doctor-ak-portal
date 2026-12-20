<?php
/**
 * Template: Billing → Labs — each lab's share of paid lab bookings
 * (Lab_Ledger), what the platform owes each lab or each lab owes the
 * platform, and lab settlements (Lab_Settlements). Same layout as the
 * doctors' Billing (admin-billing.php).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $lab_options    Lab ID => name.
 * @var array      $lab_balances   Lab_Ledger::balances() rows (unsettled), each with 'lab_name', A–Z.
 * @var array      $lab_summary    Lab_Ledger::summary() for the filters.
 * @var array      $doctor_summary Revenue_Ledger::summary() for the same dates (the combined cards).
 * @var array      $settlements    Lab_Settlements::all() for the selected lab (empty without one).
 * @var array|null $outstanding    The selected lab's balances() row, or null without a lab filter.
 * @var string     $oldest_date    The selected lab's oldest unsettled booking date ('Y-m-d'), or ''.
 * @var array      $backfill       Lab_Ledger::backfill_preview(): paid bookings not in Billing yet.
 * @var string     $billing_url    Unfiltered URL of the Billing section.
 * @var array      $filters        lab_id, date_from, date_to.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_money        = array( '\DoctorAKPortal\Includes\Dashboard_Format', 'money' );
// A negative figure (a refund after its period was settled) reads "– PKR 100", as on the statements.
$dak_signed       = function ( $amount ) use ( $dak_money ) {
	return $amount < 0 ? '– ' . call_user_func( $dak_money, abs( $amount ) ) : call_user_func( $dak_money, $amount );
};
$dak_selected_lab = (int) $filters['lab_id'];
$dak_labs_url     = add_query_arg( array( 'section' => 'billing', 'view' => 'lab' ), $billing_url );
$dak_has_filters  = $dak_selected_lab > 0 || '' !== $filters['date_from'] || '' !== $filters['date_to'];

// Positive = we owe the lab; negative = the lab owes us (amber, not an error).
$dak_direction = function ( $balance ) {
	if ( $balance > 0.01 ) {
		return array( __( 'Payable to lab', 'doctor-ak-portal' ), 'dak-status-pill-is-active' );
	}

	if ( $balance < -0.01 ) {
		return array( __( 'Receivable from lab', 'doctor-ak-portal' ), 'dak-status-pill-is-pending' );
	}

	return array( __( 'Nothing due', 'doctor-ak-portal' ), 'dak-status-pill-is-neutral' );
};

$dak_all_gross = $doctor_summary['gross_total'] + $lab_summary['gross'];
$dak_all_net   = $doctor_summary['outstanding_balance'] + $lab_summary['net'];
?>
<div class="dak-list-page">
<div class="dak-page-head">
	<div>
		<h1><?php esc_html_e( 'Billing', 'doctor-ak-portal' ); ?></h1>
		<p><?php esc_html_e( "Lab bookings: each lab's share of what patients paid, and who owes whom. Paid online or at our desk, we hold the money and owe the lab its share; paid to the lab, the lab owes us the platform share.", 'doctor-ak-portal' ); ?></p>
	</div>
	<nav class="dak-segmented dak-billing-book" aria-label="<?php esc_attr_e( 'Billing for', 'doctor-ak-portal' ); ?>">
		<a class="dak-segmented-item" href="<?php echo esc_url( add_query_arg( array_filter( array( 'section' => 'billing', 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'] ) ), $billing_url ) ); ?>"><?php esc_html_e( 'Doctors & clinics', 'doctor-ak-portal' ); ?></a>
		<a class="dak-segmented-item is-active" aria-current="page" href="<?php echo esc_url( $dak_labs_url ); ?>"><?php esc_html_e( 'Labs', 'doctor-ak-portal' ); ?></a>
	</nav>
</div>

<div class="dak-alert dak-alert-error dak-hidden" id="dak-billing-settlement-error" role="alert"></div>

<?php if ( $backfill['count'] > 0 ) : ?>
	<div class="dak-alert dak-alert-info dak-lab-billing-backfill" role="note">
		<span>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of bookings, 2: amount. */
					_n(
						'%1$d paid lab booking (%2$s) from before labs were connected to Billing isn’t in these figures yet. Adding it only adds it to Billing; the booking itself doesn’t change.',
						'%1$d paid lab bookings (%2$s) from before labs were connected to Billing aren’t in these figures yet. Adding them only adds them to Billing; the bookings themselves don’t change.',
						$backfill['count'],
						'doctor-ak-portal'
					),
					$backfill['count'],
					call_user_func( $dak_money, $backfill['gross'] )
				)
			);
			?>
		</span>
		<button type="button" class="dak-button dak-button-secondary dak-button-sm" id="dak-lab-billing-backfill"><?php esc_html_e( 'Add them to Billing', 'doctor-ak-portal' ); ?></button>
	</div>
<?php endif; ?>

<div class="dak-summary-grid dak-billing-summary">
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Lab bookings paid', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['gross'] ) ); ?></strong>
		<span class="dak-summary-card-sub">
			<?php
			/* translators: %d: number of bookings. */
			echo esc_html( sprintf( _n( '%d booking', '%d bookings', $lab_summary['bookings'], 'doctor-ak-portal' ), $lab_summary['bookings'] ) );

			if ( $lab_summary['refunds'] > 0 ) {
				/* translators: %s: amount. */
				echo esc_html( ' · ' . sprintf( __( '%s refunded', 'doctor-ak-portal' ), call_user_func( $dak_money, $lab_summary['refunds'] ) ) );
			}
			?>
		</span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Platform share from labs', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['platform_share'] ) ); ?></strong>
		<span class="dak-summary-card-sub"><?php esc_html_e( 'After refunds', 'doctor-ak-portal' ); ?></span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( "Labs' total share", 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['lab_share'] ) ); ?></strong>
		<span class="dak-summary-card-sub"><?php esc_html_e( 'Home-collection fees included', 'doctor-ak-portal' ); ?></span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Paid to the platform', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['collected_platform'] ) ); ?></strong>
		<span class="dak-summary-card-sub">
			<?php
			/* translators: %s: amount. */
			echo esc_html( sprintf( __( 'Online or at our desk · %s paid to labs', 'doctor-ak-portal' ), call_user_func( $dak_money, $lab_summary['collected_lab'] ) ) );
			?>
		</span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Outstanding — payable to labs', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['payable'] ) ); ?></strong>
		<span class="dak-summary-card-sub"><?php esc_html_e( 'Not yet settled', 'doctor-ak-portal' ); ?></span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Outstanding — receivable from labs', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $lab_summary['receivable'] ) ); ?></strong>
		<span class="dak-summary-card-sub"><?php esc_html_e( 'Not yet settled', 'doctor-ak-portal' ); ?></span>
	</div>
</div>

<?php // Doctors + labs together, for the same dates. ?>
<h2 class="dak-billing-subhead"><?php esc_html_e( 'Doctors + labs combined', 'doctor-ak-portal' ); ?></h2>
<div class="dak-summary-grid dak-billing-summary dak-billing-combined">
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php esc_html_e( 'Gross collected', 'doctor-ak-portal' ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, $dak_all_gross ) ); ?></strong>
		<span class="dak-summary-card-sub">
			<?php
			/* translators: 1: doctors' amount, 2: labs' amount. */
			echo esc_html( sprintf( __( 'Doctors %1$s · Labs %2$s', 'doctor-ak-portal' ), call_user_func( $dak_money, $doctor_summary['gross_total'] ), call_user_func( $dak_money, $lab_summary['gross'] ) ) );
			?>
		</span>
	</div>
	<div class="dak-summary-card">
		<span class="dak-summary-card-label"><?php echo esc_html( $dak_all_net >= 0 ? __( 'Net outstanding — payable', 'doctor-ak-portal' ) : __( 'Net outstanding — receivable', 'doctor-ak-portal' ) ); ?></span>
		<strong class="dak-summary-card-value"><?php echo esc_html( call_user_func( $dak_money, abs( $dak_all_net ) ) ); ?></strong>
		<span class="dak-summary-card-sub"><?php esc_html_e( 'What doctors and labs are owed, less what they owe', 'doctor-ak-portal' ); ?></span>
	</div>
</div>
<?php if ( $dak_selected_lab > 0 ) : ?>
	<p class="dak-field-hint dak-billing-combined-note"><?php esc_html_e( 'The labs part of the combined figures is for the selected lab only.', 'doctor-ak-portal' ); ?></p>
<?php endif; ?>

<div class="dak-list-toolbar">
	<form method="get" action="<?php echo esc_url( $billing_url ); ?>" class="dak-list-filters" autocomplete="off">
		<input type="hidden" name="section" value="billing">
		<input type="hidden" name="view" value="lab">

		<div class="dak-field">
			<label for="dak-billing-lab"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></label>
			<select id="dak-billing-lab" name="lab_id" class="dak-select-searchable" data-placeholder="<?php esc_attr_e( 'Search labs…', 'doctor-ak-portal' ); ?>">
				<option value=""><?php esc_html_e( 'All labs', 'doctor-ak-portal' ); ?></option>
				<?php foreach ( $lab_options as $dak_lab_id => $dak_lab_name ) : ?>
					<option value="<?php echo esc_attr( $dak_lab_id ); ?>" <?php selected( $dak_selected_lab, (int) $dak_lab_id ); ?>><?php echo esc_html( $dak_lab_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="dak-field">
			<label for="dak-billing-date-from"><?php esc_html_e( 'From', 'doctor-ak-portal' ); ?></label>
			<input type="date" id="dak-billing-date-from" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>">
		</div>

		<div class="dak-field">
			<label for="dak-billing-date-to"><?php esc_html_e( 'To', 'doctor-ak-portal' ); ?></label>
			<input type="date" id="dak-billing-date-to" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>">
		</div>

		<div class="dak-list-filter-actions">
			<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Apply', 'doctor-ak-portal' ); ?></button>
			<?php if ( $dak_has_filters ) : ?>
				<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $dak_labs_url ); ?>"><?php esc_html_e( 'Clear', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</div>
	</form>
</div>

<section class="dak-results" aria-labelledby="dak-lab-billing-balances-title">
	<div class="dak-results-tools">
		<h2 class="dak-results-title" id="dak-lab-billing-balances-title"><?php esc_html_e( 'Balances by lab', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $lab_balances ) ) ); ?></span></h2>
	</div>
	<p class="dak-results-note"><?php esc_html_e( 'Paid bookings not yet in a settlement, dated by when they were paid. Owed to lab = its share of bookings paid to the platform; owed by lab = the platform share of bookings paid to the lab. The balance nets the two.', 'doctor-ak-portal' ); ?></p>

	<?php if ( empty( $lab_balances ) ) : ?>
		<p class="dak-empty-state"><?php esc_html_e( 'No outstanding lab balances match these filters.', 'doctor-ak-portal' ); ?></p>
	<?php else : ?>
		<div class="dak-data-table-wrap">
			<table class="dak-data-table dak-ui-table dak-billing-table dak-lab-billing-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Lab', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Paid bookings', 'doctor-ak-portal' ); ?></th>
						<th scope="col" class="dak-col-num"><?php esc_html_e( 'Owed to lab', 'doctor-ak-portal' ); ?></th>
						<th scope="col" class="dak-col-num"><?php esc_html_e( 'Owed by lab', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Direction', 'doctor-ak-portal' ); ?></th>
						<th scope="col" class="dak-col-num"><?php esc_html_e( 'Balance', 'doctor-ak-portal' ); ?></th>
						<th scope="col" class="dak-col-actions"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $lab_balances as $dak_row ) : ?>
						<?php list( $dak_dir_label, $dak_dir_class ) = $dak_direction( $dak_row['balance'] ); ?>
						<tr data-row>
							<td class="dak-col-primary" data-label="<?php esc_attr_e( 'Lab', 'doctor-ak-portal' ); ?>">
								<span class="dak-cell-strong"><?php echo esc_html( $dak_row['lab_name'] ); ?></span>
								<span class="dak-cell-sub">
									<?php
									/* translators: 1: total paid, 2: platform share. */
									echo esc_html( sprintf( __( '%1$s paid · platform %2$s', 'doctor-ak-portal' ), $dak_signed( $dak_row['gross'] ), $dak_signed( $dak_row['platform_share'] ) ) );
									?>
								</span>
							</td>
							<td class="is-tabular" data-label="<?php esc_attr_e( 'Paid bookings', 'doctor-ak-portal' ); ?>"><?php echo esc_html( number_format_i18n( $dak_row['bookings'] ) ); ?></td>
							<td class="dak-col-num" data-label="<?php esc_attr_e( 'Owed to lab', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_signed( $dak_row['held_by_platform'] ) ); ?></td>
							<td class="dak-col-num" data-label="<?php esc_attr_e( 'Owed by lab', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_signed( $dak_row['held_by_lab'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Direction', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo esc_attr( $dak_dir_class ); ?>"><?php echo esc_html( $dak_dir_label ); ?></span></td>
							<td class="dak-col-num" data-label="<?php esc_attr_e( 'Balance', 'doctor-ak-portal' ); ?>"><span class="dak-cell-strong"><?php echo esc_html( call_user_func( $dak_money, abs( $dak_row['balance'] ) ) ); ?></span></td>
							<td class="dak-col-actions" data-label="<?php esc_attr_e( 'Actions', 'doctor-ak-portal' ); ?>">
								<div class="dak-row-actions">
									<button type="button" class="dak-text-action dak-lab-billing-view" data-lab-id="<?php echo esc_attr( $dak_row['lab_id'] ); ?>" data-lab-name="<?php echo esc_attr( $dak_row['lab_name'] ); ?>"><?php esc_html_e( 'View bookings', 'doctor-ak-portal' ); ?></button>
									<a class="dak-text-action" href="<?php echo esc_url( \DoctorAKPortal\Frontend\Lab_Billing_Handler::statement_download_url( $dak_row['lab_id'], $filters['date_from'], $filters['date_to'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Statement', 'doctor-ak-portal' ); ?></a>
									<?php if ( $dak_selected_lab !== (int) $dak_row['lab_id'] ) : ?>
										<a class="dak-text-action" href="<?php echo esc_url( add_query_arg( array_filter( array( 'lab_id' => $dak_row['lab_id'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'] ) ), $dak_labs_url ) ); ?>"><?php esc_html_e( 'Settle', 'doctor-ak-portal' ); ?></a>
									<?php endif; ?>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<div class="dak-portal dak-modal" id="dak-billing-details-modal" aria-hidden="true">
	<div class="dak-modal-overlay" id="dak-billing-details-overlay"></div>

	<div class="dak-modal-dialog dak-modal-dialog-form" role="dialog" aria-modal="true" aria-labelledby="dak-billing-details-title">
		<div class="dak-modal-header">
			<h2 id="dak-billing-details-title"><?php esc_html_e( 'Bookings', 'doctor-ak-portal' ); ?></h2>
			<button type="button" class="dak-modal-close" id="dak-billing-details-close" aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>
		</div>

		<div class="dak-modal-body" id="dak-billing-details-body">
			<p class="dak-empty-state"><?php esc_html_e( 'Loading…', 'doctor-ak-portal' ); ?></p>
		</div>
	</div>
</div>

<?php if ( $dak_selected_lab > 0 && null !== $outstanding ) : ?>
	<?php list( $dak_out_label, $dak_out_class ) = $dak_direction( $outstanding['balance'] ); ?>
	<section class="dak-form-card dak-billing-settlement" id="dak-lab-settlement-panel" data-lab-id="<?php echo esc_attr( $dak_selected_lab ); ?>" aria-labelledby="dak-lab-settlement-title">
		<div class="dak-form-card-header">
			<h2 id="dak-lab-settlement-title"><?php echo esc_html( sprintf( /* translators: %s: lab name. */ __( 'Settlement — %s', 'doctor-ak-portal' ), $lab_options[ $dak_selected_lab ] ) ); ?></h2>
			<p><?php esc_html_e( 'What is outstanding (not yet settled) for this lab in the dates above, and a new settlement for a period. Creating a settlement takes that period’s bookings out of the balance; then mark it Paid when you’ve paid the lab, or Received when the lab has paid you.', 'doctor-ak-portal' ); ?></p>
		</div>
		<div class="dak-form-card-body">
			<dl class="dak-detail-list dak-settlement-figures">
				<div><dt><?php esc_html_e( 'Owed to lab (paid to the platform)', 'doctor-ak-portal' ); ?></dt><dd class="is-tabular"><?php echo esc_html( $dak_signed( $outstanding['held_by_platform'] ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Owed by lab (paid to the lab)', 'doctor-ak-portal' ); ?></dt><dd class="is-tabular"><?php echo esc_html( $dak_signed( $outstanding['held_by_lab'] ) ); ?></dd></div>
				<div class="is-total"><dt><?php esc_html_e( 'Currently outstanding', 'doctor-ak-portal' ); ?></dt><dd><span class="is-tabular"><?php echo esc_html( call_user_func( $dak_money, abs( $outstanding['balance'] ) ) ); ?></span> <span class="dak-status-pill <?php echo esc_attr( $dak_out_class ); ?>"><?php echo esc_html( $dak_out_label ); ?></span></dd></div>
			</dl>

			<?php if ( $outstanding['bookings'] > 0 || abs( $outstanding['balance'] ) > 0.009 ) : ?>
				<form id="dak-lab-create-settlement-form" class="dak-list-filters dak-settlement-form">
					<div class="dak-field">
						<label for="dak-lab-settlement-period-start"><?php esc_html_e( 'Period start', 'doctor-ak-portal' ); ?></label>
						<input type="date" id="dak-lab-settlement-period-start" value="<?php echo esc_attr( '' !== $filters['date_from'] ? $filters['date_from'] : ( '' !== $oldest_date ? $oldest_date : gmdate( 'Y-m-01' ) ) ); ?>" required>
					</div>
					<div class="dak-field">
						<label for="dak-lab-settlement-period-end"><?php esc_html_e( 'Period end', 'doctor-ak-portal' ); ?></label>
						<input type="date" id="dak-lab-settlement-period-end" value="<?php echo esc_attr( '' !== $filters['date_to'] ? $filters['date_to'] : current_time( 'Y-m-d' ) ); ?>" required>
					</div>
					<div class="dak-field is-search">
						<label for="dak-lab-settlement-notes"><?php esc_html_e( 'Notes', 'doctor-ak-portal' ); ?> <span class="dak-optional"><?php esc_html_e( '(optional)', 'doctor-ak-portal' ); ?></span></label>
						<input type="text" id="dak-lab-settlement-notes" placeholder="<?php esc_attr_e( 'e.g. bank transfer reference', 'doctor-ak-portal' ); ?>">
					</div>
					<div class="dak-list-filter-actions">
						<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Create settlement', 'doctor-ak-portal' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
		</div>
	</section>

	<section class="dak-results" aria-labelledby="dak-lab-settlement-history-title">
		<div class="dak-results-tools">
			<h2 class="dak-results-title" id="dak-lab-settlement-history-title"><?php esc_html_e( 'Settlement history', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $settlements ) ) ); ?></span></h2>
		</div>

		<?php if ( empty( $settlements ) ) : ?>
			<p class="dak-empty-state"><?php esc_html_e( 'No settlements recorded yet for this lab.', 'doctor-ak-portal' ); ?></p>
		<?php else : ?>
			<div class="dak-data-table-wrap">
				<table class="dak-data-table dak-ui-table dak-settlements-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Period', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Notes', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Direction', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'doctor-ak-portal' ); ?></th>
							<th scope="col" class="dak-col-num"><?php esc_html_e( 'Amount', 'doctor-ak-portal' ); ?></th>
							<th scope="col" class="dak-col-actions"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $settlements as $dak_settlement ) : ?>
							<?php
							$dak_is_pending = \DoctorAKPortal\Includes\Lab_Settlements::STATUS_PENDING === $dak_settlement['status'];
							$dak_can_pay    = in_array( $dak_settlement['direction'], array( \DoctorAKPortal\Includes\Lab_Settlements::DIRECTION_PAYABLE_TO_LAB, \DoctorAKPortal\Includes\Lab_Settlements::DIRECTION_SETTLED ), true );
							$dak_can_get    = in_array( $dak_settlement['direction'], array( \DoctorAKPortal\Includes\Lab_Settlements::DIRECTION_RECEIVABLE_FROM_LAB, \DoctorAKPortal\Includes\Lab_Settlements::DIRECTION_SETTLED ), true );
							list( $dak_set_label ) = $dak_direction( $dak_settlement['closing_balance'] );
							?>
							<tr data-row>
								<td class="dak-col-primary dak-col-nowrap" data-label="<?php esc_attr_e( 'Period', 'doctor-ak-portal' ); ?>">
									<span class="dak-cell-strong is-tabular"><?php echo esc_html( \DoctorAKPortal\Includes\Dashboard_Format::date( $dak_settlement['period_start'], $dak_settlement['period_start'] ) . ' – ' . \DoctorAKPortal\Includes\Dashboard_Format::date( $dak_settlement['period_end'], $dak_settlement['period_end'] ) ); ?></span>
								</td>
								<td data-label="<?php esc_attr_e( 'Notes', 'doctor-ak-portal' ); ?>"><?php if ( '' !== $dak_settlement['notes'] ) : ?><?php echo esc_html( $dak_settlement['notes'] ); ?><?php else : ?><span class="dak-cell-sub"><?php esc_html_e( 'No notes', 'doctor-ak-portal' ); ?></span><?php endif; ?></td>
								<td data-label="<?php esc_attr_e( 'Direction', 'doctor-ak-portal' ); ?>"><?php echo esc_html( $dak_set_label ); ?></td>
								<td class="dak-col-status" data-label="<?php esc_attr_e( 'Status', 'doctor-ak-portal' ); ?>"><span class="dak-status-pill <?php echo $dak_is_pending ? 'dak-status-pill-is-pending' : 'dak-status-pill-is-active'; ?>"><?php echo esc_html( $dak_is_pending ? __( 'Pending', 'doctor-ak-portal' ) : ( \DoctorAKPortal\Includes\Lab_Settlements::STATUS_PAID === $dak_settlement['status'] ? __( 'Paid', 'doctor-ak-portal' ) : __( 'Received', 'doctor-ak-portal' ) ) ); ?></span></td>
								<td class="dak-col-num" data-label="<?php esc_attr_e( 'Amount', 'doctor-ak-portal' ); ?>"><span class="dak-cell-strong"><?php echo esc_html( call_user_func( $dak_money, abs( $dak_settlement['closing_balance'] ) ) ); ?></span></td>
								<td class="dak-col-actions" data-label="<?php esc_attr_e( 'Actions', 'doctor-ak-portal' ); ?>">
									<?php if ( $dak_is_pending ) : ?>
										<div class="dak-row-actions">
											<?php if ( $dak_can_pay ) : ?>
												<button type="button" class="dak-text-action dak-lab-mark-paid" data-settlement-id="<?php echo esc_attr( $dak_settlement['id'] ); ?>"><?php esc_html_e( 'Mark paid', 'doctor-ak-portal' ); ?></button>
											<?php endif; ?>
											<?php if ( $dak_can_get ) : ?>
												<button type="button" class="dak-text-action dak-lab-mark-received" data-settlement-id="<?php echo esc_attr( $dak_settlement['id'] ); ?>"><?php esc_html_e( 'Mark received', 'doctor-ak-portal' ); ?></button>
											<?php endif; ?>
										</div>
									<?php else : ?>
										<span class="dak-cell-sub"><?php echo esc_html( '' !== $dak_settlement['settled_at'] ? \DoctorAKPortal\Includes\Dashboard_Format::date( $dak_settlement['settled_at'], $dak_settlement['settled_at'] ) : __( 'Done', 'doctor-ak-portal' ) ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
<?php endif; ?>
</div>

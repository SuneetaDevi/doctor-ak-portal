<?php
/**
 * Partial: a doctor change request's before/after table — shared by the
 * admin "Profile Changes" section and the doctor's own tabs. A pending
 * request is compared with what's live now; a reviewed one only lists what
 * was requested (today's live data says nothing about that moment).
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array $dak_change Decoded request with 'diff' (Doctor_Change_Requests::diff_rows()), 'action' and 'status'.
 */

use DoctorAKPortal\Includes\Doctor_Change_Requests;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_change_is_create   = Doctor_Change_Requests::ACTION_CREATE === $dak_change['action'];
$dak_change_is_delete   = Doctor_Change_Requests::ACTION_DELETE === $dak_change['action'];
$dak_change_show_before = Doctor_Change_Requests::STATUS_PENDING === $dak_change['status'];
?>
<?php if ( empty( $dak_change['diff'] ) ) : ?>
	<p class="dak-change-diff-empty">
		<?php
		echo esc_html(
			$dak_change_show_before
				? __( 'The clinic or service this change refers to no longer exists, so it can’t be applied.', 'doctor-ak-portal' )
				: __( 'No details to show — the clinic or service has since been removed.', 'doctor-ak-portal' )
		);
		?>
	</p>
<?php else : ?>
	<div class="dak-data-table-wrap">
		<table class="dak-change-diff">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Field', 'doctor-ak-portal' ); ?></th>
					<?php if ( $dak_change_show_before ) : ?>
						<th scope="col"><?php esc_html_e( 'Now on the website', 'doctor-ak-portal' ); ?></th>
					<?php endif; ?>
					<th scope="col"><?php esc_html_e( 'Requested', 'doctor-ak-portal' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $dak_change['diff'] as $dak_diff_row ) : ?>
					<?php
					// Reviewed removals list what was removed (the "before" values).
					$dak_after = $dak_change_is_delete
						? ( $dak_change_show_before ? '' : $dak_diff_row['before'] )
						: $dak_diff_row['after'];
					?>
					<tr class="<?php echo $dak_change_show_before && $dak_diff_row['changed'] ? 'is-changed' : 'is-same'; ?>">
						<th scope="row"><?php echo esc_html( $dak_diff_row['label'] ); ?></th>
						<?php if ( $dak_change_show_before ) : ?>
							<td class="dak-change-before"><?php echo $dak_change_is_create ? '<span class="dak-change-none">' . esc_html__( 'New', 'doctor-ak-portal' ) . '</span>' : ( '' !== $dak_diff_row['before'] ? nl2br( esc_html( $dak_diff_row['before'] ) ) : '&mdash;' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piecewise. ?></td>
						<?php endif; ?>
						<td class="dak-change-after"><?php echo $dak_change_is_delete && $dak_change_show_before ? '<span class="dak-change-removed">' . esc_html__( 'Removed', 'doctor-ak-portal' ) . '</span>' : ( '' !== $dak_after ? nl2br( esc_html( $dak_after ) ) : '&mdash;' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piecewise. ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>

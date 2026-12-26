<?php
/**
 * Template: "Clinic" admin table — the master list of physical clinics
 * (Country/City/Area/Name) doctors get aligned to from the "Doctor Sessions"
 * form, see Clinic_Locations.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array $clinic_locations Rows from Clinic_Locations::get_all().
 * @var array $duplicate_groups Clinic_Locations::duplicate_groups() — same clinic entered more than once.
 * @var array $clinic_doctors   Clinic ID => doctors there, see Admin_Dashboard::clinic_doctors().
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$duplicate_groups = isset( $duplicate_groups ) ? (array) $duplicate_groups : array();
$clinic_doctors   = isset( $clinic_doctors ) ? (array) $clinic_doctors : array();

/** One or two initials for a doctor without a photo. */
$dak_clinic_initials = function ( $name ) {
	$initials = '';

	foreach ( array_slice( preg_split( '/\s+/', trim( preg_replace( '/^Dr\.\s*/', '', (string) $name ) ) ), 0, 2 ) as $word ) {
		if ( '' !== $word ) {
			$initials .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
		}
	}

	return '' !== $initials ? $initials : '?';
};
?>
<div class="dak-list-page">
<div class="dak-page-head">
	<div>
		<h1><?php esc_html_e( 'Clinic', 'doctor-ak-portal' ); ?></h1>
		<p><?php esc_html_e( 'The master list of clinic locations. Doctors are aligned to one of these from the Doctor Sessions form.', 'doctor-ak-portal' ); ?></p>
	</div>
	<button type="button" class="dak-button dak-button-primary" id="dak-admin-clinic-location-add"><?php esc_html_e( '+ Add Clinic', 'doctor-ak-portal' ); ?></button>
</div>

<?php if ( ! empty( $duplicate_groups ) ) : ?>
	<section class="dak-results dak-clinic-duplicates" aria-labelledby="dak-clinic-duplicates-title">
		<div class="dak-alert dak-alert-info">
			<strong id="dak-clinic-duplicates-title">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of clinics that appear more than once. */
						_n( '%d clinic appears more than once', '%d clinics appear more than once', count( $duplicate_groups ), 'doctor-ak-portal' ),
						count( $duplicate_groups )
					)
				);
				?>
			</strong>
			<?php esc_html_e( 'For each one, click "Keep this one" on the correct copy. Doctors, prices, patients and receptionists linked to the other copies are moved to it, then the other copies are deleted.', 'doctor-ak-portal' ); ?>
		</div>

		<?php foreach ( $duplicate_groups as $dak_group ) : ?>
			<?php $dak_group_ids = wp_list_pluck( $dak_group, 'id' ); ?>
			<div class="dak-data-table-wrap dak-clinic-duplicate-group">
				<table class="dak-data-table dak-ui-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Clinic', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Location', 'doctor-ak-portal' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Doctors linked', 'doctor-ak-portal' ); ?></th>
							<th scope="col" class="dak-col-actions"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $dak_group as $dak_row ) : ?>
							<?php $dak_others = array_values( array_diff( $dak_group_ids, array( $dak_row['id'] ) ) ); ?>
							<tr>
								<td class="dak-col-primary" data-label="<?php esc_attr_e( 'Clinic', 'doctor-ak-portal' ); ?>">
									<span class="dak-cell-stack">
										<span class="dak-cell-primary"><?php echo esc_html( $dak_row['name'] ); ?></span>
										<span class="dak-cell-sub"><?php echo esc_html( '' !== $dak_row['address'] ? $dak_row['address'] : __( 'No street address', 'doctor-ak-portal' ) ); ?></span>
									</span>
								</td>
								<td data-label="<?php esc_attr_e( 'Location', 'doctor-ak-portal' ); ?>">
									<?php echo esc_html( implode( ', ', array_filter( array( $dak_row['area_label'], $dak_row['city_label'] ) ) ) ); ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Doctors linked', 'doctor-ak-portal' ); ?>" class="is-tabular">
									<?php echo esc_html( number_format_i18n( $dak_row['doctors_count'] ) ); ?>
								</td>
								<td class="dak-col-actions" data-label="<?php esc_attr_e( 'Actions', 'doctor-ak-portal' ); ?>">
									<button
										type="button"
										class="dak-button dak-button-secondary dak-button-sm"
										data-admin-clinic-location-merge
										data-keep-id="<?php echo esc_attr( $dak_row['id'] ); ?>"
										data-merge-ids="<?php echo esc_attr( implode( ',', $dak_others ) ); ?>"
										data-name="<?php echo esc_attr( $dak_row['name'] ); ?>"
									><?php esc_html_e( 'Keep this one', 'doctor-ak-portal' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>
	</section>
<?php endif; ?>

<section class="dak-results" id="dak-clinic-locations-list" aria-labelledby="dak-clinic-locations-title">
	<div class="dak-results-tools">
		<h2 class="dak-results-title" id="dak-clinic-locations-title"><?php esc_html_e( 'Clinics', 'doctor-ak-portal' ); ?><span class="dak-results-count"><?php echo esc_html( number_format_i18n( count( $clinic_locations ) ) ); ?></span></h2>
		<?php if ( ! empty( $clinic_locations ) ) : ?>
			<div class="dak-dashboard-search dak-list-search-box">
				<span class="dak-dashboard-search-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8.5" r="5.5"/><path d="M16.5 16.5l-3.6-3.6"/></svg></span>
				<input type="search" data-list-search="#dak-clinic-locations-list" placeholder="<?php esc_attr_e( 'Search clinics', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Search clinics', 'doctor-ak-portal' ); ?>">
			</div>
		<?php endif; ?>
	</div>

	<?php if ( empty( $clinic_locations ) ) : ?>
		<p class="dak-empty-state"><?php esc_html_e( 'No clinics added yet.', 'doctor-ak-portal' ); ?></p>
	<?php else : ?>
		<div class="dak-data-table-wrap">
			<table class="dak-data-table dak-ui-table dak-clinic-locations-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Clinic', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Doctors', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Location', 'doctor-ak-portal' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Contact', 'doctor-ak-portal' ); ?></th>
						<th scope="col" class="dak-col-actions"><?php esc_html_e( 'Actions', 'doctor-ak-portal' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $clinic_locations as $clinic_location ) : ?>
						<?php
						$dak_place   = implode( ', ', array_filter( array( $clinic_location['area_label'], $clinic_location['city_label'] ) ) );
						$dak_doctors = isset( $clinic_doctors[ $clinic_location['id'] ] ) ? $clinic_doctors[ $clinic_location['id'] ] : array();
						$dak_count   = count( $dak_doctors );
						/* translators: %d: number of doctors. */
						$dak_count_label = $dak_count ? sprintf( _n( '%d doctor', '%d doctors', $dak_count, 'doctor-ak-portal' ), $dak_count ) : __( 'No doctors yet', 'doctor-ak-portal' );
						$dak_open_label  = sprintf( /* translators: %s: clinic name. */ __( 'Open %s and its doctors', 'doctor-ak-portal' ), $clinic_location['name'] );
						// Searching a doctor's name finds their clinics too.
						$dak_search_text = strtolower( $clinic_location['name'] . ' ' . $clinic_location['address'] . ' ' . $clinic_location['area_label'] . ' ' . $clinic_location['city_label'] . ' ' . implode( ' ', wp_list_pluck( $dak_doctors, 'name' ) ) );
						?>
						<tr id="dak-clinic-location-<?php echo esc_attr( $clinic_location['id'] ); ?>" class="dak-clinic-row" data-row data-clinic-location-row="<?php echo esc_attr( $clinic_location['id'] ); ?>" data-clinic-open-row="<?php echo esc_attr( $clinic_location['id'] ); ?>" data-list-search-row data-list-search-text="<?php echo esc_attr( $dak_search_text ); ?>">
							<td class="dak-col-primary" data-label="<?php esc_attr_e( 'Clinic', 'doctor-ak-portal' ); ?>">
								<div class="dak-cell-identity">
									<?php // The clinic's logo (from Add/Edit Clinic), or its initials. ?>
									<?php if ( '' !== $clinic_location['logo_url'] ) : ?>
										<span class="dak-avatar dak-avatar-sm dak-clinic-mark dak-clinic-logo" aria-hidden="true"><img src="<?php echo esc_url( $clinic_location['logo_url'] ); ?>" alt="" width="36" height="36" loading="lazy" decoding="async"></span>
									<?php else : ?>
										<span class="dak-avatar dak-avatar-sm dak-clinic-mark" aria-hidden="true"><?php echo esc_html( $dak_clinic_initials( $clinic_location['name'] ) ); ?></span>
									<?php endif; ?>
									<span class="dak-cell-stack">
										<button type="button" class="dak-clinic-open dak-cell-primary" data-clinic-doctors-open="<?php echo esc_attr( $clinic_location['id'] ); ?>" aria-label="<?php echo esc_attr( $dak_open_label ); ?>"><?php echo esc_html( $clinic_location['name'] ); ?></button>
										<span class="dak-cell-sub"><?php echo esc_html( '' !== $clinic_location['address'] ? $clinic_location['address'] : __( 'No street address', 'doctor-ak-portal' ) ); ?></span>
										<?php echo \DoctorAKPortal\Includes\Dashboard_Format::map_link_html( $clinic_location['map_url'], $clinic_location['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside map_link_html(). ?>
									</span>
								</div>
							</td>
							<td data-label="<?php esc_attr_e( 'Doctors', 'doctor-ak-portal' ); ?>">
								<button type="button" class="dak-clinic-doctor-count<?php echo $dak_count ? '' : ' is-empty'; ?>" data-clinic-doctors-open="<?php echo esc_attr( $clinic_location['id'] ); ?>" aria-label="<?php echo esc_attr( $dak_count_label . ' — ' . $dak_open_label ); ?>">
									<?php if ( $dak_count ) : ?>
										<span class="dak-clinic-faces" aria-hidden="true">
											<?php foreach ( array_slice( $dak_doctors, 0, 3 ) as $dak_doc ) : ?>
												<span class="dak-avatar dak-avatar-xs">
													<?php if ( '' !== $dak_doc['avatar_url'] ) : ?>
														<img src="<?php echo esc_url( $dak_doc['avatar_url'] ); ?>" alt="">
													<?php else : ?>
														<?php echo esc_html( $dak_clinic_initials( $dak_doc['name'] ) ); ?>
													<?php endif; ?>
												</span>
											<?php endforeach; ?>
										</span>
									<?php endif; ?>
									<span><?php echo esc_html( $dak_count_label ); ?></span>
								</button>
							</td>
							<td data-label="<?php esc_attr_e( 'Location', 'doctor-ak-portal' ); ?>">
								<span class="dak-cell-stack">
									<span><?php echo esc_html( '' !== $dak_place ? $dak_place : '—' ); ?></span>
									<span class="dak-cell-sub"><?php echo esc_html( $clinic_location['country_label'] ); ?></span>
									<span class="dak-cell-sub"><?php echo null !== $clinic_location['latitude'] ? esc_html__( 'Map coordinates set', 'doctor-ak-portal' ) : esc_html__( 'No map coordinates', 'doctor-ak-portal' ); ?></span>
								</span>
							</td>
							<td data-label="<?php esc_attr_e( 'Contact', 'doctor-ak-portal' ); ?>">
								<?php if ( '' === (string) $clinic_location['phone'] && '' === (string) $clinic_location['contact_email'] ) : ?>
									<span class="dak-cell-sub"><?php esc_html_e( 'Not set', 'doctor-ak-portal' ); ?></span>
								<?php else : ?>
									<span class="dak-cell-stack">
										<?php if ( '' !== (string) $clinic_location['phone'] ) : ?>
											<span class="is-tabular"><?php echo esc_html( $clinic_location['phone'] ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== (string) $clinic_location['contact_email'] ) : ?>
											<span class="dak-cell-sub dak-cell-email"><?php echo \DoctorAKPortal\Includes\Dashboard_Format::email_html( $clinic_location['contact_email'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside email_html(). ?></span>
										<?php endif; ?>
									</span>
								<?php endif; ?>
							</td>
							<td class="dak-col-actions" data-label="<?php esc_attr_e( 'Actions', 'doctor-ak-portal' ); ?>">
								<div class="dak-row-actions">
									<button
										type="button"
										class="dak-text-action"
										data-admin-clinic-location-edit
										data-id="<?php echo esc_attr( $clinic_location['id'] ); ?>"
										data-name="<?php echo esc_attr( $clinic_location['name'] ); ?>"
										data-address="<?php echo esc_attr( $clinic_location['address'] ); ?>"
										data-country="<?php echo esc_attr( $clinic_location['country'] ); ?>"
										data-city="<?php echo esc_attr( $clinic_location['city'] ); ?>"
										data-area="<?php echo esc_attr( $clinic_location['area'] ); ?>"
										data-phone="<?php echo esc_attr( $clinic_location['phone'] ); ?>"
										data-contact-email="<?php echo esc_attr( $clinic_location['contact_email'] ); ?>"
										data-keywords="<?php echo esc_attr( $clinic_location['keywords'] ); ?>"
										data-coordinates="<?php echo esc_attr( null !== $clinic_location['latitude'] ? $clinic_location['latitude'] . ', ' . $clinic_location['longitude'] : '' ); ?>"
										data-logo-id="<?php echo esc_attr( $clinic_location['logo_url'] ? $clinic_location['logo_id'] : '' ); ?>"
										data-logo-url="<?php echo esc_url( $clinic_location['logo_url'] ); ?>"
										aria-label="<?php echo esc_attr( sprintf( /* translators: %s: clinic name. */ __( 'Edit %s', 'doctor-ak-portal' ), $clinic_location['name'] ) ); ?>"
									><?php esc_html_e( 'Edit', 'doctor-ak-portal' ); ?></button>
									<details class="dak-row-menu">
										<summary class="dak-row-menu-toggle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: clinic name. */ __( 'More actions for %s', 'doctor-ak-portal' ), $clinic_location['name'] ) ); ?>"><?php esc_html_e( 'More', 'doctor-ak-portal' ); ?></summary>
										<div class="dak-row-menu-panel" role="menu">
											<button type="button" class="dak-row-menu-item is-danger" role="menuitem" data-admin-clinic-location-delete data-id="<?php echo esc_attr( $clinic_location['id'] ); ?>"<?php echo \DoctorAKPortal\Includes\Dashboard_Format::confirm_delete_attrs( __( 'clinic', 'doctor-ak-portal' ), $clinic_location['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside confirm_delete_attrs(). ?>><?php esc_html_e( 'Delete clinic', 'doctor-ak-portal' ); ?></button>
										</div>
									</details>
								</div>

								<template data-clinic-doctors-template="<?php echo esc_attr( $clinic_location['id'] ); ?>" data-title="<?php echo esc_attr( $clinic_location['name'] ); ?>">
									<div class="dak-detail-group">
										<dl class="dak-detail-list">
											<dt><?php esc_html_e( 'Address', 'doctor-ak-portal' ); ?></dt>
											<dd><?php echo esc_html( '' !== $clinic_location['address'] ? $clinic_location['address'] : __( 'No street address', 'doctor-ak-portal' ) ); ?></dd>
											<dt><?php esc_html_e( 'Location', 'doctor-ak-portal' ); ?></dt>
											<dd><?php echo esc_html( implode( ', ', array_filter( array( $dak_place, $clinic_location['country_label'] ) ) ) ?: '—' ); ?></dd>
										</dl>
										<?php echo \DoctorAKPortal\Includes\Dashboard_Format::map_link_html( $clinic_location['map_url'], $clinic_location['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside map_link_html(). ?>
									</div>

									<div class="dak-detail-group">
										<h3 class="dak-detail-group-title"><?php echo esc_html( sprintf( /* translators: %s: "3 doctors". */ __( 'Doctors here (%s)', 'doctor-ak-portal' ), number_format_i18n( $dak_count ) ) ); ?></h3>
										<?php if ( ! $dak_count ) : ?>
											<p class="dak-cell-sub"><?php esc_html_e( 'No doctors work here yet. A doctor appears here once a clinic schedule at this clinic is added for them in Doctor Sessions.', 'doctor-ak-portal' ); ?></p>
										<?php else : ?>
											<ul class="dak-clinic-doctor-list">
												<?php foreach ( $dak_doctors as $dak_doc ) : ?>
													<?php
													// A few specialty tags, not the whole list: the rest
													// are counted in "+N more" (full list on hover).
													$dak_specs       = (array) $dak_doc['specialties'];
													$dak_specs_shown = array_slice( $dak_specs, 0, 3 );
													$dak_specs_more  = count( $dak_specs ) - count( $dak_specs_shown );
													?>
													<li class="dak-clinic-doctor">
														<span class="dak-avatar dak-clinic-doctor-avatar" aria-hidden="true">
															<?php if ( '' !== $dak_doc['avatar_url'] ) : ?>
																<img src="<?php echo esc_url( $dak_doc['avatar_url'] ); ?>" alt="">
															<?php else : ?>
																<?php echo esc_html( $dak_clinic_initials( $dak_doc['name'] ) ); ?>
															<?php endif; ?>
														</span>

														<div class="dak-clinic-doctor-body">
															<div class="dak-clinic-doctor-head">
																<a class="dak-clinic-doctor-name" href="<?php echo esc_url( $dak_doc['admin_url'] ); ?>"><?php echo esc_html( $dak_doc['name'] ); ?></a>
																<?php if ( $dak_doc['is_pending'] ) : ?>
																	<span class="dak-status-pill dak-status-pill-is-pending"><?php esc_html_e( 'Not approved', 'doctor-ak-portal' ); ?></span>
																<?php elseif ( $dak_doc['is_disabled'] ) : ?>
																	<span class="dak-status-pill dak-status-pill-is-neutral"><?php esc_html_e( 'Deactivated', 'doctor-ak-portal' ); ?></span>
																<?php endif; ?>
															</div>

															<?php if ( empty( $dak_specs ) ) : ?>
																<span class="dak-clinic-doctor-nospec"><?php esc_html_e( 'No specialization set', 'doctor-ak-portal' ); ?></span>
															<?php else : ?>
																<ul class="dak-clinic-doctor-specs" aria-label="<?php esc_attr_e( 'Specializations', 'doctor-ak-portal' ); ?>">
																	<?php foreach ( $dak_specs_shown as $dak_spec ) : ?>
																		<li><?php echo esc_html( $dak_spec ); ?></li>
																	<?php endforeach; ?>
																	<?php if ( $dak_specs_more > 0 ) : ?>
																		<li class="is-more" title="<?php echo esc_attr( implode( ', ', array_slice( $dak_specs, 3 ) ) ); ?>">
																			<?php
																			/* translators: %d: number of further specializations. */
																			echo esc_html( sprintf( _n( '+%d more', '+%d more', $dak_specs_more, 'doctor-ak-portal' ), $dak_specs_more ) );
																			?>
																			<span class="dak-visually-hidden">: <?php echo esc_html( implode( ', ', array_slice( $dak_specs, 3 ) ) ); ?></span>
																		</li>
																	<?php endif; ?>
																</ul>
															<?php endif; ?>
														</div>

														<div class="dak-clinic-doctor-actions">
															<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $dak_doc['admin_url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: doctor name. */ __( 'View %s’s details', 'doctor-ak-portal' ), $dak_doc['name'] ) ); ?>"><?php esc_html_e( 'View details', 'doctor-ak-portal' ); ?></a>
															<?php if ( '' !== $dak_doc['public_url'] ) : ?>
																<a class="dak-clinic-doctor-public" href="<?php echo esc_url( $dak_doc['public_url'] ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: doctor name. */ __( 'Public profile of %s (opens in a new tab)', 'doctor-ak-portal' ), $dak_doc['name'] ) ); ?>"><?php esc_html_e( 'Public profile', 'doctor-ak-portal' ); ?> <span aria-hidden="true">&#8599;</span></a>
															<?php endif; ?>
														</div>
													</li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
									</div>
								</template>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="dak-empty-state dak-results-empty dak-hidden" data-list-search-empty><?php esc_html_e( 'No clinics match your search.', 'doctor-ak-portal' ); ?></p>
	<?php endif; ?>
</section>
</div>
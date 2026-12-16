<?php
/**
 * Template: lab portal → Lab details & prices (Lab_Portal). The lab's
 * details, map point, home collection, walk-in / home-collection hours,
 * closed dates and price list. Sending it creates a change request
 * (Lab_Change_Requests) — the website changes only once an administrator
 * approves. With a request already waiting, the form starts from it.
 *
 * Field names match Dashboard → Lab Tests → Edit lab, so the same
 * validation applies (Labs::sanitize_from_request(), sanitize_prices()).
 * The platform share, active switch, logo and centres stay admin-only.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array      $lab             The lab now (Labs::find()).
 * @var array|null $pending         Its pending request.
 * @var string[]   $pending_summary What the pending request changes.
 * @var array|null $last_reviewed   The latest approved/rejected request, if newer than any pending one.
 * @var array      $prices          Live price rows, test_id => row.
 * @var array      $tests           Active catalog tests.
 * @var array      $days            Labs::days().
 * @var string     $post_url        admin-post.php.
 * @var string     $nonce           Nonce.
 * @var array      $actions         { order, upload, changes }.
 */

use DoctorAKPortal\Includes\Lab_Hours;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Start from the waiting request if there is one, else from the live lab.
$dak_f      = $pending ? (array) $pending['payload']['fields'] : array();
$dak_val    = function ( $key, $live ) use ( $dak_f ) {
	return array_key_exists( $key, $dak_f ) ? $dak_f[ $key ] : $live;
};
$dak_hours  = array(
	'lab'  => array_key_exists( 'visit_hours', $dak_f ) ? (array) Lab_Hours::decode( $dak_f['visit_hours'] ) : (array) $lab['visit_hours'],
	'home' => array_key_exists( 'home_hours', $dak_f ) ? (array) Lab_Hours::decode( $dak_f['home_hours'] ) : (array) $lab['home_hours'],
);
$dak_lat    = $dak_val( 'latitude', $lab['latitude'] );
$dak_lng    = $dak_val( 'longitude', $lab['longitude'] );
$dak_coords = null !== $dak_lat && '' !== $dak_lat ? $dak_lat . ', ' . $dak_lng : '';
$dak_rows   = $pending ? (array) $pending['payload']['prices'] : $prices;
$dak_home   = (bool) $dak_val( 'home_collection', $lab['home_collection'] );
$dak_dates  = $dak_val( 'blocked_dates', implode( ',', $lab['blocked_dates'] ) );
?>
<?php if ( $pending ) : ?>
	<div class="dak-alert dak-alert-info dak-lab-portal-pending" role="status">
		<strong><?php esc_html_e( 'Waiting for the clinic’s approval', 'doctor-ak-portal' ); ?></strong>
		<span><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'Sent %s. Until it’s approved, patients still see your current details and prices. Sending again replaces it.', 'doctor-ak-portal' ), date_i18n( get_option( 'date_format' ), strtotime( $pending['created_at'] ) ) ) ); ?></span>
		<?php if ( $pending_summary ) : ?>
			<ul>
				<?php foreach ( array_slice( $pending_summary, 0, 12 ) as $dak_line ) : ?>
					<li><?php echo esc_html( $dak_line ); ?></li>
				<?php endforeach; ?>
				<?php if ( count( $pending_summary ) > 12 ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: %d: number of more changes. */ __( '…and %d more', 'doctor-ak-portal' ), count( $pending_summary ) - 12 ) ); ?></li>
				<?php endif; ?>
			</ul>
		<?php endif; ?>
	</div>
<?php elseif ( $last_reviewed && 'rejected' === $last_reviewed['status'] ) : ?>
	<div class="dak-alert dak-alert-error" role="status">
		<?php
		echo esc_html(
			'' !== $last_reviewed['admin_note']
				/* translators: %s: the clinic's note. */
				? sprintf( __( 'Your last changes were not approved: %s', 'doctor-ak-portal' ), $last_reviewed['admin_note'] )
				: __( 'Your last changes were not approved. Please contact the clinic for details.', 'doctor-ak-portal' )
		);
		?>
	</div>
<?php endif; ?>

<form class="dak-form-card dak-form-card-padded dak-lab-form dak-admin-labs" method="post" action="<?php echo esc_url( $post_url ); ?>">
	<input type="hidden" name="action" value="<?php echo esc_attr( $actions['changes'] ); ?>">
	<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">

	<h2><?php esc_html_e( 'Lab details', 'doctor-ak-portal' ); ?></h2>

	<div class="dak-field-row">
		<div class="dak-field">
			<label for="dak-lp-name"><?php esc_html_e( 'Lab name', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-name" name="name" required value="<?php echo esc_attr( $dak_val( 'name', $lab['name'] ) ); ?>">
		</div>
		<div class="dak-field">
			<label for="dak-lp-phone"><?php esc_html_e( 'Phone', 'doctor-ak-portal' ); ?></label>
			<input type="tel" id="dak-lp-phone" name="phone" value="<?php echo esc_attr( $dak_val( 'phone', $lab['phone'] ) ); ?>">
		</div>
	</div>

	<div class="dak-field-row">
		<div class="dak-field">
			<label for="dak-lp-city"><?php esc_html_e( 'City', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-city" name="city" required value="<?php echo esc_attr( $dak_val( 'city', $lab['city'] ) ); ?>">
		</div>
		<div class="dak-field">
			<label for="dak-lp-areas"><?php esc_html_e( 'Areas you collect from at home (comma separated; blank = whole city)', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-areas" name="areas" value="<?php echo esc_attr( $dak_val( 'areas', implode( ', ', $lab['areas'] ) ) ); ?>">
		</div>
	</div>

	<div class="dak-field-row">
		<div class="dak-field">
			<label for="dak-lp-address"><?php esc_html_e( 'Main address', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-address" name="address" value="<?php echo esc_attr( $dak_val( 'address', $lab['address'] ) ); ?>">
		</div>
		<div class="dak-field">
			<label for="dak-lp-area"><?php esc_html_e( 'Area of the main address', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-area" name="area" value="<?php echo esc_attr( $dak_val( 'area', $lab['area'] ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Gulshan-e-Iqbal', 'doctor-ak-portal' ); ?>">
		</div>
	</div>

	<div class="dak-field-row">
		<div class="dak-field">
			<label for="dak-lp-coords"><?php esc_html_e( 'Map point (latitude, longitude)', 'doctor-ak-portal' ); ?></label>
			<input type="text" id="dak-lp-coords" name="coordinates" value="<?php echo esc_attr( $dak_coords ); ?>" placeholder="24.8138, 67.0299" inputmode="decimal" aria-describedby="dak-lp-coords-help">
			<small id="dak-lp-coords-help" class="dak-field-hint"><?php esc_html_e( 'In Google Maps, right-click your lab and click the numbers to copy them. Patients see how far you are.', 'doctor-ak-portal' ); ?></small>
		</div>
	</div>

	<div class="dak-field-row">
		<label class="dak-lab-check">
			<input type="checkbox" name="home_collection" value="1"<?php checked( $dak_home ); ?>>
			<span><?php esc_html_e( 'We collect samples at home', 'doctor-ak-portal' ); ?></span>
		</label>
		<div class="dak-field">
			<label for="dak-lp-fee"><?php esc_html_e( 'Home collection fee (Rs.)', 'doctor-ak-portal' ); ?></label>
			<input type="number" id="dak-lp-fee" name="home_collection_fee" min="0" step="1" value="<?php echo esc_attr( (float) $dak_val( 'home_collection_fee', $lab['home_collection_fee'] ) ); ?>">
		</div>
	</div>

	<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Hours', 'doctor-ak-portal' ); ?></h3>
	<p class="dak-field-hint"><?php esc_html_e( 'Patients can only book times inside these hours. Untick a day to close it.', 'doctor-ak-portal' ); ?></p>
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

	<div class="dak-field-row">
		<div class="dak-field">
			<label for="dak-lp-slot"><?php esc_html_e( 'Booking slot length', 'doctor-ak-portal' ); ?></label>
			<select id="dak-lp-slot" name="slot_minutes">
				<?php foreach ( Lab_Hours::SLOT_LENGTHS as $dak_len ) : ?>
					<option value="<?php echo esc_attr( $dak_len ); ?>"<?php selected( $dak_len, (int) $dak_val( 'slot_minutes', $lab['slot_minutes'] ) ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'doctor-ak-portal' ), $dak_len ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="dak-field" data-dak-date-list>
			<label for="dak-lp-blocked"><?php esc_html_e( 'Closed dates — days you take no bookings', 'doctor-ak-portal' ); ?></label>
			<textarea id="dak-lp-blocked" name="blocked_dates" rows="2" placeholder="2026-12-25"><?php echo esc_textarea( str_replace( ',', "\n", (string) $dak_dates ) ); ?></textarea>
		</div>
	</div>

	<h3 class="dak-lab-form-sub"><?php esc_html_e( 'Price per test', 'doctor-ak-portal' ); ?></h3>
	<p class="dak-field-hint"><?php esc_html_e( 'Leave a price blank if you don’t offer the test. “Was” is your usual price, shown struck through.', 'doctor-ak-portal' ); ?></p>
	<input type="search" class="dak-lab-price-filter" placeholder="<?php esc_attr_e( 'Filter tests…', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Filter tests', 'doctor-ak-portal' ); ?>" oninput="var q=this.value.toLowerCase();this.parentNode.querySelectorAll('[data-lab-price-row]').forEach(function(r){r.hidden=q&&r.getAttribute('data-lab-price-row').indexOf(q)===-1;});">
	<div class="dak-lab-prices dak-lab-prices-rich">
		<?php foreach ( $tests as $test ) : ?>
			<?php $dak_row = isset( $dak_rows[ $test['id'] ] ) ? (array) $dak_rows[ $test['id'] ] : null; ?>
			<div class="dak-lab-price" data-lab-price-row="<?php echo esc_attr( mb_strtolower( $test['name'] . ' ' . $test['keywords'] ) ); ?>">
				<span class="dak-lab-price-name"><?php echo esc_html( $test['name'] ); ?></span>
				<span class="dak-lab-price-inputs">
					<label class="dak-lab-price-input">
						<span><?php esc_html_e( 'Rs.', 'doctor-ak-portal' ); ?></span>
						<input type="number" name="prices[<?php echo esc_attr( $test['id'] ); ?>][price]" min="0" step="1" inputmode="numeric" value="<?php echo $dak_row ? esc_attr( (float) $dak_row['price'] ) : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Price for %s', 'doctor-ak-portal' ), $test['name'] ) ); ?>">
					</label>
					<label class="dak-lab-price-input">
						<span><?php esc_html_e( 'Was', 'doctor-ak-portal' ); ?></span>
						<input type="number" name="prices[<?php echo esc_attr( $test['id'] ); ?>][original_price]" min="0" step="1" inputmode="numeric" value="<?php echo $dak_row && $dak_row['original_price'] > 0 ? esc_attr( (float) $dak_row['original_price'] ) : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: test name. */ __( 'Usual price for %s', 'doctor-ak-portal' ), $test['name'] ) ); ?>">
					</label>
					<label class="dak-lab-check dak-lab-price-flag" title="<?php esc_attr_e( 'Home sampling available for this test', 'doctor-ak-portal' ); ?>">
						<input type="checkbox" name="prices[<?php echo esc_attr( $test['id'] ); ?>][home_sampling]" value="1"<?php checked( ! $dak_row || ! empty( $dak_row['home_sampling'] ) ); ?>>
						<span><?php esc_html_e( 'Home', 'doctor-ak-portal' ); ?></span>
					</label>
					<label class="dak-lab-check dak-lab-price-flag" title="<?php esc_attr_e( 'Offered — untick to hide it without losing the price', 'doctor-ak-portal' ); ?>">
						<input type="checkbox" name="prices[<?php echo esc_attr( $test['id'] ); ?>][active]" value="1"<?php checked( ! $dak_row || ! empty( $dak_row['active'] ) ); ?>>
						<span><?php esc_html_e( 'On', 'doctor-ak-portal' ); ?></span>
					</label>
				</span>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="dak-lab-form-actions">
		<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Send for approval', 'doctor-ak-portal' ); ?></button>
	</div>
</form>

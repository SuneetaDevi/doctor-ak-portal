<?php
/**
 * Template: Public doctor profile for the [doctor_profile_view] shortcode.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var array|null $doctor {
 *     Null if no valid doctor_id was given.
 *
 *     @type int      $id                    Doctor's user ID.
 *     @type string   $name                  Display name.
 *     @type string   $avatar_url            Photo (or fallback avatar) URL.
 *     @type string[] $specialization_labels Selected specialization labels.
 *     @type string[] $keywords              Procedure/condition search keywords (see Doctor_Keywords), or an empty array.
 *     @type array    $clinics               Doctor's clinics (physical + video), each with added 'hours_label'/'fee_label'. Used for the phone number only — the visible picker is built from $clinics_with_services below.
 *     @type int      $physical_clinic_count Count of $clinics filtered to Clinics::TYPE_PHYSICAL only — never includes the video "clinic" row (see Doctor_Profile_View::render()).
 *     @type array    $clinics_with_services Doctor's physical clinics, each with the services actually offered there and that clinic's own exact fee — see Doctor_Profile_View::clinics_with_services() — { clinic_id, name, meta, hours_label, services: [ { id, name, charge, price_label } ] }.
 *     @type string   $video_fee_label       Video consultation's fee label ("PKR X" or "Fee not set"), or '' if video isn't offered at all.
 *     @type string   $years_experience      Years of experience.
 *     @type string   $qualification         Qualification(s), e.g. "MBBS, FCPS".
 *     @type string   $short_description     One-line profile tagline, or ''.
 *     @type string   $expertise             Other-expertise text — may contain rich-text HTML (bold/italic/lists/links) from the doctor's/admin's formatting toolbar, or ''.
 *     @type array    $awards                Awards list, see Doctor_Awards::get_for_doctor() — { title, year }.
 *     @type bool     $video_consultation    Whether video consultations are offered.
 *     @type string   $phone                 First clinic with a phone number on file, or ''.
 *     @type string   $next_available        Next open slot in the coming week ("Today, 4:30 pm · Clinic"), or '' — Doctors_Directory::next_available_label().
 *     @type array    $services_list         Clinic services for the Services section, see Doctor_Profile_View::services_list().
 * }
 *
 * Layout: the profile header (photo, name, qualification, specialties,
 * PMDC, intro, fact tiles) with the booking card beside it on desktop; a
 * pinned row of section tabs; then Clinics & fees (the visit type → clinic →
 * service picker driven by doctor-ak-doctor-profile-clinics.js — its ids and
 * data attributes are that script's contract), About (only what the header
 * doesn't already say) and Patient reviews. Phones book from the fixed
 * bottom bar.
 * @var array  $reviews               Newest reviews, see Doctor_Reviews::get_for_doctor() — { id, rating, comment, name, date }.
 * @var array  $review_summary        Doctor_Reviews::summary() — { average, count, stars }.
 * @var bool   $can_review            Whether the logged-in patient can review this doctor.
 * @var array|null $my_review         Their existing review, or null.
 * @var string $directory_url         "All Doctors" breadcrumb link.
 * @var array  $starting_fee_summary  Doctor_Profile_View::starting_fee_summary() — { state: 'none'|'unset'|'paid'|'range', label }, for the sidebar's pre-selection teaser.
 * @var string $cancellation_note     Doctor's real cancellation policy text.
 * @var string $review_request_html   Pre-rendered review-request-panel.php (a review link from an email was opened), or ''.
 * @var bool   $review_request_active Whether that panel holds a review form (the usual form is then hidden).
 * @var string $review_viewer         'guest', 'patient' or 'other' (staff/doctor — no review button).
 * @var string $review_login_url      Login page that returns to this profile's reviews, or ''.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_profile_view_icons = array(
	'pin'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/></svg>',
	'star'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M10 2.6l2.2 4.6 5 .6-3.7 3.5.9 5-4.4-2.5-4.4 2.5.9-5-3.7-3.5 5-.6z"/></svg>',
	'person'  => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="7" r="3.2"/><path d="M4 17c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5"/></svg>',
	'clock'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.2"/><path d="M10 6.2V10l2.8 1.8"/></svg>',
	'badge'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l1.7 1.9 2.5-.4.4 2.5 1.9 1.7-1.9 1.7-.4 2.5-2.5-.4L10 13.9l-1.7-1.9-2.5.4-.4-2.5-1.9-1.7 1.9-1.7.4-2.5 2.5.4z"/><path d="M8 10l1.4 1.4L12.5 8"/></svg>',
	'phone'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3.5h2.3l1 3.3-1.6 1.4a9 9 0 0 0 4.1 4.1l1.4-1.6 3.3 1v2.3c0 .8-.7 1.4-1.5 1.3C8.7 15 5 11.3 4.2 6c-.1-.8.5-1.5 1.3-1.5z"/></svg>',
	'video'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="5" width="10" height="10" rx="1.5"/><path d="M12.5 8.5l5-2.5v8l-5-2.5"/></svg>',
	'award'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="7.5" r="4.5"/><path d="M7.3 11.4L6 17.5l4-2 4 2-1.3-6.1"/></svg>',
	'graduation' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 7.5 10 4l7.5 3.5-7.5 3.5-7.5-3.5z"/><path d="M5.5 9.2v3.6c0 1.2 2 2.2 4.5 2.2s4.5-1 4.5-2.2V9.2"/></svg>',
	'calendar'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4" width="15" height="13" rx="1.5"/><path d="M2.5 8h15"/><path d="M6 2.5v3M14 2.5v3"/></svg>',
	'stethoscope' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5.6 3.4v3.9a3 3 0 0 0 6 0V3.4"/><path d="M4.2 3.4h2.6M10.4 3.4H13"/><path d="M8.6 10.3v1.9a3.6 3.6 0 0 0 7.2 0v-1.4"/><circle cx="15.8" cy="9" r="1.6"/></svg>',
);

/**
 * Truncates text to roughly $max_length characters without cutting a word
 * in half, for the header's short intro — the full, untruncated text still
 * shows in the About section below. Returns the original string unchanged
 * (and $was_truncated left false) when it's already short enough.
 *
 * @param string $text          Source text.
 * @param int    $max_length    Soft character budget.
 * @param bool   $was_truncated Set to true by reference if truncation happened.
 * @return string
 */
if ( ! function_exists( 'dak_profile_view_truncate' ) ) {
	function dak_profile_view_truncate( $text, $max_length, &$was_truncated ) {
		$was_truncated = false;

		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) <= $max_length : strlen( $text ) <= $max_length ) {
			return $text;
		}

		$was_truncated = true;
		$truncated     = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max_length ) : substr( $text, 0, $max_length );
		$last_space    = strrpos( $truncated, ' ' );

		if ( false !== $last_space && $last_space > 0 ) {
			$truncated = substr( $truncated, 0, $last_space );
		}

		return rtrim( $truncated, " \t\n\r\0\x0B.,;:" ) . '…';
	}
}
?>
<div class="dak-portal dak-directory dak-profile-view">
	<?php if ( ! $doctor ) : ?>
		<div class="dak-profile-unavailable">
			<span class="dak-profile-unavailable-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['person']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<h1><?php esc_html_e( 'This doctor profile isn\'t available', 'doctor-ak-portal' ); ?></h1>
			<p><?php esc_html_e( 'The link you followed may be out of date, or this profile may no longer be published.', 'doctor-ak-portal' ); ?></p>
			<?php if ( $directory_url ) : ?>
				<a class="dak-button dak-button-primary" href="<?php echo esc_url( $directory_url ); ?>"><?php esc_html_e( 'Browse All Doctors', 'doctor-ak-portal' ); ?></a>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<?php
		$dak_first_specialization = ! empty( $doctor['specialization_labels'] ) ? $doctor['specialization_labels'][0] : '';
		$dak_has_clinics_fees     = ! empty( $doctor['clinics_with_services'] ) || $doctor['video_consultation'];
		$dak_offers_clinic        = $doctor['physical_clinic_count'] > 0;
		$dak_next_available       = isset( $doctor['next_available'] ) ? (string) $doctor['next_available'] : '';
		$dak_display_name         = sprintf( 'Dr. %s', $doctor['name'] );

		// The intro is said once: whole in the header when it's short; when
		// it's long, a trimmed version there with "Read more" down to the
		// full text in About.
		$dak_was_truncated = false;
		$dak_short_intro   = '' !== $doctor['short_description'] ? dak_profile_view_truncate( $doctor['short_description'], 220, $dak_was_truncated ) : '';

		// Awards vs memberships — display-only grouping. The data model
		// (Doctor_Awards) has no field telling them apart, so this is a
		// title heuristic, not authoritative.
		$dak_awards_list      = array();
		$dak_memberships_list = array();

		foreach ( (array) $doctor['awards'] as $dak_award ) {
			if ( preg_match( '/\b(member|fellow|society|college of|association)\b/i', $dak_award['title'] ) ) {
				$dak_memberships_list[] = $dak_award;
			} else {
				$dak_awards_list[] = $dak_award;
			}
		}

		// About holds only what the header doesn't already say: the full
		// intro (when the header trimmed it), procedures & conditions,
		// other expertise, awards and memberships.
		$dak_has_about = $dak_was_truncated || ! empty( $doctor['keywords'] ) || '' !== $doctor['expertise'] || ! empty( $dak_awards_list ) || ! empty( $dak_memberships_list );

		// Services: one card per clinic service (plus video, when offered),
		// each booking through the Clinics & fees picker above.
		$dak_services     = isset( $doctor['services_list'] ) ? (array) $doctor['services_list'] : array();
		$dak_has_services = ! empty( $dak_services );
		$dak_services_cap = 6;
		$dak_duration     = function ( $minutes ) {
			$minutes = (int) $minutes;

			if ( $minutes < 1 ) {
				return '';
			}

			if ( $minutes < 60 ) {
				/* translators: %d: minutes. */
				return sprintf( __( '%d min', 'doctor-ak-portal' ), $minutes );
			}

			$hours = intdiv( $minutes, 60 );
			$rest  = $minutes % 60;

			/* translators: 1: hours, 2: minutes. */
			return $rest ? sprintf( __( '%1$d hr %2$d min', 'doctor-ak-portal' ), $hours, $rest ) : sprintf( _n( '%d hr', '%d hr', $hours, 'doctor-ak-portal' ), $hours );
		};

		if ( $dak_offers_clinic && $doctor['video_consultation'] ) {
			$dak_consult_label = __( 'Clinic & video', 'doctor-ak-portal' );
		} elseif ( $doctor['video_consultation'] ) {
			$dak_consult_label = __( 'Video consults', 'doctor-ak-portal' );
		} elseif ( $dak_offers_clinic ) {
			$dak_consult_label = __( 'Clinic visits', 'doctor-ak-portal' );
		} else {
			$dak_consult_label = '';
		}

		// "Write a review": straight to the form for a patient who can
		// review, to login (and back) for a visitor, and to the explanation
		// for a patient who hasn't had a visit yet. Staff/doctors get none.
		$dak_review_href = '';

		if ( ! empty( $review_request_active ) ) {
			// A review link (email or shared) opened the form on this page.
			$dak_review_href = '#' . \DoctorAKPortal\Includes\Review_Requests::PANEL_ANCHOR;
		} elseif ( 'guest' === $review_viewer && '' !== $review_login_url ) {
			$dak_review_href = $review_login_url;
		} elseif ( 'patient' === $review_viewer ) {
			if ( $can_review ) {
				$dak_review_href = '#dak-review-form';
			} else {
				$dak_review_href = '#dak-review-note';
			}
		}

		$dak_phone_href = '' !== $doctor['phone'] ? 'tel:' . preg_replace( '/[^0-9+]/', '', $doctor['phone'] ) : '';
		?>

		<?php if ( $directory_url ) : ?>
			<nav class="dak-profile-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'doctor-ak-portal' ); ?>">
				<a href="<?php echo esc_url( $directory_url ); ?>"><?php esc_html_e( 'Doctors', 'doctor-ak-portal' ); ?></a>
				<?php if ( '' !== $dak_first_specialization ) : ?>
					<span aria-hidden="true">›</span>
					<?php // Opens Find a Doctor filtered to this speciality — same ?specialization= slug the directory's own speciality links use. ?>
					<a href="<?php echo esc_url( add_query_arg( 'specialization', rawurlencode( sanitize_title( $dak_first_specialization ) ), $directory_url ) ); ?>"><?php echo esc_html( $dak_first_specialization ); ?></a>
				<?php endif; ?>
				<span aria-hidden="true">›</span>
				<span><?php echo esc_html( $dak_display_name ); ?></span>
			</nav>
		<?php endif; ?>

		<div class="dak-profile-layout">
			<div class="dak-profile-main">
				<section class="dak-dp-hero" id="dak-profile-overview" aria-labelledby="dak-dp-name">
					<div class="dak-dp-identity">
						<span class="dak-dp-photo">
							<?php if ( $doctor['avatar_url'] ) : ?>
								<img src="<?php echo esc_url( $doctor['avatar_url'] ); ?>" alt="" width="128" height="128">
							<?php else : ?>
								<?php echo $dak_profile_view_icons['person']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>
						</span>

						<div class="dak-dp-identity-text">
							<h1 class="dak-dp-name" id="dak-dp-name"><?php echo esc_html( $dak_display_name ); ?><?php echo \DoctorAKPortal\Includes\Pmdc::tick_html( $doctor['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Pmdc::tick_html(). ?></h1>

							<?php if ( '' !== $doctor['qualification'] ) : ?>
								<p class="dak-dp-qualification"><?php echo esc_html( $doctor['qualification'] ); ?></p>
							<?php endif; ?>

							<?php if ( ! empty( $doctor['specialization_labels'] ) ) : ?>
								<div class="dak-specialty-tags dak-dp-specialties">
									<?php foreach ( $doctor['specialization_labels'] as $label ) : ?>
										<span class="dak-specialty-tag"><?php echo esc_html( $label ); ?></span>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>

							<?php echo \DoctorAKPortal\Includes\Pmdc::html( $doctor['id'], 'dak-pmdc-pill dak-profile-pmdc', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Pmdc::html(). ?>
						</div>
					</div>

					<?php if ( '' !== $dak_short_intro ) : ?>
						<?php // No whitespace inside the <p>: it keeps the intro's own line breaks (pre-line). ?>
						<p class="dak-dp-intro"><?php echo esc_html( $dak_short_intro ); ?><?php if ( $dak_was_truncated ) : ?> <a class="dak-dp-more" href="#dak-profile-about"><?php esc_html_e( 'Read more', 'doctor-ak-portal' ); ?></a><?php endif; ?></p>
					<?php endif; ?>

					<ul class="dak-dp-facts">
						<?php if ( $doctor['years_experience'] ) : ?>
							<li class="dak-dp-fact dak-dp-fact--static">
								<span class="dak-dp-fact-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['graduation']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="dak-dp-fact-text">
									<strong>
										<?php
										/* translators: %s: number of years. */
										echo esc_html( sprintf( _n( '%s year', '%s years', (int) $doctor['years_experience'], 'doctor-ak-portal' ), $doctor['years_experience'] ) );
										?>
									</strong>
									<span><?php esc_html_e( 'Experience', 'doctor-ak-portal' ); ?></span>
								</span>
							</li>
						<?php endif; ?>

						<?php if ( '' !== $dak_consult_label ) : ?>
							<li class="dak-dp-fact dak-dp-fact--static">
								<span class="dak-dp-fact-icon" aria-hidden="true"><?php echo $dak_profile_view_icons[ $doctor['video_consultation'] && ! $dak_offers_clinic ? 'video' : 'stethoscope' ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="dak-dp-fact-text">
									<strong><?php echo esc_html( $dak_consult_label ); ?></strong>
									<span><?php esc_html_e( 'Ways to consult', 'doctor-ak-portal' ); ?></span>
								</span>
							</li>
						<?php endif; ?>

						<?php if ( '' !== $dak_next_available ) : ?>
							<li class="dak-dp-fact dak-dp-fact--static dak-dp-fact--next">
								<span class="dak-dp-fact-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['calendar']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="dak-dp-fact-text">
									<strong data-next-available-text><?php echo esc_html( $dak_next_available ); ?></strong>
									<span><?php esc_html_e( 'Next available', 'doctor-ak-portal' ); ?></span>
								</span>
							</li>
						<?php endif; ?>

						<?php if ( $dak_offers_clinic ) : ?>
							<li class="dak-dp-fact">
								<a class="dak-dp-fact-link" href="#dak-profile-clinics-fees">
									<span class="dak-dp-fact-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<span class="dak-dp-fact-text">
										<strong><?php echo esc_html( number_format_i18n( $doctor['physical_clinic_count'] ) ); ?></strong>
										<span><?php echo esc_html( _n( 'Clinic location', 'Clinic locations', $doctor['physical_clinic_count'], 'doctor-ak-portal' ) ); ?></span>
									</span>
								</a>
							</li>
						<?php endif; ?>

						<?php if ( $review_summary['count'] > 0 ) : ?>
							<li class="dak-dp-fact">
								<a class="dak-dp-fact-link" href="#dak-profile-reviews">
									<span class="dak-dp-fact-icon dak-dp-fact-icon--star" aria-hidden="true"><?php echo $dak_profile_view_icons['star']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<span class="dak-dp-fact-text">
										<strong><?php echo esc_html( number_format_i18n( $review_summary['average'], 1 ) ); ?></strong>
										<span><?php echo esc_html( sprintf( /* translators: %d: number of reviews. */ _n( '%d review', '%d reviews', $review_summary['count'], 'doctor-ak-portal' ), $review_summary['count'] ) ); ?></span>
									</span>
								</a>
							</li>
						<?php endif; ?>
					</ul>

					<?php // Shown only while the booking card isn't beside the header (tablet); phones use the bottom bar. ?>
					<div class="dak-dp-hero-actions<?php echo '' !== $dak_phone_href ? ' has-phone' : ''; ?>">
						<button
							type="button"
							class="dak-button dak-button-primary dak-profile-cta"
							id="dak-profile-header-cta"
							data-doctor-id="<?php echo esc_attr( $doctor['id'] ); ?>"
							data-doctor-name="<?php echo esc_attr( $dak_display_name ); ?>"
						>
							<span class="dak-profile-cta-label"><?php esc_html_e( 'Choose consultation', 'doctor-ak-portal' ); ?></span>
						</button>

						<?php if ( '' !== $dak_phone_href ) : ?>
							<a class="dak-button dak-button-secondary" href="<?php echo esc_attr( $dak_phone_href ); ?>">
								<?php echo $dak_profile_view_icons['phone']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php esc_html_e( 'Call clinic', 'doctor-ak-portal' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</section>

				<nav class="dak-dp-tabs" aria-label="<?php esc_attr_e( 'Profile sections', 'doctor-ak-portal' ); ?>" data-dak-dp-tabs>
					<?php if ( $dak_has_clinics_fees ) : ?>
						<a href="#dak-profile-clinics-fees"><?php esc_html_e( 'Clinics & fees', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( $dak_has_about ) : ?>
						<a href="#dak-profile-about"><?php esc_html_e( 'About', 'doctor-ak-portal' ); ?></a>
					<?php endif; ?>
					<?php if ( $dak_has_services ) : ?>
						<a href="#dak-profile-services">
							<?php esc_html_e( 'Services', 'doctor-ak-portal' ); ?>
							<span class="dak-dp-tab-count"><?php echo esc_html( number_format_i18n( count( $dak_services ) ) ); ?></span>
						</a>
					<?php endif; ?>
					<a href="#dak-profile-reviews">
						<?php esc_html_e( 'Reviews', 'doctor-ak-portal' ); ?>
						<?php if ( $review_summary['count'] > 0 ) : ?>
							<span class="dak-dp-tab-count"><?php echo esc_html( number_format_i18n( $review_summary['count'] ) ); ?></span>
						<?php endif; ?>
					</a>
				</nav>

				<?php if ( $dak_has_clinics_fees ) : ?>
					<section class="dak-profile-card dak-dp-section" id="dak-profile-clinics-fees" aria-labelledby="dak-dp-clinics-title">
						<header class="dak-dp-section-head">
							<h2 class="dak-dp-section-title" id="dak-dp-clinics-title">
								<span class="dak-dp-section-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<?php esc_html_e( 'Clinics & fees', 'doctor-ak-portal' ); ?>
							</h2>
						</header>
						<p class="dak-dp-section-lead"><?php esc_html_e( 'Choose how you’d like to consult, then a clinic and service, to see the exact fee.', 'doctor-ak-portal' ); ?></p>

						<?php
						$dak_both_types_available = $doctor['video_consultation'] && ! empty( $doctor['clinics_with_services'] );
						$dak_single_clinic         = 1 === count( $doctor['clinics_with_services'] ) ? $doctor['clinics_with_services'][0] : null;
						?>
						<div
							class="dak-profile-picker"
							id="dak-profile-picker"
							data-doctor-id="<?php echo esc_attr( $doctor['id'] ); ?>"
							data-doctor-name="<?php echo esc_attr( sprintf( 'Dr. %s', $doctor['name'] ) ); ?>"
							<?php if ( ! empty( $doctor['next_available_choices'] ) ) : ?>
								data-next-available="<?php echo esc_attr( wp_json_encode( $doctor['next_available_choices'] ) ); ?>"
							<?php endif; ?>
							<?php if ( ! $dak_both_types_available ) : ?>
								data-fixed-type="<?php echo esc_attr( $doctor['video_consultation'] ? 'video' : 'clinic' ); ?>"
							<?php endif; ?>
							<?php if ( $dak_single_clinic ) : ?>
								data-fixed-clinic-id="<?php echo esc_attr( $dak_single_clinic['clinic_id'] ); ?>"
							<?php endif; ?>
						>
							<?php if ( $dak_both_types_available ) : ?>
								<fieldset class="dak-profile-picker-group" data-picker-group="visit-type">
									<legend><?php esc_html_e( 'Visit type', 'doctor-ak-portal' ); ?></legend>

									<label class="dak-profile-clinic-row dak-profile-radio-row">
										<input type="radio" name="dak-visit-type" value="clinic" class="dak-profile-radio-input">
										<span class="dak-profile-clinic-main">
											<span class="dak-profile-clinic-radio" aria-hidden="true"></span>
											<span class="dak-profile-clinic-info">
												<strong><?php esc_html_e( 'Clinic Visit', 'doctor-ak-portal' ); ?></strong>
												<span class="dak-profile-clinic-meta">
													<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<?php echo esc_html( sprintf( _n( '%d location', '%d locations', $doctor['physical_clinic_count'], 'doctor-ak-portal' ), $doctor['physical_clinic_count'] ) ); ?>
												</span>
											</span>
										</span>
									</label>

									<label class="dak-profile-clinic-row dak-profile-radio-row">
										<input type="radio" name="dak-visit-type" value="video" class="dak-profile-radio-input">
										<span class="dak-profile-clinic-main">
											<span class="dak-profile-clinic-radio" aria-hidden="true"></span>
											<span class="dak-profile-clinic-info">
												<strong><?php esc_html_e( 'Online Video', 'doctor-ak-portal' ); ?></strong>
												<span class="dak-profile-clinic-meta">
													<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['video']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<?php esc_html_e( 'Consult from anywhere', 'doctor-ak-portal' ); ?>
												</span>
											</span>
										</span>
										<span class="dak-profile-clinic-fee">
											<span><?php esc_html_e( 'Fee', 'doctor-ak-portal' ); ?></span>
											<strong><?php echo esc_html( $doctor['video_fee_label'] ); ?></strong>
										</span>
									</label>
								</fieldset>
							<?php endif; ?>

							<?php if ( ! empty( $doctor['clinics_with_services'] ) ) : ?>
								<?php if ( $dak_single_clinic ) : ?>
									<div class="dak-profile-clinic-static" data-picker-static="clinic">
										<span class="dak-profile-clinic-main">
											<span class="dak-profile-clinic-info">
												<strong><?php echo esc_html( $dak_single_clinic['name'] ); ?></strong>
												<?php if ( '' !== $dak_single_clinic['meta'] ) : ?>
													<span class="dak-profile-clinic-meta">
														<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
														<?php echo esc_html( $dak_single_clinic['meta'] ); ?>
													</span>
												<?php endif; ?>
												<?php if ( '' !== $dak_single_clinic['hours_label'] ) : ?>
													<span class="dak-profile-clinic-meta">
														<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['clock']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
														<?php echo esc_html( $dak_single_clinic['hours_label'] ); ?>
													</span>
												<?php endif; ?>
											</span>
										</span>
									</div>
								<?php else : ?>
									<?php
									// With both visit types on offer, the clinics are shown for
									// information but can't be picked until "Clinic Visit" is
									// chosen (doctor-ak-doctor-profile-clinics.js unlocks them).
									// Rendered locked so nothing flashes clickable on load.
									?>
									<fieldset class="dak-profile-picker-group<?php echo $dak_both_types_available ? ' is-locked' : ''; ?>" data-picker-group="clinic"<?php echo $dak_both_types_available ? ' data-lock-until-clinic disabled' : ''; ?>>
										<legend data-label-open="<?php esc_attr_e( 'Choose a clinic', 'doctor-ak-portal' ); ?>" data-label-locked="<?php esc_attr_e( 'Clinic locations', 'doctor-ak-portal' ); ?>"><?php echo $dak_both_types_available ? esc_html__( 'Clinic locations', 'doctor-ak-portal' ) : esc_html__( 'Choose a clinic', 'doctor-ak-portal' ); ?></legend>
										<?php if ( $dak_both_types_available ) : ?>
											<p class="dak-profile-clinic-lock-note" data-clinic-lock-note><?php esc_html_e( 'Choose “Clinic Visit” above to pick one of these clinics.', 'doctor-ak-portal' ); ?></p>
										<?php endif; ?>

										<?php foreach ( $doctor['clinics_with_services'] as $dak_clinic ) : ?>
											<label class="dak-profile-clinic-row dak-profile-radio-row">
												<input type="radio" name="dak-clinic-choice" value="<?php echo esc_attr( $dak_clinic['clinic_id'] ); ?>" class="dak-profile-radio-input">
												<span class="dak-profile-clinic-main">
													<span class="dak-profile-clinic-radio" aria-hidden="true"></span>
													<span class="dak-profile-clinic-info">
														<strong><?php echo esc_html( $dak_clinic['name'] ); ?></strong>
														<?php if ( '' !== $dak_clinic['meta'] ) : ?>
															<span class="dak-profile-clinic-meta">
																<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
																<?php echo esc_html( $dak_clinic['meta'] ); ?>
															</span>
														<?php endif; ?>
														<?php if ( '' !== $dak_clinic['hours_label'] ) : ?>
															<span class="dak-profile-clinic-meta">
																<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['clock']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
																<?php echo esc_html( $dak_clinic['hours_label'] ); ?>
															</span>
														<?php endif; ?>
													</span>
												</span>
											</label>
										<?php endforeach; ?>
									</fieldset>
								<?php endif; ?>

								<?php foreach ( $doctor['clinics_with_services'] as $dak_clinic ) : ?>
									<fieldset class="dak-profile-picker-group dak-profile-service-group" data-picker-group="service" data-clinic-id="<?php echo esc_attr( $dak_clinic['clinic_id'] ); ?>" hidden>
										<legend><?php echo esc_html( sprintf( /* translators: %s: clinic name. */ __( 'Services at %s', 'doctor-ak-portal' ), $dak_clinic['name'] ) ); ?></legend>

										<?php if ( count( $dak_clinic['services'] ) > 6 ) : ?>
											<div class="dak-profile-service-search">
												<input type="search" class="dak-profile-service-search-input" data-service-search placeholder="<?php esc_attr_e( 'Search services…', 'doctor-ak-portal' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: clinic name. */ __( 'Search services at %s', 'doctor-ak-portal' ), $dak_clinic['name'] ) ); ?>">
											</div>
										<?php endif; ?>

										<div class="dak-profile-service-options" data-service-options>
											<?php foreach ( $dak_clinic['services'] as $dak_service_index => $dak_service ) : ?>
												<label class="dak-profile-clinic-row dak-profile-radio-row dak-profile-service-option<?php echo $dak_service_index >= 6 ? ' dak-hidden' : ''; ?>" data-service-name="<?php echo esc_attr( mb_strtolower( $dak_service['name'] ) ); ?>">
													<input type="radio" name="dak-service-choice-<?php echo esc_attr( $dak_clinic['clinic_id'] ); ?>" value="<?php echo esc_attr( $dak_service['id'] ); ?>" class="dak-profile-radio-input">
													<span class="dak-profile-clinic-main">
														<span class="dak-profile-clinic-radio" aria-hidden="true"></span>
														<span class="dak-profile-clinic-info">
															<strong><?php echo esc_html( $dak_service['name'] ); ?></strong>
															<?php if ( ! empty( $dak_service['discount_percent'] ) ) : ?>
																<span class="dak-service-offer-discount"><?php echo esc_html( sprintf( /* translators: %d: discount percentage. */ __( '%d%% OFF', 'doctor-ak-portal' ), $dak_service['discount_percent'] ) ); ?></span>
															<?php endif; ?>
														</span>
													</span>
													<span class="dak-profile-clinic-fee">
														<span><?php esc_html_e( 'Fee', 'doctor-ak-portal' ); ?></span>
														<strong><?php echo esc_html( $dak_service['price_label'] ); ?></strong>
													</span>
												</label>
											<?php endforeach; ?>
										</div>

										<p class="dak-profile-service-no-results dak-hidden" data-service-no-results><?php esc_html_e( 'No services match your search.', 'doctor-ak-portal' ); ?></p>

										<?php if ( count( $dak_clinic['services'] ) > 6 ) : ?>
											<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-show-all-services aria-expanded="false">
												<?php echo esc_html( sprintf( /* translators: %d: number of services. */ __( 'Show all %d services', 'doctor-ak-portal' ), count( $dak_clinic['services'] ) ) ); ?>
											</button>
										<?php endif; ?>
									</fieldset>
								<?php endforeach; ?>
							<?php endif; ?>

							<?php if ( $doctor['video_consultation'] ) : ?>
								<div class="dak-profile-clinic-static" data-picker-static="video" hidden>
									<span class="dak-profile-clinic-main">
										<span class="dak-profile-clinic-info">
											<strong><?php esc_html_e( 'Online Video Consultation', 'doctor-ak-portal' ); ?></strong>
											<span class="dak-profile-clinic-meta">
												<span class="dak-location-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['video']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												<?php esc_html_e( 'Consult from anywhere', 'doctor-ak-portal' ); ?>
											</span>
										</span>
									</span>
									<span class="dak-profile-clinic-fee">
										<span><?php esc_html_e( 'Fee', 'doctor-ak-portal' ); ?></span>
										<strong><?php echo esc_html( $doctor['video_fee_label'] ); ?></strong>
									</span>
								</div>
							<?php endif; ?>
						</div>
					</section>
				<?php endif; ?>

				<?php if ( $dak_has_about ) : ?>
					<section class="dak-profile-card dak-dp-section" id="dak-profile-about" aria-labelledby="dak-dp-about-title">
						<header class="dak-dp-section-head">
							<h2 class="dak-dp-section-title" id="dak-dp-about-title">
								<span class="dak-dp-section-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['person']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<?php
								/* translators: %s: doctor's name with title. */
								echo esc_html( sprintf( __( 'About %s', 'doctor-ak-portal' ), $dak_display_name ) );
								?>
							</h2>
						</header>

						<?php if ( $dak_was_truncated ) : ?>
							<p class="dak-dp-about-text"><?php echo esc_html( $doctor['short_description'] ); ?></p>
						<?php endif; ?>

						<?php if ( ! empty( $doctor['keywords'] ) ) : ?>
							<?php $dak_keyword_preview_count = 12; ?>
							<div class="dak-dp-sub">
								<h3 class="dak-dp-sub-title"><?php esc_html_e( 'Procedures & conditions treated', 'doctor-ak-portal' ); ?></h3>
								<div class="dak-specialty-tags dak-dp-tags" id="dak-profile-keywords-list">
									<?php foreach ( array_values( $doctor['keywords'] ) as $dak_keyword_index => $dak_keyword ) : ?>
										<span class="dak-specialty-tag<?php echo $dak_keyword_index >= $dak_keyword_preview_count ? ' dak-hidden' : ''; ?>"><?php echo esc_html( $dak_keyword ); ?></span>
									<?php endforeach; ?>
								</div>
								<?php if ( count( $doctor['keywords'] ) > $dak_keyword_preview_count ) : ?>
									<button type="button" class="dak-button dak-button-secondary dak-button-sm" data-show-all-tags="dak-profile-keywords-list" aria-expanded="false" aria-controls="dak-profile-keywords-list">
										<?php echo esc_html( sprintf( /* translators: %d: number of items. */ __( 'Show all %d', 'doctor-ak-portal' ), count( $doctor['keywords'] ) ) ); ?>
									</button>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $doctor['expertise'] ) : ?>
							<div class="dak-dp-sub">
								<h3 class="dak-dp-sub-title"><?php esc_html_e( 'Other expertise', 'doctor-ak-portal' ); ?></h3>
								<div class="dak-profile-expertise dak-rich-text-content"><?php echo wp_kses_post( $doctor['expertise'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() output. ?></div>
							</div>
						<?php endif; ?>

						<?php
						foreach (
							array(
								array( __( 'Awards & recognition', 'doctor-ak-portal' ), $dak_awards_list, 'award' ),
								array( __( 'Professional memberships', 'doctor-ak-portal' ), $dak_memberships_list, 'badge' ),
							) as $dak_award_group
						) :
							if ( empty( $dak_award_group[1] ) ) {
								continue;
							}
							?>
							<div class="dak-dp-sub">
								<h3 class="dak-dp-sub-title"><?php echo esc_html( $dak_award_group[0] ); ?></h3>
								<ul class="dak-profile-awards">
									<?php foreach ( $dak_award_group[1] as $dak_award ) : ?>
										<li>
											<span class="dak-profile-award-icon" aria-hidden="true"><?php echo $dak_profile_view_icons[ $dak_award_group[2] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
											<span class="dak-profile-award-title"><?php echo esc_html( $dak_award['title'] ); ?></span>
											<?php if ( '' !== $dak_award['year'] ) : ?>
												<span class="dak-profile-award-year"><?php echo esc_html( $dak_award['year'] ); ?></span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endforeach; ?>
					</section>
				<?php endif; ?>

				<?php if ( $dak_has_services ) : ?>
					<?php $dak_service_total = count( $dak_services ) + ( $doctor['video_consultation'] ? 1 : 0 ); ?>
					<section class="dak-profile-card dak-dp-section" id="dak-profile-services" aria-labelledby="dak-dp-services-title">
						<header class="dak-dp-section-head">
							<h2 class="dak-dp-section-title" id="dak-dp-services-title">
								<span class="dak-dp-section-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['stethoscope']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<?php esc_html_e( 'Services', 'doctor-ak-portal' ); ?>
							</h2>
						</header>
						<p class="dak-dp-section-lead">
							<?php
							/* translators: %s: doctor's name with title. */
							echo esc_html( sprintf( __( 'Consultations and procedures %s offers. Prices can differ by clinic — press Book to choose a clinic and see the exact fee.', 'doctor-ak-portal' ), $dak_display_name ) );
							?>
						</p>

						<ul class="dak-dp-services" id="dak-profile-services-list">
							<?php if ( $doctor['video_consultation'] ) : ?>
								<li class="dak-dp-service">
									<div class="dak-dp-service-main">
										<h3 class="dak-dp-service-name"><?php esc_html_e( 'Online video consultation', 'doctor-ak-portal' ); ?></h3>
										<p class="dak-dp-service-meta">
											<span class="dak-dp-service-meta-item">
												<span class="dak-dp-service-meta-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['video']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												<?php esc_html_e( 'From home, on your phone or computer', 'doctor-ak-portal' ); ?>
											</span>
										</p>
									</div>
									<div class="dak-dp-service-side">
										<?php if ( '' !== $doctor['video_fee_label'] ) : ?>
											<strong class="dak-dp-service-price"><?php echo esc_html( $doctor['video_fee_label'] ); ?></strong>
										<?php endif; ?>
										<div class="dak-dp-service-actions">
											<button type="button" class="dak-button dak-button-primary dak-button-sm" data-dp-book-video aria-label="<?php esc_attr_e( 'Book an online video consultation', 'doctor-ak-portal' ); ?>"><?php esc_html_e( 'Book', 'doctor-ak-portal' ); ?></button>
										</div>
									</div>
								</li>
							<?php endif; ?>

							<?php foreach ( $dak_services as $dak_service_index => $dak_service ) : ?>
								<?php
								$dak_service_position = $dak_service_index + ( $doctor['video_consultation'] ? 1 : 0 );
								$dak_service_time     = $dak_duration( $dak_service['duration'] );
								?>
								<li class="dak-dp-service<?php echo $dak_service_position >= $dak_services_cap ? ' dak-hidden' : ''; ?>">
									<div class="dak-dp-service-main">
										<h3 class="dak-dp-service-name"><?php echo esc_html( $dak_service['name'] ); ?></h3>
										<p class="dak-dp-service-meta">
											<?php if ( '' !== $dak_service['category'] ) : ?>
												<span class="dak-dp-service-category"><?php echo esc_html( $dak_service['category'] ); ?></span>
											<?php endif; ?>
											<?php if ( '' !== $dak_service_time ) : ?>
												<span class="dak-dp-service-meta-item">
													<span class="dak-dp-service-meta-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['clock']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<?php echo esc_html( $dak_service_time ); ?>
												</span>
											<?php endif; ?>
											<span class="dak-dp-service-meta-item">
												<span class="dak-dp-service-meta-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
												<?php echo esc_html( implode( ', ', $dak_service['clinics'] ) ); ?>
											</span>
										</p>
										<?php if ( '' !== $dak_service['description'] ) : ?>
											<p class="dak-dp-service-desc"><?php echo esc_html( $dak_service['description'] ); ?></p>
										<?php endif; ?>
									</div>
									<div class="dak-dp-service-side">
										<strong class="dak-dp-service-price"><?php echo esc_html( $dak_service['price_label'] ); ?></strong>
										<?php if ( ! empty( $dak_service['discount_percent'] ) ) : ?>
											<span class="dak-service-offer-discount"><?php echo esc_html( sprintf( /* translators: %d: discount percentage. */ __( '%d%% OFF', 'doctor-ak-portal' ), $dak_service['discount_percent'] ) ); ?></span>
										<?php endif; ?>
										<div class="dak-dp-service-actions">
											<button type="button" class="dak-button dak-button-primary dak-button-sm" data-dp-book-service="<?php echo esc_attr( $dak_service['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: service name. */ __( 'Book %s', 'doctor-ak-portal' ), $dak_service['name'] ) ); ?>"><?php esc_html_e( 'Book', 'doctor-ak-portal' ); ?></button>
											<?php if ( '' !== $dak_service['url'] ) : ?>
												<a class="dak-button dak-button-secondary dak-button-sm" href="<?php echo esc_url( $dak_service['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: service name. */ __( 'Details about %s', 'doctor-ak-portal' ), $dak_service['name'] ) ); ?>"><?php esc_html_e( 'Details', 'doctor-ak-portal' ); ?></a>
											<?php endif; ?>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>

						<?php if ( $dak_service_total > $dak_services_cap ) : ?>
							<button type="button" class="dak-button dak-button-secondary dak-button-sm dak-dp-services-more" data-show-all-tags="dak-profile-services-list" aria-expanded="false" aria-controls="dak-profile-services-list">
								<?php
								/* translators: %d: number of services. */
								echo esc_html( sprintf( __( 'Show all %d services', 'doctor-ak-portal' ), $dak_service_total ) );
								?>
							</button>
						<?php endif; ?>
					</section>
				<?php endif; ?>

				<?php
				$dak_rs    = $review_summary;
				$dak_my    = $my_review;
				$dak_stars = function ( $n ) {
					$out = '';
					for ( $i = 1; $i <= 5; $i++ ) {
						$out .= '<span class="dak-star' . ( $i <= $n ? ' is-on' : '' ) . '" aria-hidden="true">&#9733;</span>';
					}
					return $out;
				};
				?>
				<section class="dak-profile-card dak-dp-section dak-reviews<?php echo $dak_rs['count'] > 0 || $can_review || ! empty( $review_request_html ) ? '' : ' is-empty'; ?>" id="dak-profile-reviews" aria-labelledby="dak-dp-reviews-title">
					<header class="dak-dp-section-head">
						<h2 class="dak-dp-section-title" id="dak-dp-reviews-title">
							<span class="dak-dp-section-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['star']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php esc_html_e( 'Patient reviews', 'doctor-ak-portal' ); ?>
						</h2>
						<?php if ( '' !== $dak_review_href ) : ?>
							<a class="dak-button dak-button-secondary dak-button-sm dak-profile-review-cta" href="<?php echo esc_url( $dak_review_href ); ?>"<?php echo 'guest' === $review_viewer && empty( $review_request_active ) ? '' : ' data-review-jump'; ?>>
								<?php echo esc_html( 'patient' === $review_viewer && $can_review && $dak_my && empty( $review_request_active ) ? __( 'Edit your review', 'doctor-ak-portal' ) : __( 'Write a review', 'doctor-ak-portal' ) ); ?>
							</a>
						<?php endif; ?>
					</header>

					<?php if ( ! empty( $review_request_html ) ) : ?>
						<?php echo $review_request_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its own output. ?>
					<?php endif; ?>

					<?php if ( $dak_rs['count'] > 0 ) : ?>
						<div class="dak-reviews-summary">
							<div class="dak-reviews-score">
								<strong><?php echo esc_html( number_format_i18n( $dak_rs['average'], 1 ) ); ?></strong>
								<span class="dak-reviews-stars"><?php echo $dak_stars( (int) round( $dak_rs['average'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></span>
								<small><?php echo esc_html( sprintf( _n( '%d review', '%d reviews', $dak_rs['count'], 'doctor-ak-portal' ), $dak_rs['count'] ) ); ?></small>
							</div>
							<ul class="dak-reviews-bars">
								<?php foreach ( $dak_rs['stars'] as $dak_n => $dak_c ) : ?>
									<li>
										<span><?php echo esc_html( $dak_n ); ?>&#9733;</span>
										<span class="dak-reviews-bar"><i style="width:<?php echo esc_attr( round( $dak_c / $dak_rs['count'] * 100 ) ); ?>%"></i></span>
										<span><?php echo esc_html( $dak_c ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php else : ?>
						<p class="dak-reviews-note dak-dp-reviews-empty"><?php esc_html_e( 'No patient reviews yet.', 'doctor-ak-portal' ); ?></p>
					<?php endif; ?>

					<?php if ( $can_review && empty( $review_request_active ) ) : ?>
						<form class="dak-review-form" id="dak-review-form" data-doctor-id="<?php echo esc_attr( $doctor['id'] ); ?>" data-rating="<?php echo esc_attr( $dak_my ? $dak_my['rating'] : 0 ); ?>">
							<strong><?php echo esc_html( $dak_my ? __( 'Update your review', 'doctor-ak-portal' ) : __( 'Rate your experience', 'doctor-ak-portal' ) ); ?></strong>
							<div class="dak-review-picker" role="radiogroup" aria-label="<?php esc_attr_e( 'Rating', 'doctor-ak-portal' ); ?>">
								<?php for ( $dak_i = 1; $dak_i <= 5; $dak_i++ ) : ?>
									<button type="button" class="dak-review-star<?php echo ( $dak_my && $dak_my['rating'] >= $dak_i ) ? ' is-on' : ''; ?>" data-value="<?php echo esc_attr( $dak_i ); ?>" aria-label="<?php echo esc_attr( sprintf( _n( '%d star', '%d stars', $dak_i, 'doctor-ak-portal' ), $dak_i ) ); ?>">&#9733;</button>
								<?php endfor; ?>
							</div>
							<textarea name="comment" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'Share details of your visit (optional)', 'doctor-ak-portal' ); ?>"><?php echo esc_textarea( $dak_my ? $dak_my['comment'] : '' ); ?></textarea>
							<div class="dak-alert dak-alert-error dak-hidden" id="dak-review-error" role="alert"></div>
							<button type="submit" class="dak-button dak-button-primary"><?php esc_html_e( 'Submit review', 'doctor-ak-portal' ); ?></button>
						</form>
					<?php elseif ( ! $is_logged_in && empty( $review_request_active ) ) : ?>
						<p class="dak-reviews-note" id="dak-review-note" tabindex="-1">
							<?php esc_html_e( 'Had an appointment with this doctor? Log in to your patient account to write a review.', 'doctor-ak-portal' ); ?>
						</p>
					<?php elseif ( 'patient' === $review_viewer && empty( $review_request_active ) ) : ?>
						<p class="dak-reviews-note" id="dak-review-note" tabindex="-1">
							<?php
							/* translators: %s: doctor name. */
							echo esc_html( sprintf( __( 'You can review Dr. %s once you’ve had a completed appointment with them. Your review then appears here for other patients.', 'doctor-ak-portal' ), $doctor['name'] ) );
							?>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $reviews ) ) : ?>
						<ul class="dak-reviews-list">
							<?php foreach ( $reviews as $dak_review ) : ?>
								<li>
									<div class="dak-reviews-head">
										<strong><?php echo esc_html( $dak_review['name'] ); ?></strong>
										<?php if ( ! empty( $dak_review['verified'] ) ) : ?>
											<span class="dak-reviews-verified" title="<?php esc_attr_e( 'Left by a patient after a completed appointment', 'doctor-ak-portal' ); ?>"><?php esc_html_e( 'Verified visit', 'doctor-ak-portal' ); ?></span>
										<?php endif; ?>
										<span class="dak-reviews-stars"><?php echo $dak_stars( $dak_review['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></span>
										<time><?php echo esc_html( $dak_review['date'] ); ?></time>
									</div>
									<?php if ( '' !== $dak_review['comment'] ) : ?>
										<p><?php echo esc_html( $dak_review['comment'] ); ?></p>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>

			<aside class="dak-profile-sidebar" aria-label="<?php esc_attr_e( 'Book an appointment', 'doctor-ak-portal' ); ?>">
				<div class="dak-profile-card dak-profile-booking-card">
					<p class="dak-dp-book-eyebrow"><?php esc_html_e( 'Book an appointment', 'doctor-ak-portal' ); ?></p>

					<div class="dak-profile-booking-fee<?php echo ( ! isset( $starting_fee_summary['state'] ) || 'none' === $starting_fee_summary['state'] || 'unset' === $starting_fee_summary['state'] ) ? ' dak-hidden' : ''; ?>" id="dak-profile-booking-fee">
						<span id="dak-profile-booking-fee-label"><?php esc_html_e( 'Consultation', 'doctor-ak-portal' ); ?></span>
						<strong id="dak-profile-booking-fee-amount"><?php echo esc_html( isset( $starting_fee_summary['label'] ) ? $starting_fee_summary['label'] : '' ); ?></strong>
					</div>

					<?php if ( '' !== $dak_next_available ) : ?>
						<p class="dak-dp-book-next">
							<span class="dak-dp-book-next-icon" aria-hidden="true"><?php echo $dak_profile_view_icons['calendar']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span>
								<?php esc_html_e( 'Next available:', 'doctor-ak-portal' ); ?> <span data-next-available-text><?php echo esc_html( $dak_next_available ); ?></span>
							</span>
						</p>
					<?php endif; ?>

					<div class="dak-profile-booking-summary" id="dak-profile-booking-summary">
						<p class="dak-profile-booking-hint" id="dak-profile-booking-hint">
							<?php esc_html_e( 'Choose a visit type, clinic, and service to see the exact fee.', 'doctor-ak-portal' ); ?>
						</p>
					</div>

					<button
						type="button"
						class="dak-button dak-button-primary dak-button-block dak-profile-cta"
						id="dak-profile-sidebar-cta"
						data-doctor-id="<?php echo esc_attr( $doctor['id'] ); ?>"
						data-doctor-name="<?php echo esc_attr( $dak_display_name ); ?>"
					>
						<span class="dak-profile-cta-label"><?php esc_html_e( 'Choose consultation', 'doctor-ak-portal' ); ?></span>
					</button>

					<?php if ( '' !== $dak_phone_href ) : ?>
						<a class="dak-dp-book-call" href="<?php echo esc_attr( $dak_phone_href ); ?>">
							<?php echo $dak_profile_view_icons['phone']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span>
								<?php
								/* translators: %s: clinic phone number. */
								echo esc_html( sprintf( __( 'Prefer to call? %s', 'doctor-ak-portal' ), $doctor['phone'] ) );
								?>
							</span>
						</a>
					<?php endif; ?>

					<?php if ( '' !== $cancellation_note ) : ?>
						<p class="dak-profile-booking-note"><?php echo esc_html( $cancellation_note ); ?></p>
					<?php endif; ?>
				</div>
			</aside>
		</div>

		<div class="dak-profile-mobile-bar" id="dak-profile-mobile-bar">
			<div class="dak-profile-mobile-bar-summary" id="dak-profile-mobile-bar-summary">
				<?php esc_html_e( 'Choose consultation', 'doctor-ak-portal' ); ?>
			</div>
			<button
				type="button"
				class="dak-button dak-button-primary dak-profile-cta"
				id="dak-profile-mobile-cta"
				data-doctor-id="<?php echo esc_attr( $doctor['id'] ); ?>"
				data-doctor-name="<?php echo esc_attr( $dak_display_name ); ?>"
			>
				<span class="dak-profile-cta-label"><?php esc_html_e( 'Choose consultation', 'doctor-ak-portal' ); ?></span>
			</button>
		</div>
	<?php endif; ?>
</div>

<?php
/**
 * Template: Public home page for the [dak_home] shortcode.
 *
 * The site's header/footer are NOT part of this markup — Site_Header and
 * Site_Footer render globally on `wp_body_open`/`wp_footer` regardless of
 * which page is showing, so this template only owns the content between them.
 *
 * @package DoctorAKPortal\Templates
 *
 * @var string[]   $doctors_html     Pre-rendered directory/home-doctor-card.php output, one per featured doctor.
 * @var string[]   $services_html    Pre-rendered directory/home-service-card.php output, one per featured service.
 * @var array      $specialties      Home_Page::specialties() rows — { slug, label, count, url } — only specializations a registered doctor actually has.
 * @var array      $cities           Home_Page::cities_in_use() rows — { slug, label, count } — only cities a registered doctor actually practises in, for the hero search modal's city quick-picks.
 * @var array      $videos           Home_Videos::get_all() rows — { title, video_url, poster_url } — admin-uploaded videos.
 * @var string   $hero_video_url   Bundled hero tour video URL (assets/videos/thumbnail.mp4), or '' if missing.
 * @var string   $hero_banner_url  Bundled hero banner photo URL (assets/images/doctor-banner.avif), or '' if missing — the first slide's photo.
 * @var string[] $hero_slide_images The video and clinics slides' bundled photos, keyed 'video' / 'clinics' ('' if missing).
 * @var array    $hero_offers      Home_Page::hero_offers() — { services: [ { name, discount_percent, price_label, url } ], video_percent, max_percent } — discounts running now.
 * @var string[] $marketing_videos Unused now (always empty) — the bundled clips were moved into the managed Home_Videos list.
 * @var int      $videos_total     How many videos the Videos page has in all.
 * @var string   $videos_page_url  URL of the [videos_gallery] page, or ''.
 * @var string   $directory_url    URL of the [doctors_directory] page, or '' if not found.
 * @var string   $symptom_checker_url URL of the [symptom_checker] page when it's available to patients, else ''.
 * @var string[] $symptom_chips    Live symptom names for the "How can we help" card's "Common:" chips (Home_Page::symptom_chips()), or empty.
 * @var string   $video_booking_url "Video consult": the Specialties page for video doctors (doctors page ?visit=video), else the booking page with Video preselected, or ''.
 * @var string   $doctor_register_url URL of the [doctor_register] page, or '' if not found — for the "Join as a Doctor" section.
 * @var string   $services_url     URL of the [services_directory] page, or '' if not found.
 * @var string   $clinics_url      URL of the [clinics_directory] page, or '' if not found.
 * @var string   $clinic_profile_url Base URL of the [clinic_profile_view] page, or '' if not found — each "Visit Us" card links here with `?clinic_id=`.
 * @var array    $stats            { doctors_count, patients_count, appointments_count, max_years_experience, clinics_count }.
 * @var array    $clinic_locations Clinic_Locations::get_all() rows (capped), for the "Visit Us" section.
 * @var string[] $blogs_html       Pre-rendered directory/blog-card.php output for the three newest published posts.
 * @var string   $blogs_url        URL of the [blogs_directory] page, or '' if not found.
 * @var array[]  $partner_labs     Lab_Browse::partner_labs() — every partner lab taking bookings, for the running strip in the lab tests section (empty when nothing is bookable).
 * @var string   $labs_url         All partner labs (/lab-tests/labs/), or ''.
 *
 * The hero search modal's live results search across everything at once —
 * doctors, services, specialities, and clinics — via window.dakHomeSearch
 * (wp_localize_script() in Home_Page::render()), filtered client-side (see
 * initHeroSearch() in doctor-ak-home.js):
 *   .doctors     — { name, specialty, avatarUrl, url, citySlugs } — every registered doctor; citySlugs also narrows this list by whichever city is selected in the Location field (the other three aren't location-specific, so aren't filtered by it).
 *   .services    — { name, category, keywords, url } — every active, bookable service.
 *   .specialties — { label, count, url } — every specialization at least one doctor has.
 *   .clinics     — { name, location, keywords, url } — every registered clinic location.
 * `keywords` on services/clinics is admin-only free text (never shown to
 * patients — see Services::sanitize_fields_from_request()/Clinic_Locations
 * ::sanitize_keywords()), matched against in renderResults() but never
 * passed into a result row's display.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dak_home_icons = array(
	'calendar' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="4" width="15" height="13" rx="1.5"/><path d="M2.5 8h15"/><path d="M6 2.5v3M14 2.5v3"/></svg>',
	'shield'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 2.5v4.3c0 4-2.8 7.2-6.5 8.2-3.7-1-6.5-4.2-6.5-8.2V5z"/><path d="M7.2 10l2 2 3.6-4"/></svg>',
	'clock'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="7.2"/><path d="M10 6v4l3 2"/></svg>',
	'video'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="5" width="10" height="10" rx="1.5"/><path d="M17.5 7.5 12.5 10l5 2.5z"/></svg>',
	'tag'      => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.5l6.5 6.5-7.5 7.5-6.5-6.5V3.5z"/><circle cx="6.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg>',
	'star'     => '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.7l2.5 5.2 5.7.7-4.2 4 1 5.7-5-2.7-5 2.7 1-5.7-4.2-4 5.7-.7z"/></svg>',
	'chevron'      => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 4.5l5.5 5.5-5.5 5.5"/></svg>',
	'chevron_left' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5l-5.5 5.5 5.5 5.5"/></svg>',
	'play'     => '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.5 4.3v11.4a1 1 0 0 0 1.53.85l9-5.7a1 1 0 0 0 0-1.7l-9-5.7A1 1 0 0 0 6.5 4.3z"/></svg>',
	'pin'      => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/></svg>',
	'locate'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="2.2"/><path d="M10 2.5v2.3M10 15.2v2.3M17.5 10h-2.3M4.8 10H2.5"/></svg>',
	'phone'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3.5h2.3l1 3.3-1.6 1.4a9 9 0 0 0 4.1 4.1l1.4-1.6 3.3 1v2.3c0 .8-.7 1.4-1.5 1.3C8.7 15 5 11.3 4.2 6c-.1-.8.5-1.5 1.3-1.5z"/></svg>',
	'search'   => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.8" cy="8.8" r="5.3"/><path d="M17 17l-3.8-3.8"/></svg>',
	'user'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="7" r="3.2"/><path d="M3.5 17c1-3.5 4-5 6.5-5s5.5 1.5 6.5 5"/></svg>',
	'arrow'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 10h12"/><path d="M11 5.5l4.5 4.5-4.5 4.5"/></svg>',
	'pulse'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 16.2S3.8 12.4 3.8 8.1A3.1 3.1 0 0 1 10 6.3a3.1 3.1 0 0 1 6.2 1.8c0 4.3-6.2 8.1-6.2 8.1z"/><path d="M6.5 10h2l1-2 1.5 4 1-2h1.5"/></svg>',
	'check'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>',
	'flask'    => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5h4M8.5 2.5v5L4.2 15a1.5 1.5 0 0 0 1.3 2.3h9a1.5 1.5 0 0 0 1.3-2.3L11.5 7.5v-5"/><path d="M6 12.5h8"/></svg>',
);

// Body-part glyphs for the "Consult online" specialty tiles, kept separate
// from the general icon set above since nothing else uses them.
$dak_home_specialty_icons = array(
	'heart'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 16.2S3.8 12.4 3.8 8.1A3.1 3.1 0 0 1 10 6.3a3.1 3.1 0 0 1 6.2 1.8c0 4.3-6.2 8.1-6.2 8.1z"/></svg>',
	'brain'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9.2 4.2a2 2 0 0 0-3.4 1.2 2 2 0 0 0-.9 3.3 2 2 0 0 0 1 3.2 2 2 0 0 0 3.3 1.4z"/><path d="M10.8 4.2a2 2 0 0 1 3.4 1.2 2 2 0 0 1 .9 3.3 2 2 0 0 1-1 3.2 2 2 0 0 1-3.3 1.4z"/><path d="M10 4.2v11.6"/></svg>',
	'stomach'     => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 3.8v3.9c0 2.3 1.5 3.3 3.2 3.6 1.9.3 2.9 1.2 2.9 2.6a2.6 2.6 0 0 1-5.2.2"/><path d="M5.6 3.8h3.8"/></svg>',
	'tooth'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6.4 3.8c1.1 0 1.4.6 3.6.6s2.5-.6 3.6-.6c.9 0 1.4.9 1.4 2.3 0 1.8-.9 2.7-1.3 4.8-.3 1.7-.5 4.2-1.6 4.2-.9 0-.9-2.1-1.2-3.6-.2-.8-.5-1.2-.9-1.2s-.7.4-.9 1.2c-.3 1.5-.3 3.6-1.2 3.6-1.1 0-1.3-2.5-1.6-4.2C5.9 8.8 5 7.9 5 6.1c0-1.4.5-2.3 1.4-2.3z"/></svg>',
	'eye'         => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 10S5.6 5.5 10 5.5 17.5 10 17.5 10 14.4 14.5 10 14.5 2.5 10 2.5 10z"/><circle cx="10" cy="10" r="2.2"/></svg>',
	'bone'        => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 13l6-6"/><circle cx="5.6" cy="14.4" r="2.1"/><circle cx="14.4" cy="5.6" r="2.1"/></svg>',
	'lungs'       => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 3.5v6.2"/><path d="M10 9.7c0-1.2-.9-2-2-2-2 0-3.5 2.6-3.5 5.4 0 2 .6 3.4 1.8 3.4 1.4 0 3.7-1.3 3.7-3.2z"/><path d="M10 9.7c0-1.2.9-2 2-2 2 0 3.5 2.6 3.5 5.4 0 2-.6 3.4-1.8 3.4-1.4 0-3.7-1.3-3.7-3.2z"/></svg>',
	'baby'        => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="6.8" r="3.4"/><path d="M8.7 6.2h.01M11.3 6.2h.01"/><path d="M4.6 16.8c.8-2.7 2.9-4.3 5.4-4.3s4.6 1.6 5.4 4.3"/></svg>',
	'skin'        => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 3.4s4.4 4.6 4.4 7.3a4.4 4.4 0 0 1-8.8 0C5.6 8 10 3.4 10 3.4z"/><path d="M8.4 11.2h.01M10.6 12.8h.01"/></svg>',
	'kidney'      => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8.2 4.2c2.2 0 3.8 2.2 3.8 5.6s-1.6 6-3.8 6-3.4-2-3.4-5.7 1.2-5.9 3.4-5.9z"/><path d="M12 9.8h3.6"/></svg>',
	'stethoscope' => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5.6 3.4v3.9a3 3 0 0 0 6 0V3.4"/><path d="M4.2 3.4h2.6M10.4 3.4H13"/><path d="M8.6 10.3v1.9a3.6 3.6 0 0 0 7.2 0v-1.4"/><circle cx="15.8" cy="9" r="1.6"/></svg>',
);

// Picks a glyph from the slug, so every canonical specialization (and any
// custom one) lands on something sensible without a per-label config.
$dak_home_specialty_icon = function ( $slug ) use ( $dak_home_specialty_icons ) {
	$matches = array(
		'cardio'    => 'heart',
		'neuro'     => 'brain',
		'psych'     => 'brain',
		'gastro'    => 'stomach',
		'dent'      => 'tooth',
		'ophthal'   => 'eye',
		'orthop'    => 'bone',
		'rheumat'   => 'bone',
		'pulmon'    => 'lungs',
		'pediatric' => 'baby',
		'obstetric' => 'baby',
		'gyneco'    => 'baby',
		'dermat'    => 'skin',
		'nephro'    => 'kidney',
		'urolog'    => 'kidney',
	);

	foreach ( $matches as $dak_needle => $dak_icon ) {
		if ( false !== strpos( $slug, $dak_needle ) ) {
			return $dak_home_specialty_icons[ $dak_icon ];
		}
	}

	return $dak_home_specialty_icons['stethoscope'];
};

// "How can we help you today?" — right below the hero search. The big card
// is the symptom finder when that page is live for patients (typed text and
// chips hand over to it; see initHomeHelp() in doctor-ak-home.js), otherwise
// a plain doctor search. The three smaller cards each appear only when their
// destination exists.
$dak_help_symptom_mode = ! empty( $symptom_checker_url );
$dak_help_main_url     = $dak_help_symptom_mode ? $symptom_checker_url : $directory_url;
$dak_help_clinics_url  = $clinics_url ? $clinics_url : ( ! empty( $clinic_locations ) ? '#dak-home-clinics' : '' );
$dak_help_options      = array();

if ( ! empty( $video_booking_url ) ) {
	$dak_help_options[] = array(
		'key'   => 'video',
		'icon'  => 'video',
		'url'   => $video_booking_url,
		'title' => __( 'Video consult', 'doctor-ak-portal' ),
		'text'  => __( 'See a doctor from home — no travel, no waiting room.', 'doctor-ak-portal' ),
		'short' => __( 'See a doctor from home', 'doctor-ak-portal' ),
		'link'  => __( 'Start a video call', 'doctor-ak-portal' ),
	);
}

if ( $services_url ) {
	$dak_help_options[] = array(
		'key'   => 'services',
		'icon'  => 'tag',
		'url'   => $services_url,
		'title' => __( 'Services & fees', 'doctor-ak-portal' ),
		'text'  => __( 'Endoscopy, antenatal check-ups, wound care and more — prices shown upfront.', 'doctor-ak-portal' ),
		'short' => __( 'Prices shown upfront', 'doctor-ak-portal' ),
		'link'  => __( 'See all services', 'doctor-ak-portal' ),
	);
}

if ( $dak_help_clinics_url ) {
	$dak_help_options[] = array(
		'key'   => 'clinics',
		'icon'  => 'pin',
		'url'   => $dak_help_clinics_url,
		'title' => __( 'Clinics', 'doctor-ak-portal' ),
		'count' => (int) $stats['clinics_count'],
		'text'  => __( 'Walk in or book a visit at a clinic near you.', 'doctor-ak-portal' ),
		'short' => $stats['clinics_count'] > 0
			/* translators: %s: number of clinics. */
			? sprintf( _n( '%s clinic location', '%s clinic locations', $stats['clinics_count'], 'doctor-ak-portal' ), number_format_i18n( $stats['clinics_count'] ) )
			: __( 'Clinics near you', 'doctor-ak-portal' ),
		'link'  => __( 'Find nearest clinic', 'doctor-ak-portal' ),
	);
}

// Desktop placement: the first small card is wide (beside the big card's
// top half) and the rest share the row below — or, with only two, both wide.
foreach ( $dak_help_options as $dak_i => &$dak_option ) {
	$dak_option['wide'] = 0 === $dak_i || 2 === count( $dak_help_options );
}
unset( $dak_option );

// A plain-permalink page id (?page_id=12) would be dropped by a GET form's
// own query, so it's carried as hidden fields.
$dak_help_form_action = $dak_help_main_url ? strtok( $dak_help_main_url, '?' ) : '';
$dak_help_form_args   = array();

if ( $dak_help_main_url && wp_parse_url( $dak_help_main_url, PHP_URL_QUERY ) ) {
	parse_str( wp_parse_url( $dak_help_main_url, PHP_URL_QUERY ), $dak_help_form_args );
}


// 'title'/'text' feed the compact strip under the video.
$dak_home_trust_points = array(
	array(
		'icon'   => 'shield',
		'title'  => __( 'Verified Specialists', 'doctor-ak-portal' ),
		'accent' => __( 'Specialists', 'doctor-ak-portal' ),
		'text'   => __( 'Every doctor here is a verified specialist in their field.', 'doctor-ak-portal' ),
		'points' => array(
			__( 'Credentials checked before a profile goes live', 'doctor-ak-portal' ),
			__( 'Specialty and years of experience shown on every card', 'doctor-ak-portal' ),
			__( 'Consultant-led care, not a rotating panel', 'doctor-ak-portal' ),
		),
	),
	array(
		'icon'   => 'clock',
		'title'  => __( 'Fast, Easy Booking', 'doctor-ak-portal' ),
		'accent' => __( 'Booking', 'doctor-ak-portal' ),
		'text'   => __( 'Book a clinic visit or video consultation in under a minute.', 'doctor-ak-portal' ),
		'points' => array(
			__( 'Pick a doctor, a slot and confirm in a few taps', 'doctor-ak-portal' ),
			__( 'Live availability — no waiting on a callback', 'doctor-ak-portal' ),
			__( 'Reschedule or cancel from your dashboard', 'doctor-ak-portal' ),
		),
	),
	array(
		'icon'   => 'video',
		'title'  => __( 'In-Person or Online', 'doctor-ak-portal' ),
		'accent' => __( 'Online', 'doctor-ak-portal' ),
		'text'   => __( 'Visit a clinic, or consult with your doctor over video from anywhere.', 'doctor-ak-portal' ),
		'points' => array(
			__( 'Secure video consultations from home', 'doctor-ak-portal' ),
			__( 'Prescriptions and reports saved to your record', 'doctor-ak-portal' ),
			__( 'Switch between clinic and online visits any time', 'doctor-ak-portal' ),
		),
	),
	array(
		'icon'   => 'tag',
		'title'  => __( 'Transparent Pricing', 'doctor-ak-portal' ),
		'accent' => __( 'Pricing', 'doctor-ak-portal' ),
		'text'   => __( 'Every service is quoted in PKR up front, before you book — no surprises.', 'doctor-ak-portal' ),
		'points' => array(
			__( 'Every fee shown in PKR before you confirm', 'doctor-ak-portal' ),
			__( 'No booking fees and no hidden charges', 'doctor-ak-portal' ),
			__( 'Itemised invoice and slip for every visit', 'doctor-ak-portal' ),
		),
	),
);

// The tile row shows the best-represented handful.
// "Online Consultation": specialties of doctors who offer video visits (with
// how many do), in the Specialties page's tile look — up to 12.
$video_specialties        = isset( $video_specialties ) ? (array) $video_specialties : array();
$dak_home_specialty_tiles = array_slice( $video_specialties, 0, 12 );
// Each tile's icon and colour come from Specialty_Style, the same look as
// the Specialties page and the Video consult view.

// Best-effort clinic phone for the "call us" block — the first location that
// has one, since the plugin has no separate global contact-number setting.
$dak_home_booking_phone = '';

foreach ( $clinic_locations as $dak_clinic_row ) {
	if ( '' !== $dak_clinic_row['phone'] ) {
		$dak_home_booking_phone = $dak_clinic_row['phone'];
		break;
	}
}

// Hero slides — each one benefit in a few words, with its own photo and one
// clear next step. A slide only appears when what it promotes exists: the
// Offers slide needs a discount running right now, Video needs the video
// booking page, Clinics needs at least one clinic. Rotated by
// initHeroSlider() in doctor-ak-home.js.
$hero_slide_images = isset( $hero_slide_images ) ? (array) $hero_slide_images : array();
$hero_offers       = isset( $hero_offers ) ? (array) $hero_offers : array();
$dak_slide_image   = function ( $key ) use ( $hero_slide_images, $hero_banner_url ) {
	return ! empty( $hero_slide_images[ $key ] ) ? $hero_slide_images[ $key ] : (string) $hero_banner_url;
};
$dak_slide_defaults = array(
	'offers'          => array(),
	'cta_label'       => '',
	'cta_url'         => '',
	'secondary_label' => '',
	'secondary_url'   => '',
);

// Copy rule for every slide: a short headline, ONE line under it, one
// button. Each slide is on screen for about 7 seconds — more text than that
// doesn't get read and only makes the banner look crowded.
$dak_hero_slides = array(
	array_merge(
		$dak_slide_defaults,
		array(
			'key'       => 'care',
			'name'      => __( 'Book a doctor', 'doctor-ak-portal' ),
			'image'     => (string) $hero_banner_url,
			'icon'      => $dak_home_specialty_icons['stethoscope'],
			'eyebrow'   => __( 'Trusted specialist care', 'doctor-ak-portal' ),
			'title'     => __( 'Book your doctor,', 'doctor-ak-portal' ),
			'accent'    => __( 'in minutes.', 'doctor-ak-portal' ),
			'text'      => __( 'PMDC-verified specialists and clear fees — book online, no calls, no waiting.', 'doctor-ak-portal' ),
			'cta_label' => __( 'Meet Our Doctors', 'doctor-ak-portal' ),
			'cta_url'   => (string) $directory_url,
		)
	),
);

$dak_offer_items   = ! empty( $hero_offers['services'] ) ? $hero_offers['services'] : array();
$dak_video_percent = ! empty( $hero_offers['video_percent'] ) ? (int) $hero_offers['video_percent'] : 0;

if ( $dak_video_percent > 0 && ! empty( $video_booking_url ) ) {
	$dak_offer_items[] = array(
		'name'             => __( 'Online video consultation', 'doctor-ak-portal' ),
		'discount_percent' => $dak_video_percent,
		'price_label'      => '',
		'url'              => $video_booking_url,
	);
}

if ( ! empty( $dak_offer_items ) ) {
	// Biggest discounts first, three cards at most.
	usort(
		$dak_offer_items,
		function ( $a, $b ) {
			return (int) $b['discount_percent'] - (int) $a['discount_percent'];
		}
	);

	$dak_hero_slides[] = array_merge(
		$dak_slide_defaults,
		array(
			'key'       => 'offers',
			'name'      => __( 'Offers', 'doctor-ak-portal' ),
			// Its own photo (assets/images/discount_image.jpg); without one, the
			// patterned brand background from the CSS shows instead.
			'image'     => ! empty( $hero_slide_images['offers'] ) ? (string) $hero_slide_images['offers'] : '',
			'icon'      => $dak_home_icons['tag'],
			'eyebrow'   => __( 'Offers running now', 'doctor-ak-portal' ),
			/* translators: %d: biggest discount percentage on offer. */
			'title'     => sprintf( __( 'Save up to %d%%', 'doctor-ak-portal' ), (int) $dak_offer_items[0]['discount_percent'] ),
			'accent'    => __( 'on your care.', 'doctor-ak-portal' ),
			'text'      => __( 'The discount is applied automatically when you book.', 'doctor-ak-portal' ),
			'offers'    => array_slice( $dak_offer_items, 0, 3 ),
			'cta_label' => __( 'See all offers', 'doctor-ak-portal' ),
			'cta_url'   => (string) $services_url,
		)
	);
}

// Lab tests — once partner labs have priced tests.
$lab_promo     = isset( $lab_promo ) ? $lab_promo : null;
$lab_tests_url = isset( $lab_tests_url ) ? (string) $lab_tests_url : '';

// Shown once an active partner lab has priced tests (Home_Page passes no
// URL otherwise), with prices and lab counts.
if ( '' !== $lab_tests_url ) {
	$dak_lab_benefits = array();

	if ( $lab_promo ) {
		/* translators: %s: lowest test price. */
		$dak_lab_benefits[] = sprintf( __( 'Tests from PKR %s', 'doctor-ak-portal' ), number_format_i18n( $lab_promo['from'] ) );
	}

	if ( ! $lab_promo || $lab_promo['home'] ) {
		$dak_lab_benefits[] = __( 'Home sample collection', 'doctor-ak-portal' );
	}

	$dak_lab_benefits[] = __( 'Results in your portal', 'doctor-ak-portal' );

	$dak_hero_slides[] = array_merge(
		$dak_slide_defaults,
		array(
			'key'       => 'labs',
			'name'      => __( 'Lab tests', 'doctor-ak-portal' ),
			// Its own photo (assets/images/lab-tests.jpg); without one, the
			// patterned brand background from the CSS shows instead.
			'image'     => ! empty( $hero_slide_images['labs'] ) ? (string) $hero_slide_images['labs'] : '',
			'icon'      => $dak_home_icons['flask'],
			'eyebrow'   => __( 'Lab tests', 'doctor-ak-portal' ),
			'title'     => __( 'Lab tests,', 'doctor-ak-portal' ),
			'accent'    => ! $lab_promo || $lab_promo['home'] ? __( 'without leaving home.', 'doctor-ak-portal' ) : __( 'booked in minutes.', 'doctor-ak-portal' ),
			'text'      => $lab_promo && $lab_promo['labs'] > 1
				/* translators: %d: number of partner labs. */
				? sprintf( __( 'Compare %d partner labs, book a lab visit or home sample collection, and get your results right in your portal.', 'doctor-ak-portal' ), $lab_promo['labs'] )
				: __( 'Book a lab visit or home sample collection with our partner labs, and get your results right in your portal.', 'doctor-ak-portal' ),
			'benefits'  => $dak_lab_benefits,
			'cta_label' => __( 'Book a lab test', 'doctor-ak-portal' ),
			'cta_url'   => $lab_tests_url,
		)
	);
}

if ( ! empty( $video_booking_url ) ) {
	$dak_hero_slides[] = array_merge(
		$dak_slide_defaults,
		array(
			'key'       => 'video',
			'name'      => __( 'Video consult', 'doctor-ak-portal' ),
			'image'     => $dak_slide_image( 'video' ),
			'icon'      => $dak_home_icons['video'],
			'eyebrow'   => $dak_video_percent > 0
				/* translators: %d: discount percentage. */
				? sprintf( __( 'Online consults · up to %d%% off', 'doctor-ak-portal' ), $dak_video_percent )
				: __( 'Online consultations', 'doctor-ak-portal' ),
			'title'     => __( 'See a doctor', 'doctor-ak-portal' ),
			'accent'    => __( 'from home.', 'doctor-ak-portal' ),
			'text'      => __( 'The same verified specialists, on a secure video call.', 'doctor-ak-portal' ),
			'cta_label' => __( 'Start a video consult', 'doctor-ak-portal' ),
			'cta_url'   => $video_booking_url,
		)
	);
}

if ( $dak_help_clinics_url && $stats['clinics_count'] > 0 ) {
	$dak_hero_slides[] = array_merge(
		$dak_slide_defaults,
		array(
			'key'       => 'clinics',
			'name'      => __( 'Clinics', 'doctor-ak-portal' ),
			'image'     => $dak_slide_image( 'clinics' ),
			'icon'      => $dak_home_icons['pin'],
			'eyebrow'   => __( 'Clinics near you', 'doctor-ak-portal' ),
			'title'     => __( 'Modern clinics,', 'doctor-ak-portal' ),
			'accent'    => __( 'close to home.', 'doctor-ak-portal' ),
			'text'      => sprintf(
				/* translators: %s: number of clinic locations. */
				_n( 'Walk in or book a visit at our %s location.', 'Walk in or book a visit at any of our %s locations.', $stats['clinics_count'], 'doctor-ak-portal' ),
				number_format_i18n( $stats['clinics_count'] )
			),
			'cta_label' => __( 'Find nearest clinic', 'doctor-ak-portal' ),
			'cta_url'   => $dak_help_clinics_url,
		)
	);
}

?>
<div class="dak-portal dak-home">

	<section class="dak-home-hero-banner" data-dak-hero-slider aria-roledescription="<?php esc_attr_e( 'carousel', 'doctor-ak-portal' ); ?>" aria-label="<?php esc_attr_e( 'Highlights', 'doctor-ak-portal' ); ?>">
		<div class="dak-home-hero-slides" aria-live="off">
			<?php foreach ( $dak_hero_slides as $dak_slide_index => $dak_slide ) : ?>
				<?php $dak_slide_active = 0 === $dak_slide_index; ?>
				<div
					class="dak-home-hero-slide dak-home-hero-slide--<?php echo esc_attr( $dak_slide['key'] ); ?><?php echo $dak_slide_active ? ' is-active' : ''; ?>"
					id="dak-home-hero-slide-<?php echo esc_attr( $dak_slide['key'] ); ?>"
					role="group"
					aria-roledescription="<?php esc_attr_e( 'slide', 'doctor-ak-portal' ); ?>"
					aria-label="<?php echo esc_attr( sprintf( /* translators: 1: slide number, 2: number of slides, 3: slide name. */ __( '%1$d of %2$d: %3$s', 'doctor-ak-portal' ), $dak_slide_index + 1, count( $dak_hero_slides ), $dak_slide['name'] ) ); ?>"
					<?php echo $dak_slide_active ? '' : ' aria-hidden="true" inert'; ?>
				>
					<div class="dak-home-hero-banner-media" aria-hidden="true">
						<?php if ( '' !== $dak_slide['image'] ) : ?>
							<img class="dak-home-hero-banner-img" src="<?php echo esc_url( $dak_slide['image'] ); ?>" alt=""<?php echo $dak_slide_active ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"'; ?>>
						<?php endif; ?>
						<div class="dak-home-hero-banner-overlay"></div>
					</div>

					<div class="dak-home-hero-banner-content">
						<span class="dak-home-hero-eyebrow">
							<?php echo $dak_slide['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
							<?php echo esc_html( $dak_slide['eyebrow'] ); ?>
						</span>
						<?php // Only the first slide is the page's main heading. ?>
						<<?php echo $dak_slide_active ? 'h1' : 'h2'; ?> class="dak-home-hero-title">
							<?php echo esc_html( $dak_slide['title'] ); ?>
							<em class="dak-home-hero-accent"><?php echo esc_html( $dak_slide['accent'] ); ?></em>
						</<?php echo $dak_slide_active ? 'h1' : 'h2'; ?>>
						<p><?php echo esc_html( $dak_slide['text'] ); ?></p>


						<div class="dak-home-hero-actions">
							<?php if ( '' !== $dak_slide['cta_url'] ) : ?>
								<a class="dak-button dak-button-primary dak-button-lg" href="<?php echo esc_url( $dak_slide['cta_url'] ); ?>">
									<?php echo esc_html( $dak_slide['cta_label'] ); ?>
									<?php echo $dak_home_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</a>
							<?php endif; ?>
							<?php if ( 'care' === $dak_slide['key'] && $hero_video_url ) : ?>
								<button type="button" class="dak-button dak-button-lg dak-home-hero-watch" data-dak-home-video data-video-url="<?php echo esc_url( $hero_video_url ); ?>" data-video-title="<?php esc_attr_e( 'How to Book an Appointment', 'doctor-ak-portal' ); ?>">
									<svg viewBox="0 0 20 20" fill="none" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M8.3 7l4.2 3-4.2 3z"/></svg>
									<?php esc_html_e( 'Watch Video', 'doctor-ak-portal' ); ?>
								</button>
							<?php elseif ( '' !== $dak_slide['secondary_url'] ) : ?>
								<a class="dak-button dak-button-lg dak-home-hero-watch" href="<?php echo esc_url( $dak_slide['secondary_url'] ); ?>"><?php echo esc_html( $dak_slide['secondary_label'] ); ?></a>
							<?php endif; ?>
						</div>
					</div>

					<?php // Right-hand column: what this slide shows beside its copy. ?>
					<?php if ( ! empty( $dak_slide['offers'] ) ) : ?>
						<div class="dak-home-hero-aside">
							<ul class="dak-home-hero-offers">
								<?php foreach ( $dak_slide['offers'] as $dak_offer ) : ?>
									<li>
										<a class="dak-home-hero-offer" href="<?php echo esc_url( $dak_offer['url'] ); ?>">
											<span class="dak-home-hero-offer-off">
												<?php
												/* translators: %d: discount percentage. */
												echo esc_html( sprintf( __( '%d%% OFF', 'doctor-ak-portal' ), $dak_offer['discount_percent'] ) );
												?>
											</span>
											<span class="dak-home-hero-offer-text">
												<strong><?php echo esc_html( $dak_offer['name'] ); ?></strong>
												<?php if ( '' !== $dak_offer['price_label'] ) : ?>
													<span><?php echo esc_html( $dak_offer['price_label'] ); ?></span>
												<?php endif; ?>
											</span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( count( $dak_hero_slides ) > 1 ) : ?>
			<div class="dak-home-hero-controls">
				<button type="button" class="dak-home-hero-arrow" data-dak-hero-prev aria-label="<?php esc_attr_e( 'Previous slide', 'doctor-ak-portal' ); ?>"><?php echo $dak_home_icons['chevron_left']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<div class="dak-home-hero-dots">
					<?php foreach ( $dak_hero_slides as $dak_slide_index => $dak_slide ) : ?>
						<button
							type="button"
							class="dak-home-hero-dot<?php echo 0 === $dak_slide_index ? ' is-active' : ''; ?>"
							data-dak-hero-dot="<?php echo esc_attr( $dak_slide_index ); ?>"
							aria-controls="dak-home-hero-slide-<?php echo esc_attr( $dak_slide['key'] ); ?>"
							aria-current="<?php echo 0 === $dak_slide_index ? 'true' : 'false'; ?>"
						><span class="dak-visually-hidden"><?php echo esc_html( $dak_slide['name'] ); ?></span><span class="dak-home-hero-dot-fill" aria-hidden="true"></span></button>
					<?php endforeach; ?>
				</div>
				<button type="button" class="dak-home-hero-arrow" data-dak-hero-next aria-label="<?php esc_attr_e( 'Next slide', 'doctor-ak-portal' ); ?>"><?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<button type="button" class="dak-home-hero-arrow dak-home-hero-pause" data-dak-hero-pause aria-pressed="false" aria-label="<?php esc_attr_e( 'Pause slides', 'doctor-ak-portal' ); ?>" data-label-pause="<?php esc_attr_e( 'Pause slides', 'doctor-ak-portal' ); ?>" data-label-play="<?php esc_attr_e( 'Play slides', 'doctor-ak-portal' ); ?>">
					<svg class="dak-home-hero-pause-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><rect x="5.5" y="4.5" width="3" height="11" rx="1"/><rect x="11.5" y="4.5" width="3" height="11" rx="1"/></svg>
					<svg class="dak-home-hero-play-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.5 4.3v11.4a1 1 0 0 0 1.53.85l9-5.7a1 1 0 0 0 0-1.7l-9-5.7A1 1 0 0 0 6.5 4.3z"/></svg>
				</button>
			</div>
		<?php endif; ?>

	</section>

	<?php if ( $directory_url ) : ?>
		<div class="dak-home-hero-searchbar">
			<button type="button" class="dak-home-hero-search" id="dak-home-hero-search-trigger" aria-haspopup="dialog" aria-controls="dak-home-search-modal">
				<span class="dak-home-hero-search-field dak-home-hero-search-field--location">
					<span class="dak-home-hero-search-icon" aria-hidden="true"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="dak-home-hero-search-control">
						<strong><?php esc_html_e( 'Location', 'doctor-ak-portal' ); ?></strong>
						<em id="dak-home-hero-search-trigger-location"><?php esc_html_e( 'Any city', 'doctor-ak-portal' ); ?></em>
					</span>
				</span>
				<span class="dak-home-hero-search-field dak-home-hero-search-field--query">
					<span class="dak-home-hero-search-icon" aria-hidden="true"><?php echo $dak_home_specialty_icons['stethoscope']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="dak-home-hero-search-control">
						<strong><?php esc_html_e( 'Doctor, specialty, service or clinic', 'doctor-ak-portal' ); ?></strong>
						<em><?php esc_html_e( 'e.g. Gastroenterology, a doctor’s name, Endoscopy…', 'doctor-ak-portal' ); ?></em>
					</span>
				</span>
				<span class="dak-button dak-button-primary dak-home-hero-search-submit">
					<?php echo $dak_home_icons['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php esc_html_e( 'Search', 'doctor-ak-portal' ); ?>
				</span>
			</button>
		</div>
	<?php endif; ?>

	<?php // Trust strip: headline numbers, under the search bar. ?>
	<div class="dak-home-hero-stats" data-dak-stats aria-label="<?php esc_attr_e( 'At a glance', 'doctor-ak-portal' ); ?>">
		<div class="dak-home-hero-stat">
			<span class="dak-home-hero-stat-icon" aria-hidden="true"><?php echo $dak_home_icons['user']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="dak-home-hero-stat-text">
				<strong data-dak-count="100000" data-dak-suffix="+"><?php echo esc_html( number_format_i18n( 100000 ) ); ?>+</strong>
				<span><?php esc_html_e( 'Patients Cared For', 'doctor-ak-portal' ); ?></span>
			</span>
		</div>
		<?php if ( $stats['doctors_count'] > 0 ) : ?>
			<div class="dak-home-hero-stat">
				<span class="dak-home-hero-stat-icon" aria-hidden="true"><?php echo $dak_home_specialty_icons['stethoscope']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="dak-home-hero-stat-text">
					<strong data-dak-count="<?php echo esc_attr( (int) $stats['doctors_count'] ); ?>"><?php echo esc_html( number_format_i18n( $stats['doctors_count'] ) ); ?></strong>
					<span><?php esc_html_e( 'Verified Doctors', 'doctor-ak-portal' ); ?></span>
				</span>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $specialties ) ) : ?>
			<div class="dak-home-hero-stat">
				<span class="dak-home-hero-stat-icon" aria-hidden="true"><?php echo $dak_home_icons['pulse']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="dak-home-hero-stat-text">
					<strong data-dak-count="<?php echo esc_attr( count( $specialties ) ); ?>"><?php echo esc_html( number_format_i18n( count( $specialties ) ) ); ?></strong>
					<span><?php esc_html_e( 'Specialities Covered', 'doctor-ak-portal' ); ?></span>
				</span>
			</div>
		<?php endif; ?>
		<?php if ( $stats['clinics_count'] > 0 ) : ?>
			<div class="dak-home-hero-stat">
				<span class="dak-home-hero-stat-icon" aria-hidden="true"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="dak-home-hero-stat-text">
					<?php // The real count, matching the Clinics slide's own number. ?>
					<strong data-dak-count="<?php echo esc_attr( (int) $stats['clinics_count'] ); ?>"><?php echo esc_html( number_format_i18n( $stats['clinics_count'] ) ); ?></strong>
					<span><?php esc_html_e( 'Clinic Locations', 'doctor-ak-portal' ); ?></span>
				</span>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $directory_url ) : ?>
		<?php
		// "Find your care" search dialog. Driven by initHeroSearch() in
		// doctor-ak-home.js, which moves it to the end of <body> on load so
		// it always sits above the page (and any floating chat widget).
		// Results come from window.dakHomeSearch, filtered in the browser.
		?>
		<div class="dak-portal dak-home-search-modal" id="dak-home-search-modal" aria-hidden="true">
			<div class="dak-home-search-modal-overlay" id="dak-home-search-modal-overlay"></div>

			<div class="dak-hsm-dialog" role="dialog" aria-modal="true" aria-labelledby="dak-home-search-modal-title" aria-describedby="dak-home-search-modal-desc">
				<form class="dak-hsm-form" id="dak-home-search-modal-form" method="get" action="<?php echo esc_url( $directory_url ); ?>" role="search">
					<header class="dak-hsm-header">
						<div class="dak-hsm-heading">
							<h2 class="dak-hsm-title" id="dak-home-search-modal-title"><?php esc_html_e( 'Find your care', 'doctor-ak-portal' ); ?></h2>
							<p class="dak-hsm-subtitle" id="dak-home-search-modal-desc"><?php esc_html_e( 'Search doctors, specialties, services, and clinics by location.', 'doctor-ak-portal' ); ?></p>
						</div>
						<button type="button" class="dak-hsm-close" id="dak-home-search-modal-close" aria-label="<?php esc_attr_e( 'Close search', 'doctor-ak-portal' ); ?>">
							<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
						</button>
					</header>

					<div class="dak-hsm-fields">
						<div class="dak-hsm-field dak-hsm-field-location">
							<label class="dak-hsm-label" for="dak-home-search-modal-location-input"><?php esc_html_e( 'Location', 'doctor-ak-portal' ); ?></label>
							<div class="dak-hsm-control">
								<span class="dak-hsm-control-icon" aria-hidden="true"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<input
									type="text"
									id="dak-home-search-modal-location-input"
									class="dak-hsm-input"
									placeholder="<?php esc_attr_e( 'Choose a city', 'doctor-ak-portal' ); ?>"
									role="combobox"
									aria-autocomplete="list"
									aria-expanded="false"
									aria-controls="dak-hsm-city-list"
									autocomplete="off"
									spellcheck="false"
								>
								<button type="button" class="dak-hsm-clear" id="dak-hsm-location-clear" aria-label="<?php esc_attr_e( 'Clear location (any city)', 'doctor-ak-portal' ); ?>" hidden>
									<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l8 8M14 6l-8 8"/></svg>
								</button>
							</div>
							<input type="hidden" name="city" id="dak-home-search-modal-city">

							<div class="dak-hsm-popover" id="dak-hsm-city-popover" hidden>
								<button type="button" class="dak-hsm-locate" id="dak-home-search-modal-detect">
									<span class="dak-hsm-locate-icon" aria-hidden="true"><?php echo $dak_home_icons['locate']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<?php esc_html_e( 'Use my location', 'doctor-ak-portal' ); ?>
								</button>
								<p class="dak-hsm-locate-status" id="dak-hsm-locate-status" role="status" aria-live="polite"></p>
								<ul class="dak-hsm-city-list" id="dak-hsm-city-list" role="listbox" aria-label="<?php esc_attr_e( 'Cities', 'doctor-ak-portal' ); ?>">
									<li class="dak-hsm-city" role="option" id="dak-hsm-city-any" data-city-slug="" data-city-label="" aria-selected="true">
										<span class="dak-hsm-city-name"><?php esc_html_e( 'Any city', 'doctor-ak-portal' ); ?></span>
									</li>
									<?php foreach ( $cities as $dak_city_index => $dak_city ) : ?>
										<li class="dak-hsm-city" role="option" id="dak-hsm-city-<?php echo esc_attr( $dak_city_index ); ?>" data-city-slug="<?php echo esc_attr( $dak_city['slug'] ); ?>" data-city-label="<?php echo esc_attr( $dak_city['label'] ); ?>" aria-selected="false">
											<span class="dak-hsm-city-name"><?php echo esc_html( $dak_city['label'] ); ?></span>
										</li>
									<?php endforeach; ?>
								</ul>
								<p class="dak-hsm-city-empty" id="dak-hsm-city-empty" hidden></p>
							</div>
						</div>

						<div class="dak-hsm-field dak-hsm-field-query">
							<label class="dak-hsm-label" for="dak-home-search-modal-query-input"><?php esc_html_e( 'What are you looking for?', 'doctor-ak-portal' ); ?></label>
							<div class="dak-hsm-control">
								<span class="dak-hsm-control-icon" aria-hidden="true"><?php echo $dak_home_icons['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<input
									type="search"
									name="s"
									id="dak-home-search-modal-query-input"
									class="dak-hsm-input"
									placeholder="<?php esc_attr_e( 'Doctor, specialty, service, or clinic', 'doctor-ak-portal' ); ?>"
									role="combobox"
									aria-autocomplete="list"
									aria-expanded="false"
									aria-controls="dak-hsm-results"
									autocomplete="off"
									enterkeyhint="search"
								>
								<button type="button" class="dak-hsm-clear" id="dak-home-search-modal-query-clear" aria-label="<?php esc_attr_e( 'Clear search', 'doctor-ak-portal' ); ?>" hidden>
									<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l8 8M14 6l-8 8"/></svg>
								</button>
							</div>
						</div>
					</div>

					<?php // Step 2 of the location: areas in the chosen city (optional). ?>
					<input type="hidden" name="area" id="dak-home-search-modal-area">
					<div class="dak-hsm-areas" id="dak-hsm-areas" data-areas="<?php echo esc_attr( wp_json_encode( isset( $city_areas ) ? (object) $city_areas : new stdClass() ) ); ?>" data-any="<?php echo esc_attr( __( 'Anywhere in %s', 'doctor-ak-portal' ) ); ?>" hidden>
						<span class="dak-hsm-areas-label" id="dak-hsm-areas-label"><?php esc_html_e( 'Area (optional)', 'doctor-ak-portal' ); ?></span>
						<div class="dak-hsm-area-chips" id="dak-hsm-area-chips" role="group" aria-labelledby="dak-hsm-areas-label"></div>
					</div>

					<div class="dak-hsm-body" id="dak-home-search-modal-results">
						<?php // Before typing: a short prompt and real specialties as shortcuts (most doctors first — not labelled "popular"). ?>
						<div class="dak-hsm-intro" id="dak-hsm-intro">
							<p class="dak-hsm-intro-text"><?php esc_html_e( 'Start typing a doctor’s name, a specialty, a service, or a clinic.', 'doctor-ak-portal' ); ?></p>
							<?php if ( ! empty( $specialties ) ) : ?>
								<p class="dak-hsm-section-title" id="dak-hsm-shortcuts-title"><?php esc_html_e( 'Browse by specialty', 'doctor-ak-portal' ); ?></p>
								<ul class="dak-hsm-shortcuts" aria-labelledby="dak-hsm-shortcuts-title">
									<?php foreach ( array_slice( $specialties, 0, 8 ) as $dak_shortcut ) : ?>
										<?php if ( '' === $dak_shortcut['url'] ) { continue; } ?>
										<li><a class="dak-hsm-shortcut" href="<?php echo esc_url( $dak_shortcut['url'] ); ?>" data-base-href="<?php echo esc_url( $dak_shortcut['url'] ); ?>"><?php echo esc_html( $dak_shortcut['label'] ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>

						<div class="dak-hsm-results" id="dak-hsm-results" role="listbox" aria-label="<?php esc_attr_e( 'Search suggestions', 'doctor-ak-portal' ); ?>" hidden></div>

						<div class="dak-hsm-empty" id="dak-home-search-modal-no-results" hidden>
							<p class="dak-hsm-empty-title"><?php esc_html_e( 'No results found', 'doctor-ak-portal' ); ?></p>
							<p class="dak-hsm-empty-text" id="dak-hsm-empty-text"><?php esc_html_e( 'Check the spelling, try a broader term, or change the location.', 'doctor-ak-portal' ); ?></p>
							<div class="dak-hsm-empty-actions">
								<button type="button" class="dak-button dak-button-secondary dak-button-sm" id="dak-hsm-reset"><?php esc_html_e( 'Clear search', 'doctor-ak-portal' ); ?></button>
								<button type="button" class="dak-button dak-button-secondary dak-button-sm" id="dak-hsm-any-city" hidden><?php esc_html_e( 'Search all cities', 'doctor-ak-portal' ); ?></button>
							</div>
						</div>
					</div>

					<footer class="dak-hsm-footer">
						<p class="dak-hsm-footer-hint" id="dak-hsm-footer-hint"><?php esc_html_e( 'Select a result to open it, or search all doctors.', 'doctor-ak-portal' ); ?></p>
						<button type="submit" class="dak-button dak-button-primary dak-hsm-submit">
							<?php echo $dak_home_icons['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php esc_html_e( 'Search doctors', 'doctor-ak-portal' ); ?>
						</button>
					</footer>
				</form>
				<p class="dak-visually-hidden" id="dak-hsm-announcer" role="status" aria-live="polite"></p>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( $dak_help_main_url || ! empty( $dak_help_options ) ) : ?>
		<section class="dak-home-section dak-home-help" aria-labelledby="dak-home-help-title">
			<div class="dak-home-help-head">
				<div class="dak-home-help-head-text">
					<p class="dak-home-help-eyebrow"><?php esc_html_e( 'Get started', 'doctor-ak-portal' ); ?></p>
					<h2 class="dak-home-help-title" id="dak-home-help-title"><?php esc_html_e( 'How can we help you today?', 'doctor-ak-portal' ); ?></h2>
				</div>
				<p class="dak-home-help-lead"><?php esc_html_e( 'Pick what fits you best — at a clinic, online, or not sure yet.', 'doctor-ak-portal' ); ?></p>
			</div>

			<div class="dak-home-help-grid dak-home-help-grid--n<?php echo esc_attr( count( $dak_help_options ) ); ?><?php echo $dak_help_main_url ? '' : ' has-no-main'; ?>">
				<?php if ( $dak_help_main_url ) : ?>
					<div class="dak-home-help-main">
						<div class="dak-home-help-main-head">
							<span class="dak-home-help-main-icon" aria-hidden="true"><?php echo $dak_home_specialty_icons['stethoscope']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
							<h3 class="dak-home-help-main-title">
								<?php echo esc_html( $dak_help_symptom_mode ? __( 'Not sure who to see?', 'doctor-ak-portal' ) : __( 'Looking for a doctor?', 'doctor-ak-portal' ) ); ?>
							</h3>
						</div>
						<p class="dak-home-help-main-text">
							<?php echo esc_html( $dak_help_symptom_mode ? __( 'Tell us how you feel and we’ll point you to the right specialist.', 'doctor-ak-portal' ) : __( 'Search by name or specialty and book in a few clicks.', 'doctor-ak-portal' ) ); ?>
						</p>

						<?php
						// Symptom mode: the typed text is handed to the symptom page in
						// the URL fragment by doctor-ak-home.js (never in the query, so it
						// isn't sent to the site) — hence no `name` on the input: without
						// JavaScript the form just opens the symptom page.
						?>
						<form class="dak-home-help-search" method="get" action="<?php echo esc_url( $dak_help_form_action ); ?>" role="search"<?php echo $dak_help_symptom_mode ? ' data-dak-home-symptom-form data-symptom-url="' . esc_url( $symptom_checker_url ) . '"' : ''; ?>>
							<?php foreach ( $dak_help_form_args as $dak_arg_name => $dak_arg_value ) : ?>
								<?php if ( is_scalar( $dak_arg_value ) ) : ?>
									<input type="hidden" name="<?php echo esc_attr( $dak_arg_name ); ?>" value="<?php echo esc_attr( $dak_arg_value ); ?>">
								<?php endif; ?>
							<?php endforeach; ?>
							<label class="dak-visually-hidden" for="dak-home-help-input">
								<?php echo esc_html( $dak_help_symptom_mode ? __( 'Describe your symptoms', 'doctor-ak-portal' ) : __( 'Search doctors by name or specialty', 'doctor-ak-portal' ) ); ?>
							</label>
							<input
								type="text"
								id="dak-home-help-input"
								class="dak-home-help-input"
								<?php echo $dak_help_symptom_mode ? '' : 'name="q"'; ?>
								placeholder="<?php echo esc_attr( $dak_help_symptom_mode ? __( 'e.g. stomach pain, fever, back pain…', 'doctor-ak-portal' ) : __( 'e.g. cardiologist, gastroenterologist…', 'doctor-ak-portal' ) ); ?>"
								autocomplete="off"
								maxlength="200"
								enterkeyhint="search"
							>
							<button type="submit" class="dak-home-help-submit">
								<?php echo esc_html( $dak_help_symptom_mode ? __( 'Find specialist', 'doctor-ak-portal' ) : __( 'Find doctor', 'doctor-ak-portal' ) ); ?>
							</button>
						</form>

						<?php if ( ! empty( $symptom_chips ) ) : ?>
							<div class="dak-home-help-chips">
								<span class="dak-home-help-chips-label" id="dak-home-help-chips-label"><?php esc_html_e( 'Common:', 'doctor-ak-portal' ); ?></span>
								<ul class="dak-home-help-chip-list" aria-labelledby="dak-home-help-chips-label">
									<?php foreach ( $symptom_chips as $dak_chip ) : ?>
										<li><a class="dak-home-help-chip" href="<?php echo esc_url( $symptom_checker_url . '#symptoms=' . rawurlencode( $dak_chip ) ); ?>"><?php echo esc_html( $dak_chip ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>

						<?php if ( $dak_help_symptom_mode ) : ?>
							<p class="dak-home-help-note"><?php esc_html_e( 'This helps you choose a doctor — it isn’t a diagnosis.', 'doctor-ak-portal' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php foreach ( $dak_help_options as $dak_option ) : ?>
					<a class="dak-home-help-card dak-home-help-card--<?php echo esc_attr( $dak_option['key'] ); ?> <?php echo $dak_option['wide'] ? 'is-wide' : 'is-narrow'; ?>" href="<?php echo esc_url( $dak_option['url'] ); ?>">
						<span class="dak-home-help-icon dak-home-help-icon--<?php echo esc_attr( $dak_option['key'] ); ?>" aria-hidden="true"><?php echo $dak_home_icons[ $dak_option['icon'] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<span class="dak-home-help-body">
							<?php if ( 'clinics' === $dak_option['key'] && $dak_option['count'] > 0 ) : ?>
								<span class="dak-home-help-card-title dak-home-help-wide-only">
									<span class="dak-home-help-count"><?php echo esc_html( number_format_i18n( $dak_option['count'] ) ); ?></span>
									<?php echo esc_html( _n( 'clinic', 'clinics', $dak_option['count'], 'doctor-ak-portal' ) ); ?>
								</span>
								<span class="dak-home-help-card-title dak-home-help-row-only"><?php echo esc_html( $dak_option['title'] ); ?></span>
							<?php else : ?>
								<span class="dak-home-help-card-title"><?php echo esc_html( $dak_option['title'] ); ?></span>
							<?php endif; ?>
							<span class="dak-home-help-card-text dak-home-help-wide-only"><?php echo esc_html( $dak_option['text'] ); ?></span>
							<span class="dak-home-help-card-text dak-home-help-row-only"><?php echo esc_html( $dak_option['short'] ); ?></span>
						</span>
						<span class="dak-home-help-link dak-home-help-wide-only"><?php echo esc_html( $dak_option['link'] ); ?> <span aria-hidden="true">→</span></span>
						<span class="dak-home-help-chevron dak-home-help-row-only" aria-hidden="true"><?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( '' !== $lab_tests_url ) : ?>
		<?php
		// Lab tests advert, laid out like "How can we help": heading row, a mint
		// "three steps" card with the button, and popular tests one tap from
		// booking. Always shown, like Services; prices and the
		// popular tests appear once labs are set up.
		$dak_lab_home = ! $lab_promo || $lab_promo['home'];
		?>
		<section class="dak-home-section dak-home-labs<?php echo $lab_promo && ! empty( $lab_promo['popular'] ) ? '' : ' is-compact'; ?>" aria-labelledby="dak-home-labs-title">
			<div class="dak-home-labs-head">
				<div>
					<p class="dak-home-labs-eyebrow"><?php esc_html_e( 'Lab tests', 'doctor-ak-portal' ); ?></p>
					<h2 class="dak-home-labs-title" id="dak-home-labs-title">
						<?php
						echo esc_html(
							$dak_lab_home
								? __( 'Lab tests at home, results online.', 'doctor-ak-portal' )
								: __( 'Book lab tests online, get results online.', 'doctor-ak-portal' )
						);
						?>
					</h2>
				</div>
				<p class="dak-home-labs-lead">
					<?php
					echo esc_html(
						$lab_promo && $lab_promo['labs'] > 1
							/* translators: %d: number of partner labs. */
							? sprintf( __( 'Compare prices from %d partner labs, book a lab visit or home sample collection, and pay at collection.', 'doctor-ak-portal' ), $lab_promo['labs'] )
							: __( 'Book a lab visit or home sample collection with our partner labs and pay at collection.', 'doctor-ak-portal' )
					);
					?>
				</p>
			</div>

			<div class="dak-home-labs-grid">
				<div class="dak-home-labs-main">
					<div class="dak-home-labs-main-head">
						<span class="dak-home-labs-main-icon" aria-hidden="true"><?php echo $dak_home_icons['flask']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<h3 class="dak-home-labs-main-title"><?php esc_html_e( 'Book in three easy steps', 'doctor-ak-portal' ); ?></h3>
					</div>

					<ol class="dak-home-labs-steps">
						<li>
							<span class="dak-home-labs-step-num" aria-hidden="true">1</span>
							<span class="dak-home-labs-step-body">
								<strong><?php esc_html_e( 'Pick your tests', 'doctor-ak-portal' ); ?></strong>
								<span><?php esc_html_e( 'Prices shown before you book', 'doctor-ak-portal' ); ?></span>
							</span>
						</li>
						<li>
							<span class="dak-home-labs-step-num" aria-hidden="true">2</span>
							<span class="dak-home-labs-step-body">
								<strong><?php echo esc_html( $dak_lab_home ? __( 'Home sample collection', 'doctor-ak-portal' ) : __( 'Visit the lab', 'doctor-ak-portal' ) ); ?></strong>
								<span><?php echo esc_html( $dak_lab_home ? __( 'Or visit the lab — pay at collection', 'doctor-ak-portal' ) : __( 'Pay at collection', 'doctor-ak-portal' ) ); ?></span>
							</span>
						</li>
						<li>
							<span class="dak-home-labs-step-num" aria-hidden="true">3</span>
							<span class="dak-home-labs-step-body">
								<strong><?php esc_html_e( 'Get your results online', 'doctor-ak-portal' ); ?></strong>
								<span><?php esc_html_e( 'Results in your patient portal', 'doctor-ak-portal' ); ?></span>
							</span>
						</li>
					</ol>

					<div class="dak-home-labs-actions">
						<a class="dak-button dak-button-primary" href="<?php echo esc_url( $lab_tests_url ); ?>">
							<?php esc_html_e( 'Book a lab test', 'doctor-ak-portal' ); ?>
							<?php echo $dak_home_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</a>
						<?php if ( $lab_promo ) : ?>
							<span class="dak-home-labs-from">
								<?php
								/* translators: 1: number of tests, 2: lowest price. */
								echo esc_html( sprintf( __( '%1$d tests · from PKR %2$s', 'doctor-ak-portal' ), $lab_promo['tests'], number_format_i18n( $lab_promo['from'] ) ) );
								?>
							</span>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( $lab_promo && ! empty( $lab_promo['popular'] ) ) : ?>
					<div class="dak-home-labs-popular">
						<div class="dak-home-labs-popular-head">
							<h3 class="dak-home-labs-popular-title" id="dak-home-labs-popular-title"><?php esc_html_e( 'Popular tests', 'doctor-ak-portal' ); ?></h3>
							<a class="dak-home-labs-popular-all" href="<?php echo esc_url( $lab_tests_url ); ?>"><?php esc_html_e( 'View all', 'doctor-ak-portal' ); ?> <span aria-hidden="true">→</span></a>
						</div>
						<ul class="dak-home-labs-tests" aria-labelledby="dak-home-labs-popular-title">
							<?php foreach ( $lab_promo['popular'] as $dak_test ) : ?>
								<li>
									<a class="dak-home-labs-test" href="<?php echo esc_url( add_query_arg( 'tests', $dak_test['id'], $lab_tests_url ) . '#dak-labs-picker' ); ?>">
										<span class="dak-home-labs-test-icon" aria-hidden="true"><?php echo $dak_home_icons['flask']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
										<span class="dak-home-labs-test-body">
											<span class="dak-home-labs-test-name"><?php echo esc_html( $dak_test['name'] ); ?></span>
											<span class="dak-home-labs-test-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $dak_test['sample'], $dak_test['report'] ? sprintf( /* translators: %s: e.g. "Same day". */ __( 'Report: %s', 'doctor-ak-portal' ), $dak_test['report'] ) : '' ) ) ) ); ?></span>
										</span>
										<span class="dak-home-labs-test-price">
											<span><?php esc_html_e( 'from', 'doctor-ak-portal' ); ?></span>
											<strong>
												<?php
												/* translators: %s: lowest price. */
												echo esc_html( sprintf( __( 'PKR %s', 'doctor-ak-portal' ), number_format_i18n( $dak_test['from'] ) ) );
												?>
											</strong>
										</span>
										<span class="dak-home-labs-test-go" aria-hidden="true"><?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $partner_labs ) ) : ?>
				<?php
				// Our partner labs, as a running line: the list scrolls sideways on
				// its own (pauses on hover / keyboard focus; a plain scrollable row
				// for people who turn motion off). Each track is filled to at least
				// ten cards so a short list still loops without a gap; the second
				// track (and any repeats) are copies, hidden from screen readers
				// and the keyboard.
				$dak_lab_count  = count( $partner_labs );
				$dak_lab_repeat = (int) max( 1, ceil( 10 / $dak_lab_count ) );
				$dak_lab_card   = function ( $lab, $copy ) use ( $dak_home_icons ) {
					?>
					<li class="dak-home-labs-chip"<?php echo $copy ? ' aria-hidden="true"' : ''; ?>>
						<a class="dak-home-labs-chip-link" href="<?php echo esc_url( $lab['url'] ); ?>"<?php echo $copy ? ' tabindex="-1"' : ''; ?>>
							<?php if ( '' !== $lab['logo'] ) : ?>
								<span class="dak-home-labs-chip-logo"><img src="<?php echo esc_url( $lab['logo'] ); ?>" alt="" loading="lazy" decoding="async" width="48" height="48"></span>
							<?php else : ?>
								<span class="dak-home-labs-chip-logo is-initials" aria-hidden="true"><?php echo esc_html( $lab['initials'] ); ?></span>
							<?php endif; ?>
							<span class="dak-home-labs-chip-body">
								<span class="dak-home-labs-chip-name"><?php echo esc_html( $lab['name'] ); ?></span>
								<?php if ( '' !== $lab['place'] ) : ?>
									<span class="dak-home-labs-chip-place"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php echo esc_html( $lab['place'] ); ?></span>
								<?php endif; ?>
								<span class="dak-home-labs-chip-tags">
									<?php if ( $lab['rating'] && $lab['rating']['count'] > 0 ) : ?>
										<span class="dak-home-labs-chip-tag is-rating"><?php echo $dak_home_icons['star']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php echo esc_html( number_format_i18n( $lab['rating']['average'], 1 ) ); ?></span>
									<?php endif; ?>
									<span class="dak-home-labs-chip-tag">
										<?php
										/* translators: %d: number of tests. */
										echo esc_html( sprintf( _n( '%d test', '%d tests', $lab['tests'], 'doctor-ak-portal' ), $lab['tests'] ) );
										?>
									</span>
									<?php if ( $lab['home'] ) : ?>
										<span class="dak-home-labs-chip-tag is-home"><?php esc_html_e( 'Home collection', 'doctor-ak-portal' ); ?></span>
									<?php endif; ?>
								</span>
							</span>
						</a>
					</li>
					<?php
				};
				?>
				<div class="dak-home-labs-partners">
					<div class="dak-home-labs-partners-head">
						<h3 class="dak-home-labs-partners-title" id="dak-home-labs-partners-title">
							<?php esc_html_e( 'Our partner labs', 'doctor-ak-portal' ); ?>
							<span class="dak-home-labs-partners-count"><?php echo esc_html( number_format_i18n( $dak_lab_count ) ); ?></span>
						</h3>
						<div class="dak-home-labs-partners-actions">
							<?php if ( '' !== $labs_url ) : ?>
								<a class="dak-home-labs-popular-all" href="<?php echo esc_url( $labs_url ); ?>"><?php esc_html_e( 'View all labs', 'doctor-ak-portal' ); ?> <span aria-hidden="true">→</span></a>
							<?php endif; ?>
							<a class="dak-button dak-button-primary dak-home-labs-partners-book" href="<?php echo esc_url( $lab_tests_url ); ?>"><?php esc_html_e( 'Book a test', 'doctor-ak-portal' ); ?></a>
						</div>
					</div>

					<div class="dak-home-labs-marquee" style="--dak-marquee-duration: <?php echo esc_attr( max( 24, $dak_lab_count * $dak_lab_repeat * 4 ) ); ?>s">
						<div class="dak-home-labs-marquee-inner">
							<ul class="dak-home-labs-track" aria-labelledby="dak-home-labs-partners-title">
								<?php
								for ( $dak_r = 0; $dak_r < $dak_lab_repeat; $dak_r++ ) {
									foreach ( $partner_labs as $dak_lab ) {
										$dak_lab_card( $dak_lab, $dak_r > 0 );
									}
								}
								?>
							</ul>
							<ul class="dak-home-labs-track is-copy" aria-hidden="true">
								<?php
								for ( $dak_r = 0; $dak_r < $dak_lab_repeat; $dak_r++ ) {
									foreach ( $partner_labs as $dak_lab ) {
										$dak_lab_card( $dak_lab, true );
									}
								}
								?>
							</ul>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( $hero_video_url ) : ?>
		<section class="dak-home-section dak-home-video-tour">
			<div class="dak-home-video-tour-heading">
				<div>
					<span class="dak-eyebrow"><?php esc_html_e( 'How It Works', 'doctor-ak-portal' ); ?></span>
					<h2 class="dak-home-serif"><?php esc_html_e( 'Booking an appointment, start to finish.', 'doctor-ak-portal' ); ?></h2>
				</div>
				<p><?php esc_html_e( 'A short walkthrough of the whole process — choosing your doctor, picking a time that suits you, and confirming your appointment in a couple of minutes.', 'doctor-ak-portal' ); ?></p>
			</div>

			<div class="dak-home-video-tour-panel">
				<button
					type="button"
					class="dak-home-hero-visual"
					data-dak-home-video
					data-video-url="<?php echo esc_url( $hero_video_url ); ?>"
					data-video-title="<?php esc_attr_e( 'How to Book an Appointment', 'doctor-ak-portal' ); ?>"
					aria-label="<?php esc_attr_e( 'Play the booking walkthrough video', 'doctor-ak-portal' ); ?>"
				>
					<video
						class="dak-home-hero-visual-video"
						src="<?php echo esc_url( $hero_video_url ); ?>"
						autoplay
						muted
						loop
						playsinline
						preload="auto"
					></video>
				</button>

				<div class="dak-home-video-tour-features">
					<?php foreach ( $dak_home_trust_points as $dak_point ) : ?>
						<div class="dak-home-video-tour-feature">
							<span class="dak-home-video-tour-feature-icon" aria-hidden="true"><?php echo $dak_home_icons[ $dak_point['icon'] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<strong><?php echo esc_html( $dak_point['title'] ); ?></strong>
								<span><?php echo esc_html( $dak_point['text'] ); ?></span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $dak_home_specialty_tiles ) ) : ?>
		<section class="dak-home-section dak-home-specialties">
			<div class="dak-directory-header dak-home-specialties-header">
				<span class="dak-eyebrow"><?php esc_html_e( 'Online Consultation', 'doctor-ak-portal' ); ?></span>
				<h2><?php esc_html_e( 'Consult Top Doctors Online For Any Health Concern', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Private video consultations with verified specialists — pick a specialty to see who is available.', 'doctor-ak-portal' ); ?></p>
			</div>

			<?php // The Specialties page's tiles (icon, name, video doctors, arrow), each in its specialty's colour. ?>
			<ul class="dak-spec-grid dak-spec-set">
				<?php foreach ( $dak_home_specialty_tiles as $dak_specialty ) : ?>
					<li class="dak-spec-item">
						<a class="dak-spec-tile <?php echo esc_attr( $dak_specialty['tint'] ); ?>" href="<?php echo esc_url( $dak_specialty['url'] ); ?>">
							<span class="dak-spec-icon"><?php echo $dak_specialty['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG (Specialty_Style::icon()). ?></span>
							<span class="dak-spec-text">
								<span class="dak-spec-name"><?php echo esc_html( $dak_specialty['label'] ); ?></span>
								<span class="dak-spec-meta">
									<?php
									/* translators: %s: number of doctors in this specialty who offer video visits. */
									echo esc_html( sprintf( _n( '%s video doctor', '%s video doctors', $dak_specialty['count'], 'doctor-ak-portal' ), number_format_i18n( $dak_specialty['count'] ) ) );
									?>
								</span>
							</span>
							<span class="dak-spec-go" aria-hidden="true"><?php echo $dak_home_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="dak-home-section-footer">
				<?php if ( ! empty( $video_booking_url ) ) : ?>
					<a class="dak-button dak-button-primary" href="<?php echo esc_url( $video_booking_url ); ?>">
						<?php esc_html_e( 'All video consult specialties', 'doctor-ak-portal' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $directory_url ) : ?>
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $directory_url ); ?>">
						<?php esc_html_e( 'See all specialties', 'doctor-ak-portal' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $services_html ) ) : ?>
		<section class="dak-home-section dak-home-services">
			<div class="dak-directory-header dak-home-services-header">
				<h2><?php esc_html_e( 'Our', 'doctor-ak-portal' ); ?> <span class="dak-home-services-accent"><?php esc_html_e( 'Healthcare', 'doctor-ak-portal' ); ?></span> <?php esc_html_e( 'Services', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Comprehensive healthcare solutions for you and your family.', 'doctor-ak-portal' ); ?></p>
			</div>

			<div class="dak-home-services-list">
				<?php foreach ( $services_html as $dak_card_html ) : ?>
					<?php echo $dak_card_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card partial escapes its own output. ?>
				<?php endforeach; ?>
			</div>

			<?php if ( $services_url ) : ?>
				<div class="dak-home-section-footer">
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $services_url ); ?>">
						<?php esc_html_e( 'View All Services', 'doctor-ak-portal' ); ?>
						<?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $doctors_html ) ) : ?>
		<section class="dak-home-section dak-home-doctors">
			<div class="dak-featured-doctors-header">
				<div>
					<span class="dak-eyebrow">
						<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.6 3.4v3.9a3 3 0 0 0 6 0V3.4"/><path d="M4.2 3.4h2.6M10.4 3.4H13"/><path d="M8.6 10.3v1.9a3.6 3.6 0 0 0 7.2 0v-1.4"/><circle cx="15.8" cy="9" r="1.6"/></svg>
						<?php esc_html_e( 'Our Specialists', 'doctor-ak-portal' ); ?>
					</span>
					<h2><?php esc_html_e( 'Doctors Available Now', 'doctor-ak-portal' ); ?></h2>
					<p><?php esc_html_e( 'Our experienced and compassionate doctors are here to provide you with high-quality care and personalized treatment.', 'doctor-ak-portal' ); ?></p>
				</div>

				<?php if ( $directory_url ) : ?>
					<a class="dak-button dak-button-secondary dak-featured-doctors-view-more" href="<?php echo esc_url( $directory_url ); ?>">
						<?php esc_html_e( 'View All Doctors', 'doctor-ak-portal' ); ?>
						<?php echo $dak_home_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				<?php endif; ?>
			</div>

			<div class="dak-featured-doctors-slider">
				<button type="button" class="dak-featured-doctors-nav dak-featured-doctors-prev" id="dak-featured-doctors-prev" aria-label="<?php esc_attr_e( 'Previous doctors', 'doctor-ak-portal' ); ?>">
					<?php echo $dak_home_icons['chevron_left']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>

				<div class="dak-featured-doctors-track" id="dak-featured-doctors-track" data-loop>
					<?php foreach ( $doctors_html as $dak_card_html ) : ?>
						<div class="dak-featured-doctors-slide">
							<?php echo $dak_card_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card partial escapes its own output. ?>
						</div>
					<?php endforeach; ?>
				</div>

				<button type="button" class="dak-featured-doctors-nav dak-featured-doctors-next" id="dak-featured-doctors-next" aria-label="<?php esc_attr_e( 'Next doctors', 'doctor-ak-portal' ); ?>">
					<?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>
			</div>

			<div class="dak-home-doctors-dots" id="dak-featured-doctors-dots" aria-hidden="true"></div>

			<?php if ( $directory_url ) : ?>
				<a class="dak-button dak-button-primary dak-featured-doctors-view-more-mobile" href="<?php echo esc_url( $directory_url ); ?>">
					<?php esc_html_e( 'View All Doctors', 'doctor-ak-portal' ); ?>
				</a>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $clinic_locations ) ) : ?>
		<section class="dak-home-section dak-home-clinics" id="dak-home-clinics">
			<div class="dak-directory-header dak-home-clinics-header">
				<span class="dak-eyebrow">
					<?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php esc_html_e( 'Visit Us', 'doctor-ak-portal' ); ?>
				</span>
				<h2><?php echo esc_html( sprintf( /* translators: %d: number of clinics. */ _n( 'Our Clinic', 'Our %d Clinics Across Pakistan', $stats['clinics_count'], 'doctor-ak-portal' ), $stats['clinics_count'] ) ); ?></h2>
				<p><?php esc_html_e( 'Trusted locations near you', 'doctor-ak-portal' ); ?></p>
			</div>

			<?php // Only when there are too few clinics for the turning rings below. ?>
			<?php if ( count( $clinic_locations ) < 4 ) : ?>
			<?php
			// A continuously scrolling ticker: one cycle of cards (repeated until it
			// is comfortably wider than the screen) rendered twice back to back, so
			// the CSS animation can slide exactly half the track and loop seamlessly.
			$dak_clinic_cycle = array();
			while ( count( $dak_clinic_cycle ) < 8 ) {
				$dak_clinic_cycle = array_merge( $dak_clinic_cycle, $clinic_locations );
			}
			?>
			<div class="dak-home-clinics-ticker" data-dak-marquee>
				<?php // Pause / resume control for the moving row (WCAG 2.2.2); hidden when motion is reduced, since the row doesn't move then. ?>
				<button type="button" class="dak-home-clinics-pause" data-dak-marquee-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Pause scrolling clinics', 'doctor-ak-portal' ); ?>">
					<svg class="dak-home-clinics-pause-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><rect x="5.5" y="4.5" width="3" height="11" rx="1"/><rect x="11.5" y="4.5" width="3" height="11" rx="1"/></svg>
					<svg class="dak-home-clinics-play-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.5 4.3v11.4a1 1 0 0 0 1.53.85l9-5.7a1 1 0 0 0 0-1.7l-9-5.7A1 1 0 0 0 6.5 4.3z"/></svg>
				</button>
				<div class="dak-home-clinics-marquee">
					<div class="dak-home-clinics-track" style="--dak-marquee-duration: <?php echo esc_attr( count( $dak_clinic_cycle ) * 4 ); ?>s;">
						<?php foreach ( array( false, true ) as $dak_is_duplicate ) : ?>
							<?php foreach ( $dak_clinic_cycle as $dak_clinic ) : ?>
								<?php
								$dak_clinic_card_url = $clinic_profile_url ? \DoctorAKPortal\Includes\Clinic_Pages::url( $dak_clinic['id'] ) : '';
								$dak_clinic_subtitle = implode( ', ', array_filter( array( $dak_clinic['area_label'], $dak_clinic['city_label'] ) ) );
								if ( '' === $dak_clinic_subtitle ) {
									$dak_clinic_subtitle = $dak_clinic['address'];
								}
								$dak_clinic_card_attrs = $dak_is_duplicate ? ' aria-hidden="true" tabindex="-1"' : '';
								?>
								<?php if ( $dak_clinic_card_url ) : ?>
									<a class="dak-home-clinic-card" href="<?php echo esc_url( $dak_clinic_card_url ); ?>"<?php echo $dak_clinic_card_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<?php else : ?>
									<div class="dak-home-clinic-card"<?php echo $dak_is_duplicate ? ' aria-hidden="true"' : ''; ?>>
								<?php endif; ?>
									<?php if ( ! empty( $dak_clinic['logo_url'] ) ) : ?>
										<span class="dak-home-clinic-avatar has-logo" aria-hidden="true"><img src="<?php echo esc_url( $dak_clinic['logo_url'] ); ?>" alt="" width="44" height="44" loading="lazy" decoding="async"></span>
									<?php else : ?>
										<span class="dak-home-clinic-avatar" aria-hidden="true"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
									<?php endif; ?>
									<strong><?php echo esc_html( $dak_clinic['name'] ); ?></strong>
									<?php if ( '' !== $dak_clinic_subtitle ) : ?>
										<span class="dak-home-clinic-sub"><?php echo esc_html( $dak_clinic_subtitle ); ?></span>
									<?php endif; ?>
								<?php echo $dak_clinic_card_url ? '</a>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endforeach; ?>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<?php
			// The same clinics as round marks on two slowly turning rings
			// around the clinic count: up to 16 outside and 8 inside (12 and 6
			// on phones, which hide the rest, so the clinics phones show are
			// dealt out first). A mark is the clinic's logo, or its initials;
			// the name shows on hover or focus. It replaces the ticker above,
			// which stays only when there are too few clinics for a ring.
			$dak_clinic_orbit   = array_slice( $clinic_locations, 0, 24 );
			$dak_orbit_total    = count( $dak_clinic_orbit );
			$dak_orbit_inner    = $dak_orbit_total >= 12 ? min( 8, intdiv( $dak_orbit_total, 3 ) ) : 0;
			$dak_orbit_outer    = $dak_orbit_total - $dak_orbit_inner;
			$dak_orbit_outer_sm = min( 12, $dak_orbit_outer );
			$dak_orbit_inner_sm = min( 6, $dak_orbit_inner );
			$dak_orbit_rings    = array(
				'outer' => array(
					'clinics' => array_merge(
						array_slice( $dak_clinic_orbit, 0, $dak_orbit_outer_sm ),
						array_slice( $dak_clinic_orbit, $dak_orbit_outer_sm + $dak_orbit_inner_sm, $dak_orbit_outer - $dak_orbit_outer_sm )
					),
					'sm'      => $dak_orbit_outer_sm,
				),
				'inner' => array(
					'clinics' => array_merge(
						array_slice( $dak_clinic_orbit, $dak_orbit_outer_sm, $dak_orbit_inner_sm ),
						array_slice( $dak_clinic_orbit, $dak_orbit_outer + $dak_orbit_inner_sm )
					),
					'sm'      => $dak_orbit_inner_sm,
				),
			);
			// "Al Momina Hospital" → "AM": the mark for a clinic without a logo.
			$dak_orbit_initials = function ( $name ) {
				$letters = '';

				foreach ( preg_split( '/\s+/u', (string) $name ) as $dak_word ) {
					$dak_word = preg_replace( '/[^\p{L}\p{N}]/u', '', $dak_word );

					if ( '' !== $dak_word ) {
						$letters .= mb_substr( $dak_word, 0, 1 );
					}

					if ( mb_strlen( $letters ) >= 2 ) {
						break;
					}
				}

				return mb_strtoupper( $letters );
			};
			?>
			<?php if ( $dak_orbit_total >= 4 ) : ?>
				<div class="dak-home-clinics-orbit" data-dak-marquee>
					<button type="button" class="dak-home-clinics-pause" data-dak-marquee-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Pause turning clinics', 'doctor-ak-portal' ); ?>">
						<svg class="dak-home-clinics-pause-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><rect x="5.5" y="4.5" width="3" height="11" rx="1"/><rect x="11.5" y="4.5" width="3" height="11" rx="1"/></svg>
						<svg class="dak-home-clinics-play-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.5 4.3v11.4a1 1 0 0 0 1.53.85l9-5.7a1 1 0 0 0 0-1.7l-9-5.7A1 1 0 0 0 6.5 4.3z"/></svg>
					</button>

					<div class="dak-home-clinics-orbit-hub" aria-hidden="true">
						<span class="dak-home-clinics-orbit-hub-icon"><?php echo $dak_home_icons['pin']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<strong><?php echo esc_html( number_format_i18n( (int) $stats['clinics_count'] ) ); ?></strong>
						<span><?php esc_html_e( 'clinics', 'doctor-ak-portal' ); ?></span>
					</div>

					<?php foreach ( $dak_orbit_rings as $dak_ring_key => $dak_ring ) : ?>
						<?php
						if ( empty( $dak_ring['clinics'] ) ) {
							continue;
						}
						?>
						<ul class="dak-home-clinics-orbit-ring<?php echo 'inner' === $dak_ring_key ? ' is-inner' : ''; ?>" style="--dak-orbit-count: <?php echo esc_attr( count( $dak_ring['clinics'] ) ); ?>; --dak-orbit-count-sm: <?php echo esc_attr( max( 1, $dak_ring['sm'] ) ); ?>;">
							<?php foreach ( $dak_ring['clinics'] as $dak_orbit_index => $dak_clinic ) : ?>
								<?php
								$dak_clinic_card_url = $clinic_profile_url ? \DoctorAKPortal\Includes\Clinic_Pages::url( $dak_clinic['id'] ) : '';
								$dak_clinic_city     = '' !== $dak_clinic['city_label'] ? $dak_clinic['city_label'] : $dak_clinic['area_label'];
								$dak_orbit_label     = '' !== (string) $dak_clinic_city ? $dak_clinic['name'] . ', ' . $dak_clinic_city : $dak_clinic['name'];
								?>
								<li class="dak-home-clinics-orbit-slot" style="--dak-orbit-i: <?php echo esc_attr( $dak_orbit_index ); ?>;">
									<?php if ( $dak_clinic_card_url ) : ?>
										<a class="dak-home-clinics-orbit-item" href="<?php echo esc_url( $dak_clinic_card_url ); ?>" aria-label="<?php echo esc_attr( $dak_orbit_label ); ?>">
									<?php else : ?>
										<div class="dak-home-clinics-orbit-item" role="img" aria-label="<?php echo esc_attr( $dak_orbit_label ); ?>">
									<?php endif; ?>
										<?php if ( ! empty( $dak_clinic['logo_url'] ) ) : ?>
											<span class="dak-home-clinics-orbit-pin has-logo" aria-hidden="true"><img src="<?php echo esc_url( $dak_clinic['logo_url'] ); ?>" alt="" width="60" height="60" loading="lazy" decoding="async"></span>
										<?php else : ?>
											<span class="dak-home-clinics-orbit-pin" aria-hidden="true"><span class="dak-home-clinics-orbit-initials"><?php echo esc_html( $dak_orbit_initials( $dak_clinic['name'] ) ); ?></span></span>
										<?php endif; ?>
										<span class="dak-home-clinics-orbit-tip" aria-hidden="true">
											<span class="dak-home-clinics-orbit-name"><?php echo esc_html( $dak_clinic['name'] ); ?></span>
											<span class="dak-home-clinics-orbit-city"<?php echo '' === (string) $dak_clinic_city ? ' hidden' : ''; ?>><?php echo esc_html( $dak_clinic_city ); ?></span>
										</span>
									<?php if ( $dak_clinic_card_url ) : ?>
										</a>
									<?php else : ?>
										</div>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( $clinics_url ) : ?>
				<div class="dak-home-section-footer">
					<a class="dak-button dak-button-secondary" href="<?php echo esc_url( $clinics_url ); ?>">
						<?php esc_html_e( 'View All Clinics', 'doctor-ak-portal' ); ?>
						<?php echo $dak_home_icons['arrow']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $marketing_videos ) || ! empty( $videos ) ) : ?>
		<section class="dak-home-section dak-home-videos" id="dak-home-videos">
			<div class="dak-home-videos-inner">
			<div class="dak-home-videos-header">
				<span class="dak-home-videos-live"><?php esc_html_e( 'Inside our clinics', 'doctor-ak-portal' ); ?></span>
				<h2><?php esc_html_e( 'More From', 'doctor-ak-portal' ); ?> <em><?php esc_html_e( 'Our Clinic', 'doctor-ak-portal' ); ?></em></h2>
				<p><?php esc_html_e( 'Real moments from our clinics. Tap any clip to watch it full screen, with sound.', 'doctor-ak-portal' ); ?></p>

				<?php if ( ! empty( $videos_page_url ) ) : ?>
					<div class="dak-home-videos-more">
						<a class="dak-home-videos-viewall" href="<?php echo esc_url( $videos_page_url ); ?>">
							<?php
							echo esc_html(
								! empty( $videos_total ) && $videos_total > count( $videos )
									/* translators: %d: number of videos. */
									? sprintf( __( 'View all %d videos', 'doctor-ak-portal' ), $videos_total )
									: __( 'View all videos', 'doctor-ak-portal' )
							);
							?>
							<?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
					</div>
				<?php endif; ?>
			</div>

			<div class="dak-home-videos-slider">
				<button type="button" class="dak-home-videos-nav dak-home-videos-prev" id="dak-home-videos-prev" aria-label="<?php esc_attr_e( 'Previous videos', 'doctor-ak-portal' ); ?>">
					<?php echo $dak_home_icons['chevron_left']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>

				<div class="dak-home-videos-grid" id="dak-home-videos-track" data-loop>
					<?php foreach ( $marketing_videos as $dak_marketing_video_index => $dak_marketing_video_url ) : ?>
						<button
							type="button"
							class="dak-home-video-card"
							data-dak-home-video
							data-video-url="<?php echo esc_url( $dak_marketing_video_url ); ?>"
							data-video-title="<?php echo esc_attr( sprintf( /* translators: %d: video number. */ __( 'Marketing Video %d', 'doctor-ak-portal' ), $dak_marketing_video_index + 1 ) ); ?>"
							aria-label="<?php echo esc_attr( sprintf( /* translators: %d: video number. */ __( 'Play marketing video %d', 'doctor-ak-portal' ), $dak_marketing_video_index + 1 ) ); ?>"
						>
							<video src="<?php echo esc_url( $dak_marketing_video_url ); ?>" muted loop playsinline preload="none" data-gallery-video></video>
							<span class="dak-home-video-play" data-label="<?php esc_attr_e( 'Watch with sound', 'doctor-ak-portal' ); ?>" aria-hidden="true"><?php echo $dak_home_icons['play']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
					<?php endforeach; ?>

					<?php foreach ( $videos as $dak_video ) : ?>
						<button
							type="button"
							class="dak-home-video-card"
							data-dak-home-video
							data-video-url="<?php echo esc_url( $dak_video['video_url'] ); ?>"
							data-video-title="<?php echo esc_attr( $dak_video['title'] ); ?>"
							aria-label="<?php echo esc_attr( '' !== $dak_video['title'] ? $dak_video['title'] : __( 'Play video', 'doctor-ak-portal' ) ); ?>"
						>
							<video src="<?php echo esc_url( $dak_video['video_url'] ); ?>" muted loop playsinline preload="none" data-gallery-video></video>
							<span class="dak-home-video-play" data-label="<?php esc_attr_e( 'Watch with sound', 'doctor-ak-portal' ); ?>" aria-hidden="true"><?php echo $dak_home_icons['play']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php if ( '' !== $dak_video['title'] ) : ?>
								<span class="dak-home-video-title"><?php echo esc_html( $dak_video['title'] ); ?></span>
							<?php endif; ?>
						</button>
					<?php endforeach; ?>
				</div>

				<button type="button" class="dak-home-videos-nav dak-home-videos-next" id="dak-home-videos-next" aria-label="<?php esc_attr_e( 'Next videos', 'doctor-ak-portal' ); ?>">
					<?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>
			</div>

			<div class="dak-home-videos-dots" id="dak-home-videos-dots" aria-hidden="true"></div>
			</div>
		</section>

		<div class="dak-home-video-modal" id="dak-home-video-modal" aria-hidden="true">
			<div class="dak-home-video-modal-overlay" id="dak-home-video-modal-overlay"></div>

			<div class="dak-home-video-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="dak-home-video-modal-title">
				<button type="button" class="dak-home-video-modal-close" id="dak-home-video-modal-close" aria-label="<?php esc_attr_e( 'Close', 'doctor-ak-portal' ); ?>">&times;</button>
				<h2 id="dak-home-video-modal-title" class="dak-home-video-modal-title dak-hidden"></h2>
				<video id="dak-home-video-modal-player" controls playsinline></video>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $blogs_html ) ) : ?>
		<section class="dak-home-section dak-home-blogs">
			<div class="dak-home-blogs-header">
				<div>
					<h2><?php esc_html_e( 'From Our Blog', 'doctor-ak-portal' ); ?></h2>
					<p><?php esc_html_e( 'Health tips, clinic news and articles from our doctors.', 'doctor-ak-portal' ); ?></p>
				</div>
				<?php if ( $blogs_url ) : ?>
					<a class="dak-home-blogs-viewall" href="<?php echo esc_url( $blogs_url ); ?>"><?php esc_html_e( 'View All', 'doctor-ak-portal' ); ?></a>
				<?php endif; ?>
			</div>

			<div class="dak-blog-grid">
				<?php foreach ( $blogs_html as $dak_blog_card_html ) : ?>
					<?php echo $dak_blog_card_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card partial escapes its own output. ?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php
	// Frequently asked questions — plain <details> accordion (no script), and the
	// same list is echoed as FAQPage structured data so search engines can show
	// them. Edit the wording here; each entry is [ question, answer ].
	$dak_home_faqs = array(
		array(
			__( 'How do I book an appointment?', 'doctor-ak-portal' ),
			__( 'Pick a doctor (or a service), choose a clinic visit or a video consultation, then select a date and time that suits you. It takes under a minute, and you can do it from your phone.', 'doctor-ak-portal' ),
		),
		array(
			__( 'Can I consult a doctor online?', 'doctor-ak-portal' ),
			__( 'Yes. Doctors who offer video consultations are marked on their profile. Book a slot, then join a secure video call from your dashboard at your appointment time.', 'doctor-ak-portal' ),
		),
		array(
			__( 'How much will a consultation cost?', 'doctor-ak-portal' ),
			__( 'Every fee is shown in PKR before you confirm, so there are no surprises. You also get an itemised invoice for each visit.', 'doctor-ak-portal' ),
		),
		array(
			__( 'Can I reschedule or cancel my appointment?', 'doctor-ak-portal' ),
			__( 'Yes. Log in to your dashboard, open your appointments and change or cancel a booking from there.', 'doctor-ak-portal' ),
		),
		array(
			__( 'Where are your clinics?', 'doctor-ak-portal' ),
			__( 'We have clinics across Karachi and other cities. Open the Clinics page to see every location, its address and phone number, and the doctors available there.', 'doctor-ak-portal' ),
		),
		array(
			__( 'Where can I find my prescriptions and reports?', 'doctor-ak-portal' ),
			__( 'Prescriptions and reports from your visits are saved to your patient record, so you can open them any time from your dashboard.', 'doctor-ak-portal' ),
		),
		array(
			__( 'Is my personal and medical information safe?', 'doctor-ak-portal' ),
			__( 'Your details are only visible to you and the clinic team who care for you, and you sign in with your own account to see them.', 'doctor-ak-portal' ),
		),
	);
	?>
	<section class="dak-home-section dak-home-faq">
		<div class="dak-home-faq-intro">
			<span class="dak-eyebrow"><?php esc_html_e( 'FAQ', 'doctor-ak-portal' ); ?></span>
			<h2><?php esc_html_e( 'Frequently Asked Questions', 'doctor-ak-portal' ); ?></h2>
			<p><?php esc_html_e( 'Quick answers about booking, video consultations and your records.', 'doctor-ak-portal' ); ?></p>

			<?php if ( '' !== $dak_home_booking_phone ) : ?>
				<a class="dak-home-faq-call" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_home_booking_phone ) ); ?>">
					<span class="dak-home-faq-call-icon" aria-hidden="true"><?php echo $dak_home_icons['phone']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span>
						<?php esc_html_e( 'Still have questions?', 'doctor-ak-portal' ); ?>
						<strong><?php echo esc_html( $dak_home_booking_phone ); ?></strong>
					</span>
				</a>
			<?php endif; ?>
		</div>

		<div class="dak-home-faq-list">
			<?php foreach ( $dak_home_faqs as $dak_faq_index => $dak_faq ) : ?>
				<details class="dak-home-faq-item"<?php echo 0 === $dak_faq_index ? ' open' : ''; ?>>
					<summary>
						<span><?php echo esc_html( $dak_faq[0] ); ?></span>
						<span class="dak-home-faq-toggle" aria-hidden="true"></span>
					</summary>
					<p><?php echo esc_html( $dak_faq[1] ); ?></p>
				</details>
			<?php endforeach; ?>
		</div>

		<script type="application/ld+json">
			<?php
			echo wp_json_encode(
				array(
					'@context'   => 'https://schema.org',
					'@type'      => 'FAQPage',
					'mainEntity' => array_map(
						function ( $faq ) {
							return array(
								'@type'          => 'Question',
								'name'           => $faq[0],
								'acceptedAnswer' => array(
									'@type' => 'Answer',
									'text'  => $faq[1],
								),
							);
						},
						$dak_home_faqs
					),
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON in a script block.
			?>
		</script>
	</section>

	<?php if ( $doctor_register_url ) : ?>
		<section class="dak-home-join-doctors">
			<div class="dak-home-join-doctors-inner">
				<div class="dak-home-join-doctors-copy">
					<span class="dak-eyebrow"><?php esc_html_e( 'For Doctors', 'doctor-ak-portal' ); ?></span>
					<h2 class="dak-home-serif"><?php esc_html_e( 'Grow your practice with us.', 'doctor-ak-portal' ); ?></h2>
					<p><?php esc_html_e( 'Join our growing network of specialists — set your own weekly hours, consult patients online or in-clinic, and track your earnings from your own dashboard.', 'doctor-ak-portal' ); ?></p>

					<a class="dak-button dak-button-primary dak-button-lg" href="<?php echo esc_url( $doctor_register_url ); ?>">
						<?php esc_html_e( 'Join as a Doctor', 'doctor-ak-portal' ); ?>
						<?php echo $dak_home_icons['chevron']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>

					<?php if ( '' !== $dak_home_booking_phone ) : ?>
						<a class="dak-home-booking-contact" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $dak_home_booking_phone ) ); ?>">
							<span class="dak-home-booking-contact-icon" aria-hidden="true"><?php echo $dak_home_icons['phone']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span>
								<em><?php esc_html_e( 'Have questions? Call us', 'doctor-ak-portal' ); ?></em>
								<strong><?php echo esc_html( $dak_home_booking_phone ); ?></strong>
							</span>
						</a>
					<?php endif; ?>
				</div>

				<div class="dak-home-join-doctors-card">
					<h3><?php esc_html_e( 'Why doctors choose us', 'doctor-ak-portal' ); ?></h3>

					<ul class="dak-home-join-doctors-list">
						<li>
							<span class="dak-home-join-doctors-check" aria-hidden="true"><?php echo $dak_home_icons['check']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php esc_html_e( 'Flexible weekly scheduling — you set your own hours', 'doctor-ak-portal' ); ?>
						</li>
						<li>
							<span class="dak-home-join-doctors-check" aria-hidden="true"><?php echo $dak_home_icons['check']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php esc_html_e( 'Video and in-clinic consultations, your choice', 'doctor-ak-portal' ); ?>
						</li>
						<li>
							<span class="dak-home-join-doctors-check" aria-hidden="true"><?php echo $dak_home_icons['check']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php esc_html_e( 'Transparent revenue share, tracked in your own dashboard', 'doctor-ak-portal' ); ?>
						</li>
						<li>
							<span class="dak-home-join-doctors-check" aria-hidden="true"><?php echo $dak_home_icons['check']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<?php esc_html_e( 'Dedicated admin support for booking and billing', 'doctor-ak-portal' ); ?>
						</li>
					</ul>

					<a class="dak-button dak-button-secondary dak-button-block" href="<?php echo esc_url( $doctor_register_url ); ?>">
						<?php esc_html_e( 'Get Started', 'doctor-ak-portal' ); ?>
					</a>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $best_by_speciality ) ) : ?>
		<section class="dak-home-section dak-home-best">
			<div class="dak-directory-header dak-home-best-header">
				<h2><?php esc_html_e( 'Best Doctors by Speciality', 'doctor-ak-portal' ); ?></h2>
				<p><?php esc_html_e( 'Pick a speciality to see our most experienced specialists in that field.', 'doctor-ak-portal' ); ?></p>
			</div>

			<div class="dak-home-best-links">
				<?php foreach ( $best_by_speciality as $dak_best_group ) : ?>
					<a class="dak-home-best-link" href="<?php echo esc_url( $dak_best_group['url'] ? $dak_best_group['url'] : '#' ); ?>">
						<span class="dak-home-best-link-icon" aria-hidden="true"><?php echo $dak_home_icons['user']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="dak-home-best-link-text">
							<span class="dak-home-best-link-title">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: a speciality, e.g. "Gastroenterologist". */
										__( 'Best %s', 'doctor-ak-portal' ),
										$dak_best_group['label']
									)
								);
								?>
							</span>
							<span class="dak-home-best-link-count">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: number of doctors. */
										_n( '%d doctor', '%d doctors', $dak_best_group['count'], 'doctor-ak-portal' ),
										$dak_best_group['count']
									)
								);
								?>
							</span>
						</span>
						<span class="dak-home-best-link-arrow" aria-hidden="true">&rarr;</span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

</div>

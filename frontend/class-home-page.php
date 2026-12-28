<?php
/**
 * Backs the [dak_home] shortcode — the plugin-owned public home page.
 *
 * @package DoctorAKPortal\Frontend
 */

namespace DoctorAKPortal\Frontend;

use DoctorAKPortal\Includes\Appointments;
use DoctorAKPortal\Includes\Assets;
use DoctorAKPortal\Includes\Blogs;
use DoctorAKPortal\Includes\Clinic_Locations;
use DoctorAKPortal\Includes\Home_Videos;
use DoctorAKPortal\Includes\Page_Finder;
use DoctorAKPortal\Includes\Roles;
use DoctorAKPortal\Includes\Services;
use DoctorAKPortal\Includes\Specializations;
use DoctorAKPortal\Includes\Symptom_Mappings;
use DoctorAKPortal\Includes\Template_Loader;
use DoctorAKPortal\Includes\Video_Pricing;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Home_Page
 *
 * Composes the marketing home page from data the plugin already tracks —
 * no new queries: doctor cards from Doctors_Directory (same view-model the
 * directory grid and Featured_Doctors slider already use), service cards
 * from Services::grouped_active_for_public_directory() (same as
 * Services_Directory), and headline stats from existing user/appointment
 * counts. Rendered on a dedicated page created by Page_Installer on
 * activation and set as the site's static front page.
 */
class Home_Page {

	/**
	 * Shortcode tag this controller backs.
	 *
	 * @var string
	 */
	const SHORTCODE_TAG = 'dak_home';

	/**
	 * How many doctors/services to feature on the home page.
	 *
	 * @var int
	 */
	const FEATURED_DOCTORS_LIMIT  = 8;
	const FEATURED_SERVICES_LIMIT = 5;
	const FEATURED_CLINICS_LIMIT  = 24;
	const FEATURED_BLOGS_LIMIT    = 3;

	/**
	 * "Best doctors by speciality": how many specialities to show, and how many
	 * doctors under each.
	 *
	 * @var int
	 */
	const BEST_SPECIALITIES_LIMIT = 8;

	/**
	 * Bundled hero preview video shipped with the plugin (assets/videos/) —
	 * distinct from the admin-uploaded Home_Videos list: this one plays
	 * inline in the hero itself, not the "Marketing Videos" grid below.
	 *
	 * @var string
	 */
	const HERO_VIDEO_PATH = 'assets/videos/thumbnail.mp4';

	/**
	 * Bundled hero banner photo (assets/images/) shown behind the hero
	 * headline.
	 *
	 * @var string
	 */
	const HERO_BANNER_IMAGE_PATH = 'assets/images/doctor-banner.avif';

	/**
	 * Bundled photos for the hero's video-consult and clinics slides, keyed
	 * by slide. (The offers slide uses a patterned brand background instead,
	 * so its discount cards stand out.)
	 *
	 * @var string[]
	 */
	const HERO_SLIDE_IMAGE_PATHS = array(
		'video'   => 'assets/images/our_doctors_banner.jpg',
		'clinics' => 'assets/images/clinic-banner.avif',
		'labs'    => 'assets/images/lab-tests.jpg',
		'offers'  => 'assets/images/discount_image.jpg',
	);

	/**
	 * Most discounted services listed on the hero's "Offers" slide.
	 *
	 * @var int
	 */
	const HERO_OFFERS_LIMIT = 3;

	/**
	 * Bundled marketing reel shown in its own section, separate from the
	 * admin-uploaded Home_Videos list.
	 *
	 * @var string[]
	 */
	const MARKETING_VIDEO_PATHS = array(
		'assets/videos/video-1.mp4',
		'assets/videos/video-2.mp4',
		'assets/videos/video-3.mp4',
		'assets/videos/video-4.mp4',
		'assets/videos/video-5.mp4',
		'assets/videos/video-6.mp4',
	);

	/**
	 * Template loader.
	 *
	 * @var Template_Loader
	 */
	private $template_loader;

	/**
	 * Doctors directory controller — supplies the same doctor card
	 * view-models the full directory and featured-doctors slider use.
	 *
	 * @var Doctors_Directory
	 */
	private $doctors_directory;

	/**
	 * Sets up collaborators.
	 *
	 * @param Template_Loader   $template_loader   Template loader.
	 * @param Doctors_Directory $doctors_directory Doctors directory controller.
	 */
	public function __construct( Template_Loader $template_loader, Doctors_Directory $doctors_directory ) {
		$this->template_loader   = $template_loader;
		$this->doctors_directory = $doctors_directory;
	}

	/**
	 * Enqueues assets only on the Home page itself. Pulls in the same
	 * directory/featured-doctors stylesheets those sections' markup already
	 * depends on (their own controllers only enqueue when THEIR shortcode is
	 * on the page, which isn't the case here), plus the home page's own
	 * layout stylesheet for the hero/trust-strip/testimonials.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_home_page() ) {
			return;
		}

		wp_enqueue_style(
			'doctor-ak-portal-auth',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-auth.css',
			array(),
			Assets::version( 'assets/css/doctor-ak-auth.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-directory',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-directory.css',
			array( 'doctor-ak-portal-auth' ),
			Assets::version( 'assets/css/doctor-ak-directory.css' )
		);

		wp_enqueue_style(
			'doctor-ak-portal-featured-doctors',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-featured-doctors.css',
			array( 'doctor-ak-portal-directory' ),
			Assets::version( 'assets/css/doctor-ak-featured-doctors.css' )
		);

		wp_enqueue_script(
			'doctor-ak-portal-featured-doctors',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-featured-doctors.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-featured-doctors.js' ),
			true
		);

		wp_enqueue_style(
			'doctor-ak-portal-home',
			DOCTOR_AK_PORTAL_URL . 'assets/css/doctor-ak-home.css',
			array( 'doctor-ak-portal-directory', 'doctor-ak-portal-featured-doctors' ),
			Assets::version( 'assets/css/doctor-ak-home.css' )
		);

		// The "Online Consultation" tiles use the Specialties page's look.
		\DoctorAKPortal\Includes\Specialty_Style::enqueue();

		wp_enqueue_script(
			'doctor-ak-portal-home',
			DOCTOR_AK_PORTAL_URL . 'assets/js/doctor-ak-home.js',
			array(),
			Assets::version( 'assets/js/doctor-ak-home.js' ),
			true
		);
	}

	/**
	 * Renders the shortcode.
	 *
	 * @return string
	 */
	public function render() {
		$doctor_cards = $this->doctors_directory->doctor_cards_data( self::FEATURED_DOCTORS_LIMIT );

		// Uncapped, unlike $doctor_cards above (which is limited to what the
		// featured-doctors carousel shows) — cities_in_use() needs to see
		// every registered doctor to count cities accurately.
		$all_doctor_cards = $this->doctors_directory->doctor_cards_data();

		$doctors_html = array_map(
			function ( $card ) {
				$card['video_discount_percent'] = self::active_video_discount( $card );

				return $this->template_loader->get_template( 'directory/home-doctor-card.php', $card );
			},
			$doctor_cards
		);

		// A compact, name-searchable index of every registered doctor for the
		// hero search popup's live results (see initHeroSearch() in
		// doctor-ak-home.js) — just enough fields to render a result row,
		// filter by the selected city, and link to it, so this stays a small
		// inline JSON blob rather than shipping the full doctor_cards_data()
		// shape (clinic/location/etc.) the visitor doesn't need there.
		$doctor_search_index = array_map(
			function ( $card ) {
				return array(
					'name'      => $card['name'],
					'specialty' => empty( $card['specialization_labels'] ) ? '' : $card['specialization_labels'][0],
					// Primary clinic and its city, e.g. "Lohana Clinic, Hyderabad"
					// — '' when the doctor has no physical clinic on file.
					'location'  => trim( implode( ', ', array_filter( array( $card['clinic_location'], $card['clinic_city_label'] ) ) ), ', ' ),
					'avatarUrl' => $card['avatar_url'],
					'url'       => $card['profile_url'],
					'citySlugs' => $card['city_slugs'],
				);
			},
			$all_doctor_cards
		);

		$directory_url       = Page_Finder::url_for_shortcode( 'doctors_directory' );
		$service_profile_url = Page_Finder::url_for_shortcode( 'service_profile_view' );
		$clinic_profile_url  = Page_Finder::url_for_shortcode( 'clinic_profile_view' );
		$specialties_in_use  = self::specialties_in_use( $directory_url );

		// Unsliced — the hero search popup's "Services" results should cover
		// every bookable service, not just the handful the page's own
		// Services section shows below the fold (see FEATURED_SERVICES_LIMIT).
		$all_service_groups = Services::grouped_active_for_public_directory();
		$service_groups     = array_slice( $all_service_groups, 0, self::FEATURED_SERVICES_LIMIT );

		$services_html = array_map(
			function ( $group ) use ( $service_profile_url ) {
				$group['profile_url'] = \DoctorAKPortal\Includes\Service_Pages::url( $group['id'], array(), $group['name'] );

				return $this->template_loader->get_template( 'directory/home-service-card.php', $group );
			},
			$service_groups
		);

		// Same "everything, not just what's featured on this page" reasoning
		// as $all_service_groups above — every registered clinic, not just
		// the "Visit Us" section's own FEATURED_CLINICS_LIMIT slice.
		$all_clinic_locations = Clinic_Locations::get_all();

		// The three newest published posts, in the same card the Blog page uses.
		$blog_single_url = Page_Finder::url_for_shortcode( 'blog_single' );
		$blogs_html      = array_map(
			function ( $blog ) use ( $blog_single_url ) {
				$blog['view_url'] = $blog_single_url ? add_query_arg( 'blog_id', $blog['id'], $blog_single_url ) : '';

				return $this->template_loader->get_template( 'directory/blog-card.php', $blog );
			},
			Blogs::published_for_public_directory( self::FEATURED_BLOGS_LIMIT )
		);

		wp_localize_script(
			'doctor-ak-portal-home',
			'dakHomeSearch',
			array(
				'doctors'     => $doctor_search_index,
				// 'keywords' is admin-only free text (Services::sanitize_
				// fields_from_request()) — matched against below but never
				// rendered anywhere (see buildSimpleResultRow() in
				// doctor-ak-home.js, which is never passed this field).
				'services'    => array_map(
					function ( $group ) use ( $service_profile_url ) {
						return array(
							'name'     => $group['name'],
							'category' => isset( $group['category_label'] ) ? $group['category_label'] : '',
							'keywords' => isset( $group['keywords'] ) ? $group['keywords'] : '',
							'url'      => $service_profile_url ? \DoctorAKPortal\Includes\Service_Pages::url( $group['id'], array(), $group['name'] ) : '',
						);
					},
					$all_service_groups
				),
				'specialties' => array_map(
					function ( $specialty ) {
						return array(
							'label' => $specialty['label'],
							'count' => $specialty['count'],
							'url'   => $specialty['url'],
						);
					},
					$specialties_in_use
				),
				// Same admin-only, never-rendered 'keywords' as 'services'
				// above (Clinic_Locations::sanitize_keywords()).
				'clinics'     => array_map(
					function ( $clinic_location ) use ( $clinic_profile_url ) {
						return array(
							'name'     => $clinic_location['name'],
							'location' => trim( implode( ', ', array_filter( array( $clinic_location['area_label'], $clinic_location['city_label'] ) ) ), ', ' ),
							// City slug, so the popup's results follow the chosen city.
							'citySlug' => isset( $clinic_location['city'] ) ? (string) $clinic_location['city'] : '',
							// For the "Visit Us" ring's nearest-clinics order (see
							// initNearbyClinics() in doctor-ak-home.js).
							'city'     => isset( $clinic_location['city_label'] ) ? (string) $clinic_location['city_label'] : '',
							'lat'      => isset( $clinic_location['latitude'] ) ? $clinic_location['latitude'] : null,
							'lng'      => isset( $clinic_location['longitude'] ) ? $clinic_location['longitude'] : null,
							'logo'     => isset( $clinic_location['logo_url'] ) ? (string) $clinic_location['logo_url'] : '',
							'keywords' => isset( $clinic_location['keywords'] ) ? $clinic_location['keywords'] : '',
							'url'      => $clinic_profile_url ? \DoctorAKPortal\Includes\Clinic_Pages::url( $clinic_location['id'] ) : '',
						);
					},
					$all_clinic_locations
				),
				// Category headings for the popup's grouped results (see
				// renderResults()/appendResultGroup() in doctor-ak-home.js) —
				// localized here since that file has no server-rendered
				// markup of its own to read translated strings from.
				'labels'      => array(
					'doctors'         => __( 'Doctors', 'doctor-ak-portal' ),
					'services'        => __( 'Services', 'doctor-ak-portal' ),
					'specialties'     => __( 'Specialities', 'doctor-ak-portal' ),
					'clinics'         => __( 'Clinics', 'doctor-ak-portal' ),
					'anyCity'         => __( 'Any city', 'doctor-ak-portal' ),
					/* translators: 1: number shown, 2: total matches. */
					'shownOf'         => __( '%1$d of %2$d', 'doctor-ak-portal' ),
					/* translators: %d: number of doctors. */
					'doctorCount'     => __( '%d doctors', 'doctor-ak-portal' ),
					'doctorCountOne'  => __( '1 doctor', 'doctor-ak-portal' ),
					/* translators: %d: number of matching results. */
					'resultsCount'    => __( '%d results', 'doctor-ak-portal' ),
					'resultsCountOne' => __( '1 result', 'doctor-ak-portal' ),
					'noResults'       => __( 'No results found', 'doctor-ak-portal' ),
					'noCityMatch'     => __( 'No city matches that name.', 'doctor-ak-portal' ),
					'locating'        => __( 'Finding your location…', 'doctor-ak-portal' ),
					'findingCity'     => __( 'Finding your city…', 'doctor-ak-portal' ),
					'locateDenied'    => __( 'Location access is blocked in your browser. Choose your city from the list instead.', 'doctor-ak-portal' ),
					'locateFailed'    => __( 'We couldn’t determine your location. Choose your city from the list instead.', 'doctor-ak-portal' ),
					'locateNone'      => __( 'We don’t have clinics near your location yet. Choose a city from the list.', 'doctor-ak-portal' ),
					/* translators: %s: city name. */
					'locateFound'     => __( 'Nearest city with our doctors: %s', 'doctor-ak-portal' ),
				),
			)
		);

		return $this->template_loader->get_template(
			'directory/home-page.php',
			array(
				'doctors_html'     => $doctors_html,
				'services_html'    => $services_html,
				'specialties'      => $specialties_in_use,
				'cities'           => self::cities_in_use( $all_doctor_cards ),
				// City → areas for the search's Area step (the Clinics page's list).
				'city_areas'       => self::city_areas(),
				// The first few staff-managed videos; "View all videos" opens the Videos page.
				'videos'           => Home_Videos::for_home(),
				'videos_total'     => count( Home_Videos::get_all() ),
				'videos_page_url'  => Page_Finder::url_for_shortcode( 'videos_gallery' ),
				'hero_video_url'   => $this->bundled_asset_url( self::HERO_VIDEO_PATH ),
				'hero_banner_url'  => $this->bundled_asset_url( self::HERO_BANNER_IMAGE_PATH ),
				'hero_slide_images' => array_map( array( __CLASS__, 'bundled_asset_url' ), self::HERO_SLIDE_IMAGE_PATHS ),
				// Real, currently-running discounts for the "Offers" slide.
				'hero_offers'      => self::hero_offers( $all_service_groups, $all_doctor_cards, $service_profile_url ),
				// Lab tests: the hero slide and the advert band (only once
				// partner labs have priced tests).
				'lab_promo'        => Lab_Tests_Page::promo(),
				// No active lab with priced tests → no lab CTAs on the homepage
				// (promo() is built from active labs only).
				'lab_tests_url'    => Lab_Tests_Page::promo() ? Lab_Tests_Page::public_url() : '',
				// Every partner lab taking bookings, for the running strip in
				// the lab tests section (same list as the header's Labs menu).
				'partner_labs'     => Lab_Tests_Page::promo() ? Lab_Browse::partner_labs() : array(),
				'labs_url'         => Lab_Browse::labs_url(),
				// The bundled clips are now part of the managed list (Home_Videos::maybe_seed()).
				'marketing_videos' => array(),
				'directory_url'    => $directory_url,
				// Only once clinically approved rules are published and switched on.
				'symptom_checker_url' => Symptom_Checker::public_url(),
				// "Common:" chips on the symptom card — live symptoms only.
				'symptom_chips'    => '' !== Symptom_Checker::public_url() ? self::symptom_chips() : array(),
				// "Video consult" card: the booking page with Video preselected.
				// "Video consult" (the card, the hero slide, the video offer): the
				// Specialties page for video doctors — every doctor who offers
				// video visits — else the booking page with Video preselected.
				'video_booking_url' => '' !== Doctors_Directory::video_url()
					? Doctors_Directory::video_url()
					: ( '' !== Page_Finder::url_for_shortcode( 'book_appointment' ) ? add_query_arg( 'type', 'video', Page_Finder::url_for_shortcode( 'book_appointment' ) ) : '' ),
				// "Online Consultation" tiles: specialties of doctors who offer video, with how many.
				'video_specialties' => self::video_specialties( $all_doctor_cards, $directory_url ),
				// "Join as a Doctor" opens registration with Doctor preselected.
				'doctor_register_url' => '' !== Page_Finder::url_for_shortcode( 'doctor_register' ) ? add_query_arg( 'role', 'doctor', Page_Finder::url_for_shortcode( 'doctor_register' ) ) : '',
				'services_url'     => Page_Finder::url_for_shortcode( 'services_directory' ),
				'clinics_url'      => Page_Finder::url_for_shortcode( 'clinics_directory' ),
				'clinic_profile_url' => $clinic_profile_url,
				'blogs_html'       => $blogs_html,
				'blogs_url'        => Page_Finder::url_for_shortcode( 'blogs_directory' ),
				'best_by_speciality' => self::best_doctors_by_speciality( $all_doctor_cards, $directory_url ),
				'stats'            => $this->stats( $doctor_cards ),
				'clinic_locations' => self::clinics_across_cities( $all_clinic_locations, self::FEATURED_CLINICS_LIMIT ),
			)
		);
	}

	/**
	 * The symptom card's "Common:" chips: the wanted examples that are LIVE
	 * symptoms (clinically reviewed and activated), matched against each
	 * live symptom's name or any of its phrases. An example with no live
	 * symptom behind it is left out, so no chip ever ends in "no match".
	 * Each chip shows, and hands over, the live symptom's own name.
	 *
	 * @return string[] Symptom names, in the wanted order.
	 */
	private static function symptom_chips() {
		/**
		 * Filters which common symptoms the home page offers as chips.
		 *
		 * @param string[] $wanted Names or phrases, in display order.
		 */
		$wanted = (array) apply_filters( 'doctor_ak_home_symptom_chips', array( 'Fever', 'Stomach pain', 'Pregnancy', 'Skin problem' ) );
		$live   = Symptom_Mappings::public_items();
		$chips  = array();

		foreach ( $wanted as $phrase ) {
			$phrase = mb_strtolower( trim( (string) $phrase ) );

			foreach ( $live as $item ) {
				$names = array_map( 'mb_strtolower', array_map( 'trim', array_merge( array( $item['name'] ), (array) $item['synonyms'] ) ) );

				if ( in_array( $phrase, $names, true ) && ! in_array( $item['name'], $chips, true ) ) {
					$chips[] = $item['name'];
					break;
				}
			}
		}

		return $chips;
	}

	/**
	 * Each city's areas with a published clinic — the Clinics page's own
	 * list (Clinic_Public_Data::cities()) — for the search's Area step.
	 *
	 * @return array city slug => [ { slug, label } ].
	 */
	public static function city_areas() {
		$out = array();

		foreach ( Clinic_Public_Data::cities() as $city ) {
			$out[ $city['slug'] ] = array_map(
				function ( $area ) {
					return array(
						'slug'  => $area['slug'],
						'label' => $area['label'],
					);
				},
				$city['areas']
			);
		}

		return $out;
	}

	/**
	 * Specialties of the doctors who offer video consultations, each with
	 * how many do (most first) — the home page's "Online Consultation" tiles,
	 * in the same look as the Specialties page (icon, colour, count).
	 *
	 * @param array  $doctor_cards  Doctors_Directory::doctor_cards_data() rows.
	 * @param string $directory_url URL of the [doctors_directory] page, or ''.
	 * @return array List of { slug, label, count, url, icon, tint }.
	 */
	public static function video_specialties( array $doctor_cards, $directory_url ) {
		$tiles = array();

		foreach ( $doctor_cards as $card ) {
			if ( empty( $card['video_consultation'] ) ) {
				continue;
			}

			foreach ( (array) $card['specialization_labels'] as $label ) {
				$key = mb_strtolower( $label );

				if ( ! isset( $tiles[ $key ] ) ) {
					$tiles[ $key ] = array(
						'slug'  => $key,
						'label' => $label,
						'count' => 0,
						'url'   => '' === $directory_url ? '' : add_query_arg(
							array(
								'specialization' => rawurlencode( $key ),
								'visit'          => 'video',
							),
							$directory_url
						),
						'icon'  => \DoctorAKPortal\Includes\Specialty_Style::icon( $key ),
						'tint'  => \DoctorAKPortal\Includes\Specialty_Style::tint_class( $key ),
					);
				}

				++$tiles[ $key ]['count'];
			}
		}

		uasort(
			$tiles,
			function ( $a, $b ) {
				return $b['count'] - $a['count'] ?: strcasecmp( $a['label'], $b['label'] );
			}
		);

		return array_values( $tiles );
	}

	/**
	 * The specializations at least one registered doctor actually has, most
	 * represented first — never the full canonical Specializations::get_all()
	 * list, so a tile can't send a visitor to an empty filtered directory and
	 * the booking form's Department picker can't offer one nobody covers.
	 *
	 * Each row's URL preselects that specialty in the directory's filter (see
	 * assets/js/doctor-ak-directory.js), so the value has to be the lowercased
	 * label the filter's <option>s carry, not the slug.
	 *
	 * Public/static so the site header's Doctors mega-menu (see
	 * Site_Header::prepare_data()) can list the same real specialties without
	 * duplicating this query.
	 *
	 * @param string $directory_url URL of the [doctors_directory] page, or '' if not found.
	 * @return array List of { slug, label, count, url }.
	 */
	public static function specialties_in_use( $directory_url ) {
		$counts = array();
		$all    = Specializations::get_all();

		// Only doctors patients can see (approved, not deactivated).
		foreach ( Appointments::active_doctor_ids() as $doctor_id ) {
			foreach ( (array) get_user_meta( $doctor_id, 'doctor_ak_specializations', true ) as $slug ) {
				// Only real specializations — a stray free-typed value in a
				// doctor's meta (e.g. a procedure/condition) isn't one, and
				// would otherwise show up as its own entry.
				if ( '' === $slug || ! isset( $all[ $slug ] ) ) {
					continue;
				}

				$counts[ $slug ] = isset( $counts[ $slug ] ) ? $counts[ $slug ] + 1 : 1;
			}
		}

		arsort( $counts );

		$specialties = array();

		foreach ( $counts as $slug => $count ) {
			$label = $all[ $slug ];

			$specialties[] = array(
				'slug'  => $slug,
				'label' => $label,
				'count' => $count,
				'url'   => '' === $directory_url ? '' : add_query_arg( 'specialization', mb_strtolower( $label ), $directory_url ),
			);
		}

		return $specialties;
	}

	/**
	 * A doctor's video-consultation discount for the slider's "% OFF" tag
	 * (see Video_Pricing::active_discount_percent()), only for doctors who
	 * offer video.
	 *
	 * @param array $card Doctors_Directory::doctor_cards_data() row.
	 * @return int Discount percent, or 0 for no tag.
	 */
	private static function active_video_discount( array $card ) {
		return empty( $card['video_consultation'] ) ? 0 : Video_Pricing::active_discount_percent( (int) $card['id'] );
	}

	/**
	 * The hero's "Offers" slide: the services with the biggest discounts
	 * running right now, plus the best video-consultation discount. Only
	 * real, active discounts — when there are none the slide isn't shown.
	 *
	 * @param array  $service_groups      Services::grouped_active_for_public_directory() rows.
	 * @param array  $doctor_cards        Full Doctors_Directory::doctor_cards_data() rows.
	 * @param string $service_profile_url Base URL of the [service_profile_view] page, or ''.
	 * @return array { services: [ { name, discount_percent, price_label, url } ] (at most HERO_OFFERS_LIMIT), video_percent, max_percent }.
	 */
	private static function hero_offers( array $service_groups, array $doctor_cards, $service_profile_url ) {
		$services = array_values(
			array_filter(
				$service_groups,
				function ( $group ) {
					return (int) $group['discount_percent'] > 0;
				}
			)
		);

		usort(
			$services,
			function ( $a, $b ) {
				return (int) $b['discount_percent'] - (int) $a['discount_percent'];
			}
		);

		$services = array_map(
			function ( $group ) use ( $service_profile_url ) {
				$price = isset( $group['public_price'] ) ? $group['public_price'] : array( 'state' => 'unset' );

				return array(
					'name'             => $group['name'],
					'discount_percent' => (int) $group['discount_percent'],
					'price_label'      => 'unset' !== $price['state'] ? $price['label'] : '',
					'url'              => $service_profile_url ? \DoctorAKPortal\Includes\Service_Pages::url( $group['id'], array(), $group['name'] ) : '',
				);
			},
			array_slice( $services, 0, self::HERO_OFFERS_LIMIT )
		);

		$video_percent = 0;

		foreach ( $doctor_cards as $card ) {
			$video_percent = max( $video_percent, self::active_video_discount( $card ) );
		}

		return array(
			'services'      => $services,
			'video_percent' => $video_percent,
			'max_percent'   => max( array_merge( array( $video_percent ), array_column( $services, 'discount_percent' ) ) ),
		);
	}

	/**
	 * The "Visit Us" clinics, spread across cities: one clinic from each city
	 * in turn (cities with the most clinics first, alphabetical within a
	 * city), so the first few already cover several cities rather than the
	 * first names in A–Z order. Clinics with no city come last.
	 *
	 * @param array $clinics Clinic_Locations::get_all() rows (name A–Z).
	 * @param int   $limit   How many to return.
	 * @return array
	 */
	private static function clinics_across_cities( array $clinics, $limit ) {
		$by_city = array();

		foreach ( $clinics as $clinic ) {
			$by_city[ (string) $clinic['city'] ][] = $clinic;
		}

		$no_city = isset( $by_city[''] ) ? $by_city[''] : array();
		unset( $by_city[''] );

		// Biggest cities first; ties by city name, so the order is stable.
		uksort(
			$by_city,
			function ( $a, $b ) use ( $by_city ) {
				return count( $by_city[ $b ] ) - count( $by_city[ $a ] ) ?: strcmp( $a, $b );
			}
		);

		$picked = array();

		while ( count( $picked ) < $limit && ! empty( $by_city ) ) {
			foreach ( array_keys( $by_city ) as $city ) {
				$picked[] = array_shift( $by_city[ $city ] );

				if ( empty( $by_city[ $city ] ) ) {
					unset( $by_city[ $city ] );
				}

				if ( count( $picked ) >= $limit ) {
					break;
				}
			}
		}

		return array_slice( array_merge( $picked, $no_city ), 0, $limit );
	}

	/**
	 * The specialities with the most doctors, each with its most experienced
	 * doctors — for the "Best doctors by speciality" section. There is no
	 * rating data to rank by, so "best" here means most years of experience.
	 *
	 * @param array  $doctor_cards  Full (uncapped) Doctors_Directory::doctor_cards_data() rows.
	 * @param string $directory_url URL of the [doctors_directory] page, or ''.
	 * @return array List of { label, url, count }.
	 */
	private static function best_doctors_by_speciality( array $doctor_cards, $directory_url ) {
		$groups = array();

		foreach ( $doctor_cards as $card ) {
			foreach ( $card['specialization_labels'] as $label ) {
				$groups[ $label ][] = $card;
			}
		}

		uasort(
			$groups,
			function ( $a, $b ) {
				return count( $b ) - count( $a );
			}
		);

		$best = array();

		foreach ( array_slice( $groups, 0, self::BEST_SPECIALITIES_LIMIT, true ) as $label => $cards ) {
			$best[] = array(
				'label' => $label,
				'url'   => $directory_url ? add_query_arg( 'specialization', mb_strtolower( $label ), $directory_url ) : '',
				'count' => count( $cards ),
			);
		}

		return $best;
	}

	/**
	 * The cities at least one registered doctor actually practises in, most
	 * represented first — mirrors specialties_in_use()'s "never send a
	 * visitor to an empty filtered directory" discipline, for the hero
	 * search modal's city quick-picks. Doctor cards only carry city slugs (see
	 * Doctors_Directory::doctor_cards_data()), so labels are cross-referenced
	 * from Clinic_Locations (the admin-managed clinic list) — a city with no
	 * clinic on file at all is skipped even if a doctor's own profile
	 * happens to list it, since there'd be nothing to show them there.
	 *
	 * @param array $doctor_cards Full (uncapped) Doctors_Directory::doctor_cards_data() rows.
	 * @return array List of { slug, label, count }.
	 */
	public static function cities_in_use( array $doctor_cards ) {
		$labels = array();

		foreach ( Clinic_Locations::get_all() as $clinic_location ) {
			if ( '' !== $clinic_location['city'] && ! isset( $labels[ $clinic_location['city'] ] ) ) {
				$labels[ $clinic_location['city'] ] = $clinic_location['city_label'];
			}
		}

		$counts = array();

		foreach ( $doctor_cards as $card ) {
			foreach ( $card['city_slugs'] as $slug ) {
				if ( ! isset( $labels[ $slug ] ) ) {
					continue;
				}

				$counts[ $slug ] = isset( $counts[ $slug ] ) ? $counts[ $slug ] + 1 : 1;
			}
		}

		arsort( $counts );

		$cities = array();

		foreach ( $counts as $slug => $count ) {
			$cities[] = array(
				'slug'  => $slug,
				'label' => $labels[ $slug ],
				'count' => $count,
			);
		}

		return $cities;
	}

	/**
	 * Resolves a bundled plugin asset's public URL, or '' if the file isn't
	 * actually there (a plugin update or a manual removal of the sample
	 * videos shouldn't produce a broken <video> tag).
	 *
	 * Public/static — PHP resolves `array( $this, 'bundled_asset_url' )`
	 * (used below via array_map()) as a valid callable for a static method
	 * too, so this didn't need to change at its call sites. Made public so
	 * the site header's Doctors mega-menu backdrop (see
	 * Site_Header::prepare_data()) can reuse the same hero photo without a
	 * second file_exists()/cache-busting implementation.
	 *
	 * @param string $relative_path Path relative to the plugin root, e.g. 'assets/videos/thumbnail.mp4'.
	 * @return string
	 */
	public static function bundled_asset_url( $relative_path ) {
		if ( ! file_exists( DOCTOR_AK_PORTAL_PATH . $relative_path ) ) {
			return '';
		}

		// Versioned on the file's own modification time, exactly like the
		// enqueued CSS/JS. These URLs are otherwise identical from one release
		// to the next, so replacing a bundled clip or photo in assets/ would
		// leave browsers and CDNs serving the previously cached copy.
		return add_query_arg(
			'ver',
			Assets::version( $relative_path ),
			DOCTOR_AK_PORTAL_URL . $relative_path
		);
	}

	/**
	 * Headline trust-strip numbers, computed from data the plugin already
	 * tracks (no new tables).
	 *
	 * @param array $doctor_cards Doctors_Directory::doctor_cards_data() rows, for years_experience.
	 * @return array { doctors_count, patients_count, appointments_count, max_years_experience, clinics_count }
	 */
	private function stats( array $doctor_cards ) {
		$years = array_filter(
			array_map(
				function ( $card ) {
					return '' !== $card['years_experience'] ? (int) $card['years_experience'] : 0;
				},
				$doctor_cards
			)
		);

		return array(
			'doctors_count'        => count( Appointments::active_doctor_ids() ),
			'patients_count'       => count( get_users( array( 'role' => Roles::PATIENT_ROLE, 'fields' => 'ID' ) ) ),
			'appointments_count'   => Appointments::total_count(),
			'max_years_experience' => ! empty( $years ) ? max( $years ) : 0,
			'clinics_count'        => Clinic_Locations::total_count(),
		);
	}

	/**
	 * Checks whether the current request is for the page containing
	 * [dak_home].
	 *
	 * @return bool
	 */
	private function is_home_page() {
		global $post;

		return ( $post instanceof \WP_Post ) && has_shortcode( $post->post_content, self::SHORTCODE_TAG );
	}
}

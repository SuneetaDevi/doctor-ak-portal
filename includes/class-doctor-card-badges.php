<?php
/**
 * Star rating and clinic-name chips shown on the public doctor cards.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Doctor_Card_Badges
 *
 * Markup shared by every public doctor card: the Doctors directory list
 * (directory/doctor-directory-card.php), the home page slider
 * (directory/home-doctor-card.php) and [featured_doctors]
 * (directory/doctor-card.php). Its styles live in doctor-ak-auth.css, which
 * loads on every front-end page (same as Pmdc::html()).
 *
 * Both helpers output only spans and list items, so they are safe inside
 * a card that is itself one big link.
 */
class Doctor_Card_Badges {

	/**
	 * Five stars filled to the average, the average itself ("4.5") and the
	 * number of published reviews — or "No reviews yet".
	 *
	 * @param array $rating  { average: float, count: int }, see Doctor_Reviews::averages_for_doctors().
	 * @param bool  $compact Show "(12)" instead of "(12 reviews)", for narrow cards.
	 * @return string
	 */
	public static function rating_html( $rating, $compact = false ) {
		$average = isset( $rating['average'] ) ? max( 0.0, min( 5.0, (float) $rating['average'] ) ) : 0.0;
		$count   = isset( $rating['count'] ) ? (int) $rating['count'] : 0;

		if ( $count < 1 ) {
			return '<span class="dak-rating is-empty">'
				. self::stars_html( 0 )
				. '<span class="dak-rating-count">' . esc_html__( 'No reviews yet', 'doctor-ak-portal' ) . '</span>'
				. '</span>';
		}

		$value = number_format_i18n( $average, 1 );

		$label = sprintf(
			/* translators: 1: average rating, e.g. "4.5"; 2: number of reviews. */
			_n( 'Rated %1$s out of 5 from %2$s review', 'Rated %1$s out of 5 from %2$s reviews', $count, 'doctor-ak-portal' ),
			$value,
			number_format_i18n( $count )
		);

		$count_text = $compact
			? '(' . number_format_i18n( $count ) . ')'
			: sprintf(
				/* translators: %s: number of reviews. */
				_n( '(%s review)', '(%s reviews)', $count, 'doctor-ak-portal' ),
				number_format_i18n( $count )
			);

		return '<span class="dak-rating" role="img" aria-label="' . esc_attr( $label ) . '">'
			. self::stars_html( $average / 5 * 100 )
			. '<span class="dak-rating-value" aria-hidden="true">' . esc_html( $value ) . '</span>'
			. '<span class="dak-rating-count" aria-hidden="true">' . esc_html( $count_text ) . '</span>'
			. '</span>';
	}

	/**
	 * Clinic names as chips: the first $max, then a "+N more" chip naming
	 * the rest in its tooltip and its screen-reader text.
	 *
	 * @param array $clinics Clinic names (strings), or { name, place } rows — place ("Area, City") is shown after the name.
	 * @param int   $max     Chips shown before "+N more".
	 * @return string '' when there are no clinics.
	 */
	public static function clinic_chips_html( array $clinics, $max = 3 ) {
		$items = array();

		foreach ( $clinics as $clinic ) {
			$name  = is_array( $clinic ) ? (string) ( isset( $clinic['name'] ) ? $clinic['name'] : '' ) : (string) $clinic;
			$place = is_array( $clinic ) && isset( $clinic['place'] ) ? (string) $clinic['place'] : '';

			if ( '' !== trim( $name ) ) {
				$items[] = array(
					'name'  => trim( $name ),
					'place' => trim( $place ),
				);
			}
		}

		if ( empty( $items ) ) {
			return '';
		}

		$shown = array_slice( $items, 0, max( 1, (int) $max ) );
		$rest  = array_slice( $items, count( $shown ) );
		$pin   = '<svg viewBox="0 0 20 20" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10 18s6-5.2 6-9.8A6 6 0 0 0 4 8.2C4 12.8 10 18 10 18z"/><circle cx="10" cy="8" r="2"/></svg>';
		$html  = '<ul class="dak-clinic-chips" aria-label="' . esc_attr__( 'Clinics', 'doctor-ak-portal' ) . '">';

		foreach ( $shown as $item ) {
			$full  = '' !== $item['place'] ? $item['name'] . ', ' . $item['place'] : $item['name'];
			$html .= '<li class="dak-clinic-chip" title="' . esc_attr( $full ) . '">' . $pin
				. '<span class="dak-clinic-chip-name">' . esc_html( $item['name'] ) . '</span>'
				. ( '' !== $item['place'] ? '<span class="dak-clinic-chip-place">' . esc_html( $item['place'] ) . '</span>' : '' )
				. '</li>';
		}

		if ( ! empty( $rest ) ) {
			$rest_names = implode( ', ', wp_list_pluck( $rest, 'name' ) );

			$html .= '<li class="dak-clinic-chip is-more" title="' . esc_attr( $rest_names ) . '">'
				. esc_html(
					sprintf(
						/* translators: %d: number of further clinics. */
						_n( '+%d more', '+%d more', count( $rest ), 'doctor-ak-portal' ),
						count( $rest )
					)
				)
				. '<span class="dak-visually-hidden">: ' . esc_html( $rest_names ) . '</span>'
				. '</li>';
		}

		return $html . '</ul>';
	}

	/**
	 * Five grey stars with a gold copy clipped to $percent on top. The stars
	 * sit edge to edge (spacing is inside each icon), so the clip width maps
	 * straight onto the average: 90% = 4.5 stars.
	 *
	 * @param float $percent 0–100.
	 * @return string
	 */
	private static function stars_html( $percent ) {
		$star  = '<svg viewBox="0 0 20 20" focusable="false"><path d="M10 1.9l2.5 5.1 5.6.8-4.05 3.95.96 5.58L10 14.7l-5.01 2.63.96-5.58L1.9 7.8l5.6-.8z"/></svg>';
		$stars = str_repeat( $star, 5 );

		return '<span class="dak-stars" aria-hidden="true">'
			. '<span class="dak-stars-base">' . $stars . '</span>'
			. '<span class="dak-stars-fill" style="width:' . esc_attr( round( max( 0, min( 100, (float) $percent ) ), 1 ) ) . '%">' . $stars . '</span>'
			. '</span>';
	}
}

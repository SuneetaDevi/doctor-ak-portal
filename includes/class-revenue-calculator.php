<?php
/**
 * Pure revenue-split calculation for a single appointment — no database
 * writes, no side effects. Revenue_Ledger calls this to decide what to
 * persist; anything that wants a live preview of a split (without posting
 * anything) can call it directly too.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Revenue_Calculator
 *
 * Two accounting streams, deliberately calculated differently (see the
 * plugin's revenue-ledger design notes):
 *
 * Video consultation (`Appointments::TYPE_VIDEO`, always `clinic_id = 0`):
 *   doctor_amount = gross * video_share_percent/100 (the doctor's own video
 *                   share, set on the Add/Edit Doctor form)
 *   clinic_amount = gross - doctor_amount
 *
 * Physical clinic visit (`Appointments::TYPE_CLINIC`):
 *   doctor_amount = gross * doctor_share_percent/100
 *   clinic_amount = gross - doctor_amount
 *
 * platform_fee is 0 unless a caller passes one (the recalculation tool
 * keeping a row's stored fee) — the old site-wide video platform fee
 * setting was removed, so each doctor's own video share is the only thing
 * that splits a video charge.
 *
 * Either way, `doctor_amount + clinic_amount + platform_fee = gross`, and
 * the doctor's balance impact (`net_amount`/`direction`) mirrors the
 * existing Appointments::net_dues_for_doctor() rule: the party that
 * actually collected the payment owes the other side its share. A video
 * consultation is never paid to the doctor in person, so the clinic always
 * holds it and owes the doctor their share; a clinic visit goes by its
 * `payment_mode`.
 */
class Revenue_Calculator {

	/**
	 * Direction of a ledger entry relative to the doctor's own balance.
	 *
	 * @var string
	 */
	const DIRECTION_CREDIT = 'credit';
	const DIRECTION_DEBIT  = 'debit';

	const TRANSACTION_VIDEO_CONSULTATION  = 'video_consultation';
	const TRANSACTION_CLINIC_CONSULTATION = 'clinic_consultation';

	/**
	 * Calculates the full revenue breakdown for a single appointment,
	 * without persisting anything.
	 *
	 * @param array $appointment Decoded appointment array (see Appointments::get()/find()) — must include id, doctor_id, clinic_id, service_id, type, charge, payment_mode, date.
	 * @param array $options {
	 *     Optional.
	 *
	 *     @type array|null $lines        Billed lines ({ service_id, amount }) to take the doctor's share from — e.g. an encounter's extra charges, each at its own service's share (see Revenue_Split::bill_item_lines()). Default null: the appointment's own booked service(s).
	 *     @type float|null $platform_fee A fixed platform fee — e.g. a row's stored fee when recalculating. Default null: no fee.
	 * }
	 * @return array {
	 *     @type string transaction_type  'video_consultation' or 'clinic_consultation'.
	 *     @type string direction        'credit' or 'debit'.
	 *     @type float  gross_amount
	 *     @type float  platform_fee
	 *     @type float  share_percent
	 *     @type float  doctor_amount
	 *     @type float  clinic_amount
	 *     @type float  net_amount      The signed amount actually posted to the doctor's balance.
	 *     @type int    clinic_id       Always 0 for video.
	 * }
	 */
	public static function calculate_for_appointment( array $appointment, array $options = array() ) {
		$doctor_id = (int) $appointment['doctor_id'];
		$is_video  = Appointments::TYPE_VIDEO === $appointment['type'];
		$clinic_id = $is_video ? 0 : (int) $appointment['clinic_id'];
		$gross     = round( (float) $appointment['charge'], 2 );

		$platform_fee = 0.0;

		if ( isset( $options['platform_fee'] ) && null !== $options['platform_fee'] ) {
			$platform_fee = max( 0.0, min( round( (float) $options['platform_fee'], 2 ), $gross ) );
		}

		$net_after_fee = round( $gross - $platform_fee, 2 );
		$share_percent = isset( $options['lines'] ) && is_array( $options['lines'] )
			? Revenue_Split::share_percent_for_lines( $doctor_id, $clinic_id, $options['lines'] )
			: Revenue_Split::share_percent_for_appointment( $appointment );
		$doctor_amount = round( $net_after_fee * $share_percent / 100, 2 );
		$clinic_amount = round( $net_after_fee - $doctor_amount, 2 );

		// A video consultation is paid to the clinic (online, or recorded by
		// the front desk) — never to the doctor in person — even when it was
		// booked "Pay later" and so still carries the manual payment mode.
		$collected_online = $is_video || Appointments::PAYMENT_MODE_ONLINE === $appointment['payment_mode'];

		return array(
			'transaction_type' => $is_video ? self::TRANSACTION_VIDEO_CONSULTATION : self::TRANSACTION_CLINIC_CONSULTATION,
			'direction'        => $collected_online ? self::DIRECTION_CREDIT : self::DIRECTION_DEBIT,
			'gross_amount'     => $gross,
			'platform_fee'     => $platform_fee,
			'share_percent'    => $share_percent,
			'doctor_amount'    => $doctor_amount,
			'clinic_amount'    => $clinic_amount,
			// Platform collected the payment (online) => it owes the doctor their share (credit).
			// Doctor/clinic collected it in person (manual/cash) => the doctor owes the clinic its share (debit).
			'net_amount'       => $collected_online ? $doctor_amount : ( 0 - $clinic_amount ),
			'clinic_id'        => $clinic_id,
		);
	}
}

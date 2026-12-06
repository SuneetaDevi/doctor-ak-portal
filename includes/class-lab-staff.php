<?php
/**
 * Partner labs' own logins: lab staff accounts and the lab each belongs to.
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Lab_Staff
 *
 * A lab staff account is a WordPress user with the Roles::LAB_ROLE role and
 * a `doctor_ak_lab_id` user meta naming its lab. Only administrators add,
 * disable or remove them (Dashboard → Labs). A disabled account can't log
 * in (the same `doctor_ak_account_disabled` flag as every other account —
 * see Authentication).
 */
class Lab_Staff {

	const LAB_META      = 'doctor_ak_lab_id';
	const DISABLED_META = 'doctor_ak_account_disabled';

	/**
	 * Whether a user is lab staff.
	 *
	 * @param \WP_User|int|null $user User or ID (default: current user).
	 * @return bool
	 */
	public static function is_lab_staff( $user = null ) {
		$user = null === $user ? wp_get_current_user() : ( $user instanceof \WP_User ? $user : get_userdata( (int) $user ) );

		return $user instanceof \WP_User && $user->ID > 0 && in_array( Roles::LAB_ROLE, (array) $user->roles, true );
	}

	/**
	 * The lab a staff account belongs to (active or not), or null.
	 *
	 * @param int $user_id User ID.
	 * @return array|null Labs::find().
	 */
	public static function lab_for_user( $user_id ) {
		if ( ! self::is_lab_staff( (int) $user_id ) ) {
			return null;
		}

		$lab_id = (int) get_user_meta( (int) $user_id, self::LAB_META, true );

		return $lab_id > 0 ? Labs::find( $lab_id ) : null;
	}

	/**
	 * A lab's staff accounts.
	 *
	 * @param int $lab_id Lab ID.
	 * @return array List of { id, name, email, phone, disabled, last_login }.
	 */
	public static function for_lab( $lab_id ) {
		$users = get_users(
			array(
				'role'       => Roles::LAB_ROLE,
				'meta_key'   => self::LAB_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- a handful of staff users.
				'meta_value' => (string) (int) $lab_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
				'orderby'    => 'display_name',
			)
		);

		return array_map( array( __CLASS__, 'describe' ), $users );
	}

	/**
	 * Staff counts per lab, lab_id => count.
	 *
	 * @return array
	 */
	public static function counts() {
		$out = array();

		foreach ( get_users( array( 'role' => Roles::LAB_ROLE, 'fields' => array( 'ID' ) ) ) as $user ) {
			$lab_id = (int) get_user_meta( (int) $user->ID, self::LAB_META, true );

			if ( $lab_id > 0 ) {
				$out[ $lab_id ] = isset( $out[ $lab_id ] ) ? $out[ $lab_id ] + 1 : 1;
			}
		}

		return $out;
	}

	/**
	 * Every lab staff user ID of a lab that can log in (not disabled).
	 *
	 * @param int $lab_id Lab ID.
	 * @return int[]
	 */
	public static function active_ids_for_lab( $lab_id ) {
		$ids = array();

		foreach ( self::for_lab( $lab_id ) as $staff ) {
			if ( ! $staff['disabled'] ) {
				$ids[] = $staff['id'];
			}
		}

		return $ids;
	}

	/**
	 * Adds a lab staff account and emails them a link to set their password.
	 *
	 * @param int   $lab_id Lab ID.
	 * @param array $posted Raw { first_name, last_name, email, phone }.
	 * @return int|\WP_Error New user ID.
	 */
	public static function create( $lab_id, array $posted ) {
		$lab = Labs::find( (int) $lab_id );

		if ( ! $lab ) {
			return new \WP_Error( 'doctor_ak_lab_not_found', __( 'That lab could not be found.', 'doctor-ak-portal' ) );
		}

		$first = isset( $posted['first_name'] ) ? sanitize_text_field( wp_unslash( $posted['first_name'] ) ) : '';
		$last  = isset( $posted['last_name'] ) ? sanitize_text_field( wp_unslash( $posted['last_name'] ) ) : '';
		$email = isset( $posted['email'] ) ? sanitize_email( wp_unslash( $posted['email'] ) ) : '';
		$phone = isset( $posted['phone'] ) ? sanitize_text_field( wp_unslash( $posted['phone'] ) ) : '';

		if ( '' === $first ) {
			return new \WP_Error( 'doctor_ak_lab_staff_name', __( 'Please enter the person’s first name.', 'doctor-ak-portal' ) );
		}

		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'doctor_ak_lab_staff_email', __( 'Please enter a valid email address — the login link is sent there.', 'doctor-ak-portal' ) );
		}

		if ( email_exists( $email ) ) {
			return new \WP_Error( 'doctor_ak_lab_staff_email_taken', __( 'An account with that email already exists. Use a different email for the lab login.', 'doctor-ak-portal' ) );
		}

		$login = sanitize_user( current( explode( '@', $email ) ), true );
		$login = '' !== $login ? $login : 'lab';
		$base  = $login;
		$n     = 2;

		while ( username_exists( $login ) ) {
			$login = $base . $n++;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'first_name'   => $first,
				'last_name'    => $last,
				'display_name' => trim( $first . ' ' . $last ),
				'role'         => Roles::LAB_ROLE,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		update_user_meta( $user_id, self::LAB_META, (int) $lab['id'] );

		if ( '' !== $phone ) {
			update_user_meta( $user_id, 'doctor_ak_phone_number', $phone );
		}

		// "Set your password" email — the admin never sees or sends a password.
		wp_new_user_notification( $user_id, null, 'user' );

		return (int) $user_id;
	}

	/**
	 * Disables or re-enables a lab staff login.
	 *
	 * @param int  $user_id  User ID.
	 * @param bool $disabled Disable (true) or enable.
	 * @return bool
	 */
	public static function set_disabled( $user_id, $disabled ) {
		if ( ! self::is_lab_staff( (int) $user_id ) ) {
			return false;
		}

		if ( $disabled ) {
			update_user_meta( (int) $user_id, self::DISABLED_META, 'yes' );

			// Log them out everywhere.
			\WP_Session_Tokens::get_instance( (int) $user_id )->destroy_all();
		} else {
			delete_user_meta( (int) $user_id, self::DISABLED_META );
		}

		return true;
	}

	/**
	 * Deletes a lab staff login (only lab staff — never another kind of user).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function remove( $user_id ) {
		if ( ! self::is_lab_staff( (int) $user_id ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		return (bool) wp_delete_user( (int) $user_id );
	}

	/**
	 * A staff user as the screens show it.
	 *
	 * @param \WP_User $user User.
	 * @return array
	 */
	private static function describe( \WP_User $user ) {
		$name = trim( $user->first_name . ' ' . $user->last_name );

		return array(
			'id'       => (int) $user->ID,
			'name'     => '' !== $name ? $name : $user->display_name,
			'email'    => $user->user_email,
			'phone'    => (string) get_user_meta( $user->ID, 'doctor_ak_phone_number', true ),
			'disabled' => 'yes' === get_user_meta( $user->ID, self::DISABLED_META, true ),
		);
	}
}

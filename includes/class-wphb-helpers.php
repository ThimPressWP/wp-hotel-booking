<?php
/**
 * WP Hotel Booking Helpers.
 *
 * @since         2.3.8
 * @package       WP_Hotel_Booking/Classes
 * @category      Classes
 * @author        tungnx
 */

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit;

/**
 * Class WPHB_Helpers
 */
class WPHB_Helpers {
	/**
	 * Sanitize string and array
	 *
	 * @param array|string $value
	 *
	 * @return array|float|int|string
	 * @since  1.9.10
	 * @version 1.0.1
	 */
	public static function sanitize_params_submitted( $value, string $type_content = 'text', bool $unslash = true ) {
		if ( $unslash ) {
			$value = wp_unslash( $value );
		}

		if ( is_string( $value ) ) {
			switch ( $type_content ) {
				case 'html':
					$value = wp_kses_post( $value );
					break;
				case 'textarea':
					$value = sanitize_textarea_field( $value );
					break;
				case 'key':
					$value = sanitize_key( $value );
					break;
				case 'int':
					$value = (int) $value;
					break;
				case 'float':
					$value = (float) $value;
					break;
				default:
					if ( is_callable( $type_content ) ) {
						$value = call_user_func( $type_content, $value );
					} else {
						$value = sanitize_text_field( $value );
					}
			}
		} elseif ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				unset( $value[ $k ] );
				$value[ sanitize_text_field( (string) $k ) ] = self::sanitize_params_submitted( $v, $type_content, false );
			}
		}

		return $value;
	}

	/**
	 * Get value by key from $_REQUEST
	 *
	 * @param string $key
	 * @param mixed $default
	 * @param string $sanitize_type
	 * @param string $method
	 *
	 * @since 2.1.3
	 * @version 1.0.0
	 * @return array|float|int|string
	 */
	public static function get_param( string $key, $default = '', string $sanitize_type = 'text', string $method = '' ) {
		switch ( strtolower( $method ) ) {
			case 'post':
				$values = $_POST ?? [];
				break;
			case 'get':
				$values = $_GET ?? [];
				break;
			default:
				$values = $_REQUEST ?? [];
		}

		if ( in_array( $key, array( 'check_in_date', 'check_out_date' ), true ) && isset( $values[ $key ] ) && '' !== $values[ $key ] ) {
			$validated = self::sanitize_date_param( $values[ $key ], '' );
			return '' !== $validated ? $validated : $default;
		}

		return self::sanitize_params_submitted( $values[ $key ] ?? $default, $sanitize_type );
	}

	/**
	 * Print string
	 *
	 * @param $string
	 *
	 * @return void
	 */
	public static function print( $string ) {
		printf( '%s', $string );
	}

	/**
	 * Format list array string when query IN mysql
	 *
	 * @param array $arr
	 * @param string $format
	 *
	 * @return string
	 */
	public static function db_format_array( array $arr, string $format = '%d' ): string {
		$arr_formatted = array_fill( 0, sizeof( $arr ), $format );

		return join( ',', $arr_formatted );
	}

	/**
	 * Check whether a room can be accessed through public booking or REST requests.
	 *
	 * @param int $room_id Room ID.
	 * @return bool
	 */
	public static function can_access_room( $room_id ): bool {
		$post = $room_id ? get_post( $room_id ) : null;

		if ( ! $post || WPHB_ROOM_CT !== $post->post_type ) {
			return false;
		}

		if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $room_id ) ) {
			return false;
		}

		if ( post_password_required( $post ) && ! current_user_can( 'edit_post', $room_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Validate and sanitize a date parameter against the plugin's Calendar Date Format.
	 *
	 * Prevents content injection by rejecting arbitrary text, URLs, or HTML.
	 *
	 * @param mixed  $value   Raw input value.
	 * @param string $default Fallback value if input is empty or invalid.
	 * @return string
	 */
	public static function sanitize_date_param( $value, string $default = '' ): string {
		if ( ! is_scalar( $value ) ) {
			return $default;
		}

		$date = sanitize_text_field( wp_unslash( (string) $value ) );
		if ( '' === $date || false !== strpos( $date, '[' ) || false !== strpos( $date, ']' ) ) {
			return $default;
		}

		$formats = function_exists( 'hb_get_supported_frontend_date_formats' )
			? array_keys( hb_get_supported_frontend_date_formats() )
			: array( 'Y/m/d' );

		if ( function_exists( 'hb_get_frontend_date_format' ) ) {
			$formats[] = hb_get_frontend_date_format();
			$formats   = array_unique( $formats );
		}

		foreach ( $formats as $format ) {
			$parsed = \DateTime::createFromFormat( '!' . $format, $date );
			if ( $parsed && $parsed->format( $format ) === $date ) {
				return $date;
			}
		}

		return $default;
	}
}

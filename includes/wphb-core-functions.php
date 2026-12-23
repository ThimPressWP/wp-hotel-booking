<?php
/**
 * WP Hotel Booking core functions.
 *
 * @version       2.3.8
 * @author        ThimPress
 * @package       WP_Hotel_Booking/Functions
 * @category      Functions
 * @author        Thimpress, leehld
 */

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit;

/**
 * set table name.
 */
if ( ! function_exists( 'hotel_booking_set_table_name' ) ) {

	function hotel_booking_set_table_name() {
		global $wpdb;
		$order_item          = 'hotel_booking_order_items';
		$order_itemmeta      = 'hotel_booking_order_itemmeta';
		$hotel_booking_plans = 'hotel_booking_plans';

		$wpdb->hotel_booking_order_items    = $wpdb->prefix . $order_item;
		$wpdb->hotel_booking_order_itemmeta = $wpdb->prefix . $order_itemmeta;
		$wpdb->hotel_booking_plans          = $wpdb->prefix . $hotel_booking_plans;

		$wpdb->tables[] = 'hotel_booking_order_items';
		$wpdb->tables[] = 'hotel_booking_order_itemmeta';
		$wpdb->tables[] = 'hotel_booking_plans';
	}

	add_action( 'init', 'hotel_booking_set_table_name', 0 );
	add_action( 'switch_blog', 'hotel_booking_set_table_name', 0 );
}

if ( ! function_exists( 'hotel_booking_get_room_available' ) ) {
	/**
	 * @param $room_id
	 * @param $args
	 *
	 * @return int|WP_Error
	 */
	function hotel_booking_get_room_available( $room_id = null, $args = array() ) {
		$qty = 0;

		try {
			// for search room in single with wpml
			$room_id = apply_filters( 'hotel_booking_get_available_room', $room_id );
			if ( ! $room_id ) {
				throw new Exception( __( 'Request is invalid!', 'wp-hotel-booking' ) );
			}

			$room = new WPHB_Room( $room_id );

			$args = wp_parse_args(
				$args,
				array(
					'check_in_date'  => '',
					'check_out_date' => '',
					'excerpt'        => array(
						0,
					),
				)
			);

			if ( empty( $args['check_in_date'] ) || empty( $args['check_out_date'] ) ) {
				throw new Exception( __( 'Check in date and check out date is required.', 'wp-hotel-booking' ) );
			}

			$check_in_date_timestamp = $args['check_in_date'];
			if ( ! is_numeric( $args['check_in_date'] ) ) {
				$check_in_date_timestamp = strtotime( $args['check_in_date'] );
			}

			$check_out_date_timestamp = $args['check_out_date'];
			if ( ! is_numeric( $args['check_out_date'] ) ) {
				$check_out_date_timestamp = strtotime( $args['check_out_date'] );
			}

			$room_available_date = $room->get_dates_available();

			$checkin   = gmdate( WPHB_Datetime::$format, $check_in_date_timestamp );
			$checkout  = gmdate( WPHB_Datetime::$format, $check_out_date_timestamp );
			$date_next = $checkin;

			$qty = $room->get_num_of_rooms();
			// Check the dates room booked is available
			foreach ( $room_available_date as $date => $qty_available ) {
				if ( $date >= $check_in_date_timestamp && $date < $check_out_date_timestamp ) {
					if ( $qty_available <= 0 ) {
						throw new Exception( __( 'This room is not available.', 'wp-hotel-booking' ) );
					}

					$qty = min( $qty, $qty_available );
				}
			}

			$all_blocked_timestamps = function_exists( 'hb_get_room_blocked_dates' ) ? hb_get_room_blocked_dates( $room_id ) : array();
			if ( empty( $all_blocked_timestamps ) ) {
				$blocked_id = get_post_meta( $room_id, 'hb_blocked_id', true );
				if ( ! empty( $blocked_id ) ) {
					$all_blocked_timestamps = get_post_meta( $blocked_id, 'hb_blocked_time', false );
				}
			}

			if ( ! empty( $all_blocked_timestamps ) ) {
				$dates_str_blocked = [];
				foreach ( $all_blocked_timestamps as $date_timestamp_blocked ) {
					$dates_str_blocked[] = gmdate( WPHB_Datetime::$format, (int) $date_timestamp_blocked );
				}

				$date_timestamp_check = $check_in_date_timestamp;
				while ( $date_timestamp_check < $check_out_date_timestamp ) {
					$date_check = gmdate( WPHB_Datetime::$format, $date_timestamp_check );
					if ( in_array( $date_check, $dates_str_blocked, true ) ) {
						throw new Exception( __( 'This room is not available!', 'wp-hotel-booking' ) );
					}

					$date_timestamp_check += DAY_IN_SECONDS;
				}
			}

			$qty = apply_filters( 'wphb/room/check_dates_available', $qty, $room, $args );
			if ( $qty === 0 ) {
				throw new Exception( __( 'This room is not available.', 'wp-hotel-booking' ) );
			}
		} catch ( Throwable $e ) {
			$qty = new WP_Error( 'error', $e->getMessage() );
		}

		return $qty;
	}
}

if ( ! function_exists( 'wphb_get_nights_book' ) ) {
	/**
	 * Get an array of formatted date strings for each night between check-in and check-out.
	 *
	 * Note: Currently not used internally within the core plugin, but preserved for
	 * backward compatibility in case external themes or third-party add-ons rely on it.
	 *
	 * Accepts either integer timestamps or parseable date strings.
	 *
	 * @param int|string $date_check_in_timestamp  Check-in timestamp or date string.
	 * @param int|string $date_check_out_timestamp Check-out timestamp or date string.
	 *
	 * @return string[] Array of date strings formatted as WPHB_Datetime::$format.
	 * @since 2.1.3
	 * @version 1.0.1
	 */
	function wphb_get_nights_book( $date_check_in_timestamp = 0, $date_check_out_timestamp = 0 ) {
		$nights_book  = array();
		$check_in_ts  = is_numeric( $date_check_in_timestamp ) ? (int) $date_check_in_timestamp : strtotime( $date_check_in_timestamp );
		$check_out_ts = is_numeric( $date_check_out_timestamp ) ? (int) $date_check_out_timestamp : strtotime( $date_check_out_timestamp );

		while ( $check_in_ts < $check_out_ts ) {
			$nights_book[] = gmdate( WPHB_Datetime::$format, $check_in_ts );
			$check_in_ts  += DAY_IN_SECONDS;
		}

		return $nights_book;
	}
}

// product class process
if ( ! function_exists( 'hotel_booking_get_product_class' ) ) {
	function hotel_booking_get_product_class( $product_id = null, $params = array() ) {

		$post_type = get_post_type( $product_id );

		$product = 'WPHB_Product_' . implode( '_', array_map( 'ucfirst', explode( '_', $post_type ) ) );
		if ( ! class_exists( $product ) ) {
			$product = 'WPHB_Room';
		}

		$product = apply_filters( 'hotel_booking_cart_product_class_name', $product, $product_id );
		$product = new $product( $product_id, $params );

		return apply_filters( 'hotel_booking_get_product_class', $product, $product_id, $params );
	}
}

if ( ! function_exists( 'hb_create_page' ) ) {
	function hb_create_page( $slug, $option = '', $page_title = '', $page_content = '', $post_parent = 0 ) {
		global $wpdb;

		$option_value = get_option( $option );

		if ( $option_value > 0 ) {
			$page_object = get_post( $option_value );

			if ( $page_object && 'page' === $page_object->post_type && ! in_array(
					$page_object->post_status,
					array(
						'pending',
						'trash',
						'future',
						'auto-draft',
					)
				) ) {
				// Valid page is already in place
				return $page_object->ID;
			}
		}

		if ( strlen( $page_content ) > 0 ) {
			// Search for an existing page with the specified page content (typically a shortcode)
			$valid_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type='page' AND post_status NOT IN ( 'pending', 'trash', 'future', 'auto-draft' ) AND post_content LIKE %s LIMIT 1;", "%{$page_content}%" ) );
		} else {
			// Search for an existing page with the specified page slug
			$valid_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type='page' AND post_status NOT IN ( 'pending', 'trash', 'future', 'auto-draft' )  AND post_name = %s LIMIT 1;", $slug ) );
		}

		$valid_page_found = apply_filters( 'hotel_booking_create_page_id', $valid_page_found, $slug, $page_content );

		if ( $valid_page_found ) {
			if ( $option ) {
				update_option( $option, $valid_page_found );
			}

			return $valid_page_found;
		}

		// Search for a matching valid trashed page
		if ( strlen( $page_content ) > 0 ) {
			// Search for an existing page with the specified page content (typically a shortcode)
			$trashed_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type='page' AND post_status = 'trash' AND post_content LIKE %s LIMIT 1;", "%{$page_content}%" ) );
		} else {
			// Search for an existing page with the specified page slug
			$trashed_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type='page' AND post_status = 'trash' AND post_name = %s LIMIT 1;", $slug ) );
		}

		if ( $trashed_page_found ) {
			$page_id   = $trashed_page_found;
			$page_data = array(
				'ID'          => $page_id,
				'post_status' => 'publish',
			);
			wp_update_post( $page_data );
		} else {
			$page_data = array(
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'post_author'    => 1,
				'post_name'      => $slug,
				'post_title'     => $page_title,
				'post_content'   => $page_content,
				'post_parent'    => $post_parent,
				'comment_status' => 'closed',
			);
			$page_id   = wp_insert_post( $page_data );
		}

		if ( $option ) {
			update_option( $option, $page_id );
		}

		return $page_id;
	}
}

if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

if ( is_multisite() ) {
	$tp_active = is_plugin_active( 'tp-hotel-booking/tp-hotel-booking.php' ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( 'tp-hotel-booking/tp-hotel-booking.php' ) );
	if ( $tp_active && ! get_site_option( 'wphb_notice_remove_hotel_booking' ) ) {
		add_action( 'network_admin_notices', 'hb_notice_remove_hotel_booking' );
		add_action( 'admin_notices', 'hb_notice_remove_hotel_booking' );
	}
} else {
	if ( is_plugin_active( 'tp-hotel-booking/tp-hotel-booking.php' ) && ! get_option( 'wphb_notice_remove_hotel_booking' ) ) {
		add_action( 'admin_notices', 'hb_notice_remove_hotel_booking' );
	}
}

/**
 * Show notice required remove tp hotel booking plugin and add-ons
 */

if ( ! function_exists( 'hb_notice_remove_hotel_booking' ) ) {
	function hb_notice_remove_hotel_booking() {
		?>
        <div class="notice notice-error hb-dismiss-notice is-dismissible">
            <p>
				<?php 
					$message = sprintf(
						/* translators: %s: plugin version number */
						__( '<strong>WP Hotel Booking</strong> plugin version %s is an upgrade of <strong>TP Hotel Booking</strong> plugin. Please deactivate and delete <strong>TP Hotel Booking/TP Hotel Booking add-ons</strong> and replace by <strong>WP Hotel Booking/WP Hotel Booking add-ons</strong>.', 'wp-hotel-booking' ),
						esc_html( WPHB_VERSION )
					);
					echo wp_kses( $message, array( 'strong' => array() ) );
				?>
            </p>

        </div>
		<?php
	}
}

if ( ! function_exists( 'hb_extra_types' ) ) {
	/**
	 * @return array|mixed
	 */
	function hb_extra_types() {
		$types = apply_filters(
			'hb_extra_type',
			array(
				'trip'   => __( 'Trip', 'wp-hotel-booking' ),
				'number' => __( 'Number', 'wp-hotel-booking' ),
			)
		);

		return is_array( $types ) ? $types : array();
	}
}

add_action( 'widgets_init', 'hotel_booking_widget_init' );

if ( ! function_exists( 'hotel_booking_widget_init' ) ) {
	/**
	 * Register widgets.
	 */
	function hotel_booking_widget_init() {
		register_widget( 'HB_Widget_Search' );
		register_widget( 'HB_Widget_Room_Carousel' );
		register_widget( 'HB_Widget_Best_Reviews' );
		register_widget( 'HB_Widget_Lastest_Reviews' );
		register_widget( 'HB_Widget_Mini_Cart' );
	}
}

if ( ! function_exists( 'hb_validate_room_guest_capacity' ) ) {
	/**
	 * Validate adult and child quantities against a room's configured capacity.
	 *
	 * @param int $room_id   Room post ID.
	 * @param int $adult_qty Number of adults.
	 * @param int $child_qty Number of children.
	 *
	 * @return true|WP_Error True if valid, WP_Error otherwise.
	 */
	function hb_validate_room_guest_capacity( $room_id, $adult_qty, $child_qty = 0 ) {
		$room_id   = absint( $room_id );
		$adult_qty = (int) $adult_qty;
		$child_qty = (int) $child_qty;

		if ( $adult_qty < 1 ) {
			return new WP_Error( 'invalid_adult_qty', __( 'Adult quantity is required.', 'wp-hotel-booking' ) );
		}

		if ( $child_qty < 0 ) {
			return new WP_Error( 'invalid_child_qty', __( 'Child quantity is invalid.', 'wp-hotel-booking' ) );
		}

		$room_max_adult = (int) get_post_meta( $room_id, '_hb_room_capacity_adult', true );
		$room_max_adult = $room_max_adult > 0 ? $room_max_adult : 1;
		$room_max_child = (int) get_post_meta( $room_id, '_hb_max_child_per_room', true );

		if ( $adult_qty > $room_max_adult ) {
			return new WP_Error(
				'max_adult_exceeded',
				sprintf( __( 'The maximum number of adults allowed per room is %s', 'wp-hotel-booking' ), $room_max_adult )
			);
		}

		if ( $room_max_child >= 0 && $child_qty > $room_max_child ) {
			return new WP_Error(
				'max_child_exceeded',
				sprintf( __( 'The maximum number of children allowed per room is %s', 'wp-hotel-booking' ), $room_max_child )
			);
		}

		return true;
	}
}

if ( ! function_exists( 'hb_get_cart_room_qty_by_night' ) ) {
	/**
	 * Sum room quantities currently held in the cart per night ('Y-m-d').
	 *
	 * Extra sub-items (items with parent_id) are ignored.
	 *
	 * @param int        $room_id              Room post ID.
	 * @param array|null $cart_contents        Cart contents array (defaults to current session cart).
	 * @param string     $exclude_cart_item_id Optional cart item ID to exclude (e.g. when overwriting the same line).
	 *
	 * @return array<string, int> Map of 'Y-m-d' => total room quantity in cart for that night.
	 */
	function hb_get_cart_room_qty_by_night( $room_id, $cart_contents = null, $exclude_cart_item_id = '' ) {
		$room_id  = absint( apply_filters( 'hotel_booking_get_available_room', $room_id ) );
		$occupied = array();

		if ( ! $room_id ) {
			return $occupied;
		}

		if ( null === $cart_contents ) {
			$cart          = class_exists( 'WP_Hotel_Booking' ) ? WP_Hotel_Booking::instance()->cart : null;
			$cart_contents = ( $cart && isset( $cart->cart_contents ) ) ? $cart->cart_contents : array();
		}

		if ( empty( $cart_contents ) || ! is_array( $cart_contents ) ) {
			return $occupied;
		}

		foreach ( $cart_contents as $cart_item_id => $cart_item ) {
			if ( '' !== (string) $exclude_cart_item_id && (string) $cart_item_id === (string) $exclude_cart_item_id ) {
				continue;
			}
			if ( ! empty( $cart_item->parent_id ) ) {
				continue;
			}
			$item_room_id = absint( apply_filters( 'hotel_booking_get_available_room', $cart_item->product_id ?? 0 ) );
			if ( $item_room_id !== $room_id ) {
				continue;
			}

			$item_qty = absint( $cart_item->quantity ?? 0 );
			if ( $item_qty < 1 ) {
				continue;
			}

			$item_in  = $cart_item->check_in_date ?? '';
			$item_out = $cart_item->check_out_date ?? '';
			if ( empty( $item_in ) || empty( $item_out ) ) {
				continue;
			}

			$in_ts  = is_numeric( $item_in ) ? (int) $item_in : strtotime( $item_in );
			$out_ts = is_numeric( $item_out ) ? (int) $item_out : strtotime( $item_out );
			if ( ! $in_ts || ! $out_ts || $out_ts <= $in_ts ) {
				continue;
			}

			$ts = $in_ts;
			while ( $ts < $out_ts ) {
				$night_key              = gmdate( 'Y-m-d', $ts );
				$occupied[ $night_key ] = ( $occupied[ $night_key ] ?? 0 ) + $item_qty;
				$ts                    += DAY_IN_SECONDS;
			}
		}

		return $occupied;
	}
}

if ( ! function_exists( 'hb_get_remaining_room_available' ) ) {
	/**
	 * Calculate remaining room availability for a date range after subtracting
	 * overlapping quantities already held in the current cart.
	 *
	 * @param int        $room_id              Room post ID.
	 * @param string|int $check_in_date        Check-in date or timestamp.
	 * @param string|int $check_out_date       Check-out date or timestamp.
	 * @param array      $args                 Optional args passed to hotel_booking_get_room_available().
	 * @param array|null $cart_contents        Optional cart contents array.
	 * @param string     $exclude_cart_item_id Optional cart item ID to exclude from cart occupation.
	 *
	 * @return int|WP_Error Remaining available rooms (>= 0) or WP_Error.
	 */
	function hb_get_remaining_room_available( $room_id, $check_in_date, $check_out_date, $args = array(), $cart_contents = null, $exclude_cart_item_id = '' ) {
		$args['check_in_date']  = $check_in_date;
		$args['check_out_date'] = $check_out_date;

		$base_available = hotel_booking_get_room_available( $room_id, $args );
		if ( is_wp_error( $base_available ) ) {
			return $base_available;
		}

		$filtered_room_id = absint( apply_filters( 'hotel_booking_get_available_room', $room_id ) );
		$cart_occupied    = hb_get_cart_room_qty_by_night( $filtered_room_id, $cart_contents, $exclude_cart_item_id );
		if ( empty( $cart_occupied ) ) {
			return (int) $base_available;
		}

		$in_ts  = is_numeric( $check_in_date ) ? (int) $check_in_date : strtotime( $check_in_date );
		$out_ts = is_numeric( $check_out_date ) ? (int) $check_out_date : strtotime( $check_out_date );
		if ( ! $in_ts || ! $out_ts || $out_ts <= $in_ts ) {
			return (int) $base_available;
		}

		$room                = new WPHB_Room( $filtered_room_id );
		$total_rooms         = (int) $room->get_num_of_rooms();
		$room_available_date = $room->get_dates_available();

		$available_by_key = array();
		if ( is_array( $room_available_date ) ) {
			foreach ( $room_available_date as $date_ts => $qty_avail ) {
				$available_by_key[ gmdate( 'Y-m-d', (int) $date_ts ) ] = (int) $qty_avail;
			}
		}

		$raw_min   = $total_rooms;
		$remaining = $total_rooms;
		$ts        = $in_ts;
		while ( $ts < $out_ts ) {
			$night_key   = gmdate( 'Y-m-d', $ts );
			$night_avail = array_key_exists( $night_key, $available_by_key ) ? $available_by_key[ $night_key ] : $total_rooms;
			$raw_min     = min( $raw_min, $night_avail );
			$remaining   = min( $remaining, $night_avail - ( $cart_occupied[ $night_key ] ?? 0 ) );
			$ts         += DAY_IN_SECONDS;
		}

		$remaining = max( 0, $remaining );
		if ( (int) $base_available < $raw_min ) {
			$remaining = min( $remaining, (int) $base_available );
		}

		return $remaining;
	}
}

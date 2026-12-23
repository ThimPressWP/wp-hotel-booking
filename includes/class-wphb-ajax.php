<?php
/**
 * WP Hotel Booking ajax.
 *
 * @version       2.3.8
 * @author        ThimPress
 * @package       WP_Hotel_Booking/Classes
 * @category      Classes
 * @author        Thimpress, leehld
 */

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit;

/**
 * Class WPHB_Ajax
 */
class WPHB_Ajax {

	/**
	 * @var bool
	 */
	protected static $_loaded = false;

	/**
	 * Constructor
	 */
	function __construct() {
		if ( self::$_loaded ) {
			return;
		}

		$ajax_actions = array(
			//'fetch_customer_info'      => true,
			'place_order'              => true,
			'load_room_type_galley'    => false,
			'parse_search_params'      => true,
			'parse_booking_params'     => true,
			'apply_coupon'             => true,
			'remove_coupon'            => true,
			'ajax_add_to_cart'         => true,
			'add_extra_to_cart'        => true,
			'ajax_remove_item_cart'    => true,
			'load_order_user'          => false,
			'load_room_ajax'           => false,
			'check_room_available'     => false,
			'load_order_item'          => false,
			'load_coupon_ajax'         => false,
			'admin_add_order_item'     => false,
			'admin_remove_order_item'  => false,
			'admin_remove_order_items' => false,
			'add_coupon_to_order'      => false,
			'remove_coupon_on_order'   => false,
			'load_other_full_calendar' => false,
			'dismiss_notice'           => false,
			'create_pages'             => false,
		);

		foreach ( $ajax_actions as $action => $priv ) {
			add_action( "wp_ajax_hotel_booking_{$action}", array( __CLASS__, $action ) );
			if ( $priv ) {
				add_action( "wp_ajax_nopriv_hotel_booking_{$action}", array( __CLASS__, $action ) );
			}
		}
		self::$_loaded = true;
	}

	/**
	 * Check whether the current user can access booking administration AJAX data.
	 *
	 * @return bool
	 */
	private static function current_user_can_manage_booking_ajax() {
		return current_user_can( 'edit_hb_bookings' )
			|| current_user_can( 'manage_hb_booking' )
			|| current_user_can( 'administrator' )
			|| current_user_can( 'wphb_hotel_manager' )
			|| current_user_can( 'wphb_booking_editor' );
	}

	/**
	 * Stop sensitive booking AJAX handlers for unauthorized users.
	 *
	 * @return void
	 */
	private static function require_booking_ajax_capability() {
		if ( self::current_user_can_manage_booking_ajax() ) {
			return;
		}

		wp_send_json(
			array(
				'status'  => false,
				'message' => __( 'Request not valid', 'wp-hotel-booking' ),
			),
			403
		);
	}

	/**
	 * It creates a page
	 */
	static function create_pages() {
		$response = array(
			'code'    => 0,
			'message' => '',
		);

		if ( ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_pages' ) ) || empty( $_POST['page_name'] ) ) {
			$response['message'] = __( 'Request invalid', 'wp-hotel-booking' );
			wp_send_json( $response, 403 );
		}

		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'hb_booking_nonce_action' ) ) {
			$response['message'] = __( 'Nonce is invalid', 'wp-hotel-booking' );
			wp_send_json( $response );
		}

		$page_name = WPHB_Helpers::sanitize_params_submitted( $_POST['page_name'] );
		$page_type = WPHB_Helpers::sanitize_params_submitted( $_POST['page_type'] ?? '' );

		// Restrict the option name to known WPHB page settings to prevent arbitrary option overwrite.
		$allowed_page_types = array(
			'tp_hotel_booking_rooms_page_id',
			'tp_hotel_booking_search_page_id',
			'tp_hotel_booking_checkout_page_id',
			'tp_hotel_booking_cart_page_id',
			'tp_hotel_booking_go_page_after_booking',
			'tp_hotel_booking_account_page_id',
			'tp_hotel_booking_terms_page_id',
			'tp_hotel_booking_thankyou_page_id',
		);
		if ( ! in_array( $page_type, $allowed_page_types, true ) ) {
			$response['message'] = __( 'Page type is invalid', 'wp-hotel-booking' );
			wp_send_json( $response );
		}

		if ( $page_name ) {
			$args = array(
				'post_type'   => 'page',
				'post_title'  => $page_name,
				'post_status' => 'publish',
			);

			$page_id = wp_insert_post( $args );

			if ( $page_id ) {
				// set page to settings
				//hb_settings()->set( $page_type . '_page_id', $page_id );
				update_option( $page_type, $page_id );

				$response['code']    = 1;
				$response['message'] = 'create page success';
				$response['page']    = get_post( $page_id );
				$response['html']    = '<a href="' . get_edit_post_link( $page_id ) . '" target="_blank">' . __( 'Edit Page', 'wp-hotel-booking' ) . '</a>&nbsp;';
				$response['html']   .= '<a href="' . get_permalink( $page_id ) . '" target="_blank">' . __( 'View Page', 'wp-hotel-booking' ) . '</a>';
			} else {
				$response['error'] = __( 'Error! Page creation failed. Please try again.', 'wp-hotel-booking' );
			}
		} else {
			$response['error'] = __( 'Empty page name!', 'wp-hotel-booking' );
		}

		wp_send_json( $response );
	}

	/**
	 * Add extra to cart action.
	 */
	public static function add_extra_to_cart() {

		if ( ! check_ajax_referer( 'hb_select_extra_nonce_action', 'nonce' ) ) {
			return;
		}

		$cart_id = sanitize_text_field( wp_unslash( $_POST['cart_id'] ) );
		if ( ! $cart_id ) {
			hb_send_json(
				array(
					'status'  => 'warning',
					'message' => __( 'Cart ID is invalid.', 'wp-hotel-booking' ),
				)
			);
		}

		$cart       = WPHB_Cart::instance();
		$extra_cart = HB_Extra_Cart::instance();
		$cart_item  = $cart->get_cart_item( $cart_id );

		if ( isset( $_POST['hb_optional_quantity_selected'] ) ) {
			$selected  = WPHB_Helpers::sanitize_params_submitted( $_POST['hb_optional_quantity_selected'] );
			$extra_qty = WPHB_Helpers::sanitize_params_submitted( $_POST['hb_optional_quantity'] );

			foreach ( $selected as $extra_id => $select ) {
				if ( $select == 'on' && $cart_item ) {
					$extra_cart->ajax_added_cart(
						$cart_id,
						array(
							'hb_optional_quantity' => array( $extra_id => $extra_qty[ $extra_id ] ),
							'hb_optional_quantity_selected' => array( $extra_id => 'on' ),
						),
					);
				}
			}
		}
		$cart_url = hb_get_cart_url();

		$pageRedirect = WPHB_Settings::instance()->getPageRedirect();

		if ( $pageRedirect == '' ) {
			$pageRedirect = $cart_url;
		}

		hb_send_json(
			array(
				'status'   => 'success',
				'redirect' => $pageRedirect,
			)
		);
	}


	/**
	 * Dismiss remove TP Hotel Booking plugin notice
	 */
	static function dismiss_notice() {
		if ( empty( hb_get_request( 'nonce', false ) )
			|| ! wp_verify_nonce( hb_get_request( 'nonce' ), 'hb_booking_nonce_action' ) ) {
			wp_die();
		}

		self::require_booking_ajax_capability();

		if ( is_multisite() ) {
			update_site_option( 'wphb_notice_remove_hotel_booking', 1 );
		} else {
			update_option( 'wphb_notice_remove_hotel_booking', 1 );
		}
		wp_send_json(
			array(
				'status' => 'done',
			)
		);
	}

	/**
	 * Fetch customer information with user email
	 * @deprecated 2.2.8
	 */
	static function fetch_customer_info() {
		_deprecated_function( __METHOD__, '2.2.8' );
		die();
		check_ajax_referer( 'wphb_get_customer_info' );
		$email = hb_get_request( 'email' );
		$args  = array(
			'post_type'   => 'hb_booking',
			'meta_key'    => '_hb_customer_email',
			'meta_value'  => $email,
			'post_status' => 'any',
		);
		// set_transient( 'hotel_booking_customer_email_' . WPHB_BLOG_ID, $email, DAY_IN_SECONDS );
		WP_Hotel_Booking::instance()->cart->set_customer( 'customer_email', $email );
		if ( $posts = get_posts( $args ) ) {
			$customer       = $posts[0];
			$customer->data = array();
			$data           = get_post_meta( $customer->ID );
			foreach ( $data as $k => $v ) {
				$customer->data[ $k ] = $v[0];
			}
		} else {
			$customer = null;
		}
		hb_send_json( $customer );
		die();
	}

	/**
	 * Process the order with customer information posted via form
	 *
	 * @throws Exception
	 */
	static function place_order() {
		hb_customer_place_order();
	}

	/**
	 * Get all images for a room type
	 */
	static function load_room_type_galley() {
		if ( ! check_ajax_referer( 'hb_booking_nonce_action', 'nonce', false ) && ! check_ajax_referer( 'hb_booking_nonce_action', '_nonce', false ) ) {
			wp_send_json( array( 'status' => false, 'message' => __( 'Nonce is invalid', 'wp-hotel-booking' ) ), 403 );
		}

		self::require_booking_ajax_capability();

		$term_id        = absint( hb_get_request( 'term_id' ) );
		$attachment_ids = get_option( 'hb_taxonomy_thumbnail_' . $term_id );
		$attachments    = array();
		if ( $attachment_ids ) {
			foreach ( $attachment_ids as $id ) {
				$attachment    = wp_get_attachment_image_src( $id, 'thumbnail' );
				$attachments[] = array(
					'id'  => $id,
					'src' => $attachment[0],
				);
			}
		}
		hb_send_json( $attachments );
	}

	/**
	 * Catch variables via post method and build a request param
	 */
	static function parse_search_params() {
		check_ajax_referer( 'hb_search_nonce_action', '_nonce' );
		$params = array(
			'hotel-booking'     => hb_get_request( 'hotel-booking' ),
			'check_in_date'     => hb_get_request( 'check_in_date' ),
			'check_out_date'    => hb_get_request( 'check_out_date' ),
			'hb_check_in_date'  => hb_get_request( 'hb_check_in_date' ),
			'hb_check_out_date' => hb_get_request( 'hb_check_out_date' ),
			'adults'            => hb_get_request( 'adults_capacity' ),
			'max_child'         => hb_get_request( 'max_child' ),
		);

		$return = apply_filters(
			'hotel_booking_parse_search_param',
			array(
				'success' => 1,
				'sig'     => base64_encode( wp_json_encode( $params ) ),
				'params'  => $params,
			)
		);
		hb_send_json( $return );
	}

	static function apply_coupon() {
		WPHB_Sessions::start_session();
		$code = hb_get_request( 'code' );
		if ( empty( hb_get_request( 'nonce', false ) )
			|| ! wp_verify_nonce( hb_get_request( 'nonce' ), 'hb_booking_nonce_action' ) ) {
			wp_die( __( 'Require Nonce!', 'wp-hotel-booking' ) );
		}
		ob_start();
		$today  = strtotime( date( 'm/d/Y' ) );
		$coupon = hb_get_coupons_active( $today, $code );

		$output   = ob_get_clean();
		$response = array();
		if ( $coupon ) {
			$coupon   = HB_Coupon::instance( $coupon );
			$response = $coupon->validate();
			if ( $response['is_valid'] ) {
				$response['result'] = 'success';
				$response['type']   = get_post_meta( $coupon->ID, '_hb_coupon_discount_type', true );
				$response['value']  = get_post_meta( $coupon->ID, '_hb_coupon_discount_value', true );
				// set session
				WP_Hotel_Booking::instance()->cart->set_customer( 'coupon', $coupon->post->ID );
				hb_add_message( __( 'Coupon code applied', 'wp-hotel-booking' ) );
			}
		} else {
			$response['message'] = __( 'Coupon does not exist!', 'wp-hotel-booking' );
		}
		hb_send_json(
			$response
		);
	}

	static function remove_coupon() {
		// Security: Add nonce verification to prevent CSRF
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'hb_booking_nonce_action' ) ) {
			hb_send_json(
				array(
					'result'  => 'error',
					'message' => __( 'Security check failed', 'wp-hotel-booking' ),
				)
			);
		}

		WPHB_Sessions::start_session();
		// delete_transient( 'hb_user_coupon_' . session_id() );
		WP_Hotel_Booking::instance()->cart->set_customer( 'coupon', null );
		hb_add_message( __( 'Coupon code removed', 'wp-hotel-booking' ) );
		hb_send_json(
			array(
				'result' => 'success',
			)
		);
	}

	static function parse_booking_params() {

		check_ajax_referer( 'hb_booking_nonce_action', 'nonce' );

		$check_in     = hb_get_request( 'check_in_date' );
		$check_out    = hb_get_request( 'check_out_date' );
		$num_of_rooms = hb_get_request( 'hb-num-of-rooms' );

		$params = array(
			'hotel-booking'   => hb_get_request( 'hotel-booking' ),
			'check_in_date'   => $check_in,
			'check_out_date'  => $check_out,
			'hb-num-of-rooms' => $num_of_rooms,
		);

		// print_r($params);
		hb_send_json(
			array(
				'success' => 1,
				'sig'     => base64_encode( serialize( $params ) ),
			)
		);
	}

	static function ajax_add_to_cart() {
		$res = new WPHB_REST_Response();

		try {
			if ( ! check_ajax_referer( 'hb_booking_nonce_action', 'nonce' ) ) {
				throw new Exception( __( 'Invalid request', 'wp-hotel-booking' ) );
			}

			$qty            = WPHB_Helpers::get_param( 'hb-num-of-rooms', 1, 'int' );
			$room_id        = WPHB_Helpers::get_param( 'room-id', 0, 'int' );
			$check_in_date  = WPHB_Helpers::get_param( 'check_in_date' );
			$check_out_date = WPHB_Helpers::get_param( 'check_out_date' );
			$adult_qty      = WPHB_Helpers::get_param( 'adult_qty', 1, 'int' );
			$child_qty      = WPHB_Helpers::get_param( 'child_qty', 0, 'int' );
			$normalized_dates = hb_normalize_booking_date_range( $check_in_date, $check_out_date, hb_get_frontend_date_format() );
			if ( is_wp_error( $normalized_dates ) ) {
				throw new Exception( $normalized_dates->get_error_message() );
			}
			$check_in_date  = $normalized_dates['check_in_date'];
			$check_out_date = $normalized_dates['check_out_date'];

			$min_nights_validation = hb_validate_minimum_booking_nights( $check_in_date, $check_out_date );
			if ( is_wp_error( $min_nights_validation ) ) {
				throw new Exception( $min_nights_validation->get_error_message() );
			}

			// Check to add extra
			$hb_optional_quantity_selected = WPHB_Helpers::get_param( 'hb_optional_quantity_selected', [] );
			$hb_optional_quantity          = WPHB_Helpers::get_param( 'hb_optional_quantity', [] );

			$from_check_dates_room = WPHB_Helpers::get_param( 'from-check-dates-room', 0, 'int' );

			if ( ! $room_id ) {
				throw new Exception( __( 'Room ID is invalid.', 'wp-hotel-booking' ) );
			}

			if ( ! WPHB_Helpers::can_access_room( $room_id ) ) {
				throw new Exception( __( 'Room ID is not exists.', 'wp-hotel-booking' ) );
			}

			// Security: reject non-positive quantities before adding to the cart so
			// a negative line can never drive the cart total below zero.
			if ( ! is_numeric( $qty ) || (int) $qty < 1 ) {
				throw new Exception( __( 'The number of rooms must be at least 1.', 'wp-hotel-booking' ) );
			}

			$capacity_validation = hb_validate_room_guest_capacity( $room_id, $adult_qty, $child_qty );
			if ( is_wp_error( $capacity_validation ) ) {
				throw new Exception( $capacity_validation->get_error_message() );
			}

			$params = array(
				'product_id'     => $room_id,
				'check_in_date'  => $check_in_date,
				'check_out_date' => $check_out_date,
				'adult_qty'      => $adult_qty,
				'child_qty'      => $child_qty,
			);

			if ( ! empty( $hb_optional_quantity_selected ) && ! empty( $hb_optional_quantity ) ) {
				foreach ( $hb_optional_quantity_selected as $extra_id => $select ) {
					$params['hb_optional_quantity'][ $extra_id ]          = $hb_optional_quantity[ $extra_id ];
					$params['hb_optional_quantity_selected'][ $extra_id ] = 'on';
				}
			}

			$cart                 = WP_Hotel_Booking::instance()->cart;
			$exclude_cart_item_id = $cart->generate_cart_id( $params );

			$available_qty = hb_get_remaining_room_available(
				$room_id,
				$check_in_date,
				$check_out_date,
				array(),
				$cart->cart_contents,
				$exclude_cart_item_id
			);
			if ( is_wp_error( $available_qty ) ) {
				throw new Exception( $available_qty->get_error_message() );
			} elseif ( $available_qty <= 0 ) {
				throw new Exception( __( 'This room is not available.', 'wp-hotel-booking' ) );
			} elseif ( $qty > $available_qty ) {
				$message = sprintf( __( 'You can only book up to %d rooms' ), $available_qty );
				throw new Exception( $message );
			}

			$pageRedirect = WPHB_Settings::instance()->getPageRedirect();
			if ( empty( $pageRedirect ) ) {
				throw new Exception( __( 'Cart page is not set. Please configure Cart Page in Hotel Booking Settings.', 'wp-hotel-booking' ) );
			}

			$cart_item_id = $cart->add_to_cart( $room_id, $params, $qty );
			if ( ! is_wp_error( $cart_item_id ) ) {
				$cart_item = WP_Hotel_Booking::instance()->cart->get_cart_item( $cart_item_id );
				$room      = $cart_item->product_data;

				if ( ! empty( $hb_optional_quantity_selected ) && ! empty( $hb_optional_quantity ) && $cart_item ) {
					$extra_cart = HB_Extra_Cart::instance();
					foreach ( $hb_optional_quantity_selected as $extra_id => $select ) {
						$extra_cart->ajax_added_cart(
							$cart_item_id,
							array(
								'product_id'           => $room_id,
								'hb_optional_quantity' => array( $extra_id => $hb_optional_quantity[ $extra_id ] ),
								'hb_optional_quantity_selected' => array( $extra_id => 'on' ),
								'check_in_date'        => $check_in_date,
								'check_out_date'       => $check_out_date,
							)
						);
					}
				}
				$res->data->redirect = $pageRedirect;

				$res->status  = 'success';
				$res->message = sprintf( '<label class="hb_success_message">%1$s</label>', __( 'Added successfully.', 'wp-hotel-booking' ) );
			} else {
				throw new Exception( $cart_item_id->get_error_message() );
			}
		} catch ( Throwable $e ) {
			$res->message = $e->getMessage();
		}

		wp_send_json( $res );
	}

	// remove cart item
	static function ajax_remove_item_cart() {
		if ( ! check_ajax_referer( 'hb_booking_nonce_action', 'nonce' ) ) {
			return;
		}

		$cart = WP_Hotel_Booking::instance()->cart;

		if ( empty( $cart->cart_contents ) || ! isset( $_POST['cart_id'] ) || ! array_key_exists( sanitize_text_field( wp_unslash( $_POST['cart_id'] ) ), $cart->cart_contents ) ) {
			hb_send_json(
				array(
					'status'  => 'warning',
					'message' => __( 'Cart item is not exists.', 'wp-hotel-booking' ),
				)
			);
		}

		if ( $cart->remove_cart_item( sanitize_text_field( wp_unslash( $_POST['cart_id'] ) ) ) ) {
			$return = apply_filters(
				'hotel_booking_ajax_remove_cart_item',
				array(
					'status'          => 'success',
					'sub_total'       => hb_format_price( $cart->sub_total ),
					'grand_total'     => hb_format_price( $cart->total ),
					'advance_payment' => hb_format_price( $cart->advance_payment ),
				)
			);

			hb_send_json( $return );
		}
	}

	// ajax load user in booking details
	static function load_order_user() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'hb_booking_nonce_action' ) || ! isset( $_POST['user_name'] ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		$user_name = sanitize_text_field( wp_unslash( $_POST['user_name'] ) );
		global $wpdb;
		$sql = $wpdb->prepare(
			"
				SELECT user.ID, user.user_email, user.user_login FROM $wpdb->users AS user
				WHERE
					user.user_login LIKE %s
			",
			'%' . $wpdb->esc_like( $user_name ) . '%'
		);

		$users = $wpdb->get_results( $sql );
		wp_send_json( $users );
		die();
	}

	// ajax load room in booking details
	static function load_room_ajax() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'hb_booking_nonce_action' ) || ! isset( $_POST['room'] ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		$title = sanitize_text_field( $_POST['room'] );
		global $wpdb;
		$sql = $wpdb->prepare(
			"
				SELECT room.ID AS ID, room.post_title AS post_title FROM $wpdb->posts AS room
				WHERE
					room.post_title LIKE %s
					AND room.post_type = %s
					AND room.post_status = %s
					GROUP BY room.post_name
			",
			'%' . $wpdb->esc_like( $title ) . '%',
			'hb_room',
			'publish'
		);

		$rooms = $wpdb->get_results( $sql );
		wp_send_json( $rooms );
		die();
	}

	// ajax check available room in booking details
	static function check_room_available() {

		if ( ! isset( $_POST['hotel-admin-check-room-available'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hotel-admin-check-room-available'] ), 'hotel_admin_check_room_available' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		// hotel_booking_get_room_available
		if ( ! isset( $_POST['product_id'] ) || ! $_POST['product_id'] ) {
			wp_send_json(
				array(
					'status'  => false,
					'message' => __( 'Room not found.', 'wp-hotel-booking' ),
				)
			);
		}

		if ( ! isset( $_POST['check_in_date_timestamp'] ) || ! isset( $_POST['check_out_date_timestamp'] ) ) {
			wp_send_json(
				array(
					'status'  => false,
					'message' => __( 'Please select check in date and checkout date.', 'wp-hotel-booking' ),
				)
			);
		}

		$product_id = absint( $_POST['product_id'] );
		$qty        = hotel_booking_get_room_available(
			$product_id,
			array(
				'check_in_date'  => sanitize_text_field( wp_unslash( $_POST['check_in_date_timestamp'] ) ),
				'check_out_date' => sanitize_text_field( wp_unslash( $_POST['check_out_date_timestamp'] ) ),
			)
		);

		if ( $qty && ! is_wp_error( $qty ) ) {

			// HB_Room_Extra instead of HB_Room
			$room_extra = HB_Room_Extra::instance( $product_id );

			$room_extra = $room_extra->get_extra();

			$args = apply_filters(
				'hotel_booking_check_room_available',
				array(
					'status'       => true,
					'qty'          => $qty,
					'qty_selected' => isset( $_POST['order_item_id'] ) ? hb_get_order_item_meta( $_POST['order_item_id'], 'qty', true ) : 0,
					'product_id'   => $product_id,
					'extra'        => $room_extra,
				)
			);
			wp_send_json( $args );
		} else {
			wp_send_json(
				array(
					'status'  => false,
					'message' => $qty->get_error_message(),
				)
			);
		}
	}

	// ajax load oder item to edit
	static function load_order_item() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'hb_booking_nonce_action' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		if ( ! isset( $_POST['order_item_id'] ) ) {
			wp_send_json( array() );
		}

		$order_id      = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order_item_id = absint( $_POST['order_item_id'] );
		$product_id    = hb_get_order_item_meta( $order_item_id, 'product_id', true );
		$checkin       = hb_get_order_item_meta( $order_item_id, 'check_in_date', true );
		$checkout      = hb_get_order_item_meta( $order_item_id, 'check_out_date', true );

		// extra hook
		$args = apply_filters(
			'hotel_booking_admin_load_order_item',
			array(
				'status'                   => true,
				'modal_title'              => __( 'Edit order item', 'wp-hotel-booking' ),
				'order_id'                 => $order_id,
				'order_item_id'            => $order_item_id,
				'product_id'               => $product_id,
				'room'                     => array(
					'ID'         => $product_id,
					'post_title' => get_the_title( hb_get_order_item_meta( $order_item_id, 'product_id', true ) ),
				),
				'check_in_date'            => date_i18n( hb_get_date_format(), $checkin ),
				'check_out_date'           => date_i18n( hb_get_date_format(), $checkout ),
				'check_in_date_timestamp'  => $checkin,
				'check_out_date_timestamp' => $checkout,
				'qty'                      => hotel_booking_get_room_available(
					$product_id,
					array(
						'check_in_date'  => $checkin,
						'check_out_date' => $checkout,
						'excerpt'        => array( $order_id ),
					)
				),
				'qty_selected'             => hb_get_order_item_meta( $order_item_id, 'qty', true ),
				'post_type'                => get_post_type( $product_id ),
			)
		);
		wp_send_json( $args );
	}

	// ajax load coupons code
	static function load_coupon_ajax() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'hb_booking_nonce_action' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		if ( ! isset( $_POST['coupon'] ) ) {
			wp_send_json( array() );
		}

		$code = sanitize_text_field( wp_unslash( $_POST['coupon'] ) );
		$time = time();

		global $wpdb;
		$sql = $wpdb->prepare(
			"
				SELECT coupon.ID, coupon.post_title FROM $wpdb->posts AS coupon
					INNER JOIN $wpdb->postmeta AS start ON start.post_id = coupon.ID
					INNER JOIN $wpdb->postmeta AS end ON end.post_id = coupon.ID
				WHERE
					coupon.post_type = %s
					AND coupon.post_title LIKE %s
					AND coupon.post_status = %s
					AND start.meta_key = %s
					AND end.meta_key = %s
					AND ( start.meta_value <= %d AND end.meta_value >= %d )
			",
			'hb_coupon',
			'%' . $wpdb->esc_like( $code ) . '%',
			'publish',
			'_hb_coupon_date_from_timestamp',
			'_hb_coupon_date_to_timestamp',
			$time,
			$time
		);

		wp_send_json( apply_filters( 'hotel_admin_get_coupons', $wpdb->get_results( $sql ) ) );
	}

	// book mamunal add order item
	static function admin_add_order_item() {
		$result = array(
			'status'  => false,
			'message' => __( 'Something when wrong!', 'wp-hotel-booking' ),
		);

		if ( ! self::current_user_can_manage_booking_ajax() ) {
			$result['message'] = __( 'Request not valid', 'wp-hotel-booking' );
			wp_send_json( $result, 403 );
		}

		if ( ! isset( $_POST['hotel-admin-check-room-available'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hotel-admin-check-room-available'] ), 'hotel_admin_check_room_available' ) ) {
			$result['message'] = __( 'nonce is invalid', 'wp-hotel-booking' );
			wp_send_json( $result );
		}

		if ( ! isset( $_POST['check_in_date_timestamp'] ) || ! isset( $_POST['check_out_date_timestamp'] ) ) {
			$result['message'] = __( 'Date check-in or date check-out is invalid', 'wp-hotel-booking' );
			wp_send_json( $result );
		}

		$order_id       = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$product_id     = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$qty            = isset( $_POST['qty'] ) ? absint( $_POST['qty'] ) : 0;
		$check_in_date  = absint( $_POST['check_in_date_timestamp'] );
		$check_out_date = absint( $_POST['check_out_date_timestamp'] );

		// Check room exist
		$room = get_post( $product_id );

		if ( ! is_a( $room, 'WP_POST' ) || ! isset( $room ) || $room->post_type != 'hb_room' ) {
			$result['message'] = __( 'Id room is invalid', 'wp-hotel-booking' );
			wp_send_json( $result );
		}

		if ( ! $qty ) {
			$result['message'] = __( 'Can not add item with zero quantity.', 'wp-hotel-booking' );
			wp_send_json( $result );
		}

		$order_item_id = 0;
		if ( isset( $_POST['order_item_id'] ) && $_POST['order_item_id'] ) {
			$order_item_id = absint( $_POST['order_item_id'] );
		}

		$args = array(
			'order_item_name'   => get_the_title( $product_id ),
			'order_item_type'   => isset( $_POST['order_item_type'] ) && $_POST['order_item_type'] ? sanitize_title( $_POST['order_item_type'] ) : 'line_item',
			'order_item_parent' => isset( $_POST['order_item_parent'] ) && $_POST['order_item_parent'] ? absint( $_POST['order_item_parent'] ) : null,
		);
		if ( ! $order_item_id ) {
			// add new order item
			$order_item_id = hb_add_order_item( $order_id, $args );
		} else {
			// update order item
			hb_update_order_item( $order_item_id, $args );
		}

		// update order item meta
		hb_update_order_item_meta( $order_item_id, 'product_id', $product_id );
		hb_update_order_item_meta( $order_item_id, 'check_in_date', $check_in_date );
		hb_update_order_item_meta( $order_item_id, 'check_out_date', $check_out_date );
		hb_update_order_item_meta( $order_item_id, 'qty', $qty );

		// Addition package
		if ( isset( $_POST['sub_items'] ) ) {
			$sub_items = WPHB_Helpers::sanitize_params_submitted( wp_unslash( $_POST['sub_items'] ) );
			hb_update_order_item_meta( $order_item_id, 'addition_package_items', serialize( $sub_items ) );
		}

		$params        = array(
			'check_in_date'  => $check_in_date,
			'check_out_date' => $check_out_date,
			'quantity'       => $qty,
			'order_item_id'  => $order_item_id,
		);
		$product_class = hotel_booking_get_product_class( $product_id, $params );

		// update subtotal, total
		$subtotal = $product_class->amount_exclude_tax();
		$total    = $product_class->amount_include_tax();
		hb_update_order_item_meta( $order_item_id, 'subtotal', $subtotal );
		hb_update_order_item_meta( $order_item_id, 'total', $total );
		hb_update_order_item_meta( $order_item_id, 'tax_total', $total - $subtotal );

		// allow hook
		do_action( 'hotel_booking_updated_order_item', $order_id, $order_item_id );

		$post = get_post( $order_id );

		// update booking info meta post
		WPHB_Booking::instance( $order_id )->update_room_booking( $order_id );

		ob_start();
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items.php';
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items-template-js.php';
		$html = ob_get_clean();
		wp_send_json(
			array(
				'status' => true,
				'html'   => $html,
			)
		);
	}

	// remove order item
	static function admin_remove_order_item() {
		// verify nonce
		if ( ! check_ajax_referer( 'hotel-booking-confirm', 'hotel_booking_confirm' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		$order_item_id = isset( $_POST['order_item_id'] ) ? absint( $_POST['order_item_id'] ) : 0;
		$order_id      = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( $order_item_id ) {
			hb_remove_order_item( $order_item_id );
			if ( $order_id ) {
				// Refresh room booked dates after removing the order item.
				WPHB_Booking::instance( $order_id )->update_room_booking( $order_id );
			}

			$post = get_post( $order_id );
			ob_start();
			require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items.php';
			require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items-template-js.php';
			$html = ob_get_clean();
			wp_send_json(
				array(
					'status' => true,
					'html'   => $html,
				)
			);
		}
	}

	// remove list order items
	static function admin_remove_order_items() {
		// verify nonce
		if ( ! check_ajax_referer( 'hotel-booking-confirm', 'hotel_booking_confirm' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		if ( isset( $_POST['order_item_id'] ) && is_array( $_POST['order_item_id'] ) ) {
			foreach ( $_POST['order_item_id'] as $key => $o_i_d ) {
				$o_i_d = absint( $o_i_d );
				hb_remove_order_item( $o_i_d );
			}
			if ( $order_id ) {
				// Refresh room booked dates after removing the selected order items.
				WPHB_Booking::instance( $order_id )->update_room_booking( $order_id );
			}
		}

		$post = get_post( $order_id );
		ob_start();
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items.php';
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items-template-js.php';
		$html = ob_get_clean();
		wp_send_json(
			array(
				'status' => true,
				'html'   => $html,
			)
		);
	}

	// add new coupon
	static function add_coupon_to_order() {
		if ( ! check_ajax_referer( 'hotel_admin_get_coupon_available', 'hotel-admin-get-coupon-available' ) || ! class_exists( 'HB_Coupon' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		if ( ! isset( $_POST['order_id'] ) || ! isset( $_POST['coupon_id'] ) ) {
			return;
		}

		$order_id  = absint( $_POST['order_id'] );
		$coupon_id = absint( $_POST['coupon_id'] );

		$coupon   = HB_Coupon::instance( $coupon_id );
		$subtotal = hb_booking_subtotal( $order_id, false ); // subtotal without coupon

		add_post_meta( $order_id, '_hb_coupon_id', $coupon_id );
		add_post_meta( $order_id, '_hb_coupon_code', $coupon->coupon_code );
		add_post_meta( $order_id, '_hb_coupon_value', $coupon->get_discount_value( $subtotal ) );

		$post = get_post( $order_id );
		ob_start();
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items.php';
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items-template-js.php';
		$html = ob_get_clean();
		wp_send_json(
			array(
				'status' => true,
				'html'   => $html,
			)
		);
	}

	// remove coupon order
	static function remove_coupon_on_order() {
		if ( ! check_ajax_referer( 'hotel-booking-confirm', 'hotel_booking_confirm' ) ) {
			return;
		}

		self::require_booking_ajax_capability();

		if ( ! isset( $_POST['order_id'] ) || ! isset( $_POST['coupon_id'] ) ) {
			return;
		}

		$order_id = absint( $_POST['order_id'] );

		delete_post_meta( $order_id, '_hb_coupon_id' );
		delete_post_meta( $order_id, '_hb_coupon_code' );
		delete_post_meta( $order_id, '_hb_coupon_value' );

		$post = get_post( $order_id );
		ob_start();
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items.php';
		require_once WPHB_PLUGIN_PATH . '/includes/admin/metaboxes/views/meta-booking-items-template-js.php';
		$html = ob_get_clean();
		wp_send_json(
			array(
				'status' => true,
				'html'   => $html,
			)
		);
	}

	static function load_other_full_calendar() {
		check_ajax_referer( 'hb_booking_nonce_action', 'nonce' );

		self::require_booking_ajax_capability();

		if ( ! isset( $_POST['room_id'] ) ) {
			wp_send_json(
				array(
					'status'  => false,
					'message' => __( 'Room is not exists.', 'wp-hotel-booking' ),
				)
			);
		}

		$room_id = absint( $_POST['room_id'] );
		if ( ! isset( $_POST['date'] ) ) {
			wp_send_json(
				array(
					'status'  => false,
					'message' => __( 'Date is not exists.', 'wp-hotel-booking' ),
				)
			);
		}
		$date = sanitize_text_field( wp_unslash( $_POST['date'] ) );

		wp_send_json(
			array(
				'status'     => true,
				'events'     => hotel_booking_print_pricing_json( $room_id, date( 'm/d/Y', strtotime( $date ) ) ),
				'next'       => date( 'm/d/Y', strtotime( '+1 month', strtotime( $date ) ) ),
				'prev'       => date( 'm/d/Y', strtotime( '-1 month', strtotime( $date ) ) ),
				'month_name' => date_i18n( 'F, Y', strtotime( $date ) ),
			)
		);
	}
}

new WPHB_Ajax();

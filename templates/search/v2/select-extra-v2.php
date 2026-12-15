<?php
/**
 * The template for displaying select room extra after select room v2.
 *
 * This template can be overridden by copying it to yourtheme/wp-hotel-booking/search/v2/select-extra-v2.php.
 *
 * @author  ThimPress, leehld
 * @package WP-Hotel-Booking/Templates
 * @version 2.3.8
 */

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit;

$cart_id_raw = hb_get_request( 'cart_id', '' );
$cart_id     = is_scalar( $cart_id_raw ) ? sanitize_key( (string) $cart_id_raw ) : '';
$room_id     = absint( hb_get_request( 'room_id', 0 ) );

$extra_product = HB_Room_Extra::instance( $room_id );
$room_extra    = $extra_product->get_extra();

$cart      = WPHB_Cart::instance();
$cart_item = $cart->get_cart_item( $cart_id );
?>

<form class="hb-select-extra-results" name="hb-select-extra-results">
	<?php if ( $room_extra ) { ?>
		<?php do_action( 'hotel_booking_before_select_extra', $room_id ); ?>
		<ul class="list-room-extra">
			<?php foreach ( $room_extra as $key => $extra ) { ?>
				<li data-price="<?php echo esc_attr( $extra->amount_singular ); ?>">
					<input type="<?php echo $extra->required ? 'hidden' : 'checkbox'; ?>"
							name="hb_optional_quantity_selected[<?php echo esc_attr( $extra->ID ); ?>]"
							class="hb_optional_quantity_selected"
							id="<?php echo esc_attr( 'hb-ex-room-' . $extra->ID . '-' . $key ); ?>" <?php echo $extra->required ? 'checked="checked" value="on"' : ''; ?>
							data-id = "<?php echo esc_attr( $extra->ID ); ?>"
					/>
					<div class="hb_package_title">
						<label
							for="<?php echo esc_attr( 'hb-ex-room-' . $extra->ID . '-' . $key ); ?>"><?php printf( '%s', $extra->title ); ?></label>
						<div class="hb_extra_detail_price">
							<?php // if ( ! $extra->required ) { ?>
							<?php if ( $extra->respondent === 'number' ) { ?>
								<input type="number" step="1" min="1"
										name="hb_optional_quantity[<?php echo esc_attr( $extra->ID ); ?>]"
										value="<?php echo esc_attr( $cart_item->quantity ); ?>" class="hb_optional_quantity"/>
							<?php } else { ?>
								<input type="hidden" step="1" min="1"
										name="hb_optional_quantity[<?php echo esc_attr( $extra->ID ); ?>]"
										value="<?php echo esc_attr( $cart_item->quantity ); ?>"/>
							<?php } ?>
							<?php // } ?>
							<label>
								<strong><?php echo wp_kses_post( $extra->price ); ?></strong>
								<small><?php printf( '/ %s', $extra->respondent_name ? $extra->respondent_name : __( 'Package', 'wp-hotel-booking' ) ); ?></small>
							</label>
						</div>
					</div>
					<p class="description">
						<?php
							remove_all_filters( 'the_content' );
							$description = apply_filters( 'the_content', $extra->description );
							echo str_replace( ']]>', ']]&gt;', $description );
						?>
					</p>
				</li>
			<?php } ?>
		</ul>
		<input type="hidden" name="action" value="hotel_booking_add_extra_to_cart"/>
		<input type="hidden" name="cart_id" value="<?php echo esc_attr( $cart_id ); ?>"/>
		<?php wp_nonce_field( 'hb_select_extra_nonce_action', 'nonce' ); ?>
		<?php do_action( 'hotel_booking_after_select_extra', $room_id ); ?>
		<a href="javascript:history.go(-1)"
			class="hb_button hb_button_secondary"><?php _e( 'Back to search', 'wp-hotel-booking' ); ?></a>

		<button type="submit" class="hb_button"><?php _e( 'Next step', 'wp-hotel-booking' ); ?></button>
		<?php
	} else {
		?>
		<p><?php _e( 'There is no extra option of this room', 'wp-hotel-booking' ); ?></p>

		<a href="javascript:history.go(-1)"
			class="hb_button hb_button_secondary"><?php _e( 'Back to search', 'wp-hotel-booking' ); ?></a>
	<?php } ?>
</form>

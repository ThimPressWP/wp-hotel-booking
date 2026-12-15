<?php
/**
 * The template for displaying search room form v2.
 *
 * This template can be overridden by copying it to yourtheme/wp-hotel-booking/search/search-form-v2.php.
 *
 * @author  ThimPress, leehld
 * @package WP-Hotel-Booking/Templates
 * @version 2.3.8
 */

/**
 * Prevent loading this file directly
 */
defined( 'ABSPATH' ) || exit;

$check_in_date  = hb_get_request( 'check_in_date' );
$check_out_date = hb_get_request( 'check_out_date' );
$adults_raw     = hb_get_request( 'adults', '' );
$max_child_raw  = hb_get_request( 'max_child', '' );
$adults         = '' !== $adults_raw && is_numeric( $adults_raw ) ? absint( $adults_raw ) : '';
$max_child      = '' !== $max_child_raw && is_numeric( $max_child_raw ) ? absint( $max_child_raw ) : '';
$uniqid         = uniqid();
$page_search    = hb_get_page_id( 'search' );

// display title widget or shortcode
$atts = array();
if ( $args && isset( $args['atts'] ) ) {
	$atts = $args['atts'];
} elseif ( isset( $args ) ) {
	$atts = $args;
}

?>

<div id="hotel-booking-search-<?php echo uniqid(); ?>" class="hotel-booking-search">

	<form <?php echo is_page( $page_search ) ? 'id="hb-form-search-page" ' : ''; ?> 
		name="hb-search-form" action="<?php echo hb_get_url(); ?>" 
		class="hb-search-form-<?php echo esc_attr( $uniqid ); ?>"
	>
		<?php if ( ! isset( $atts['show_title'] ) || strtolower( $atts['show_title'] ) === 'true' ) { ?>
			<h3><?php _e( 'Check Availability', 'wp-hotel-booking' ); ?></h3>
		<?php } ?>
		<ul class="hb-form-table">
			<li class="hb-form-field">
				<?php hb_render_label_shortcode( $atts, 'show_label', __( 'Check-in Date', 'wp-hotel-booking' ), 'true' ); ?>
				<div class="hb-form-field-input hb_input_field">
					<input type="text" name="check_in_date" id="check_in_date_<?php echo esc_attr( $uniqid ); ?>"
							class="hb_input_date_check" value="<?php echo esc_attr( $check_in_date ); ?>"
							placeholder="<?php esc_html_e( 'Check-in Date', 'wp-hotel-booking' ); ?>"
							autocomplete="off"/>
				</div>
			</li>

			<li class="hb-form-field">
				<?php hb_render_label_shortcode( $atts, 'show_label', __( 'Check-out Date', 'wp-hotel-booking' ), 'true' ); ?>
				<div class="hb-form-field-input hb_input_field">
					<input type="text" name="check_out_date" id="check_out_date_<?php echo esc_attr( $uniqid ); ?>"
							class="hb_input_date_check" value="<?php echo esc_attr( $check_out_date ); ?>"
							placeholder="<?php esc_html_e( 'Check-out Date', 'wp-hotel-booking' ); ?>"
							autocomplete="off"/>
				</div>
			</li>

			<li class="hb-form-field">
				<?php hb_render_label_shortcode( $atts, 'show_label', __( 'Adults', 'wp-hotel-booking' ), 'true' ); ?>
				<div class="hb-form-field-input">
					<?php
					hb_dropdown_numbers(
						array(
							'name'              => 'adults_capacity',
							'min'               => 1,
							'max'               => 10,
							'show_option_none'  => __( 'Adults', 'wp-hotel-booking' ),
							'selected'          => $adults,
							'option_none_value' => '',
							'options'           => hb_get_capacity_of_rooms(),
						)
					);
					?>
				</div>
			</li>

			<li class="hb-form-field">
				<?php hb_render_label_shortcode( $atts, 'show_label', __( 'Children', 'wp-hotel-booking' ), 'true' ); ?>
				<div class="hb-form-field-input">
					<?php
					hb_dropdown_numbers(
						array(
							'name'              => 'max_child',
							'min'               => 1,
							'max'               => hb_get_max_child_of_rooms(),
							'show_option_none'  => __( 'Children', 'wp-hotel-booking' ),
							'option_none_value' => '',
							'selected'          => $max_child,
						)
					);
					?>
				</div>
			</li>
			<li class="hb-form-field">
				<?php hb_render_label_shortcode( $atts, 'show_label', __( 'Number of rooms', 'wp-hotel-booking' ), 'true' ); ?>
				<div class="hb-form-field-input">
					<?php
					hb_dropdown_numbers(
						array(
							'name'              => 'number-of-rooms',
							'min'               => 1,
							'max'               => 20,
							'show_option_none'  => __( 'Number of rooms', 'wp-hotel-booking' ),
							'option_none_value' => '',
							'selected'          => ! empty( $atts['room_qty'] ) ? absint( $atts['room_qty'] ) : max( 1, absint( hb_get_request( 'room_qty', 1 ) ) ),
						)
					);
					?>
				</div>
			</li>
		</ul>

		<?php wp_nonce_field( 'hb_search_nonce_action', 'nonce' ); ?>
		<input type="hidden" name="hotel-booking" value="results"/>
		<input type="hidden" name="widget-search"
				value="<?php echo esc_attr( $atts['widget_search'] ?? 0 ); ?>"/>
		<input type="hidden" name="action" value="hotel_booking_parse_search_params"/>
		<input type="hidden" name="paged" value="<?php echo absint( $atts['paged'] ?? 1 ); ?>"/>

		<p class="hb-submit">
			<button type="submit" class="wphb-button"><?php esc_html_e( 'Check Availability', 'wp-hotel-booking' ); ?></button>
		</p>
	</form>

	<?php
		if ( ! empty( $page_search ) && is_page( $page_search ) ) :
			?>
			<div id="hotel-booking-results">
				<?php wphb_skeleton_animation_html( 20, '100%', 'height:20px', 'width:100%' ); ?>
				<div class="detail__booking-rooms"></div>
			</div>
			<?php
		endif;
	?>

</div>

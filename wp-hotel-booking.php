<?php
/**
 * Plugin Name: WP Hotel Booking
 * Plugin URI: http://thimpress.com/
 * Description: Full of professional features for a booking room system
 * Author: ThimPress
 * Version: 2.3.8-beta1
 * Author URI: http://thimpress.com
 * Text Domain: wp-hotel-booking
 * Domain Path: /languages/
 * Requires PHP: 7.4
 * Requires at least: 6.4
 * @package wp-hotel-booking
 */

use WPHB\TemplateHooks\CheckRoomsTemplate;
use WPHB\TemplateHooks\ArchiveRoomTemplate;
use WPHB\TemplateHooks\SingleRoomExternalLinkTemplate;
use WPHB\TemplateHooks\Admin\AdminExternalLinkIconSetting;

defined( 'ABSPATH' ) || exit;

const WPHB_FILE        = __FILE__;
const WPHB_PLUGIN_PATH = __DIR__;
$default_headers       = array(
	'Version'    => 'Version',
	'TextDomain' => 'Text Domain',
);
$plugin_info           = get_file_data( __FILE__, $default_headers, 'plugin' );
define( 'WPHB_VERSION', $plugin_info['Version'] );
define( 'WPHB_PLUGIN_URL', plugins_url( '', WPHB_FILE ) );
define( 'WPHB_BLOG_ID', get_current_blog_id() );
define( 'WPHB_TEMPLATES', WPHB_PLUGIN_PATH . '/templates/' );
const TP_HB_EXTRA    = __FILE__;
const WPHB_DEBUG     = 1;
const WPHB_API_V2    = 1;
const WPHB_SHOW_FORM = 0;
const WPHB_ROOM_CT   = 'hb_room';

/**
 * Class WP_Hotel_Booking
 */
class WP_Hotel_Booking {

	/**
	 * Hold the instance of main class
	 *
	 * @var object
	 */
	protected static $_instance = null;

	/**
	 * Plugin path
	 *
	 * @var string
	 */
	protected $_plugin_path = null;

	/**
	 * Plugin URL
	 *
	 * @var string
	 */
	protected $_plugin_url = null;

	/**
	 * @var WPHB_Cart
	 */
	public $cart = null;

	/**
	 * @var null
	 */
	public $user = null;

	/**
	 * Construction
	 */
	private function __construct() {
		$this->includes();

		global $wpdb;
		$wpdb->hotel_booking_order_items = $wpdb->prefix . 'hotel_booking_order_items';

		//add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_print_scripts', array( $this, 'global_js' ) );
		add_action( 'template_redirect', 'hb_handle_purchase_request', 999 );
		// add_action( 'admin_init', array( $this, 'create_tables' ) );
		register_activation_hook( plugin_basename( __FILE__ ), array( $this, 'install' ) );
		register_deactivation_hook( plugin_basename( __FILE__ ), array( $this, 'uninstall' ) );
		add_action( 'admin_init', function() {
			if ( ! get_option( 'hotel_booking_version', false ) ) {
				$this->install();
			}
		} );

		add_action( 'init', array( $this, 'init' ), 20 );

		// create new blog in multisite
		add_action( 'wp_initialize_site', array( $this, 'create_new_blog' ), 10, 2 );
		add_action( 'wpmu_new_blog', array( $this, 'create_new_blog' ), 10, 6 );
		// multisite delete table in multisite
		add_filter( 'wpmu_drop_tables', array( $this, 'delete_blog_table' ), 10, 2 );

		add_action( 'admin_init', array( $this, 'deactivate_plugins_old' ) );

		/**
		 * Load Widgets support Elementor
		 *
		 * This hook has from THIM_EKIT_VERSION 1.3.1
		 */
		add_action(
			'thim_ekit/modules/handle',
			function () {
				$this->_include( '/includes/elementor/modules/class-init.php' );
			}
		);
	}

	public function init() {
		// load text domain
		$this->load_text_domain();
		// cart
		$this->cart = WPHB_Cart::instance();
		// user
		$this->user = hb_get_current_user();

		// Check Elementor, Thim El Kit is active.
		if ( class_exists( 'Thim_EL_Kit' ) && defined( 'ELEMENTOR_VERSION' )
			&& version_compare( THIM_EKIT_VERSION, '1.3.0', '<=' ) ) {
			// Load Widgets support Elementor
			$this->_include( '/includes/elementor/modules/class-init.php' );
		}
	}

	// public function create_tables() {
	// WPHB_Install::create_tables();
	// WPHB_Install::create_pages();
	// }

	// install hook
	public function install( $network_wide = false ) {
		WPHB_Install::install( $network_wide );
		$this->_include( 'includes/class-wphb-roles.php' );
	}

	// uninstall hook
	public function uninstall() {
		WPHB_Install::uninstall();
	}

	// create new blog table
	public function create_new_blog( $new_site, ...$args ) {
		WPHB_Install::create_new_blog( $new_site, $args );
	}

	// delete table when delete blog, multisite
	public function delete_blog_table( $tables, $blog_id = 0 ) {
		return WPHB_Install::delete_tables( $tables, $blog_id );
	}

	/**
	 * Deactive plugin already merge to core wp-hotel-booking
	 */
	public function deactivate_plugins_old() {

		$flag = version_compare( get_option( 'hotel_booking_version' ), WPHB_VERSION, '>=' );
		if ( $flag ) {
			$plugins = apply_filters(
				'_hb_deactivate_plugins_old',
				array(
					'wp-hotel-booking-block-room/wp-hotel-booking-block.php',
					'wp-hotel-booking-coupon/wp-hotel-booking-coupon.php',
					'wp-hotel-booking-report/wp-hotel-booking-report.php',
					'wp-hotel-booking-booking-room/wp-hotel-booking-room.php',
				)
			);
			foreach ( $plugins as $plugin ) {
				if ( in_array( $plugin, apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
					deactivate_plugins( $plugin );
					if ( isset( $_GET['activate'] ) ) {
						unset( $_GET['activate'] );
					}
				}
			}
		}
	}

	/**
	 * Include a file
	 *
	 * @param string
	 * @param bool
	 * @param array
	 */
	public function _include( $file, $root = true, $args = array(), $unique = true ) {
		if ( $root ) {
			$file = $this->plugin_path( $file );
		}
		if ( is_array( $args ) ) {
			extract( $args );
		}

		if ( file_exists( $file ) ) {
			if ( $unique ) {
				require_once $file;
			} else {
				require $file;
			}
		}
	}

	/**
	 * Get the full path of a file
	 *
	 * @param string
	 *
	 * @return string
	 */
	public function locate( $file ) {
		return $this->_plugin_path . '/' . $file;
	}

	/**
	 * Includes common files and libraries
	 */
	public function includes() {
		include_once WPHB_PLUGIN_PATH . '/vendor/autoload.php';
		$this->include_files_global();

		if ( is_admin() ) {
			$this->admin_includes();
		}

		if ( ! is_admin() || ( defined( 'ELEMENTOR_VERSION' ) && isset( $_GET['action'] ) && $_GET['action'] === 'elementor' ) ) {
			$this->frontend_includes();
		}

		CheckRoomsTemplate::instance()->init();
		ArchiveRoomTemplate::instance()->init();
		AdminExternalLinkIconSetting::instance()->init();
		SingleRoomExternalLinkTemplate::instance()->init();
	}


	public function include_files_global() {
		$this->_include( 'includes/class-wphb-autoloader.php' );
		$this->_include( 'includes/class-wphb-template-loader.php' );
		$this->_include( 'includes/class-wphb-ajax.php' );
		$this->_include( 'includes/class-wphb-install.php' );
		$this->_include( 'includes/class-wphb-rest-response.php' );

		$this->_include( 'includes/class-wphb-gdpr.php' );
		$this->_include( 'includes/class-wphb-helpers.php' );

		$this->_include( 'includes/class-wphb-post-types.php' );
		$this->_include( 'includes/wphb-core-functions.php' );
		$this->_include( 'includes/wphb-functions.php' );
		$this->_include( 'includes/class-wphb-resizer.php' );

		$this->_include( 'includes/class-wphb-settings.php' );
		$this->_include( 'includes/class-wphb-comments.php' );
		$this->_include( 'includes/wphb-template-hooks.php' );
		$this->_include( 'includes/wphb-template-functions.php' );
		$this->_include( 'includes/wphb-widget-functions.php' );
		$this->_include( 'includes/admin/helpers/class-wphb-override-template.php' );

		// booking
		$this->_include( 'includes/booking/wphb-booking-functions.php' );
		$this->_include( 'includes/booking/wphb-booking-hooks.php' );
		$this->_include( 'includes/booking/class-wphb-booking.php' );
		$this->_include( 'includes/booking/class-wphb-booking-block.php' );
		$this->_include( 'includes/booking/class-wphb-booking-room-available.php' );

		// users
		$this->_include( 'includes/user/wphb-user-functions.php' );
		$this->_include( 'includes/user/class-wphb-user.php' );
		// $this->_include( 'includes/class-wphb-roles.php' );

		// products
		$this->_include( 'includes/products/class-wphb-abstract-product.php' );
		$this->_include( 'includes/products/class-wphb-product-room.php' );
		// end products

		$this->_include( 'includes/room/wphb-room-functions.php' );
		$this->_include( 'includes/room/class-wphb-room.php' );
		$this->_include( 'includes/plugins/wp-hotel-booking-extra/wp-hotel-booking-extra.php' );
		// // end addon

		$this->_include( 'includes/class-wphb-sessions.php' );
		// cart
		$this->_include( 'includes/cart/wphb-cart-functions.php' );
		$this->_include( 'includes/cart/class-wphb-cart.php' );
		$this->_include( 'includes/gateways/class-wphb-payment-gateway-base.php' );

		$this->_include( 'includes/wphb-webhooks.php' );

		// rest api
		$this->_include( 'includes/abstracts/class-wphb-abstract-rest-api.php' );
		$this->_include( 'includes/abstracts/class-wphb-abstract-rest-controller.php' );
		$this->_include( 'includes/rest-api/class-wphb-core-api.php' );
		$this->_include( 'includes/rest-api/class-wphb-admin-core-api.php' );

		// wphb booking single rooms
		$this->_include( 'includes/room/class-wphb-booking-room.php' );

		// coupon hooks
		$this->_include( 'includes/coupons/class-wphb-coupon-hooks.php' );

		// block template
		$this->_include( 'includes/abstracts/class-wphb-asbtract-block-template.php' );
		$this->_include( 'includes/class-wphb-block-template-config.php' );

		//meta boxes
		$this->_include( 'includes/class-wphb-meta-box.php' );

		//template-hook
		$this->_include( 'includes/template-hooks/class-wphb-search.php' );
	}


	public function frontend_includes() {
		// shortcodes
		$this->_include( 'includes/shortcodes/class-wphb-abstract-shortcodes.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-cart.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-account.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-checkout.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-thankyou.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-lastest-reviews.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-best-reviews.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-rooms.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-mini-cart.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-slider.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking.php' );
		$this->_include( 'includes/shortcodes/class-wphb-shortcode-hotel-booking-filter.php' );
		// end shortcodes

		if ( ! class_exists( 'Aq_Resize' ) ) {
			$this->_include( 'includes/aq_resizer.php' );
		}
	}

	public function admin_includes() {
		$this->_include( 'includes/admin/class-wphb-admin.php' );
	}

	// load payments addons
	/*public function plugins_loaded() {
		// load text domain
		$this->load_text_domain();
	}*/

	/**
	 * Get the path of the plugin with sub path
	 *
	 * @param string $sub
	 *
	 * @return string
	 */
	public function plugin_path( $sub = '' ) {
		if ( ! $this->_plugin_path ) {
			$this->_plugin_path = untrailingslashit( plugin_dir_path( __FILE__ ) );
		}

		return $this->_plugin_path . '/' . $sub;
	}

	/**
	 * Get the url of the plugin with sub path
	 *
	 * @param string $sub
	 *
	 * @return string
	 */
	public function plugin_url( $sub = '' ) {
		if ( ! $this->_plugin_url ) {
			$this->_plugin_url = untrailingslashit( plugins_url( '/', __FILE__ ) );
		}

		return $this->_plugin_url . '/' . $sub;
	}

	/**
	 * Load language for the plugin
	 */
	public function load_text_domain() {
		// prefix
		$prefix = basename( dirname( plugin_basename( __FILE__ ) ) );
		$locale = get_locale();
		$dir    = $this->plugin_path( 'languages' );
		$mofile = false;

		$global_file = WP_LANG_DIR . '/plugins/' . $prefix . '-' . $locale . '.mo';
		$plugin_file = $dir . '/' . $prefix . '-' . $locale . '.mo';

		if ( file_exists( $global_file ) ) {
			$mofile = $global_file;
		} elseif ( file_exists( $plugin_file ) ) {
			$mofile = $plugin_file;
		}

		if ( $mofile ) {
			// In themes/plugins/mu-plugins directory
			load_textdomain( 'wp-hotel-booking', $mofile );
		}
	}

	/**
	 * Enqueue assets for the plugin
	 */
	public function enqueue_assets() {
		$v_rand  = uniqid();
		$version = WPHB_VERSION;
		$min     = '.min';
		if ( WPHB_Settings::is_debug() ) {
			$min     = '';
			$version = $v_rand;
		}

		$dependencies = array(
			'jquery',
			'jquery-ui-sortable',
			'jquery-ui-datepicker',
			'wp-util',
			'wp-api-fetch',
		);

		// Register styles
		wp_register_style( 'wphb-ui-slider', $this->plugin_url( 'assets/lib/slider/nouislider.min.css' ) );
		wp_register_style( 'wp-hotel-booking-libaries-style', $this->plugin_url( 'assets/css/libraries.css' ) );
		wp_register_style( 'wp-hotel-booking-review-gallery', $this->plugin_url( "assets/css/review-gallery{$min}.css" ), [], $version );
		wp_register_style( 'wp-admin-hotel-booking', $this->plugin_url( "assets/css/admin/admin.tp-hotel-booking{$min}.css" ), [], $version );
		wp_register_style( 'wphb-admin-settings', $this->plugin_url( "assets/css/admin/admin-settings{$min}.css" ), [], $version );
		wp_register_style( 'wp-admin-single-room-v2', $this->plugin_url( "assets/css/admin/admin-single-room{$min}.css" ), [], $version );
		wp_register_style( 'wp-admin-review-image', $this->plugin_url( "assets/css/admin/review-image{$min}.css" ), [], $v_rand );
		wp_register_style( 'wp-admin-hotel-booking-fullcalendar', $this->plugin_url( 'assets/css/fullcalendar.min.css' ) );
		wp_register_style( 'wp-hotel-booking', $this->plugin_url( 'assets/css/hotel-booking.css' ), [], WPHB_VERSION );
		wp_register_style( 'wp-hotel-booking-theme-default', $this->plugin_url( 'assets/css/theme-default.css' ), [], rand() );
		wp_register_style( 'wp-hotel-booking-checkout', $this->plugin_url( 'assets/css/check-out.css' ), [], rand() );
		wp_register_style( 'wp-admin-hotel-booking-calendar-v2', $this->plugin_url( 'assets/css/admin/main.min.css' ) );
		wp_register_style( 'tingle-css', $this->plugin_url( 'assets/lib/tingle.css' ) );
		wp_register_style( 'flatpickr-css', $this->plugin_url( 'assets/lib/flatpickr.min.css' ) );
		wp_register_style( 'wphb-single-room-css', WPHB_PLUGIN_URL . '/assets/css/booking-single-room.css', [], $version );
		// End Register styles

		// Register scripts
		// select2
		wp_register_script( 'wp-admin-hotel-booking-select2', $this->plugin_url( 'assets/js/select2.min.js' ) );
		// dropdown pages
		wp_register_script( 'wphb-dropdown-pages', $this->plugin_url( 'assets/js/admin/dropdown-pages.js' ) );
		// moment
		wp_register_script( 'wp-hotel-booking-moment', $this->plugin_url( 'assets/js/moment.min.js' ) );
		//nouiSlider
		wp_register_script( 'wphb-ui-slider', $this->plugin_url( 'assets/lib/slider/nouislider.min.js' ) );

		$dependencies = array_merge( $dependencies, array( 'backbone' ) );
		if ( is_admin() ) {
			$screen = get_current_screen();
			if ( $screen->base === 'edit-tags' && ( $screen->taxonomy === 'hb_room_type' || $screen->taxonomy === 'hb_room_capacity' ) ) {
				wp_register_script(
					'wp-admin-hotel-booking',
					$this->plugin_url( 'assets/js/admin/admin.room-taxonomies.js' ),
					$dependencies,
					false,
					true
				);
			} else if ( $screen && WPHB_ROOM_CT === $screen->post_type && 'post' === $screen->base ) {
		        wp_register_script(
					'wphb-admin-room-external-link',
					$this->plugin_url( "assets/dist/js/admin/room-external-link{$min}.js" ),
					$dependencies,
					false,
					true
				);
		    }
		}

		wp_register_script(
			'wp-admin-hotel-booking',
			$this->plugin_url( "assets/js/admin/admin.hotel-booking{$min}.js" ),
			array_merge( $dependencies, array( 'wphb-dropdown-pages' ) ),
			$v_rand
		);
		wp_register_script(
			'wp-admin-room-filter',
			$this->plugin_url( "assets/js/admin/room-filter.js" ),
			array_merge( $dependencies, array() ),
			$v_rand
		);
		wp_register_script(
			'wphb-admin-settings',
			$this->plugin_url( "assets/js/admin/admin-settings{$min}.js" ),
			array( 'jquery' ),
			$version,
			true
		);

		wp_register_script( 'wp-admin-hotel-booking-fullcalendar', $this->plugin_url( 'assets/js/fullcalendar.min.js' ), $dependencies );

		wp_register_script(
			'wp-hotel-booking',
			$this->plugin_url( "assets/dist/js/frontend/hotel-booking{$min}.js" ),
			$dependencies,
			$version,
			array(
				'strategy' => 'defer',
			)
		);
		wp_register_script(
			'wp-hotel-booking-v2',
			$this->plugin_url( "assets/dist/js/frontend/hotel-booking-v2{$min}.js" ),
			$dependencies,
			$version,
			array(
				'strategy' => 'defer',
			)
		);
		wp_register_script(
			'wp-hotel-booking-sort-by',
			$this->plugin_url( "assets/dist/js/frontend/sort-by{$min}.js" ),
			array(),
			$version,
			array(
				'strategy' => 'defer',
			)
		);
		wp_register_script(
			'wp-hotel-booking-filter-by',
			$this->plugin_url( "assets/dist/js/frontend/filter-by{$min}.js" ),
			array(),
			$version,
			array(
				'strategy' => 'defer',
			)
		);
		wp_register_script(
			'wp-hotel-booking-room-review',
			$this->plugin_url( "assets/dist/js/frontend/room-review{$min}.js" ),
			array(),
			$version,
			array(
				'strategy' => 'defer',
			)
		);

		wp_localize_script( 'wp-hotel-booking', 'hotel_booking_i18n', hb_i18n() );

		// rooms slider widget
		wp_register_script( 'wp-hotel-booking-gallery', $this->plugin_url( 'includes/libraries/camera/js/gallery.min.js' ), $dependencies ); // old camera
		wp_register_script( 'flexslider', $this->plugin_url( 'includes/libraries/flexslider/jquery.flexslider.min.js' ), $dependencies, WPHB_VERSION ); // new flexslider

		// owl carousel
		wp_register_script( 'wp-hotel-booking-owl-carousel', $this->plugin_url( 'includes/libraries/owl-carousel/owl.carousel.min.js' ), $dependencies );

		// calendar v2 : move addon to single rooms
		wp_register_script( 'wp-admin-hotel-booking-calendar-v2', $this->plugin_url( 'assets/js/admin/main.min.js' ), $dependencies );
		wp_register_script( 'wp-admin-hotel-booking-v2', $this->plugin_url( 'assets/js/admin/admin.hotel-booking-v2.js' ), $dependencies, WPHB_VERSION );

		// Single room script.
		wp_register_script(
			'wphb-single-room-js',
			WPHB_PLUGIN_URL . "/assets/dist/js/frontend/wphb-single-room{$min}.js",
			[],
			$version,
			[ 'strategy' => 'defer' ]
		);
		// End Register scripts

		if ( is_admin() ) {
			wp_enqueue_style( 'wp-admin-hotel-booking' );

			$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$wphb_post_types = array( 'hb_room', 'hb_booking', 'hb_coupon', 'hb_extra_room' );
			$wphb_taxonomies = array( 'hb_room_type', 'hb_room_capacity' );
			$screen_id       = $screen ? (string) $screen->id : '';

			if ( in_array( $screen_id, array( 'edit-comments', 'comment' ), true ) ) {
				wp_enqueue_style( 'wp-admin-review-image' );
			}

			$is_wphb_screen = $screen && (
				( in_array( $screen->base, array( 'post', 'edit' ), true ) && in_array( $screen->post_type, $wphb_post_types, true ) )
				|| ( in_array( $screen->base, array( 'edit-tags', 'term' ), true ) && in_array( $screen->taxonomy, $wphb_taxonomies, true ) )
				|| false !== strpos( $screen_id, 'tp_hotel_booking' )
				|| false !== strpos( $screen_id, 'wphb-' )
				|| false !== strpos( $screen_id, 'hotel-booking' )
			);
			$is_wphb_screen = apply_filters( 'wphb_is_admin_assets_screen', $is_wphb_screen, $screen );

			if ( $is_wphb_screen ) {
				wp_enqueue_style( 'wphb-admin-settings' );
				wp_localize_script( 'wp-admin-hotel-booking', 'hotel_booking_i18n', hb_admin_i18n() );
				wp_enqueue_script( 'wp-admin-hotel-booking' );
				wp_enqueue_script( 'wp-admin-room-filter' );
				wp_enqueue_script( 'wphb-admin-settings' );
				wp_enqueue_script( 'backbone' );
				wp_enqueue_style( 'wp-admin-single-room-v2' );
				wp_enqueue_style( 'wp-admin-review-image' );

				// report
				wp_enqueue_script( 'jquery' );
				wp_enqueue_script( 'jquery-ui-core' );
				wp_enqueue_script( 'jquery-ui-autocomplete' );

				/* fullcalendar */
				wp_enqueue_script( 'wp-hotel-booking-moment' );
				wp_enqueue_style( 'wp-admin-hotel-booking-fullcalendar' );
				wp_enqueue_script( 'wp-admin-hotel-booking-fullcalendar' );

				/* calendar v2 */
				wp_enqueue_script( 'wp-admin-hotel-booking-calendar-v2' );
				wp_enqueue_style( 'wp-admin-hotel-booking-calendar-v2' );
				wp_enqueue_script( 'wp-admin-hotel-booking-v2' );
			}

		} else {
			wp_enqueue_style( 'wphb-ui-slider' );
			wp_enqueue_style( 'wp-hotel-booking' );
			wp_enqueue_style( 'wp-hotel-booking-theme-default' );
			wp_enqueue_style( 'wp-hotel-booking-review-gallery' );

			wp_enqueue_script( 'wp-hotel-booking' );
			wp_enqueue_script( 'wp-hotel-booking-v2' );
			wp_enqueue_script( 'wp-hotel-booking-sort-by' );
			wp_enqueue_script( 'wp-hotel-booking-filter-by' );
			wp_enqueue_script( 'wp-hotel-booking-room-review' );
			wp_enqueue_style( 'flatpickr-css' );
			if ( ( ! empty( hb_settings()->get( 'cart_page_id' ) ) && ! is_page( hb_settings()->get( 'cart_page_id' ) ) )
				|| ( ! empty( hb_settings()->get( 'checkout_page_id' ) ) && ! is_page( hb_settings()->get( 'checkout_page_id' ) ) ) ) {
				wp_enqueue_style( 'wp-hotel-booking-checkout' );
			}
			// Load scripts and styles for single room
			if ( is_singular( 'hb_room' ) ) {
				wp_enqueue_style( 'tingle-css' );
				wp_enqueue_style( 'wphb-single-room-css' );
				wp_enqueue_script( 'wphb-single-room-js' );
				wp_enqueue_script( 'wp-hotel-booking-gallery' );
				wp_enqueue_script( 'flexslider' );

				global $post;

				$max_images = hb_settings()->get( 'max_review_image_number' );
				if ( empty( $max_images ) ) {
					$max_images = 10;
				}

				$max_file_size = hb_settings()->get( 'max_review_image_file_size' );

				if ( empty( $max_file_size ) ) {
					$max_file_size = 1000000;
				}

				$is_enable = intval( hb_settings()->get( 'enable_advanced_review' ) ) === 1;

				wp_localize_script(
					'wp-hotel-booking-room-review',
					'HB_ROOM_REVIEW_GALLERY',
					array(
						'room_id'             => $post->ID,
						'is_enable'           => $is_enable,
						'max_images'          => $max_images,
						'max_file_size'       => $max_file_size,
						'max_image_error'     => sprintf( esc_html__( 'The image number is greater than %s', 'wp-hotel-booking' ), $max_images ),
						'file_type_error'     => esc_html__( 'The image file type is invalid', 'wp-hotel-booking' ),
						'max_file_size_error' => sprintf( esc_html__( 'The maximum file size is %s KB', 'wp-hotel-booking' ), $max_file_size ),
						$max_file_size,
					)
				);
			}

			// rooms slider widget
			wp_enqueue_script( 'wp-hotel-booking-owl-carousel' );

			// booking in single rooms
			wp_enqueue_script( 'wphb-ui-slider' );
		}
		wp_enqueue_style( 'wp-hotel-booking-libaries-style' );

		// select2
		wp_enqueue_script( 'wp-admin-hotel-booking-select2' );
	}

	/**
	 * Check whether shared frontend nonces are needed on this request.
	 *
	 * @return bool
	 */
	private function should_print_booking_nonce() {
		if ( is_admin() ) {
			return current_user_can( 'edit_hb_bookings' )
				|| current_user_can( 'manage_hb_booking' )
				|| current_user_can( 'edit_pages' )
				|| current_user_can( 'install_plugins' )
				|| current_user_can( 'administrator' )
				|| current_user_can( 'wphb_hotel_manager' )
				|| current_user_can( 'wphb_booking_editor' );
		}

		if ( is_singular( 'hb_room' ) ) {
			return true;
		}

		$page_ids = array_filter(
			array_map(
				'absint',
				array(
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'rooms' ) : 0,
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'search' ) : 0,
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'cart' ) : 0,
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'checkout' ) : 0,
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'account' ) : 0,
					function_exists( 'hb_get_page_id' ) ? hb_get_page_id( 'thankyou' ) : 0,
				)
			)
		);

		if ( ! empty( $page_ids ) && is_page( $page_ids ) ) {
			return true;
		}

		global $post;
		if ( $post instanceof WP_Post ) {
			$shortcodes = array(
				'hotel_booking',
				'hotel_booking_account',
				'hotel_booking_best_reviews',
				'hotel_booking_cart',
				'hotel_booking_checkout',
				'hotel_booking_filter',
				'hotel_booking_lastest_reviews',
				'hotel_booking_mini_cart',
				'hotel_booking_rooms',
				'hotel_booking_slider',
				'hotel_booking_thankyou',
			);

			foreach ( $shortcodes as $shortcode ) {
				if ( has_shortcode( $post->post_content, $shortcode ) ) {
					return true;
				}
			}
		}

		return (bool) apply_filters( 'hotel_booking_should_print_global_nonce', false );
	}

	/**
	 * Output global js settings
	 */
	public function global_js() {

		if ( is_user_logged_in() && is_admin() ) {
			$screen = get_current_screen();
		}
		$upload_dir          = wp_upload_dir();
		$upload_base_url     = $upload_dir['baseurl'];
		$min_booking_date    = (int) hb_settings()->get( 'minimum_booking_day', 1 );
		$cart_page_url       = ! empty( hb_settings()->get( 'cart_page_id' ) ) ? get_permalink( hb_settings()->get( 'cart_page_id' ) ) : '';
		$checkout_page_url   = ! empty( hb_settings()->get( 'checkout_page_id' ) ) ? get_permalink( hb_settings()->get( 'checkout_page_id' ) ) : '';
		$currency            = get_option( 'tp_hotel_booking_currency', 'USD' );
		$currency_symbol     = hb_get_currency_symbol( $currency );
		$thousands_separator = strip_tags( (string) get_option( 'tp_hotel_booking_price_thousands_separator', ',' ) );
		$decimals_separator  = strip_tags( (string) get_option( 'tp_hotel_booking_price_decimals_separator', '.' ) );
		$number_decimal      = get_option( 'tp_hotel_booking_price_number_of_decimal' ) ? get_option( 'tp_hotel_booking_price_number_of_decimal' ) : '0';
		$frontend_date_format = hb_get_frontend_date_format();
		$flatpickr_date_format = hb_convert_php_date_format_to_flatpickr( $frontend_date_format );
		$first_day_of_week     = hb_get_frontend_first_day_of_week();
		$should_print_booking_nonce = $this->should_print_booking_nonce();
		$booking_nonce              = $should_print_booking_nonce ? wp_create_nonce( 'hb_booking_nonce_action' ) : '';
		$rest_nonce                 = $should_print_booking_nonce ? wp_create_nonce( 'wp_rest' ) : '';
		?>
		<script type="text/javascript">
			var hotel_settings = {
				cart_page_url: '<?php echo esc_url( $cart_page_url ); ?>',
				checkout_page_url: '<?php echo esc_url( $checkout_page_url ); ?>',
				site_url: '<?php echo esc_url( site_url() ); ?>',
				ajax: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
				settings: <?php echo WPHB_Settings::instance()->toJson( apply_filters( 'hb_settings_fields', array( 'review_rating_required' ) ) ); ?>,
				upload_base_url: '<?php echo esc_js( $upload_base_url ); ?>',
				meta_key: {
					prefix: '_hb_'
				},
				date_format: <?php echo wp_json_encode( (string) get_option( 'date_format' ) ); ?>,
				frontend_date_format: '<?php echo esc_js( $frontend_date_format ); ?>',
				flatpickr_date_format: '<?php echo esc_js( $flatpickr_date_format ); ?>',
				first_day_of_week: <?php echo (int) $first_day_of_week; ?>,
				internal_date_format: 'Y/m/d',
				nonce: '<?php echo esc_js( $booking_nonce ); ?>',
				timezone: '<?php echo esc_html( current_time( 'timestamp' ) ); ?>',
				min_booking_date: <?php echo esc_html( $min_booking_date ); ?>,
				wphb_rest_url: <?php echo wp_json_encode( esc_url_raw( get_rest_url() ) ); ?>,
				wphb_rest_nonce: '<?php echo esc_js( $rest_nonce ); ?>',
				is_page_search: <?php echo is_page( hb_get_page_id( 'search' ) ) ? 1 : 0; ?>,
				url_page_search: <?php echo wp_json_encode( esc_url_raw( (string) get_permalink( hb_get_page_id( 'search' ) ) ) ); ?>,
				url_page_rooms: <?php echo wp_json_encode( esc_url_raw( (string) get_permalink( hb_get_page_id( 'rooms' ) ) ) ); ?>,
				room_id: <?php echo isset( $screen->id ) && $screen->id == 'hb_room' ? get_the_ID() : 0; ?>,
				block_dates:
				<?php
				$room_id        = get_the_ID();
				$selected_block = array();
				if ( $room_id && function_exists( 'hb_get_room_blocked_dates' ) ) {
					$selected_block = hb_get_room_blocked_dates( $room_id );
				}
				echo json_encode( $selected_block );
				?>
				,
				currency: <?php echo wp_json_encode( (string) $currency ); ?>,
				currency_symbol: <?php echo wp_json_encode( (string) $currency_symbol ); ?>,
				currency_position: <?php echo wp_json_encode( (string) get_option( 'tp_hotel_booking_price_currency_position', 'left' ) ); ?>,
				thousands_separator: <?php echo wp_json_encode( $thousands_separator ); ?>,
				decimals_separator: <?php echo wp_json_encode( $decimals_separator ); ?>,
				number_decimal: <?php echo wp_json_encode( (string) $number_decimal ); ?>,
				user_id: '<?php echo (int) get_current_user_id(); ?>',
				include_tax:'<?php echo hb_price_including_tax() ? (float) WPHB_Settings::instance()->get( 'tax' ) : 0; ?>',
			}
		</script>
		<?php
	}

	/**
	 * Create an instance of the plugin if it is not created
	 *
	 * @static
	 * @return object|WP_Hotel_Booking
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}
}

WP_Hotel_Booking::instance();


<?php
/**
 * Shortcode registration and rendering for the [productbay] tag.
 *
 * @package ProductBay
 */

declare(strict_types=1);

namespace WpabProductBay\Frontend;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WpabProductBay\Data\TableRepository;
use WpabProductBay\Utils\Assets;

/**
 * Class Shortcode
 *
 * Handles the registration and rendering of proper shortcodes.
 *
 * @package WpabProductBay\Frontend
 * @since 1.0.0
 */
class Shortcode {


	/**
	 * Repository for table data access.
	 *
	 * @var TableRepository
	 * @since 1.0.0
	 */
	protected $repository;

	/**
	 * Visitor-facing strings used by assets/js/frontend.js.
	 *
	 * Passed to the script as productbay_frontend.i18n so they can be
	 * translated; the script falls back to the English text if a key is absent.
	 *
	 * @since 1.3.7
	 *
	 * @return array<string,string>
	 */
	public static function get_i18n_strings() {
		return array(
			'select_options'        => __( 'Please select product options first.', 'productbay' ),
			'select_all_options'    => __( 'Please select options for all variable products before adding to cart.', 'productbay' ),
			'adding'                => __( 'Adding...', 'productbay' ),
			'added'                 => __( 'Added!', 'productbay' ),
			'added_check'           => __( 'Added ✓', 'productbay' ),
			'error'                 => __( 'Error', 'productbay' ),
			'error_adding_product'  => __( 'Error adding product.', 'productbay' ),
			'error_adding_products' => __( 'Error adding products.', 'productbay' ),
			'error_adding_to_cart'  => __( 'Error adding to cart', 'productbay' ),
			'server_error'          => __( 'Server error', 'productbay' ),
			'some_items_issues'     => __( 'Some items had issues:', 'productbay' ),
			'clear'                 => __( 'Clear', 'productbay' ),
			'clear_title'           => __( 'Warning: This will clear all your active selections', 'productbay' ),
			'bulk_list'             => __( 'Bulk list', 'productbay' ),
			'close_popup'           => __( 'Close popup', 'productbay' ),
			'remove_item'           => __( 'Remove item', 'productbay' ),
			'product_number'        => __( 'Product #', 'productbay' ),
			'total'                 => __( 'Total:', 'productbay' ),
			'add_all_to_cart'       => __( 'Add All to Cart', 'productbay' ),
			'default'               => __( 'Default', 'productbay' ),
		);
	}

	/**
	 * Constructor.
	 *
	 * @param TableRepository $repository Table repository instance.
	 * @since 1.0.0
	 */
	public function __construct( TableRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Initialize the shortcode.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_shortcode( 'productbay', array( $this, 'render_product_table' ) );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'add_cart_fragments' ) );
		add_filter( 'the_content', array( $this, 'render_table_on_permalink' ) );
	}

	/**
	 * Render the product table automatically on its permalink page.
	 *
	 * @param string $content Existing content.
	 * @return string
	 * @since 1.2.0
	 */
	public function render_table_on_permalink( $content ) {
		if ( is_singular( 'productbay_table' ) && in_the_loop() && is_main_query() ) {
			$table_id = get_the_ID();
			$table    = $this->repository->get_table( $table_id, false );

			if ( ! $table ) {
				return $content;
			}

			if ( 'publish' !== $table['status'] && ! current_user_can( 'manage_options' ) ) {
				return $content;
			}

			$this->enqueue_assets();

			$renderer = new TableRenderer( $this->repository );
			$html     = $renderer->render( $table );

			if ( 'publish' !== $table['status'] ) {
				$notice = '<p style="padding:12px 16px;background:#fef3cd;border:1px solid #e9b006ff;border-radius:4px;color:#664d03;font-size:14px;margin-bottom:20px;">'
					. sprintf(
						/* translators: 1: table title, 2: table status, e.g. "draft" */
						esc_html__( 'ProductBay: Previewing "%1$s" (status: %2$s). This URL is not accessible to public visitors.', 'productbay' ),
						esc_html( $table['title'] ),
						esc_html( TableRepository::status_label( $table['status'] ) )
					)
					. '</p>';
				$html = $notice . $html;
			}

			return $html;
		}

		return $content;
	}

	/**
	 * Add custom cart fragments to sync productbay tracked quantities.
	 *
	 * @param array $fragments Existing fragments.
	 * @return array
	 * @since 1.0.2
	 */
	public function add_cart_fragments( $fragments ) {
		$cart_data                             = \WpabProductBay\Frontend\TableRenderer::get_cart_data();
		$fragments['div.productbay-cart-data'] = '<div class="productbay-cart-data" style="display:none;" data-cart="' . esc_attr( wp_json_encode( $cart_data ) ) . '"></div>';
		return $fragments;
	}

	/**
	 * Render the product table shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 * @since 1.0.0
	 */
	public function render_product_table( $atts ) {
		$this->enqueue_assets();

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'productbay'
		);

		/**
		 * Filters the parsed shortcode attributes.
		 *
		 * @since 1.0.0
		 *
		 * @param array $atts The shortcode attributes.
		 */
		$atts = \apply_filters( 'productbay_shortcode_atts', $atts );

		$table_id = intval( $atts['id'] );

		if ( ! $table_id ) {
			return '';
		}

		$table = $this->repository->get_table( $table_id, false );

		if ( ! $table ) {
			return '';
		}

		// Only render published tables on the frontend.
		if ( 'publish' !== $table['status'] ) {
			// Show a helpful notice to admins so they know why the table isn't rendering.
			if ( current_user_can( 'manage_options' ) ) {
				return '<p style="padding:12px 16px;background:#fef3cd;border:1px solid #e9b006ff;border-radius:4px;color:#664d03;font-size:14px;">'
					. sprintf(
					/* translators: 1: table title, 2: table status, e.g. "draft" */
						esc_html__( 'ProductBay: Table "%1$s" is not visible to visitors (status: %2$s). It will appear here once it is published.', 'productbay' ),
						esc_html( $table['title'] ),
						esc_html( TableRepository::status_label( $table['status'] ) )
					)
					. '</p>';
			}
			return '';
		}

		// Instantiate renderer (or inject if we refactor Plugin.php).
		$renderer = new TableRenderer( $this->repository );
		return $renderer->render( $table );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @since 1.0.0
	 */
	private function enqueue_assets() {
		$css_file = PRODUCTBAY_PATH . 'assets/css/frontend.css';
		$js_file  = PRODUCTBAY_PATH . 'assets/js/frontend.js';

		\wp_enqueue_style(
			'productbay-frontend',
			PRODUCTBAY_URL . 'assets/css/frontend.css',
			array(),
			Assets::version( $css_file )
		);

		\wp_enqueue_script(
			'productbay-frontend',
			PRODUCTBAY_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			Assets::version( $js_file ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		/*
		 * 'wc-cart-fragments' powers the live header/mini-cart refresh. It is
		 * enqueued here rather than declared as a dependency of
		 * productbay-frontend, for two reasons found while auditing:
		 *
		 * 1. As a dependency, a performance plugin that deregisters it took
		 *    productbay-frontend down with it (WP_Dependencies drops a handle
		 *    whose dependency is missing), leaving the table inert.
		 * 2. WooCommerce registers it with 'defer', but WP resolves a script's
		 *    eligible strategy by recursing into its dependents, so our
		 *    un-deferred handle silently stripped that defer on every page a
		 *    table appeared on.
		 *
		 * Nothing here needs it to load first: updateThemeCart() applies the
		 * fragments returned by our own AJAX response and fires 'added_to_cart'
		 * itself.
		 *
		 * Enqueued unconditionally and without a wp_script_is() 'registered'
		 * guard: WooCommerce has not registered the handle yet at shortcode
		 * render time (verified — the guard suppressed it entirely), but it does
		 * before footer scripts print, so WordPress resolves it there.
		 */
		\wp_enqueue_script( 'wc-cart-fragments' );

		\wp_localize_script(
			'productbay-frontend',
			'productbay_frontend',
			array(
				'ajaxurl'               => \admin_url( 'admin-ajax.php' ),
				'nonce'                 => \wp_create_nonce( 'productbay_frontend' ),
				'cart_url'              => wc_get_cart_url(),
				'currency_symbol'       => get_woocommerce_currency_symbol(),
				'currency_position'     => get_option( 'woocommerce_currency_pos', 'left' ),
				'currency_decimals'     => absint( get_option( 'woocommerce_price_num_decimals', 2 ) ),
				'currency_decimal_sep'  => wc_get_price_decimal_separator(),
				'currency_thousand_sep' => wc_get_price_thousand_separator(),
				'i18n'                  => self::get_i18n_strings(),
			)
		);

		/**
		 * Fires after frontend assets are enqueued.
		 *
		 * Use this to enqueue additional frontend scripts or styles.
		 *
		 * @since 1.0.0
		 */
		\do_action( 'productbay_enqueue_frontend_assets' );
	}
}

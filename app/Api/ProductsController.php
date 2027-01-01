<?php
/**
 * REST API controller for WooCommerce product search and category listing.
 *
 * @package ProductBay
 */

declare(strict_types=1);

namespace WpabProductBay\Api;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WpabProductBay\Http\Request;

/**
 * Class ProductsController
 *
 * Handles product and category data retrieval for the admin React interface.
 * Provides search by name, ID, or SKU, category listing, and source statistics.
 *
 * @since   1.0.0
 * @package WpabProductBay\Api
 */
class ProductsController extends ApiController {



	/**
	 * Initialize the controller.
	 *
	 * @param Request $request HTTP request instance.
	 * @since 1.0.0
	 */
	public function __construct( Request $request ) {
		parent::__construct( $request );
	}

	/**
	 * Search products by name, ID, or SKU.
	 *
	 * Supports:
	 * - search: Product name search (fuzzy match)
	 * - include: Exact product ID
	 * - sku: full or partial SKU match
	 *
	 * @since 1.0.0
	 */
	public function index() {
		$search  = $this->request->get( 'search' );
		$include = $this->request->get( 'include' ); // For ID search.
		$sku     = $this->request->get( 'sku' ); // For SKU search.
		// Bounded rather than passed through: limit=-1 is WP_Query's "no limit",
		// which would run an unbounded product query on a large catalogue.
		$limit = min( 200, max( 1, (int) $this->request->get( 'limit', 10 ) ) );
		$page  = max( 1, (int) $this->request->get( 'page', 1 ) );

		$is_default_search = empty( $search ) && empty( $include ) && empty( $sku );

		$args = array(
			'limit'   => $limit,
			'page'    => $page,
			'status'  => 'publish',
			'orderby' => $is_default_search ? 'date' : 'title',
			'order'   => $is_default_search ? 'DESC' : 'ASC',
		);

		// Handle ID search (exact match).
		if ( ! empty( $include ) ) {
			$args['include'] = array( (int) $include );
			$args['limit']   = 1; // Only one product by ID.
		} elseif ( ! empty( $sku ) ) {
			// WooCommerce's `sku` query var is a database LIKE, so this finds
			// full and partial SKUs across the whole catalogue.
			$args['sku'] = sanitize_text_field( $sku );
		} elseif ( ! empty( $search ) ) {
			// Handle name search (partial match).
			$args['s'] = $search;
		}

		$products = \wc_get_products( $args );
		$data     = array();

		foreach ( $products as $product ) {
			$data[] = array(
				'id'    => $product->get_id(),
				'name'  => $product->get_name(),
				'sku'   => $product->get_sku(),
				'price' => $product->get_price_html(),
				'image' => \wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ),
			);
		}

		return $data;
	}

	/**
	 * Get all product categories.
	 *
	 * @since 1.0.0
	 */
	public function categories() {
		$terms = \get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);

		if ( \is_wp_error( $terms ) ) {
			return array();
		}

		$data = array();
		foreach ( $terms as $term ) {
			$data[] = array(
				'id'    => $term->term_id,
				'name'  => $term->name,
				'count' => $term->count,
				'slug'  => $term->slug,
			);
		}

		return $data;
	}

	/**
	 * Get source statistics (category and product counts) for a given source type.
	 *
	 * Supported Types:
	 * - all: All published products
	 * - sale: Products currently on sale (uses WC native logic)
	 *
	 * @return array Statistics data with 'categories' and 'products' counts
	 * @since 1.0.0
	 */
	public function sourceStats() {
		$type = $this->request->get( 'type', 'all' );

		$stats = array(
			'categories' => 0,
			'products'   => 0,
		);

		switch ( $type ) {
			case 'all':
				// Count all published products.
				$stats['products'] = (int) \wp_count_posts( 'product' )->publish;

				// Count all non-empty categories.
				$terms               = \get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false, // Count all categories.
					)
				);
				$stats['categories'] = is_array( $terms ) ? count( $terms ) : 0;
				break;

			case 'sale':
				// Get products on sale using WC native function (handles dates, variations, etc.).
				$sale_ids          = \wc_get_product_ids_on_sale();
				$stats['products'] = count( $sale_ids );

				if ( ! empty( $sale_ids ) ) {
					// Get unique categories from sale products.
					$terms = \wp_get_object_terms( $sale_ids, 'product_cat', array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $terms ) ) {
						$stats['categories'] = count( array_unique( $terms ) );
					}
				}
				break;
		}

		return $stats;
	}
}

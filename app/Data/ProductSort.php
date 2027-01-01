<?php
/**
 * Default product order of a table.
 *
 * @package ProductBay
 */

declare(strict_types=1);

namespace WpabProductBay\Data;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProductSort
 *
 * Reads a table's `source.sort` setting and runs the product query in that order.
 *
 * Stored values of `orderBy`:
 * - `date`: publish date. On a hand-picked ('specific') table it means the
 *   picked order, because every such table saved before 1.4.0 holds `date`/`DESC`
 *   and showed the picked order.
 * - `published`: publish date, also on a hand-picked table.
 * - `title`, `price`, `popularity`.
 *
 * @since   1.4.0
 * @package WpabProductBay\Data
 */
class ProductSort {


	/**
	 * Allowed `orderBy` values.
	 *
	 * @since 1.4.0
	 */
	const ORDER_BY = array( 'date', 'published', 'title', 'price', 'popularity' );

	/**
	 * Reduce a stored or submitted sort setting to an allowed one.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $sort The `source.sort` value.
	 * @return array{orderBy:string,order:string}
	 */
	public static function normalize( $sort ): array {
		$order_by = is_array( $sort ) ? ( $sort['orderBy'] ?? '' ) : '';

		if ( ! in_array( $order_by, self::ORDER_BY, true ) ) {
			return array(
				'orderBy' => 'date',
				'order'   => 'DESC',
			);
		}

		$order = isset( $sort['order'] ) && 'ASC' === $sort['order'] ? 'ASC' : 'DESC';

		return array(
			'orderBy' => $order_by,
			'order'   => 'popularity' === $order_by ? 'DESC' : $order,
		);
	}

	/**
	 * WP_Query ordering arguments for a table's source.
	 *
	 * Every order but the picked one ends with the product ID, so that products
	 * with equal values cannot move between pages.
	 *
	 * `price` and `popularity` are not WP_Query orderby values: they are markers
	 * that query() turns into SQL.
	 *
	 * @since 1.4.0
	 *
	 * @param array $source The table's source configuration.
	 * @return array{orderby:string,order:string}
	 */
	public static function query_args( $source ): array {
		$sort = self::normalize( $source['sort'] ?? null );

		switch ( $sort['orderBy'] ) {
			case 'title':
				$orderby = 'title ID';
				break;

			case 'price':
			case 'popularity':
				$orderby = 'productbay_' . $sort['orderBy'];
				break;

			default:
				$picked  = 'date' === $sort['orderBy']
					&& 'specific' === ( $source['type'] ?? 'all' )
					&& ! empty( $source['queryArgs']['postIds'] );
				$orderby = $picked ? 'post__in' : 'date ID';
		}

		return array(
			'orderby' => $orderby,
			'order'   => $sort['order'],
		);
	}

	/**
	 * Run the product query.
	 *
	 * For a price or popularity order, the SQL clauses are attached for this one
	 * query object only. If a `productbay_query_args` callback replaced the
	 * orderby, its choice stands.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args WP_Query arguments.
	 * @return \WP_Query
	 */
	public static function query( array $args ): \WP_Query {
		$orderby = $args['orderby'] ?? '';

		if ( 'productbay_price' !== $orderby && 'productbay_popularity' !== $orderby ) {
			return new \WP_Query( $args );
		}

		$order = 'ASC' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$query = new \WP_Query();

		$clauses = function ( $clauses, $current ) use ( $query, $orderby, $order ) {
			return $current === $query ? self::lookup_clauses( $clauses, $orderby, $order ) : $clauses;
		};

		\add_filter( 'posts_clauses', $clauses, 10, 2 );

		try {
			$query->query( $args );
		} finally {
			\remove_filter( 'posts_clauses', $clauses, 10 );
		}

		return $query;
	}

	/**
	 * Order by WooCommerce's product lookup table, as the shop's own sorting does.
	 *
	 * A LEFT JOIN, so a product without a lookup row, price or sales stays in
	 * the results.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed  $clauses SQL clauses of the query.
	 * @param string $orderby 'productbay_price' or 'productbay_popularity'.
	 * @param string $order   'ASC' or 'DESC'.
	 * @return mixed
	 */
	private static function lookup_clauses( $clauses, string $orderby, string $order ) {
		global $wpdb;

		// Another plugin's callback may have returned something else.
		if ( ! is_array( $clauses ) ) {
			return $clauses;
		}

		$clauses['join'] = $clauses['join'] ?? '';

		// Low to high compares each product's lowest price, high to low its highest.
		$column = 'total_sales';
		if ( 'productbay_price' === $orderby ) {
			$column = 'ASC' === $order ? 'min_price' : 'max_price';
		}

		$clauses['join']   .= " LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup AS productbay_sort ON {$wpdb->posts}.ID = productbay_sort.product_id ";
		$clauses['orderby'] = "productbay_sort.{$column} {$order}, {$wpdb->posts}.ID {$order}";

		return $clauses;
	}
}

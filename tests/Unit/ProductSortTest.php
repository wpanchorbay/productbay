<?php
/**
 * ProductSortTest.
 *
 * The default order of a table: what is stored, what WP_Query gets, and that
 * tables saved before 1.4.0 keep rendering as they did.
 *
 * @package WpabProductBay
 */

namespace WpabProductBay\Tests\Unit;

use Brain\Monkey\Filters;
use WpabProductBay\Data\ProductSort;
use WpabProductBay\Tests\TestCase;

require_once __DIR__ . '/../WpQueryStub.php';

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ );

class ProductSortTest extends TestCase {

	protected function tearDown(): void {
		\WP_Query::$on_query = null;
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	private static function source( $type, $order_by = null, $order = 'DESC' ) {
		$source = array(
			'type'      => $type,
			'queryArgs' => array( 'postIds' => array( 7, 3 ) ),
		);
		if ( null !== $order_by ) {
			$source['sort'] = array(
				'orderBy' => $order_by,
				'order'   => $order,
			);
		}
		return $source;
	}

	public function query_args_cases() {
		return array(
			'saved before 1.4.0'           => array( self::source( 'all', 'date' ), 'date ID', 'DESC' ),
			'no sort saved'                => array( self::source( 'all' ), 'date ID', 'DESC' ),
			'oldest'                       => array( self::source( 'all', 'date', 'ASC' ), 'date ID', 'ASC' ),
			'hand-picked, saved before'    => array( self::source( 'specific', 'date' ), 'post__in', 'DESC' ),
			'hand-picked, no sort saved'   => array( self::source( 'specific' ), 'post__in', 'DESC' ),
			'hand-picked, newest'          => array( self::source( 'specific', 'published' ), 'date ID', 'DESC' ),
			'switched back from picked'    => array( self::source( 'category', 'published' ), 'date ID', 'DESC' ),
			'name'                         => array( self::source( 'sale', 'title', 'ASC' ), 'title ID', 'ASC' ),
			'price'                        => array( self::source( 'specific', 'price', 'ASC' ), 'productbay_price', 'ASC' ),
			'popularity is always highest' => array( self::source( 'all', 'popularity', 'ASC' ), 'productbay_popularity', 'DESC' ),
			'value not on the list'        => array( self::source( 'all', 'rand', 'ASC' ), 'date ID', 'DESC' ),
		);
	}

	/**
	 * @dataProvider query_args_cases
	 */
	public function test_query_args( $source, $orderby, $order ) {
		$this->assertSame(
			array(
				'orderby' => $orderby,
				'order'   => $order,
			),
			ProductSort::query_args( $source )
		);
	}

	public function test_normalize_rejects_junk() {
		$default = array(
			'orderBy' => 'date',
			'order'   => 'DESC',
		);

		$this->assertSame( $default, ProductSort::normalize( null ) );
		$this->assertSame( $default, ProductSort::normalize( 'price' ) );
		$this->assertSame( $default, ProductSort::normalize( array( 'orderBy' => array( 'price' ) ) ) );
		$this->assertSame(
			'DESC',
			ProductSort::normalize(
				array(
					'orderBy' => 'title',
					'order'   => 'ASC; DROP',
				)
			)['order']
		);
	}

	public function price_cases() {
		return array(
			array( 'productbay_price', 'ASC', 'productbay_sort.min_price ASC, wp_posts.ID ASC' ),
			array( 'productbay_price', 'DESC', 'productbay_sort.max_price DESC, wp_posts.ID DESC' ),
			array( 'productbay_popularity', 'DESC', 'productbay_sort.total_sales DESC, wp_posts.ID DESC' ),
		);
	}

	/**
	 * @dataProvider price_cases
	 */
	public function test_lookup_clauses_apply_to_this_query_only( $orderby, $order, $expected ) {
		$GLOBALS['wpdb'] = (object) array(
			'prefix' => 'wp_',
			'posts'  => 'wp_posts',
		);

		$callback = null;
		Filters\expectAdded( 'posts_clauses' )->once()->whenHappen(
			function ( $added ) use ( &$callback ) {
				$callback = $added;
			}
		);
		Filters\expectRemoved( 'posts_clauses' )->once();

		$own   = null;
		$other = null;

		\WP_Query::$on_query = function ( $query ) use ( &$callback, &$own, &$other ) {
			$clauses = array(
				'join'    => '',
				'orderby' => 'wp_posts.post_date DESC',
			);
			$own     = $callback( $clauses, $query );
			$other   = $callback( $clauses, new \WP_Query() );
		};

		ProductSort::query(
			array(
				'orderby' => $orderby,
				'order'   => $order,
			)
		);

		$this->assertSame( $expected, $own['orderby'] );
		// A LEFT JOIN, so products with no price or sales are not dropped.
		$this->assertStringContainsString( 'LEFT JOIN wp_wc_product_meta_lookup AS productbay_sort', $own['join'] );
		$this->assertSame( 'wp_posts.post_date DESC', $other['orderby'] );
		$this->assertSame( '', $other['join'] );
	}

	public function test_other_orders_add_no_clauses() {
		Filters\expectAdded( 'posts_clauses' )->never();

		$this->assertSame( 'date ID', ProductSort::query( array( 'orderby' => 'date ID' ) )->args['orderby'] );
	}
}

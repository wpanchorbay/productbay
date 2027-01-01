<?php
/**
 * Release140Test.
 *
 * Behaviour changed in 1.4.0 outside the sort order: saving, the AJAX columns,
 * the Date column and the SKU search of the product picker.
 *
 * @package WpabProductBay
 */

namespace WpabProductBay\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use WpabProductBay\Api\ProductsController;
use WpabProductBay\Data\TableRepository;
use WpabProductBay\Frontend\TableRenderer;
use WpabProductBay\Http\Request;
use WpabProductBay\Tests\TestCase;

require_once __DIR__ . '/../WpQueryStub.php';

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ );

class Release140Test extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
	}

	public function test_save_allow_lists_the_sort_and_keeps_backslashes() {
		Functions\stubs(
			array(
				'sanitize_text_field',
				'sanitize_key',
				'is_wp_error' => false,
				'wp_slash'    => function ( $value ) {
					$add = function ( $item ) use ( &$add ) {
						if ( is_array( $item ) ) {
							return array_map( $add, $item );
						}
						return is_string( $item ) ? addslashes( $item ) : $item;
					};
					return $add( $value );
				},
			)
		);

		Functions\when( 'get_post' )->justReturn( null );

		$saved = null;
		Functions\expect( 'wp_insert_post' )->once()->andReturnUsing(
			function ( $post ) use ( &$saved ) {
				$saved = $post;
				return 5;
			}
		);

		( new TableRepository() )->save_table(
			array(
				'title'   => 'A\\B',
				'source'  => array(
					'type' => 'all',
					'sort' => array(
						'orderBy' => 'meta_value',
						'order'   => 'sideways',
					),
				),
				'columns' => array( array( 'heading' => 'In\\Out' ) ),
			)
		);

		// wp_insert_post() strips one level of slashes again.
		$this->assertSame( 'A\\\\B', $saved['post_title'] );
		$this->assertSame( 'In\\\\Out', $saved['meta_input']['_productbay_columns'][0]['heading'] );
		$this->assertSame(
			array(
				'orderBy' => 'date',
				'order'   => 'DESC',
			),
			$saved['meta_input']['_productbay_source']['sort']
		);
	}

	public function test_ajax_response_uses_the_filtered_columns() {
		Functions\stubs(
			array(
				'get_option'                         => array(),
				'wp_parse_args'                      => function ( $args, $defaults ) {
					return array_merge( $defaults, $args );
				},
				'get_query_var'                      => 0,
				'wc_get_product_visibility_term_ids' => array(),
			)
		);

		$columns = array( array( 'type' => 'name' ), array( 'type' => 'sku' ) );
		Filters\expectApplied( 'productbay_table_columns' )->once()->with( $columns, 9 )->andReturn( array( $columns[0] ) );

		$response = ( new TableRenderer( new TableRepository() ) )->render_ajax_response(
			array(
				'id'      => 9,
				'columns' => $columns,
			),
			array()
		);

		// One filtered column plus the select column.
		$this->assertStringContainsString( 'colspan="2"', $response['html'] );
	}

	public function date_cases() {
		return array(
			'default'   => array( array(), 'published' ),
			'published' => array( array( 'dateType' => 'published' ), 'published' ),
			'modified'  => array( array( 'dateType' => 'modified' ), 'modified' ),
		);
	}

	/**
	 * @dataProvider date_cases
	 */
	public function test_date_column( $settings, $expected ) {
		Functions\when( 'get_option' )->justReturn( 'Y-m-d' );

		$date = function ( $text ) {
			$object = Mockery::mock();
			$object->shouldReceive( 'date_i18n' )->andReturn( $text );
			return $object;
		};

		$product = Mockery::mock();
		$product->shouldReceive( 'get_date_created' )->andReturn( $date( 'published' ) );
		$product->shouldReceive( 'get_date_modified' )->andReturn( $date( 'modified' ) );

		$render = new \ReflectionMethod( TableRenderer::class, 'render_cell' );
		$render->setAccessible( true );

		$this->expectOutputString( $expected );
		$render->invoke(
			new TableRenderer( new TableRepository() ),
			array(
				'type'     => 'date',
				'settings' => $settings,
			),
			$product
		);
	}

	public function test_sku_search_is_done_by_woocommerce() {
		Functions\stubs(
			array(
				'sanitize_text_field',
				'wp_get_attachment_image_url' => false,
			)
		);

		$request = Mockery::mock( Request::class );
		$params  = array(
			'sku'   => 'B-10',
			'limit' => 20,
			'page'  => 2,
		);
		$request->shouldReceive( 'get' )->andReturnUsing(
			function ( $key, $fallback = null ) use ( $params ) {
				return $params[ $key ] ?? $fallback;
			}
		);

		$product = Mockery::mock();
		$product->shouldReceive( 'get_id' )->andReturn( 1 );
		$product->shouldReceive( 'get_name' )->andReturn( 'Bolt' );
		$product->shouldReceive( 'get_sku' )->andReturn( 'AB-100' );
		$product->shouldReceive( 'get_price_html' )->andReturn( '' );
		$product->shouldReceive( 'get_image_id' )->andReturn( 0 );

		$args = null;
		Functions\expect( 'wc_get_products' )->once()->andReturnUsing(
			function ( $query_args ) use ( &$args, $product ) {
				$args = $query_args;
				return array( $product );
			}
		);

		$data = ( new ProductsController( $request ) )->index();

		$this->assertSame( 'B-10', $args['sku'] );
		$this->assertSame( 20, $args['limit'] );
		$this->assertSame( 2, $args['page'] );
		// A match in the middle of a SKU is kept, not filtered out again in PHP.
		$this->assertSame( 'AB-100', $data[0]['sku'] );
	}
}

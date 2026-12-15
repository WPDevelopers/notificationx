<?php
/**
 * The product list the block sidebar and the builder ask for
 * (`restResponse()`): a request for the full list carries `search_empty` and
 * no `inputValue`, and must not log a PHP warning.
 *
 * Neither WooCommerce nor FluentCart is loaded in this suite, so the lists come
 * from published posts of their product post types.
 *
 * @package NotificationX
 */

use NotificationX\Extensions\ExtensionFactory;

class Test_Product_List_Request extends WP_UnitTestCase {

	/** @var int[] Post type => published product ID. */
	private $published = array();

	public function set_up() {
		parent::set_up();
		foreach ( array( 'product', 'fluent-products' ) as $post_type ) {
			$this->published[ $post_type ] = self::factory()->post->create(
				array(
					'post_type'   => $post_type,
					'post_status' => 'publish',
					'post_title'  => 'Sample listed item',
				)
			);
			self::factory()->post->create(
				array(
					'post_type'   => $post_type,
					'post_status' => 'publish',
					'post_title'  => 'Other entry',
				)
			);
			self::factory()->post->create(
				array(
					'post_type'   => $post_type,
					'post_status' => 'draft',
					'post_title'  => 'Sample draft item',
				)
			);
		}
		wp_cache_flush();
	}

	public function extension_provider() {
		return array(
			'WooCommerce' => array( 'woocommerce', 'product' ),
			'FluentCart'  => array( 'fluentcart', 'fluent-products' ),
		);
	}

	private function extension( $key ) {
		$extension = ExtensionFactory::get_instance()->get( $key );
		$this->assertIsObject( $extension, "The $key extension is registered." );
		return $extension;
	}

	private function titles( $list ) {
		$this->assertIsArray( $list );
		$titles = wp_list_pluck( $list, 'label' );
		sort( $titles );
		return $titles;
	}

	/**
	 * @dataProvider extension_provider
	 */
	public function test_full_list_without_search_text_logs_no_warning( $key, $post_type ) {
		// The suite turns PHP warnings into errors, so a warning fails here.
		$list = $this->extension( $key )->restResponse( array( 'search_empty' => true ) );

		$this->assertSame( array( 'Other entry', 'Sample listed item' ), $this->titles( $list ) );
	}

	/**
	 * @dataProvider extension_provider
	 */
	public function test_empty_search_text_lists_every_published_product( $key, $post_type ) {
		$list = $this->extension( $key )->restResponse(
			array(
				'search_empty' => true,
				'inputValue'   => '',
			)
		);

		$this->assertSame( array( 'Other entry', 'Sample listed item' ), $this->titles( $list ) );
	}

	/**
	 * @dataProvider extension_provider
	 */
	public function test_search_text_filters_by_title( $key, $post_type ) {
		$list = $this->extension( $key )->restResponse( array( 'inputValue' => 'Sample' ) );

		$this->assertSame( array( 'Sample listed item' ), $this->titles( $list ) );
	}

	/**
	 * @dataProvider extension_provider
	 */
	public function test_no_search_text_and_no_full_list_request_returns_nothing( $key, $post_type ) {
		$this->assertSame( array(), $this->extension( $key )->restResponse( array() ) );
	}
}

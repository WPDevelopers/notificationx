<?php
/**
 * "Show Purchase Of" (#242, G-5.10): free filters entries by product only
 * for WooCommerce, WooCommerce Sales, SureCart and FluentCart. For EDD,
 * WooCommerce reviews, WooCommerce Sales reviews and ReviewX the filter is
 * NotificationX Pro's: without a Pro that answers `product_filter`, free
 * shows the field locked for those sources and hides its dependent fields
 * for them. Saved values are kept.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\GlobalFields;

class Test_Product_Filter_Lock extends WP_UnitTestCase {

	const PRO_SOURCES  = array( 'edd', 'woo_reviews', 'woocommerce_sales_reviews', 'reviewx' );
	const FREE_SOURCES = array( 'woocommerce', 'woocommerce_sales', 'surecart', 'fluentcart' );

	/**
	 * The Content section's fields, keyed by field key.
	 *
	 * @return array
	 */
	protected function content_fields() {
		$tabs = json_decode( wp_json_encode( GlobalFields::get_instance()->tabs()['tabs'] ), true );
		$found = $this->find_section( $tabs, 'content' );
		$this->assertNotNull( $found, 'Content section' );
		return $found['fields'];
	}

	protected function find_section( $node, $name ) {
		if ( ! is_array( $node ) ) {
			return null;
		}
		if ( isset( $node['name'], $node['type'], $node['fields'] ) && $name === $node['name'] && 'section' === $node['type'] ) {
			return $node;
		}
		foreach ( $node as $child ) {
			$hit = $this->find_section( $child, $name );
			if ( null !== $hit ) {
				return $hit;
			}
		}
		return null;
	}

	/**
	 * Every source named in a field's source rules.
	 *
	 * @param mixed $rules Rules as JSON arrays.
	 * @return string[]
	 */
	protected function sources( $rules ) {
		$out = array();
		if ( ! is_array( $rules ) ) {
			return $out;
		}
		if ( isset( $rules[0], $rules[1], $rules[2] ) && 'includes' === $rules[0] && 'source' === $rules[1] && is_array( $rules[2] ) ) {
			return $rules[2];
		}
		foreach ( $rules as $rule ) {
			$out = array_merge( $out, $this->sources( $rule ) );
		}
		return array_values( array_unique( $out ) );
	}

	public function test_free_alone_locks_the_field_for_the_pro_sources() {
		$fields = $this->content_fields();

		$open = $this->sources( $fields['product_control']['rules'] );
		foreach ( self::FREE_SOURCES as $source ) {
			$this->assertContains( $source, $open, "$source stays free" );
		}
		foreach ( self::PRO_SOURCES as $source ) {
			$this->assertNotContains( $source, $open, "$source is not offered unlocked" );
		}

		foreach ( array( 'product_control', 'product_exclude_by' ) as $key ) {
			$this->assertArrayHasKey( $key . '_pro_locked', $fields );
			$locked = $fields[ $key . '_pro_locked' ];
			$this->assertSame( $key, $locked['name'], 'Same setting, so the saved value shows' );
			$this->assertTrue( $locked['is_pro'] );
			$this->assertEqualsCanonicalizing( self::PRO_SOURCES, $this->sources( $locked['rules'] ) );
		}

		foreach ( array( 'category_list', 'product_list', 'exclude_categories', 'exclude_products' ) as $key ) {
			foreach ( self::PRO_SOURCES as $source ) {
				$this->assertNotContains( $source, $this->sources( $fields[ $key ]['rules'] ), "$key hidden for $source" );
			}
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_pro_that_answers_gets_the_field_unlocked_for_every_source() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'product_filter' === $feature ? true : $supported;
			},
			10,
			2
		);
		$fields = $this->content_fields();

		$this->assertArrayNotHasKey( 'product_control_pro_locked', $fields );
		foreach ( array_merge( self::FREE_SOURCES, self::PRO_SOURCES ) as $source ) {
			$this->assertContains( $source, $this->sources( $fields['product_control']['rules'] ), $source );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_older_pro_gets_the_field_disabled_for_the_pro_sources() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		$fields = $this->content_fields();

		$this->assertArrayHasKey( 'product_control_pro_locked', $fields );
		$this->assertTrue( $fields['product_control_pro_locked']['disable'] );
	}
}

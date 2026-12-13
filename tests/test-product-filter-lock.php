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

	/**
	 * Whether the rules hold a rule with this condition and field name.
	 *
	 * @param mixed  $rules     Rules as JSON arrays.
	 * @param string $condition Rule condition.
	 * @param string $name      Field name.
	 * @return bool
	 */
	protected function has_rule( $rules, $condition, $name ) {
		if ( ! is_array( $rules ) ) {
			return false;
		}
		if ( isset( $rules[0], $rules[1] ) && $condition === $rules[0] && $name === $rules[1] ) {
			return true;
		}
		foreach ( $rules as $rule ) {
			if ( $this->has_rule( $rule, $condition, $name ) ) {
				return true;
			}
		}
		return false;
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

		foreach ( array( 'product_exclude_by', 'category_list', 'product_list', 'exclude_categories', 'exclude_products' ) as $key ) {
			foreach ( self::PRO_SOURCES as $source ) {
				$this->assertNotContains( $source, $this->sources( $fields[ $key ]['rules'] ), "$key hidden for $source" );
				if ( isset( $fields[ $key ]['ajax']['rules'] ) ) {
					$this->assertNotContains( $source, $this->sources( $fields[ $key ]['ajax']['rules'] ), "$key ajax for $source" );
				}
			}
		}
		$this->assertContains( 'woocommerce', $this->sources( $fields['product_exclude_by']['rules'] ), 'Exclude By stays free for WooCommerce' );

		// The other conditions survive the rewrite.
		foreach ( array( 'category_list', 'product_list' ) as $key ) {
			$this->assertTrue( $this->has_rule( $fields[ $key ]['rules'], 'is', 'product_control' ), "$key still depends on product_control" );
		}
		foreach ( array( 'exclude_categories', 'exclude_products' ) as $key ) {
			$this->assertTrue( $this->has_rule( $fields[ $key ]['rules'], 'is', 'product_exclude_by' ), "$key still depends on product_exclude_by" );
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

		foreach ( array( 'product_control', 'product_exclude_by' ) as $key ) {
			$this->assertArrayNotHasKey( $key . '_pro_locked', $fields );
			foreach ( array_merge( self::FREE_SOURCES, self::PRO_SOURCES ) as $source ) {
				$this->assertContains( $source, $this->sources( $fields[ $key ]['rules'] ), "$key: $source" );
			}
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

		foreach ( array( 'product_control', 'product_exclude_by' ) as $key ) {
			$this->assertArrayHasKey( $key . '_pro_locked', $fields );
			$this->assertTrue( $fields[ $key . '_pro_locked' ]['disable'], $key );
		}
	}

	/**
	 * CT38: an older Pro still filters EDD and WooCommerce reviews, so their
	 * fields stay editable (the user can see and clear the filter). Only
	 * ReviewX and WooCommerce Sales reviews, which nothing filters then, get
	 * the disabled copies. Saved values are not touched.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_older_pro_keeps_edd_and_woo_reviews_editable() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}
		$fields   = $this->content_fields();
		$editable = array( 'edd', 'woo_reviews' );
		$locked   = array( 'woocommerce_sales_reviews', 'reviewx' );

		foreach ( array( 'product_control', 'product_exclude_by' ) as $key ) {
			$open = $this->sources( $fields[ $key ]['rules'] );
			foreach ( $editable as $source ) {
				$this->assertContains( $source, $open, "$key editable for $source" );
			}
			foreach ( $locked as $source ) {
				$this->assertNotContains( $source, $open, "$key not editable for $source" );
			}
			$this->assertEqualsCanonicalizing( $locked, $this->sources( $fields[ $key . '_pro_locked' ]['rules'] ), "$key locked copy" );
			$this->assertTrue( $fields[ $key . '_pro_locked' ]['disable'], "$key locked copy disabled" );
		}
		foreach ( array( 'category_list', 'product_list', 'exclude_categories', 'exclude_products' ) as $key ) {
			$dependent = $this->sources( $fields[ $key ]['rules'] );
			foreach ( $editable as $source ) {
				$this->assertContains( $source, $dependent, "$key shown for $source" );
			}
			foreach ( $locked as $source ) {
				$this->assertNotContains( $source, $dependent, "$key hidden for $source" );
			}
			if ( isset( $fields[ $key ]['ajax']['rules'] ) ) {
				foreach ( $editable as $source ) {
					$this->assertContains( $source, $this->sources( $fields[ $key ]['ajax']['rules'] ), "$key ajax for $source" );
				}
			}
		}
	}
}

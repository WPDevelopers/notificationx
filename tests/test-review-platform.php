<?php
/**
 * Review platform line: the `review_platform` setting, its builder field and
 * its server-side guard.
 *
 * WordPress.org reviews can choose WordPress.org; every other source never
 * sees the field and never sends a value to the frontend, unless an add-on
 * adds a platform for it (`nx_review_platforms`; NotificationX Pro: Google). The default, `none`, is filled on read for notifications saved
 * before the field existed, and nothing is written to them.
 *
 * @package Notificationx
 */

use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Core\QuickBuild;
use NotificationX\Core\ReviewPlatform;
use NotificationX\Core\Rules;
use NotificationX\Extensions\GlobalFields;
use NotificationX\FrontEnd\Preview;

class Test_Review_Platform extends WP_UnitTestCase {

	protected function content_fields() {
		$tabs = GlobalFields::get_instance()->tabs();
		return $tabs['tabs']['content_tab']['fields']['content']['fields'];
	}

	protected function field() {
		return $this->content_fields()['review_platform'];
	}

	/**
	 * Whether a field's rules let it show for a source: every rule on `source`
	 * must pass. Other rules (themes, types) are not part of these tests.
	 */
	protected function shows_for( $rules, $source ) {
		$rules = json_decode( wp_json_encode( $rules ), true );
		if ( empty( $rules ) ) {
			return true;
		}
		if ( is_string( $rules[0] ) && in_array( $rules[0], array( 'and', 'or' ), true ) ) {
			$operator = array_shift( $rules );
			$results  = array_map(
				function ( $rule ) use ( $source ) {
					return $this->shows_for( $rule, $source );
				},
				$rules
			);
			return 'and' === $operator ? ! in_array( false, $results, true ) : in_array( true, $results, true );
		}
		list( $condition, $key, $value ) = $rules;
		if ( 'source' !== $key ) {
			return true;
		}
		switch ( $condition ) {
			case 'includes':
				return in_array( $source, (array) $value, true );
			case '!includes':
				return ! in_array( $source, (array) $value, true );
			case 'is':
				return $source === $value;
			case '!is':
				return $source !== $value;
		}
		$this->fail( "unexpected rule $condition" );
	}

	protected function options_for( $source ) {
		$field = $this->field();
		$this->assertTrue( $this->shows_for( isset( $field['rules'] ) ? $field['rules'] : array(), $source ), "field for $source" );
		$values = array();
		foreach ( $field['options'] as $option ) {
			if ( $this->shows_for( isset( $option['rules'] ) ? $option['rules'] : array(), $source ) ) {
				$values[ $option['value'] ] = $option['label'];
			}
		}
		return $values;
	}

	// --- The builder field ------------------------------------------------------

	public function test_field_follows_the_notification_template_on_the_content_tab() {
		$fields = $this->content_fields();
		$field  = $this->field();

		$this->assertSame( 'review_platform', $field['name'] );
		$this->assertSame( 'select', $field['type'] );
		$this->assertSame( 'none', $field['default'] );
		$this->assertSame( 'Review Platform', $field['label'] );
		$this->assertSame( 'Adds a short line such as “on WordPress.org” to the card, away from the stars. None keeps the current look.', $field['help'] );

		// Right after the template, before the Advanced Template toggle.
		$this->assertGreaterThan( $fields['notification-template']['priority'], $field['priority'] );
		$this->assertLessThan( $fields['template_adv']['priority'], $field['priority'] );
		foreach ( $fields as $key => $other ) {
			if ( 'review_platform' !== $key && isset( $other['priority'] ) ) {
				$this->assertNotEquals( $field['priority'], $other['priority'], $key );
			}
		}

		// No Pro lock or badge on the field itself.
		$this->assertArrayNotHasKey( 'is_pro', $field );
	}

	public function test_each_source_sees_only_its_own_platform() {
		$this->assertSame( array( 'none' => 'None', 'wordpress_org' => 'WordPress.org' ), $this->options_for( 'wp_reviews' ) );
	}

	public function test_field_is_hidden_for_every_other_source() {
		$this->assertSame( array( 'wp_reviews' ), ReviewPlatform::sources() );

		$rules = $this->field()['rules'];
		foreach ( array( 'google_reviews', 'woo_reviews', 'woocommerce_sales_reviews', 'reviewx', 'freemius_reviews', 'zapier_reviews', 'bitintegrations_reviews', 'custom_notification', 'woocommerce', 'wp_comments' ) as $source ) {
			$this->assertFalse( $this->shows_for( $rules, $source ), $source );
		}
	}

	public function test_field_is_not_in_the_quick_builder() {
		$quick = QuickBuild::get_instance()->tabs( GlobalFields::get_instance()->tabs() );
		$this->assertNotContains( 'review_platform', $quick['show'] );
	}

	public function test_platform_names_are_brand_names() {
		$this->assertSame( array( 'wordpress_org' ), array_keys( ReviewPlatform::platforms() ) );
		$this->assertSame( 'WordPress.org', ReviewPlatform::PLATFORMS['wordpress_org']['name'] );
	}

	// --- Platforms from add-ons -------------------------------------------------

	protected function add_example_platform() {
		add_filter(
			'nx_review_platforms',
			function ( $platforms ) {
				$platforms['example'] = array( 'name' => 'Example', 'sources' => array( 'example_reviews' ) );
				return $platforms;
			}
		);
	}

	public function test_an_add_on_platform_is_offered_to_its_own_source() {
		$this->add_example_platform();
		$this->assertSame( array( 'wp_reviews', 'example_reviews' ), ReviewPlatform::sources() );
		$this->assertSame( array( 'none' => 'None', 'example' => 'Example' ), $this->options_for( 'example_reviews' ) );
		$this->assertSame( array( 'none' => 'None', 'wordpress_org' => 'WordPress.org' ), $this->options_for( 'wp_reviews' ) );

		$this->assertTrue( ReviewPlatform::is_allowed( 'example', 'example_reviews' ) );
		$this->assertFalse( ReviewPlatform::is_allowed( 'example', 'wp_reviews' ) );

		ReviewPlatform::get_instance()->preview_filters();
		$this->assertSame( 10, has_filter( 'nx_preview_settings_example_reviews', array( ReviewPlatform::class, 'normalize' ) ) );
	}

	public function test_an_add_on_cannot_change_a_built_in_platform_or_add_a_broken_one() {
		add_filter(
			'nx_review_platforms',
			function () {
				return array(
					'wordpress_org' => array( 'name' => 'Changed', 'sources' => array( 'woo_reviews' ) ),
					'none'          => array( 'name' => 'None', 'sources' => array( 'wp_reviews' ) ),
					'no_name'       => array( 'sources' => array( 'woo_reviews' ) ),
					'no_sources'    => array( 'name' => 'X' ),
					'bad_sources'   => array( 'name' => 'X', 'sources' => array( 1, array() ) ),
					'Bad Id"'       => array( 'name' => 'X', 'sources' => array( 'woo_reviews' ) ),
					'text'          => 'x',
					3               => array( 'name' => 'X', 'sources' => array( 'woo_reviews' ) ),
				);
			}
		);
		$this->assertSame( ReviewPlatform::PLATFORMS, ReviewPlatform::platforms() );
	}

	public function test_a_filter_that_returns_no_list_keeps_the_built_in_platforms() {
		add_filter( 'nx_review_platforms', '__return_null' );
		$this->assertSame( ReviewPlatform::PLATFORMS, ReviewPlatform::platforms() );
	}

	// --- The guard --------------------------------------------------------------

	public function test_normalize_leaves_settings_without_the_key_untouched() {
		$settings = array( 'source' => 'wp_reviews', 'themes' => 'reviews_reviewed' );
		$this->assertSame( $settings, ReviewPlatform::normalize( $settings ) );
		$this->assertSame( 'not an array', ReviewPlatform::normalize( 'not an array' ) );
		$this->assertNull( ReviewPlatform::normalize( null ) );
	}

	public function test_normalize_table() {
		$keep = array(
			array( 'wp_reviews', 'wordpress_org' ),
		);
		foreach ( $keep as list( $source, $platform ) ) {
			$out = ReviewPlatform::normalize( array( 'source' => $source, 'review_platform' => $platform ) );
			$this->assertSame( $platform, $out['review_platform'], "$source $platform" );
		}

		$drop = array(
			array( 'wp_reviews', 'none' ),
			array( 'wp_reviews', 'google' ),
			array( 'google_reviews', 'google' ),
			array( 'google_reviews', 'wordpress_org' ),
			array( 'woo_reviews', 'google' ),
			array( 'reviewx', 'wordpress_org' ),
			array( 'zapier_reviews', 'google' ),
			array( 'freemius_reviews', 'wordpress_org' ),
			array( 'wp_reviews', 'facebook' ),
			array( 'wp_reviews', '' ),
			array( 'wp_reviews', 'WordPress_org' ),
			array( 'wp_reviews', array( 'wordpress_org' ) ),
			array( 'wp_reviews', 1 ),
			array( 'wp_reviews', null ),
			array( null, 'google' ),
			array( array( 'google_reviews' ), 'google' ),
		);
		foreach ( $drop as list( $source, $platform ) ) {
			$settings = array( 'review_platform' => $platform );
			if ( null !== $source ) {
				$settings['source'] = $source;
			}
			$this->assertArrayNotHasKey( 'review_platform', ReviewPlatform::normalize( $settings ), wp_json_encode( array( $source, $platform ) ) );
		}
	}

	public function test_filtered_post_applies_the_guard() {
		$this->assertSame( 10, has_filter( 'nx_filtered_post', array( ReviewPlatform::get_instance(), 'filtered_post' ) ) );

		$post = array( 'source' => 'wp_reviews', 'type' => 'reviews', 'review_platform' => 'wordpress_org' );
		$this->assertSame( 'wordpress_org', apply_filters( 'nx_filtered_post', $post, array() )['review_platform'] );

		$post['review_platform'] = 'none';
		$this->assertArrayNotHasKey( 'review_platform', apply_filters( 'nx_filtered_post', $post, array() ) );

		$post['source'] = 'woo_reviews';
		$post['review_platform'] = 'wordpress_org';
		$this->assertArrayNotHasKey( 'review_platform', apply_filters( 'nx_filtered_post', $post, array() ) );
	}

	/**
	 * A notification saved before the field existed reads as `none`, sends
	 * nothing to the frontend, and its row is never written.
	 */
	public function test_existing_notification_reads_none_and_is_never_written() {
		// No HTTP from any source while saving.
		add_filter(
			'pre_http_request',
			function () {
				return new WP_Error( 'http_blocked', 'no HTTP in this test' );
			}
		);
		$saved = PostType::get_instance()->save_post(
			array(
				'type'    => 'conversions',
				'source'  => 'woocommerce',
				'themes'  => 'conversions_theme-one',
				'enabled' => true,
				'title'   => 'review platform: existing notification',
			)
		);
		$nx_id = (int) $saved['nx_id'];

		$row_before = Database::get_instance()->get_post( Database::$table_posts, $nx_id, 'data, updated_at' );
		$this->assertArrayNotHasKey( 'review_platform', (array) $row_before['data'] );

		$post = PostType::get_instance()->get_post( $nx_id );
		$this->assertSame( 'none', $post['review_platform'] );
		$this->assertArrayNotHasKey( 'review_platform', apply_filters( 'nx_filtered_post', $post, array() ) );

		$this->assertSame( $row_before, Database::get_instance()->get_post( Database::$table_posts, $nx_id, 'data, updated_at' ) );
	}

	// --- The builder preview ----------------------------------------------------

	public function test_preview_filter_is_registered_for_the_source() {
		$this->assertSame( 10, has_filter( 'nx_preview_settings_wp_reviews', array( ReviewPlatform::class, 'normalize' ) ) );
		$this->assertFalse( has_filter( 'nx_preview_settings_woo_reviews', array( ReviewPlatform::class, 'normalize' ) ) );
	}

	public function test_preview_applies_the_guard() {
		$preview = array(
			'type'            => 'reviews',
			'source'          => 'wp_reviews',
			'themes'          => 'reviews_reviewed',
			'global_queue'    => false,
			'review_platform' => 'wordpress_org',
		);
		$this->assertSame( 'wordpress_org', Preview::get_instance()->preview_settings( $preview )['review_platform'] );

		$preview['review_platform'] = 'google';
		$this->assertArrayNotHasKey( 'review_platform', Preview::get_instance()->preview_settings( $preview ) );
	}
}

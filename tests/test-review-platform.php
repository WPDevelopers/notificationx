<?php
/**
 * Review platform line: the `review_platform` setting, its builder field and
 * its server-side guard.
 *
 * WordPress.org reviews can choose WordPress.org, Google Reviews can choose
 * Google; every other source never sees the field and never sends a value to
 * the frontend. The default, `none`, is filled on read for notifications saved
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
		$this->assertSame( 'Adds a short line such as “on Google” to the card, away from the stars. None keeps the current look.', $field['help'] );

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
		$this->assertSame( array( 'none' => 'None', 'google' => 'Google' ), $this->options_for( 'google_reviews' ) );
	}

	public function test_field_is_hidden_for_every_other_source() {
		$this->assertSame( array( 'wp_reviews', 'google_reviews' ), ReviewPlatform::sources() );

		$rules = $this->field()['rules'];
		foreach ( array( 'woo_reviews', 'woocommerce_sales_reviews', 'reviewx', 'freemius_reviews', 'zapier_reviews', 'bitintegrations_reviews', 'custom_notification', 'woocommerce', 'wp_comments' ) as $source ) {
			$this->assertFalse( $this->shows_for( $rules, $source ), $source );
		}
	}

	public function test_field_is_not_in_the_quick_builder() {
		$quick = QuickBuild::get_instance()->tabs( GlobalFields::get_instance()->tabs() );
		$this->assertNotContains( 'review_platform', $quick['show'] );
	}

	public function test_platform_names_are_brand_names() {
		$this->assertSame( array( 'wordpress_org', 'google' ), array_keys( ReviewPlatform::PLATFORMS ) );
		$this->assertSame( 'WordPress.org', ReviewPlatform::PLATFORMS['wordpress_org']['name'] );
		$this->assertSame( 'Google', ReviewPlatform::PLATFORMS['google']['name'] );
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
			array( 'google_reviews', 'google' ),
		);
		foreach ( $keep as list( $source, $platform ) ) {
			$out = ReviewPlatform::normalize( array( 'source' => $source, 'review_platform' => $platform ) );
			$this->assertSame( $platform, $out['review_platform'], "$source $platform" );
		}

		$drop = array(
			array( 'wp_reviews', 'none' ),
			array( 'wp_reviews', 'google' ),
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

	/**
	 * The card leaves "on Google" out next to the stars (frontend); the server
	 * keeps the saved value on every Google layout, so a theme change brings
	 * the line back without saving again.
	 */
	public function test_google_is_kept_on_every_google_layout() {
		$themes = array( 'total-rated', 'reviewed', 'review-comment', 'review-comment-2', 'review-comment-3', 'maps_theme', 'vc-scorecard', 'vc-ratings' );
		foreach ( $themes as $theme ) {
			$post = array( 'source' => 'google_reviews', 'type' => 'reviews', 'themes' => "google_reviews_{$theme}", 'review_platform' => 'google' );
			$this->assertSame( 'google', apply_filters( 'nx_filtered_post', $post, array() )['review_platform'], $theme );
		}
	}

	public function test_filtered_post_applies_the_guard() {
		$this->assertSame( 10, has_filter( 'nx_filtered_post', array( ReviewPlatform::get_instance(), 'filtered_post' ) ) );

		$post = array( 'source' => 'google_reviews', 'type' => 'reviews', 'review_platform' => 'google' );
		$this->assertSame( 'google', apply_filters( 'nx_filtered_post', $post, array() )['review_platform'] );

		$post['review_platform'] = 'none';
		$this->assertArrayNotHasKey( 'review_platform', apply_filters( 'nx_filtered_post', $post, array() ) );

		$post['source'] = 'woo_reviews';
		$post['review_platform'] = 'google';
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

	public function test_preview_filters_are_registered_for_both_sources() {
		foreach ( array( 'wp_reviews', 'google_reviews' ) as $source ) {
			$this->assertSame( 10, has_filter( "nx_preview_settings_{$source}", array( ReviewPlatform::class, 'normalize' ) ), $source );
		}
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

		$preview['source']          = 'google_reviews';
		$preview['themes']          = 'google_reviews_reviewed';
		$preview['review_platform'] = 'google';
		$this->assertSame( 'google', Preview::get_instance()->preview_settings( $preview )['review_platform'] );
	}

	// --- Strings ----------------------------------------------------------------

	public function test_new_strings_are_in_the_pot() {
		$pot = file_get_contents( dirname( __DIR__ ) . '/languages/notificationx.pot' );
		$this->assertStringContainsString( "\nmsgid \"Review Platform\"\n", $pot );
		$this->assertStringContainsString( "\nmsgid \"Adds a short line such as “on Google” to the card, away from the stars. None keeps the current look.\"\n", $pot );
		$this->assertMatchesRegularExpression( '/#\. translators: %s: review platform name, e\.g\. Google\n(#: [^\n]+\n)+(#, js-format\n)?msgctxt "review platform: on Google"\nmsgid "on %s"\n/', $pot );
	}
}

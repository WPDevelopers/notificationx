<?php
/**
 * Coupon and countdown settings of a Notification Bar built with Elementor or
 * Gutenberg.
 *
 * Such a bar prints only its own design. The builder leaves out the settings
 * that nothing shows there, and says what "Enable Countdown" does.
 *
 * The builder rules are pinned in tests/js/fixtures/bar-custom-design-rules.json,
 * which tests/js/frontend/bar-custom-design-rules.test.js evaluates with
 * quickbuilder's own rule engine.
 *
 * @package Notificationx
 */

use NotificationX\Core\PostType;
use NotificationX\Extensions\PressBar\PressBar;

class Test_Bar_Custom_Design_Fields extends WP_UnitTestCase {

	/**
	 * The bar's own content fields.
	 *
	 * @return array
	 */
	protected function fields() {
		return PressBar::get_instance()->content_fields(
			array(
				'content'     => array(
					'fields' => array(
						'template_adv'      => array(),
						'advanced_template' => array(),
						'random_order'      => array(),
					),
				),
				'utm_options' => array(),
			)
		);
	}

	public function test_rules_match_the_shared_fixture() {
		$expected  = json_decode( file_get_contents( __DIR__ . '/js/fixtures/bar-custom-design-rules.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test fixture.
		$fields    = $this->fields();
		$countdown = $fields['countdown_timer'];
		$rules     = array(
			'bar_coupon'                   => $fields['bar_coupon']['rules'],
			'countdown_timer'              => $countdown['rules'],
			'countdown_custom_design_note' => $countdown['fields']['countdown_custom_design_note']['rules'],
			'countdown_text'               => $countdown['fields']['countdown_text']['rules'],
			'countdown_end_date'           => $countdown['fields']['countdown_end_date']['rules'],
		);
		unset( $expected['_comment'] );
		$this->assertSame( wp_json_encode( $expected ), wp_json_encode( $rules ) );
	}

	/**
	 * These decide when a bar closes, with any design.
	 */
	public function test_the_settings_that_close_the_bar_have_no_design_rule() {
		$fields = $this->fields()['countdown_timer']['fields'];
		foreach ( array( 'enable_countdown', 'evergreen_timer', 'countdown_start_date', 'countdown_end_date', 'close_forever', 'close_after_expire' ) as $name ) {
			$this->assertArrayHasKey( $name, $fields );
			$this->assertStringNotContainsString( 'elementor_id', (string) wp_json_encode( $fields[ $name ]['rules'] ?? array() ), $name );
		}
	}

	public function test_the_note_follows_enable_countdown() {
		$names = array_keys( $this->fields()['countdown_timer']['fields'] );
		$this->assertSame( array( 'enable_countdown', 'countdown_custom_design_note' ), array_slice( $names, 0, 2 ) );
	}

	/**
	 * A bar saved before this change keeps its values.
	 */
	public function test_saved_values_are_kept() {
		$saved = PostType::get_instance()->save_post(
			array(
				'type'             => 'notification_bar',
				'source'           => 'press_bar',
				'themes'           => 'press_bar_theme-one',
				'title'            => 'custom design',
				'enabled'          => true,
				'gutenberg_id'     => 87,
				'enable_countdown' => true,
				'countdown_text'   => 'Hurry',
				'enable_coupon'    => true,
				'coupon_code'      => 'KEEP10',
			)
		);
		$post  = PostType::get_instance()->get_post( (int) $saved['nx_id'] );
		$this->assertSame( 'Hurry', $post['countdown_text'] );
		$this->assertSame( 'KEEP10', $post['coupon_code'] );
		$this->assertNotEmpty( $post['enable_coupon'] );
		$this->assertNotEmpty( $post['enable_countdown'] );
	}
}

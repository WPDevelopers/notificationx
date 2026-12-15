<?php
/**
 * Cookie Notice "Custom Logo": a NotificationX Pro feature.
 *
 * Free keeps the field (locked without Pro) and its default behaviour: every
 * Cookie Notice shows the bundled cookie image. It asks Pro for the saved logo
 * through `nx_gdpr_custom_logo`. Without Pro the saved value is kept but not
 * used. With a Pro that does not answer the `gdpr_custom_logo` key (an older
 * Pro) the field is hidden.
 *
 * See docs/architecture/pro-free-relationship.md.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\GDPR\GDPR_Notification;
use NotificationX\Extensions\GlobalFields;

/**
 * @group gdpr-custom-logo
 */
class Test_Gdpr_Custom_Logo extends WP_UnitTestCase {

	const CUSTOM = array(
		'url'   => 'https://example.com/uploads/brand.png',
		'title' => 'Brand',
	);

	public function set_up() {
		parent::set_up();
		// Registers the extension's filters (the Cookie Notice module).
		GDPR_Notification::get_instance();
	}

	/**
	 * A Cookie Notice's settings with a saved Custom Logo.
	 *
	 * @param mixed $logo Saved logo.
	 * @return array
	 */
	protected function notice( $logo = self::CUSTOM ) {
		return array(
			'nx_id'            => 7,
			'source'           => 'gdpr_notification',
			'type'             => 'gdpr',
			'themes'           => 'gdpr_theme-light-one',
			'gdpr_custom_logo' => $logo,
		);
	}

	/**
	 * The settings the browser gets for a published notification.
	 *
	 * @param array $settings Notification settings.
	 * @return array
	 */
	protected function frontend( $settings ) {
		return apply_filters( 'nx_filtered_post', $settings, array() );
	}

	protected function default_url() {
		return NOTIFICATIONX_PUBLIC_URL . 'image/gdpr/cookie-image.png';
	}

	/**
	 * Stand-in for Pro's answer: the saved logo.
	 */
	public function pro_stand_in( $logo, $settings ) {
		return array_key_exists( 'gdpr_custom_logo', $settings ) ? $settings['gdpr_custom_logo'] : $logo;
	}

	public function test_free_alone_shows_the_default_cookie_image() {
		$settings = $this->frontend( $this->notice() );

		$this->assertSame( array( 'url' => $this->default_url() ), $settings['gdpr_custom_logo'] );
	}

	public function test_free_alone_preview_shows_the_default_cookie_image() {
		$settings = apply_filters( 'nx_preview_settings_gdpr_notification', $this->notice() );

		$this->assertSame( array( 'url' => $this->default_url() ), $settings['gdpr_custom_logo'] );
	}

	public function test_a_notice_with_the_default_looks_as_before() {
		foreach ( array( array( 'url' => $this->default_url() ), array( 'url' => GDPR_Notification::REMOTE_DEFAULT_LOGO ) ) as $saved ) {
			$settings = $this->frontend( $this->notice( $saved ) );
			$this->assertSame( $this->default_url(), $settings['gdpr_custom_logo']['url'] );
		}
	}

	public function test_the_saved_logo_is_kept_in_the_notification() {
		$notice = $this->notice();
		$this->frontend( $notice );

		$this->assertSame( self::CUSTOM, $notice['gdpr_custom_logo'], 'Only the copy for the browser changes.' );
	}

	public function test_pro_supplies_the_saved_logo() {
		add_filter( 'nx_gdpr_custom_logo', array( $this, 'pro_stand_in' ), 10, 2 );

		$this->assertSame( self::CUSTOM, $this->frontend( $this->notice() )['gdpr_custom_logo'] );
		$this->assertSame( self::CUSTOM, apply_filters( 'nx_preview_settings_gdpr_notification', $this->notice() )['gdpr_custom_logo'] );
		$this->assertSame( '', $this->frontend( $this->notice( '' ) )['gdpr_custom_logo'], 'A logo removed in Pro stays removed.' );
	}

	public function test_with_pro_the_old_remote_default_is_still_served_locally() {
		add_filter( 'nx_gdpr_custom_logo', array( $this, 'pro_stand_in' ), 10, 2 );
		$settings = $this->frontend( $this->notice( array( 'url' => GDPR_Notification::REMOTE_DEFAULT_LOGO, 'title' => 'cookie' ) ) );

		$this->assertSame( $this->default_url(), $settings['gdpr_custom_logo']['url'] );
	}

	public function test_the_filter_gets_the_default_and_the_settings() {
		$seen = null;
		add_filter(
			'nx_gdpr_custom_logo',
			function ( $logo, $settings ) use ( &$seen ) {
				$seen = array( $logo, $settings['nx_id'] );
				return $logo;
			},
			10,
			2
		);
		$this->frontend( $this->notice() );

		$this->assertSame( array( array( 'url' => $this->default_url() ), 7 ), $seen );
	}

	public function test_other_sources_are_left_alone() {
		$settings = $this->notice();
		$settings['source'] = 'popup_notification';

		$this->assertSame( self::CUSTOM, $this->frontend( $settings )['gdpr_custom_logo'] );
	}

	public function test_free_default_equals_the_field_default() {
		$field = $this->field();

		$this->assertNotNull( $field );
		$this->assertSame( array( 'url' => $this->default_url() ), $field['default'] );
	}

	/**
	 * The Custom Logo field definition, or null.
	 *
	 * @return array|null
	 */
	protected function field() {
		$tabs = json_decode( wp_json_encode( GlobalFields::get_instance()->tabs()['tabs'] ), true );
		return $this->find( $tabs );
	}

	protected function find( $node ) {
		if ( ! is_array( $node ) ) {
			return null;
		}
		if ( isset( $node['name'], $node['type'] ) && 'gdpr_custom_logo' === $node['name'] && 'media' === $node['type'] ) {
			return $node;
		}
		foreach ( $node as $child ) {
			$found = $this->find( $child );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	public function test_free_alone_shows_the_field_locked() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$field = $this->field();

		$this->assertNotNull( $field, 'The field is still offered (locked).' );
		$this->assertTrue( $field['is_pro'] );
	}

	/**
	 * A Pro that does not answer `gdpr_custom_logo` (an older Pro) gets no
	 * Custom Logo field; a Pro that answers gets it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_field_follows_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$this->assertNull( $this->field(), 'Older Pro: no Custom Logo field.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'gdpr_custom_logo' === $feature ? true : $supported;
			},
			10,
			2
		);
		$this->assertNotNull( $this->field(), 'Pro that shows the logo: field shown.' );
	}
}

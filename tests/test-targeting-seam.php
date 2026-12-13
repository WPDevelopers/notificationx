<?php
/**
 * Country and user-role targeting moved to Pro (#242, G-2).
 *
 * Free registers the Targeting section, locked without NotificationX Pro, and
 * keeps the saved values, but no longer applies them or looks the visitor's
 * country up: Pro's Targeting class (free's mirror) does.
 *
 * @package NotificationX
 */

use NotificationX\Core\Targeting;

class Test_Targeting_Seam extends WP_UnitTestCase {

	protected $requests = array();

	public function set_up() {
		parent::set_up();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		unset( $_SERVER['REMOTE_ADDR'] );
		parent::tear_down();
	}

	public function record_request( $pre, $args, $url ) {
		$this->requests[] = $url;
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"country":"BD"}' );
	}

	protected function targeted() {
		return array(
			'nx_id'                => 4246,
			'source'               => 'press_bar',
			'country_targeting'    => array( array( 'value' => 'bd', 'label' => 'Bangladesh' ) ),
			'targeting_user_roles' => array( 'editor' ),
		);
	}

	public function test_free_alone_shows_a_targeted_notification_to_everyone() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		wp_set_current_user( 0 );

		$this->assertFalse( (bool) apply_filters( 'nx_show_on_exclude', false, $this->targeted() ) );
		$this->assertSame( array(), $this->requests, 'No country lookup without Pro.' );
	}

	public function test_free_does_not_hook_or_have_the_check() {
		$targeting = Targeting::get_instance();

		$this->assertFalse( method_exists( $targeting, 'show_on_exclude' ) );
		$this->assertFalse( has_filter( 'nx_show_on_exclude', array( $targeting, 'show_on_exclude' ) ) );
		$this->assertSame( 20, has_filter( 'nx_customize_fields', array( $targeting, 'add_targeting_fields' ) ), 'The fields are still registered.' );
	}

	public function test_the_fields_stay_locked_with_their_saved_shape() {
		$fields = Targeting::get_instance()->add_targeting_fields( array() );

		$this->assertTrue( $fields['targeting']['fields']['country_targeting']['is_pro'] );
		$this->assertTrue( $fields['targeting']['fields']['targeting_user_roles']['is_pro'] );
		$this->assertSame( array( 'all_users' ), $fields['targeting']['fields']['targeting_user_roles']['default'] );
	}

	public function test_the_country_search_for_the_field_still_works() {
		$found = Targeting::restResponse( array( 'inputValue' => 'Bangla' ) );

		$this->assertNotEmpty( $found );
		$this->assertSame( array(), $this->requests, 'The country list is local.' );
	}

	/**
	 * D5: a Pro that does not answer `targeting` (an older Pro) gets no
	 * Targeting section; a Pro that answers gets it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_section_follows_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$this->assertArrayNotHasKey( 'targeting', Targeting::get_instance()->add_targeting_fields( array() ), 'Older Pro: no section.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'targeting' === $feature ? true : $supported;
			},
			10,
			2
		);
		$this->assertArrayHasKey( 'targeting', Targeting::get_instance()->add_targeting_fields( array() ), 'Pro that applies it: section shown.' );
	}
}

<?php
/**
 * Notification Bar Schedule fields (#242, G-5.4): free keeps the fields and
 * their saved values but shows them locked without NotificationX Pro.
 *
 * @package Notificationx
 */

use NotificationX\Extensions\GlobalFields;

class Test_Bar_Schedule_Fields extends WP_UnitTestCase {

	const SCHEDULE_FIELDS = array( 'schedule_type', 'daily_from_time', 'daily_to_time', 'weekly_days', 'weekly_from_time', 'weekly_to_time', 'custom_schedule', 'custom_from_time', 'custom_to_time' );

	/**
	 * The Schedule section definition, or null.
	 *
	 * @return array|null
	 */
	protected function schedule_section() {
		$tabs = json_decode( wp_json_encode( GlobalFields::get_instance()->tabs()['tabs'] ), true );
		return $this->find( $tabs );
	}

	protected function find( $node ) {
		if ( ! is_array( $node ) ) {
			return null;
		}
		if ( isset( $node['name'], $node['type'] ) && 'schedule' === $node['name'] && 'section' === $node['type'] ) {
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

	public function test_free_alone_shows_the_schedule_locked() {
		$this->assertFalse( class_exists( '\NotificationXPro\NotificationX' ) );
		$section = $this->schedule_section();

		$this->assertNotNull( $section, 'The Schedule section is still offered (locked).' );
		$this->assertTrue( $section['is_pro'] );
		$names = array_column( array_values( $section['fields'] ), 'name' );
		foreach ( self::SCHEDULE_FIELDS as $name ) {
			$this->assertContains( $name, $names );
		}
		foreach ( $section['fields'] as $field ) {
			$this->assertTrue( ! empty( $field['is_pro'] ), $field['name'] . ' is locked' );
		}
	}

	/**
	 * D5: a Pro that does not answer `bar_schedule` (an older Pro) gets no
	 * Schedule fields; a Pro that answers gets them.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_with_pro_the_fields_follow_its_answer() {
		if ( ! class_exists( '\NotificationXPro\NotificationX' ) ) {
			eval( 'namespace NotificationXPro; class NotificationX {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test double for the Pro main class.
		}

		$this->assertNull( $this->schedule_section(), 'Older Pro: no Schedule fields.' );

		add_filter(
			'nx_pro_supports',
			function ( $supported, $feature ) {
				return 'bar_schedule' === $feature ? true : $supported;
			},
			10,
			2
		);
		$this->assertNotNull( $this->schedule_section(), 'Pro that checks the schedule: fields shown.' );
	}
}

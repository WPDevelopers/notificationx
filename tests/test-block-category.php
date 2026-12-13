<?php
/**
 * The NotificationX blocks have a category (#198).
 *
 * Older block editors refuse to register a block type without a category
 * ("must have a category"), so the blocks could not be inserted there.
 *
 * @package NotificationX
 */

class Test_Block_Category extends WP_UnitTestCase {

	public function block_names() {
		return array(
			'main block'   => array( 'notificationx-pro/notificationx' ),
			'render block' => array( 'notificationx-pro/notificationx-render' ),
		);
	}

	/**
	 * @dataProvider block_names
	 */
	public function test_the_block_is_registered_with_the_widgets_category( $name ) {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$this->assertNotNull( $type, "$name is registered." );
		$this->assertSame( 'widgets', $type->category );
	}
}

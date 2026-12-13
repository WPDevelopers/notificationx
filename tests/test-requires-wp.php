<?php
/**
 * The declared minimum WordPress version (#198).
 *
 * The NotificationX block's editor code uses useBlockProps() and block API
 * version 2, which older block editors don't have. README.txt and the plugin
 * header declare the same minimum, so WordPress refuses activation on older
 * versions instead of loading a block that can't work there.
 *
 * @package NotificationX
 */

class Test_Requires_Wp extends WP_UnitTestCase {

	const REQUIRES_WP = '5.6';

	public function test_readme_and_plugin_header_declare_the_minimum_wordpress() {
		$dir    = dirname( __DIR__ );
		$readme = file_get_contents( $dir . '/README.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
		$this->assertSame( 1, preg_match( '/^Requires at least:\s*(\S+)\s*$/mi', $readme, $m ), 'README.txt declares "Requires at least".' );

		$header = get_file_data( $dir . '/notificationx.php', array( 'RequiresWP' => 'Requires at least' ) );

		$this->assertSame( self::REQUIRES_WP, $m[1], 'README.txt' );
		$this->assertSame( self::REQUIRES_WP, $header['RequiresWP'], 'notificationx.php header' );
	}
}

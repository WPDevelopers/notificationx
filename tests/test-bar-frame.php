<?php
/**
 * The page that shows only a custom bar's design, which a Cross Domain Notice
 * site puts in a frame (PressBar::bar_frame_url(), bar_frame_setup()).
 *
 * @package NotificationX
 */

use NotificationX\Core\PostType;
use NotificationX\Extensions\PressBar\PressBar;
use NotificationX\FrontEnd\FrontEnd;

class Test_Bar_Frame extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Pro has Cross Domain Notice; this suite also runs without it.
		add_filter( 'nx_bar_frame_available', '__return_true' );
	}

	public function tear_down() {
		remove_all_filters( 'nx_bar_frame_available' );
		unset( $_GET['nx_bar_frame'] );
		remove_filter( 'template_include', array( PressBar::get_instance(), 'bar_frame_template' ), 999 );
		remove_filter( 'nx_before_enqueue_scripts', array( PressBar::get_instance(), 'bar_frame_no_notifications' ), 99 );
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		parent::tear_down();
	}

	private function design( $args = array() ) {
		return self::factory()->post->create( array_merge( array(
			'post_type'    => 'nx_bar_eb',
			'post_title'   => 'Design',
			'post_content' => '<!-- wp:paragraph --><p>Summer sale</p><!-- /wp:paragraph -->',
		), $args ) );
	}

	private function bar( $data ) {
		$saved = PostType::get_instance()->save_post( array_merge( array(
			'enabled' => true,
			'title'   => 'Bar',
			'type'    => 'notification_bar',
			'source'  => 'press_bar',
			'themes'  => 'press_bar_theme-one',
		), $data ) );
		return (int) $saved['nx_id'];
	}

	private function visit( $post_id, $frame = true ) {
		$url = get_permalink( $post_id );
		$this->go_to( $frame ? add_query_arg( 'nx_bar_frame', '1', $url ) : $url );
	}

	private function is_frame() {
		return PressBar::get_instance()->bar_frame_template() === apply_filters( 'template_include', 'theme.php' );
	}

	public function test_a_published_design_has_an_address() {
		$id  = $this->design();
		$url = PressBar::get_instance()->bar_frame_url( array( 'gutenberg_id' => $id ) );
		$this->assertSame( add_query_arg( 'nx_bar_frame', '1', get_permalink( $id ) ), $url );
	}

	public function test_other_posts_have_no_address() {
		$bar = PressBar::get_instance();
		$this->assertSame( '', $bar->bar_frame_url( array() ) );
		$this->assertSame( '', $bar->bar_frame_url( array( 'gutenberg_id' => 987654 ) ) );
		$this->assertSame( '', $bar->bar_frame_url( array( 'gutenberg_id' => $this->design( array( 'post_status' => 'draft' ) ) ) ) );
		$this->assertSame( '', $bar->bar_frame_url( array( 'gutenberg_id' => $this->design( array( 'post_password' => 'x' ) ) ) ) );
		$this->assertSame( '', $bar->bar_frame_url( array( 'gutenberg_id' => $this->design( array( 'post_type' => 'post' ) ) ) ) );
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			$this->assertSame( '', $bar->bar_frame_url( array( 'elementor_id' => $this->design( array( 'post_type' => 'nx_bar' ) ) ) ) );
		}
	}

	public function test_the_notice_response_has_the_address_only_when_asked() {
		$id    = $this->design();
		$nx_id = $this->bar( array( 'gutenberg_id' => $id, 'is_gutenberg' => true ) );
		$plain = $this->bar( array( 'press_content' => 'Hello' ) );
		$ask   = array( 'pressbar' => array( $nx_id, $plain ) );

		$own = FrontEnd::get_instance()->get_notifications_data( $ask );
		$this->assertArrayNotHasKey( 'bar_frame_url', $own['pressbar'][ $nx_id ]['post'] );
		$this->assertArrayNotHasKey( 'bar_frame_url', FrontEnd::get_instance()->get_notifications_data( $ask + array( 'bar_frame' => 'false' ) )['pressbar'][ $nx_id ]['post'] );

		$other = FrontEnd::get_instance()->get_notifications_data( $ask + array( 'bar_frame' => true ) );
		$this->assertStringContainsString( 'nx_bar_frame=1', $other['pressbar'][ $nx_id ]['post']['bar_frame_url'] );
		$this->assertSame( '', $other['pressbar'][ $plain ]['post']['bar_frame_url'] );
		$this->assertStringContainsString( 'Summer sale', $other['pressbar'][ $nx_id ]['content'] );
	}

	public function test_only_a_design_page_with_the_flag_becomes_the_frame() {
		$id = $this->design();
		$this->bar( array( 'gutenberg_id' => $id, 'is_gutenberg' => true ) );
		$this->visit( $id );
		$this->assertTrue( $this->is_frame() );
		$this->assertSame( array( 'total' => 0 ), apply_filters( 'nx_before_enqueue_scripts', false ) );
		$this->tear_down_filters();

		$this->visit( $id, false );
		$this->assertFalse( $this->is_frame() );

		$this->visit( self::factory()->post->create() );
		$this->assertFalse( $this->is_frame() );

		$this->visit( $this->design( array( 'post_password' => 'x' ) ) );
		$this->assertFalse( $this->is_frame() );
	}

	public function test_only_the_design_of_an_enabled_bar_becomes_the_frame() {
		$id = $this->design();
		$this->visit( $id );
		$this->assertFalse( $this->is_frame(), 'no bar uses it' );

		$bar = array( 'gutenberg_id' => $id, 'is_gutenberg' => true );
		$this->bar( array( 'enabled' => false ) + $bar );
		$this->bar( array( 'gutenberg_id' => $this->design(), 'is_gutenberg' => true ) );
		$this->visit( $id );
		$this->assertFalse( $this->is_frame(), 'its bar is off, another bar is on' );

		$this->bar( $bar );
		$this->visit( $id );
		$this->assertTrue( $this->is_frame() );
	}

	public function test_no_frame_without_cross_domain_notice() {
		$id = $this->design();
		$this->bar( array( 'gutenberg_id' => $id, 'is_gutenberg' => true ) );
		add_filter( 'nx_bar_frame_available', '__return_false', 20 );
		$this->assertSame( '', PressBar::get_instance()->bar_frame_url( array( 'gutenberg_id' => $id ) ) );
		$this->visit( $id );
		$this->assertFalse( $this->is_frame() );
	}

	public function test_a_translated_design_is_found_by_its_translation() {
		$id          = $this->design();
		$translation = $this->design();
		$lookup      = function ( $post_id ) use ( $id, $translation ) {
			return (int) $post_id === $id ? $translation : $post_id;
		};
		$this->bar( array( 'gutenberg_id' => $id, 'is_gutenberg' => true ) );
		add_filter( 'wpml_object_id', $lookup );
		$url = PressBar::get_instance()->bar_frame_url( array( 'gutenberg_id' => $id ) );
		$this->visit( $translation );
		$frame = $this->is_frame();
		remove_filter( 'wpml_object_id', $lookup );
		$this->assertStringContainsString( get_permalink( $translation ), $url );
		$this->assertTrue( $frame );
	}

	private function tear_down_filters() {
		remove_filter( 'template_include', array( PressBar::get_instance(), 'bar_frame_template' ), 999 );
		remove_filter( 'nx_before_enqueue_scripts', array( PressBar::get_instance(), 'bar_frame_no_notifications' ), 99 );
	}

	public function test_the_page_has_the_design_and_the_styles_but_not_the_sites_scripts() {
		$id     = $this->design();
		$assets = function () {
			echo 'PRINTED EARLY';
			wp_enqueue_style( 'qa-theme', 'https://example.org/theme.css', array(), '1' );
			wp_enqueue_script( 'qa-statistics', 'https://example.org/statistics.js', array(), '1', true );
		};
		$head   = function () {
			echo '<i>FROM WP_HEAD</i>';
		};
		$block  = function ( $html ) {
			wp_enqueue_script( 'qa-countdown', 'https://example.org/countdown.js', array( 'jquery' ), '1', true );
			return $html;
		};
		add_action( 'wp_enqueue_scripts', $assets );
		add_action( 'wp_head', $head );
		add_action( 'wp_footer', $head );
		add_filter( 'render_block_core/paragraph', $block );

		$this->visit( $id );
		$before = get_the_ID();
		ob_start();
		include PressBar::get_instance()->bar_frame_template();
		$page = ob_get_clean();

		remove_action( 'wp_enqueue_scripts', $assets );
		remove_action( 'wp_head', $head );
		remove_action( 'wp_footer', $head );
		remove_filter( 'render_block_core/paragraph', $block );

		$this->assertStringStartsWith( '<!DOCTYPE html>', $page );
		$this->assertStringContainsString( 'Summer sale</p>', $page );
		$this->assertStringContainsString( 'theme.css', $page );
		$this->assertStringContainsString( 'countdown.js', $page );
		$this->assertStringContainsString( 'jquery', $page );
		$this->assertStringNotContainsString( 'statistics.js', $page );
		$this->assertStringNotContainsString( 'FROM WP_HEAD', $page );
		$this->assertStringNotContainsString( 'notificationXArr', $page );
		$this->assertStringContainsString( 'noindex', $page );
		$this->assertSame( $before, get_the_ID() );
	}
}

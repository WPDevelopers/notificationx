<?php
/**
 * The Design tab shows an Elementor bar's real design: the builder posts the
 * design id and its preview nonce to the front page, and PressBar answers with
 * a bare page of the design (design_preview_setup(), views/design-preview.php).
 *
 * Elementor is not loaded in this suite. The double below replaces the three
 * places PressBar touches Elementor (elementor_active(),
 * render_elementor_design(), enqueue_elementor_styles()) and the exit of a
 * rejected request.
 *
 * @package NotificationX
 */

use NotificationX\Core\PostType;
use NotificationX\Extensions\PressBar\PressBar;
use NotificationX\FrontEnd\Preview;

class Test_Bar_Design_Preview_Exit extends Exception {}

class Test_Bar_Design_Preview extends WP_UnitTestCase {

	private $server;

	public function set_up() {
		parent::set_up();
		$this->server = $_SERVER;
		$_POST        = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	public function tear_down() {
		$_POST   = array();
		$_SERVER = $this->server;
		remove_all_filters( 'wpml_object_id' );
		remove_all_filters( 'nx_is_preview' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * PressBar without its constructor, with Elementor faked.
	 *
	 * @param bool $elementor Whether Elementor counts as active.
	 */
	private function bar( $elementor = true ) {
		$bar = new class() extends PressBar {
			public $elementor = true;
			public $rendered  = array();
			public $styles    = 0;
			public $exits     = 0;
			public function __construct() {}
			protected function elementor_active() {
				return $this->elementor;
			}
			protected function render_elementor_design( $design_id ) {
				$this->rendered[] = $design_id;
				return '<div class="elementor elementor-' . (int) $design_id . '">design ' . (int) $design_id . '</div>';
			}
			protected function enqueue_elementor_styles() {
				$this->styles++;
			}
			protected function design_preview_exit() {
				$this->exits++;
				throw new Test_Bar_Design_Preview_Exit( 'exit' );
			}
			public function shown_id() {
				return $this->design_preview_id;
			}
		};
		$bar->elementor = $elementor;
		return $bar;
	}

	private function design( $status = 'publish', $type = 'nx_bar' ) {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_status' => $status,
				'post_title'  => 'NxBar: test',
			)
		);
	}

	private function admin() {
		return self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/** A design preview POST; the nonce is made for the current user unless given. */
	private function post( $design, $nonce = null ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( PressBar::DESIGN_PREVIEW_FIELD => $design );
		if ( false !== $nonce ) {
			$_POST[ Preview::NONCE_FIELD ] = null === $nonce ? wp_create_nonce( Preview::NONCE_ACTION ) : $nonce;
		}
	}

	// ── The design a bar shows ─────────────────────────────────────────

	public function test_published_design_is_shown_while_elementor_is_active() {
		$id = $this->design();
		$this->assertSame( $id, $this->bar()->elementor_design_id( $id ) );
		$this->assertSame( $id, $this->bar()->elementor_design_id( (string) $id ) );
		$this->assertSame( 0, $this->bar( false )->elementor_design_id( $id ) );
	}

	public function test_no_design_for_unpublished_or_other_posts() {
		$bar = $this->bar();
		foreach ( array( 'draft', 'pending', 'private' ) as $status ) {
			$this->assertSame( 0, $bar->elementor_design_id( $this->design( $status ) ), $status );
		}
		$trashed = $this->design();
		wp_trash_post( $trashed );
		$this->assertSame( 0, $bar->elementor_design_id( $trashed ), 'trash' );
		$this->assertSame( 0, $bar->elementor_design_id( $this->design( 'publish', 'post' ) ), 'post' );
		$this->assertSame( 0, $bar->elementor_design_id( $this->design( 'publish', 'nx_bar_eb' ) ), 'nx_bar_eb' );
		$this->assertSame( 0, $bar->elementor_design_id( 987654 ), 'missing post' );
	}

	public function test_no_design_for_empty_or_odd_values() {
		$bar = $this->bar();
		foreach ( array( '', false, null, array(), array( 5 ) ) as $value ) {
			$this->assertSame( 0, $bar->elementor_design_id( $value ), var_export( $value, true ) );
		}
	}

	public function test_wpml_translation_is_shown() {
		$id    = $this->design();
		$other = $this->design();
		add_filter(
			'wpml_object_id',
			function ( $value, $type ) use ( $id, $other ) {
				return ( 'nx_bar' === $type && (int) $value === $id ) ? $other : $value;
			},
			10,
			2
		);
		$this->assertSame( $other, $this->bar()->elementor_design_id( $id ) );
	}

	/**
	 * The live bar keeps choosing the Elementor design exactly when it did
	 * before: `$id != ''`, published, `nx_bar`, Elementor active.
	 */
	public function test_live_bar_choice_is_unchanged() {
		$published = $this->design();
		$cases     = array( $published, (string) $published, $this->design( 'draft' ), $this->design( 'publish', 'post' ), '', false, 0, '0', 987654 );
		foreach ( array( true, false ) as $elementor ) {
			$bar = $this->bar( $elementor );
			foreach ( $cases as $value ) {
				// phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- The old condition, as it was.
				$before = $value != '' && get_post_status( $value ) === 'publish' && 'nx_bar' === get_post_type( $value ) && $elementor;
				$this->assertSame( $before, (bool) $bar->elementor_design_id( $value ), var_export( $value, true ) . ( $elementor ? ' with' : ' without' ) . ' Elementor' );
			}
		}
	}

	public function test_live_bar_renders_the_same_design() {
		$id  = $this->design();
		$bar = $this->bar();
		$this->assertSame( '<div class="elementor elementor-' . $id . '">design ' . $id . '</div>', $bar->print_bar_notice( array( 'elementor_id' => $id, 'press_content' => 'Default bar' ) ) );
		$this->assertSame( array( $id ), $bar->rendered );

		// Not an Elementor bar: the default content, as before.
		$this->assertSame( 'Default bar', $this->bar( false )->print_bar_notice( array( 'elementor_id' => $id, 'press_content' => 'Default bar' ) ) );
		$this->assertSame( 'Default bar', $bar->print_bar_notice( array( 'elementor_id' => $this->design( 'draft' ), 'press_content' => 'Default bar' ) ) );
		$this->assertSame( 'Default bar', $bar->print_bar_notice( array( 'elementor_id' => false, 'press_content' => 'Default bar' ) ) );
		$this->assertSame( array( $id ), $bar->rendered, 'no other render' );
	}

	// ── The request ───────────────────────────────────────────────────

	public function test_only_a_post_with_the_field_is_a_design_preview_request() {
		$bar = $this->bar();
		$this->assertFalse( $bar->is_design_preview_request(), 'GET without the field' );
		$_POST = array( PressBar::DESIGN_PREVIEW_FIELD => '5' );
		$this->assertFalse( $bar->is_design_preview_request(), 'GET with the field' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertTrue( $bar->is_design_preview_request() );
		$_POST = array( 'nx-preview' => 'x' );
		$this->assertFalse( $bar->is_design_preview_request(), 'the builder Preview is another request' );
	}

	public function test_nonce_and_user_are_required() {
		$id  = $this->design();
		$bar = $this->bar();

		$this->post( (string) $id );
		$this->assertSame( 403, $bar->design_preview_status(), 'logged out' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->post( (string) $id );
		$this->assertSame( 403, $bar->design_preview_status(), 'subscriber' );

		$admin = $this->admin();
		wp_set_current_user( $admin );
		$this->post( (string) $id, false );
		$this->assertSame( 403, $bar->design_preview_status(), 'no nonce' );
		$this->post( (string) $id, 'nope' );
		$this->assertSame( 403, $bar->design_preview_status(), 'wrong nonce' );
		$this->post( (string) $id, wp_create_nonce( 'another-action' ) );
		$this->assertSame( 403, $bar->design_preview_status(), 'nonce of another action' );
		$this->post( (string) $id );
		$_POST[ Preview::NONCE_FIELD ] = array( wp_create_nonce( Preview::NONCE_ACTION ) );
		$this->assertSame( 403, $bar->design_preview_status(), 'nonce as an array' );

		wp_set_current_user( $this->admin() );
		$other_nonce = wp_create_nonce( Preview::NONCE_ACTION );
		wp_set_current_user( $admin );
		$this->post( (string) $id, $other_nonce );
		$this->assertSame( 403, $bar->design_preview_status(), "another user's nonce" );

		$this->post( (string) $id );
		$this->assertSame( 200, $bar->design_preview_status() );
		$this->assertSame( $id, $bar->shown_id() );
	}

	public function test_share_link_preview_mode_does_not_open_the_page() {
		add_filter( 'nx_is_preview', '__return_true' );
		$this->post( (string) $this->design(), false );
		$this->assertSame( 403, $this->bar()->design_preview_status() );
	}

	public function test_only_a_shown_design_is_answered() {
		wp_set_current_user( $this->admin() );
		$bar = $this->bar();
		$id  = $this->design();
		foreach ( array( '', '0', '-' . $id, $id . 'abc', $id . '.0', '1e3', '0x1A', '99999999999999999999' ) as $value ) {
			$this->post( $value );
			$this->assertSame( 404, $bar->design_preview_status(), var_export( $value, true ) );
			$this->assertSame( 0, $bar->shown_id() );
		}
		$this->post( array( (string) $id ) );
		$this->assertSame( 404, $bar->design_preview_status(), 'array' );

		foreach ( array( $this->design( 'draft' ), $this->design( 'pending' ), $this->design( 'publish', 'post' ), $this->design( 'publish', 'nx_bar_eb' ) ) as $other ) {
			$this->post( (string) $other );
			$this->assertSame( 404, $bar->design_preview_status(), get_post_status( $other ) . ' ' . get_post_type( $other ) );
		}

		// sanitize_text_field() trims the value, as for every other field.
		$this->post( ' ' . $id . ' ' );
		$this->assertSame( 200, $bar->design_preview_status(), 'trimmed' );

		$this->post( (string) $id );
		$this->assertSame( 404, $this->bar( false )->design_preview_status(), 'Elementor inactive' );
		$this->assertSame( 200, $bar->design_preview_status() );
	}

	public function test_no_request_leaves_the_page_alone() {
		$bar = $this->bar();
		$bar->design_preview_setup();
		$this->assertSame( 0, $bar->exits );
		$this->assertFalse( has_filter( 'template_include', array( $bar, 'design_preview_template' ) ) );
		$this->assertFalse( has_filter( 'nx_before_enqueue_scripts', array( $bar, 'design_preview_no_notifications' ) ) );
	}

	public function test_rejected_request_ends_empty() {
		$bar = $this->bar();
		$this->post( (string) $this->design(), 'nope' );
		try {
			$bar->design_preview_setup();
			$this->fail( 'A rejected request must end.' );
		} catch ( Test_Bar_Design_Preview_Exit $e ) {
			$this->assertSame( 1, $bar->exits );
		}
		$this->assertFalse( has_filter( 'template_include', array( $bar, 'design_preview_template' ) ) );
		$this->assertSame( array(), $bar->rendered );
	}

	public function test_admin_requests_are_ignored() {
		wp_set_current_user( $this->admin() );
		set_current_screen( 'dashboard' );
		$bar = $this->bar();
		$this->post( (string) $this->design() );
		$bar->design_preview_setup();
		set_current_screen( 'front' );
		$this->assertSame( 0, $bar->exits );
		$this->assertFalse( has_filter( 'template_include', array( $bar, 'design_preview_template' ) ) );
	}

	public function test_authorised_request_gets_a_bare_page() {
		wp_set_current_user( $this->admin() );
		$id  = $this->design();
		$bar = $this->bar();
		$this->post( (string) $id );
		$bar->design_preview_setup();

		$this->assertSame( 0, $bar->exits );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		$this->assertFalse( is_admin_bar_showing() );
		$this->assertSame( array( 'total' => 0 ), apply_filters( 'nx_before_enqueue_scripts', false ), 'no notifications' );
		$this->assertSame( 999, has_filter( 'template_include', array( $bar, 'design_preview_template' ) ) );
		$this->assertSame( realpath( dirname( __DIR__ ) . '/includes/Extensions/PressBar/views/design-preview.php' ), realpath( apply_filters( 'template_include', 'theme.php' ) ) );
		$this->assertSame( 20, has_action( 'wp_enqueue_scripts', array( $bar, 'design_preview_render' ) ) );
		$robots = apply_filters( 'wp_robots', array() );
		$this->assertTrue( ! empty( $robots['noindex'] ) );

		// Rendered once, with Elementor's styles queued.
		$bar->design_preview_render();
		$bar->design_preview_render();
		$this->assertSame( array( $id ), $bar->rendered );
		$this->assertSame( 1, $bar->styles );

		remove_filter( 'template_include', array( $bar, 'design_preview_template' ), 999 );
		remove_filter( 'nx_before_enqueue_scripts', array( $bar, 'design_preview_no_notifications' ), 99 );
		remove_action( 'wp_enqueue_scripts', array( $bar, 'design_preview_render' ), 20 );
		remove_filter( 'wp_robots', 'wp_robots_no_robots' );
		show_admin_bar( true );
	}

	public function test_page_shows_only_the_design_and_reports_to_the_admin() {
		wp_set_current_user( $this->admin() );
		$id  = $this->design();
		$bar = $this->bar();
		$this->post( (string) $id );
		$this->assertSame( 200, $bar->design_preview_status() );
		$bar->design_preview_render();

		$nx_bar_preview = $bar;
		ob_start();
		include dirname( __DIR__ ) . '/includes/Extensions/PressBar/views/design-preview.php';
		$html = ob_get_clean();

		$this->assertStringContainsString( '<div id="nx-bar-design-preview">', $html );
		$this->assertStringContainsString( 'design ' . $id . '</div>', $html );
		$this->assertStringContainsString( 'body > *:not(#nx-bar-design-preview)', $html, 'everything else hidden' );
		$this->assertMatchesRegularExpression( '/#nx-bar-design-preview \{[^}]*text-align: center;[^}]*font-size: 14px;[^}]*font-family: "Open Sans", sans-serif;[^}]*color: #000;[^}]*\}/', $html, 'what the live bar gives the design to inherit' );
		$this->assertStringContainsString( "type: 'nx-bar-design-preview'", $html );
		$this->assertStringContainsString( 'var origin = ' . wp_json_encode( $bar->design_preview_admin_origin() ) . ';', $html );
		$this->assertMatchesRegularExpression( '/postMessage\(\s*\{[^}]*\},\s*origin\s*\)/', $html, 'only to the admin origin' );
		$this->assertDoesNotMatchRegularExpression( '/postMessage\([^;]*[\'"]\*[\'"]/', $html, 'never to any origin' );
		$this->assertStringContainsString( '</html>', $html );
	}

	public function test_admin_origin_has_no_path() {
		$parts = wp_parse_url( admin_url() );
		$this->assertSame( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ), $this->bar()->design_preview_admin_origin() );
		$this->assertStringNotContainsString( 'wp-admin', $this->bar()->design_preview_admin_origin() );
	}

	// ── The builder's data ───────────────────────────────────────────

	public function test_builder_gets_the_front_page_url() {
		wp_set_current_user( $this->admin() );
		$config = PostType::get_instance()->get_localize_scripts();
		$this->assertSame( home_url( '/' ), $config['assets']['home'] );
		$this->assertSame( NOTIFICATIONX_ADMIN_URL, $config['assets']['admin'], 'the other assets stay' );
		$this->assertNotSame( '', $config['preview_nonce'] );
		$this->assertSame( 1, wp_verify_nonce( $config['preview_nonce'], Preview::NONCE_ACTION ) );
	}
}

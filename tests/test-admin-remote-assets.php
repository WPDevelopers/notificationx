<?php
/**
 * #242 G-14: the builder's help images come from the plugin folder
 * (assets/admin/images/help/), and the PRO type boxes show a local poster that
 * opens the video only when clicked, instead of loading it from notificationx.com.
 *
 * @package Notificationx
 */

use NotificationX\Admin\InfoTooltipManager;
use NotificationX\Core\Helper;
use NotificationX\Types\EmailSubscription;
use NotificationX\Types\FlashingTab;
use NotificationX\Types\GDPR;
use NotificationX\Types\Inline;
use NotificationX\Types\OfferAnnouncement;
use NotificationX\Types\PageAnalytics;
use NotificationX\Types\Video;

class Test_Admin_Remote_Assets extends WP_UnitTestCase {

	const REMOTE = 'notificationx.com/wp-content/uploads';

	public function test_help_asset_url_points_into_the_plugin() {
		$this->assertSame( NOTIFICATIONX_ADMIN_URL . 'images/help/main.webp', Helper::admin_help_asset_url( 'main.webp' ) );
		$this->assertSame( NOTIFICATIONX_ADMIN_URL . 'images/help/main.webp', Helper::admin_help_asset_url( '/main.webp' ) );
	}

	/**
	 * Files referenced from JS (helpAssetURL()) in nxdev/notificationx/admin/Dashboard/
	 * and the Cookie Notice scanner (nxdev/notificationx/fields/CookieScanner.tsx).
	 * The Jest test (tests/js/admin/remote-assets.test.js) checks the JS references
	 * against the folder; this list keeps the "no unused file" check whole.
	 */
	const JS_FILES = array( 'main.webp', 'sales_notification.webp', 'GDPR.webp', 'notification_bar.webp', 'growth_alert.webp', 'flash_tab.webp', 'cross_domain.webp', 'integration.webp', 'stories-2.webp', 'Cookie-Scan.webp' );

	/**
	 * File names in assets/admin/images/help/, exactly as stored (case-sensitive,
	 * which file_exists() is not on every file system).
	 */
	private function help_files() {
		$files = preg_grep( '/^[^.]/', scandir( NOTIFICATIONX_PATH . 'assets/admin/images/help/' ) ); // Skips ., .. and local dotfiles.
		sort( $files );
		return array_values( $files );
	}

	public function test_every_referenced_help_file_is_shipped() {
		$names = self::JS_FILES;

		$property = new ReflectionProperty( InfoTooltipManager::class, 'tooltips' );
		$property->setAccessible( true );
		foreach ( $property->getValue() as $tooltip ) {
			if ( in_array( $tooltip['type'], array( 'image', 'video' ), true ) ) {
				$names[] = $tooltip['content'];
			}
		}
		foreach ( GDPR::get_instance()->themes as $theme ) {
			$this->assertStringStartsWith( NOTIFICATIONX_ADMIN_URL . 'images/help/', $theme['source'] );
			$names[] = substr( $theme['source'], strlen( NOTIFICATIONX_ADMIN_URL . 'images/help/' ) );
		}

		// 10 JS + 10 tooltips + 12 previews; also fails if the GDPR themes were not set up.
		$this->assertCount( 32, array_unique( $names ) );
		$files = $this->help_files();
		foreach ( $names as $name ) {
			$this->assertContains( $name, $files, "assets/admin/images/help/$name is shipped (exact case)." );
			$this->assertGreaterThan( 0, filesize( NOTIFICATIONX_PATH . 'assets/admin/images/help/' . $name ), $name );
		}
		sort( $names );
		$this->assertSame( array_values( array_unique( $names ) ), $files, 'No unused files in assets/admin/images/help/.' );
	}

	public function test_cookie_scanner_animation_comes_from_the_plugin() {
		$source = file_get_contents( NOTIFICATIONX_PATH . 'nxdev/notificationx/fields/CookieScanner.tsx' );
		$this->assertStringNotContainsString( 'notificationx.com', $source );
		$this->assertStringContainsString( "helpAssetURL('Cookie-Scan.webp')", $source );
		$this->assertStringNotContainsString( 'Cookie-Scan.gif', file_get_contents( NOTIFICATIONX_PATH . 'assets/admin/js/admin.js' ), 'The built admin bundle is rebuilt too.' );
		$this->assertContains( 'Cookie-Scan.webp', $this->help_files() );
	}

	/**
	 * The PRO boxes open inside #notificationx, where `#notificationx a:focus`
	 * removes the outline: the poster's keyboard focus ring needs a rule that
	 * outranks it, in the built stylesheet.
	 */
	public function test_video_poster_keeps_a_visible_keyboard_focus_ring() {
		$css = file_get_contents( NOTIFICATIONX_PATH . 'assets/admin/css/admin.css' );
		$this->assertStringContainsString( '#notificationx a:focus{box-shadow:none;outline:0}', $css, 'The rule this guards against is still there.' );
		$this->assertStringContainsString( '#notificationx .nx-video-poster:focus-visible{outline:2px solid #25396f;outline-offset:2px}', $css );
	}

	public function test_video_poster_link_opens_the_video_only_on_click() {
		$html = Helper::video_poster_link( 'https://notificationx.com/wp-content/uploads/2024/01/x.mp4' );
		$this->assertStringContainsString( 'class="nx-video-poster"', $html );
		$this->assertStringContainsString( 'href="https://notificationx.com/wp-content/uploads/2024/01/x.mp4"', $html );
		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
		$this->assertStringNotContainsString( '<video', $html );
		$this->assertStringNotContainsString( 'src=', $html );
	}

	public function test_tooltips_use_files_from_the_plugin() {
		$property = new ReflectionProperty( InfoTooltipManager::class, 'tooltips' );
		$property->setAccessible( true );
		$checked = 0;
		foreach ( $property->getValue() as $id => $tooltip ) {
			$html = InfoTooltipManager::render( $id );
			$this->assertStringNotContainsString( self::REMOTE, $html, $id );
			if ( in_array( $tooltip['type'], array( 'image', 'video' ), true ) ) {
				$this->assertStringContainsString( 'src="' . NOTIFICATIONX_ADMIN_URL . 'images/help/', $html, $id );
				++$checked;
			}
			if ( 'video' === $tooltip['type'] ) {
				// The animations are 704x528: the size attributes keep that shape (CT75).
				$this->assertStringContainsString( '<video width="704" height="528" autoplay loop muted playsinline aria-hidden="true">', $html, $id );
			}
		}
		$this->assertSame( 10, $checked );
	}

	public function test_cookie_notice_theme_previews_come_from_the_plugin() {
		$themes = GDPR::get_instance()->themes;
		$this->assertNotEmpty( $themes );
		foreach ( $themes as $name => $theme ) {
			$this->assertStringNotContainsString( self::REMOTE, $theme['source'], $name );
		}
		$this->assertSame( NOTIFICATIONX_ADMIN_URL . 'images/help/gdpr-light-1.webp', $themes['theme-light-one']['source'] );
	}

	/**
	 * @dataProvider pro_type_boxes
	 */
	public function test_pro_type_box_shows_a_poster_not_the_video( $class ) {
		$type = $class::get_instance();
		$type->init(); // Sets the PRO box (normally run on `init`).
		$this->assertNotEmpty( $type->popup['html'], "$class has a PRO box." );
		$html = $type->popup['html'];
		$this->assertStringNotContainsString( '<video', $html );
		$this->assertDoesNotMatchRegularExpression( '#(src|poster)=["\']https?://#i', $html );
		$this->assertStringContainsString( 'class="nx-video-poster"', $html );
		$this->assertMatchesRegularExpression( '#href="https://notificationx\.com/wp-content/uploads/[^"]+\.mp4"#', $html );
	}

	public function pro_type_boxes() {
		return array(
			'EmailSubscription' => array( EmailSubscription::class ),
			'FlashingTab'       => array( FlashingTab::class ),
			'Inline'            => array( Inline::class ),
			'OfferAnnouncement' => array( OfferAnnouncement::class ),
			'PageAnalytics'     => array( PageAnalytics::class ),
			'Video'             => array( Video::class ),
		);
	}
}

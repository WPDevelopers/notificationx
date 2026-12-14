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

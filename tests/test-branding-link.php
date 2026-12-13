<?php
/**
 * Default branding link without the site's address (#242, G-11). The link behind
 * "Powered by" and the Verified Card credit no longer carries the site URL;
 * an affiliate link set by the site owner is used as it is.
 *
 * @package Notificationx
 */

use NotificationX\FrontEnd\FrontEnd;
use NotificationX\Admin\Settings;

class Test_Branding_Link extends WP_UnitTestCase {

	public function test_default_branding_link_has_no_site_address() {
		Settings::get_instance()->set( 'settings.affiliate_link', '' );

		$link = FrontEnd::get_instance()->get_settings()['affiliate_link'];

		$this->assertStringNotContainsString( 'utm_source', $link );
		$this->assertStringNotContainsString( wp_parse_url( home_url(), PHP_URL_HOST ), $link );
		$this->assertStringContainsString( 'utm_medium=notificationx', $link );
	}

	public function test_an_owners_affiliate_link_is_kept() {
		Settings::get_instance()->set( 'settings.affiliate_link', 'https://example.invalid/?ref=nxqa242' );

		$this->assertSame( 'https://example.invalid/?ref=nxqa242', FrontEnd::get_instance()->get_settings()['affiliate_link'] );

		Settings::get_instance()->set( 'settings.affiliate_link', '' );
	}
}

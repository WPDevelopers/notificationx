<?php
/**
 * Core\AudienceToken: a signed list of notification IDs. The `notice` route
 * serves a notification with page or login rules only when the request's
 * token covers it (see tests/test-notice-analytics-checks.php).
 *
 * @package NotificationX
 */

use NotificationX\Core\AudienceToken;

class Test_Audience_Token extends WP_UnitTestCase {

	public function test_token_round_trip() {
		$token = AudienceToken::create( array( 'active' => array( 3, '1', 3 ), 'popup' => array( 2 ), 'total' => 99 ) );

		$this->assertSame( array( 1, 2, 3 ), AudienceToken::allowed_ids( $token ) );
		$this->assertTrue( AudienceToken::permits( $token, 2 ) );
		$this->assertFalse( AudienceToken::permits( $token, 99 ), '`total` is not an ID list.' );
	}

	public function test_same_ids_in_any_order_give_the_same_list() {
		$this->assertSame(
			AudienceToken::allowed_ids( AudienceToken::create( array( 'active' => array( 5, 4 ) ) ) ),
			AudienceToken::allowed_ids( AudienceToken::create( array( 'global' => array( 4 ), 'pressbar' => array( 5 ) ) ) )
		);
	}

	public function test_token_records_when_it_was_made() {
		$before = time();
		$token  = AudienceToken::create( array( 'active' => array( 1 ) ) );
		$this->assertGreaterThanOrEqual( $before, AudienceToken::issued_at( $token ) );
		$this->assertLessThanOrEqual( time(), AudienceToken::issued_at( $token ) );
		$this->assertNull( AudienceToken::issued_at( 'bad.token' ) );
	}

	public function test_no_ids_gives_no_token() {
		$this->assertSame( '', AudienceToken::create( array( 'active' => array() ) ) );
		$this->assertSame( '', AudienceToken::create( 'not an array' ) );
	}

	/**
	 * @dataProvider unusable_tokens
	 */
	public function test_unusable_tokens_cover_nothing( $token ) {
		$this->assertNull( AudienceToken::allowed_ids( $token ) );
		$this->assertFalse( AudienceToken::permits( $token, 1 ) );
	}

	public function unusable_tokens() {
		$good = AudienceToken::create( array( 'active' => array( 1 ) ) );
		list( $payload, $signature ) = explode( '.', $good );
		$other = rtrim( strtr( base64_encode( wp_json_encode( array( 'i' => array( 1, 2 ), 't' => time() ) ) ), '+/', '-_' ), '=' );
		return array(
			'missing'           => array( null ),
			'empty'             => array( '' ),
			'no dot'            => array( $payload . $signature ),
			'two dots'          => array( $payload . '.' . $signature . '.x' ),
			'empty signature'   => array( $payload . '.' ),
			'changed list'      => array( $other . '.' . $signature ),
			'changed signature' => array( $payload . '.' . str_repeat( '0', strlen( $signature ) ) ),
			'not a string'      => array( array( $good ) ),
		);
	}
}

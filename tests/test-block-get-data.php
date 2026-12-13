<?php
/**
 * The block editor's get-data request (#199).
 *
 * The NotificationX block can post to /notificationx/v1/get-data before a
 * notification (and so a source) is picked. The request must get the usual
 * error response without a PHP warning; requests with a source behave as
 * before.
 *
 * @package NotificationX
 */

use NotificationX\Core\REST;
use NotificationX\Extensions\ExtensionFactory;

class Test_Block_Get_Data extends WP_UnitTestCase {

	protected function request( $params ) {
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/get-data' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return REST::get_instance()->get_data( $request );
	}

	protected function assert_bad_request( $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'nx_response_error', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	public function test_no_source_gets_the_error_response_without_a_warning() {
		$this->assert_bad_request( $this->request( array( 'type' => 'conversions' ) ) );
	}

	public function test_no_source_for_reviews_gets_the_error_response_without_a_warning() {
		$this->assert_bad_request( $this->request( array( 'type' => 'reviews' ) ) );
	}

	public function test_a_source_that_is_not_text_gets_the_error_response() {
		$this->assert_bad_request( $this->request( array( 'type' => 'conversions', 'source' => array( 'woocommerce' ) ) ) );
	}

	/**
	 * With a source, the request still reaches that source's restResponse().
	 */
	public function test_a_request_with_a_source_reaches_the_source() {
		$this->assertNotEmpty( ExtensionFactory::get_instance()->get( 'woocommerce' ), 'The WooCommerce source is registered.' );

		// No search text: WooCommerce answers with an empty list.
		$this->assertSame( array(), $this->request( array( 'type' => 'conversions', 'source' => 'woocommerce' ) ) );
	}
}

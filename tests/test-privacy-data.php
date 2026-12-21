<?php
/**
 * NotificationX entries in WordPress's Export Personal Data and Erase
 * Personal Data tools (Admin\PrivacyData). Test data only.
 *
 * @package NotificationX
 */

use NotificationX\Admin\PrivacyData;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;

/** The same class with a window of two entry IDs, so paging is tested on a few rows. */
class Test_Privacy_Data_Small_Window extends PrivacyData {
    protected function window() {
        return 2;
    }
}

class Test_Privacy_Data extends WP_UnitTestCase {

    const EMAIL = 'jane.tester@example.test';

    /** @var int */
    private $nx_id;

    public function set_up() {
        parent::set_up();
        $saved       = PostType::get_instance()->save_post(
            array(
                'type'    => 'conversions',
                'source'  => 'woocommerce',
                'themes'  => 'theme-one',
                'enabled' => false,
                'title'   => 'Privacy test notification',
            )
        );
        $this->nx_id = (int) $saved['nx_id'];
    }

    private function entry( $data, $source = 'woocommerce' ) {
        global $wpdb;
        $wpdb->insert(
            Database::$table_entries,
            array(
                'nx_id'      => $this->nx_id,
                'source'     => $source,
                'entry_key'  => uniqid( 'k', true ),
                'data'       => maybe_serialize( $data ),
                'created_at' => '2026-12-01 10:00:00',
                'updated_at' => '2026-12-01 10:00:00',
            )
        );
        return (int) $wpdb->insert_id;
    }

    private function data_of( $entry_id ) {
        global $wpdb;
        return maybe_unserialize( $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM ' . Database::$table_entries . ' WHERE entry_id = %d', $entry_id ) ) );
    }

    private function ids( $result ) {
        return array_map(
            function ( $item ) {
                return (int) substr( $item['item_id'], strlen( PrivacyData::ID . '-entry-' ) );
            },
            $result['data']
        );
    }

    private function fields( $item ) {
        $out = array();
        foreach ( $item['data'] as $pair ) {
            $out[ $pair['name'] ] = $pair['value'];
        }
        return $out;
    }

    private function privacy() {
        return PrivacyData::get_instance();
    }

    /** Every page of an export, as WordPress calls them: data merged, until done. */
    private function export_all( $email, $privacy = null ) {
        $privacy = $privacy ? $privacy : $this->privacy();
        $data    = array();
        for ( $page = 1; $page < 100000; $page++ ) {
            $result = $privacy->export( $email, $page );
            $data   = array_merge( $data, $result['data'] );
            if ( $result['done'] ) {
                return array( 'data' => $data, 'pages' => $page );
            }
        }
        $this->fail( 'export never done' );
    }

    /** Every page of an erasure, results combined as WordPress does. */
    private function erase_all( $email ) {
        $out = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array() );
        for ( $page = 1; $page < 100000; $page++ ) {
            $result                 = $this->privacy()->erase( $email, $page );
            $out['items_removed']   = $out['items_removed'] || $result['items_removed'];
            $out['items_retained']  = $out['items_retained'] || $result['items_retained'];
            $out['messages']        = array_merge( $out['messages'], $result['messages'] );
            if ( $result['done'] ) {
                return $out;
            }
        }
        $this->fail( 'erase never done' );
    }

    // ----- Registration -----------------------------------------------------------

    public function test_exporter_and_eraser_are_registered() {
        $this->privacy();
        $exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
        $erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
        $this->assertArrayHasKey( PrivacyData::ID, $exporters );
        $this->assertArrayHasKey( PrivacyData::ID, $erasers );
        $this->assertTrue( is_callable( $exporters[ PrivacyData::ID ]['callback'] ) );
        $this->assertTrue( is_callable( $erasers[ PrivacyData::ID ]['callback'] ) );
    }

    // ----- Which entries are this person's ------------------------------------------

    public function test_finds_the_email_field() {
        $mine  = $this->entry( array( 'email' => self::EMAIL, 'first_name' => 'Jane', 'title' => 'Blue Shirt' ) );
        $other = $this->entry( array( 'email' => 'someone.else@example.test', 'first_name' => 'Sam' ) );
        $this->assertSame( array( $mine ), $this->ids( $this->export_all( self::EMAIL ) ) );
        $this->assertNotContains( $other, $this->ids( $this->export_all( self::EMAIL ) ) );
    }

    /**
     * @dataProvider other_keys
     */
    public function test_finds_the_email_under_any_key( $data ) {
        $id = $this->entry( $data, 'zapier_conversions' );
        $this->assertSame( array( $id ), $this->ids( $this->export_all( self::EMAIL ) ) );
    }

    public function other_keys() {
        return array(
            'customer_email'      => array( array( 'customer_email' => self::EMAIL, 'product' => 'Mug' ) ),
            'capitalised key'     => array( array( 'Email' => self::EMAIL ) ),
            'nested'              => array( array( 'buyer' => array( 'contact' => self::EMAIL ) ) ),
            'mixed case value'    => array( array( 'billing_email' => 'Jane.Tester@Example.TEST' ) ),
            'spaces around value' => array( array( 'mail' => '  ' . self::EMAIL . ' ' ) ),
        );
    }

    public function test_mixed_case_request_finds_lower_case_entry() {
        $id = $this->entry( array( 'email' => self::EMAIL ) );
        $this->assertSame( array( $id ), $this->ids( $this->export_all( 'JANE.Tester@EXAMPLE.test' ) ) );
    }

    public function test_an_email_inside_other_text_is_not_a_match() {
        $this->entry( array( 'name' => 'Sam', 'email' => 'sam@example.test', 'message' => 'Please reply to ' . self::EMAIL . ' too' ) );
        $this->entry( array( 'email' => 'x' . self::EMAIL ) );
        $this->assertSame( array(), $this->export_all( self::EMAIL )['data'] );
    }

    public function test_finds_entries_of_the_wordpress_user_with_that_email() {
        $user  = self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
        $int   = $this->entry( array( 'user_id' => $user, 'name' => 'Jane' ) );
        $text  = $this->entry( array( 'user_id' => (string) $user, 'name' => 'Jane' ) );
        $other = $this->entry( array( 'user_id' => $user + 1000, 'name' => 'Sam' ) );
        $found = $this->ids( $this->export_all( self::EMAIL ) );
        $this->assertSame( array( $int, $text ), $found );
        $this->assertNotContains( $other, $found );
    }

    public function test_no_or_bad_email_finds_nothing() {
        $this->entry( array( 'email' => self::EMAIL ) );
        $this->assertSame( array(), $this->export_all( '' )['data'] );
        $this->assertSame( array(), $this->export_all( 'not an email' )['data'] );
        $this->assertSame( array(), $this->export_all( '%' )['data'] );
    }

    // ----- Export ------------------------------------------------------------------

    public function test_export_item_has_labels_and_stored_names() {
        $id     = $this->entry( array( 'email' => self::EMAIL, 'first_name' => 'Jane', 'ip' => '192.0.2.10', 'listing_ref' => 'A-17', 'buyer' => array( 'city' => 'Testville' ), 'empty' => '' ), 'zapier_conversions' );
        $result = $this->export_all( self::EMAIL );
        $this->assertCount( 1, $result['data'] );
        $item = $result['data'][0];
        $this->assertSame( PrivacyData::ID, $item['group_id'] );
        $this->assertSame( PrivacyData::ID . '-entry-' . $id, $item['item_id'] );
        $f = $this->fields( $item );
        $this->assertSame( 'Privacy test notification', $f['Notification'] );
        $this->assertSame( 'zapier_conversions', $f['Source'] );
        $this->assertSame( '2026-12-01 10:00:00', $f['Date'] );
        $this->assertSame( self::EMAIL, $f['Email'] );
        $this->assertSame( 'Jane', $f['First name'] );
        $this->assertSame( '192.0.2.10', $f['IP address'] );
        // Fields without a label keep their stored names; nested ones their path.
        $this->assertSame( 'A-17', $f['listing_ref'] );
        $this->assertSame( 'Testville', $f['buyer.city'] );
        $this->assertArrayNotHasKey( 'empty', $f );
    }

    public function test_paging_by_entry_id_window() {
        $small = new Test_Privacy_Data_Small_Window();
        $a     = $this->entry( array( 'email' => self::EMAIL ) );
        $this->entry( array( 'email' => 'sam@example.test' ) );
        $this->entry( array( 'email' => 'sam@example.test' ) );
        $b      = $this->entry( array( 'email' => self::EMAIL ) );
        $c      = $this->entry( array( 'email' => self::EMAIL ) );
        $result = $this->export_all( self::EMAIL, $small );
        $this->assertSame( array( $a, $b, $c ), $this->ids( $result ), 'each entry once, in order, across windows' );
        $this->assertGreaterThanOrEqual( (int) ceil( $c / 2 ), $result['pages'], 'one page per window of two IDs' );
        $this->assertSame( array( $a ), $this->ids( $small->export( self::EMAIL, (int) ceil( $a / 2 ) ) ) );
        $this->assertTrue( $small->export( self::EMAIL, (int) ceil( $c / 2 ) )['done'] );
    }

    /** A window where every row is kept still moves on: erasing never loops on the same page. */
    public function test_erase_pages_do_not_shift() {
        $small = new Test_Privacy_Data_Small_Window();
        $ids   = array();
        for ( $i = 0; $i < 5; $i++ ) {
            $ids[] = $this->entry( array( 'email' => self::EMAIL, 'name' => 'Jane' ) );
        }
        for ( $page = 1; $page <= (int) ceil( end( $ids ) / 2 ); $page++ ) {
            $small->erase( self::EMAIL, $page );
        }
        foreach ( $ids as $id ) {
            $this->assertSame( '', $this->data_of( $id )['name'], "entry $id erased" );
        }
    }

    // ----- Erase -------------------------------------------------------------------

    public function test_erase_empties_personal_fields_and_the_email_anywhere() {
        $id     = $this->entry(
            array(
                'email'          => self::EMAIL,
                'name'           => 'Jane Tester',
                'first_name'     => 'Jane',
                'last_name'      => 'Tester',
                'ip'             => '192.0.2.10',
                'city'           => 'Testville',
                'country'        => 'Testland',
                'message'        => 'Hello',
                'avatar'         => array( 'src' => 'https://example.test/a.png' ),
                'customer_email' => strtoupper( self::EMAIL ),
                'buyer'          => array( 'contact' => self::EMAIL, 'note' => 'keep me' ),
                'title'          => 'Blue Shirt',
                'product_id'     => 42,
            ),
            'zapier_conversions'
        );
        $result = $this->erase_all( self::EMAIL );
        $this->assertTrue( $result['items_removed'] );
        $this->assertFalse( $result['items_retained'] );
        $this->assertSame( array(), $result['messages'] );
        $data = $this->data_of( $id );
        foreach ( array( 'email', 'name', 'first_name', 'last_name', 'ip', 'city', 'country', 'message', 'avatar', 'customer_email' ) as $key ) {
            $this->assertSame( '', $data[ $key ], $key );
        }
        $this->assertSame( '', $data['buyer']['contact'] );
        $this->assertSame( 'keep me', $data['buyer']['note'] );
        $this->assertSame( 'Blue Shirt', $data['title'] );
        $this->assertSame( 42, $data['product_id'] );
        // Found no more; a second run removes nothing.
        $this->assertSame( array(), $this->export_all( self::EMAIL )['data'] );
        $this->assertFalse( $this->erase_all( self::EMAIL )['items_removed'] );
    }

    public function test_erase_leaves_other_people_alone() {
        $other  = array( 'email' => 'sam@example.test', 'name' => 'Sam', 'message' => 'Write to ' . self::EMAIL );
        $id     = $this->entry( $other );
        $this->erase_all( self::EMAIL );
        $this->assertSame( $other, $this->data_of( $id ) );
    }

    public function test_erase_by_user_id_empties_the_link() {
        $user = self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
        $id   = $this->entry( array( 'user_id' => $user, 'name' => 'Jane', 'title' => 'Course' ) );
        $this->assertTrue( $this->erase_all( self::EMAIL )['items_removed'] );
        $data = $this->data_of( $id );
        $this->assertSame( '', $data['user_id'] );
        $this->assertSame( '', $data['name'] );
        $this->assertSame( 'Course', $data['title'] );
    }

    public function test_a_site_can_keep_an_entry() {
        $kept   = $this->entry( array( 'email' => self::EMAIL, 'name' => 'Jane', 'hold' => 'yes' ) );
        $erased = $this->entry( array( 'email' => self::EMAIL, 'name' => 'Jane' ) );
        $seen   = array();
        add_filter(
            'nx_privacy_erase_entry',
            function ( $erase, $entry, $email ) use ( &$seen ) {
                $seen[] = array( (int) $entry['entry_id'], $email, is_array( $entry['data'] ) );
                return empty( $entry['data']['hold'] );
            },
            10,
            3
        );
        $result = $this->erase_all( self::EMAIL );
        $this->assertTrue( $result['items_removed'] );
        $this->assertTrue( $result['items_retained'] );
        $this->assertCount( 1, $result['messages'] );
        $this->assertSame( 'Jane', $this->data_of( $kept )['name'] );
        $this->assertSame( '', $this->data_of( $erased )['name'] );
        $this->assertSame( array( array( $kept, self::EMAIL, true ), array( $erased, self::EMAIL, true ) ), $seen );
    }

    public function test_broken_data_is_skipped() {
        global $wpdb;
        $wpdb->insert(
            Database::$table_entries,
            array( 'nx_id' => $this->nx_id, 'source' => 'woocommerce', 'entry_key' => 'broken', 'data' => 'not serialized ' . self::EMAIL, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00' )
        );
        $this->assertSame( array(), $this->export_all( self::EMAIL )['data'] );
        $this->assertFalse( $this->erase_all( self::EMAIL )['items_removed'] );
    }
}

<?php
/**
 * Entries and form data hold plain values only: an object is dropped when an
 * entry is saved, and an entry saved earlier is read without it.
 *
 * NX_Test_Empty_Value is an empty class with no behaviour.
 *
 * @package NotificationX
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- These tests are about stored, serialized values.

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\FrontEnd\FrontEnd;

require_once __DIR__ . '/includes/class-nx-test-empty-value.php';
require_once __DIR__ . '/includes/ninja-forms-stub.php';

/** Plain values in and out. */
class Test_Plain_Entry_Data extends WP_UnitTestCase {

    /** One text field, no submissions. */
    public function set_up() {
        parent::set_up();
        NX_Test_Ninja_Forms::$fields      = array(
            1 => array(
                'type'  => 'textbox',
                'label' => 'Name',
            ),
        );
        NX_Test_Ninja_Forms::$submissions = array();
    }

    /**
     * The Ninja Forms source.
     *
     * @return \NotificationX\Extensions\NJF\NinjaForms
     */
    private function njf() {
        return ExtensionFactory::get_instance()->get( 'njf' );
    }

    /**
     * Put a row in the entries table as an earlier version stored it.
     *
     * @param int    $nx_id  Notification.
     * @param mixed  $data   Entry data.
     * @param string $source Source.
     */
    private function earlier_row( $nx_id, $data, $source = 'njf' ) {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'nx_entries',
            array(
                'nx_id'      => $nx_id,
                'source'     => $source,
                'entry_key'  => 'njf_1',
                'data'       => serialize( $data ),
                'created_at' => gmdate( 'Y-m-d H:i:s' ),
                'updated_at' => gmdate( 'Y-m-d H:i:s' ),
            )
        );
        $this->assertNotEmpty( $wpdb->insert_id );
    }

    /**
     * A notification.
     *
     * @param string $type   Type.
     * @param string $source Source.
     * @param string $theme  Theme.
     * @return int
     */
    private function notification( $type, $source, $theme ) {
        $saved = PostType::get_instance()->save_post(
            array(
                'type'                  => $type,
                'source'                => $source,
                'themes'                => $theme,
                'enabled'               => true,
                'title'                 => "plain data {$source}",
                'form_list'             => 'njf_1',
                'display_last'          => 20,
                'display_from'          => 30,
                'notification-template' => array(
                    'first_param' => 'tag_name',
                    'third_param' => 'tag_title',
                ),
            )
        );
        return (int) $saved['nx_id'];
    }

    /**
     * Fail when a value holds an object at any depth.
     *
     * @param mixed $value Value.
     */
    private function assert_plain( $value ) {
        $value = array( $value );
        array_walk_recursive(
            $value,
            function ( $item ) {
                $this->assertFalse( is_object( $item ), is_object( $item ) ? get_class( $item ) : '' );
            }
        );
    }

    /** Submitted text never becomes an object. */
    public function test_submitted_text_does_not_become_an_object() {
        NX_Test_Ninja_Forms::$submissions = array(
            new NX_Test_Ninja_Submission( array( 1 => serialize( new NX_Test_Empty_Value() ) ) ),
            new NX_Test_Ninja_Submission( array( 1 => serialize( array( 'red', new NX_Test_Empty_Value() ) ) ) ),
        );
        $submissions                      = $this->njf()->get_submissions( 1, array() );
        $this->assertCount( 2, $submissions );
        $this->assert_plain( $submissions );
        $this->assertSame( 'red,', $submissions[1]['Name'] );
    }

    /** Form configuration with anything unexpected in it. */
    public function test_form_configuration_skips_anything_unexpected() {
        $config = array(
            'name_1',
            new NX_Test_Empty_Value(),
            5,
            array( 'cells' => array( array( 'fields' => array( array( 'x' ) ) ) ) ),
            'email',
        );
        $this->assertSame( array( 'Name', 'Email' ), $this->njf()->keys_generator( serialize( $config ) ) );
        $this->assertSame( array(), $this->njf()->keys_generator( serialize( new NX_Test_Empty_Value() ) ) );
        $this->assertSame( array(), $this->njf()->keys_generator( 'not serialized' ) );
        $this->assertSame( array(), $this->njf()->keys_generator( serialize( 'text' ) ) );
    }

    /**
     * Sources of different kinds.
     *
     * @return array<string, array{0: string}>
     */
    public static function sources() {
        return array(
            'ninja forms'    => array( 'njf' ),
            'contact form 7' => array( 'cf7' ),
            'wpforms'        => array( 'wpf' ),
            'woocommerce'    => array( 'woocommerce' ),
        );
    }

    /**
     * No source can store an object, one by one or in a batch.
     *
     * @dataProvider sources
     *
     * @param string $source Source.
     */
    public function test_an_object_is_not_saved( $source ) {
        global $wpdb;
        $entry = array(
            'nx_id'     => 990101,
            'source'    => $source,
            'entry_key' => 'one',
            'data'      => array(
                'title' => 'Contact',
                'one'   => new NX_Test_Empty_Value(),
                'deep'  => array( 'list' => array( 'red', new NX_Test_Empty_Value() ) ),
            ),
        );
        Entries::get_instance()->insert_entry( $entry );
        Entries::get_instance()->insert_entries( array( $entry ) );

        $stored = $wpdb->get_col( $wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d", 990101 ) );
        $this->assertCount( 2, $stored );
        foreach ( $stored as $text ) {
            $this->assertStringNotContainsString( 'NX_Test_Empty_Value', $text );
            $this->assertSame( 'Contact', maybe_unserialize( $text )['title'] );
        }
    }

    /** An object added by a filter is not saved either. */
    public function test_an_object_added_by_a_filter_is_not_saved() {
        global $wpdb;
        $add = function ( $entry ) {
            $entry['data']['added'] = new NX_Test_Empty_Value();
            return $entry;
        };
        add_filter( 'nx_insert_entry', $add );
        Entries::get_instance()->insert_entry(
            array(
                'nx_id'  => 990102,
                'source' => 'cf7',
                'data'   => array( 'title' => 'Contact' ),
            )
        );
        remove_filter( 'nx_insert_entry', $add );
        $text = $wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d", 990102 ) );
        $this->assertStringNotContainsString( 'NX_Test_Empty_Value', $text );
    }

    /** An entry saved earlier is read without its object, and keeps the rest. */
    public function test_an_earlier_entry_is_read_without_its_object() {
        $this->earlier_row(
            990103,
            array(
                'title' => 'Contact',
                'Name'  => new NX_Test_Empty_Value(),
                'list'  => array( 'red', new NX_Test_Empty_Value() ),
            )
        );
        $entries = Entries::get_instance()->get_entries( 990103 );
        $this->assertCount( 1, $entries );
        $this->assertSame( 'Contact', $entries[0]['title'] );
        $this->assertNull( $entries[0]['Name'] );
        $this->assertSame( array( 'red', null ), $entries[0]['list'] );
    }

    /** An earlier row that is nothing but an object does not stop the list. */
    public function test_an_earlier_entry_that_is_only_an_object_does_not_stop_the_list() {
        $this->earlier_row( 990104, new NX_Test_Empty_Value() );
        $this->earlier_row( 990104, array( 'title' => 'Contact' ) );
        $entries = Entries::get_instance()->get_entries( 990104 );
        $this->assertCount( 2, $entries );
        $this->assert_plain( $entries );
    }

    /** The public payload holds no object from an earlier entry. */
    public function test_the_front_end_gets_no_object_from_an_earlier_entry() {
        $nx_id = $this->notification( 'form', 'njf', 'form_theme-one' );
        $this->earlier_row(
            $nx_id,
            array(
                'title'     => 'Contact Us',
                'name'      => new NX_Test_Empty_Value(),
                'timestamp' => time() - HOUR_IN_SECONDS,
            )
        );
        $seen = array();
        $look = function ( $entry ) use ( &$seen ) {
            $seen[] = $entry;
            return $entry;
        };
        add_filter( 'nx_get_entry', $look );
        $result = FrontEnd::get_instance()->get_notifications_data( array( 'active' => array( $nx_id ) ) );
        remove_filter( 'nx_get_entry', $look );
        $this->assertNotEmpty( $seen );
        $this->assert_plain( $seen );
        $this->assertCount( 1, $result['active'][ $nx_id ]['entries'] );
        $this->assert_plain( $result['active'][ $nx_id ]['entries'] );
    }

    /** The Feedback Entries screen, its CSV export and the MCP ability. */
    public function test_feedback_entries_hold_no_object() {
        REST::get_instance();
        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

        $nx_id = $this->notification( 'popup', 'popup_notification', 'popup_notification_theme-four' );
        $this->earlier_row(
            $nx_id,
            array(
                'title'   => 'Offer',
                'message' => new NX_Test_Empty_Value(),
                'theme'   => 'theme-four',
            ),
            'popup_notification'
        );
        $data = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/notificationx/v1/feedback-entries' ) )->get_data();
        $this->assertCount( 1, $data['entries'] );
        $this->assertSame( 'Offer', $data['entries'][0]['title'] );
        $this->assert_plain( $data );

        $csv = new ReflectionMethod( \NotificationX\Core\Rest\Popup::class, 'generate_csv_data' );
        $csv->setAccessible( true );
        $rows = Database::get_instance()->get_posts( Database::$table_entries, '*', array( 'nx_id' => $nx_id ) );
        $row  = array(
            'data'              => serialize( array( 'message' => new NX_Test_Empty_Value() ) ),
            'created_at'        => $rows[0]['created_at'],
            'notification_name' => 'Offer',
            'nx_id'             => $nx_id,
        );
        $this->assertStringContainsString( '"Offer"', $csv->invoke( \NotificationX\Core\Rest\Popup::get_instance(), array( $row ) ) );

        $reader = new class() {
            use \NotificationX\Abilities\Read\EntriesReader;

            /**
             * Public access to map_entry_row().
             *
             * @param array $row Row.
             * @return array
             */
            public function map( $row ) {
                return $this->map_entry_row( $row, true );
            }
        };
        $this->assert_plain( $reader->map( $row ) );
        $wp_rest_server = null;
    }

    /** A date object, as FluentCart gives its order dates, is kept as date text. */
    public function test_a_date_object_is_kept_as_date_text() {
        $date = new DateTimeImmutable( '2026-03-04 05:06:07', new DateTimeZone( 'UTC' ) );
        Entries::get_instance()->insert_entries(
            array(
                array(
                    'nx_id'      => 990105,
                    'source'     => 'fluentcart',
                    'created_at' => '2026-03-04 05:06:07',
                    'updated_at' => '2026-03-04 05:06:07',
                    'data'       => array(
                        'title'     => 'Blue T-Shirt',
                        'timestamp' => $date,
                    ),
                ),
            )
        );
        $this->earlier_row(
            990105,
            array(
                'title'     => 'Blue T-Shirt',
                'timestamp' => $date,
            ),
            'fluentcart'
        );
        $entries = Entries::get_instance()->get_entries( 990105 );
        $this->assertSame( array( '2026-03-04 05:06:07', '2026-03-04 05:06:07' ), array_column( $entries, 'timestamp' ) );
    }

    /** Notification settings are read through the same helper. */
    public function test_notification_rows_hold_no_object() {
        global $wpdb;
        $nx_id         = $this->notification( 'form', 'njf', 'form_theme-one' );
        $data          = Database::get_instance()->get_post( Database::$table_posts, $nx_id )['data'];
        $data['extra'] = new NX_Test_Empty_Value(); // phpcs:ignore Generic.Formatting.MultipleStatementAlignment -- One line.
        $wpdb->update( $wpdb->prefix . 'nx_posts', array( 'data' => serialize( $data ) ), array( 'nx_id' => $nx_id ) );
        $row = Database::get_instance()->get_post( Database::$table_posts, $nx_id );
        $this->assert_plain( $row );
        $this->assertSame( 'njf_1', $row['data']['form_list'] );
    }

    /**
     * One notification as the All NotificationX list returns it.
     *
     * @param int   $nx_id Notification.
     * @param mixed $data  Settings to store in its row first.
     * @return array
     */
    private function listed( $nx_id, $data ) {
        global $wpdb;
        $wpdb->update( $wpdb->prefix . 'nx_posts', array( 'data' => serialize( $data ) ), array( 'nx_id' => $nx_id ) );
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        // Database::query() keeps one shared builder in a PHP process: start and leave it fresh.
        $query = new ReflectionProperty( Database::class, 'query' );
        $query->setAccessible( true );
        $query->setValue( null, null );
        $response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/notificationx/v1/nx' ) );
        $query->setValue( null, null );
        $this->assertSame( 200, $response->get_status() );
        $posts = array_column( $response->get_data()['posts'], null, 'nx_id' );
        $this->assertArrayHasKey( $nx_id, $posts );
        return $posts[ $nx_id ];
    }

    /** The All NotificationX list returns normal settings with their values and types. */
    public function test_the_notification_list_keeps_normal_settings() {
        $nx_id = $this->notification( 'form', 'njf', 'form_theme-one' );
        $data  = Database::get_instance()->get_post( Database::$table_posts, $nx_id )['data'];
        $extra = array(
            'extra_text'   => "Blue \"T-Shirt\" \u{00e9} 50% <b>off</b>",
            'extra_number' => 5,
            'extra_float'  => 1.5,
            'extra_on'     => true,
            'extra_off'    => false,
            'extra_none'   => null,
            'extra_list'   => array( 'red', array( 'size' => 'L' ), array() ),
            'extra_stored' => serialize( array( 'kept' => 'as text' ) ),
        );
        $post  = $this->listed( $nx_id, array_merge( $data, $extra ) );
        foreach ( $extra as $key => $value ) {
            $this->assertSame( $value, $post[ $key ], $key );
        }
        $this->assertSame( 'njf_1', $post['form_list'] );
        $this->assertSame( $data['notification-template'], $post['notification-template'] );
        $this->assertTrue( $post['enabled'] );
        $this->assertArrayNotHasKey( 'data', $post );
    }

    /** The All NotificationX list holds no object from an earlier row, and keeps the rest. */
    public function test_the_notification_list_holds_no_object() {
        $nx_id = $this->notification( 'form', 'njf', 'form_theme-one' );
        $data  = Database::get_instance()->get_post( Database::$table_posts, $nx_id )['data'];
        $extra = array(
            'extra_value' => new NX_Test_Empty_Value(),
            'extra_list'  => array( 'red', new NX_Test_Empty_Value() ),
        );
        $post  = $this->listed( $nx_id, array_merge( $data, $extra ) );
        $this->assert_plain( $post );
        $this->assertNull( $post['extra_value'] );
        $this->assertSame( array( 'red', null ), $post['extra_list'] );
        $this->assertSame( 'njf_1', $post['form_list'] );
    }
}

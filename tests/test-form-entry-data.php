<?php
/**
 * What entries of the form, sales and other sources look like once saved and
 * read back: every normal value keeps its value and type.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\FrontEnd\FrontEnd;

require_once __DIR__ . '/includes/ninja-forms-stub.php';

/** Saved and read back entry data. */
class Test_Form_Entry_Data extends WP_UnitTestCase {

    /** Fresh stand-in data. */
    public function set_up() {
        parent::set_up();
        NX_Test_Ninja_Forms::$fields      = array(
            1 => array(
                'type'  => 'textbox',
                'label' => 'Name',
            ),
            2 => array(
                'type'  => 'email',
                'label' => 'Email',
            ),
            3 => array(
                'type'  => 'number',
                'label' => 'Guests',
            ),
            4 => array(
                'type'  => 'listcheckbox',
                'label' => 'Colors',
            ),
            5 => array(
                'type'  => 'listmultiselect',
                'label' => 'Sizes',
            ),
            6 => array(
                'type'        => 'textarea',
                'label'       => 'Message',
                'admin_label' => 'Note',
            ),
        );
        NX_Test_Ninja_Forms::$submissions = array();
    }

    /**
     * A notification.
     *
     * @param string $type   Type.
     * @param string $source Source.
     * @param string $theme  Theme.
     * @param array  $extra  More settings.
     * @return int
     */
    private function notification( $type, $source, $theme, $extra = array() ) {
        $saved = PostType::get_instance()->save_post(
            array_merge(
                array(
                    'type'         => $type,
                    'source'       => $source,
                    'themes'       => $theme,
                    'enabled'      => true,
                    'title'        => "entry data {$source}",
                    'display_last' => 20,
                    'display_from' => 30,
                ),
                $extra
            )
        );
        $this->assertNotEmpty( $saved['nx_id'] );
        return (int) $saved['nx_id'];
    }

    /**
     * The stored `data` column of a notification's entries, oldest first.
     *
     * @param int $nx_id Notification.
     * @return string[]
     */
    private function stored( $nx_id ) {
        global $wpdb;
        return $wpdb->get_col( $wpdb->prepare( "SELECT data FROM {$wpdb->prefix}nx_entries WHERE nx_id = %d ORDER BY entry_id", $nx_id ) );
    }

    /**
     * Entry data as the plugin reads it, oldest first.
     *
     * @param int $nx_id Notification.
     * @return array[]
     */
    private function read( $nx_id ) {
        $rows = Database::get_instance()->get_posts( Database::$table_entries, '*', array( 'nx_id' => $nx_id ), '', '', '', 'ORDER BY entry_id' );
        return array_column( $rows, 'data' );
    }

    /** Text, number, list and empty values of a Ninja Forms form. */
    public function test_ninja_forms_submissions_are_stored_with_their_values() {
        $nx_id                            = $this->notification( 'form', 'njf', 'form_theme-one', array( 'form_list' => 'njf_1' ) );
        NX_Test_Ninja_Forms::$submissions = array(
            new NX_Test_Ninja_Submission(
                array(
                    1 => 'Jane Doe',
                    2 => 'jane@example.org',
                    3 => '4',
                    4 => array( 'red', 'green' ),
                    5 => array( 's', 'm', 'l' ),
                    6 => 'See you: at 5; ok?',
                ),
                '-1 day'
            ),
            new NX_Test_Ninja_Submission(
                array(
                    1 => 'Rahim',
                    3 => 0,
                    4 => array(),
                    5 => serialize( array( 'xl', 'xxl' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A list kept as text.
                ),
                '-2 days'
            ),
            new NX_Test_Ninja_Submission( array( 1 => 'Too old' ), '-60 days' ),
        );

        ExtensionFactory::get_instance()->get( 'njf' )->get_notification_ready(
            array(
                'nx_id'        => $nx_id,
                'form_list'    => array( 'value' => 'njf_1' ),
                'display_from' => 30,
            )
        );

        $read = $this->read( $nx_id );
        $this->assertCount( 2, $read, 'The submission outside the period is left out.' );
        $this->assertIsInt( $read[0]['timestamp'] );
        unset( $read[0]['timestamp'], $read[1]['timestamp'] );
        $this->assertSame(
            array(
                'title'  => 'Contact Us',
                'Name'   => 'Jane Doe',
                'Email'  => 'jane@example.org',
                'Guests' => '4',
                'Colors' => 'red,green',
                'Sizes'  => 's,m,l',
                'Note'   => 'See you: at 5; ok?',
            ),
            $read[0]
        );
        $this->assertSame(
            array(
                'title'  => 'Contact Us',
                'Name'   => 'Rahim',
                'Email'  => '',
                'Guests' => 0,
                'Colors' => '',
                'Sizes'  => 'xl,xxl',
                'Note'   => '',
            ),
            $read[1]
        );
    }

    /** A live Ninja Forms submission. */
    public function test_a_new_ninja_forms_submission_is_stored() {
        $nx_id = $this->notification( 'form', 'njf', 'form_theme-one', array( 'form_list' => 'njf_1' ) );
        $saved = ExtensionFactory::get_instance()->get( 'njf' )->save_new_records(
            array(
                'form_id'  => 1,
                'settings' => array( 'title' => 'Contact Us' ),
                'fields'   => array(
                    array(
                        'key'   => 'name_1',
                        'value' => 'Jane',
                    ),
                    array(
                        'key'   => 'colors_2',
                        'value' => array( 'red', 'green' ),
                    ),
                ),
            )
        );
        $this->assertTrue( $saved );
        $read = $this->read( $nx_id );
        $this->assertCount( 1, $read );
        $this->assertSame( 'Jane', $read[0]['Name'] );
        $this->assertSame( array( 'red', 'green' ), $read[0]['Colors'] );
        $this->assertSame( 'Contact Us', $read[0]['title'] );
    }

    /** Field tags from both shapes of the form configuration. */
    public function test_ninja_forms_field_tags_are_listed() {
        $njf = ExtensionFactory::get_instance()->get( 'njf' );
        // phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Ninja Forms keeps this as serialized text.
        $this->assertSame( array( 'Name', 'Email' ), $njf->keys_generator( serialize( array( 'name_1', 'email', 'submit' ) ) ) );
        $rows = array(
            array( 'cells' => array( array( 'fields' => array( 'name_1' ) ) ) ),
            array( 'cells' => array( array( 'fields' => array() ) ) ),
            array( 'cells' => array( array( 'fields' => array( 'city_2' ) ) ) ),
        );
        $this->assertSame( array( 'Name', 'City' ), $njf->keys_generator( serialize( $rows ) ) );
        $this->assertSame( array(), $njf->keys_generator( serialize( array() ) ) );
        // phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
    }

    /** A WPForms submission. */
    public function test_wpforms_submission_is_stored() {
        $nx_id = $this->notification( 'form', 'wpf', 'form_theme-one', array( 'form_list' => 'wpf_7' ) );
        ExtensionFactory::get_instance()->get( 'wpf' )->save_new_records(
            array(
                array(
                    'id'    => 0,
                    'type'  => 'name',
                    'value' => 'Jane Doe',
                ),
                array(
                    'id'    => 1,
                    'type'  => 'email',
                    'value' => 'jane@example.org',
                ),
                array(
                    'id'    => 2,
                    'type'  => 'number',
                    'value' => 3,
                ),
                array(
                    'id'    => 3,
                    'type'  => 'select',
                    'value' => '',
                ),
            ),
            array(
                'fields' => array(
                    0 => array(
                        'first' => 'Jane',
                        'last'  => 'Doe',
                    ),
                ),
            ),
            array(
                'id'       => 7,
                'settings' => array( 'form_title' => 'Quote' ),
            ),
            1
        );
        $read = $this->read( $nx_id );
        $this->assertCount( 1, $read );
        $this->assertIsInt( $read[0]['timestamp'] );
        unset( $read[0]['timestamp'] );
        $this->assertSame(
            array(
                '0_first_name' => 'Jane',
                '0_last_name'  => 'Doe',
                '0_name'       => 'Jane Doe',
                'email'        => 'jane@example.org',
                '1_email'      => 'jane@example.org',
                '2_number'     => 3,
                '3_select'     => '',
                'title'        => 'Quote',
                'id'           => 7,
            ),
            $read[0]
        );
    }

    /**
     * Entry data in the shape each source saves.
     *
     * @return array<string, array>
     */
    public static function source_data() {
        return array(
            'contact form 7' => array(
                'cf7',
                array(
                    'your-name'  => 'Jane',
                    'your-email' => 'jane@example.org',
                    'email'      => 'jane@example.org',
                    'colors'     => array( 'red', 'green' ),
                    'accept'     => '1',
                    'title'      => 'Contact',
                    'id'         => 12,
                    'timestamp'  => 1760000000,
                ),
            ),
            'woocommerce'    => array(
                'woocommerce',
                array(
                    'status'     => 'wc-completed',
                    'country'    => 'Bangladesh',
                    'city'       => 'Dhaka',
                    'ip'         => '192.0.2.10',
                    'order_id'   => 101,
                    'product_id' => 55,
                    'title'      => 'Blue T-Shirt',
                    'link'       => 'https://example.org/product/blue/',
                    'timestamp'  => 1760000000,
                    'name'       => 'Jane D',
                    'email'      => 'jane@example.org',
                ),
            ),
            'other values'   => array(
                'custom_notification',
                array(
                    'zero'   => 0,
                    'float'  => 4.5,
                    'yes'    => true,
                    'no'     => false,
                    'none'   => null,
                    'nested' => array( 'icons' => array( '1x' => 'https://example.org/i.png' ) ),
                    'bangla' => 'জানুয়ারি',
                ),
            ),
        );
    }

    /**
     * Saved one by one and in a batch, the data reads back the same.
     *
     * @dataProvider source_data
     *
     * @param string $source Source.
     * @param array  $data   Entry data.
     */
    public function test_entry_data_reads_back_the_same( $source, $data ) {
        $nx_id = 990001;
        $entry = array(
            'nx_id'     => $nx_id,
            'source'    => $source,
            'entry_key' => 'one',
            'data'      => $data,
        );
        $this->assertNotEmpty( Entries::get_instance()->insert_entry( $entry ) );
        Entries::get_instance()->insert_entries( array( $entry, $entry ) );

        $this->assertSame( array( $data, $data, $data ), $this->read( $nx_id ) );
        $this->assertSame( array_fill( 0, 3, serialize( $data ) ), $this->stored( $nx_id ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The stored text itself is compared.

        $merged = Entries::get_instance()->get_entries( $nx_id );
        $this->assertCount( 3, $merged );
        foreach ( $data as $key => $value ) {
            $this->assertSame( $value, $merged[0][ $key ] );
        }
    }

    /** The entry's own time is used as its creation time. */
    public function test_the_entry_time_is_kept() {
        Entries::get_instance()->insert_entry(
            array(
                'nx_id'  => 990002,
                'source' => 'cf7',
                'data'   => array(
                    'title'     => 'Contact',
                    'timestamp' => 1760000000,
                ),
            )
        );
        $rows = Database::get_instance()->get_posts( Database::$table_entries, '*', array( 'nx_id' => 990002 ) );
        $this->assertSame( gmdate( 'Y-m-d H:i:s', 1760000000 ), $rows[0]['created_at'] );
    }

    /** Rows without readable data are still listed. */
    public function test_rows_without_readable_data_do_not_stop_the_list() {
        global $wpdb;
        foreach ( array( '', 'a:2:{i:0;s:3:"red";}' ) as $text ) {
            $wpdb->insert(
                $wpdb->prefix . 'nx_entries',
                array(
                    'nx_id'  => 990003,
                    'source' => 'cf7',
                    'data'   => $text,
                )
            );
        }
        $this->assertCount( 2, Entries::get_instance()->get_entries( 990003 ) );
    }

    /** Notification settings keep their values and types. */
    public function test_notification_settings_read_back_the_same() {
        $extra = array(
            'form_list'             => 'njf_1',
            'notification-template' => array(
                'first_param'  => 'tag_name',
                'second_param' => 'recently contacted via',
            ),
            'link_button'           => false,
            'display_for'           => 5,
        );
        $nx_id = $this->notification( 'form', 'njf', 'form_theme-one', $extra );
        $post  = PostType::get_instance()->get_post( $nx_id );
        foreach ( $extra as $key => $value ) {
            $this->assertSame( $value, $post[ $key ], $key );
        }
        $row = Database::get_instance()->get_post( Database::$table_posts, $nx_id );
        $this->assertIsArray( $row['data'] );
        $this->assertSame( $extra['notification-template'], $row['data']['notification-template'] );
    }

    /** The public payload of a form notification. */
    public function test_a_form_entry_reaches_the_front_end() {
        $nx_id = $this->notification(
            'form',
            'njf',
            'form_theme-one',
            array(
                'form_list'             => 'njf_1',
                'notification-template' => array(
                    'first_param' => 'tag_name',
                    'third_param' => 'tag_title',
                ),
            )
        );
        $time  = time() - HOUR_IN_SECONDS;
        Entries::get_instance()->insert_entry(
            array(
                'nx_id'     => $nx_id,
                'source'    => 'njf',
                'entry_key' => 'njf_1',
                'data'      => array(
                    'title'     => 'Contact Us',
                    'Name'      => 'Jane',
                    'name'      => 'Jane',
                    'timestamp' => $time,
                ),
            )
        );
        $result  = FrontEnd::get_instance()->get_notifications_data( array( 'active' => array( $nx_id ) ) );
        $entries = $result['active'][ $nx_id ]['entries'];
        $this->assertCount( 1, $entries );
        $this->assertSame( 'Jane', $entries[0]['name'] );
        $this->assertSame( 'Contact Us', $entries[0]['title'] );
        $this->assertSame( $time, $entries[0]['timestamp'] );
    }
}

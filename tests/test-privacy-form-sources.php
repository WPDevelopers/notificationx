<?php
/**
 * Erase and export of contact form and FluentCart entries through
 * WordPress's own list of personal data tools. Test data only.
 *
 * It uses no NotificationX privacy class directly, so the same file also runs
 * on a version without the tools, where the personal data stays.
 *
 * @package NotificationX
 */

use NotificationX\Admin\Entries;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\Extensions\FluentCart\FluentCart;
use NotificationX\Extensions\FluentForm\FluentForm;
use NotificationX\Extensions\WPF\WPForms;

/**
 * Contact form and FluentCart entries in WordPress's personal data tools.
 */
class Test_Privacy_Form_Sources extends WP_UnitTestCase {

    /** The test person's email. */
    const EMAIL = 'jane.tester@example.test';

    /** Parts of the test person's data that must not be left anywhere. */
    const PERSONAL = array( 'Jane', 'Tester', 'jane.tester', 'Private words', '192.0.2.10', '555-0100', 'NID-77' );

    /**
     * The notification the entries belong to.
     *
     * @var int
     */
    private $nx_id;

    /** Creates the notification. */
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

    /**
     * Makes the entries' notification a contact form one.
     *
     * @param string $source   Source.
     * @param array  $template Notification Template values.
     */
    private function form_notification( $source, $template ) {
        global $wpdb;
        $wpdb->update(
            Database::$table_posts,
            array(
                'type'   => 'form',
                'source' => $source,
                'data'   => maybe_serialize( array( 'notification-template' => $template ) ),
            ),
            array( 'nx_id' => $this->nx_id )
        );
    }

    /**
     * Saves an entry.
     *
     * @param array  $data   Entry data.
     * @param string $source Source.
     * @return int Entry ID.
     */
    private function entry( $data, $source ) {
        global $wpdb;
        $wpdb->insert(
            Database::$table_entries,
            array(
                'nx_id'      => $this->nx_id,
                'source'     => $source,
                'entry_key'  => $source . '_12',
                'data'       => maybe_serialize( $data ),
                'created_at' => '2026-12-01 10:00:00',
                'updated_at' => '2026-12-01 10:00:00',
            )
        );
        return (int) $wpdb->insert_id;
    }

    /**
     * The entry as stored now.
     *
     * @param int $entry_id Entry ID.
     * @return array|null
     */
    private function row( $entry_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- plugin table name.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::$table_entries . ' WHERE entry_id = %d', $entry_id ), ARRAY_A );
        if ( $row ) {
            $row['data'] = maybe_unserialize( $row['data'] );
        }
        return $row;
    }

    /**
     * Runs NotificationX's registered eraser or exporter page by page, as the Tools screens do.
     *
     * @param string $filter WordPress's list of erasers or exporters.
     * @return array[] One result per page.
     */
    private function run_tool( $filter ) {
        $out = array();
        foreach ( apply_filters( $filter, array() ) as $id => $tool ) {
            if ( 'notificationx' !== $id ) {
                continue;
            }
            $page = 1;
            do {
                $result = call_user_func( $tool['callback'], self::EMAIL, $page );
                $out[]  = $result;
            } while ( ! $result['done'] && $page++ < 100 );
        }
        return $out;
    }

    /**
     * Entry data in the shape each source saves it: the visitor's fields and
     * what the source itself writes about the form.
     */
    public function sources() {
        return array(
            // CF7::save_new_records(): the form's own tag names.
            'Contact Form 7'  => array(
                'cf7',
                array(
                    'your-name'    => 'Jane Tester',
                    'your-email'   => self::EMAIL,
                    'email'        => self::EMAIL,
                    'your-message' => 'Private words',
                    'topics'       => array( 'Jane', 'Other' ),
                    'form_id'      => 'NID-77',
                ),
                array(
                    'title'     => 'Contact',
                    'id'        => 12,
                    'timestamp' => 1796119200,
                ),
            ),
            // WPForms::save_new_records(): field ID and type.
            'WPForms'         => array(
                'wpf',
                array(
                    '1_first_name' => 'Jane',
                    '1_last_name'  => 'Tester',
                    '1_name'       => 'Jane Tester',
                    'email'        => self::EMAIL,
                    '2_email'      => self::EMAIL,
                    '3_textarea'   => 'Private words',
                    '4_phone'      => '555-0100',
                ),
                array(
                    'title'     => 'Contact',
                    'timestamp' => 1796119200,
                    'id'        => 12,
                    'entry__id' => '31',
                ),
            ),
            // NinjaForms::save_new_records(): the form's field keys, so `id` is a visitor's field.
            'Ninja Forms'     => array(
                'njf',
                array(
                    'your_name'  => 'Jane Tester',
                    'name'       => 'Jane Tester',
                    'email'      => self::EMAIL,
                    'textarea_1' => 'Private words',
                    'id'         => 'NID-77',
                ),
                array(
                    'title'     => 'Contact',
                    'timestamp' => 1796119200,
                ),
            ),
            // FluentForm::save_new_records(): names as a list and one by one.
            'Fluent Forms'    => array(
                'fluentform',
                array(
                    'ip'          => '192.0.2.10',
                    '_first_name' => 'Jane',
                    '_last_name'  => 'Tester',
                    'names'       => array(
                        'first_name' => 'Jane',
                        'last_name'  => 'Tester',
                    ),
                    'email'       => self::EMAIL,
                    'message'     => 'Private words',
                    'subject'     => 'From Jane',
                ),
                array(
                    'title'         => 'Contact',
                    'timestamp'     => 1796119200,
                    'submission_id' => 31,
                ),
            ),
            // Pro GravityForms::save_new_records(): input ID and label.
            'Gravity Forms'   => array(
                'grvf',
                array(
                    '1.3_first' => 'Jane',
                    '1.6_last'  => 'Tester',
                    '1_name'    => ' Jane Tester',
                    '2_email'   => self::EMAIL,
                    'email'     => self::EMAIL,
                    '3_message' => 'Private words',
                ),
                array(
                    'title'     => 'Contact',
                    'timestamp' => 1796119200,
                ),
            ),
            // Pro Elementor\From::new_record(): el_ and the field ID.
            'Elementor forms' => array(
                'elementor_form',
                array(
                    'el_name'         => 'Jane Tester',
                    'el_email'        => self::EMAIL,
                    'el_message'      => 'Private words',
                    'el_field_1a2b3c' => '555-0100',
                    'ip'              => '192.0.2.10',
                ),
                array(
                    'form_id' => 'a1b2c3d',
                    'title'   => 'Contact',
                ),
            ),
            // Pro FormWebhook\Payload::map().
            'Other Forms'     => array(
                'form_webhook',
                array(
                    'name'       => 'Jane Tester',
                    'first_name' => 'Jane',
                    'last_name'  => 'Tester',
                    'email'      => self::EMAIL,
                ),
                array(
                    'title'     => 'Contact',
                    'timestamp' => 1796119200,
                ),
            ),
        );
    }

    /**
     * The visitor's fields are emptied; the form and the time stay.
     *
     * @dataProvider sources
     *
     * @param string $source   Source.
     * @param array  $personal The visitor's fields.
     * @param array  $kept     What the source writes about the form.
     */
    public function test_erase_leaves_only_the_form_and_the_time( $source, $personal, $kept ) {
        $id = $this->entry( $personal + $kept, $source );
        $this->run_tool( 'wp_privacy_personal_data_erasers' );
        $row = $this->row( $id );
        $this->assertNotEmpty( $row, 'the entry is kept' );
        $left = wp_json_encode( $row['data'] );
        foreach ( self::PERSONAL as $text ) {
            $this->assertStringNotContainsString( $text, $left, "$source: personal data left" );
        }
        foreach ( $kept as $key => $value ) {
            $this->assertSame( $value, $row['data'][ $key ], "$source: $key" );
        }
        // The fields stay, without their values; plain name fields read "Someone".
        $this->assertSame( array_keys( $personal + $kept ), array_keys( $row['data'] ) );
        foreach ( $personal as $key => $value ) {
            $expected = in_array( $key, array( 'name', 'first_name' ), true ) ? 'Someone' : ( is_array( $value ) ? array_fill_keys( array_keys( $value ), '' ) : '' );
            $this->assertSame( $expected, $row['data'][ $key ], "$source: $key" );
        }
        $this->assertSame( '2026-12-01 10:00:00', $row['created_at'] );
    }

    /**
     * The export lists every value of the visitor's.
     *
     * @dataProvider sources
     *
     * @param string $source   Source.
     * @param array  $personal The visitor's fields.
     * @param array  $kept     What the source writes about the form.
     */
    public function test_export_lists_every_field( $source, $personal, $kept ) {
        $this->entry( $personal + $kept, $source );
        $results = $this->run_tool( 'wp_privacy_personal_data_exporters' );
        $values  = array();
        foreach ( $results as $result ) {
            foreach ( $result['data'] as $item ) {
                $values = array_merge( $values, wp_list_pluck( $item['data'], 'value' ) );
            }
        }
        array_walk_recursive(
            $personal,
            function ( $value ) use ( $values, $source ) {
                $this->assertContains( (string) $value, $values, $source );
            }
        );
    }

    /**
     * The field a notification's text starts with, under each form's own name for it.
     */
    public function name_fields() {
        return array(
            'Contact Form 7'  => array( 'Contact Form 7', 'your-name' ),
            'WPForms'         => array( 'WPForms', '1_first_name' ),
            'Ninja Forms'     => array( 'Ninja Forms', 'your_name' ),
            'Fluent Forms'    => array( 'Fluent Forms', '_first_name' ),
            'a list of names' => array( 'Fluent Forms', 'names' ),
            'Gravity Forms'   => array( 'Gravity Forms', '1.3_first' ),
            'Elementor forms' => array( 'Elementor forms', 'el_field_1a2b3c' ),
        );
    }

    /**
     * The notification then reads "Someone recently contacted via ...".
     *
     * @dataProvider name_fields
     *
     * @param string $name  Name in sources().
     * @param string $field The form's name field.
     */
    public function test_the_erased_name_field_reads_someone( $name, $field ) {
        list( $source, $personal, $kept ) = $this->sources()[ $name ];
        foreach ( array( 'first_param', 'res_first_param' ) as $param ) {
            $this->form_notification( $source, array( $param => 'tag_' . $field ) );
            $id = $this->entry( $personal + $kept, $source );
            $this->run_tool( 'wp_privacy_personal_data_erasers' );
            $data = $this->row( $id )['data'];
            $this->assertSame( 'Someone', $data[ $field ], $param );
            unset( $data[ $field ] );
            $this->assertSame( '', implode( '', array_filter( array_diff_key( $data, $kept, array( 'name' => 1 ) ), 'is_string' ) ), 'only the shown field' );
            foreach ( self::PERSONAL as $text ) {
                $this->assertStringNotContainsString( $text, wp_json_encode( $data ) );
            }
        }
    }

    /** An email or message field, a name left empty and the form's title don't become "Someone". */
    public function test_only_a_filled_name_field_reads_someone() {
        $data = array(
            'your-name' => '',
            'email'     => self::EMAIL,
            'message'   => 'Private words',
            'title'     => 'Contact',
        );
        foreach ( array(
            'your-name' => '',
            'email'     => '',
            'message'   => '',
            'title'     => 'Contact',
        ) as $field => $expected ) {
            $this->form_notification( 'cf7', array( 'first_param' => 'tag_' . $field ) );
            $id = $this->entry( $data, 'cf7' );
            $this->run_tool( 'wp_privacy_personal_data_erasers' );
            $this->assertSame( $expected, $this->row( $id )['data'][ $field ], $field );
        }
    }

    /** After an erase, saving the notification doesn't import the same submission again. */
    public function test_an_erased_submission_is_still_known() {
        $sources = $this->sources();
        foreach ( array( 'WPForms', 'Fluent Forms' ) as $name ) {
            list( $source, $personal, $kept ) = $sources[ $name ];
            $this->entry( $personal + $kept, $source );
            $this->run_tool( 'wp_privacy_personal_data_erasers' );
            $known = 'wpf' === $source
                ? WPForms::get_instance()->is_entry_exists( $this->nx_id, '31' )
                : FluentForm::get_instance()->is_submission_exists( $this->nx_id, 31 );
            $this->assertTrue( $known, $name );
            Entries::get_instance()->delete_entries( $this->nx_id );
        }
    }

    /** Only the person's own entries change. */
    public function test_someone_elses_form_entry_is_untouched() {
        $data = array(
            'your-name'    => 'Sam',
            'your-email'   => 'sam@example.test',
            'email'        => 'sam@example.test',
            'your-message' => 'Hi',
            'title'        => 'Contact',
            'id'           => 12,
            'timestamp'    => 1796119200,
        );
        $id   = $this->entry( $data, 'cf7' );
        $this->entry(
            array(
                'your-name' => 'Jane',
                'email'     => self::EMAIL,
                'title'     => 'Contact',
            ),
            'cf7'
        );
        $this->run_tool( 'wp_privacy_personal_data_erasers' );
        $this->assertSame( $data, $this->row( $id )['data'] );
    }

    /** The entry as FluentCart's own code builds it. */
    public function test_erase_covers_fluentcart_full_name() {
        $item     = (object) array(
            'post_title' => 'Blue Shirt',
            'post_id'    => 0,
            'unit_price' => 1500,
            'quantity'   => 2,
        );
        $customer = (object) array(
            'first_name' => 'Jane',
            'last_name'  => 'Tester',
            'email'      => self::EMAIL,
            'full_name'  => 'Jane Tester',
        );
        $data     = FluentCart::get_instance()->prepare_order_data( $item, $customer );
        $this->assertSame( 'Jane Tester', $data['full_name'] );
        $id = $this->entry( $data, 'fluentcart' );
        $this->run_tool( 'wp_privacy_personal_data_erasers' );
        $row  = $this->row( $id );
        $left = wp_json_encode( $row['data'] );
        foreach ( self::PERSONAL as $text ) {
            $this->assertStringNotContainsString( $text, $left );
        }
        $this->assertSame( 'Someone', $row['data']['full_name'] );
        $this->assertSame( 'Blue Shirt', $row['data']['title'] );
        $this->assertSame( 2, $row['data']['quantity'] );
    }

    /** A contact form source added later must be listed too. */
    public function test_every_registered_form_source_is_covered() {
        $covered = wp_list_pluck( $this->sources(), 0 );
        $found   = array();
        foreach ( ExtensionFactory::get_instance()->get_all() as $id => $extension ) {
            if ( is_object( $extension ) && 'form' === $extension->types ) {
                $found[] = $extension->id;
            }
        }
        $this->assertNotEmpty( $found );
        $this->assertSame( array(), array_values( array_diff( $found, $covered ) ) );
    }
}

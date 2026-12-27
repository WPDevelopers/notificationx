<?php
/**
 * Helper::decode_stored_value() and Helper::plain_value(): stored data comes
 * back as plain values only.
 *
 * NX_Test_Empty_Value is an empty class with no behaviour.
 *
 * @package NotificationX
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- These tests are about stored, serialized values.

use NotificationX\Core\Helper;

require_once __DIR__ . '/includes/class-nx-test-empty-value.php';

/** Plain values from stored data. */
class Test_Decode_Stored_Value extends WP_UnitTestCase {

    /**
     * Values that must come back exactly as maybe_unserialize() gives them.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function normal_values() {
        return array(
            'text'                   => array( 'Hello there' ),
            'empty text'             => array( '' ),
            'text with symbols'      => array( 'a:b; {c} "d" <e>' ),
            'text that looks close'  => array( 'a:1:hello' ),
            'number text'            => array( '42' ),
            'zero text'              => array( '0' ),
            'multibyte text'         => array( 'জানুয়ারি ☕' ),
            'integer'                => array( 42 ),
            'float'                  => array( 1.5 ),
            'true'                   => array( true ),
            'false'                  => array( false ),
            'null'                   => array( null ),
            'empty array'            => array( array() ),
            'list'                   => array( array( 'red', 'green' ) ),
            'nested array'           => array( array( 'a' => array( 'b' => array( 1, null, false, 'c' ) ) ) ),
            'serialized text'        => array( serialize( 'Hello' ) ),
            'serialized integer'     => array( serialize( 7 ) ),
            'serialized float'       => array( serialize( 1.5 ) ),
            'serialized true'        => array( serialize( true ) ),
            'serialized false'       => array( serialize( false ) ),
            'serialized null'        => array( serialize( null ) ),
            'serialized list'        => array( serialize( array( 'red', 'green' ) ) ),
            'serialized nested'      => array( serialize( array( 'a' => array( 'b' => array( 1, null, 'c' ) ) ) ) ),
            'serialized multibyte'   => array( serialize( array( 'name' => 'জানুয়ারি ☕' ) ) ),
            'spaces around the text' => array( '  ' . serialize( array( 'red' ) ) . "\n" ),
            'serialized twice'       => array( serialize( serialize( array( 'red' ) ) ) ),
            'damaged data'           => array( 'a:2:{i:0;s:3:"red";}' ),
            'wrong text length'      => array( 's:99:"short";' ),
        );
    }

    /**
     * Same result as maybe_unserialize().
     *
     * @dataProvider normal_values
     *
     * @param mixed $value Stored value.
     */
    public function test_normal_values_decode_as_before( $value ) {
        $this->assertSame( maybe_unserialize( $value ), Helper::decode_stored_value( $value ) );
    }

    /** An object becomes null. */
    public function test_an_object_is_dropped() {
        $this->assertNull( Helper::decode_stored_value( serialize( new NX_Test_Empty_Value() ) ) );
        $this->assertNull( Helper::decode_stored_value( new NX_Test_Empty_Value() ) );
        $this->assertNull( Helper::plain_value( new stdClass() ) );
    }

    /** Only the object goes. */
    public function test_an_object_inside_an_array_is_dropped_and_the_rest_is_kept() {
        $value    = array(
            'name' => 'Jane',
            'one'  => new NX_Test_Empty_Value(),
            'deep' => array( 'list' => array( 'red', new NX_Test_Empty_Value(), 'green' ) ),
            'last' => 5,
        );
        $expected = array(
            'name' => 'Jane',
            'one'  => null,
            'deep' => array( 'list' => array( 'red', null, 'green' ) ),
            'last' => 5,
        );
        $this->assertSame( $expected, Helper::plain_value( $value ) );
        $this->assertSame( $expected, Helper::decode_stored_value( serialize( $value ) ) );
        $this->assertInstanceOf( NX_Test_Empty_Value::class, $value['one'], 'The caller\'s own array is not changed.' );
    }

    /** One level of decoding, as before. */
    public function test_text_inside_an_array_is_not_decoded_again() {
        $text = serialize( new NX_Test_Empty_Value() );
        $this->assertSame( array( 'note' => $text ), Helper::decode_stored_value( serialize( array( 'note' => $text ) ) ) );
        $this->assertSame( $text, Helper::decode_stored_value( serialize( $text ) ) );
    }

    /** Dates keep their text. */
    public function test_a_date_object_becomes_date_text() {
        $date = new DateTime( '2026-03-04 05:06:07', new DateTimeZone( 'UTC' ) );
        $this->assertSame( '2026-03-04 05:06:07', Helper::plain_value( $date ) );
        $this->assertSame( array( 'timestamp' => '2026-03-04 05:06:07' ), Helper::plain_value( array( 'timestamp' => $date ) ) );
        $this->assertSame( array( 'timestamp' => '2026-03-04 05:06:07' ), Helper::decode_stored_value( serialize( array( 'timestamp' => $date ) ) ) );
        $this->assertSame( '2026-03-04 05:06:07', Helper::decode_stored_value( serialize( DateTimeImmutable::createFromMutable( $date ) ) ) );
    }

    /** Only real date text is kept. */
    public function test_an_object_that_only_looks_like_a_date_is_dropped() {
        $value                = new stdClass();
        $value->date          = 'tomorrow';
        $value->timezone_type = 3;
        $this->assertNull( Helper::decode_stored_value( serialize( $value ) ) );
        $value->date = array( '2026-03-04 05:06:07' );
        $this->assertNull( Helper::decode_stored_value( serialize( $value ) ) );
    }

    /** References are normal data. */
    public function test_values_shared_by_reference_are_kept() {
        $shared = 'red';
        $value  = array( &$shared, array( &$shared ) );
        $this->assertSame( array( 'red', array( 'red' ) ), Helper::decode_stored_value( serialize( $value ) ) );
    }

    /** Such an array gives null. */
    public function test_an_array_that_contains_itself_does_not_loop() {
        if ( PHP_VERSION_ID < 80000 ) {
            $this->markTestSkipped( 'PHP 7 only warns here.' );
        }
        $value    = array( 'red' );
        $value[1] = &$value;
        $this->assertNull( Helper::plain_value( $value ) );
    }

    /** A resource becomes null. */
    public function test_an_open_file_is_dropped() {
        $file = fopen( 'php://memory', 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In memory, no file.
        $this->assertSame( array( 'file' => null ), Helper::plain_value( array( 'file' => $file ) ) );
        fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
    }
}

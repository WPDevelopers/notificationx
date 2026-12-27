<?php
/**
 * A Ninja Forms notification can be saved when its form has no submission in
 * the chosen period.
 *
 * @package NotificationX
 */

use NotificationX\Core\Database;
use NotificationX\Extensions\ExtensionFactory;

require_once __DIR__ . '/includes/ninja-forms-stub.php';

/** No submissions in the period. */
class Test_Ninja_Forms_No_Submissions extends WP_UnitTestCase {

    /**
     * No submissions at all, and only old ones.
     *
     * @return array<string, array{0: array}>
     */
    public static function periods() {
        return array(
            'no submissions'       => array( array() ),
            'only old submissions' => array( array( '-60 days', '-45 days' ) ),
        );
    }

    /**
     * Nothing to show is not an error.
     *
     * @dataProvider periods
     *
     * @param string[] $dates Submission dates.
     */
    public function test_a_form_without_recent_submissions_gives_no_entries( $dates ) {
        NX_Test_Ninja_Forms::$fields      = array(
            1 => array(
                'type'  => 'textbox',
                'label' => 'Name',
            ),
        );
        NX_Test_Ninja_Forms::$submissions = array();
        foreach ( $dates as $date ) {
            NX_Test_Ninja_Forms::$submissions[] = new NX_Test_Ninja_Submission( array( 1 => 'Jane' ), $date );
        }
        $njf = ExtensionFactory::get_instance()->get( 'njf' );
        $this->assertSame( array(), $njf->get_submissions( 1, array( 'display_from' => 30 ) ) );

        $njf->get_notification_ready(
            array(
                'nx_id'        => 990201,
                'form_list'    => array( 'value' => 'njf_1' ),
                'display_from' => 30,
            )
        );
        $this->assertSame( array(), Database::get_instance()->get_posts( Database::$table_entries, '*', array( 'nx_id' => 990201 ) ) );
    }
}

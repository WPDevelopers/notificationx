<?php
/**
 * Stand-in for the parts of Ninja Forms that NinjaForms::get_submissions()
 * reads. Set NX_Test_Ninja_Forms::$fields and ::$submissions in the test.
 *
 * @package NotificationX
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.NamingConventions.PrefixAllGlobals, WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, Universal.Files.SeparateFunctionsFromOO -- Stand-ins for another plugin's names.

if ( ! class_exists( 'NX_Test_Ninja_Forms' ) ) {
    /** One form field. */
    class NX_Test_Ninja_Field {
        /**
         * Field ID.
         *
         * @var int
         */
        private $id;

        /**
         * Settings.
         *
         * @var array
         */
        private $settings;

        /**
         * Create the field.
         *
         * @param int   $id       Field ID.
         * @param array $settings Settings.
         */
        public function __construct( $id, $settings ) {
            $this->id       = $id;
            $this->settings = $settings;
        }

        /**
         * One setting.
         *
         * @param string $key Name.
         * @return mixed
         */
        public function get_setting( $key ) {
            return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : false;
        }

        /**
         * All settings.
         *
         * @return array
         */
        public function get_settings() {
            return $this->settings;
        }

        /**
         * Field ID.
         *
         * @return int
         */
        public function get_id() {
            return $this->id;
        }
    }

    /** One submission. */
    class NX_Test_Ninja_Submission {
        /**
         * Field ID => value.
         *
         * @var array
         */
        private $values;

        /**
         * Submission date.
         *
         * @var string
         */
        private $date;

        /**
         * Create the submission.
         *
         * @param array  $values Field ID => value.
         * @param string $date   Date, any strtotime() text.
         */
        public function __construct( $values, $date = 'now' ) {
            $this->values = $values;
            $this->date   = $date;
        }

        /**
         * Date.
         *
         * @param string $format Date format.
         * @return string
         */
        public function get_sub_date( $format ) {
            return gmdate( $format, strtotime( $this->date ) );
        }

        /**
         * Form title.
         *
         * @return string
         */
        public function get_form_title() {
            return 'Contact Us';
        }

        /**
         * Submitted value.
         *
         * @param int $id Field ID.
         * @return mixed
         */
        public function get_field_value( $id ) {
            return isset( $this->values[ $id ] ) ? $this->values[ $id ] : '';
        }
    }

    /** The object Ninja_Forms() returns. */
    class NX_Test_Ninja_Forms {
        /**
         * Field ID => settings.
         *
         * @var array
         */
        public static $fields = array();

        /**
         * Submissions.
         *
         * @var NX_Test_Ninja_Submission[]
         */
        public static $submissions = array();

        /**
         * The form.
         *
         * @return $this
         */
        public function form() {
            return $this;
        }

        /**
         * Submissions of the form.
         *
         * @return NX_Test_Ninja_Submission[]
         */
        public function get_subs() {
            return self::$submissions;
        }

        /**
         * Fields of the form.
         *
         * @return NX_Test_Ninja_Field[]
         */
        public function get_fields() {
            $fields = array();
            foreach ( self::$fields as $id => $settings ) {
                $fields[ $id ] = new NX_Test_Ninja_Field( $id, $settings );
            }
            return $fields;
        }
    }
}

if ( ! class_exists( 'WPN_Helper' ) ) {
    /** Ninja Forms helper. */
    class WPN_Helper {
        /**
         * Returns the label unchanged.
         *
         * @param string $value Label.
         * @return string
         */
        public static function maybe_escape_csv_column( $value ) {
            return $value;
        }
    }
}

if ( ! function_exists( 'Ninja_Forms' ) ) {
    /**
     * Ninja Forms instance.
     *
     * @return NX_Test_Ninja_Forms
     */
    function Ninja_Forms() {
        return new NX_Test_Ninja_Forms();
    }
}

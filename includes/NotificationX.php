<?php

/**
 * NotificationX File
 *
 * @package NotificationX
 */

namespace NotificationX;

use NotificationX\Admin\Admin;
use NotificationX\Admin\Cron;
use NotificationX\Admin\EntriesMailReceiver;
use NotificationX\Admin\Settings;
use NotificationX\Blocks\Blocks;
use NotificationX\Core\CardSize;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Core\QuickBuild;
use NotificationX\Core\REST;
use NotificationX\Core\Targeting;
use NotificationX\Core\Upgrader;
use NotificationX\Extensions\GlobalFields;
use NotificationX\FrontEnd\FrontEnd;
use NotificationX\Types\TypeFactory;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\ThirdParty\WPML;
use NotificationX\Core\WPDRoleManagement;
use NotificationX\ThirdParty\VisualPortfolio;
use NotificationX\Extensions\Elementor\ElementorManager;

/**
 * Plugin Engine.
 * @method static NotificationX get_instance($args = null)
 */
class NotificationX {
    /**
     * Instance of NotificationX
     * @var NotificationX
     */
    use GetInstance;
    /**
     * Option flag recording that NotificationX has already gone through its
     * initial (first-ever) activation on this site.
     *
     * Set on the first activation and seeded for pre-existing installs by
     * Upgrader, so a re-activation is never mistaken for a first run.
     *
     * @since 3.3.0
     */
    const FIRST_ACTIVATION_OPTION = 'nx_first_activation';
    /**
     * Settings
     * @var Settings
     */
    public $settings;
    /**
     * WP_CLI
     * @var boolean
     */
    public static $WP_CLI = false;
    /**
     * Invoked initially.
     */
    public function __construct() {
        static::$WP_CLI = defined('WP_CLI') && WP_CLI;
        // `delete_transient( 'nx_builder_fields' )` is how the builder cache is
        // cleared, by this plugin, by NotificationX Pro and by older code. The
        // values are stored under builder_fields_key(), so act on the action
        // that delete_transient() fires for the name, whoever calls it.
        add_action('delete_transient_' . self::BUILDER_FIELDS_TRANSIENT, [$this, 'clear_builder_cache']);
        $this->settings = Settings::get_instance([
            'key'         => 'notificationx',
            'auto_commit' => true,
            'debug'       => false,
            'store'       => 'options',
        ]);

        $args = Settings::get_instance()->get_role_map();
        new WPDRoleManagement($args);

        Upgrader::get_instance();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
        if (is_admin() || empty($_GET['frontend']) || $_GET['frontend'] != true) {
            Admin::get_instance();
        }
        FrontEnd::get_instance();
        CardSize::get_instance();
        add_action('admin_init', [$this, 'maybe_redirect'], 10);
        add_action('init', [$this, 'init'], 10);
        add_action('plugins_loaded', array($this, 'init_extension'));
        add_filter('nx_pro_alert_popup', array($this, 'pro_alert_popup'));
        add_action( 'init', [ $this, 'register_custom_image_size' ] );
        /**
         * Register all REST Endpoint
         */
        REST::get_instance();
        // Country/user-role targeting for ALL notification types (decoupled from the bar module).
        Targeting::get_instance();
        Cron::get_instance();
        QuickBuild::get_instance();
        Blocks::get_instance();

        CoreInstaller::get_instance(basename(NOTIFICATIONX_FILE, '.php'));

        // 3rd Party features.
        WPML::get_instance();
        VisualPortfolio::get_instance();
        if ( did_action( 'elementor/loaded' ) ) {
            ElementorManager::get_instance();
        } else {
            add_action( 'elementor/loaded', [ ElementorManager::class, 'get_instance' ] );
        }
        EntriesMailReceiver::get_instance();

        // MCP server (AI-assistant integration). Progressive enhancement:
        // loads only on a capable PHP runtime and stays off until enabled.
        \NotificationX\MCP\Bootstrap::init();
    }
    /**
     * The Plugin Activator
     * @return void
     */
    public function activator(){
        // nx_activated
        Database::get_instance()->Create_DB();

        // A first-ever activation is the only moment the onboarding wizard may
        // be auto-launched; an abandoned wizard still counts as "already
        // activated", so re-activations never force it again.
        $is_first_activation = ! self::has_activated_before();
        if ( $is_first_activation ) {
            update_option( self::FIRST_ACTIVATION_OPTION, time(), 'no' );
        }

		if( ! static::$WP_CLI && current_user_can( 'delete_users' ) ) {
			set_transient( 'nx_activated', $is_first_activation ? 'first' : 'again', 30 );
		}

        // Usage insights are normally wired up on `init`, which WordPress has
        // already fired by the time it activates a plugin — so the
        // register_activation_hook() callback registered inside the insights
        // constructor never runs and the tracking event is left unscheduled.
        // Build the instance and run its activation routine explicitly here. It
        // schedules the tracking event only for a site that already opted in
        // (a re-activation); a new install sends nothing until it opts in.
        Admin::get_instance()->plugin_usage_insights()->activate_this_plugin();

        Upgrader::get_instance()->clear_transient();
    }

    /**
     * Whether NotificationX has already gone through its initial activation on
     * this site — i.e. it has been activated before, regardless of whether the
     * Setup Wizard was ever opened or completed.
     *
     * @since 3.3.0
     * @return bool
     */
    public static function has_activated_before() {
        return (bool) get_option( self::FIRST_ACTIVATION_OPTION, false );
    }

    public function maybe_redirect(){
        if( static::$WP_CLI || wp_doing_ajax() ) {
            return;
        }
        // Bail if no activation transient is set.
        $activation = get_transient( 'nx_activated' );
        if ( ! $activation ) {
            return;
        }
        // Delete the activation transient.
        delete_transient( 'nx_activated' );

        if ( ! is_multisite() ) {
            // Only a genuine first-ever activation may launch the onboarding
            // Setup Wizard (and only while it has not been completed/skipped).
            // Every returning activation lands on the dashboard, as before.
            // Transients written by an older version hold `true`, which is
            // treated as a returning activation.
            $is_first_activation = ( 'first' === $activation );
            $page                = ( $is_first_activation && ! \NotificationX\Core\SetupWizard::is_completed() ) ? 'nx-setup-wizard' : 'nx-dashboard';
            wp_safe_redirect( add_query_arg( array(
                'page'		=> $page
            ), admin_url( 'admin.php' ) ) );
        }
    }

    public function init_extension() {
        // TypeFactory::get_instance();
        ExtensionFactory::get_instance();
    }

    public function init() {
        /**
         * Run All Actions and Filters
         * for GOOD.
         */
        // load_plugin_textdomain( 'notificationx', false, dirname( plugin_basename( NOTIFICATIONX_FILE ) ) . '/languages' );

        //  @todo remove
        if(defined('NX_DEBUG') && NX_DEBUG){
            add_action('wp_ajax_nx', [$this, 'get_tabs']); // executed when logged in
        }

        add_action( 'plugin_action_links_' . NOTIFICATIONX_BASENAME, array($this, 'nx_action_links'), 10, 1);
    }

    public function pro_alert_popup($args) {
        if ( !empty($args)){
            $args = wp_parse_args($args, [
                "showConfirmButton"=> true,
                "showCloseButton"=>true,
                "title" => __('Opps! This is PRO Feature.', 'notificationx'),
                "customClass"=> [
                    "container"=> 'pro-video-popup',
                    "closeButton"=> 'pro-video-close-button',
                    "icon"=> 'pro-video-icon',
                    "title"=> 'pro-video-title',
                    "content"=> 'pro-video-content',
                    "actions"=> 'nx-pro-alert-actions',
                    "confirmButton"=> 'pro-video-confirm-button',
                    "denyButton"=> 'pro-video-deny-button',
                ],
            ]);
        }
        return $args;
    }

    /**
     * This function is hooked
     * @hooked plugin_action_links_
     * @param array $links
     * @return array
     * @since 1.2.4
     */
    public function nx_action_links( $links ) {
        $deactivate_link = isset( $links['deactivate'] ) ? $links['deactivate'] : '';
        unset($links['deactivate']);
		$links['settings'] = '<a href="' . admin_url('admin.php?page=nx-settings') . '">' . __('Settings','notificationx') .'</a>';
		if( ! empty( $deactivate_link ) ) {
			$links['deactivate'] = $deactivate_link;
		}
        if( ! is_plugin_active('notificationx-pro/notificationx-pro.php' ) ) {
            $links['pro'] = '<a href="' . esc_url('https://notificationx.com/#pricing') . '" target="_blank" style="color: #349e34;"><b>' . __('Go Pro','notificationx') .'</b></a>';
        }
        return $links;
    }

    /**
     * Checks whether pro plugin is active.
     *
     * @return boolean
     */
    public static function is_pro() {
        return class_exists('\NotificationXPro\NotificationX');
    }

    /**
     * Notification types that only NotificationX Pro renders.
     *
     * Free 3.3.4 removed their frontend code (Growth Alert, Cart Peek,
     * Discount Alert). Pro older than Admin::MIN_PRO_VERSION does not ship
     * that code either, so these types cannot render with it. Free Shipping
     * Progress and Order Soon (Pro 3.3.1) never had free code.
     *
     * Flashing Tab is not listed: Pro 3.2.3 already has its own Flashing Tab
     * script.
     *
     * @since 3.3.4
     */
    const PRO_RENDERED_TYPES = [ 'inline', 'woocommerce_cart_peek', 'offer_announcement', 'free_shipping_progress', 'order_soon' ];

    /**
     * Whether a notification of this type cannot render on this site.
     *
     * True for a PRO_RENDERED_TYPES type when NotificationX Pro is not
     * active or is older than Admin::MIN_PRO_VERSION. The frontend skips such
     * notifications instead of rendering them without their theme code.
     *
     * @since 3.3.4
     * @param string $type Notification type id.
     * @return bool
     */
    public static function is_type_unrenderable( $type ) {
        if ( ! is_string( $type ) || ! in_array( $type, self::PRO_RENDERED_TYPES, true ) ) {
            return false;
        }
        return ! self::is_pro() || Admin::pro_needs_update();
    }

    /**
     * Themes that only NotificationX Pro renders.
     *
     * Free 3.3.5 removed the frontend code of the Pro Exit Intent themes
     * (WordPress.org Guideline 5, issue #184). Pro renders them through the
     * `nx_exit_intent_theme` frontend filter from 3.2.5, the
     * Admin::MIN_PRO_VERSION of free 3.3.5.
     *
     * @since 3.3.5
     */
    const PRO_RENDERED_THEMES = [
        'exit_intent_custom_theme-two',
        'exit_intent_custom_theme-five',
        'exit_intent_custom_theme-six',
        'exit_intent_custom_theme-seven',
    ];

    /**
     * Whether a notification's theme cannot render on this site.
     *
     * True for a PRO_RENDERED_THEMES theme when NotificationX Pro is not
     * active or is older than Admin::MIN_PRO_VERSION. An Exit Intent linked
     * to an Elementor design (`elementor_id`) or a block design
     * (`gutenberg_id`) renders that design instead of its theme, so it is
     * never skipped.
     *
     * @since 3.3.5
     * @param array $settings Notification settings.
     * @return bool
     */
    public static function is_theme_unrenderable( $settings ) {
        $theme = $settings['themes'] ?? '';
        if ( ! is_string( $theme ) || ! in_array( $theme, self::PRO_RENDERED_THEMES, true ) ) {
            return false;
        }
        if ( ! empty( $settings['elementor_id'] ) ) {
            return false;
        }
        // A block design (Build With Gutenberg) renders instead of the theme too.
        if ( ! empty( $settings['gutenberg_id'] ) && ( $settings['source'] ?? '' ) === 'exit_intent_custom' ) {
            return false;
        }
        return ! self::is_pro() || Admin::pro_needs_update();
    }
    /**
     * Get Tabs array in json.
     *
     * @return json
     */
    public function get_tabs() {
        $tabs = GlobalFields::get_instance()->tabs();
        // $tabs = Settings::get_instance()->get_form_data();
        $fields = $this->get_field_names($tabs['tabs']);
        wp_send_json($tabs);
    }
    /**
     * Convert `fields` associative array to numeric array recursively.
     * @todo improve implementation.
     *
     * @param array $arr
     * @return array
     */
    public function normalize($arr) {

        if (!empty($arr['fields'])) {
            $arr['fields'] = array_values($arr['fields']);
        }

        if (!empty($arr['options'])) {
            $arr['options'] = array_values($arr['options']);
        }

        if (!empty($arr['tabs'])) {
            $arr['tabs'] = array_values($arr['tabs']);
        }

        if (is_array($arr)) {
            foreach ($arr as $key => $value) {
                if (is_array($value)) {
                    $arr[$key] = $this->normalize($value);
                }
            }
        }
        return $arr;
    }

    public function normalize_post($settings) {
        $fields = $this->get_field_names();
        foreach ($fields as $key => $value) {
            if (!isset($settings[$key]) && isset($value['default'])) {
                $settings[$key] = $value['default'];
            }
            if (isset( $value['type'] ) && ($value['type'] == 'checkbox' || $value['type'] == 'toggle')) {
                $settings[$key] = (bool) (isset($settings[$key]) ? $settings[$key] : false);
            }
            if (isset( $value['type'] ) && $value['type'] == 'number') {
                $settings[$key] = isset($settings[$key]) ? $settings[$key] : 0;
                $settings[$key] = is_numeric($settings[$key]) ? $settings[$key] + 0 : 0;
            }
        }
        return $this->normalize_field_types($settings, $fields);
    }

    /**
     * Coerce stored values to the shape their consumers expect, without filling
     * defaults. Runs on every read (normalize_post()) and before every save
     * (PostType::save_post()), so MCP/REST callers that send the wrong JSON type
     * can neither store it nor fatal the front end with it.
     *
     * @param array      $settings Notification settings.
     * @param array|null $fields   Field list from get_field_names(); fetched when null.
     * @return array
     */
    public function normalize_field_types($settings, $fields = null) {
        if (!is_array($settings)) {
            return $settings;
        }
        if (null === $fields) {
            $fields = $this->get_field_names();
        }
        foreach ($fields as $key => $value) {
            if (!array_key_exists($key, $settings)) {
                continue;
            }
            if (!empty($value['multiple'])) {
                $settings[$key] = $this->normalize_multiple_value($settings[$key]);
            } elseif (isset($value['type']) && in_array($value['type'], self::STRING_FIELD_TYPES, true)) {
                $settings[$key] = $this->normalize_string_value($settings[$key]);
            } elseif (isset($value['type']) && in_array($value['type'], self::ROWS_FIELD_TYPES, true)) {
                $settings[$key] = $this->normalize_rows_value($settings[$key]);
            }
        }

        // The field list above comes from a cached builder config, so a field
        // whose module was off when it was built is missing from it. These keys
        // fatal the front end when they have the wrong type; always coerce them.
        foreach (self::GUARDED_FIELDS as $key => $shape) {
            if (!array_key_exists($key, $settings)) {
                continue;
            }
            if ('string' === $shape) {
                $settings[$key] = $this->normalize_string_value($settings[$key]);
            } elseif ('map' === $shape) {
                $settings[$key] = is_array($settings[$key]) ? $settings[$key] : (is_object($settings[$key]) ? (array) $settings[$key] : []);
            } elseif ('rows' === $shape) {
                $settings[$key] = $this->normalize_rows_value($settings[$key]);
            }
        }
        return $settings;
    }

    /**
     * Field types whose value every consumer treats as a string (explode(),
     * strtotime(), preg_match_all(), ...).
     */
    const STRING_FIELD_TYPES = ['text', 'textarea', 'date', 'timepicker', 'advanced-codeviewer'];

    /**
     * Field types whose value is a list of rows, each row an array.
     */
    const ROWS_FIELD_TYPES = ['advanced-repeater', 'repeater'];

    /**
     * Keys coerced even when they are missing from the cached field list.
     * `notification-template` is a `group` (param => tag map); `custom_contents`
     * is the Custom Notification repeater; `custom_ids` / `taxonomy_ids` are the
     * Pro "comma separated IDs" text fields that Locations explode().
     */
    const GUARDED_FIELDS = [
        'notification-template' => 'map',
        'custom_contents'       => 'rows',
        'custom_ids'            => 'string',
        'taxonomy_ids'          => 'string',
    ];

    /**
     * MCP and REST saves store the JSON the caller sent, so a text field can
     * arrive as a list (e.g. custom_ids: [12, 34]). Join a list of scalars with
     * commas, the format these fields document; anything else becomes ''.
     *
     * @param mixed $value Stored value.
     * @return mixed The value unchanged when it is not an array/object.
     */
    public function normalize_string_value($value) {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                return '';
            }
        }
        return implode(',', $value);
    }

    /**
     * A repeater value must be a list of rows, each row an array. Drop anything
     * else, so row consumers (shuffle(), array_splice(), $row['key'] = ...)
     * never meet a string.
     *
     * @param mixed $value Stored value.
     * @return array
     */
    public function normalize_rows_value($value) {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (!is_array($value)) {
            return [];
        }
        $rows = [];
        foreach ($value as $key => $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (is_array($row)) {
                $rows[$key] = $row;
            }
        }
        return $rows;
    }

    /**
     * Multi-select fields (`'multiple' => true`) mostly declare `'default' => ''`,
     * and MCP / Quick Builder creates store that '' as-is. Consumers pass these
     * values to array_diff() / in_array(), which throw a TypeError on PHP 8 for a
     * string. Always hand out an array: '' and null become [], a single scalar
     * becomes [ scalar ].
     *
     * @param mixed $value Stored value.
     * @return array
     */
    public function normalize_multiple_value($value) {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value)) {
            return (array) $value;
        }
        if (null === $value || '' === $value || false === $value) {
            return [];
        }
        return [$value];
    }

    /**
     * Base name of the transient that holds the field list (name, type,
     * default, ...) derived from the builder fields. The stored name is
     * field_names_key(). See get_field_names().
     */
    const FIELD_NAMES_TRANSIENT = 'nx_builder_field_names';

    /**
     * Base name of the transient that holds the builder fields. The stored
     * name is builder_fields_key(). Deleting a transient of exactly this name
     * clears the cache: see clear_builder_cache().
     */
    const BUILDER_FIELDS_TRANSIENT = 'nx_builder_fields';

    /**
     * Option that counts how often the builder cache was cleared on this
     * site. It is part of the cache key, so a clear reaches every server and
     * every plugin version that shares the database.
     */
    const BUILDER_CACHE_GENERATION = 'nx_builder_cache_generation';

    /**
     * Field lists loaded in the current request, by site ID. Each site of a
     * network has its own modules and plugins, so its own list.
     *
     * @var array<int, array>
     */
    private $field_names = [];

    /**
     * The cache key each list in $field_names was loaded for, by site ID. A
     * list is reused only while the key is still the current one.
     *
     * @var array<int, string>
     */
    private $field_names_key = [];

    public function get_tab(){
        $tabs = get_transient( $this->builder_fields_key() );
        if(empty($tabs) || (defined('NX_DEBUG') && NX_DEBUG)){
            $tabs = $this->rebuild_builder_fields();
        }
        return $tabs;
    }

    /**
     * Everything outside the stored settings that the builder fields are
     * built from:
     * - NotificationX Pro switched or updated: its options (and which
     *   motion options it renders) are part of the fields.
     * - Elementor or Essential Blocks installed, switched on or off: the
     *   Notification Bar fields default is_elementor from Elementor and
     *   pick the install button and missing-plugin notice from them. A
     *   stale copy saved new Elementor bars with is_elementor off, which
     *   hid the builder preview.
     *
     * @return string
     */
    private function builder_environment() {
        $pro_version = defined('NOTIFICATIONX_PRO_VERSION') && self::is_pro() ? NOTIFICATIONX_PRO_VERSION : 'none';
        return implode('|', [
            $pro_version,
            class_exists('\Elementor\Plugin') ? 1 : 0,
            file_exists(WP_PLUGIN_DIR . '/elementor/elementor.php') ? 1 : 0,
            \NotificationX\Core\Helper::is_plugin_active('essential-blocks/essential-blocks.php') ? 1 : 0,
            // The Essential Blocks popup says Install or Activate (PressBar::load_plugin_dependencies()).
            file_exists(WP_PLUGIN_DIR . '/essential-blocks/essential-blocks.php') ? 1 : 0,
            // Exit Intent's "Build With Gutenberg" shows only where the block editor edits its designs.
            \NotificationX\Extensions\ExitIntent\GutenbergDesign::block_editor_available() ? 1 : 0,
        ]);
    }

    /**
     * The part of the cache key that says what the cached fields were built
     * from: this plugin's version, builder_environment() and the number of
     * times the cache was cleared.
     *
     * The state is in the key rather than compared with a stored copy, and a
     * change is never answered by deleting the cache. While an update is
     * being rolled out, servers with the old and the new plugin version share
     * one database; each then keeps its own copy. Deleting on a difference
     * made the two sides clear and rewrite about 1 MB on every request for as
     * long as both were live (NotificationX Pro issue #80).
     *
     * @return string
     */
    private function builder_cache_suffix() {
        return substr( md5( implode( '|', [
            NOTIFICATIONX_VERSION,
            $this->builder_environment(),
            (int) get_option( self::BUILDER_CACHE_GENERATION, 0 ),
        ] ) ), 0, 12 );
    }

    /**
     * Name of the transient that holds the builder fields for the plugin
     * version and environment of this request.
     *
     * @return string
     */
    public function builder_fields_key() {
        return self::BUILDER_FIELDS_TRANSIENT . '_' . $this->builder_cache_suffix();
    }

    /**
     * Name of the transient that holds the field list derived from the
     * builder fields of builder_fields_key().
     *
     * @return string
     */
    public function field_names_key() {
        return self::FIELD_NAMES_TRANSIENT . '_' . $this->builder_cache_suffix();
    }

    /**
     * Build the builder fields and cache them together with the field list
     * derived from them, so both expire at the same time.
     *
     * @return array The builder fields.
     */
    private function rebuild_builder_fields() {
        $tabs  = GlobalFields::get_instance()->tabs();
        $names = !empty($tabs['tabs']) ? $this->_get_field_names($tabs['tabs']) : [];
        // Read the keys after the build: building may load what the key depends on.
        set_transient( $this->builder_fields_key(), $tabs, DAY_IN_SECONDS );
        set_transient( $this->field_names_key(), $names, DAY_IN_SECONDS );
        $this->remember_field_names( $names );
        return $tabs;
    }

    /**
     * Keep a field list for the rest of the request.
     *
     * @param array $names
     * @return void
     */
    private function remember_field_names( $names ) {
        $site                           = get_current_blog_id();
        $this->field_names[$site]       = $names;
        $this->field_names_key[$site]   = $this->field_names_key();
    }

    /**
     * Clear the cached builder fields and the field list derived from them.
     *
     * Call it, or `delete_transient( 'nx_builder_fields' )`, after anything
     * the builder fields are built from changes that is not part of the cache
     * key: stored settings, module toggles, capabilities. The second form is
     * the one older code and NotificationX Pro use; it reaches this method
     * through the `delete_transient_nx_builder_fields` action.
     *
     * It deletes the two values of the current key and then moves the key on
     * for everyone, so a copy kept under another plugin version or another
     * environment is not served again either.
     *
     * @return void
     */
    public function clear_builder_cache() {
        delete_transient( $this->builder_fields_key() );
        delete_transient( $this->field_names_key() );
        update_option( self::BUILDER_CACHE_GENERATION, (int) get_option( self::BUILDER_CACHE_GENERATION, 0 ) + 1, true );
        $this->forget_field_names();
    }

    /**
     * Drop the field list kept for this request.
     *
     * @return void
     */
    public function forget_field_names() {
        $site = get_current_blog_id();
        unset( $this->field_names[$site], $this->field_names_key[$site] );
    }

    /**
     * Name, type, default, help, label and `multiple` of every builder field.
     *
     * normalize_post() needs this for every notification it reads, on the
     * front end too. The builder fields it comes from are large (about 840 KB
     * serialized), so the list is cached on its own (about 90 KB) and loaded
     * once per request. A store that cannot keep the large value (for example
     * an object cache with an item size limit) then costs at most one rebuild
     * per request instead of one per notification.
     *
     * @param array|null $tabs Fields to read instead of the builder's.
     * @return array
     */
    public function get_field_names($tabs = null){
        if(!empty($tabs)){
            return !empty($tabs['tabs']) ? $this->_get_field_names($tabs['tabs']) : [];
        }
        if(defined('NX_DEBUG') && NX_DEBUG){
            // Debug mode rebuilds the fields on every call.
            $tabs = $this->get_tab();
            return !empty($tabs['tabs']) ? $this->_get_field_names($tabs['tabs']) : [];
        }

        $site = get_current_blog_id();
        $key  = $this->field_names_key();
        if(isset($this->field_names[$site], $this->field_names_key[$site]) && $this->field_names_key[$site] === $key){
            return $this->field_names[$site];
        }

        $names = get_transient( $key );
        if(!is_array($names)){
            $large = $this->builder_fields_key();
            $tabs  = get_transient( $large );
            if(empty($tabs)){
                $this->rebuild_builder_fields();
                return $this->field_names[$site];
            }
            // The list was evicted while the builder fields were kept:
            // derive it, and let it expire with the fields.
            $names   = !empty($tabs['tabs']) ? $this->_get_field_names($tabs['tabs']) : [];
            $timeout = (int) get_option('_transient_timeout_' . $large);
            $ttl     = $timeout > time() ? $timeout - time() : DAY_IN_SECONDS;
            set_transient( $key, $names, $ttl );
        }
        $this->remember_field_names( $names );
        return $names;
    }

    public function get_field($field_name){
        $fields = $this->get_field_names();
        if(!empty($fields[$field_name])){
            return $fields[$field_name];
        }
    }

    // @todo maybe remove if not used in future.
    public function _get_field_names($fields, $names = []) {
        foreach ($fields as $key => $field) {
            if (empty($field['type'])) {
                $names = $this->_get_field_names($field['fields'], $names);
            } else if ($field['type'] == 'section' || $field['type'] == 'group') { //
                $_names = $this->_get_field_names($field['fields'], []);
                if ($field['type'] == 'section')
                    $names = array_merge($names, $_names);
                else
                foreach ($_names as $key => $value) {
                    $names[$field['name']][$key] = [
                        'type'         => $value['type'],
                        'default'      => isset($value['default']) ? $value['default'] : '',
                        'help'         => isset($value['help']) ? $value['help'] : '',
                        'label'        => isset($value['label']) ? $value['label'] : '',
                        'parent_label' => isset($field['label']) ? $field['label'] : '',
                    ];
                }
            } elseif (!empty($field['name'])) {
                $names[$field['name']] = [
                    'type'     => $field['type'],
                    'default'  => isset($field['default']) ? $field['default'] : '',
                    'help'     => isset($field['help']) ? $field['help'] : '',
                    'label'    => isset($field['label']) ? $field['label'] : '',
                    'multiple' => isset($field['multiple']) ? $field['multiple'] : '',
                ];
            }
        }

        return $names;
    }

    function my_upgrade_function( $upgrader_object, $options ) {
        $current_plugin_path_name = plugin_basename( __FILE__ );

        if ($options['action'] == 'update' && $options['type'] == 'plugin' ) {
           foreach($options['plugins'] as $each_plugin) {
              if ($each_plugin==$current_plugin_path_name) {
                 // .......................... YOUR CODES .............

              }
           }
        }
    }

    
    public function register_custom_image_size() {
        add_image_size('_nx_notification_thumb_100_100', 100, 100, true);
        add_image_size('_nx_notification_thumb_200_200', 200, 200, true);
        add_image_size('_nx_notification_thumb_300_300', 300, 300, true);
        add_image_size('_nx_notification_thumb_400_400', 400, 400, true);
        add_image_size('_nx_notification_thumb_500_500', 500, 500, true);
    }

}

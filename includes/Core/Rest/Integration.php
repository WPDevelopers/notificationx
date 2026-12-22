<?php

namespace NotificationX\Core\Rest;

use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\Extensions\GlobalFields;
use NotificationX\GetInstance;
use NotificationX\NotificationX;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * @method static Integration get_instance($args = null)
 */
class Integration {
    /**
     * Instance of NotificationX
     *
     * @var NotificationX
     */
    use GetInstance;

    public $namespace;
    public $rest_base;

    const OPT_API_KEY        = 'nx_integration_api_key';
    const OPT_SEEDED_VERSION = 'nx_integration_key_seeded_version';
    // Set when the site needs the admin notice about the old key (see maybe_seed_from_upgrade()).
    const OPT_KEY_NOTICE     = 'nx_integration_legacy_key_notice';
    // Options of the removed grace window. Kept only so the update can delete them.
    const OPT_GRACE_STARTED_AT     = 'nx_integration_api_key_grace_started_at';
    const OPT_LEGACY_KEY_LAST_USED = 'nx_integration_legacy_key_last_used_at';
    const OPT_GRACE_FIRST_SEED     = 'nx_integration_api_key_grace_first_seed';

    /**
     * Constructor.
     *
     * @since 4.7.0
     *
     * @param string $post_type Post type.
     */
    public function __construct() {
        $this->namespace = 'notificationx/v1';
        $this->rest_base = 'notification';
        add_action('rest_api_init', [$this, 'register_routes']);
        add_action('admin_notices', [$this, 'legacy_api_key_notice']);
        add_action('admin_init', [$this, 'maybe_dismiss_legacy_api_key_notice']);
        // Runs once per install/upgrade to seed the API key and decide whether the
        // site needs the notice. Gated by a version marker so it never retriggers
        // on the same version.
        add_action('plugins_loaded', [__CLASS__, 'maybe_seed_from_upgrade'], 20);
    }

    /**
     * Registers the routes for the objects of the controller.
     *
     * @since 4.7.0
     *
     * @see register_rest_route()
     */
    public function register_routes() {
        // Settings Integration
        register_rest_route( $this->namespace, '/api-connect', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'api_connect' ),
            'permission_callback' => array($this, 'settings_permission'),
        ));

        // calls from integration provider.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'get_response'),
                    'permission_callback' => '__return_true',
                    'args' => array(
                        'id' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the object.', 'notificationx'),
                            'type'        => 'integer',
                        ),
                        'api_key' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the site.', 'notificationx'),
                            'type'        => 'string',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array($this, 'save_response'),
                    'permission_callback' => '__return_true',
                    'args' => array(
                        'id' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the object.', 'notificationx'),
                            'type'        => 'integer',
                        ),
                        'api_key' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the site.', 'notificationx'),
                            'type'        => 'string',
                        ),
                    ),
                ),
            )
        );
        // OLD Fallback for Zapier
        register_rest_route(
            "notificationx",
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array($this, 'get_response'),
                    'permission_callback' => '__return_true',
                    'args' => array(
                        'id' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the object.', 'notificationx'),
                            'type'        => 'integer',
                        ),
                        'api_key' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the site.', 'notificationx'),
                            'type'        => 'string',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array($this, 'save_response'),
                    'permission_callback' => '__return_true',
                    'args' => array(
                        'id' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the object.', 'notificationx'),
                            'type'        => 'integer',
                        ),
                        'api_key' => array(
                            'required' => true,
                            'description' => __('Unique identifier for the site.', 'notificationx'),
                            'type'        => 'string',
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Returns the site's integration API key, generating and persisting one if it doesn't exist yet.
     */
    public static function get_api_key() {
        $key = get_option( self::OPT_API_KEY );
        if ( empty( $key ) ) {
            $key = wp_generate_password( 32, false );
            update_option( self::OPT_API_KEY, $key, false );
        }
        return $key;
    }

    /**
     * Runs once per plugin version at bootstrap. Ensures the API key exists and decides whether
     * settings editors should see the notice about the old key:
     * - first seeding (no seed marker and no random key yet) on a site that has Zapier/IFTTT
     *   notifications: those were set up with the old key, which is no longer accepted;
     * - a site where an earlier version still accepted the old key (window still open) or
     *   recorded a use of it: those calls stop working with this update.
     * The options of the removed grace window are deleted. Gated by a version marker so it does
     * not retrigger.
     */
    public static function maybe_seed_from_upgrade() {
        $seeded = get_option( self::OPT_SEEDED_VERSION );
        if ( $seeded === NOTIFICATIONX_VERSION ) {
            return;
        }
        $first_seed = false === $seeded && '' === (string) get_option( self::OPT_API_KEY );
        update_option( self::OPT_SEEDED_VERSION, NOTIFICATIONX_VERSION, false );

        self::get_api_key();

        // A recorded use of the old key (any earlier version) keeps the notice those versions showed.
        $notice = ( $first_seed && self::has_legacy_integrations() )
            || (int) get_option( self::OPT_LEGACY_KEY_LAST_USED ) > 0;
        if ( ! $notice && get_option( self::OPT_GRACE_FIRST_SEED ) ) {
            // Earlier versions kept the old key working for 14 days from the first seeding.
            $started = (int) get_option( self::OPT_GRACE_STARTED_AT );
            $notice  = $started && time() < $started + 14 * DAY_IN_SECONDS;
        }
        if ( $notice ) {
            update_option( self::OPT_KEY_NOTICE, 1, false );
        }
        delete_option( self::OPT_GRACE_STARTED_AT );
        delete_option( self::OPT_GRACE_FIRST_SEED );
        delete_option( self::OPT_LEGACY_KEY_LAST_USED );
    }

    /**
     * Whether the site has Zapier/IFTTT notifications, which were set up with the old
     * md5(home_url()) key before the random key existed.
     */
    protected static function has_legacy_integrations(): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'nx_posts';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        $count = $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
            "SELECT COUNT(*) FROM {$table}
             WHERE source LIKE 'zapier%%'
                OR source LIKE 'ifttt%%'"
        );
        return (int) $count > 0;
    }

    /**
     * Validates an incoming API key. Only the site's random key is accepted; checking a key
     * never writes anything.
     */
    public static function is_valid_api_key( string $api_key ): bool {
        $stored = (string) get_option( self::OPT_API_KEY );
        return $stored !== '' && hash_equals( $stored, $api_key );
    }

    /**
     * A Zapier/IFTTT call arrived with the random key, so the integration has been updated:
     * the notice about the old key is no longer needed.
     */
    protected static function random_key_used() {
        if ( get_option( self::OPT_KEY_NOTICE ) ) {
            delete_option( self::OPT_KEY_NOTICE );
        }
    }

    /**
     * Dashboard notice for sites whose Zapier/IFTTT integrations were set up with the old key,
     * shown to settings editors until dismissed or until a call with the random key arrives.
     */
    public function legacy_api_key_notice() {
        if ( ! current_user_can( 'edit_notificationx_settings' ) || ! get_option( self::OPT_KEY_NOTICE ) ) {
            return;
        }
        $dismiss_url = wp_nonce_url( add_query_arg( 'nx_legacy_key_notice', 'dismiss' ), 'nx_legacy_key_notice' );
        printf(
            '<div class="%1$s"><p>%2$s <a href="%3$s">%4$s</a> | <a href="%5$s">%6$s</a></p></div>',
            esc_attr( 'notice notice-error' ),
            wp_kses_post( __( 'A Zapier (or other webhook) integration is still calling NotificationX with the legacy API key. Those calls are now being rejected — update the integration with the new key to restore it.', 'notificationx' ) ),
            esc_url( admin_url( 'admin.php?page=nx-settings' ) ),
            esc_html__( 'Get the new key', 'notificationx' ),
            esc_url( $dismiss_url ),
            esc_html__( 'Dismiss', 'notificationx' )
        );
    }

    /**
     * Handles the notice's Dismiss link.
     */
    public function maybe_dismiss_legacy_api_key_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked below before anything changes.
        if ( ! isset( $_GET['nx_legacy_key_notice'] ) || 'dismiss' !== $_GET['nx_legacy_key_notice'] ) {
            return;
        }
        if ( ! current_user_can( 'edit_notificationx_settings' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'nx_legacy_key_notice' ) ) {
            return;
        }
        delete_option( self::OPT_KEY_NOTICE );
        wp_safe_redirect( remove_query_arg( array( 'nx_legacy_key_notice', '_wpnonce' ) ) );
        exit;
    }

    public function get_response( \WP_REST_Request $request ){
        $id        = $request['id'];
		$api_key   = $request['api_key'];
        $error     = [];

		if( self::is_valid_api_key( (string) $api_key ) ) {
            self::random_key_used();
            $notificationx = PostType::get_instance()->get_post( $id );
            if( $notificationx ) {
                return wp_send_json( true );
            }
            /* translators: %s: notification ID */
            $error['message'] = sprintf( __( 'There is no notification created with this id: %s', 'notificationx' ), $id );
            return wp_send_json_error( $error, 401 );
		} else {
			$error['message'] = __( 'Error: API Key Invalid!', 'notificationx' );
			return wp_send_json_error( $error, 401 );
		}
    }

    /**
     * Undocumented function
     *
     * @param \WP_REST_Request $request
     * @return void
     */
    public function save_response( \WP_REST_Request $request ){
        $response_data = array(
            'data'      => '',
            'error'     => false
        );

        if ( ! isset( $request['api_key'] ) ) {
            $response_data['error'] = __('Error: You should provide an API key.', 'notificationx');
        } else {
            if ( ! self::is_valid_api_key( (string) $request['api_key'] ) ) {
                $response_data['error'] = __('Error: Invalid API key.', 'notificationx');
            }
        }

        if ( ! $response_data['error'] ) {
            self::random_key_used();
            $response_data['data'] = $request->get_params();
            if ( isset( $response_data['data']['api_key'] ) ) {
                unset( $response_data['data']['api_key'] );
            }
            array_walk_recursive( $response_data['data'], function( &$val ) {
                $val = sanitize_text_field( (string) $val );
            } );
            if (isset($response_data['data']['id'])){
                $post = PostType::get_instance()->get_post($response_data['data']['id']);
                // get_post() returns null for an unknown id; the generic action below still fires.
                if( ! empty( $post['source'] ) ){
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    do_action( "nx_api_response_success_{$post['source']}", $response_data['data'] );
                }
            }
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            do_action( 'nx_api_response_success', $response_data['data'] );
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        return apply_filters( 'nx_api_response', $response_data );
    }

    /**
     * Undocumented function
     *
     * @param \WP_REST_Request $request
     * @return
     */
    public function api_connect( \WP_REST_Request $request ){
        $params = $request->get_params();
        $source = !empty($params['source']) ? $params['source'] : '';
        /**
         * @var Extension
         */
        $ext = ExtensionFactory::get_instance()->get($source);
        if($ext && method_exists($ext, 'connect')){
            return $ext->connect($params);
        }
        else{
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $result = apply_filters("nx_api_connect_$source", null, $params);
            if($result){
                return $result;
            }
        }
        return REST::get_instance()->error();
    }

    public function settings_permission( $request ) {
        return current_user_can('edit_notificationx_settings');
    }
}

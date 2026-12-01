<?php

/**
 * Extension Factory
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Core;

use NotificationX\Admin\ImportExport;
use NotificationX\Types\ContactForm;
use NotificationX\Admin\Settings;
use NotificationX\CoreInstaller;
use NotificationX\Extensions\PressBar\PressBar;
use NotificationX\Extensions\ExitIntent\ExitIntentNotification;
use NotificationX\Admin\Reports\ReportEmail;
use NotificationX\Admin\EntriesMailReceiver;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\Extensions\Google\GoogleReviews;
use NotificationX\FrontEnd\FrontEnd;
use NotificationX\GetInstance;
use NotificationX\Types\NotificationBar;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;


/**
 * @method static REST get_instance($args = null)
 */
class REST {
    /**
     * Instance of REST
     *
     * @var REST
     */
    use GetInstance;

    private static $_namespace = 'notificationx';
    private static $_version = 1;

    public static function _namespace(){
        return  self::$_namespace . '/v' . self::$_version;
    }

    /**
     * Invoked Automatically
     */
    public function __construct(){
        Rest\Posts::get_instance();
        Rest\Integration::get_instance();
        Rest\Entries::get_instance();
        Rest\Analytics::get_instance();
        Rest\BulkAction::get_instance();
        Rest\Popup::get_instance();
        Rest\PreviewPages::get_instance();

        add_action('rest_api_init', [$this, 'register_routes']);
        add_filter('rest_post_dispatch', [$this, 'notice_get_headers'], 10, 3);
        add_filter('rest_pre_serve_request', [$this, 'send_preflight_max_age'], 20, 4);
        $enable_rest_api = Settings::get_instance()->get('settings.enable_rest_api', false);
        if($enable_rest_api){
            add_action('rest_authentication_errors', [$this, 'rest_authentication_errors'], 999);
            add_filter('bb_exclude_endpoints_from_restriction', [$this, 'bb_exclude_endpoints'], 10, 2);
        }


        // third party
        add_filter('jwt_auth_whitelist', [$this, 'jwt_whitelist']);
    }

    /**
     * Checks for a current route being requested, and processes the allowlist
     *
     * @param $access
     *
     * @return WP_Error|null|boolean
     */
    public function rest_authentication_errors( $access ) {
        $namespace = self::_namespace();
        $current_route = $this->get_current_route();
        if($access instanceof \WP_Error && ($current_route == "/$namespace/notice" || $current_route == "/$namespace/analytics" || $current_route == "/$namespace/delete-cookies")){
            return true;
        }

        // If we got all the way here, return the unmodified $access response
        return $access;
    }

    /**
     * Exclude endpoints from bbPress restriction
     *
     * @param array $endpoints
     * @param string $current_endpoint
     * @return array
     */
    public function bb_exclude_endpoints( $endpoints, $current_endpoint ) {
        $namespace   = self::_namespace();
        $endpoints[] = "/$namespace/notice";
        $endpoints[] = "/$namespace/analytics";
        $endpoints[] = "/$namespace/delete-cookies";
        $endpoints[] = "/$namespace/send-rating";
        return $endpoints;
    }

    /**
     * Current REST route getter.
     *
     * @return string
     */
    private function get_current_route() {
        $rest_route = $GLOBALS['wp']->query_vars['rest_route'];

        return ( empty( $rest_route ) || '/' == $rest_route ) ?
            $rest_route :
            untrailingslashit( $rest_route );
    }

    /**
     * Check if a given request has access to get items
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return \WP_Error|bool
     */
    public function read_permission( $request ) {
        return current_user_can('read_notificationx');
    }
    public function edit_permission( $request ) {
        return current_user_can('edit_notificationx');
    }
    public function settings_permission( $request ) {
        return current_user_can('edit_notificationx_settings');
    }
    public function activate_plugin_permission( $request ) {
        $params = $request->get_params();
        if(isset($params['is_installed'])){
            if($params['is_installed']){
                return current_user_can('activate_plugins');
            }
            else{
                return current_user_can('install_plugins');
            }
        }
        return current_user_can('activate_plugins') && current_user_can('install_plugins');
    }

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes() {
        $namespace = self::_namespace();
        register_rest_route( $namespace, '/builder', array(
            'methods'   => WP_REST_Server::READABLE,
            'callback'  => array( $this, 'get_builder' ),
            'permission_callback' => array($this, 'read_permission'),
        ));
        register_rest_route( $namespace, '/core-install', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'core_install' ),
            'permission_callback' => array($this, 'activate_plugin_permission'),
        ));
        // Elementor Import
        register_rest_route( $namespace, '/elementor/import', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'elementor_import' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));
        register_rest_route( $namespace, '/elementor/remove', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'elementor_remove' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));
        // Gutenberg Import
        register_rest_route( $namespace, '/gutenberg/import', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'gutenberg_import' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));
        register_rest_route( $namespace, '/gutenberg/remove', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'gutenberg_remove' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));
        // Exit Intent — Elementor Import / Remove
        register_rest_route( $namespace, '/exit-intent/elementor/import', array(
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => array( $this, 'exit_intent_elementor_import' ),
            'permission_callback' => array( $this, 'edit_permission' ),
        ));
        register_rest_route( $namespace, '/exit-intent/elementor/remove', array(
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => array( $this, 'exit_intent_elementor_remove' ),
            'permission_callback' => array( $this, 'edit_permission' ),
        ));
        // Reporting Import
        register_rest_route( $namespace, '/reporting-test', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'reporting_test' ),
            'permission_callback' => array($this, 'settings_permission'),
        ));

        // Entries Mail Receiver Test
        register_rest_route( $namespace, '/entries-mail-test', array(
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => array( $this, 'entries_mail_test' ),
            'permission_callback' => array( $this, 'settings_permission' ),
        ));

        // NX Settings
        register_rest_route($namespace, '/settings', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'save_settings' ),
                'permission_callback' => array($this, 'settings_permission'),
                'args'                => array(),
            ),
        ));

        // NX Settings
        register_rest_route($namespace, '/miscellaneous', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'miscellaneous' ),
                'permission_callback' => array($this, 'settings_permission'),
                'args'                => array(),
            ),
        ));

        // ajax select
        register_rest_route($namespace, '/get-data', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'get_data'),
                'permission_callback' => array($this, 'read_permission'),
                'args'                => [],
            ),
        ));
        // For Frontend Notice
        register_rest_route($namespace, '/notice', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'notice'),
                'permission_callback' => '__return_true',
                'args'                => [],
            ),
            // The same request as a GET. A page on another origin (Cross Domain
            // Notice) sends it this way, because a GET without custom headers
            // needs no CORS preflight. See notice_get_params().
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'notice'),
                'permission_callback' => '__return_true',
                'args'                => [],
            ),
        ));
        register_rest_route($namespace, '/delete-cookies', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array($this, 'delete_cookies'),
                'permission_callback' => '__return_true',
                'args'                => [],
            ),
        ));

        // For entries page.
        // register_rest_route($namespace, '/entries/(?P<nx_id>[0-9]+)', array(
        //     array(
        //         'methods'             => WP_REST_Server::READABLE,
        //         'callback'            => array($this, 'get_entries'),
        //         'permission_callback' => '__return_true',
        //         'args'                => [],
        //     ),
        // ));

        // import/export
        register_rest_route( $namespace, '/import', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( ImportExport::get_instance(), 'import' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));
        register_rest_route( $namespace, '/export', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( ImportExport::get_instance(), 'export' ),
            'permission_callback' => array($this, 'edit_permission'),
        ));

        // Admin notice for dashboard

        register_rest_route( $namespace, '/admin-notice-close', array(
            'methods'   => WP_REST_Server::EDITABLE,
            'callback'  => array( $this, 'nx_dashboard_admin_notice_close' ),
            'permission_callback' => array($this, 'read_permission'),
        ));
    }

    public function nx_dashboard_admin_notice_close( $request ){
        update_option('nx_admin_notice_close', true);
        return new \WP_REST_Response(array('success' => true), 200);
    }



    public function get_builder( $request ){
        return PostType::get_instance()->get_localize_scripts();
    }

    /**
     * Elementor Import for PressBar design.
     *
     * @param [type] $request
     * @return void
     */
    public function elementor_import( $request ){
        $params = $request->get_params();
        PressBar::get_instance()->create_bar_of_type_bar_with_elementor($params);
        return true;
    }

    /**
     * Elementor Import for PressBar design.
     *
     * @param [type] $request
     * @return void
     */
    public function elementor_remove( $request ){
        $params = $request->get_params();
        PressBar::get_instance()->delete_elementor_post($params['elementor_id']);
        return true;
    }

    /**
     * Exit Intent — Elementor import.
     * Creates an `nx_exit_intent` Elementor document from a packaged seed and
     * returns its ID + edit URL via wp_send_json_success(['context' => ...]).
     */
    public function exit_intent_elementor_import( $request ) {
        $params = $request->get_params();
        ExitIntentNotification::get_instance()->create_exit_intent_with_elementor( $params );
        return true;
    }

    /**
     * Exit Intent — Elementor remove. Deletes the linked `nx_exit_intent` post.
     */
    public function exit_intent_elementor_remove( $request ) {
        $params = $request->get_params();
        ExitIntentNotification::get_instance()->delete_elementor_post( $params['elementor_id'] ?? 0 );
        return true;
    }

    /**
     * Gutenberg Import for PressBar design.
     *
     * @param [type] $request
     * @return void
     */
    public function gutenberg_import( $request ){
        $params = $request->get_params();
        return PressBar::get_instance()->gutenberg_import($params);
    }

    /**
     * Gutenberg Import for PressBar design.
     *
     * @param [type] $request
     * @return void
     */
    public function gutenberg_remove( $request ){
        $params = $request->get_params();
        PressBar::get_instance()->gutenberg_remove($params['gutenberg_id']);
        return true;
    }

    /**
     * Analytics Reporting
     *
     * @param WP_REST_Request $request
     * @return void|boolean|array
     */
    public function reporting_test( $request ){
        return ReportEmail::get_instance()->reporting( $request );
    }

    public function entries_mail_test( $request ) {
        return EntriesMailReceiver::get_instance()->send_test( $request );
    }

    public function get_notificationX( $request ){
        if( $request->get_method() === 'GET' ) {
            return PostType::get_instance()->get_post_with_analytics();
        }
        if( $request->get_method() === 'POST' ) {
            $params = $request->get_params();
            return PostType::get_instance()->save_post($params);
        }
    }

    /**
     * Get data for specific type
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return \WP_Error|\WP_REST_Response
     */
    public function get_data( $request ){

        $params = $request->get_params();
        if( ! $request->has_param('type') ) {
            return $this->error( 'type' );
        }

        // Country targeting search is available for every notification type,
        // so route it by field regardless of the type/source.
        if ( ! empty( $params['field'] ) && $params['field'] === 'country_targeting' ) {
            return Targeting::restResponse( $request->get_json_params() );
        }

        switch( $params['type'] ) {
            case 'ContactForm' :
                return ContactForm::restResponse( $request->get_json_params() );
                break;
            case 'notification_bar' :
                return NotificationBar::restResponse( $request->get_json_params() );
                break;
            case 'reviews' :
                switch ($params['source']) {
                    case 'google_reviews':
                        return GoogleReviews::get_instance()->restResponse($request->get_json_params() );
                        break;

                    default:
                        # code...
                        break;
                }
                break;
            default:
            $extension = ExtensionFactory::get_instance()->get( $params['source'] );
                if (!empty($extension) && method_exists($extension, 'restResponse')) {
                    $result = $extension->restResponse($request->get_json_params());
                    return $result;
                }
                break;
        }

        return $this->error();
    }

    /**
     *
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return \WP_Error|\WP_REST_Response
     */
    public function save_settings($request) {
        //   $item = $this->prepare_item_for_database( $request );

        $result = Settings::get_instance()->save_settings($request->get_params());
        if($result){
            return rest_ensure_response([
                'success' => true,
            ]);
        }
        else{
            return rest_ensure_response([
                'success' => false,
            ]);
        }
    }

    /**
     *
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return \WP_REST_Response
     */
    public function miscellaneous($request) {
        $params = $request->get_params();

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $result = apply_filters('nx_rest_miscellaneous', null, $params);
        if($result !== null){
            return rest_ensure_response([
                'success' => true,
            ]);
        }
        else{
            return rest_ensure_response([
                'success' => false,
            ]);
        }
    }

    /**
     * Return notices for frontend.
     *
     * @param \WP_REST_Request $request Full data about the request.
     * @return void
     */
    public function notice($request) {
        $params = $request->get_params();
        if ( 'GET' === $request->get_method() ) {
            $params = $this->notice_get_params( $params );
        }
        return FrontEnd::get_instance()->get_notifications_data( $params );

    }

    /**
     * Notification ID lists of a `notice` request.
     */
    const NOTICE_ID_LISTS = [ 'global', 'active', 'pressbar', 'gdpr', 'popup', 'exit_intent', 'shortcode' ];

    /**
     * Give the query string of a GET `notice` request the types that the JSON
     * body of the POST request has.
     *
     * A query string holds only strings: `global=12,15`, `all_active=false`.
     * Read as they are, `"false"` is truthy and `"12,15"` is one ID. After
     * this the handler gets ID lists as arrays of integers and flags as
     * booleans, so a GET returns what the same POST returns.
     *
     * @param array $params Request parameters.
     * @return array
     */
    public function notice_get_params( $params ) {
        if ( ! is_array( $params ) ) {
            return [];
        }
        foreach ( self::NOTICE_ID_LISTS as $key ) {
            if ( isset( $params[ $key ] ) ) {
                $params[ $key ] = array_values( array_filter( wp_parse_id_list( $params[ $key ] ) ) );
            }
        }
        foreach ( [ 'all_active', 'inline_shortcode', 'addon_scripts' ] as $key ) {
            if ( isset( $params[ $key ] ) ) {
                $params[ $key ] = is_scalar( $params[ $key ] ) && rest_sanitize_boolean( $params[ $key ] );
            }
        }
        if ( isset( $params['extra'] ) ) {
            $extra = is_array( $params['extra'] ) ? $params['extra'] : [];
            if ( isset( $extra['is_singular'] ) ) {
                $extra['is_singular'] = is_scalar( $extra['is_singular'] ) && rest_sanitize_boolean( $extra['is_singular'] );
            }
            foreach ( [ 'queried_id', 'pid' ] as $key ) {
                if ( isset( $extra[ $key ] ) ) {
                    $extra[ $key ] = is_scalar( $extra[ $key ] ) ? absint( $extra[ $key ] ) : 0;
                }
            }
            $params['extra'] = $extra;
        }
        return $params;
    }

    /**
     * Whether a request is for one of the routes a visitor's browser calls.
     *
     * @param \WP_REST_Request $request
     * @param string[]         $routes Route names without the namespace.
     * @return bool
     */
    private function is_frontend_route( $request, $routes ) {
        if ( ! $request instanceof \WP_REST_Request ) {
            return false;
        }
        $route = untrailingslashit( (string) $request->get_route() );
        foreach ( $routes as $name ) {
            if ( '/' . self::_namespace() . '/' . $name === $route ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Keep a GET `notice` response out of every cache.
     *
     * The request counts a view and returns the entries of this moment, as the
     * POST request does. A cached copy would lose views and show old entries.
     *
     * @param \WP_HTTP_Response $response
     * @param \WP_REST_Server   $server
     * @param \WP_REST_Request  $request
     * @return \WP_HTTP_Response
     */
    public function notice_get_headers( $response, $server, $request ) {
        if ( $response instanceof \WP_HTTP_Response
            && $request instanceof \WP_REST_Request
            && 'GET' === $request->get_method()
            && $this->is_frontend_route( $request, [ 'notice' ] ) ) {
            foreach ( wp_get_nocache_headers() as $name => $value ) {
                if ( false !== $value ) {
                    $response->header( $name, $value );
                }
            }
        }
        return $response;
    }

    /**
     * How long a browser may remember the answer to a CORS preflight for the
     * routes a visitor's browser calls from another origin, in seconds.
     *
     * Without `Access-Control-Max-Age` a browser repeats the preflight after 5
     * seconds, and each one is a full WordPress request. A value of 0 or less
     * sends no header.
     *
     * @param \WP_REST_Request $request
     * @return int|null Seconds, or null when the request is not such a preflight.
     */
    public function preflight_max_age( $request ) {
        if ( ! $request instanceof \WP_REST_Request
            || 'OPTIONS' !== $request->get_method()
            || ! $this->is_frontend_route( $request, [ 'notice', 'analytics' ] ) ) {
            return null;
        }
        /**
         * Filters the `Access-Control-Max-Age` of the preflight for the
         * `notice` and `analytics` routes.
         *
         * Browsers cap the value: Chrome at 2 hours, Safari at 10 minutes.
         *
         * @param int              $seconds Default 600. 0 sends no header.
         * @param \WP_REST_Request $request
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $seconds = (int) apply_filters( 'nx_rest_preflight_max_age', 600, $request );
        return $seconds > 0 ? $seconds : null;
    }

    /**
     * Send `Access-Control-Max-Age` with a preflight answer. Runs after core
     * sent its CORS headers (`rest_send_cors_headers`, priority 10).
     *
     * @param bool              $served
     * @param \WP_HTTP_Response $result
     * @param \WP_REST_Request  $request
     * @param \WP_REST_Server   $server
     * @return bool
     */
    public function send_preflight_max_age( $served, $result = null, $request = null, $server = null ) {
        $seconds = $this->preflight_max_age( $request );
        if ( null !== $seconds && get_http_origin() && ! headers_sent() ) {
            header( 'Access-Control-Max-Age: ' . $seconds );
        }
        return $served;
    }

    public function delete_cookies($request)
    {
        return Helper::delete_server_cookies();
    }

    public function rest_data($nonce = true){
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        return apply_filters('nx_rest_data', array(
            'root'             => rest_url(),
            'namespace'        => $this->_namespace(),
            'nonce'            => $nonce ? wp_create_nonce( 'wp_rest' ) : '',
            'omit_credentials' => Settings::get_instance()->get( 'settings.omit_credentials', true ),
        ));
    }

    /**
     * Undocumented function
     *
     * @param \WP_REST_Request $request
     * @return
     */
    public function core_install( \WP_REST_Request $request ){
        $params = $request->get_params();
        $slug = $params['slug'];
        $file = $params['file'];
        $result = CoreInstaller::get_instance()->install_plugin($slug, $file);
        return $result == null;
    }

    /**
     * This is function will throw error for API
     *
     * @param string $type
     * @return \WP_Error
     */
    public function error( $type = '' ) {
        switch( $type ) {
            case 'api':
                return $this->formattedError( 'api_error', __( 'Unauthorized Access: You have to logged in first.', 'notificationx' ), 401 );
                break;
            case 'type':
                return $this->formattedError( 'type_error', __( 'Invalid Type: You have to give a type.', 'notificationx' ), 401 );
                break;
            default:
                return $this->formattedError( 'response_error', __( '400 Bad Request.', 'notificationx' ), 400 );
        }
    }

    /**
     * This function is responsible for format Error Message by \WP_Error
     *
     * @param string $code
     * @param string $message
     * @param integer $http_code
     * @param array $args
     * @return \WP_Error
     */
    private function formattedError( $code, $message, $http_code, $args = [] ){
        return new \WP_Error( "nx_$code", $message, [ 'status' => $http_code ] );
    }

    /**
     * JWT Whitelist
     *
     * @param array $endpoints
     * @return array
     */
    public function jwt_whitelist( $endpoints ) {
        $__endpoints = array(
            '/wp-json/notificationx/v1',
            '/wp-json/notificationx/v1/nx',
            '/wp-json/notificationx/v1/nx/*',
            '/wp-json/notificationx/v1/api-connect',
            '/wp-json/notificationx/v1/notification/*',
            '/wp-json/notificationx/v1/regenerate/*',
            '/wp-json/notificationx/v1/reset/*',
            '/wp-json/notificationx/v1/analytics',
            '/wp-json/notificationx/v1/analytics/get',
            '/wp-json/notificationx/v1/bulk-action/delete',
            '/wp-json/notificationx/v1/bulk-action/regenerate',
            '/wp-json/notificationx/v1/bulk-action/enable',
            '/wp-json/notificationx/v1/bulk-action/disable',
            '/wp-json/notificationx/v1/builder',
            '/wp-json/notificationx/v1/core-install',
            '/wp-json/notificationx/v1/elementor/import',
            '/wp-json/notificationx/v1/gutenberg/import',
            '/wp-json/notificationx/v1/elementor/remove',
            '/wp-json/notificationx/v1/gutenberg/remove',
            '/wp-json/notificationx/v1/exit-intent/elementor/import',
            '/wp-json/notificationx/v1/exit-intent/elementor/remove',
            '/wp-json/notificationx/v1/reporting-test',
            '/wp-json/notificationx/v1/settings',
            '/wp-json/notificationx/v1/miscellaneous',
            '/wp-json/notificationx/v1/get-data',
            '/wp-json/notificationx/v1/notice',
            '/wp-json/notificationx/v1/delete-cookies',
            '/wp-json/notificationx/v1/import',
            '/wp-json/notificationx/v1/export',

            /*
             * TRANSITIONAL — remove in the release after Pro ships its own
             * NotificationXPro\Core\REST::jwt_whitelist() override.
             *
             * These four routes belong to Pro: the licensing library registers them
             * into this namespace, and Pro now whitelists all six itself. They stay
             * here for one release only because Free auto-updates from wp.org while
             * Pro updates through the licensed channel, so "new Free + old Pro" is a
             * normal state for a site, and an old Pro carries no override. Dropping
             * them before Pro has propagated would take the entries to zero for those
             * sites. Pro's override calls array_unique(), so the overlap is harmless.
             */
            '/wp-json/notificationx/v1/license/activate',
            '/wp-json/notificationx/v1/license/deactivate',
            '/wp-json/notificationx/v1/license/submit-otp',
            '/wp-json/notificationx/v1/license/resend-otp',
        );

        return array_unique( array_merge( $endpoints, $__endpoints ) );
    }
}

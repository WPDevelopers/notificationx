<?php

namespace NotificationX\Core\Rest;

use NotificationX\Admin\Settings;
use NotificationX\Core\Analytics as CoreAnalytics;
use NotificationX\Core\NoticeAccess;
use NotificationX\Extensions\Popup\PopupNotification;
use NotificationX\GetInstance;
use NotificationX\NotificationX;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * @method static Analytics get_instance($args = null)
 */
class Analytics {
    /**
     * Instance of Analytics
     *
     * @var Analytics
     */
    use GetInstance;

    /**
     * Post type.
     *
     * @since 4.7.0
     * @var string
     */
    protected $post_type;
    public $namespace;
    public $rest_base;

    /**
     * Constructor.
     *
     * @since 4.7.0
     *
     * @param string $post_type Post type.
     */
    public function __construct() {
        $this->namespace = 'notificationx/v1';
        $this->rest_base = 'analytics';
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function get_rest_url(){
        return rest_url($this->namespace . '/' . $this->rest_base);
    }

    /**
     * Registers the routes for the objects of the controller.
     *
     * @since 4.7.0
     *
     * @see register_rest_route()
     */
    public function register_routes() {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            // For Frontend analytics
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'insert_analytics'),
                'permission_callback' => [$this, 'can_insert_analytics'],
                'args'                => array(
                    'nx_id' => array(
                        'required'    => true,
                        'description' => __( 'Unique identifier for the object.', 'notificationx' ),
                        'type'        => 'integer',
                    ),
                    'type' => array(
                        'required'    => false,
                        'description' => __( 'Click or View', 'notificationx' ),
                        'type'        => 'string',
                    ),
                ),
            )
        );
        register_rest_route(
            $this->namespace,
            "/{$this->rest_base}/get",
            // For backend analytics
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'get_analytics' ),
                // maybe use.
                'permission_callback' => [ $this, 'can_read_analytics' ],
                'args' => array(
                    'startDate' => array(
                        'required' => true,
                        'description' => __( 'Start of the date range.', 'notificationx' ),
                        'type'        => 'string',
                    ),
                    'endDate' => array(
                        'required' => true,
                        'description' => __( 'End of the date range.', 'notificationx' ),
                        'type'        => 'string',
                    ),
                ),
            )
        );

    }

    public function can_read_analytics( $request ) {
        return current_user_can('read_notificationx_analytics') && Settings::get_instance()->get('settings.enable_analytics', true);
    }

    public function can_insert_analytics( $request ) {
        return Settings::get_instance()->get('settings.enable_analytics', true);
    }

    public function get_analytics($request){
        $params = $request->get_params();
        $result = CoreAnalytics::get_instance()->get_stats($params);
        wp_send_json($result);
    }

    /**
     * Visitor requests per notification counted in one window.
     */
    const RATE_LIMIT = 20;

    /**
     * Length of the counting window, in seconds.
     */
    const RATE_WINDOW = 60;

    /**
     * Counts a click or view. Only for a notification that may be served by its
     * own settings (Core\NoticeAccess, no token needed), and at most
     * `nx_analytics_rate_limit` times a minute per visitor and notification.
     * The reply is the same either way.
     */
    public function insert_analytics($request){
        $params = $request->get_params();
        $nx_id  = absint( $params['nx_id'] );
        $type   = empty( $params['type'] ) ? 'clicks' : $params['type'];
        // The click-through rate is worked out from clicks and views when the report is read.
        if ( ! in_array( $type, [ 'clicks', 'views' ], true ) ) {
            return ['success' => true];
        }
        if ( ! NoticeAccess::allowed_ids( [ $nx_id ], null, false ) || $this->rate_limited( $nx_id ) ) {
            return ['success' => true];
        }
        CoreAnalytics::get_instance()->insert_analytics( $nx_id, $type );
        return ['success' => true];
    }

    /**
     * Whether this visitor has used up the counts for a notification in the
     * current window. Uses the popup form's counters (atomic in a persistent
     * object cache and in MySQL / MariaDB).
     *
     * @param int $nx_id Notification ID.
     * @return bool
     */
    protected function rate_limited( $nx_id ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nx_ is this plugin's hook prefix.
        $limit = (int) apply_filters( 'nx_analytics_rate_limit', self::RATE_LIMIT, $nx_id );
        if ( $limit <= 0 ) {
            return false;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nx_ is this plugin's hook prefix.
        $window = max( 1, (int) apply_filters( 'nx_analytics_rate_window', self::RATE_WINDOW, $nx_id ) );
        $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nx_ is this plugin's hook prefix.
        $ip     = (string) apply_filters( 'nx_analytics_client_ip', $ip );
        $key    = 'nx_analytics_rl_' . md5( wp_hash( PopupNotification::submit_address_group( $ip ) . '|' . (int) $nx_id ) );

        if ( wp_using_ext_object_cache() ) {
            $hit = PopupNotification::submit_count_in_cache( $key, $window );
        } else {
            $hit = PopupNotification::submit_count_in_db( $key, $window );
            if ( false === $hit ) {
                // The counter row stayed locked by requests arriving at the same moment.
                return true;
            }
            if ( null === $hit ) {
                $hit = PopupNotification::submit_count_in_transient( $key, $window );
            }
        }
        return $hit['count'] > $limit;
    }
}

<?php
/**
 * WP Consent API support.
 *
 * NotificationX declares itself to the WP Consent API (notificationx.php). The
 * frontend checks the visitor's consent before it keeps anything in the
 * browser beyond the visit (nxdev/notificationx/frontend/core/consent.ts and
 * the two countdown scripts). This class gives them the consent category and
 * tells the API which cookies and storage keys NotificationX uses, so consent
 * plugins can list them.
 *
 * @package NotificationX\FrontEnd
 */

namespace NotificationX\FrontEnd;

use NotificationX\GetInstance;

/**
 * Consent category and cookie information for the WP Consent API.
 *
 * @method static Consent get_instance($args = null)
 */
class Consent {
    use GetInstance;

    /**
     * The WP Consent API categories.
     */
    const CATEGORIES = array( 'functional', 'preferences', 'statistics', 'statistics-anonymous', 'marketing' );

    /**
     * The category NotificationX asks for unless a site changes it.
     */
    const DEFAULT_CATEGORY = 'preferences';

    /**
     * Initially invoked when it's initialized.
     */
    public function __construct() {
        // WP Consent API sets itself up on `plugins_loaded`.
        add_action( 'init', array( $this, 'register_cookie_info' ) );
        // Before the footer scripts print (priority 20).
        add_action( 'wp_footer', array( $this, 'countdown_category' ), 1 );
    }

    /**
     * The consent category the frontend asks the WP Consent API for.
     *
     * @return string One of CATEGORIES; anything else gives DEFAULT_CATEGORY.
     */
    public static function category() {
        /**
         * Filters the WP Consent API category NotificationX needs before it keeps
         * a value in the visitor's browser beyond the visit (a "Don't show
         * again" close, evergreen timers, exit-intent and form-submit records).
         *
         * @param string $category Default 'preferences'.
         */
        $category = apply_filters( 'nx_consent_category', self::DEFAULT_CATEGORY );
        return is_string( $category ) && in_array( $category, self::CATEGORIES, true ) ? $category : self::DEFAULT_CATEGORY;
    }

    /**
     * The cookies and storage keys NotificationX may set in a visitor's browser.
     *
     * @return array[] Each with name, category, expires, function and type.
     */
    public static function cookies() {
        $category     = self::category();
        $notification = __( 'Set in the notification\'s settings', 'notificationx' );
        $until_clear  = __( 'Until you clear your browser\'s storage', 'notificationx' );

        return array(
            array(
                'name'     => 'notificationx_*',
                'category' => $category,
                'expires'  => $notification,
                'function' => __( 'Remembers that you closed a notification, so it is not shown again too soon.', 'notificationx' ),
                'type'     => 'HTTP',
            ),
            array(
                'name'     => 'notificationx_exit_intent_*',
                'category' => $category,
                'expires'  => $notification,
                'function' => __( 'Remembers that you closed an exit-intent popup.', 'notificationx' ),
                'type'     => 'HTTP',
            ),
            array(
                'name'     => 'nx_exit_intent_*',
                'category' => $category,
                'expires'  => $notification,
                'function' => __( 'Remembers that an exit-intent popup was already shown.', 'notificationx' ),
                'type'     => 'HTTP',
            ),
            array(
                'name'     => 'pressbar-evergreen-*',
                'category' => $category,
                'expires'  => $notification,
                'function' => __( 'Remembers when an evergreen countdown started.', 'notificationx' ),
                'type'     => 'HTTP',
            ),
            array(
                'name'     => 'nx_countdown_evergreen_*',
                'category' => $category,
                'expires'  => $until_clear,
                'function' => __( 'Remembers when an evergreen countdown started.', 'notificationx' ),
                'type'     => 'LOCALSTORAGE',
            ),
            array(
                'name'     => 'notificationx_submitted_*',
                'category' => $category,
                'expires'  => $until_clear,
                'function' => __( 'Remembers that you already submitted a form in a notification.', 'notificationx' ),
                'type'     => 'LOCALSTORAGE',
            ),
            array(
                // The cookie notice's own consent record.
                'name'     => 'nx_cookie_manager',
                'category' => 'functional',
                'expires'  => __( 'Set in the cookie notice\'s settings', 'notificationx' ),
                'function' => __( 'Stores your choices from the cookie notice.', 'notificationx' ),
                'type'     => 'HTTP',
            ),
        );
    }

    /**
     * Tell the WP Consent API about NotificationX's cookies, when it is active.
     *
     * @return void
     */
    public function register_cookie_info() {
        if ( ! function_exists( 'wp_add_cookie_info' ) ) {
            return;
        }
        foreach ( self::cookies() as $cookie ) {
            wp_add_cookie_info( $cookie['name'], 'NotificationX', $cookie['category'], $cookie['expires'], $cookie['function'], '', false, false, $cookie['type'] );
        }
    }

    /**
     * The countdown block and the Elementor countdown run without the frontend
     * script, so a site's own category (nx_consent_category) is printed before
     * them. With the default category nothing is printed.
     *
     * @return void
     */
    public function countdown_category() {
        $category = self::category();
        if ( self::DEFAULT_CATEGORY === $category ) {
            return;
        }
        foreach ( array( 'notificationx-countdown-frontend', 'nx-countdown' ) as $handle ) {
            if ( wp_script_is( $handle, 'enqueued' ) ) {
                wp_add_inline_script( $handle, 'window.nxConsentCategory = ' . wp_json_encode( $category ) . ';', 'before' );
            }
        }
    }
}

<?php
/**
 * NotificationX's section in the WordPress Privacy Policy Guide.
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\Admin;

use NotificationX\GetInstance;

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Suggested privacy policy text, shown in Settings > Privacy > Policy Guide.
 *
 * The text is fixed: it is not built from settings or modules, because WordPress marks a
 * section "updated" whenever its text changes. It has two parts:
 * - a guidance note for the site owner (class `privacy-policy-tutorial`, which WordPress leaves
 *   out when the text is copied), naming the defaults, the admin-only services and the
 *   export and erase gap;
 * - the suggested text, in neutral words, describing what Free itself stores and sends.
 *
 * NotificationX Pro adds its own section for its own features. Cookie names and numbers are
 * passed into the translated strings, so translators cannot change them.
 *
 * @method static PrivacyPolicy get_instance($args = null)
 */
class PrivacyPolicy {
    use GetInstance;

    /**
     * Section title in the Policy Guide.
     */
    const PLUGIN_NAME = 'NotificationX';

    /**
     * Default of Settings > Cache Settings > "Cache Limit" (entries kept per notification).
     */
    const DEFAULT_ENTRY_LIMIT = 100;

    /**
     * Default of the cookie notice's "Consent Expiry", in days.
     */
    const DEFAULT_CONSENT_DAYS = 30;

    /**
     * Hooks the text to admin_init, which WordPress requires; its change check runs at priority 100.
     */
    public function __construct() {
        add_action( 'admin_init', array( $this, 'add_policy_content' ) );
    }

    /**
     * Registers the section.
     *
     * @return void
     */
    public function add_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        // WordPress prints the text as given, so it is filtered here (translations included).
        wp_add_privacy_policy_content( self::PLUGIN_NAME, wp_kses_post( self::policy_text() ) );
    }

    /**
     * The section's HTML: the guidance note, then the suggested text.
     *
     * @return string
     */
    public static function policy_text() {
        $note  = '<p class="privacy-policy-tutorial">%s</p>';
        $para  = '<p>%s</p>';
        $title = '<h3>%s</h3>';
        $code  = '<code>%s</code>';
        $html  = array();

        // Guidance note for the site owner.
        $html[] = sprintf( $note, __( 'NotificationX shows notifications such as recent sales, comments, reviews, sign-ups, notification bars and popups. The suggested text below describes what NotificationX itself stores and sends. Change it to match the notifications and sources you use, remove what you do not use, and check it with your own advisers. It is a starting point, not legal advice, and does not by itself make your site meet any law.', 'notificationx' ) );
        $html[] = sprintf(
            $note,
            sprintf(
                /* translators: 1: number of entries, 2: number of days. */
                __( 'Defaults: NotificationX keeps the latest %1$s entries for each notification (the Cache Limit setting), and the cookie notice keeps a visitor\'s choices for %2$s days (its Consent Expiry setting). The suggested text does not name these numbers; add your own values if you want to.', 'notificationx' ),
                number_format_i18n( self::DEFAULT_ENTRY_LIMIT ),
                number_format_i18n( self::DEFAULT_CONSENT_DAYS )
            )
        );
        $html[] = sprintf( $note, __( 'Some features involve only site administrators, not visitors, so they are not in the suggested text: usage data that you may choose to share with the plugin\'s developers, the cookie scanner (it sends your site\'s address to the scanner service when you start a scan), and the rating or feedback message you can send from the plugin. If you turn on entry emails or connect an AI app to NotificationX\'s MCP server, describe them in your policy too.', 'notificationx' ) );
        $html[] = sprintf( $note, __( 'WordPress\'s Export Personal Data and Erase Personal Data tools do not include NotificationX\'s data yet. Until they do, handle such requests yourself: a notification\'s saved entries are deleted when you delete the notification.', 'notificationx' ) );

        // Suggested text.
        $html[] = '<strong class="privacy-policy-tutorial">' . __( 'Suggested text:', 'notificationx' ) . '</strong>';

        $html[] = sprintf( $title, __( 'Notifications about recent activity', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'When you place an order, leave a comment or review, enroll in a course, make a donation or submit a form on this site, NotificationX may save a copy of some of those details to show notifications about recent activity to other visitors. This can include your name, email address, IP address, city, state or country, the product or course, and the time. Your name (or part of it), your general location, the product, the text and rating of a comment or review, and a profile picture may be shown publicly in these notifications. Your email address and IP address are not shown.', 'notificationx' ) );

        $html[] = sprintf( $title, __( 'Forms in popups', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'If you submit a form in a popup on this site, the details you enter and your IP address are saved with the time, so the site owner can read them.', 'notificationx' ) );

        $html[] = sprintf( $title, __( 'Statistics', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'NotificationX counts how many times each notification is shown and clicked each day. These counts are totals: they do not identify you, and no cookie or IP address is stored for them.', 'notificationx' ) );

        $html[] = sprintf( $title, __( 'Cookies and browser storage', 'notificationx' ) );
        $html[] = sprintf(
            $para,
            sprintf(
                /* translators: 1, 2, 3: beginnings of cookie names. */
                __( 'NotificationX stores small values in your browser to remember that you closed a notification or already submitted a form, so it is not shown again too soon, and when a countdown started. Cookies whose names start with %1$s, %2$s or %3$s are kept for up to a year, depending on the notification\'s settings, or, for an exit-intent popup, for the number of days set by this site; some values are kept in your browser\'s local storage until you clear it.', 'notificationx' ),
                sprintf( $code, 'notificationx_' ),
                sprintf( $code, 'nx_exit_intent_' ),
                sprintf( $code, 'pressbar-evergreen-' )
            )
        );
        $html[] = sprintf(
            $para,
            sprintf(
                /* translators: %s: cookie name. */
                __( 'If this site uses NotificationX\'s cookie notice, your choices are stored in the %s cookie for the period set by this site.', 'notificationx' ),
                sprintf( $code, 'nx_cookie_manager' )
            )
        );

        $html[] = sprintf( $title, __( 'Who we share data with', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'If a notification shows a profile picture from Gravatar, your browser loads it from Gravatar; the picture\'s address contains a hash of the email address of the person shown. Notifications about WordPress.org plugins or themes load icons, screenshots and avatars from WordPress.org. Videos or other content embedded in notifications load from the sites that host them.', 'notificationx' ) );

        $html[] = sprintf( $title, __( 'How long we keep it', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'Only the latest entries per notification are kept. Older entries are deleted as new ones are added, and all entries of a notification are deleted when the notification is deleted. Daily view and click totals are kept until the notification is deleted or its statistics are reset. Values in your browser are kept for the periods described above.', 'notificationx' ) );

        $html[] = sprintf( $title, __( 'Your rights', 'notificationx' ) );
        $html[] = sprintf( $para, __( 'You can contact the site to ask about your data, for example to request a copy or to ask for it to be removed.', 'notificationx' ) );

        return implode( "\n", $html );
    }
}

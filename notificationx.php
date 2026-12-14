<?php
/**
 * Plugin Name:       NotificationX
 * Plugin URI:        https://notificationx.com
 * Description:       Social Proof & Recent Sales Popup, Comment Notification, Subscription Notification, Notification Bar and many more.
 * Version:           3.4.2
 * Requires PHP:      7.3
 * Author:            WPDeveloper
 * Author URI:        https://wpdeveloper.com
 * License:           GPL-3.0+
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       notificationx
 * Domain Path:       /languages
 *
 * @package           NotificationX
 * @link              https://wpdeveloper.com
 * @since             1.0.0
 */

/**
 * If this file is called directly, abort.
 */
if ( ! defined( 'WPINC' ) ) {
    die;
}

/*
 * PHP version guard (#197).
 *
 * WordPress refuses to install, activate or update NotificationX on a PHP older
 * than "Requires PHP", but it still loads a plugin that is already active when
 * the host later moves the site to an older PHP. The newer syntax in the plugin
 * files would then stop every page with a critical error. On an older PHP this
 * guard loads nothing (not even Composer), shows an admin notice and returns,
 * so the plugin does nothing; once PHP is upgraded it runs again by itself. It
 * never deactivates the plugin. Its shortcode prints nothing meanwhile, as when
 * Pro is not active. Clean-up hooks registered later (usage insights) are not
 * registered while it is paused, so deactivating it then leaves those events
 * for the next deactivation on a supported PHP.
 *
 * Keep this file parseable on PHP 5.3 and later, or the guard cannot run: no
 * namespace, no short arrays, no ??, no ::class, no argument or return types,
 * no trailing commas in calls (tests/test-php-guard.php checks this).
 */

/**
 * The minimum PHP version. Defined only here; "Requires PHP" in the header
 * above and in README.txt must be the same (tests/test-requires-php.php).
 */
define( 'NOTIFICATIONX_MIN_PHP', '7.3' );

/**
 * The PHP version the guard checks: the running one. The tests simulate an
 * older PHP by defining NOTIFICATIONX_TEST_PHP_VERSION before this file loads;
 * it is honoured on the command line only, and only below the real version.
 *
 * @return string
 */
function notificationx_php_version() {
    if ( defined( 'NOTIFICATIONX_TEST_PHP_VERSION' ) && 'cli' === PHP_SAPI
        && version_compare( NOTIFICATIONX_TEST_PHP_VERSION, PHP_VERSION, '<' ) ) {
        return (string) NOTIFICATIONX_TEST_PHP_VERSION;
    }
    return PHP_VERSION;
}

/**
 * Whether NotificationX can run on a PHP version.
 *
 * @param string|null $version PHP version; the running one when null.
 * @return bool
 */
function notificationx_php_is_supported( $version = null ) {
    if ( null === $version ) {
        $version = notificationx_php_version();
    }
    return version_compare( $version, NOTIFICATIONX_MIN_PHP, '>=' );
}

/**
 * Admin notice while the guard keeps NotificationX from running. Only for
 * users who can manage plugins (on multisite: the network's, as PHP is the
 * same for every site); admin screens only.
 *
 * @return void
 */
function notificationx_php_version_notice() {
    $capability = ( function_exists( 'is_multisite' ) && is_multisite() ) ? 'manage_network_plugins' : 'activate_plugins';
    if ( ! current_user_can( $capability ) ) {
        return;
    }
    $message = sprintf(
        /* translators: 1: plugin name, 2: PHP version of this site, 3: minimum PHP version. */
        __( '%1$s is not running: this site uses PHP %2$s, and %1$s needs PHP %3$s or newer. It will work again by itself once PHP is upgraded.', 'notificationx' ),
        'NotificationX',
        notificationx_php_version(),
        NOTIFICATIONX_MIN_PHP
    );
    echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
}

if ( ! notificationx_php_is_supported() ) {
    add_action( 'admin_notices', 'notificationx_php_version_notice' );
    add_action( 'network_admin_notices', 'notificationx_php_version_notice' );
    // Visitors see nothing where the shortcode is used, not the raw tag.
    add_shortcode( 'notificationx_inline', '__return_empty_string' );
    return;
}

/**
 * Defines CONSTANTS for Whole plugins.
 */
define( 'NOTIFICATIONX_FILE', __FILE__ );
define( 'NOTIFICATIONX_VERSION', '3.4.2' );
define( 'NOTIFICATIONX_URL', plugins_url( '/', __FILE__ ) );
define( 'NOTIFICATIONX_PATH', plugin_dir_path( __FILE__ ) );
define( 'NOTIFICATIONX_BASENAME', plugin_basename( __FILE__ ) );

define( 'NOTIFICATIONX_ASSETS', NOTIFICATIONX_URL . 'assets/' );
define( 'NOTIFICATIONX_ASSETS_PATH', NOTIFICATIONX_PATH . 'assets/' );
define( 'NOTIFICATIONX_DEV_ASSETS', NOTIFICATIONX_URL . 'nxbuild/' );
define( 'NOTIFICATIONX_DEV_ASSETS_PATH', NOTIFICATIONX_PATH . 'nxbuild/' );
define( 'NOTIFICATIONX_INCLUDES', NOTIFICATIONX_PATH . 'includes/' );


define( 'NOTIFICATIONX_PLUGIN_URL', 'https://notificationx.com' );
define( 'NOTIFICATIONX_ADMIN_URL', NOTIFICATIONX_ASSETS . 'admin/' );
define( 'NOTIFICATIONX_PUBLIC_URL', NOTIFICATIONX_ASSETS . 'public/' );
define( 'NOTIFICATIONX_COMMON_URL', NOTIFICATIONX_ASSETS . 'common/' );
/*
 * Verified Card add-on API version. Defined when free has the hooks an add-on
 * needs to register its own vc themes: nx_vc_theme_keys (PHP) and
 * nx_frontend_vc_slugs, nx_frontend_vc_card, nx_frontend_vc_compact_rows (JS).
 * Bump it only for a breaking change. See docs/api/frontend-js-hooks.md.
 */
define( 'NOTIFICATIONX_VC_API', 1 );

/**
 * The Core Engine of the Plugin
 */
if ( ! class_exists( '\NotificationX\NotificationX' ) ) {
    require_once NOTIFICATIONX_PATH . 'vendor/autoload.php';
    if ( notificationx_is_plugin_active( 'notificationx-pro/notificationx-pro.php' ) ) {
        add_action( 'admin_notices', 'notificationx_free_compatibility_notice' );
        if ( file_exists( dirname( NOTIFICATIONX_PATH ) . '/notificationx-pro/notificationx-pro.php' ) ) {
            require_once dirname( NOTIFICATIONX_PATH ) . '/notificationx-pro/notificationx-pro.php';
        } else {
            add_action('plugins_loaded', function() {
                remove_action( 'admin_notices', 'notificationx_install_core_notice' );
            });
        }
    }

    function notificationx_activate() {
        \NotificationX\NotificationX::get_instance()->activator();
    }
    /**
     * Plugin Activator
     */
    register_activation_hook( NOTIFICATIONX_FILE, 'notificationx_activate' );
    \NotificationX\NotificationX::get_instance();
}

function notificationx_free_compatibility_notice() {
    if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $plugins = get_plugins();
    if ( isset( $plugins['notificationx-pro/notificationx-pro.php']['Version'] ) && version_compare( $plugins['notificationx-pro/notificationx-pro.php']['Version'], '2.5.0', '>=' ) ) {
        return;
    }
    ?>
        <div class="notice notice-warning is-dismissible">
            <p>
            <?php
            /* translators: %s: URL of the wp-admin plugins page */
            echo wp_kses_post( sprintf( __( "<strong>Recommended: </strong> Seems like you haven't updated the NotificationX Pro version. Please make sure to update NotificationX Pro plugin from <a href='%s'><strong>wp-admin -> Plugins</strong></a>.", 'notificationx' ), esc_url( admin_url( 'plugins.php' ) ) ) ); ?></p>
        </div>
    <?php
}


function notificationx_is_plugin_active( $plugin ) {
    return in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) || notificationx_is_plugin_active_for_network( $plugin );
}

function notificationx_is_plugin_active_for_network( $plugin ) {
    if ( ! is_multisite() ) {
        return false;
    }

    $plugins = get_site_option( 'active_sitewide_plugins' );
    if ( isset( $plugins[ $plugin ] ) ) {
        return true;
    }

    return false;
}

//declare compliance with WP Consent API
add_filter( "wp_consent_api_registered_".NOTIFICATIONX_BASENAME, '__return_true' );
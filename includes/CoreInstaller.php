<?php

namespace NotificationX;

/**
 * WPDeveloper Core Install
 * @method static CoreInstaller get_instance($args = null)
 */
class CoreInstaller {
    /**
     * Instance of CoreInstallers
     *
     * @var CoreInstaller
     */
    use GetInstance;

    /**
     * Plugin Base Name
     *
     * @var string
     */
    private $plugin_basename;

    /**
     * Instantiate the class
     *
     * @param string $affiliate
     */
    function __construct($plugin_basename = '') {
        $this->plugin_basename = $plugin_basename;
        add_action('init', array($this, 'init_hooks'));
    }

    /**
     * Initialize the hooks
     *
     * @return void
     */
    public function init_hooks() {
        if (!current_user_can('manage_options')) {
            return;
        }
        add_action('wp_ajax_wpdeveloper_upsale_core_install_' . $this->plugin_basename, array($this, 'core_install'));
    }

    /**
     * Fail if plugin installtion/activation fails
     *
     * @param  Object $thing
     *
     * @return void
     */
    public function fail_on_error($thing) {
        if (is_wp_error($thing)) {
            wp_send_json_error($thing->get_error_message());
        }
    }

    /**
     * Install Upsale Plugin
     *
     * @return void
     */
    public function core_install() {
        check_ajax_referer('wpdeveloper_upsale_core_install_' . $this->plugin_basename);
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('You don\'t have permission to install the plugins', 'notificationx'));
        }

        $this->raise_limits();

        $plugin_slug = (isset($_POST['slug'])) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
        $plugin_file = (isset($_POST['file'])) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';

        if (empty($plugin_file) || empty($plugin_slug)) {
            wp_send_json_error(__('You don\'t have set any slug and file name to install the plugins', 'notificationx'));
        }

        $plugin_status = $this->install_allowed_plugin( $plugin_slug, $plugin_file );
        $this->fail_on_error($plugin_status);

        wp_send_json_success();
    }

    /**
     * Plugins the admin screens may install or activate: slug => main file.
     *
     * Elementor (Notification Bar and Exit Intent Elementor designs) and
     * Essential Blocks (Notification Bar Gutenberg designs).
     *
     * @return array
     */
    public static function allowed_plugins() {
        $defaults = array(
            'elementor'        => 'elementor.php',
            'essential-blocks' => 'essential-blocks.php',
        );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $plugins = apply_filters( 'nx_core_install_plugins', $defaults );

        return is_array( $plugins ) ? $plugins : array();
    }

    /**
     * Installs (when missing) and activates one allowed plugin.
     *
     * Whether the plugin is installed is read on the server. Activating needs
     * `activate_plugins` (and `activate_plugin` for this plugin); installing
     * also needs `install_plugins` with file changes allowed on the site.
     *
     * @param string $slug Plugin folder.
     * @param string $file Main plugin file.
     * @return true|\WP_Error
     */
    public function install_allowed_plugin( $slug, $file ) {
        $slug    = is_string( $slug ) ? $slug : '';
        $file    = is_string( $file ) ? $file : '';
        $allowed = self::allowed_plugins();
        if ( ! preg_match( '/^[a-z0-9-]+\z/', $slug ) || ! preg_match( '/^[A-Za-z0-9_-]+\.php\z/', $file ) || ! isset( $allowed[ $slug ] ) || $allowed[ $slug ] !== $file ) {
            return new \WP_Error( 'nx_plugin_not_allowed', __( 'This plugin can\'t be installed from here.', 'notificationx' ), array( 'status' => 400 ) );
        }

        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugin_basename = $slug . '/' . $file;
        $installed       = array_key_exists( $plugin_basename, get_plugins() );
        $can_activate    = current_user_can( 'activate_plugins' ) && current_user_can( 'activate_plugin', $plugin_basename );
        $can_install     = current_user_can( 'install_plugins' ) && wp_is_file_mod_allowed( 'capability_install_plugins' );
        if ( ! $can_activate || ( ! $installed && ! $can_install ) ) {
            return new \WP_Error( 'nx_plugin_no_permission', __( 'You don\'t have permission to install or activate this plugin.', 'notificationx' ), array( 'status' => 403 ) );
        }

        if ( $installed ) {
            // Already installed: only activate, never download.
            $result = is_plugin_active( $plugin_basename ) ? null : activate_plugin( $plugin_basename );
        } else {
            $result = $this->install_plugin( $slug, $file );
        }

        return is_wp_error( $result ) ? $result : true;
    }

    /**
     * Install and activate a plugin
     *
     * @param  string $slug
     * @param  string $file
     *
     * @return WP_Error|null
     */
    public function install_plugin($slug, $file) {
        include_once ABSPATH . 'wp-admin/includes/file.php';
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        include_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

        $this->raise_limits();

        $plugin_basename = $slug . '/' . $file;

        // if exists and not activated
        if (file_exists(WP_PLUGIN_DIR . '/' . $plugin_basename)) {
            return \activate_plugin($plugin_basename);
        }

        // seems like the plugin doesn't exists. Download and activate it
        $upgrader = new \Plugin_Upgrader(new \WP_Ajax_Upgrader_Skin());

        $api      = plugins_api('plugin_information', array('slug' => $slug, 'fields' => array('sections' => false)));
        // WordPress.org could not be reached: there is nothing to download.
        if (is_wp_error($api)) {
            return $api;
        }
        $result   = $upgrader->install($api->download_link);

        if (is_wp_error($result)) {
            return $result;
        }

        return activate_plugin($plugin_basename);
    }
    /**
     * Some process take long time to execute
     * for that need to raise the limit.
     */
    public function raise_limits() {
        wp_raise_memory_limit('admin');
        if (wp_is_ini_value_changeable('max_execution_time')) {
            // Downloading and unpacking the free plugin can exceed the default limit.
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
            ini_set('max_execution_time', 0);
        }
        // Downloading and unpacking the free plugin can exceed the default limit.
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        @set_time_limit(0);
    }
}

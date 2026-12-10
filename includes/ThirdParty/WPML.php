<?php

namespace NotificationX\ThirdParty;

use NotificationX\Admin\Settings;
use NotificationX\Core\Helper;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Core\SettingsSanitizer;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\GetInstance;
use WP_Error;
use WP_REST_Server;
use UsabilityDynamics\Settings as UsabilityDynamicsSettings;

/**
 * @method static WPML get_instance($args = null)
 */
class WPML {
    /**
     * Instance of WPML
     *
     * @var WPML
     */
    use GetInstance;

    protected $inclued_entry_key = [
        'name',
        'first_name',
        'last_name',
        // 'link', // link is automatically translated.
        'title',
        'city',
        'state',
        'country',
        'city_country',
    ];

    private $template = [
        'custom_first_param'  => "Custom First Parameter",
        'second_param'        => "Second Param",
        'custom_third_param'  => "Custom Third Param",
        'custom_fourth_param' => "Custom Fourth Parameter",
        'custom_fifth_param'  => "Custom Fifth Parameter",
        'custom_sixth_param'  => "Custom Sixth Parameter",
        'map_fourth_param'    => "Map Fourth Parameter",
        'ga_fourth_param'     => "Google Analytics Fourth Parameter",
        'ga_fifth_param'      => "Google Analytics Fifth Parameter",
        'review_fourth_param' => "Review Fourth Parameter",
    ];

    /**
     * Constructor.
     *
     */
    public function __construct() {
        add_action('wpml_st_loaded', [$this, 'st_loaded'], 10);
        // localize moment even without wpml;
        // can't load moment locale in admin. it cause problem in date picker.
        // add_action('notificationx_admin_scripts', [$this, 'localize_moment'], 10);
    }

    /**
     * This method is reponsible for Admin Menu of
     * NotificationX
     *
     * @return void
     */
    public function st_loaded() {

        add_action('init', [$this, 'init'], 10);

        add_action('nx_saved_post', [$this, 'register_package'], 10, 3);
        add_action('nx_delete_post', [$this, 'delete_translation'], 10, 2);
        add_filter('nx_get_post', [$this, 'translate_values'], 10);

        add_filter('nx_rest_data', [$this, 'rest_data']);
        add_filter('nx_builder_configs', [$this, 'builder_configs']);
        add_filter('nx_check_location', [$this, 'check_location'], 10, 3);
        add_action( 'wp_ajax_nx-translate', [$this, 'translate'] );

    }

    public function init(){
        // load translated version of the settings.
        Settings::get_instance()->_load();

    }

    public function get_meta($post){
        $meta = [];
        $meta['title'] = ['Title', 'LINE'];
        if($post['source'] == 'press_bar'){
            if(empty($post['elementor_id'])){
                $meta['press_content']          = ['Notification Bar Content', 'VISUAL'];
                $meta['button_text']            = ['Button Text', 'LINE'];
                $meta['button_url']             = ['Button URL', 'LINE'];
                $meta['countdown_expired_text'] = ['Countdown Expired Text', 'LINE'];
                $meta['countdown_text']         = ['Countdown Text', 'LINE'];
                $meta['coupon_text']         = ['Coupon Text', 'LINE'];
            }
        }
        else{
            if(!empty($post['link_type'])){
                $meta['custom_url'] = ['Custom URL', 'LINE'];
            }
            if(!empty($post['template_adv'])){
                $meta['advanced_template'] = ['Advance Template', 'VISUAL'];
            }
            if(($post['source'] == 'edd' || $post['source'] == 'woocommerce') && !empty($post['combine_multiorder'])){
                $meta['combine_multiorder_text'] = ['Combine Multi Order Text', 'LINE'];
            }
            if(($post['type'] == 'conversions') && !empty($post['link_button'])){
                $meta['link_button_text'] = ['Link Button Text', 'LINE'];
            }
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        return apply_filters('nx_wpml_translate_field', $meta, $post);
    }

    public function localize_moment($nx_ids = null, $return_url = false){
        return null;
    }

    public function generate_package($post, $nx_id){
        return array(
            'kind'      => 'NotificationX',
            'name'      => "$nx_id",
            'title'     => isset($post['title']) ? $post['title'] : '', // ($nx_id)
            'edit_link' => PostType::get_instance()->get_edit_link($nx_id),
            'view_link' => PostType::get_instance()->get_edit_link($nx_id),
        );
    }

    public function register_package($post, $data, $nx_id){
        $data = array_merge($post, $data);
        if(empty($data['is_translated'])){
            return;
        }

        $package = $this->generate_package($data, $nx_id);

        $settings = new UsabilityDynamicsSettings(['data' => $post]);


        foreach ($this->get_meta($data) as $key => $param) {
            $_key = isset($param[2]) ? $param[2] : $key;
            if($value = $settings->get($_key)){
                $title = $param[0];
                $type  = $param[1];
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                do_action('wpml_register_string', $value, $key, $package, $title, $type);
            }
        }

        if($post['source'] != 'google'){
            unset($this->template['ga_fourth_param']);
            unset($this->template['ga_fifth_param']);
        }
        if(strpos($data['themes'], 'maps_theme') === false){
            unset($this->template['map_fourth_param']);
        }

        if($post['source'] != 'press_bar' && $post['source'] != 'flashing_tab'){
            // @todo when theme template have all the params.
            // $source = $data['source'];
            // $theme = $data['themes'];
            // $ext = ExtensionFactory::get_instance()->get($source);
            // $themes = $ext ? $ext->get_themes() : null;
            // if(!empty($themes[$theme]['template'])){
            // }

            foreach ($this->template as $key => $param) {
                $_key = "notification-template.$key";
                if($value = $settings->get($_key)){
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    do_action('wpml_register_string', $value, $key, $package, $param, 'LINE');
                }
            }
        }

    }

    public function translate_values($post){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
        if(empty($_GET['frontend']) && !did_action( "nx_inline" )){
            // checking if request came from frontend.
            return $post;
        }

        $settings = new UsabilityDynamicsSettings(['data' => $post]);

        $package = $this->generate_package($post, $post['nx_id']);

        foreach ($this->get_meta($post) as $key => $param) {
            $_key = isset($param[2]) ? $param[2] : $key;
            if($value = $settings->get($_key)){
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $translated = apply_filters( 'wpml_translate_string', $value, $key, $package );
                $settings->set( $_key, $this->clean_translation( $key, $value, $translated ) );
            }
        }

        if($post['source'] != 'press_bar'){
            foreach ($this->template as $key => $param) {
                $_key = "notification-template.$key";
                if($value = $settings->get($_key)){
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $translated = apply_filters( 'wpml_translate_string', $value, $key, $package );
                    $settings->set( $_key, $this->clean_translation( $key, $value, $translated ) );
                }
            }
        }
        return $settings->get();
    }

    /**
     * Translations are entered in WPML, often by translators without
     * unfiltered_html, and never pass through PostType::save_post(). Give a
     * translated value the save-time HTML and title rules, and keep a
     * translated link only with an allowed scheme or the original link's
     * scheme, for every visitor; the original value is returned unchanged.
     *
     * @param string $key        Field key.
     * @param mixed  $original   Stored value.
     * @param mixed  $translated Value from WPML.
     * @return mixed
     */
    public function clean_translation( $key, $original, $translated ) {
        if ( $translated === $original || ! is_string( $translated ) ) {
            return $translated;
        }
        $sanitizer = SettingsSanitizer::get_instance();
        if ( 'title' === (string) $key ) {
            return $sanitizer->clean_title( $translated );
        }
        // Embeds the original already has are kept (an administrator may have added them).
        $value = $sanitizer->clean_html( $translated, SettingsSanitizer::iframe_sources( $original ) );
        if ( in_array( (string) $key, $sanitizer->url_keys(), true ) ) {
            // Allowed schemes, or the original link's own scheme (which passed
            // the save rules), and never a blocked one.
            $value = SettingsSanitizer::clean_translated_url( $original, $value );
        }
        return $value;
    }

    public function delete_translation($nx_id, $post){
        $package = $this->generate_package($post, $nx_id);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        do_action( 'wpml_delete_package', $package['name'], $package['kind'] );
    }

    /**
     * We are only translating when user click translate button.
     *
     * @param [type] $request
     * @return void
     */
    public function translate($request){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
        if(!empty($_GET['id'])){
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
            $nx_id = sanitize_text_field( wp_unslash( $_GET['id'] ) );
            $post = PostType::get_instance()->get_post($nx_id);
            if($post['source'] == 'press_bar' && !empty($post['elementor_id'])){
		        $cookie = new \WPML_Cookie();
				$cookie_data = filter_var( http_build_query( ['type' => 'nx_bar'] ), FILTER_SANITIZE_URL );
				$cookie->set_cookie( 'wp-translation_dashboard_filter', $cookie_data, time() + HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );

                wp_safe_redirect(admin_url("admin.php?page=wpml-translation-management/menu/main.php&sm=dashboard"));
                die;
            }
            else if($post){
                $post['is_translated'] = true;
                PostType::get_instance()->update_post([
                    'data' => $post,
                ], $nx_id);

                $this->register_package($post, [], $nx_id);
                wp_safe_redirect(admin_url("admin.php?page=wpml-string-translation/menu/string-translation.php&context=notificationx-$nx_id"));
                die;
            }
        }
		return new WP_Error();
    }
    public function can_translate( $request ) {
        return current_user_can('wpml_manage_string_translation');
    }

    /**
     * Frontend append lang param.
     *
     * @param [type] $rest
     * @return void
     */
    public function rest_data($rest){
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $my_default_lang = apply_filters('wpml_default_language', NULL );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $my_current_lang = apply_filters( 'wpml_current_language', NULL );
        if($my_default_lang != $my_current_lang){
            $rest['lang'] = $my_current_lang;
        }
        return $rest;
    }

    /**
     * Backend check if translation is enabled.
     *
     * @param [type] $rest
     * @return void
     */
    public function builder_configs($tabs){
        $tabs['can_translate'] = true;
        return $tabs;
    }

    public function check_location($check_location, $custom_ids, $show_on = []){
        if(!$check_location && $custom_ids){
            global $post;
            if( empty( $custom_ids ) || empty($post) ) {
                return false;
            }
            $custom_ids = explode(',', $custom_ids);
            $custom_ids = array_map('trim', $custom_ids);
            if( is_post_type_archive( 'product' ) ) {
                if( in_array( get_option( 'woocommerce_shop_page_id' ), $custom_ids ) ) {
                    return true;
                }
            }
            return in_array( $post->ID, $custom_ids ) ? true : false;
        }
        return $check_location;
    }
}

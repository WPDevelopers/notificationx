<?php

/**
 * Admin Class File.
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\FrontEnd;

use NotificationX\Core\CardSize;
use NotificationX\Core\Helper;
use NotificationX\Core\Rules;
use NotificationX\GetInstance;

/**
 * Preview Class, this class is responsible for all Preview Actions
 * @method static Preview get_instance($args = null)
 */
class Preview {
    /**
     * Instance of Preview
     *
     * @var Preview
     */
    use GetInstance;

    /**
     * Nonce action and request field that authorise a preview request.
     */
    const NONCE_ACTION = 'nx-preview';
    const NONCE_FIELD  = 'nx-preview-nonce';

    protected $notificationXArr = [];

    public function __construct() {
        add_action('wp_head', [$this, 'header_scripts']);
        add_action('wp_print_footer_scripts', [$this, 'footer_scripts']);

        add_filter('nx_before_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_filter('nx_inline_notifications_data', [$this, 'inline_notifications_data'], 10, 4);
        add_filter('nx_metabox_config', [$this, 'content_heading']);

        // The preview check needs the current user and wp_verify_nonce(), which
        // are not loaded while plugins are included. Priority 0 runs before
        // Query Monitor's own plugins_loaded callback, so it can still be removed.
        add_action('plugins_loaded', [$this, 'setup_preview_request'], 0);

        // The builder's live preview panel: the same preview request with
        // `nx-preview-mode=panel`. After the add-ons' own changes (priority 20).
        add_filter('get_notifications_ids', [$this, 'panel_notifications'], 50);
        add_filter('template_include', [$this, 'panel_template'], 999);
        // Before anything of the page is built.
        add_action('template_redirect', [$this, 'refuse_panel_request'], 0);
        add_action('template_redirect', [$this, 'quiet_panel_frame'], 1);
        add_filter('nx_content_heading_preview', [$this, 'live_preview_config']);
    }

    /**
     * Prepares the page for an authorised preview request.
     *
     * @return void
     */
    public function setup_preview_request() {
        if ($this->is_preview()) {
            show_admin_bar(false);
        }

        if ($this->is_preview() && class_exists('QueryMonitor')) {
            // Query Monitor renders its own output into the preview iframe and
            // corrupts it, so it is not started while building a preview.
            $qm = \QueryMonitor::init();
            remove_action('plugins_loaded', [$qm, 'action_plugins_loaded']);
        }
    }


    /**
     * This method is responsible for enqueueing scripts for public use.
     *
     * @return void
     */
    public function enqueue_scripts($return) {
        if ($this->is_preview()) {
            $args = [
                'total'       => 1,
                'nxPreview'   => true,
                'pressbar'    => [],
                'active'      => [],
                'gdpr'        => [],
                'popup'       => [],
                'exit_intent' => [],
            ];

            $settings = $this->preview_settings();
            if (empty($settings['source']) || empty($settings['type']))
                return;
            if ('inline' === $settings['type'] || 'woocommerce_sales_inline' == $settings['source'] ){
                $args['total'] = 0;
                return $args;
            }

            // A preview is never counted: the runtime posts no clicks.
            $settings['enable_analytics'] = false;

            $source = $settings['source'];
            $type   = $settings['type'];
            if ($type === 'exit_intent') {
                $args['exit_intent'] = [
                    $source => [
                        'entries' => [
                            $this->preview_entry($settings),
                        ],
                        'post'    => $settings,
                    ]
                ];
            } else if ($source === 'press_bar') {
                $args['pressbar'] = [
                    $source => [
                        'content' => FrontEnd::get_instance()->get_bar_content($settings, true),
                        'post'    => $settings,
                    ]
                ];
            } else if($source === 'gdpr_notification') {
                $args['gdpr'] = [
                    $source => [
                        'entries' => [
                            $this->preview_entry($settings),
                        ],
                        'post'    => $settings,
                    ]
                ];
            }  else if($source === 'popup_notification') {
                $args['popup'] = [
                    $source => [
                        'entries' => [
                            $this->preview_entry($settings),
                        ],
                        'post'    => $settings,
                    ]
                ];
            } else {
                $args['active'] = [
                    $source => [
                        'entries' => [
                            $this->preview_entry($settings),
                        ],
                        'post'    => $settings,
                    ]
                ];
            }

            $args['settings'] = FrontEnd::get_instance()->get_settings();
            $args['settings']['enable_analytics'] = false;

            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $this->notificationXArr = apply_filters('get_notifications_ids', $args);
            wp_enqueue_style('notificationx-public');
            if ($this->is_panel_request()) {
                wp_add_inline_style('notificationx-public', $this->panel_styles());
            }
            FrontEnd::get_instance()->enqueue_external_styles();
            wp_enqueue_style('notificationx-gdpr-modal');
            wp_enqueue_script('notificationx-public');
            do_action('notificationx_scripts', $this->notificationXArr);

            add_filter('show_admin_bar', '__return_false');

            return $this->notificationXArr;
        }
        return $return;
    }

    public function header_scripts() {
        if ($this->is_preview()) {
?>
            <style>
                .notificationx-woo-shortcode-inline-wrapper > * {
                    display: inline-block;
                    /* background: rgb(255 255 0 / 20%);
                    color: red; */
                    font-weight: 600;
                }
                .notificationx-woo-shortcode-inline-wrapper > div.woo_inline_conv-theme-seven span:first-child,
                .notificationx-woo-shortcode-inline-wrapper > div.edd_inline_conv-theme-seven span:first-child, 
                .notificationx-woo-shortcode-inline-wrapper > div.woocommerce_sales_inline_conv-theme-seven span:first-child {
                    color: #61BD6D;
                }
                .notificationx-woo-shortcode-inline-wrapper > div.woo_inline_conv-theme-seven span:last-child,
                .notificationx-woo-shortcode-inline-wrapper > div.woocommerce_sales_inline_conv-theme-seven span:last-child,
                .notificationx-woo-shortcode-inline-wrapper > div.edd_inline_conv-theme-seven span:last-child,
                .notificationx-woo-shortcode-inline-wrapper > div.tutor_inline_conv-theme-seven span:last-child,
                .notificationx-woo-shortcode-inline-wrapper > div.learndash_inline_conv-theme-seven span:last-child{
                    color: #E25042;
                }

                .notificationx-woo-shortcode-inline-wrapper > div.woo_inline_stock-theme-one span,
                .notificationx-woo-shortcode-inline-wrapper > div.woocommerce_sales_inline_stock-theme-one span {
                    color: #E25042;
                }
            </style>
<?php
        }
    }

    public function footer_scripts() {
        if ($this->is_preview()) {
?>
            <script data-no-optimize="1">
                (function() {
                    document.addEventListener("click", function(event) {
                        // if (event.target.tagName === "A") {
                        event.preventDefault();
                        event.stopPropagation();
                        event.stopImmediatePropagation();
                        // }
                    });
                    document.addEventListener("submit", function(event) {
                        event.preventDefault();
                    });
                })();
            </script>
<?php
        }
    }


    public function preview_entry($settings) {
        $source = !empty($settings['source']) ? $settings['source'] : '';
        $type = !empty($settings['type']) ? $settings['type'] : '';
        $nx_id = !empty($settings['nx_id']) ? $settings['nx_id'] : '';
        $defaults = [
            'nx_id'                => $nx_id,
            'active_installs'      => wp_rand(50, 70),
            'active_installs_text' => 'Try It Out',
            'all_time'             => wp_rand(50, 70),
            'all_time_text'        => 'Why Don\'t You?',
            'anonymous_title'      => 'Anonymous Title',
            'author'               => '<a href="https://wpdeveloper.com/">WPDeveloper</a>',
            'author_profile'       => 'https://profiles.wordpress.org/wpdevteam/',
            'amount'               => wp_rand(50, 70),
            'avatar'               => [
                'src' => NOTIFICATIONX_PUBLIC_URL . 'image/icons/pink-face-looped.gif',
            ],
            'picture'           => NOTIFICATIONX_PUBLIC_URL . 'image/icons/pink-face-looped.gif',
            'city'              => 'Dhaka',
            'city_country'      => 'Dhaka, Bangladesh',
            'content'           => 'Lorem Ipsum has been the industry\'s standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book.',
            'count'             => wp_rand(50, 70),
            'country'           => 'Bangladesh',
            'course_title'      => 'PHP Beginners – Become a PHP Master',
            'created_at'        => wp_date('Y-m-d H:i:s', strtotime('2 days ago')),
            'day'               => 'days',
            'downloaded'        => wp_rand(50, 70),
            'email'             => 'support@wpdeveloper.com',
            'entry_id'          => wp_rand(1000, 9999),
            'entry_key'         => 'ChIJ0cpDbNvBVTcRGX9JNhhpC8I',
            'first_name'        => 'John',
            '_first_name'       => 'John',
            'formatted_address' => 'House 592, Road 8 Avenue 5, Dhaka 1216, Bangladesh',
            'ga_title'          => 'NotificationX',
            'icon'              => NOTIFICATIONX_PUBLIC_URL . 'image/icons/google-business-71.png',
            'icons'             => array(
                '1x' => NOTIFICATIONX_PUBLIC_URL . 'image/icons/nx-plugin-icon-256.gif',
                '2x' => NOTIFICATIONX_PUBLIC_URL . 'image/icons/nx-plugin-icon-256.gif',
            ),
            'id'         => 5,
            'image_data' => array(
                'url'     => NOTIFICATIONX_PUBLIC_URL . 'image/icons/pink-face-looped.gif',
                'alt'     => '',
                'classes' => 'greview_icon',
            ),
            'ip'                => '103.108.146.88',
            'key'               => '7368a455f5c113afbfd3d8c3ea89a5ed-5719',
            'last_name'         => 'Doe',
            '_last_name'        => 'Doe',
            'last_updated'      => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
            'last_week'         => wp_rand(50, 70),
            'last_week_text'    => 'Get Started for Free.',
            'lat'               => 23.8371427,
            'link'              => '#',
            'lon'               => 90.3704629,
            'month'             => 'months',
            'name'              => 'John Doe',
            'names'             => 'John Doe',
            'none'              => '',
            'num_ratings'       => 2974,
            'nx_id'             => '60',
            'order_id'          => 5815,
            'place_id'          => 'ChIJ0cpDbNvBVTcRGX9JNhhpC8I',
            'place_name'        => 'WPDeveloper',
            'plugin_name'       => 'NotificationX',
            'plugin_name_text'  => 'try it out',
            'plugin_review'     => 'Lorem Ipsum is simply dummy text...',
            'place_review'      => 'Lorem Ipsum is simply dummy text...',
            'plugin_theme_name' => 'NotificationX',
            'post_link'         => '#',
            'product_id'        => 168,
            'product_title'     => 'Assorted Coffee',
            'rated'             => wp_rand(50, 70),
            'rating'            => 4.4,
            'ratings'           => array(
                0 => 48,
                1 => 13,
                2 => 21,
                3 => 66,
                4 => 2826,
            ),
            'realtime_siteview' => wp_rand(50, 70),
            'siteview'          => wp_rand(50, 70),
            'slug'              => 'notificafionx',
            'sometime'          => 'Some time ago',
            'source'            => 'google_reviews',
            'status'            => 'wc-processing',
            'this_page'         => 'this page',
            'timestamp'         => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
            'title'             => 'Hoodie with Logo',
            'today'             => wp_rand(50, 70),
            'today_text'        => 'Try It Out',
            'type'              => 'realtime_siteview',
            'updated_at'        => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
            'url'               => '#',
            'user_id'           => '1',
            'username'          => 'johndoe',
            'version'           => '5.5.2',
            'views'             => wp_rand(50, 70),
            'website'           => 'https://wpdeveloper.com/',
            'year'              => 'years',
            'yesterday'         => wp_rand(50, 70),
            'your-email'        => 'support@wpdeveloper.com',
            'your-message'      => 'Lorem Ipsum is simply dummy text.',
            'your-name'         => 'John Doe',
            'your-subject'      => 'Lorem Ipsum',
            'post_title'        => 'Hello World',
            'sales_count'       => wp_rand(50, 70),
            'donation_count'       => wp_rand(50, 70),
            '1day'              => __('In last 1 day', 'notificationx'),
            '7days'             => __('In last 7 days', 'notificationx'),
            '30days'            => __('In last 30 days', 'notificationx'),
            'post_comment'      => 'Lorem Ipsum is simply dummy text...',
            // 'select_a_tag'      => 'Jhon',

        ];

        if (!empty($settings['custom_contents']) && is_array($settings['custom_contents']) && count($settings['custom_contents'])) {
            $custom = !empty($settings['custom_contents'][0]) ? $settings['custom_contents'][0] : [];
            if (isset($custom['first_name'], $custom['last_name'])) {
                $custom['name'] = Helper::name($custom['first_name'], $custom['last_name']);
            }
            $defaults = array_merge($defaults, $custom);
        }

        $settings['freemius_plugins'] = '';

        $defaults['image_data'] = FrontEnd::get_instance()->apply_defaults((array) FrontEnd::get_instance()->get_image_url($defaults, $settings), $defaults['image_data']);

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $defaults  = apply_filters("nx_preview_entry_$type", $defaults, $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $defaults  = apply_filters("nx_preview_entry_$source", $defaults, $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $_defaults = apply_filters("nx_fallback_data_$source", $defaults, $defaults, $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $_defaults = apply_filters('nx_fallback_data', $_defaults, $_defaults, $settings);
        $defaults  = FrontEnd::get_instance()->apply_defaults($defaults, $_defaults);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $defaults  = apply_filters("nx_filtered_entry_$type", $defaults, $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $defaults  = apply_filters("nx_filtered_entry_$source", $defaults, $settings);
        // $defaults  = $this->link_url($defaults, $settings);
        if (strpos($settings['theme'], 'maps_theme') !== false && 'maps_image' === ($settings['show_notification_image'] ?? '')) {
            $defaults['image_data'] = array(
                'url'     => NOTIFICATIONX_ASSETS . 'admin/images/map.jpg',
                'alt'     => '',
                'classes' => 'greview_icon',
            );
        }
        if ('gravatar' === ($settings['show_notification_image'] ?? '')) {
            $defaults['image_data'] = array(
                'url'     => NOTIFICATIONX_PUBLIC_URL . 'image/icons/pink-face-looped.gif',
                'alt'     => '',
                'classes' => 'greview_icon',
            );
        }
        if ('none' === ($settings['show_notification_image'] ?? '') && empty($settings['show_default_image'])) {
            $defaults['image_data'] = false;
        }
        return $defaults;
    }

    public function get_settings() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in is_authorized_preview_request().
        if ( empty( $_POST['nx-preview'] ) || ! $this->is_authorized_preview_request() ) {
            return $this->trusted_settings();
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in is_authorized_preview_request().
        $settings = base64_decode( sanitize_text_field( wp_unslash( $_POST['nx-preview'] ) ), true );
        $settings = json_decode( $settings, true );

        if ( ! is_array($settings) ) {
            return array();
        }

        // Simple sanitization
        array_walk_recursive( $settings, function ( &$value ) {
            if ( is_string( $value ) ) {
                $value = wp_strip_all_tags( $value );
            }
        });

        return $settings;
    }

    /**
     * Preview settings an add-on supplies from the server for this request,
     * for example a stored snapshot behind a share link.
     *
     * Consulted only when the request carries no authorised preview POST, and
     * it never reads `$_POST`: the request payload stays readable only through
     * the nonce and capability check above. The settings are cleaned like a
     * POSTed payload, so they render the same way.
     *
     * @since 3.4.0
     * @return array
     */
    protected function trusted_settings() {
        /**
         * Filters the settings a preview renders when there is no authorised
         * preview POST. Return only settings your own code stored, never
         * anything taken from the request. Use with `nx_is_preview`.
         *
         * @since 3.4.0
         * @param array $settings Notification settings, or an empty array.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nx_ is this plugin's hook prefix.
        $settings = apply_filters( 'nx_preview_trusted_settings', array() );
        if ( ! is_array( $settings ) || empty( $settings ) ) {
            return array();
        }

        array_walk_recursive( $settings, function ( &$value ) {
            if ( is_string( $value ) ) {
                $value = wp_strip_all_tags( $value );
            }
        });

        return $settings;
    }

    public function preview_settings($settings = []) {
        $settings = !empty($settings) ? $settings : $this->get_settings();

        if (empty($settings['source'])){
            return [];
        }

        if (!empty($settings['global_queue'])) {
            $settings['global_queue']  = false;
            $settings['_global_queue'] = true;
        }
        $settings['nx_id'] = wp_rand();
        $settings['is_preview'] = true;
        if (empty($settings['theme']) && !empty($settings['themes'])) {
            $settings['theme'] = $settings['themes'];
        }
        if ('form' === $settings['type']) {
            $settings['notification-template']['first_param'] = 'tag_first_name';
        }
        if( !empty( $settings['notification-template'] ) ) {
            $settings['notification-template'] = array_map( 'esc_html', $settings['notification-template'] );
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $settings = apply_filters("nx_get_post_{$settings['source']}", $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $settings = apply_filters("nx_preview_settings_{$settings['source']}", $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $settings = apply_filters('nx_get_post', $settings);
        // The preview doesn't pass nx_filtered_post: apply the card size guard here.
        $settings = CardSize::normalize($settings);
        return $settings;
    }

    public function content_heading($tabs) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $urls = apply_filters('nx_preview_url', [
            'default'    => trailingslashit(home_url()),
        ]);

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $tabs['config']['content_heading']['talk_to_support'] = apply_filters('talk_to_support', [
            'text'    => __('Talk to Support', 'notificationx'),
            'classes' => 'nx-talk-to-support',
            'type'    => 'button',
            'name'    => 'talk_to_support',
            'target'  => '_blank',
            'href'    => esc_url('https://notificationx.com/support/?support=chat'),
        ]);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        // The nonce is not added here: GlobalFields::tabs() output is cached in
        // the shared nx_builder_fields transient. PostType::get_localize_scripts()
        // sends it per user as notificationxTabs.preview_nonce.
        $tabs['config']['content_heading']['preview'] = apply_filters('nx_content_heading_preview', [
            'label'  => __('Preview', 'notificationx'),
            'type'   => 'preview-modal',
            'name'   => 'preview',
            'urls'   => $urls,
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            'errors' => apply_filters('nx_content_heading_preview_errors', []),
            'rules'       => Rules::logicalRule([
                Rules::includes('themes', ['woo_inline_stock-theme-two', 'tutor_inline_conv-theme-eight', 'flashing_tab_theme-1','flashing_tab_theme-2' ,'flashing_tab_theme-3' , 'flashing_tab_theme-4','woocommerce_sales_inline_stock-theme-two','learnpress_inline_conv-theme-eight'], true),
                Rules::is('type', 'notification_bar', true),
            ]),
        ]);
        return $tabs;
    }

    public function inline_notifications_data($return, $source, $id, $settings = []) {
        if ($this->is_preview() && !empty($id)) {
            $settings = $this->preview_settings($settings);
            $settings['is_preview'] = true;

            if ( ( empty($settings['source']) || empty($settings['type']) || 'inline' !== $settings['type']) && ('woocommerce_sales_inline' !== $settings['source']) ){
                return;
            }

            remove_filter('nx_inline_notifications_data', [$this, 'inline_notifications_data'], 10);

            $source = !empty($settings['source']) ? $settings['source'] : '';
            $type   = !empty($settings['type']) ? $settings['type'] : '';
            $settings['inline_location'] = is_array($settings['inline_location']) ? $settings['inline_location'] : [];
            $settings['inline_location'][] = 'woocommerce_before_add_to_cart_form';

            $defaults = [
                "nx_id"           => wp_rand(),
                "entry_id"        => 78,
                "order_id"        => 96,
                "product_id"      => $id,
                "id"              => $id,
                // "status"          => "wc-pending",
                "title"           => get_the_title($id),
                "product_title"   => get_the_title($id),
                "link"            => "#",
                "timestamp"       => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
                // "first_name"      => "John",
                // "last_name"       => "Doe",
                // "name"            => "John Doe",
                "email"           => "support@wpdeveloper.com",
                "source"          => $source,
                "entry_key"       => "96-7",
                "created_at"      => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
                "updated_at"      => gmdate('Y-m-d H:i:s', strtotime('2 days ago')),
                "none"            => "",
                // "anonymous_title" => "Anonymous Product",
                // "sometime"        => "Some time ago",
                "sales_count"     => wp_rand(50, 70),
                "donation_count"     => wp_rand(50, 70),
                // "30days"          => "in last 30 days",
                // "day:30"          => "30 days",
                // "1day"            => "in last 1 day",
                // "7days"           => "in last 7 days",
            ];


            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $_defaults = apply_filters("nx_fallback_data_$source", $defaults, $defaults, $settings);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $_defaults = apply_filters('nx_fallback_data', $_defaults, $_defaults, $settings);
            $defaults  = FrontEnd::get_instance()->apply_defaults($defaults, $_defaults);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $defaults  = apply_filters("nx_preview_entry_$type", $defaults, $settings);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $defaults  = apply_filters("nx_preview_entry_$source", $defaults, $settings);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $defaults  = apply_filters("nx_filtered_entry_$type", $defaults, $settings);
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $defaults  = apply_filters("nx_filtered_entry_$source", $defaults, $settings);

            return [
                'shortcode' => [
                    [
                        "entries" => [$defaults],
                        "post"    => $settings,
                    ],
                ],
            ];
        }

        return $return;
    }

    /**
     * Whether this request carries a preview payload from a user allowed to see it.
     *
     * The payload is rendered on the front end (shortcodes, block content), so
     * it is accepted only with a valid `nx-preview` nonce from a user who can
     * edit notifications. Called before the `nx_is_preview` filter, so code
     * that switches preview mode on through the filter never makes the
     * request payload readable.
     *
     * @return bool
     */
    public function is_authorized_preview_request() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- This method verifies the nonce.
        if ( empty( $_POST['nx-preview'] ) || empty( $_POST[ self::NONCE_FIELD ] ) ) {
            return false;
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return wp_verify_nonce( $nonce, self::NONCE_ACTION ) && current_user_can( 'edit_notificationx' );
    }

    public function is_preview() {
        $is_preview = $this->is_authorized_preview_request();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $is_preview = apply_filters('nx_is_preview',$is_preview);
        return $is_preview;
    }

    /**
     * The builder's live preview panel (the small frame in the builder's
     * sidebar) sends the same preview request with one more field:
     * PANEL_FIELD = PANEL_MODE. The card then shows at once and stays, with no
     * sound, on a bare page. REPLAY_FIELD = 1 keeps the entrance animation
     * (the panel's first load and its Replay button); other updates show the
     * card in place. Both are read only together with an authorised preview
     * POST. See docs/features/builder-live-preview.md.
     */
    const PANEL_FIELD  = 'nx-preview-mode';
    const PANEL_MODE   = 'panel';
    const REPLAY_FIELD = 'nx-preview-replay';

    /**
     * Seconds before the card shows in the panel. The front end reads 0 as
     * "not set" and waits 5 seconds, so this is just above 0.
     */
    const PANEL_DELAY = 0.1;

    /**
     * Seconds the card stays in the panel (a day).
     */
    const PANEL_DISPLAY_FOR = 86400;

    /**
     * Whether this is an authorised preview request from the live preview
     * panel. Pro share links (`nx_is_preview`) and trusted settings are never
     * a panel request.
     *
     * @return bool
     */
    public function is_panel_request() {
        return $this->is_authorized_preview_request() && $this->has_panel_mode();
    }

    /**
     * Whether the request asks for panel mode, authorised or not.
     *
     * @return bool
     */
    protected function has_panel_mode() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Only compared with a fixed value; the callers check is_authorized_preview_request().
        if ( empty( $_POST[ self::PANEL_FIELD ] ) || ! is_string( $_POST[ self::PANEL_FIELD ] ) ) {
            return false;
        }
        $mode = sanitize_key( wp_unslash( $_POST[ self::PANEL_FIELD ] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return self::PANEL_MODE === $mode;
    }

    /**
     * Whether this is a panel request that is not authorised, for example
     * because the builder's preview nonce is out of date.
     *
     * @since x.x.x
     * @return bool
     */
    public function is_refused_panel_request() {
        return $this->has_panel_mode() && ! $this->is_authorized_preview_request();
    }

    /**
     * Answers a refused panel request with an empty page. The site's own page
     * would run in the builder's hidden frame, where its notifications could
     * count views. The panel shows its reload note for any page without the
     * panel's body class.
     *
     * @since x.x.x
     * @return void
     */
    public function refuse_panel_request() {
        if ( ! $this->is_refused_panel_request() ) {
            return;
        }
        status_header( 403 );
        nocache_headers();
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title></title></head><body></body></html>';
        exit;
    }

    /**
     * Scripts that count on their own and are not part of the card:
     * NotificationX Pro's Flashing Tab and Google tag.
     */
    const COUNTING_SCRIPTS = array( 'notificationx-public-flashing-tab', 'notificationx-google-tag' );

    /**
     * Whether a normal page is loading in a frame of the builder: the site
     * redirected the preview request (e.g. to a language's home page), so the
     * request's own fields are gone.
     *
     * @since x.x.x
     * @return bool
     */
    public function is_redirected_frame() {
        $server = array();
        foreach ( array( 'REQUEST_METHOD', 'HTTP_SEC_FETCH_DEST', 'HTTP_REFERER' ) as $key ) {
            $server[ $key ] = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
        }
        return 'GET' === $server['REQUEST_METHOD']
            && 'iframe' === $server['HTTP_SEC_FETCH_DEST']
            && 0 === strpos( $server['HTTP_REFERER'], admin_url( 'admin.php' ) )
            && false !== strpos( $server['HTTP_REFERER'], 'page=nx-edit' );
    }

    /**
     * A page in the panel's frame never counts a view or a click: the site's
     * live notifications can be on it too (a shortcode in the footer, a
     * Flashing Tab).
     *
     * @since x.x.x
     * @return void
     */
    public function quiet_panel_frame() {
        if ( ! $this->is_panel_request() && ! $this->is_redirected_frame() ) {
            return;
        }
        // Views counted while PHP builds the page.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's existing hook.
        do_action( 'nx_ignore_analytics' );
        add_filter( 'pre_do_shortcode_tag', array( $this, 'quiet_shortcodes' ), 10, 2 );
        add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_counting_scripts' ), PHP_INT_MAX );
    }

    /**
     * NotificationX shortcodes show live notifications: they render nothing
     * in the panel's frame.
     *
     * @since x.x.x
     * @param false|string $output Short-circuit output.
     * @param string       $tag    Shortcode.
     * @return false|string
     */
    public function quiet_shortcodes( $output, $tag ) {
        return in_array( $tag, array( 'notificationx', 'notificationx_inline' ), true ) ? '' : $output;
    }

    /**
     * @since x.x.x
     * @return void
     */
    public function dequeue_counting_scripts() {
        foreach ( self::COUNTING_SCRIPTS as $handle ) {
            wp_dequeue_script( $handle );
        }
    }

    /**
     * Whether the panel asked to play the entrance animation.
     *
     * @return bool
     */
    public function is_panel_replay() {
        if ( ! $this->is_panel_request() ) {
            return false;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- is_authorized_preview_request() verified the nonce.
        $replay = ! empty( $_POST[ self::REPLAY_FIELD ] ) && is_string( $_POST[ self::REPLAY_FIELD ] )
            && '1' === sanitize_key( wp_unslash( $_POST[ self::REPLAY_FIELD ] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $replay;
    }

    /**
     * Panel requests: the preview card shows at once, stays and makes no
     * sound (NotificationX Pro plays a sound only when `sound` isn't `none`).
     * Global-queue notifications take their timing from `settings`, so that
     * is changed too. Other requests are returned unchanged.
     *
     * @param array $args The preview's notificationXArr.
     * @return array
     */
    public function panel_notifications( $args ) {
        if ( ! is_array( $args ) || empty( $args['nxPreview'] ) || ! $this->is_panel_request() ) {
            return $args;
        }
        foreach ( array( 'active', 'pressbar', 'gdpr', 'popup', 'exit_intent' ) as $group ) {
            if ( empty( $args[ $group ] ) || ! is_array( $args[ $group ] ) ) {
                continue;
            }
            foreach ( $args[ $group ] as $source => $item ) {
                if ( isset( $item['post'] ) && is_array( $item['post'] ) ) {
                    $args[ $group ][ $source ]['post']          = $this->panel_timing( $item['post'] );
                    $args[ $group ][ $source ]['post']['sound'] = 'none';
                }
            }
        }
        if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
            $args['settings'] = $this->panel_timing( $args['settings'] );
        }
        return $args;
    }

    /**
     * @param array $settings Notification or global settings.
     * @return array
     */
    protected function panel_timing( $settings ) {
        $settings['delay_before'] = self::PANEL_DELAY;
        $settings['display_for']  = self::PANEL_DISPLAY_FOR;
        $settings['loop']         = false;
        return $settings;
    }

    /**
     * Panel requests get a bare page: the site's head and footer (its styles,
     * NotificationX and add-on scripts) without the page content, so each
     * update loads quickly.
     *
     * @param string $template The template WordPress chose.
     * @return string
     */
    public function panel_template( $template ) {
        if ( ! $this->is_panel_request() ) {
            return $template;
        }
        $panel = __DIR__ . '/views/preview-panel.php';
        return file_exists( $panel ) ? $panel : $template;
    }

    /**
     * CSS for panel requests: no scrollbars, and no entrance animation unless
     * the panel asked for it. Added to the front-end stylesheet in
     * enqueue_scripts().
     *
     * @return string
     */
    protected function panel_styles() {
        $css = 'html,body{overflow:hidden!important;}';
        if ( ! $this->is_panel_replay() ) {
            // The card, and NotificationX Pro's mobile card.
            $css .= '.notificationx-frontend .nx-notification,.notificationx-frontend .nx-res-notification{animation:none!important;}';
        }
        return $css;
    }

    /**
     * Adds the live preview panel's settings to the Preview button's config
     * (`live_preview`), which the builder's sidebar panel reads.
     *
     * @param array $preview The Preview button's config.
     * @return array
     */
    public function live_preview_config( $preview ) {
        if ( is_array( $preview ) ) {
            $preview['live_preview'] = $this->live_preview_excluded();
        }
        return $preview;
    }

    /**
     * Notification types and sources the live preview panel is hidden for:
     * bars (they keep their own preview in the builder), popups, exit intent
     * and the cookie notice (too large for the panel), inline types and
     * Flashing Tab (no card to show). Inline sources (`*_inline`) and sources
     * with their own Preview page (`nx_preview_url`) are always hidden too.
     *
     * @since x.x.x
     *
     * @return array{types: string[], sources: string[]}
     */
    public function live_preview_excluded() {
        $defaults = array(
            'types'   => array( 'notification_bar', 'popup', 'exit_intent', 'gdpr', 'inline', 'flashing_tab' ),
            'sources' => array( 'press_bar', 'popup_notification', 'gdpr_notification', 'flashing_tab' ),
        );
        /**
         * Filters the types and sources the builder's live preview panel is
         * hidden for.
         *
         * @since x.x.x
         *
         * @param array $excluded `types` and `sources`: lists of ids.
         */
        $excluded = apply_filters( 'nx_live_preview_excluded', $defaults );

        $clean = array();
        foreach ( $defaults as $key => $list ) {
            if ( is_array( $excluded ) && isset( $excluded[ $key ] ) && is_array( $excluded[ $key ] ) ) {
                $list = $excluded[ $key ];
            }
            $list          = array_map( 'sanitize_key', array_filter( $list, 'is_string' ) );
            $clean[ $key ] = array_values( array_unique( array_filter( $list ) ) );
        }
        return $clean;
    }
}

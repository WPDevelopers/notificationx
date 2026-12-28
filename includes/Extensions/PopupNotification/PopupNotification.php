<?php

/**
 * Popup Notification
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Extensions\Popup;

use NotificationX\Admin\Entries;
use NotificationX\Admin\InfoTooltipManager;
use NotificationX\Core\PostType;
use NotificationX\Core\Helper;
use NotificationX\GetInstance;
use NotificationX\Core\Rules;
use NotificationX\Extensions\GlobalFields;
use NotificationX\Extensions\Extension;

/**
 * Popup Extension
 * @method static Popup get_instance($args = null)
 */
class PopupNotification extends Extension {
    /**
     * Instance of Popup
     *
     * @var Popup
     */
    use GetInstance;

    public $priority        = 15;
    public $id              = 'popup_notification';
    public $doc_link        = 'https://notificationx.com/docs/how-to-show-announcement-using-notificationx/';
    public $types           = 'popup';
    public $module          = 'modules_popup';

    /**
     * Form submissions one visitor may send to one popup per window
     * (filter `nx_popup_submit_rate_limit`; 0 or less turns the limit off).
     */
    const SUBMIT_RATE_LIMIT = 30;

    /**
     * Length of that window in seconds (filter `nx_popup_submit_rate_window`).
     */
    const SUBMIT_RATE_WINDOW = 600;

    /**
     * Longest value kept for each submitted field, in characters
     * (filter `nx_popup_submit_max_lengths`). Longer values are cut, except
     * the email: a longer email is dropped and the rest is kept.
     */
    const SUBMIT_MAX_LENGTHS = array(
        'message' => 5000,
        'name'    => 255,
        'title'   => 500,
        'email'   => 254,
        'theme'   => 100,
    );

    /**
     * Initially Invoked when initialized.
     */
    public function __construct(){
        parent::__construct();
        add_filter( "nx_save_post_{$this->id}", [ $this, 'sanitize_click_trigger' ], 10, 1 );
    }

    /**
     * "When to Open" values.
     *
     * @since 3.4.1
     */
    const OPEN_ON = [ 'auto', 'click', 'both' ];

    /**
     * The click targets the owner typed, as safe selectors: CSS classes and
     * IDs only (".offer, #promo"; a bare name is a class). Anything else is
     * dropped, so the front end never runs an arbitrary selector.
     *
     * @since 3.4.1
     * @param mixed $value Typed value.
     * @return string Comma-separated selectors.
     */
    public static function click_selectors( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $out = [];
        foreach ( explode( ',', $value ) as $part ) {
            $part = trim( $part );
            if ( '' === $part ) {
                continue;
            }
            if ( '.' !== $part[0] && '#' !== $part[0] ) {
                $part = '.' . $part;
            }
            if ( preg_match( '/^[.#]-?[A-Za-z_][A-Za-z0-9_-]*$/', $part ) && ! in_array( $part, $out, true ) ) {
                $out[] = $part;
            }
        }
        return implode( ', ', array_slice( $out, 0, 10 ) );
    }

    /**
     * Whether a visitor's click can open this notification (an Announcement
     * whose "When to Open" is click or both).
     *
     * @since 3.4.1
     * @param array $settings Notification.
     * @return bool
     */
    public static function opens_on_click( $settings ) {
        return is_array( $settings )
            && 'popup_notification' === ( $settings['source'] ?? '' )
            && in_array( $settings['popup_open_on'] ?? 'auto', [ 'click', 'both' ], true );
    }

    /**
     * Keep the click trigger settings valid on save.
     *
     * @since 3.4.1
     * @param array $post Row to save.
     * @return array
     */
    public function sanitize_click_trigger( $post ) {
        if ( ! is_array( $post ) || ! isset( $post['data'] ) || ! is_array( $post['data'] ) ) {
            return $post;
        }
        $data = &$post['data'];
        if ( isset( $data['popup_open_on'] ) && ! in_array( $data['popup_open_on'], self::OPEN_ON, true ) ) {
            $data['popup_open_on'] = 'auto';
        }
        if ( isset( $data['popup_click_selector'] ) ) {
            $data['popup_click_selector'] = self::click_selectors( $data['popup_click_selector'] );
        }
        return $post;
    }

    public function init() {
        parent::init();
    }

    public function init_extension()
    {
        $this->title = __('Announcement', 'notificationx');
        $this->module_title = __('Announcement', 'notificationx');
        $this->themes = [
            'theme-one' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-one.png',
                'defaults' => [
                    'popup_title'             => __('Want to build credibility & boost sales?', 'notificationx'),
                    'popup_content'           => __('We help you optimize conversions & drive sales', 'notificationx'),
                    'popup_button_text'       => __('Get Started with Free Plan', 'notificationx'),
                    'position'                => 'center',
                ],
                'column'  => "5",
            ],
            'theme-two' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-two.png',
                'defaults' => [
                    'popup_title'             => __('Boost your sales using SureCart', 'notificationx'),
                    'popup_content'           => __('<iframe width="560" height="315" src="https://www.youtube.com/embed/dw176Jmk74M?si=3suUqkCkQuYQrh2G" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>', 'notificationx'),
                    'popup_button_text'       => __('See How', 'notificationx'),
                    'position'                => 'center',
                ],
                'column'  => "5",
            ],
            
            'theme-four' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-four.webp',
                'defaults' => [
                    'popup_title'             => __('Need Help?', 'notificationx'),
                    'popup_content'           => __('Get the latest news and updates delivered to your inbox.', 'notificationx'),
                    'popup_button_text'       => __('Submit', 'notificationx'),
                    'position'                => 'center',
                ],
                'column'  => "5",
            ],
            'theme-five' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-five.webp',
                'defaults' => [
                    'popup_title'             => __('Need Help?', 'notificationx'),
                    'popup_content'           => __('Subscribe to receive exclusive offers and updates directly in your inbox.', 'notificationx'),
                    'popup_email_placeholder' => __('Enter your email address', 'notificationx'),
                    'popup_button_text'       => __('Submit', 'notificationx'),
                    'position'                => 'center',
                ],
                'is_pro' => true,
                'column'  => "5",
            ],
            'theme-seven' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-seven.webp',
                'defaults' => [
                    'popup_title'               => __('Want latest updates?', 'notificationx'),
                    'popup_subtitle'            => __('Would like to get the lastes news & updates instantly?', 'notificationx'),
                    'popup_email_placeholder'   => __('Enter email address', 'notificationx'),
                    'popup_button_text'         => __('Get In Touch', 'notificationx'),
                    'popup_icon'                => 'mail_icon.svg',
                    'popup_button_icon'         => 'mail_icon.svg',
                    'position'                  => 'center',
                ],
                'is_pro' => true,
                'column'  => "5",
            ],
            'theme-six' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-six.webp',
                'defaults' => [
                    'popup_title'             => __('Get latest news & updates', 'notificationx'),
                    'popup_email_placeholder' => __('Your email address', 'notificationx'),
                    'popup_button_text'       => __('Submit Now', 'notificationx'),
                    'position'                => 'center',
                ],
                'is_pro' => true,
                'column'  => "5",
            ],
            'theme-three' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-three.png',
                'defaults' => [
                    'popup_title'                    => __('All Offers', 'notificationx'),
                    'popup_button_text'              => __('Latest Offers', 'notificationx'),
                    'popup_button_icon'              => 'latest_offer.svg',
                    'position'                       => 'center',
                ],
                'column'   => "5",
            ],
            // Coupon Popup card (light) — headline + description + copyable
            // coupon code + "Get Coupon" CTA + dismiss link.
            'theme-eight' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-eight.png',
                'defaults' => [
                    'popup_title'        => __('35% OFF NOW', 'notificationx'),
                    'popup_content'      => __('Get an extra 35% off on all products!', 'notificationx'),
                    'popup_coupon_code'  => __('GET35OFF', 'notificationx'),
                    'popup_button_text'  => __('Get Coupon', 'notificationx'),
                    'popup_button_url'   => '#',
                    'position'           => 'center',
                ],
                'column'  => "5",
            ],
            // Festive/seasonal coupon popup — doodle-textured colored header
            // with a wavy divider, big discount headline, an eyebrow tagline,
            // a headline + copyable coupon code + soft dismiss link (no CTA).
            'theme-eleven' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-eleven.png?v=2',
                'defaults' => [
                    'popup_subtitle'     => __('Back to School Deal', 'notificationx'),
                    'popup_title'        => __('25% OFF!', 'notificationx'),
                    'popup_content'      => __('Get a ready-to-go healthy lunchbox kit', 'notificationx'),
                    'popup_coupon_code'  => __('BTS2025', 'notificationx'),
                    'position'           => 'center',
                ],
                'column'  => "5",
            ],
            // High-impact electronics flash-sale coupon popup — bold yellow
            // card, a rotated "%OFF" sticker badge (subtitle = the big number),
            // headline + subtext + copyable coupon code (no CTA / dismiss).
            'theme-twelve' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-twelve.png',
                'defaults' => [
                    'popup_subtitle'     => __('64%', 'notificationx'),
                    'popup_title'        => __('Enjoy 64% Electronics Sale', 'notificationx'),
                    'popup_content'      => __('Upgrade your gadgets at unbeatable prices.', 'notificationx'),
                    'popup_coupon_code'  => __('ELEC 4512658', 'notificationx'),
                    'position'           => 'center',
                ],
                'column'  => "5",
            ],
            // Multi-tier discount popup — gift hero, two-tone heading, a list of
            // coupon "tickets" (percent + code + validity) and a "Claim Now" CTA.
            'theme-thirteen' => [
                'source' => NOTIFICATIONX_ADMIN_URL . 'images/extensions/themes/popup/popup-theme-thirteen.png',
                'defaults' => [
                    'popup_title'        => __('Buy Upto $500', 'notificationx'),
                    'popup_subtitle'     => __('And Get Discount Now', 'notificationx'),
                    'popup_content'      => __('Take discount in your next order', 'notificationx'),
                    'popup_button_text'  => __('Claim Now', 'notificationx'),
                    'popup_button_url'   => '#',
                    'popup_coupon_repeater' => [
                        [
                            'coupon_percent'  => __('20%', 'notificationx'),
                            'coupon_code'     => __('#SAVE20', 'notificationx'),
                            'coupon_validity' => __('Valid for 7 Days', 'notificationx'),
                        ],
                    ],
                    'position'           => 'center',
                ],
                'column'  => "5",
            ],

        ];
    }

     public function init_fields() {
        parent::init_fields();
        add_filter('nx_design_tab_fields', [$this, 'design_fields'], 99);
        add_filter('nx_content_fields', [$this, 'content_fields'], 999);
        add_filter('nx_customize_fields', [$this, 'customize_fields'], 999);
        add_filter('nx_display_fields', [$this, 'display_fields'], 999);
    }

    public function display_fields($fields) {
        // Hide image selection 
        if (isset($fields['image-section'])) {
            $fields['image-section'] = Rules::is('source', $this->id, true, $fields['image-section']);
        }
        return $fields;
    }

    public function design_fields( $fields ) {
        if (isset($fields['advance_design_section']['fields']['design'])) {
            $fields['advance_design_section']['fields']['design'] = Rules::is('source', $this->id, true, $fields['advance_design_section']['fields']['design']);
        }
        if (isset($fields['advance_design_section']['fields']['typography'])) {
            $fields['advance_design_section']['fields']['typography'] = Rules::is('source', $this->id, true, $fields['advance_design_section']['fields']['typography']);
        }
        if (isset($fields['advance_design_section']['fields']['image-appearance'])) {
            $fields['advance_design_section']['fields']['image-appearance'] = Rules::is('source', $this->id, true, $fields['advance_design_section']['fields']['image-appearance']);
        }
        if (isset($fields['advance_design_section']['fields']['link_button_design'])) {
            $fields['advance_design_section']['fields']['link_button_design'] = Rules::is('source', $this->id, true, $fields['advance_design_section']['fields']['link_button_design']);
        }

        // Popup Container Design Section
        $fields['advance_design_section']['fields']['popup_design'] = [
            'label'    => __("Popup Design", 'notificationx'),
            'name'     => "popup_design",
            'type'     => "section",
            'priority' => 5,
            'rules'    => Rules::logicalRule([
                Rules::is('source', $this->id, false),
                GlobalFields::advanced_design_rule(),
            ]),
            'fields' => [
                [
                    'label' => __("Background Color", 'notificationx'),
                    'name'  => "popup_bg_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Overlay Background Color", 'notificationx'),
                    'name'  => "overlay_color",
                    'type'  => "colorpicker",
                    'help'  => __('Background color of the overlay behind the popup', 'notificationx'),
                ],
                [
                    'label'       => __('Popup Width', 'notificationx'),
                    'name'        => "popup_width",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Maximum width of the popup container', 'notificationx'),
                ],
                [
                    'label'       => __('Border Radius', 'notificationx'),
                    'name'        => "popup_border_radius",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Rounded corners for the popup container', 'notificationx'),
                ],
                [
                    'label'       => __('Popup Padding', 'notificationx'),
                    'name'        => "popup_padding",
                    'type'        => "text",
                    'help'        => __('Internal spacing of popup content (e.g., 30px or 20px 30px)', 'notificationx'),
                ],
                [
                    'label' => __("Close Button Color", 'notificationx'),
                    'name'  => "close_btn_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label'       => __('Close Button Size', 'notificationx'),
                    'name'        => "close_btn_size",
                    'type'        => "number",
                    'description' => 'px',
                ],
            ]
        ];

        // Typography Section
        $fields['advance_design_section']['fields']['popup_typography'] = [
            'label'    => __("Typography", 'notificationx'),
            'name'     => "popup_typography",
            'type'     => "section",
            'priority' => 6,
            'rules'    => Rules::logicalRule([
                Rules::is('source', $this->id, false),
                GlobalFields::advanced_design_rule(),
            ]),
            'fields' => [
                [
                    'label'   => __("Title Color", 'notificationx'),
                    'name'    => "popup_title_color",
                    'type'    => "colorpicker",
                ],
                [
                    'label'       => __('Title Font Size', 'notificationx'),
                    'name'        => "popup_title_font_size",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Font size for the popup title', 'notificationx'),
                ],
                [
                    'label'       => __('Title Font Weight', 'notificationx'),
                    'name'        => "popup_title_font_weight",
                    'type'        => "select",
                    'options'     => GlobalFields::get_instance()->normalize_fields([
                        '300' => __('Light (300)', 'notificationx'),
                        '400' => __('Normal (400)', 'notificationx'),
                        '500' => __('Medium (500)', 'notificationx'),
                        '600' => __('Semi Bold (600)', 'notificationx'),
                        '700' => __('Bold (700)', 'notificationx'),
                        '800' => __('Extra Bold (800)', 'notificationx'),
                    ]),
                ],
                [
                    'label' => __("Subtitle Color", 'notificationx'),
                    'name'  => "popup_subtitle_color",
                    'type'  => "colorpicker",
                    'rules' => Rules::is('themes', 'popup_notification_theme-seven'),
                ],
                [
                    'label'       => __('Subtitle Font Size', 'notificationx'),
                    'name'        => "popup_subtitle_font_size",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Font size for the popup subtitle', 'notificationx'),
                    'rules'       => Rules::is('themes', 'popup_notification_theme-seven'),
                ],
                [
                    'label' => __("Content/Message Color", 'notificationx'),
                    'name'  => "popup_content_color",
                    'type'  => "colorpicker",
                    'rules' => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-one'),
                        Rules::is('themes', 'popup_notification_theme-two'),
                        Rules::is('themes', 'popup_notification_theme-three'),
                        Rules::is('themes', 'popup_notification_theme-four'),
                        Rules::is('themes', 'popup_notification_theme-five'),
                    ], 'or'),
                ],
                [
                    'label'       => __('Content/Message Font Size', 'notificationx'),
                    'name'        => "popup_content_font_size",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Font size for the popup content/message text', 'notificationx'),
                    'rules'       => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-one'),
                        Rules::is('themes', 'popup_notification_theme-two'),
                        Rules::is('themes', 'popup_notification_theme-three'),
                        Rules::is('themes', 'popup_notification_theme-four'),
                        Rules::is('themes', 'popup_notification_theme-five'),
                    ], 'or'),
                ],
            ]
        ];

        // Button Design Section
        $fields['advance_design_section']['fields']['popup_button_design'] = [
            'label'    => __("Button Design", 'notificationx'),
            'name'     => "popup_button_design",
            'type'     => "section",
            'priority' => 7,
            'rules'    => Rules::logicalRule([
                Rules::is('source', $this->id, false),
                GlobalFields::advanced_design_rule(),
            ]),
            'fields' => [
                [
                    'label' => __("Background Color", 'notificationx'),
                    'name'  => "popup_button_bg_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Hover Background Color", 'notificationx'),
                    'name'  => "popup_button_hover_bg_color",
                    'type'  => "colorpicker",
                    'help'  => __('Background color when button is hovered', 'notificationx'),
                ],
                [
                    'label' => __("Text Color", 'notificationx'),
                    'name'  => "popup_button_text_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Hover Text Color", 'notificationx'),
                    'name'  => "popup_button_hover_text_color",
                    'type'  => "colorpicker",
                    'help'  => __('Text color when button is hovered', 'notificationx'),
                ],
                [
                    'label' => __("Border Color", 'notificationx'),
                    'name'  => "popup_button_border_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Hover Border Color", 'notificationx'),
                    'name'  => "popup_button_border_hover_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label'       => __('Border Width', 'notificationx'),
                    'name'        => "popup_button_border_width",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Width of the button border', 'notificationx'),
                ],
                [
                    'label'       => __('Font Size', 'notificationx'),
                    'name'        => "popup_button_font_size",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Font Weight', 'notificationx'),
                    'name'        => "popup_button_font_weight",
                    'type'        => "select",
                    'options'     => GlobalFields::get_instance()->normalize_fields([
                        '300' => __('Light (300)', 'notificationx'),
                        '400' => __('Normal (400)', 'notificationx'),
                        '500' => __('Medium (500)', 'notificationx'),
                        '600' => __('Semi Bold (600)', 'notificationx'),
                        '700' => __('Bold (700)', 'notificationx'),
                    ]),
                ],
                [
                    'label'       => __('Border Radius', 'notificationx'),
                    'name'        => "popup_button_border_radius",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Rounded corners for the button', 'notificationx'),
                ],
                [
                    'label'       => __('Padding', 'notificationx'),
                    'name'        => "popup_button_padding",
                    'type'        => "text",
                    'help'        => __('Button spacing in CSS format (e.g., 12px 24px)', 'notificationx'),
                ],
                [
                    'label'       => __('Button Width', 'notificationx'),
                    'name'        => "popup_button_width",
                    'type'        => "select",
                    'default'     => 'auto',
                    'options'     => GlobalFields::get_instance()->normalize_fields([
                        'auto' => __('Auto Width', 'notificationx'),
                        '100%' => __('Full Width', 'notificationx'),
                        'custom' => __('Custom Width', 'notificationx'),
                    ]),
                ],
                [
                    'label'       => __('Custom Button Width', 'notificationx'),
                    'name'        => "popup_button_custom_width",
                    'type'        => "number",
                    'description' => 'px',
                    'rules'       => Rules::is('popup_button_width', 'custom'),
                ],
            ]
        ];

        // Email Input Design Section (for email collection themes)
        $fields['advance_design_section']['fields']['popup_email_design'] = [
            'label'    => __("Email Input Design", 'notificationx'),
            'name'     => "popup_email_design",
            'type'     => "section",
            'priority' => 8,
            'rules'    => Rules::logicalRule([
                Rules::is('source', $this->id, false),
                GlobalFields::advanced_design_rule(),
                Rules::logicalRule([
                    Rules::is('themes', 'popup_notification_theme-five'),
                    Rules::is('themes', 'popup_notification_theme-six'),
                    Rules::is('themes', 'popup_notification_theme-seven'),
                ], 'or'),
            ]),
            'fields' => [
                [
                    'label' => __("Input Background Color", 'notificationx'),
                    'name'  => "popup_email_bg_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Input Text Color", 'notificationx'),
                    'name'  => "popup_email_text_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Input Border Color", 'notificationx'),
                    'name'  => "popup_email_border_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label' => __("Input Focus Border Color", 'notificationx'),
                    'name'  => "popup_email_focus_border_color",
                    'type'  => "colorpicker",
                    'help'  => __('Border color when input is focused', 'notificationx'),
                ],
                [
                    'label' => __("Placeholder Text Color", 'notificationx'),
                    'name'  => "popup_email_placeholder_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label'       => __('Input Font Size', 'notificationx'),
                    'name'        => "popup_email_font_size",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Input Border Width', 'notificationx'),
                    'name'        => "popup_email_border_width",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Input Border Radius', 'notificationx'),
                    'name'        => "popup_email_border_radius",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Input Padding', 'notificationx'),
                    'name'        => "popup_email_padding",
                    'type'        => "text",
                    'help'        => __('Input field spacing in CSS format (e.g., 12px 16px)', 'notificationx'),
                ],
                [
                    'label'       => __('Input Height', 'notificationx'),
                    'name'        => "popup_email_height",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Height of the email input field', 'notificationx'),
                ],
            ]
        ];

        // Repeater Items Design Section (for theme-three only)
        $fields['advance_design_section']['fields']['popup_repeater_design'] = [
            'label'    => __("Content Items Design", 'notificationx'),
            'name'     => "popup_repeater_design",
            'type'     => "section",
            'priority' => 9,
            'rules'    => Rules::logicalRule([
                Rules::is('source', $this->id, false),
                GlobalFields::advanced_design_rule(),
                Rules::is('themes', 'popup_notification_theme-three'),
            ]),
            'fields' => [
                [
                    'label' => __("Item Background Color", 'notificationx'),
                    'name'  => "popup_repeater_item_bg_color",
                    'type'  => "colorpicker",
                    'help'  => __('Background color for each content item', 'notificationx'),
                ],
                [
                    'label' => __("Highlight Text Color", 'notificationx'),
                    'name'  => "popup_repeater_highlight_color",
                    'type'  => "colorpicker",
                    'help'  => __('Color for the highlight text (e.g., "30% OFF")', 'notificationx'),
                ],
                [
                    'label' => __("Item Title Color", 'notificationx'),
                    'name'  => "popup_repeater_title_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label'       => __('Item Title Font Size', 'notificationx'),
                    'name'        => "popup_repeater_title_font_size",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Item Title Font Weight', 'notificationx'),
                    'name'        => "popup_repeater_title_font_weight",
                    'type'        => "select",
                    'options'     => GlobalFields::get_instance()->normalize_fields([
                        '400' => __('Normal (400)', 'notificationx'),
                        '500' => __('Medium (500)', 'notificationx'),
                        '600' => __('Semi Bold (600)', 'notificationx'),
                        '700' => __('Bold (700)', 'notificationx'),
                    ]),
                ],
                [
                    'label' => __("Item Subtitle Color", 'notificationx'),
                    'name'  => "popup_repeater_subtitle_color",
                    'type'  => "colorpicker",
                ],
                [
                    'label'       => __('Item Subtitle Font Size', 'notificationx'),
                    'name'        => "popup_repeater_subtitle_font_size",
                    'type'        => "number",
                    'description' => 'px',
                ],
                [
                    'label'       => __('Item Border Radius', 'notificationx'),
                    'name'        => "popup_repeater_item_border_radius",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Rounded corners for each content item', 'notificationx'),
                ],
                [
                    'label'       => __('Item Padding', 'notificationx'),
                    'name'        => "popup_repeater_item_padding",
                    'type'        => "text",
                    'help'        => __('Internal spacing for each content item (e.g., 16px)', 'notificationx'),
                ],
                [
                    'label'       => __('Item Spacing', 'notificationx'),
                    'name'        => "popup_repeater_item_spacing",
                    'type'        => "number",
                    'description' => 'px',
                    'help'        => __('Space between content items', 'notificationx'),
                ],
            ]
        ];

        return $fields;
    }

    public function content_fields( $fields ) {
        if (isset($fields['utm_options'])) {
            $fields['utm_options'] = Rules::is('source', $this->id, true, $fields['utm_options']);
        }
        if (isset($fields['content'])) {
            $fields['content'] = Rules::is('source', $this->id, true, $fields['content']);
        }

        $fields['popup_content'] = [
            'label'    => __('Popup Content', 'notificationx'),
            'name'     => 'popup_content',
            'type'     => 'section',
            'priority' => 5,
            'rules'    => Rules::is('source', $this->id),
            'fields'   => [
                [
                    'label'    => __('Title', 'notificationx'),
                    'name'     => 'popup_title',
                    'type'     => 'text',
                    'priority' => 10,
                    'default'  => __('Special Offer!', 'notificationx'),
                ],
                [
                    'label'    => __('Subtitle', 'notificationx'),
                    'name'     => 'popup_subtitle',
                    'type'     => 'text',
                    'priority' => 12,
                    // No global field-level default: a hardcoded value here pre-fills the
                    // field and blocks each theme's own `defaults` (subtitle) from applying
                    // on selection, so coupon themes (eleven/twelve/thirteen) inherited the
                    // wrong subtitle. Leave empty so the selected theme's default fills it.
                    'default'  => '',
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-seven'),
                        Rules::is('themes', 'popup_notification_theme-eleven'),
                        Rules::is('themes', 'popup_notification_theme-twelve'),
                        Rules::is('themes', 'popup_notification_theme-thirteen'),
                    ], 'or'),
                ],
                [
                    'label'       => __('Popup Icon', 'notificationx'),
                    'name'        => 'popup_icon',
                    'type'        => 'icon-picker',
                    'priority'    => 15,
                    'iconPrefix'  => NOTIFICATIONX_ADMIN_URL . 'images/icons/',
                    'default'     => 'mail_icon.svg',
                    'rules'       => Rules::is('themes', 'popup_notification_theme-seven'),
                    'options'     => [
                        [
                            'icon'  => 'mail_icon.svg',
                            'label' => __('Mail Icon', 'notificationx')
                        ],
                    ],
                ],
                [
                    'label'    => __('Content', 'notificationx'),
                    'name'     => 'popup_content',
                    'type'     => 'textarea',
                    'priority' => 20,
                    'default'  => __('Don\'t miss out on this amazing deal!', 'notificationx'),
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-one'),
                        Rules::is('themes', 'popup_notification_theme-two'),
                        Rules::is('themes', 'popup_notification_theme-seven'),
                        Rules::is('themes', 'popup_notification_theme-eight'),
                        Rules::is('themes', 'popup_notification_theme-eleven'),
                        Rules::is('themes', 'popup_notification_theme-twelve'),
                        Rules::is('themes', 'popup_notification_theme-thirteen'),
                    ], 'or'),
                ],
                // Coupon code (with copy-to-clipboard) for the coupon-popup card
                // themes (theme-eight / -eleven / -twelve).
                [
                    'label'       => __('Coupon Code', 'notificationx'),
                    'name'        => 'popup_coupon_code',
                    'type'        => 'text',
                    'priority'    => 22,
                    // No global field-level default: it pre-filled the field with theme-eight's
                    // code and blocked theme-eleven/-twelve's own coupon-code defaults from
                    // applying on selection. Leave empty so the selected theme's default fills it.
                    'default'     => '',
                    'placeholder' => __('GET35OFF', 'notificationx'),
                    'rules'       => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-eight'),
                        Rules::is('themes', 'popup_notification_theme-eleven'),
                        Rules::is('themes', 'popup_notification_theme-twelve'),
                    ], 'or'),
                ],
                // Multi-tier coupon "tickets" (percent + code + validity) for the
                // multi-tier discount popup (theme-thirteen).
                [
                    'label'    => __('Coupon Tickets', 'notificationx'),
                    'name'     => 'popup_coupon_repeater',
                    'type'     => 'repeater',
                    'priority' => 23,
                    'rules'    => Rules::is('themes', 'popup_notification_theme-thirteen'),
                    'button'   => [
                        'label' => __('Add Coupon', 'notificationx'),
                    ],
                    'fields'   => [
                        [
                            'label'       => __('Discount', 'notificationx'),
                            'name'        => 'coupon_percent',
                            'type'        => 'text',
                            'placeholder' => __('e.g. 20%', 'notificationx'),
                            'help'        => __('Big discount value shown on the left (e.g. "20%").', 'notificationx'),
                        ],
                        [
                            'label'       => __('Coupon Code', 'notificationx'),
                            'name'        => 'coupon_code',
                            'type'        => 'text',
                            'placeholder' => __('e.g. #SAVE20', 'notificationx'),
                        ],
                        [
                            'label'       => __('Validity', 'notificationx'),
                            'name'        => 'coupon_validity',
                            'type'        => 'text',
                            'placeholder' => __('e.g. Valid for 7 Days', 'notificationx'),
                        ],
                    ],
                    // One starter coupon by default. The QuickBuilder repeater always
                    // renders a single row for an unsaved field, so a one-row default
                    // keeps the editor, the saved data and the front end consistent
                    // (all show one coupon); users add more with the Add Coupon button.
                    'default'  => [
                        [
                            'coupon_percent'  => __('20%', 'notificationx'),
                            'coupon_code'     => __('#SAVE20', 'notificationx'),
                            'coupon_validity' => __('Valid for 7 Days', 'notificationx'),
                        ],
                    ],
                ],
                // Form Field Toggles - only for form submission themes (4-7)
                [
                    'label'    => __('Show Name Field', 'notificationx'),
                    'name'     => 'popup_show_name_field',
                    'type'     => 'toggle',
                    'priority' => 25,
                    'default'  => false,
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-four'),
                        Rules::is('themes', 'popup_notification_theme-five'),
                        Rules::is('themes', 'popup_notification_theme-six'),
                        Rules::is('themes', 'popup_notification_theme-seven'),
                    ], 'or'),
                    'is_pro'   => true,
                ],
                [
                    'label'    => __('Name Field Text', 'notificationx'),
                    'name'     => 'popup_name_placeholder',
                    'type'     => 'text',
                    'priority' => 30,
                    'default'  => __('Enter your name', 'notificationx'),
                    'rules'    => Rules::logicalRule([
                        Rules::logicalRule([
                            Rules::is('themes', 'popup_notification_theme-four'),
                            Rules::is('themes', 'popup_notification_theme-five'),
                            Rules::is('themes', 'popup_notification_theme-six'),
                            Rules::is('themes', 'popup_notification_theme-seven'),
                        ], 'or'),
                        Rules::is('popup_show_name_field', true),
                    ]),
                ],
                [
                    'label'    => __('Show Email Field', 'notificationx'),
                    'name'     => 'popup_show_email_field',
                    'type'     => 'toggle',
                    'priority' => 35,
                    'info'     => InfoTooltipManager::get_instance()->render('popup_notification_email_field'),
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-four'),
                        Rules::is('themes', 'popup_notification_theme-five'),
                        Rules::is('themes', 'popup_notification_theme-six'),
                        Rules::is('themes', 'popup_notification_theme-seven'),
                    ], 'or'),
                    'is_pro'   => true,
                ],
                 [
                    'label'    => __('Email Field Text', 'notificationx'),
                    'name'     => 'popup_email_placeholder',
                    'type'     => 'text',
                    'priority' => 40,
                    'default'  => __('Enter your email', 'notificationx'),
                    'rules'    => Rules::logicalRule([
                        Rules::logicalRule([
                            Rules::is('themes', 'popup_notification_theme-four'),
                            Rules::is('themes', 'popup_notification_theme-five'),
                            Rules::is('themes', 'popup_notification_theme-six'),
                            Rules::is('themes', 'popup_notification_theme-seven'),
                        ], 'or'),
                        Rules::is('popup_show_email_field', true),
                    ]),
                ],
                [
                    'label'    => __('Show Message Field', 'notificationx'),
                    'name'     => 'popup_show_message_field',
                    'type'     => 'toggle',
                    'priority' => 45,
                    'info'     => InfoTooltipManager::get_instance()->render('popup_notification_message_field'),
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-four'),
                        Rules::is('themes', 'popup_notification_theme-five'),
                        Rules::is('themes', 'popup_notification_theme-six'),
                        Rules::is('themes', 'popup_notification_theme-seven'),
                    ], 'or'),
                    'default'  => true,
                ],
                [
                    'label'    => __('Message Field Text', 'notificationx'),
                    'name'     => 'popup_message_placeholder',
                    'type'     => 'text',
                    'priority' => 50,
                    'default'  => __('Enter your message...', 'notificationx'),
                    'rules'    => Rules::logicalRule([
                        Rules::logicalRule([
                            Rules::is('themes', 'popup_notification_theme-four'),
                            Rules::is('themes', 'popup_notification_theme-five'),
                            Rules::is('themes', 'popup_notification_theme-six'),
                            Rules::is('themes', 'popup_notification_theme-seven'),
                        ], 'or'),
                        Rules::is('popup_show_message_field', true),
                    ]),
                ],

                // Common Button Text field for all themes (theme-eleven and
                // theme-twelve have no CTA — the copyable coupon code is the CTA).
                [
                    'label'    => __('Button Text', 'notificationx'),
                    'name'     => 'popup_button_text',
                    'type'     => 'text',
                    'priority' => 55,
                    'default'  => __('Get Offer', 'notificationx'),
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-eleven', true),
                        Rules::is('themes', 'popup_notification_theme-twelve', true),
                    ], 'and'),
                ],
                // Button URL field - only for themes 1-3 (promotional themes with external links)
                [
                    'label'    => __('Button URL', 'notificationx'),
                    'name'     => 'popup_button_url',
                    'type'     => 'text',
                    'priority' => 60,
                    'default'  => '#',
                    'rules'    => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-one'),
                        Rules::is('themes', 'popup_notification_theme-two'),
                        Rules::is('themes', 'popup_notification_theme-three'),
                        Rules::is('themes', 'popup_notification_theme-eight'),
                        Rules::is('themes', 'popup_notification_theme-thirteen'),
                    ], 'or'),
                ],

                // Button Icon field - only for theme-three and theme-seven
                [
                    'label'       => __('Button Icon', 'notificationx'),
                    'name'        => 'popup_button_icon',
                    'type'        => 'icon-picker',
                    'priority'    => 62,
                    'iconPrefix'  => NOTIFICATIONX_ADMIN_URL . 'images/icons/',
                    'default'     => 'mail_icon.svg',
                    'options'     => [
                        [
                            'icon'  => 'mail_icon.svg',
                            'label' => __('Mail Icon', 'notificationx')
                        ],
                        [
                            'icon'  => 'latest_offer.svg',
                            'label' => __('Latest OFfer', 'notificationx')
                        ],
                        [
                            'icon'  => 'shop_now.svg',
                            'label' => __('Shop Now', 'notificationx')
                        ],
                        [
                            'icon'  => 'shop_now_white.svg',
                            'label' => __('Shop Now White', 'notificationx')
                        ],
                    ],
                    'description' => __('Select an icon to display with the button text', 'notificationx'),
                    'rules'       => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-three'),
                        Rules::is('themes', 'popup_notification_theme-seven'),
                    ], 'or'),
                ],
                'open_in_new_tab' => [
                    'label'   => __('Open URL in New Tab', 'notificationx'),
                    'name'    => 'open_in_new_tab',
                    'type'    => 'toggle',
                    'default' => false,
                    'rules'   => Rules::logicalRule([
                        Rules::is('themes', 'popup_notification_theme-one'),
                        Rules::is('themes', 'popup_notification_theme-two'),
                        Rules::is('themes', 'popup_notification_theme-three'),
                        Rules::is('themes', 'popup_notification_theme-eight'),
                        Rules::is('themes', 'popup_notification_theme-thirteen'),
                    ], 'or'),
                ],
                // Repeater fields - only for theme-three
                [
                    'label'    => __('Content Items', 'notificationx'),
                    'name'     => 'popup_content_repeater',
                    'type'     => 'repeater',
                    'priority' => 65,
                    'rules'    => Rules::is('themes', 'popup_notification_theme-three'),
                     'button'  => [
                        'label' => __('Add New', 'notificationx')
                    ],
                    'fields'   => [
                        [
                            'label' => __('Highlight Text', 'notificationx'),
                            'name'  => 'repeater_highlight_text',
                            'type'  => 'text',
                            'default' => __('30% OFF', 'notificationx'),
                            'help'  => __('Text that will be highlighted in a different color (e.g., "30% OFF")', 'notificationx'),
                        ],
                        [
                            'label' => __('Title', 'notificationx'),
                            'name'  => 'repeater_title',
                            'type'  => 'text',
                            'default' => __('Feature Title', 'notificationx'),
                        ],
                        [
                            'label' => __('Subtitle', 'notificationx'),
                            'name'  => 'repeater_subtitle',
                            'type'  => 'text',
                            'default' => __('Feature description', 'notificationx'),
                        ],
                    ],
                    'default' => [
                        [
                            'repeater_highlight_text' => __('30% OFF', 'notificationx'),
                            'repeater_title'          => __('Boost Sales', 'notificationx'),
                            'repeater_subtitle'       => __('Increase conversions with social proof', 'notificationx'),
                        ],
                        [
                            'repeater_highlight_text' => __('50% OFF', 'notificationx'),
                            'repeater_title'          => __('Build Trust', 'notificationx'),
                            'repeater_subtitle'       => __('Show real customer activity', 'notificationx'),
                        ],
                        [
                            'repeater_highlight_text' => __('LIMITED', 'notificationx'),
                            'repeater_title'          => __('Drive Action', 'notificationx'),
                            'repeater_subtitle'       => __('Create urgency and FOMO', 'notificationx'),
                        ],
                    ],
                ],
            ]
        ];

        return $fields;
    }

    /**
     * Fill EMPTY theme-specific fields from the selected theme's `defaults`.
     *
     * Why this is needed: the builder applies a theme's `defaults` on selection, but
     * fields that are rules-gated OUT of the initial theme (e.g. popup_subtitle,
     * popup_coupon_code, popup_coupon_repeater) get re-initialized to their own
     * field-level default when they mount, clobbering the theme default. As a result
     * the coupon themes (eleven/twelve/thirteen) ended up with the wrong/empty
     * subtitle, coupon code and coupon tickets on a default (untouched) publish — so
     * both the live Preview and the front end didn't match the design.
     *
     * This safety net fills only EMPTY values, so anything the user actually typed is
     * preserved. A repeater row that holds only framework metadata (index/chosen/
     * selected) with no real content counts as empty.
     *
     * @param array  $data       Flat settings array (content fields at top level).
     * @param string $theme_full Selected theme key, e.g. "popup_notification_theme-twelve".
     * @return array
     */
    private function fill_theme_defaults( $data, $theme_full ) {
        if ( empty( $theme_full ) || empty( $this->themes ) || ! is_array( $data ) ) {
            return $data;
        }
        // Strip the source-id prefix ("popup_notification_") to get the raw theme key.
        $prefix    = $this->id . '_';
        $theme_key = ( strpos( $theme_full, $prefix ) === 0 ) ? substr( $theme_full, strlen( $prefix ) ) : $theme_full;

        if ( empty( $this->themes[ $theme_key ]['defaults'] ) || ! is_array( $this->themes[ $theme_key ]['defaults'] ) ) {
            return $data;
        }
        // Keys the repeater/field framework injects into each row that carry no
        // user content — a row made up only of these is effectively empty.
        $meta_keys = array( 'index', 'chosen', 'selected' );
        foreach ( $this->themes[ $theme_key ]['defaults'] as $key => $value ) {
            $current  = isset( $data[ $key ] ) ? $data[ $key ] : null;
            $is_empty = ( null === $current || '' === $current );
            if ( is_array( $current ) ) {
                // Empty array, or an array whose rows only hold framework metadata
                // (e.g. a clobbered repeater like [{index, chosen, selected}]).
                $has_real = false;
                foreach ( $current as $item ) {
                    if ( is_array( $item ) ) {
                        foreach ( $item as $ik => $iv ) {
                            if ( ! in_array( $ik, $meta_keys, true ) && '' !== $iv && null !== $iv ) {
                                $has_real = true;
                                break 2;
                            }
                        }
                    } elseif ( '' !== $item && null !== $item ) {
                        $has_real = true;
                        break;
                    }
                }
                $is_empty = ! $has_real;
            }
            if ( $is_empty ) {
                $data[ $key ] = $value;
            }
        }
        return $data;
    }

    /**
     * Apply theme defaults to empty fields at save time (persisted + front end).
     * Hooked automatically via nx_save_post_{$this->id} (see Extension::init()).
     *
     * @param array $post  Post row about to be persisted; settings live in $post['data'].
     * @param array $data  Full submitted settings.
     * @param int   $nx_id Notification id (0 on create).
     * @return array
     */
    public function save_post( $post, $data, $nx_id ) {
        if ( isset( $post['data'] ) && is_array( $post['data'] ) ) {
            $theme_full   = ! empty( $data['themes'] ) ? $data['themes'] : ( ! empty( $post['theme'] ) ? $post['theme'] : '' );
            $post['data'] = $this->fill_theme_defaults( $post['data'], $theme_full );
            $post['data'] = $this->strip_empty_repeater_rows( $post['data'] );
        }
        return $post;
    }

    /**
     * Drop repeater rows that hold only framework metadata (index/chosen/selected)
     * and no real content. The QuickBuilder repeater commits a freshly "Add"ed row
     * with just an "index" until its inputs are edited, so an untouched extra coupon
     * would otherwise persist as an empty ticket that renders as a broken blank
     * ticket on the front end. Only the known coupon repeater is cleaned, so no other
     * data is affected.
     *
     * @param array $data Flat settings array.
     * @return array
     */
    private function strip_empty_repeater_rows( $data ) {
        $meta_keys       = array( 'index', 'chosen', 'selected' );
        $repeater_fields = array( 'popup_coupon_repeater' );
        foreach ( $repeater_fields as $field ) {
            if ( empty( $data[ $field ] ) || ! is_array( $data[ $field ] ) ) {
                continue;
            }
            $data[ $field ] = array_values( array_filter( $data[ $field ], function ( $row ) use ( $meta_keys ) {
                if ( ! is_array( $row ) ) {
                    return '' !== $row && null !== $row;
                }
                foreach ( $row as $k => $v ) {
                    if ( ! in_array( $k, $meta_keys, true ) && '' !== $v && null !== $v ) {
                        return true;
                    }
                }
                return false;
            } ) );
        }
        return $data;
    }

    /**
     * Apply theme defaults to empty fields for the live builder Preview, so the
     * preview matches the design even before anything is saved.
     * Hooked automatically via nx_preview_settings_{$this->id} (see Extension::init()).
     *
     * @param array $settings Flat preview settings.
     * @return array
     */
    public function preview_settings( $settings ) {
        $theme_full = ! empty( $settings['themes'] ) ? $settings['themes'] : ( ! empty( $settings['theme'] ) ? $settings['theme'] : '' );
        return $this->fill_theme_defaults( $settings, $theme_full );
    }

    /**
     * Generate entry key
     *
     * @param string $key
     * @return string
    */
    public function key($key = '') {
        return $this->id . '_' . $key;
    }


     /**
     * Handle popup form submission
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function handle_popup_submission($request) {
        $params = $request->get_params();

        $id = $params['nx_id'];
        $notificationx = PostType::get_instance()->get_post( $id );
        if( !$notificationx ) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('Notification not found', 'notificationx'),
            ], 404);
        }

        // The endpoint is public, so only accept entries for popup / exit-intent
        // notifications. Otherwise anyone could inject entries into other sources
        // (e.g. wp_reviews) that are rendered on the frontend. Form-source entries
        // are only shown in the admin Feedback Entries screen.
        // Disabled campaigns are accepted on purpose: the Elementor "NX Form"
        // widget can be bound to a popup that is kept disabled and still submits here.
        $source = isset( $notificationx['source'] ) ? $notificationx['source'] : '';
        if ( ! in_array( $source, \NotificationX\Core\Rest\Popup::form_sources(), true ) ) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => __('Notification not found', 'notificationx'),
            ], 404);
        }

        // The route is public: limit how often one visitor can submit to one
        // popup. Nothing is saved and no email is sent while the limit applies.
        $retry_after = $this->submit_rate_limited( (int) $id );
        if ( $retry_after > 0 ) {
            $response = new \WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Too many submissions. Please try again later.', 'notificationx' ),
                ),
                429
            );
            $response->header( 'Retry-After', (string) $retry_after );
            return $response;
        }

        // Prepare entry data
        $data = [
            'title'     => ! empty( $params['title'] ) ? $this->submit_cut( $params['title'], 'title' ) : __( 'Popup Submission', 'notificationx' ),
            'timestamp' => time(),
        ];

        // Add email if provided. An email longer than the limit can't be real:
        // it is dropped, and the rest of the submission is kept.
        if ( ! empty( $params['email'] ) && mb_strlen( (string) $params['email'], 'UTF-8' ) <= $this->submit_max_length( 'email' ) ) {
            $data['email'] = $params['email'];
        }

        // Add message if provided
        if (!empty($params['message'])) {
            $data['message'] = $this->submit_cut( $params['message'], 'message' );
        }

        if (!empty($params['name'])) {
            $data['name'] = $this->submit_cut( $params['name'], 'name' );
        }

        // Add theme information
        if (!empty($params['theme'])) {
            $data['theme'] = $this->submit_cut( $params['theme'], 'theme' );
        }

        // Add IP address
        $data['ip'] = $this->get_user_ip();

        // Use the post's own source so exit-intent submissions aren't mis-tagged as
        // popup_notification (the same /popup-submit endpoint serves both types).
        $entry_key = $source . '_' . $params['nx_id'];
        $entry = [
            'nx_id'     => $params['nx_id'],
            'source'    => $source,
            'entry_key' => $entry_key,
            'data'      => $data,
        ];

        // Save the entry. Form submissions are leads, not display data, so they
        // are kept out of the Cache Limit clean-up.
        $this->save_submission( $entry, $notificationx );

        return new \WP_REST_Response([
            'success' => true,
            'message' => __('Submission saved successfully', 'notificationx'),
        ], 200);
    }

    /**
     * Save one popup / exit-intent form submission.
     *
     * Same as Extension::update_notification() (the `nx_can_entry_{$this->id}`
     * filter still decides), but without the Cache Limit clean-up
     * (Limiter): the Cache Limit trims display data such as sales and reviews,
     * and must never remove leads. Owners delete or export leads on the
     * Feedback Entries screen.
     *
     * @param array $entry Entry to insert.
     * @param array $post  The notification the entry belongs to.
     * @return int|false Insert result, or false when a filter refused the entry.
     */
    protected function save_submission( $entry, $post ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $can_entry = apply_filters( "nx_can_entry_{$this->id}", true, $entry, $post );
        if ( ! $can_entry ) {
            return false;
        }
        return Entries::get_instance()->insert_entry( $entry );
    }

    /**
     * Count one form submission from this visitor to this popup.
     *
     * A fixed window per visitor address and popup that starts with the first
     * submission. The counter is increased atomically (one SQL statement, or
     * wp_cache_incr() with a persistent object cache), so submissions that
     * arrive at the same moment can't get past the limit. Every submission
     * counts, refused ones too; that doesn't make the window longer.
     *
     * @param int $nx_id Notification ID.
     * @return int 0 when the submission may go ahead, otherwise the seconds until it may be sent again.
     */
    protected function submit_rate_limited( $nx_id ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $limit = (int) apply_filters( 'nx_popup_submit_rate_limit', self::SUBMIT_RATE_LIMIT, $nx_id );
        if ( $limit <= 0 ) {
            return 0;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $window = max( 1, (int) apply_filters( 'nx_popup_submit_rate_window', self::SUBMIT_RATE_WINDOW, $nx_id ) );
        $key    = self::submit_rate_key( self::submit_address_group( self::submit_client_ip() ), $nx_id );

        if ( wp_using_ext_object_cache() ) {
            $hit = self::submit_count_in_cache( $key, $window );
        } else {
            $hit = self::submit_count_in_db( $key, $window );
            if ( false === $hit ) {
                // The counter row stayed locked by submissions arriving at the
                // same moment: refuse this one for a few seconds.
                return min( $window, 10 );
            }
            if ( null === $hit ) {
                // The database can't run the statement (e.g. not MySQL or
                // MariaDB): count with a plain transient, which isn't atomic.
                $hit = self::submit_count_in_transient( $key, $window );
            }
        }
        if ( $hit['count'] <= $limit ) {
            return 0;
        }
        return max( 1, $hit['start'] + $window - time() );
    }

    /**
     * Add one to the counter in a persistent object cache.
     *
     * In a window, only the first submission's wp_cache_add() succeeds, and
     * wp_cache_incr() is atomic in persistent caches.
     *
     * @param string $key    Counter name (see submit_rate_key()).
     * @param int    $window Window length in seconds.
     * @return array `count` (this submission's number in the window) and `start` (window start).
     */
    public static function submit_count_in_cache( $key, $window ) {
        $group = 'nx_popup_submit';
        $now   = time();
        if ( wp_cache_add( $key, 1, $group, $window ) ) {
            // A new window: its start is stored with the counter.
            wp_cache_set( $key . '_start', $now, $group, $window );
            return array(
                'count' => 1,
                'start' => $now,
            );
        }
        $count = wp_cache_incr( $key, 1, $group );
        if ( false === $count || (int) $count <= 1 ) {
            // The counter expired between the two calls. Some caches (Redis)
            // then create it again without an expiry: set it with one.
            wp_cache_set( $key, 1, $group, $window );
            wp_cache_set( $key . '_start', $now, $group, $window );
            return array(
                'count' => 1,
                'start' => $now,
            );
        }
        $start = (int) wp_cache_get( $key . '_start', $group );
        return array(
            'count' => (int) $count,
            'start' => $start > 0 ? $start : $now,
        );
    }

    /**
     * Add one to the counter in the options table, in a single statement.
     *
     * The row holds "count|start". The statement either starts a new window
     * or adds one to the count, using the database clock, and hands this
     * submission's own count back through LAST_INSERT_ID(expr), which wpdb
     * reads into $wpdb->insert_id on the same connection. The rows are named
     * like transients, so WordPress' daily clean-up of expired transients
     * removes them.
     *
     * @param string $key    Counter name (see submit_rate_key()).
     * @param int    $window Window length in seconds.
     * @return array|false|null `count` and `start`; false when the row stayed
     *                          locked; null when the database can't run the statement.
     */
    public static function submit_count_in_db( $key, $window ) {
        global $wpdb;
        // The SQLite Database Integration plugin (WordPress Playground, some
        // local setups) can't run this MySQL statement: use the fallback
        // counter instead of failing (and logging an error) on every submit.
        if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
            return null;
        }
        $name    = '_transient_' . $key;
        $expired = "SUBSTRING_INDEX( option_value, '|', -1 ) + %d <= UNIX_TIMESTAMP() OR SUBSTRING_INDEX( option_value, '|', -1 ) > UNIX_TIMESTAMP()";
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- An atomic counter has to be one statement. $expired is a fixed SQL fragment holding one %d, used twice (so two replacements), and $sql is the prepared statement.
        $sql = $wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, CONCAT( '1|', UNIX_TIMESTAMP() ), 'no')
            ON DUPLICATE KEY UPDATE option_value = CONCAT(
                LAST_INSERT_ID( IF( {$expired}, 1, SUBSTRING_INDEX( option_value, '|', 1 ) + 1 ) ),
                '|',
                IF( {$expired}, UNIX_TIMESTAMP(), SUBSTRING_INDEX( option_value, '|', -1 ) )
            )",
            $name,
            $window,
            $window
        );
        // A burst can make submissions wait on the same row; try once more.
        // A failure here is handled below, so wpdb must not print it: with
        // WP_DEBUG_DISPLAY on it would be echoed before the JSON reply.
        $suppressed = $wpdb->suppress_errors( true );
        for ( $try = 0; $try < 2; $try++ ) {
            $affected = $wpdb->query( $sql );
            if ( false !== $affected ) {
                break;
            }
            if ( ! self::is_lock_error( $wpdb->last_error ) ) {
                $wpdb->suppress_errors( $suppressed );
                return null;
            }
        }
        $wpdb->suppress_errors( $suppressed );
        if ( false === $affected ) {
            return false;
        }
        // 1 row affected: a new row; 2: an existing row was updated.
        $count = 1 === (int) $affected ? 1 : (int) $wpdb->insert_id;
        $value = explode( '|', (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
        if ( $count < 1 ) {
            // A database layer that doesn't report the value: use the stored count.
            $count = max( 1, (int) $value[0] );
        }
        $start = isset( $value[1] ) && (int) $value[1] > 0 ? (int) $value[1] : time();
        if ( 1 === $count ) {
            // A new window: let WordPress' expired-transient clean-up find the row.
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = %s",
                    '_transient_timeout_' . $key,
                    (string) ( $start + $window ),
                    (string) ( $start + $window )
                )
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared
        return array(
            'count' => $count,
            'start' => $start,
        );
    }

    /**
     * Whether a database error is a deadlock or a lock wait timeout.
     *
     * @param string $error $wpdb->last_error.
     * @return bool
     */
    public static function is_lock_error( $error ) {
        $error = (string) $error;
        return false !== stripos( $error, 'deadlock' ) || false !== stripos( $error, 'lock wait timeout' );
    }

    /**
     * Fallback counter in a transient (read, then write; not atomic).
     *
     * @param string $key    Counter name (see submit_rate_key()).
     * @param int    $window Window length in seconds.
     * @return array `count` and `start`.
     */
    public static function submit_count_in_transient( $key, $window ) {
        $now   = time();
        $state = get_transient( $key . '_fallback' );
        if ( ! is_array( $state ) || empty( $state['start'] ) || $now - (int) $state['start'] >= $window || $now < (int) $state['start'] ) {
            $state = array(
                'count' => 0,
                'start' => $now,
            );
        }
        $state['count'] = (int) $state['count'] + 1;
        set_transient( $key . '_fallback', $state, max( 1, (int) $state['start'] + $window - $now ) );
        return array(
            'count' => $state['count'],
            'start' => (int) $state['start'],
        );
    }

    /**
     * The visitor address used to rate-limit form submissions.
     *
     * `REMOTE_ADDR` is the only value a visitor can't set. Sites behind a proxy
     * or CDN that doesn't pass the real address on can supply it with the
     * `nx_popup_submit_client_ip` filter.
     *
     * @return string
     */
    public static function submit_client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        return (string) apply_filters( 'nx_popup_submit_client_ip', $ip );
    }

    /**
     * The group an address is counted in: an IPv4 address on its own (also
     * when written as an IPv4-mapped IPv6 address), an IPv6 address by its
     * /64 network, since one home or device usually holds a whole /64.
     *
     * @param string $ip Visitor address.
     * @return string
     */
    public static function submit_address_group( $ip ) {
        $ip = trim( (string) $ip );
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            return $ip;
        }
        $bin = inet_pton( $ip );
        if ( false === $bin || 16 !== strlen( $bin ) ) {
            return $ip;
        }
        if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
            return inet_ntop( substr( $bin, 12 ) );
        }
        return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
    }

    /**
     * Counter name for one address group and popup (used as a transient or
     * object-cache key). The address is hashed, so it is never stored.
     *
     * @param string $group Address group (see submit_address_group()).
     * @param int    $nx_id Notification ID.
     * @return string
     */
    public static function submit_rate_key( $group, $nx_id ) {
        return 'nx_popup_submit_rl_' . md5( wp_hash( $group . '|' . (int) $nx_id ) );
    }

    /**
     * Longest value kept for a submitted field, in characters.
     *
     * @param string $field message, name, title, email or theme.
     * @return int
     */
    protected function submit_max_length( $field ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $lengths = apply_filters( 'nx_popup_submit_max_lengths', self::SUBMIT_MAX_LENGTHS );
        $length  = is_array( $lengths ) && isset( $lengths[ $field ] ) ? (int) $lengths[ $field ] : 0;
        return $length > 0 ? $length : self::SUBMIT_MAX_LENGTHS[ $field ];
    }

    /**
     * Cut a submitted value to its field's length, counting characters (a
     * multibyte character is never split).
     *
     * @param mixed  $value Submitted value.
     * @param string $field Field name.
     * @return string
     */
    protected function submit_cut( $value, $field ) {
        return mb_substr( (string) $value, 0, $this->submit_max_length( $field ), 'UTF-8' );
    }


    /**
     * Get user IP address
     *
     * @return string
     */
    private function get_user_ip() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
        } else {
            return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        }
    }


     /**
     * This method is an implementable method for All Extension coming forward.
     *
     * @param array $args Settings arguments.
     * @return mixed
     */
    public function customize_fields($fields) {
        $fields["timing"]['fields']['delay_between'] = Rules::is('source', $this->id, true, $fields["timing"]['fields']['delay_between']);
        $fields["timing"]['fields']['display_for'] = Rules::is('source', $this->id, true, $fields["timing"]['fields']['display_for']);
        
        if (isset($fields['behaviour'])) {
            $fields['behaviour'] = Rules::is('source', $this->id, true, $fields['behaviour']);
        }
        if (isset($fields['sound_section'])) {
            $fields['sound_section'] = Rules::is('source', $this->id, true, $fields['sound_section']);
        }
        if (isset($fields['queue_management'])) {
			$fields['queue_management'] = Rules::is('source', $this->id, true, $fields['queue_management']);
		}

        $_fields             = &$fields["appearance"]['fields'];
        $conversion_position = &$_fields['position']['options'];

        $conversion_position['center'] = [
            'label' => __('Center', 'notificationx'),
            'value' => 'center',
            'rules' => Rules::is('source', $this->id),
        ];
        // Exit Intent Popup conversion (Announcement type).
        $fields['exit_intent_settings'] = [
            'label'    => __('Exit Intent Popup', 'notificationx'),
            'name'     => 'exit_intent_settings',
            'type'     => 'section',
            'priority' => 14,
            'rules'    => Rules::_is('source', $this->id),
            'fields'   => [
                'convert_to_exit_intent' => [
                    'label'       => __('Convert to Exit Intent Popup', 'notificationx'),
                    'name'        => 'convert_to_exit_intent',
                    'type'        => 'checkbox',
                    'default'     => false,
                    'priority'    => 5,
                    'description' => __('Show this Announcement as a centered popup when the visitor is about to leave the page.', 'notificationx'),
                ],
                'exit_intent_cookie_duration' => [
                    'label'       => __('Cookie Duration', 'notificationx'),
                    'name'        => 'exit_intent_cookie_duration',
                    'type'        => 'number',
                    'default'     => 7,
                    'min'         => 1,
                    'max'         => 365,
                    'priority'    => 10,
                    'description' => __('Days', 'notificationx'),
                    'help'        => __('Suppress the popup for this many days after it has been shown to a visitor.', 'notificationx'),
                    'rules'       => Rules::_is('convert_to_exit_intent', true),
                ],
            ],
        ];

        $hide_when_exit_intent = Rules::logicalRule([
            Rules::_is('source', $this->id, true),
            Rules::_is('convert_to_exit_intent', true, true),
        ], 'or');

        if (isset($fields['timing']['fields']['display_for'])) {
            $fields['timing']['fields']['display_for'] = Rules::add(
                $hide_when_exit_intent,
                $fields['timing']['fields']['display_for']
            );
        }
        if (isset($fields['timing']['fields']['delay_between'])) {
            $fields['timing']['fields']['delay_between'] = Rules::add(
                $hide_when_exit_intent,
                $fields['timing']['fields']['delay_between']
            );
        }
        if (isset($_fields['position'])) {
            $_fields['position'] = Rules::add(
                $hide_when_exit_intent,
                $_fields['position']
            );
        }

        // When to open: automatically (the delay, or exit intent), on click, or both.
        $fields['popup_open_trigger'] = [
            'label'    => __('When to Open', 'notificationx'),
            'name'     => 'popup_open_trigger',
            'type'     => 'section',
            'priority' => 13,
            'rules'    => Rules::is('source', $this->id),
            'fields'   => [
                'popup_open_on' => [
                    'label'    => __('Open', 'notificationx'),
                    'name'     => 'popup_open_on',
                    'type'     => 'select',
                    'default'  => 'auto',
                    'priority' => 5,
                    'options'  => GlobalFields::get_instance()->normalize_fields([
                        'auto'  => __('Automatically (after the delay, or on exit intent)', 'notificationx'),
                        'click' => __('Only when a visitor clicks', 'notificationx'),
                        'both'  => __('Automatically and when a visitor clicks', 'notificationx'),
                    ]),
                ],
                'popup_click_selector' => [
                    'label'       => __('Click Target', 'notificationx'),
                    'name'        => 'popup_click_selector',
                    'type'        => 'text',
                    'default'     => '',
                    'priority'    => 10,
                    'placeholder' => __('.open-offer, #promo-button', 'notificationx'),
                    'help'        => __('A CSS class or ID of the buttons or links that open it (separate several with commas). A link to #nx-popup-ID (this notification’s ID) always opens it too. A click opens it even if the visitor closed it before; Show On and the audience still apply.', 'notificationx'),
                    'rules'       => Rules::includes('popup_open_on', [ 'click', 'both' ]),
                ],
            ],
        ];

        // Popup specific settings
        $fields['popup_settings'] = [
            'label'    => __('Popup Settings', 'notificationx'),
            'name'     => 'popup_settings',
            'type'     => 'section',
            'priority' => 15,
            'rules'    => Rules::is('source', $this->id),
            'fields'   => [
                'show_close_button' => [
                    'label'   => __('Show Close Button', 'notificationx'),
                    'name'    => 'show_close_button',
                    'type'    => 'toggle',
                    'default' => true,
                ],
                'close_on_button_click' => [
                    'label'   => __('Close on Button Click', 'notificationx'),
                    'name'    => 'close_on_button_click',
                    'type'    => 'toggle',
                    'default' => true,
                ],
                'close_button_position' => [
                    'label'   => __('Close Button Position', 'notificationx'),
                    'name'    => 'close_button_position',
                    'type'    => 'select',
                    'default' => 'top-right',
                    'options' => GlobalFields::get_instance()->normalize_fields([
                        'top-right'    => __('Top Right', 'notificationx'),
                        'top-left'     => __('Top Left', 'notificationx'),
                        'bottom-right' => __('Bottom Right', 'notificationx'),
                        'bottom-left'  => __('Bottom Left', 'notificationx'),
                    ]),
                    'rules' => Rules::is('show_close_button', true),
                ],
            ] + Helper::submit_reappearance_fields(
                // The themes with a form (handleFormSubmit in Popup.tsx).
                Rules::includes('themes', [
                    'popup_notification_theme-four',
                    'popup_notification_theme-five',
                    'popup_notification_theme-six',
                    'popup_notification_theme-seven',
                ])
            ),
        ];

        return $fields;
    }

    public function doc(){
        /* translators: %1$s: step-by-step guides link URL, %2$s: tutorial link URL, %3$s: URL */
        return sprintf(__('<p>Create compelling Announcements that capture visitor interest and help you generate more leads on your WordPress site. Need help? Check out our <a href="%1$s" target="_blank">step-by-step guides</a> to build impactful Announcements.</p>
        <p>🎦 Watch the quick video <a target="_blank" href="%2$s">tutorial</a> for an easy walk-through.</p>
        <p><strong>Recommended Blogs:</strong></p>
        <p>🔥 <a target="_blank" href="%3$s">How to Create High-Performing Announcements with NotificationX?</a></p>
        <p><strong>Pro Tips:</strong></p>
        <p>✨ Use attention-grabbing headlines and clear action prompts to encourage more sign-ups.</p>', 'notificationx'),
        'https://notificationx.com/docs/how-to-show-announcement-using-notificationx/',
        'https://www.youtube.com/playlist?list=PLWHp1xKHCfxAj4AAs3kmzmDZKvjv6eycK',
        'https://notificationx.com/blog/announcement-notifications-on-wordpress'
    );
    }

}

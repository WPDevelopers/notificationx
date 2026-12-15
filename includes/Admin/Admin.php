<?php
/**
 * Admin Class File.
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\Admin;

use NotificationX\Admin\Rating\RatingEmail;
use NotificationX\NotificationX;
use NotificationX\Admin\Reports\ReportEmail;
use NotificationX\Admin\Scanner\Scanner;
use NotificationX\Core\Analytics;
use NotificationX\Core\Dashboard;
use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\Core\SetupWizard;
use NotificationX\Core\UsageTracker;
use NotificationX\Core\Maintenance;
use NotificationX\Core\Upgrader;
use NotificationX\GetInstance;
use NotificationX\Extensions\ExtensionFactory;

use PriyoMukul\WPNotice\Notices;
use PriyoMukul\WPNotice\Utils\CacheBank;
use PriyoMukul\WPNotice\Utils\NoticeRemover;

/**
 * Admin Class, this class is responsible for all Admin Actions
 * @method static Admin get_instance($args = null)
 */
class Admin {
    /**
     * Instance of Admin
     *
     * @var Admin
     */
    use GetInstance;
    /**
     * Assets Path and URL
     */
    const ASSET_URL  = NOTIFICATIONX_ASSETS . 'admin/';
    const ASSET_PATH = NOTIFICATIONX_ASSETS_PATH . 'admin/';
    const VIEWS_PATH = NOTIFICATIONX_INCLUDES . 'Admin/views/';

    /**
     * Oldest NotificationX Pro that ships its own copy of the Pro features that
     * free 3.3.4 removed (Flashing Tab, Cart Peek, Inline, Discount Alert).
     * Older Pro keeps working without a fatal error, but no longer shows those
     * notifications. See docs/api/frontend-js-hooks.md.
     *
     * Pro 3.2.3 brought Flashing Tab, Cart Peek and Inline; Pro 3.2.4 brings the
     * Discount Alert rendering, runs Inline without the free copy, and loads its
     * rendering script on Cross Domain Notice sites.
     *
     * Pro 3.2.5 renders the Exit Intent themes two, five, six and seven, which
     * free 3.3.5 removed (NotificationX::PRO_RENDERED_THEMES).
     *
     * @since 3.3.3
     */
    const MIN_PRO_VERSION = '3.2.5';

    private $insights = null;

    /**
	 * @var CacheBank
	 */
	private static $cache_bank;

    /**
     * Initially Invoked
     * when its initialized.
     */
    public function __construct(){
        /**
         * Admin Dashboard Widget
         * For Analytics
         */
        Analytics::get_instance();
        ReportEmail::get_instance();
        RatingEmail::get_instance();
        ImportExport::get_instance();
        XSS::get_instance();
        InfoTooltipManager::get_instance();
        UsageTracker::get_instance();
        Maintenance::get_instance();
        add_action('init', [$this, 'init'], 5);
        add_filter('nx_rest_miscellaneous', [$this, 'handle_miscellaneous_actions'], 10, 2);
        add_filter('nx_builder_configs', [$this, 'add_popup_status_to_context'], 10, 1);
    }

    /**
     * This method is reponsible for Admin Menu of
     * NotificationX
     *
     * @return void
     */
    public function init(){
        // Usage insights/tracking must initialize regardless of Pro being
        // active: Pro ships no insights of its own, so gating this behind
        // !is_pro() left the put_do_weekly_action cron with no listener and
        // disabled tracking (incl. the UsageTracker payload) on every Pro site.
        $this->plugin_usage_insights();
        if( ! NotificationX::is_pro() ){
            $this->admin_notices();
            $is_embedpress_milestone_showing = get_option('is_embedpress_milestone_showing', false);
            if (!$is_embedpress_milestone_showing) {
                MilestoneNotification::get_instance();
            }
        }
        // The campaign's pointer beside the menu item. Registered with or without Pro: it shows
        // only without Pro, and with Pro it gives back a pointer slot it still holds.
        OfferPointer::register();
        add_action('admin_init', [$this, 'admin_init']);
        add_action('admin_menu', [$this, 'menu'], 10);
        // all_admin_notices, not admin_notices: hide_others_plugin_admin_notice()
        // clears admin_notices on NotificationX screens, and this notice must
        // show there too.
        add_action('all_admin_notices', [$this, 'pro_version_notice']);
        Dashboard::get_instance();
        SetupWizard::get_instance();
        PostType::get_instance();
        Settings::get_instance()->init();
        Entries::get_instance();
        Scanner::get_instance();
    }

    /**
     * This method is responsible for Admin Menu of
     * NotificationX
     *
     * @return void
     */
    public function admin_init(){
        DashboardWidget::get_instance();
        add_action('in_admin_header', [ $this, 'hide_others_plugin_admin_notice' ], 99);
    }

    /**
     * This method is reponsible for Admin Menu of
     * NotificationX
     *
     * @return void
     */
    public function menu(){
        add_menu_page(
            'NotificationX',
            'NotificationX',
            'read_notificationx', // User Permision.
            'nx-admin',
            array( $this, 'views' ),
            self::ASSET_URL . 'images/logo-icon.svg',
            80
        );
		add_submenu_page( 'nx-admin', __('All NotificationX', 'notificationx'), __('All NotificationX', 'notificationx'), 'read_notificationx', 'nx-admin', null, 1 );
    }

    /**
     * Admin Views
     *
     * @return void
     */
    public function views() {
        // react script included in PostType::admin_enqueue_scripts();
        include_once Admin::VIEWS_PATH . 'main.views.php';
    }
    /**
     * Get File Modification Time or URL
     *
     * @param string $file  File relative path for Admin
     * @param boolean $url  true for URL return
     * @return void|string|integer
     */
    public function file( $file, $url = false ){
        if( $url ) {
            return self::ASSET_URL . $file;
        }
        return filemtime( self::ASSET_PATH . $file );
    }

    /**
     * This method is responsible for re generating notification for single type.
     * @param string $current_url
     * @since 1.4.0
     */
    public function regenerate_notifications($params) {
        $post_id = intval($params['nx_id']);
        // @todo should not query the settings here. source and other two should be passed in param.
        $post = PostType::get_instance()->get_post($post_id);
        $source = isset($post['source']) ? $post['source'] : false;
        $extension = ExtensionFactory::get_instance()->get($source);
        if (!empty($extension) && method_exists($extension, 'get_notification_ready') && $extension->is_active()) {
            Entries::get_instance()->delete_entries($post_id);
            $result = $extension->get_notification_ready($post, $post_id);
            return true;
        }
        return false;
    }

    /**
     * This method is responsible for re generating notification for single type.
     * @param string $current_url
     * @since 1.4.0
     */
    public function reset_notifications($params) {
        $nx_id = null;
        if (!empty($entry_key)) {
            $nx_id = $params['entry_key'];
        }
        if (!empty($params['nx_id'])) {
            $nx_id = $params['nx_id'];
        }
        if (!empty($nx_id)) {
            return Analytics::get_instance()->delete_analytics($nx_id);
        }
    }



    public function admin_notices(){
        self::$cache_bank = CacheBank::get_instance();
		try {
			$this->notices();
		} catch ( \Exception $e ) {
			unset( $e );
		}
        // Remove OLD notice from 1.0.0 (if other WPDeveloper plugin has notice)
		NoticeRemover::get_instance( '1.0.0' );
    }


    /**
     * Whether the active NotificationX Pro handles a feature that issue #242
     * moved to Pro. The one gate for those features: free keeps the hook
     * point, a locked control and the default behaviour, and asks Pro here.
     *
     * Pro answers `nx_pro_supports` with true for each feature key it
     * handles. Without Pro this is false whatever answers; with a Pro that
     * does not answer (an older Pro) it is false too. The keys are listed in
     * docs/architecture/pro-free-relationship.md ("Pro feature keys").
     *
     * @param string $feature Feature key, for example `bar_schedule`.
     * @return bool
     */
    public static function pro_supports( $feature ) {
        if ( ! NotificationX::is_pro() ) {
            return false;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- nx_ is this plugin's hook prefix.
        return true === apply_filters( 'nx_pro_supports', false, (string) $feature );
    }

    /**
     * Whether the active NotificationX Pro predates the Pro feature gate: Pro
     * is active but nothing answers `nx_pro_supports` (see pro_supports()).
     * Such a Pro does not apply the features #242 moved to Pro, so free hides
     * their fields and they stop working until Pro is updated. No version
     * number is involved: an older Pro never hooks the filter. A Pro with the
     * gate must hook it from a class that always loads (its engine, a Feature
     * or a Core/Admin class), not only from a Type or Extension, which load
     * only while their module is on; see
     * docs/architecture/pro-free-relationship.md.
     *
     * Call it after plugins are loaded, for example from an admin notice.
     *
     * @return bool False without Pro and with a Pro that answers the gate.
     */
    public static function pro_misses_gate() {
        return NotificationX::is_pro() && ! has_filter( 'nx_pro_supports' );
    }

    /**
     * Whether the active NotificationX Pro is older than MIN_PRO_VERSION.
     *
     * @since 3.3.3
     * @param string|null $pro_version Pro version; defaults to NOTIFICATIONX_PRO_VERSION.
     * @return bool False when Pro is not active or its version is unknown.
     */
    public static function pro_needs_update( $pro_version = null ) {
        if ( null === $pro_version ) {
            if ( ! NotificationX::is_pro() || ! defined( 'NOTIFICATIONX_PRO_VERSION' ) ) {
                return false;
            }
            $pro_version = NOTIFICATIONX_PRO_VERSION;
        }
        if ( ! is_string( $pro_version ) || '' === $pro_version ) {
            return false;
        }
        return version_compare( $pro_version, self::MIN_PRO_VERSION, '<' );
    }

    /**
     * Non-dismissible notice asking to update an outdated NotificationX Pro:
     * older than MIN_PRO_VERSION, or one that predates the Pro feature gate
     * (pro_misses_gate()).
     *
     * @since 3.3.3
     * @return void
     */
    public function pro_version_notice() {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return;
        }
        if ( self::pro_needs_update() ) {
            $message = sprintf(
                /* translators: %s: required NotificationX Pro version. */
                __( 'NotificationX Pro needs a compatibility update. Please update to the v%s or later version.', 'notificationx' ),
                self::MIN_PRO_VERSION
            );
        } elseif ( self::pro_misses_gate() ) {
            // A Pro at or above MIN_PRO_VERSION that predates the feature gate:
            // the same notice without the version, which it already meets.
            $message = __( 'NotificationX Pro needs a compatibility update.', 'notificationx' );
        } else {
            return;
        }
        printf(
            '<div class="notice notice-warning nx-pro-version-notice"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html( $message ),
            esc_url( self_admin_url( 'plugins.php' ) ),
            esc_html__( 'Update', 'notificationx' )
        );
    }

    public function hide_others_plugin_admin_notice()
    {
        $current_screen = get_current_screen();
        $hide_on = ['toplevel_page_nx-admin', 'notificationx_page_nx-dashboard', 'notificationx_page_nx-edit','notificationx_page_nx-settings','notificationx_page_nx-analytics','notificationx_page_nx-builder', 'notificationx_page_nx-feedback-entries'];
        if ( $current_screen && isset( $current_screen->base ) &&  in_array($current_screen->base, $hide_on) ) {
            remove_all_actions('user_admin_notices');
            remove_all_actions('admin_notices');
        }
    }

    public function notices() {
        $notices = new Notices([
			'id'             => 'notificationx',
			'store'          => 'options',
			'storage_key'    => 'notices',
			'version'        => '1.0.0',
			'lifetime'       => 3,
			'stylesheet_url' => '',
			'styles'         => self::ASSET_URL . 'css/wpdeveloper-review-notice.css',
			'priority'       => 5,
            // 'dev_mode'       => true
        ]);

        $_review_notice = [
            'thumbnail' => self::ASSET_URL . 'images/nx-icon.svg',
            'html' => '<p>'. __( 'We hope you\'re enjoying NotificationX! Could you please do us a BIG favor and give it a 5-star rating on WordPress to help us spread the word and boost our motivation?', 'notificationx' ) .'</p>',
            'links' => [
                'later' => array(
                    'link' => 'https://wpdeveloper.com/review-notificationx',
                    'target' => '_blank',
                    'label' => __( 'Ok, you deserve it!', 'notificationx' ),
                    'icon_class' => 'dashicons dashicons-external',
                ),
                'allready' => array(
                    'label' => __( 'I already did', 'notificationx' ),
                    'icon_class' => 'dashicons dashicons-smiley',
                    'attributes' => [
                        'data-dismiss' => true
                    ],
                ),
                'maybe_later' => array(
                    'label' => __( 'Maybe Later', 'notificationx' ),
                    'icon_class' => 'dashicons dashicons-calendar-alt',
                    'attributes' => [
                        'data-later' => true
                    ],
                ),
                'support' => array(
                    'link' => 'https://wpdeveloper.com/support',
                    'label' => __( 'I need help', 'notificationx' ),
                    'icon_class' => 'dashicons dashicons-sos',
                ),
                'never_show_again' => array(
                    'label' => __( 'Never show again', 'notificationx' ),
                    'icon_class' => 'dashicons dashicons-dismiss',
                    'attributes' => [
                        'data-dismiss' => true
                    ],
                )
            ]
        ];

        $notices->add(
            'review',
            $_review_notice,
            [
                'start'       => $notices->strtotime( '+7 day' ),
                'recurrence'  => 30,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
            ]
        );

        $notices->add(
            'opt_in',
            [ $this->insights, 'notice' ],
            [
                'classes'     => 'updated put-dismiss-notice',
                'start'       => $notices->strtotime( '+30 days' ),
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'do_action'   => 'wpdeveloper_notice_clicked_for_notificationx',
                'display_if'  => ! is_array( $notices->is_installed( 'notificationx-pro/notificationx-pro.php' ) )
            ]
        );

        $notice_text = sprintf('<div style="display: flex; align-items: center;">%s <a class="button button-primary" style="margin-left: 10px; background: #5614d5; border-color: #5614d5;" target="_blank" href="%s">%s</a></div>', __( '<p><strong>Black Friday Exclusive:</strong> SAVE up to 40% & access to <strong>NotificationX Pro</strong> features.</p>', 'notificationx' ), esc_url( 'https://notificationx.com/#pricing' ), __('Grab The Offer', 'notificationx') );

        $_black_friday = [
            'thumbnail' => self::ASSET_URL . 'images/nx-icon.svg',
            'html' => $notice_text,
        ];

        $notices->add(
            'black_friday',
            $_black_friday,
            [
                'start'       => $notices->time(),
                'recurrence'  => false,
                'dismissible' => true,
                'expire'      => strtotime( 'Wed, 30 Nov 2022 23:59:59 GMT' ),
                'display_if'  => ! is_array( $notices->is_installed( 'notificationx-pro/notificationx-pro.php' ) )
            ]
        );


        // New Notice
        $b_message            = '<p>6th Anniversary Sale: Unlock premium features with <strong>up to 25% discounts</strong> & skyrocket your conversions 🚀</p><a class="button button-primary" href="https://wpdeveloper.com/upgrade/notificationx-bfcm" target="_blank">Upgrade to PRO</a>';
		$_black_friday_notice = [
			'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
			'html'      => $b_message,
		];

		$notices->add(
			'6th_anniversary',
			$_black_friday_notice,
			[
				'start'       => $notices->time(),
				'recurrence'  => false,
				'dismissible' => true,
				'refresh'     => NOTIFICATIONX_VERSION,
				"expire"      => strtotime( '11:59:59pm 20th September, 2024' ),
				// 'display_if'  => ! is_plugin_active( 'notificationx-pro/notificationx-pro.php' )
			]
		);

        $crown = self::ASSET_URL . 'images/crown.svg';
        // February Deal
        $_february_deal = "<p>Boost trust & conversions with real-time social proof notification alerts – now <strong>Flat 20% OFF! 🎁</strong></p>
                        <div class='nx-notice-action-button'>
                            <a style='display: inline-flex;column-gap:5px;' class='button button-primary' href='https://notificationx.com/feb2026-admin-notice' target='_blank'>
                                Upgrade To PRO
                            </a>
                            <a class='nx-notice-action-dismiss dismiss-btn' data-dismiss='true' href='#'>
                                I’ll Grab It Later
                            </a>
                        </div>
                        ";
        $_february_deal_html = [
            'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
            'html'      => $_february_deal,
        ];
        $notices->add(
            'nx_february_deal',
            $_february_deal_html,
            [
                'start'       => strtotime('11:59:59pm 9th February, 2026'),
                'recurrence'  => false,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'screens'     => [ 'dashboard' ],
                "expire"      => strtotime('11:59:59pm 7th March, 2026'),
                'display_if'  => !is_array( $notices->is_installed( 'notificationx-pro/notificationx-pro.php' ) )
            ]
        );

        // Spring Campaign 2026
        $_spring_deal = "<p><strong>🌸 Spring Savings:</strong> Boost conversions with real-time social proof & AI-powered notification alerts – now <strong>Flat 25% OFF!</strong> ⚡️</p>
                        <div class='nx-notice-action-button'>
                            <a style='display: inline-flex;column-gap:5px;' class='button button-primary' href='https://notificationx.com/spring2026-admin-notice' target='_blank'>
                                Upgrade To Pro Now
                            </a>
                            <a class='nx-notice-action-dismiss dismiss-btn' data-dismiss='true' href='#'>
                                Maybe Later
                            </a>
                        </div>
                        ";
        $_spring_deal_html = [
            'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
            'html'      => $_spring_deal,
        ];
        $notices->add(
            'nx_spring_deal_2026',
            $_spring_deal_html,
            [
                'start'       => strtotime('12:00:00am 8th April, 2026'),
                'recurrence'  => false,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'screens'     => [ 'dashboard' ],
                "expire"      => strtotime('11:59:59pm 10th May, 2026'),
                'display_if'  => !is_array( $notices->is_installed( 'notificationx-pro/notificationx-pro.php' ) )
            ]
        );

        // nx_summer_deal_2026 notice
        $_nx_summer_deal_2026_text = "<p>🏖️ Turn visitors into buyers — faster. Launch real-time social proof & AI-powered alerts that drive conversions <strong>- up to \$150 OFF!</strong></p>
                        <div class='nx-notice-action-button' style='display: inline-flex;column-gap:5px;align-items:center;'>
                            <a class='button button-primary' href='https://notificationx.com/summer2026-admin-notice' target='_blank'>Upgrade To Pro Now</a> <a class='nx-notice-action-dismiss dismiss-btn' data-dismiss='true' href='#'>I Don't Want Any Discount</a>
                        </div>";
        $_nx_summer_deal_2026 = [
            'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
            'html'      => $_nx_summer_deal_2026_text,
        ];
        $notices->add(
            'nx_summer_deal_2026',
            $_nx_summer_deal_2026,
            [
                'start'       => $notices->time(),
                'recurrence'  => false,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'screens'     => [ 'dashboard' ],
                "expire"      => strtotime( '11:59:59pm 25th June, 2026' ),
                'display_if'  => !is_array( $notices->is_installed( 'notificationx-pro/notificationx-pro.php' ) )
            ]
        );

        // nx_halloween_2026 notice
        $_nx_halloween_2026_text = "<p><span class='nx-notice-emoji wp-exclude-emoji' aria-hidden='true'>&#x1F47B;</span> <strong>Halloween Sale:</strong> Boost conversions with real-time social proof & AI-powered notification alerts – now <strong>up to 35% OFF!</strong></p>
                        <div class='nx-notice-action-button'>
                            <a class='button button-primary' href='https://notificationx.com/halloween2026/admin-notice' target='_blank'>Upgrade To Pro Now</a>
                            <a class='nx-notice-action-dismiss dismiss-btn' data-dismiss='true' href='#'>I Don’t Want Any Discount</a>
                        </div>";
        $_nx_halloween_2026 = [
            'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
            'html'      => $_nx_halloween_2026_text,
        ];
        // Notices register on `init`, before wp-admin loads plugin.php.
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $notices->add(
            'nx_halloween_2026',
            $_nx_halloween_2026,
            [
                'start'       => strtotime( '12:00:00am 14th October, 2026' ),
                'recurrence'  => false,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'screens'     => [ 'dashboard' ],
                "expire"      => strtotime( '11:59:59pm 5th November, 2026' ),
                'display_if'  => ! is_plugin_active( 'notificationx-pro/notificationx-pro.php' )
            ]
        );

        // nx_bfcm_2026 notice (Black Friday / Cyber Monday 2026). The dates and the link are
        // OfferPointer's constants: the pointer beside the menu item runs the same campaign.
        $_nx_bfcm_2026_text = "<p><span class='nx-notice-emoji wp-exclude-emoji' aria-hidden='true'>&#x1F6CD;&#xFE0F;</span> <strong>Black Friday Sale:</strong> Turn holiday traffic into customers with 15+ real-time social proof notifications, AI-powered features &amp; more – <strong>now up to 40% OFF!</strong></p>
                        <div class='nx-notice-action-button'>
                            <a class='button button-primary' href='" . esc_url( OfferPointer::URL ) . "' target='_blank'>Upgrade To Pro Now</a>
                            <a class='nx-notice-action-dismiss dismiss-btn' data-dismiss='true' href='#'>I Want To Pay Full Price</a>
                        </div>";
        $_nx_bfcm_2026 = [
            'thumbnail' => self::ASSET_URL . 'images/full-logo.svg',
            'html'      => $_nx_bfcm_2026_text,
        ];
        $notices->add(
            'nx_bfcm_2026',
            $_nx_bfcm_2026,
            [
                'start'       => strtotime( OfferPointer::START ),
                'recurrence'  => false,
                'dismissible' => true,
                'refresh'     => NOTIFICATIONX_VERSION,
                'screens'     => [ 'dashboard' ],
                "expire"      => strtotime( OfferPointer::EXPIRE ),
                'display_if'  => ! is_plugin_active( 'notificationx-pro/notificationx-pro.php' )
            ]
        );

        // $notices->init();
        self::$cache_bank->create_account( $notices );
		self::$cache_bank->calculate_deposits( $notices );
    }

    public function plugin_usage_insights(){
        if ( null !== $this->insights ) {
            return $this->insights;
        }
        $this->insights = PluginInsights::get_instance( NOTIFICATIONX_FILE, [
			'opt_in'       => true,
			// Tracking runs on Pro sites too (see init()), but the deactivation
			// feedback form is for free-only sites, as before 3.2.10.
			'goodbye_form' => ! NotificationX::is_pro(),
			'item_id'      => '6ba8d30bc0beaddb2540'
		] );
		$this->insights->set_notice_options(array(
			'notice' => __( 'Want to help make <strong>NotificationX</strong> even more awesome? You can get a <strong>10% discount coupon</strong> for Premium extensions if you allow us to track the usage.', 'notificationx' ),
			// Keep in step with the Setup Wizard's "What do we collect?" text
			// (nxdev/notificationx/admin/SetupWizard/SetupWizard.tsx) and with
			// PluginInsights::get_data() + UsageTracker: this is what the user consents to.
			'extra_notice' => __( 'Only if you allow it, NotificationX sends this to WPDeveloper (send.wpinsight.com): once right away, once a day after that, and once if you deactivate the plugin. It includes your site URL and name; WordPress, PHP and server versions; language, charset, text direction and whether it is a multisite; your active plugins and theme, and how many plugins are inactive; the NotificationX version; a site ID the service assigns; how many notifications you have of each type and source; your email address, to send you the discount coupon; and, if you deactivate the plugin, the reason you choose. No spam, I promise.', 'notificationx' ),
		));
		$this->insights->init();

        return $this->insights;
    }

    /**
     * Handle miscellaneous REST API actions
     *
     * @param mixed $result
     * @param array $params
     * @return mixed
     */
    public function handle_miscellaneous_actions($result, $params) {
        if (isset($params['action']) && $params['action'] === 'dismiss_initial_popup') {
            return $this->dismiss_initial_popup();
        }
        return $result;
    }

    /**
     * Dismiss the initial popup
     *
     * @return bool
     */
    public function dismiss_initial_popup() {
        // Check user permissions
        if (!current_user_can('manage_options')) {
            return false;
        }

        // Update the option to mark popup as dismissed
        update_option('nx_force_popup_dismissed', '1');
        $result = update_option('nx_initial_popup_dismissed', true);

        return $result;
    }

    /**
     * Check if popup should be shown
     *
     * @return bool
     */
    public function should_show_initial_popup() {
        // Don't show if already dismissed
        if (get_option('nx_initial_popup_dismissed', false)) {
            return false;
        }

        // Don't show for non-admin users
        if (!current_user_can('manage_options')) {
            return false;
        }

        // Delay the popup until 1 day after installation. Quick Setup already
        // handles onboarding, so this stays out of the way on the first day.
        $install_time = get_option('nx_initial_popup_install_time', false);
        if (!$install_time) {
            $install_time = time();
            update_option('nx_initial_popup_install_time', $install_time);
        }

        if ((time() - (int) $install_time) < DAY_IN_SECONDS) {
            return false;
        }

        return true;
    }

    /**
     * Add popup status to admin context
     *
     * @param array $data
     * @return array
     */
    public function add_popup_status_to_context($data) {
        $data['show_initial_popup'] = $this->should_show_initial_popup();
        $data['nx_admin_notice_close'] = get_option('nx_admin_notice_close', false);
        return $data;
    }
}

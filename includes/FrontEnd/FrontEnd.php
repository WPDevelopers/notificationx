<?php

/**
 * FrontEnd Class
 *
 * @package NotificationX\FrontEnd
 */

namespace NotificationX\FrontEnd;

use NotificationX\Admin\Entries;
use NotificationX\Admin\Settings;
use NotificationX\Core\Analytics;
use NotificationX\Core\Database;
use NotificationX\Core\GetData;
use NotificationX\NotificationX;
use NotificationX\Core\Locations;
use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\GetInstance;
use NotificationX\Extensions\PressBar\PressBar;
use NotificationX\Extensions\Popup\PopupNotification;
use NotificationX\Core\Helper;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\Extensions\ExitIntent\ExitIntentNotification;
use NotificationX\Types\GDPR;

/**
 * This class is responsible for all Front-End actions.
 * @method static FrontEnd get_instance($args = null)
 */
class FrontEnd {
    /**
     * Instance of FrontEnd
     *
     * @var FrontEnd
     */
    use GetInstance;
    /**
     * Assets Path and URL
     */
    const ASSET_URL  = NOTIFICATIONX_ASSETS . 'public/';
    const ASSET_PATH = NOTIFICATIONX_ASSETS_PATH . 'public/';
    protected $notificationXArr = [];

    /**
     * Block-editor bars whose block assets are already on this page, keyed by
     * the bar's `gutenberg_id` (see enqueue_gutenberg_bar_assets()).
     *
     * @var array<int, true>
     */
    protected $gutenberg_bar_assets = [];

    /**
     * Type families of the split frontend stylesheets, in load order (the order
     * of their partials in scss/theme.scss), keyed by family => file.
     *
     * frontend-base.css holds everything else and loads under the
     * `notificationx-public` handle; each family loads as
     * `notificationx-public-{family}`. See css_split_families().
     *
     */
    const CSS_FAMILIES = [
        'vc'          => 'public/css/frontend-vc.css',
        'bar'         => 'public/css/frontend-bar.css',
        'popup'       => 'public/css/frontend-popup.css',
        'exit-intent' => 'public/css/frontend-exit-intent.css',
    ];

    /**
     * Notification types whose styles are known to be in frontend-base.css
     * plus the families css_families_for() gives them. A notification of any
     * other type (a Pro or third-party type) loads the full frontend.css.
     *
     */
    const CSS_SPLIT_TYPES = [
        'comments',
        'conversions',
        'custom',
        'donation',
        'download_stats',
        'elearning',
        'email_subscription',
        'exit_intent',
        'form',
        'gdpr',
        'notification_bar',
        'page_analytics',
        'popup',
        'reviews',
        'video',
        'woocommerce_sales',
    ];

    /**
     * Type, source and design of each notification get_notifications_ids()
     * found eligible on this request, keyed by ID (css_split_families()).
     *
     * @var array<int, array{type: string, source: string, themes: string}>
     */
    protected $css_split_settings = [];

    /**
     * Family => stylesheet URL when this page loads the split stylesheets,
     * for the runtime to add a family a notification needs later (a shortcode,
     * or a page cached before a notification was added).
     *
     * @var array<string, string>
     */
    protected $css_split_urls = [];

    /**
     * Initially Invoked
     * when its initialized.
     */
    public function __construct() {
        Analytics::get_instance();
        BarSpace::get_instance();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
        if (!is_admin() || !empty($_GET['frontend'])) {
            add_action('init', [$this, 'init'], 10);
        }
        add_filter('nx_frontend_localize_data', [$this, 'get_localize_data']);
        // Admin too: block and page-builder previews render shortcodes there.
        add_action('init', [$this, 'register_inline_shortcode_fallback'], 999);
        Preview::get_instance();
    }

    /**
     * This method is reponsible for Admin Menu of
     * NotificationX
     *
     * @return void
     */
    public function init() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts'], 10);
        add_action('wp_enqueue_scripts', [$this, 'dequeue_removed_scripts'], 100);
        add_filter('nx_fallback_data', [$this, 'fallback_data'], 10, 3);
        add_filter('nx_filtered_data', [$this, 'filtered_data'], 9999, 3);
        add_filter('nx_filtered_post', [$this, 'filtered_post'], 9999, 2);
        add_action('wp_print_footer_scripts', [$this, 'footer_scripts']);
        // After wp_enqueue_scripts (wp_head priority 1) has collected the page's bars.
        add_action('wp_head', [$this, 'print_bar_reserve'], 3);
        add_filter('body_class', [ $this, 'nx_add_body_class' ] );
        add_filter('style_loader_tag', [$this, 'non_blocking_style_tag'], 10, 2);

    }

    /**
     * Register an empty `[notificationx_inline]` when nothing else did.
     *
     * NotificationX Pro 3.2.4+ registers the shortcode. Free up to 3.3.3
     * shipped its own copy, which printed nothing without Pro. Free 3.3.4
     * removed that copy, so without Pro, or with Pro older than 3.2.4, a page
     * that contains the shortcode would show its raw text to visitors.
     *
     * Runs on `init` priority 999, after Pro booted. Pro's add_shortcode()
     * replaces this handler if it runs later.
     *
     * @since 3.3.4
     * @return void
     */
    public function register_inline_shortcode_fallback() {
        if (!shortcode_exists('notificationx_inline')) {
            add_shortcode('notificationx_inline', '__return_empty_string');
        }
    }

    /**
     * Script handles that older NotificationX Pro enqueues from this plugin's
     * folder, keyed by handle, with the file path relative to `assets/`.
     *
     * Free 3.3.4 removed these files. Pro 3.2.2 and older still enqueue
     * `notificationx-public-flashing-tab` from free's folder, which is a 404.
     * Pro 3.2.3+ uses the same handle with its own file, which is kept.
     *
     * @since 3.3.4
     */
    const REMOVED_SCRIPTS = [
        'notificationx-public-flashing-tab' => 'public/js/flashing-tab.js',
    ];

    /**
     * Dequeue scripts that point at files this plugin no longer ships.
     *
     * Runs after the add-ons enqueue (wp_enqueue_scripts priority 100). A
     * handle is dequeued only when its source is this plugin's copy of the
     * file and that file is missing.
     *
     * @since 3.3.4
     * @return void
     */
    public function dequeue_removed_scripts() {
        $scripts = wp_scripts();
        foreach (self::REMOVED_SCRIPTS as $handle => $file) {
            if (!wp_script_is($handle, 'enqueued') || empty($scripts->registered[$handle]->src)) {
                continue;
            }
            $src = $scripts->registered[$handle]->src;
            if (0 !== strpos($src, NOTIFICATIONX_ASSETS . $file) || file_exists(NOTIFICATIONX_ASSETS_PATH . $file)) {
                continue;
            }
            wp_dequeue_script($handle);
        }
    }

    /**
     * Font and icon stylesheets used by the notification themes, keyed by
     * style handle.
     *
     * They used to be CSS `@import`s at the top of frontend.css, which the
     * browser only discovers once frontend.css has downloaded: a serial,
     * render-blocking chain to two more origins on every page. They are now
     * enqueued next to `notificationx-public` and loaded without blocking the
     * first paint (see non_blocking_style_tag()).
     *
     * Since 3.3.5 both are bundled in assets/public/vendor/ instead of being
     * loaded from Google Fonts and cdnjs (WordPress.org Guideline 8, issue
     * #184), so no visitor request goes to a third party for them.
     *
     * @since 3.3.3
     * @param bool $cross True for a Cross Domain Notice embed on another site.
     * @return array<string, string> Style handle => URL.
     */
    public function get_external_styles($cross = false) {
        $styles = [];
        /**
         * Filters whether NotificationX loads its bundled Open Sans.
         *
         * Return false if the site already loads Open Sans; the themes then
         * fall back to sans-serif.
         *
         * @since 3.3.3
         * @param bool $load Default true.
         */
        if (apply_filters('notificationx_load_open_sans', true)) {
            $styles['notificationx-open-sans'] = NOTIFICATIONX_PUBLIC_URL . 'vendor/open-sans/css/open-sans.css';
        }
        /**
         * Filters whether NotificationX loads its bundled FontAwesome 4.7.
         *
         * The icons are drawn in pseudo-elements of a few themes only. Return
         * false if the site already loads FontAwesome 4.
         *
         * @since 3.3.3
         * @param bool $load Default true.
         */
        if (apply_filters('notificationx_load_fontawesome', true)) {
            $styles['notificationx-fontawesome-4'] = NOTIFICATIONX_PUBLIC_URL . 'vendor/font-awesome/css/font-awesome.min.css';
        }
        /**
         * Filters the font and icon stylesheets.
         *
         * A Cross Domain Notice embed loads them on another origin, where the
         * browser fetches the font files only if this site sends CORS headers
         * for them. An add-on may point those embeds elsewhere.
         *
         * @since 3.3.5
         * @param array<string, string> $styles Style handle => URL.
         * @param bool                  $cross  True for a Cross Domain Notice embed.
         */
        return (array) apply_filters('notificationx_external_styles', $styles, (bool) $cross);
    }

    /**
     * Enqueue the font and icon stylesheets (get_external_styles()).
     *
     * Call this wherever `notificationx-public` (or a stylesheet that bundles
     * the frontend themes) is enqueued.
     *
     * @since 3.3.3
     * @return void
     */
    public function enqueue_external_styles() {
        foreach ($this->get_external_styles() as $handle => $src) {
            wp_enqueue_style($handle, $src, [], NOTIFICATIONX_VERSION);
        }
    }

    /**
     * Load some stylesheets without blocking the first paint.
     *
     * - `notificationx-public` styles only what the runtime renders — bars,
     *   popups and shortcodes all mount from REST data after the page has
     *   loaded (the bar's reserved space is a separate inline style), and the
     *   runtime waits for this sheet before its first render (whenStyled()).
     *   At ~600 KB it was the largest render-blocking stylesheet on every page.
     * - `notificationx-gdpr-modal` styles only the cookie-preferences modal,
     *   which opens on a click.
     * - The font and icon stylesheets from get_external_styles(): the fonts
     *   swap in, and the FontAwesome glyphs are drawn only in pseudo-elements
     *   of notifications the runtime renders after the page has loaded.
     *
     * The stylesheet is requested as `print` and switched to `all` once it has
     * loaded; the <noscript> copy keeps it for visitors without JavaScript.
     * `data-nx-style` marks it for the runtime, which also switches it (see
     * applyDeferredStyles() in external-styles.ts) in case the inline handler
     * was stripped by an optimizer or blocked by a Content Security Policy.
     *
     * @param string $tag    The link tag.
     * @param string $handle Style handle.
     * @return string
     */
    public function non_blocking_style_tag($tag, $handle) {
        $handles = ['notificationx-public', 'notificationx-gdpr-modal', 'notificationx-open-sans', 'notificationx-fontawesome-4'];
        foreach (array_keys(self::CSS_FAMILIES) as $family) {
            $handles[] = 'notificationx-public-' . $family;
        }
        if (!in_array($handle, $handles, true) || false !== strpos($tag, 'onload=')) {
            return $tag;
        }
        // data-no-optimize keeps CSS optimizers (xSpeed's Combine CSS and
        // Unused CSS, Autoptimize, LiteSpeed) from rewriting the link: a
        // rewrite into a print-only bundle or pruned file drops the swap and
        // leaves the notifications unstyled until the runtime's fallback.
        $deferred = preg_replace('/\smedia=([\'"])all\1/', ' media=$1print$1 onload="this.media=\'all\'" data-nx-style=$1print$1 data-no-optimize="1"', $tag, 1, $count);
        if (!$count) {
            return $tag;
        }
        return $deferred . '<noscript>' . trim($tag) . "</noscript>\n";
    }

    /**
     * Script dependencies of the `notificationx-public` runtime.
     *
     * `wp-hooks` provides `window.wp.hooks`, the registry the runtime reads its
     * frontend filters from (see nxdev/notificationx/frontend/core/hooks.ts and
     * docs/api/frontend-js-hooks.md). It is always kept, even if a filter drops
     * it, because without it every add-on filter silently stops firing.
     *
     * @since 3.3.3
     * @return string[]
     */
    public function get_script_dependencies() {
        /**
         * Filters the script dependencies of the `notificationx-public` runtime.
         *
         * @since 3.3.3
         * @param string[] $deps Script handles.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $deps = apply_filters( 'nx_frontend_script_deps', [ 'wp-hooks' ] );
        $deps = is_array( $deps ) ? array_filter( $deps, 'is_string' ) : [];
        array_unshift( $deps, 'wp-hooks' );
        return array_values( array_unique( $deps ) );
    }

    /**
     * This method is responsible for enqueueing scripts for public use.
     *
     * @return void
     */
    public function enqueue_scripts() {
        $custom_css = $this->generate_custom_css();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        wp_register_script('notificationx-public', Helper::file('public/js/frontend.js', true), $this->get_script_dependencies(), apply_filters('nx_frontend_js_version', NOTIFICATIONX_VERSION ), true);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        wp_register_style('notificationx-public', Helper::file('public/css/frontend.css', true), [], apply_filters('nx_frontend_css_version', NOTIFICATIONX_VERSION ), 'all');
        // GDPR cookie-customisation modal styles, split out of frontend.css
        // (~305 KB) so only pages with an active GDPR notice load them.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        wp_register_style('notificationx-gdpr-modal', Helper::file('public/css/gdpr-modal.css', true), ['notificationx-public'], apply_filters('nx_frontend_css_version', NOTIFICATIONX_VERSION ), 'all');
        // wp_register_style('notificationx-icon-pack', Helper::file('public/icon/style.css', true), [], NOTIFICATIONX_VERSION, 'all');
        // Localize scripts for frontend
        wp_localize_script(
            'notificationx-public',
            'notificationxPublic',
            array(
                'necessary_tab_info'   => [
                    'title' => __('Necessary', 'notificationx'),
                    'desc' => __('Necessary cookies are needed to ensure the basic functions of this site, like allowing secure log-ins and managing your consent settings. These cookies do not collect any personal information.', 'notificationx'),
                ],
                'functional_tab_info'   => [
                    'title' => __('Functional', 'notificationx'),
                    'desc' => __('Functional cookies assist in performing tasks like sharing website content on social media, collecting feedback, and enabling other third-party features.', 'notificationx'),
                ],
                'analytics_tab_info'   => [
                    'title' => __('Analytics', 'notificationx'),
                    'desc' => __('Analytical cookies help us understand how visitors use the website. They provide data on metrics like the number of visitors, bounce rate, traffic sources etc.', 'notificationx'),
                ],
                'performance_tab_info'   => [
                    'title' => __('Performance', 'notificationx'),
                    'desc' => __("Performance cookies help analyze the website's key performance indicators, which in turn helps improve the user experience for visitors.", 'notificationx'),
                ],
                'advertising_tab_info'   => [
                    'title' => __('Advertisement', 'notificationx'),
                    'desc' => __("Advertisement cookies help analyze the website's key advertising indicators, which in turn helps improve the user experience for visitors.", 'notificationx'),
                ],
                'uncategorized_tab_info'   => [
                    'title' => __('Uncategorized', 'notificationx'),
                    'desc' => __("Uncategorized cookies are those that don't fall into any specific category but may still be used for various purposes on the site. These cookies help us improve user experience by tracking interactions that don't fit into other cookie types.", 'notificationx'),
                ],
                'is_enabled_wp_consent_api' => is_plugin_active('wp-consent-api/wp-consent-api.php'),
            )
        );

        $exit = false;
        $referer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        if($referer && strpos($referer, 'wp-admin/widgets.php') !== false){
            $exit = ['total' => 0];
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $exit = apply_filters('nx_before_enqueue_scripts', $exit);
        if(!empty($exit)){
            $this->notificationXArr = $exit;
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reviewed for the NotificationX codebase: acceptable in this context.
        if (!$exit && empty($_GET['elementor-preview'])) {
            $this->notificationXArr = $this->get_notifications_ids();
            if ($this->notificationXArr['total'] > 0) {
                $lang = get_locale();
                $lang = str_replace('_', '-', $lang);
                $lang = strtolower($lang);
                $_lang = explode('-', $lang);
                if ($lang !== "en" && $lang !== "en-us") {
                    $script = Helper::file("public/locale/$lang.js", false);
                    if (file_exists($script)) {
                        wp_enqueue_script('notificationx-moment-locale', Helper::file("public/locale/$lang.js", true), [], NOTIFICATIONX_VERSION, true);
                    } else if (!empty($_lang[1])) {
                        $lang = $_lang[0];
                        $script = Helper::file("public/locale/$lang.js", false);
                        if (file_exists($script)) {
                            wp_enqueue_script('notificationx-moment-locale', Helper::file("public/locale/$lang.js", true), [], NOTIFICATIONX_VERSION, true);
                        }
                    }
                }

                // The custom CSS goes after the last NotificationX stylesheet,
                // as it did after the full frontend.css.
                $last_style = 'notificationx-public';
                $families   = $this->css_split_families($this->notificationXArr);
                if (null !== $families) {
                    $last_style = $this->use_split_css($families);
                }
                wp_enqueue_style('notificationx-public');
                $this->enqueue_external_styles();
                if ( ! empty( $this->notificationXArr['gdpr'] ) ) {
                    wp_enqueue_style('notificationx-gdpr-modal');
                }
                wp_enqueue_script('notificationx-public');
                wp_enqueue_style('dashicons');
                do_action('notificationx_scripts', $this->notificationXArr);
                wp_add_inline_style( $last_style, $custom_css );
            }
        } else {
            // @todo maybe elementor edit mode CSS. to move to top.
            // LATER
        }
    }

    /**
     * The type families of the split stylesheets a notification needs.
     *
     * @param array $settings Notification settings with `type`, `source`, `themes`.
     * @return string[]|null Families (keys of CSS_FAMILIES); null when the type
     *                       is not in CSS_SPLIT_TYPES, so the full frontend.css
     *                       is needed.
     */
    public static function css_families_for($settings) {
        $type   = isset($settings['type']) && is_string($settings['type']) ? $settings['type'] : '';
        $source = isset($settings['source']) && is_string($settings['source']) ? $settings['source'] : '';
        $themes = isset($settings['themes']) && is_string($settings['themes']) ? $settings['themes'] : '';
        if (!in_array($type, self::CSS_SPLIT_TYPES, true)) {
            return null;
        }
        $families = [];
        if (preg_match('/(^|_)vc-/', $themes)) {
            $families[] = 'vc';
        }
        if ('notification_bar' === $type || 'press_bar' === $source) {
            $families[] = 'bar';
        }
        if ('popup' === $type || 'popup_notification' === $source) {
            $families[] = 'popup';
        }
        if ('exit_intent' === $type || 'exit_intent_custom' === $source) {
            $families[] = 'exit-intent';
        }
        return $families;
    }

    /**
     * Which split stylesheets this page needs, or null for the full frontend.css.
     *
     * The split stylesheets are used only when every notification found for
     * the page has a known type (css_families_for()). Otherwise, and in the
     * builder preview, the admin, without the built files, or when the
     * `notificationx_frontend_css_split` filter returns false, the page loads
     * the full frontend.css as before.
     *
     * The runtime still checks each notification it renders and loads a
     * family that is missing (core/css-split.ts).
     *
     * @param array $ids get_notifications_ids() result.
     * @return string[]|null Families in load order, or null.
     */
    public function css_split_families($ids) {
        /**
         * Filters whether pages load the split frontend stylesheets
         * (frontend-base.css plus the type families they use) instead of the
         * full frontend.css.
         *
             * @param bool  $split Default true.
         * @param array $ids   The page's notification IDs (get_notifications_ids()).
         */
        if (!apply_filters('notificationx_frontend_css_split', true, $ids)) {
            return null;
        }
        if (is_admin() || Preview::get_instance()->is_preview() || !is_array($ids)) {
            return null;
        }
        if (!file_exists(Helper::file('public/css/frontend-base.css'))) {
            return null;
        }
        $needed = [];
        foreach ($ids as $key => $group) {
            if ('total' === $key) {
                continue;
            }
            if (!is_array($group)) {
                return null;
            }
            foreach ($group as $item) {
                if (is_array($item)) {
                    $settings = $item;
                } elseif (is_numeric($item) && isset($this->css_split_settings[(int) $item])) {
                    $settings = $this->css_split_settings[(int) $item];
                } else {
                    // Added by a filter after the IDs were checked: not known here.
                    return null;
                }
                $families = self::css_families_for($settings);
                if (null === $families) {
                    return null;
                }
                $needed = array_merge($needed, $families);
            }
        }
        foreach (self::CSS_FAMILIES as $family => $file) {
            if (!file_exists(Helper::file($file))) {
                return null;
            }
        }
        return array_values(array_intersect(array_keys(self::CSS_FAMILIES), $needed));
    }

    /**
     * Point `notificationx-public` at frontend-base.css and enqueue the given
     * families after it.
     *
     * The handle stays `notificationx-public`, so stylesheets that depend on
     * it (NotificationX Pro's) still load after the NotificationX styles.
     *
     * @param string[] $families Families in load order.
     * @return string The handle of the last NotificationX stylesheet.
     */
    protected function use_split_css($families) {
        $styles = wp_styles();
        if (isset($styles->registered['notificationx-public'])) {
            $styles->registered['notificationx-public']->src = Helper::file('public/css/frontend-base.css', true);
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $version = apply_filters('nx_frontend_css_version', NOTIFICATIONX_VERSION);
        $last    = 'notificationx-public';
        $this->css_split_urls = [];
        foreach (self::CSS_FAMILIES as $family => $file) {
            $handle = 'notificationx-public-' . $family;
            wp_register_style($handle, Helper::file($file, true), ['notificationx-public'], $version, 'all');
            $this->css_split_urls[$family] = $this->style_url($handle);
            if (in_array($family, $families, true)) {
                wp_enqueue_style($handle);
                $last = $handle;
            }
        }
        return $last;
    }

    /**
     * Reserve the top bar's measured height before it mounts (see BarSpace).
     *
     * @return void
     */
    public function print_bar_reserve() {
        // The builder preview passes preview data here, not bar IDs.
        if (!empty($this->notificationXArr['nxPreview']) || empty($this->notificationXArr['pressbar']) || !is_array($this->notificationXArr['pressbar'])) {
            return;
        }
        $ids = array_filter($this->notificationXArr['pressbar'], 'is_numeric');
        if ($ids) {
            BarSpace::get_instance()->print_reserve($ids);
        }
    }

    public function nx_add_body_class($classes) {
        $classes[] = 'has-notificationx';
        // Tells the runtime it need not fetch these bars' pages for their assets.
        // A bar left at false still waits on Essential Blocks' stylesheets, so the
        // runtime must fetch its page (see needs_essential_blocks_styles()).
        foreach (array_keys(array_filter($this->gutenberg_bar_assets)) as $gutenberg_id) {
            $classes[] = 'nx-bar-assets-' . $gutenberg_id;
        }
        return $classes;
    }

    /**
     * Put a block-editor bar's block assets on the current page.
     *
     * The bar's HTML arrives over REST after load, where anything its blocks
     * enqueue is discarded. The runtime used to recover those assets by
     * fetching the bar's own permalink — a full themed page (~300 KB on
     * essential-blocks.com) — and loading each stylesheet and script it had
     * that this page did not, one after another, before the bar could settle.
     * Rendering the blocks here, while this page's assets are still being
     * collected, lets each block enqueue what it needs (e.g. a countdown's
     * frontend script) exactly as it would in post content; the output is
     * discarded. Mirrors the Elementor branch above.
     *
     * Runs for page loads only: REST and admin requests have no page to add
     * assets to.
     *
     * @param int|string $gutenberg_id The bar's block post ID.
     * @return void
     */
    protected function enqueue_gutenberg_bar_assets($gutenberg_id) {
        $gutenberg_id = absint($gutenberg_id);
        if (!$gutenberg_id || isset($this->gutenberg_bar_assets[$gutenberg_id]) || !doing_action('wp_enqueue_scripts')) {
            return;
        }
        // Same lookup as PressBar::print_bar_notice(), which renders the HTML the runtime shows.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $post_id = apply_filters('wpml_object_id', $gutenberg_id, 'wp_block', true);
        $post    = $post_id ? get_post($post_id) : null;
        if (!PressBar::get_instance()->can_render_block_bar($post) || '' === trim((string) $post->post_content)) {
            return;
        }
        // This runs inside <head> (wp_enqueue_scripts). A block whose render
        // callback echoes instead of returning would print into <head> and push
        // every later head tag into <body>; buffer and discard all output.
        ob_start();
        try {
            do_blocks($post->post_content);
        } finally {
            ob_end_clean();
        }
        $this->gutenberg_bar_assets[$gutenberg_id] = !$this->needs_essential_blocks_styles($post);
    }

    /**
     * Whether Essential Blocks has yet to write a bar's stylesheets.
     *
     * Essential Blocks writes a post's block CSS to uploads/eb-style/ when the
     * post's own page is first viewed, or when it is saved in the editor, and
     * its NotificationX support enqueues those files only once they exist.
     * Rendering the blocks above does not write them, so a bar imported from a
     * theme and never opened in the editor has none: its rows stack and its
     * buttons lose their styling. Until both files exist the bar is left
     * unmarked, and the runtime fetches the bar's permalink as it did before
     * 3.3.3, which makes Essential Blocks write them; every later page view
     * takes the fast path.
     *
     * @param \WP_Post $post Bar post.
     * @return bool
     */
    protected function needs_essential_blocks_styles($post) {
        if (!defined('ESSENTIAL_BLOCKS_FILE') || false === strpos($post->post_content, '<!-- wp:essential-blocks/')) {
            return false;
        }
        $upload = wp_upload_dir(null, false);
        $dir    = trailingslashit($upload['basedir']) . 'eb-style/';
        return !file_exists($dir . 'eb-style-' . $post->ID . '.min.css')
            || !file_exists($dir . 'frontend/frontend-' . $post->ID . '.min.css');
    }

    private function separate_css($css) {
        $media_css = '';
        $normal_css = '';
    
        // Match @media blocks
        preg_match_all('/@media[^{]*{([^}]*{[^}]*})*[^}]*}/', $css, $media_matches);
    
        // Extract normal CSS
        $normal_css = preg_replace('/@media[^{]*{([^}]*{[^}]*})*[^}]*}/', '', $css);
    
        // Extract @media CSS
        if (!empty($media_matches[0])) {
            $media_css = implode("\n", $media_matches[0]);
        }
    
        // Clean up normal CSS (remove extra whitespace)
        $normal_css = trim($normal_css);
    
        return [
            'normal_css' => $normal_css,
            'media_css' => $media_css
        ];
    }

    public function generate_custom_css() {
        $posts     = Database::get_instance()->get_posts(Database::$table_posts, '*', ['enabled' => true] );
        $combine_css = "";
        foreach ($posts as $post) {
            // Raw rows (not normalize_post()), so check the type here.
            if( !empty( $post['data']['add_custom_css'] ) && is_string( $post['data']['add_custom_css'] ) && !empty( $post['nx_id'] ) ) {
                $separatedCss = $this->separate_css($post['data']['add_custom_css']);
                if( !empty( $post['data']['source'] ) && $post['data']['source'] == 'press_bar' ) {
                    $combine_css .= "{$separatedCss['normal_css']} {$separatedCss['media_css']} ";
                } else if( !empty( $post['data']['source'] ) && $post['data']['source'] == 'gdpr_notification' ) {
                    $combine_css .= "{$separatedCss['normal_css']} {$separatedCss['media_css']} ";
                } 
                else {
                    $combine_css .= "{$separatedCss['normal_css']} {$separatedCss['media_css']} ";
                }
            }
        }
        return $combine_css;
    }

    public function footer_scripts() {
        if (!empty($this->notificationXArr['total']) && $this->notificationXArr['total'] > 0) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $this->notificationXArr = apply_filters('nx_frontend_localize_data', $this->notificationXArr);
            ?>
            <script data-no-optimize="1">
                (function() {
                    window.notificationXArr = window.notificationXArr || [];
                    window.notificationXArr.push(<?php echo json_encode($this->notificationXArr); ?>);
                })();
            </script>
            <?php
        }
    }

    // @todo deprecated. use get_localize_data instead
    public function localizeScripts() {
        return [];
    }

    /**
     * The URL WordPress prints for a registered stylesheet.
     *
     * @param string $handle Style handle.
     * @return string Empty when the handle has no source.
     */
    protected function style_url($handle) {
        $style = wp_styles()->query($handle, 'registered');
        if (!$style || empty($style->src) || !is_string($style->src)) {
            return '';
        }
        $src = $style->src;
        // Same version rule as WP_Styles::_css_href().
        $ver = null === $style->ver ? '' : ($style->ver ? $style->ver : get_bloginfo('version'));
        if ('' !== $ver) {
            $src = add_query_arg('ver', $ver, $src);
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, so CDN rewrites apply.
        return (string) apply_filters('style_loader_src', $src, $handle);
    }

    public function get_localize_data($data) {
        $data['rest']          = REST::get_instance()->rest_data(false);
        $data['assets']        = self::ASSET_URL;
        if (empty($data['cross'])) {
            // The runtime re-adds these if an optimizer combined them into a
            // bundle that does not apply (e.g. a print-only one).
            $styles = [];
            foreach (['notificationx-public', 'notificationx-gdpr-modal'] as $handle) {
                if (wp_style_is($handle, 'enqueued') || wp_style_is($handle, 'done')) {
                    $url = $this->style_url($handle);
                    if ($url) {
                        $styles[$handle] = $url;
                    }
                }
            }
            if ($styles) {
                $data['styles'] = $styles;
            }
            // The page loads the split stylesheets: the runtime adds a family
            // a notification needs when its link is not on the page.
            if ($this->css_split_urls) {
                $data['css_split'] = $this->css_split_urls;
            }
        }
        $data['is_pro']        = false;
        $data['spacing_v2']    = (bool) Settings::get_instance()->get('settings.corner_spacing_v2', false);
        $data['gmt_offset']    = get_option('gmt_offset');
        $data['lang']          = get_locale();
        $data['common_assets'] = NOTIFICATIONX_COMMON_URL;
        $data['extra']         = [
            'is_singular' => is_singular(),
            'query'       => $GLOBALS['wp_query']->query,
            'queried_id'  => get_queried_object_id(),
            'pid'         => !empty($GLOBALS['post']->ID) ? $GLOBALS['post']->ID : 0,
        ];
        $data['localeData'] = load_script_textdomain('notificationx-public', 'notificationx');
        if (!empty($data['cross'])) {
            // Cross-domain embeds have no WordPress enqueue: the runtime adds these.
            $data['external_styles'] = $this->get_external_styles(true);
        }
        // Scopes the visitor's "submitted" key to this site (submitRule.ts).
        $data['storage_scope'] = Helper::storage_scope();
        return $data;
    }

    public function get_notifications_data($params) {
        $_params = $params;
        $result  = [
            'global'      => [],
            'active'      => [],
            'pressbar'    => [],
            'gdpr'        => [],
            'shortcode'   => [],
            'popup'       => [],
            'exit_intent' => [],
        ];
        if (!empty($_params['all_active'])) {
            $params = $this->get_notifications_ids();
        }
        $params    = wp_parse_args(
            $params,
            [
                'global'           => [],
                'active'           => [],
                'pressbar'         => [],
                'gdpr'             => [],
                'popup'            => [],
                'exit_intent'      => [],
                'shortcode'        => [],
                'inline_shortcode' => false,
            ]
        );
        // These come straight from the public REST `notice` request, where
        // `?global=1` arrives as a string; the code below needs ID lists.
        foreach (['global', 'active', 'pressbar', 'gdpr', 'popup', 'exit_intent', 'shortcode'] as $list_key) {
            $params[$list_key] = NotificationX::get_instance()->normalize_multiple_value($params[$list_key]);
        }
        $global       = $params['global'];
        $active       = $params['active'];
        $pressbar     = $params['pressbar'];
        $gdpr         = $params['gdpr'];
        $popup        = $params['popup'];
        $exit_intent  = $params['exit_intent'];
        $shortcode    = $params['shortcode'];
        $all       = array_merge($global, $active, $shortcode);
        $_defaults = array(
            'none'            => '',
            'name'            => __('Someone', 'notificationx'),
            'first_name'      => __('Someone', 'notificationx'),
            'last_name'       => __('Someone', 'notificationx'),
            'anonymous_title' => __('Anonymous Title', 'notificationx'),
            'sometime'        => __('Some time ago', 'notificationx'),
        );

        // foreach (['global', 'active'] as $key => $type) {
        // foreach ($params[$type] as $id) {
        // $result[$type][$id] = [];
        // }
        // }

        $device = isset($params['deviceType']) && !empty($params['deviceType']) ? $params['deviceType'] : '';
        if (!empty($all)) {
            $notifications = $this->get_notifications($all, $device);
            $entries       = $this->get_entries($all, $notifications, $params);

            foreach ($entries as $entry) {
                $nx_id    = $entry['nx_id'];
                $settings = $notifications[$nx_id];

                // check if notification is enabled or not.
                if (!$settings['enabled']) {
                    continue;
                }

                $type   = $settings['type'];
                $source = $settings['source'];

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $should_continue = apply_filters("nx_entry_show_on_frontend_$source", false, $entry, $settings);
                if ( $should_continue ) {
                    continue;
                }

                if (!empty($entry['timestamp'])) {
                    $timestamp    = $entry['timestamp'];
                    $display_from = !empty($settings['display_from']) ? $settings['display_from'] : 2;
                    $display_from = Helper::generate_time_string($settings);
                    if (!is_numeric($timestamp)) {
                        $entry['timestamp'] = $timestamp = is_string($timestamp) ? strtotime($timestamp) : false;
                    }
                    if ($timestamp && $display_from > $timestamp) {
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                        if (apply_filters("nx_entry_display_$source", true, $entry, $settings)) {
                            continue;
                        }
                    }
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $defaults = apply_filters("nx_fallback_data_$source", $_defaults, $entry, $settings);
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $defaults = apply_filters('nx_fallback_data', $defaults, $entry, $settings);

                $entry               = $this->apply_defaults($entry, $defaults);
                $entry['image_data'] = $this->get_image_url($entry, $settings);
                if (!empty($entry['title'])) {
                    $entry['title'] = wp_strip_all_tags(html_entity_decode($entry['title']));
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $entry = apply_filters("nx_filtered_entry_$type", $entry, $settings);
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $entry = apply_filters("nx_filtered_entry_$source", $entry, $settings);
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $entry = apply_filters('nx_filtered_entry', $entry, $settings);
                $entry = $this->link_url($entry, $settings, $params);

                // @todo shortcode
                // @todo check if the current page have shortcode.
                if (in_array($nx_id, $shortcode)) {
                    $position             = $settings['position'];
                    $settings['position'] = "notificationx-shortcode-$nx_id";
                    if (empty($result['shortcode'][$nx_id]['post'])) {
                        $result['shortcode'][$nx_id]['post'] = $settings;
                    }
                    $result['shortcode'][$nx_id]['entries'][] = $entry;
                    $settings['position']                       = $position;
                    if ($settings['show_on'] === 'only_shortcode' || 'inline' === $settings['type'] || 'woocommerce_sales_inline' == $settings['source']) {
                        continue;
                    }
                    if (empty($global) && empty($active)) {
                        continue;
                    }
                }

                if (!empty($settings['global_queue'])) {
                    if (empty($result['global'][$nx_id]['post'])) {
                        $result['global'][$nx_id]['post'] = $settings;
                    }
                    $result['global'][$nx_id]['entries'][] = $entry;
                } else {
                    if (empty($result['active'][$nx_id]['post'])) {
                        $result['active'][$nx_id]['post'] = $settings;
                    }
                    $result['active'][$nx_id]['entries'][] = $entry;
                }
            }

            foreach ($result as &$group) {
                foreach ($group as &$value) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $value['entries'] = apply_filters("nx_filtered_data_{$value['post']['type']}", $value['entries'], $value['post'], $params);
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $value['entries'] = apply_filters("nx_filtered_data_{$value['post']['source']}", $value['entries'], $value['post'], $params);
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $value['entries'] = apply_filters('nx_filtered_data', $value['entries'], $value['post'], $params);
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $value['post']    = apply_filters('nx_filtered_post', $value['post'], $params);
                }
            }
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $result = apply_filters('nx_filtered_notice', $result, $params);
        }

        if (!empty($pressbar)) {
            $notifications = $this->get_notifications($pressbar, $device);
            foreach ($notifications as $key => $settings) {
                $_nx_id            = $settings['nx_id'];
                // check if position is bottom_left then modify it to top 
                if($settings['position'] == 'bottom_left'){
                    $settings['position'] = 'top';
                }
                $elementor_post_id = isset($settings['elementor_id']) ? $settings['elementor_id'] : '';
                if ($elementor_post_id == '' || get_post_status($elementor_post_id) !== 'publish' | !class_exists('\Elementor\Plugin')) {
                    $settings['elementor_id'] = false;
                }
                if ( ( !empty( $_params['all_active']) && $elementor_post_id ) || !$settings['enabled'] ) {
                    continue;
                }

                // $settings['button_url'] = apply_filters("nx_notification_link_{$settings['source']}", $settings['button_url'], $settings);
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $settings['button_url'] = apply_filters('nx_notification_link', $settings['button_url'], $settings);
                if (!empty($settings['button_url']) && strpos($settings['button_url'], '//') === false && strpos($settings['button_url'], './') === false) {
                    $settings['button_url'] = "//{$settings['button_url']}";
                }
                $bar_content = $this->get_bar_content($settings, false, $params);
                if ($bar_content !== '&nbsp;' || !empty($settings['enable_countdown'])) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $settings = apply_filters('nx_filtered_post', $settings, $params);
                    $result['pressbar'][$_nx_id]['post']    = $settings;
                    $result['pressbar'][$_nx_id]['content'] = $bar_content;
                }

                unset($_nx_id);
            }
        }

        if (!empty($gdpr)) {
            $notifications = $this->get_notifications($gdpr);
            foreach ($notifications as $key => $settings) {
                $_nx_id            = $settings['nx_id'];
                if (!empty($_params['all_active'])) {
                    continue;
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $settings = apply_filters('nx_filtered_post', $settings, $params);

                $result['gdpr'][$_nx_id]['post']    = $settings;
                $result['gdpr'][$_nx_id]['content'] = "";
                unset($_nx_id);
            }
        }

        // Popup Notification
        if (!empty($popup)) {
            $popup_notifications = $this->get_notifications($popup);
            foreach ($popup_notifications as $key => $settings) {
                $_nx_id            = $settings['nx_id'];
                if ( !$settings['enabled'] ) {
                    continue;
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $settings = apply_filters('nx_filtered_post', $settings, $params);

                $result['popup'][$_nx_id]['post']    = $settings;
                $result['popup'][$_nx_id]['content'] = "";
                unset($_nx_id);
            }
        }

        // Exit Intent Notification
        if (!empty($exit_intent)) {
            $exit_intent_notifications = $this->get_notifications($exit_intent);
            foreach ($exit_intent_notifications as $key => $settings) {
                $_nx_id = $settings['nx_id'];
                if ( !$settings['enabled'] ) {
                    continue;
                }
                // "Stop Showing After End Date": the IDs can come from a cached page.
                if ( ExitIntentNotification::is_past_end( $settings ) ) {
                    continue;
                }
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $settings = apply_filters('nx_filtered_post', $settings, $params);
                $result['exit_intent'][$_nx_id]['post']    = $settings;
                $result['exit_intent'][$_nx_id]['content'] = "";
                unset($_nx_id);
            }
        }

        $result['settings'] = $this->get_settings();
        // Pages without WordPress script loading (Cross Domain Notice sites)
        // ask for the add-on scripts; the runtime loads them before rendering.
        if ( ! empty( $_params['addon_scripts'] ) && rest_sanitize_boolean( $_params['addon_scripts'] ) ) {
            $result['addon_scripts'] = $this->get_addon_scripts( $result );
        }
        return $result;
    }

    /**
     * Add-on frontend scripts for pages that cannot enqueue them.
     *
     * A Cross Domain Notice site loads only `frontend.js` from the pasted
     * snippet, so add-ons (NotificationX Pro) cannot enqueue the scripts that
     * render their notifications there. The frontend runtime asks the `notice`
     * endpoint for them and loads them before the first render
     * (nxdev/notificationx/frontend/core/addons.ts).
     *
     * @since 3.3.4
     * @param array $result The `notice` response without this list.
     * @return array<int, array{handle: string, src: string, data: array|null}>
     */
    public function get_addon_scripts( $result = [] ) {
        /**
         * Filters the add-on scripts that the frontend runtime loads on pages
         * without WordPress script loading (Cross Domain Notice sites).
         *
         * Each item: `handle` (the tag gets the id `<handle>-js`), `src` (an
         * absolute http(s) URL, with the version in the query string), and
         * optional `data` (`['name' => 'jsGlobal', 'value' => mixed]`, set on
         * `window` before the script runs). Scripts load in list order.
         *
         * @since 3.3.4
         * @param array $scripts Add-on scripts.
         * @param array $result  The `notice` response.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $scripts = apply_filters( 'nx_frontend_addon_scripts', [], $result );
        if ( ! is_array( $scripts ) ) {
            return [];
        }

        $clean = [];
        foreach ( $scripts as $script ) {
            if ( ! is_array( $script ) || empty( $script['handle'] ) || empty( $script['src'] ) || ! is_string( $script['src'] ) ) {
                continue;
            }
            $handle = sanitize_key( $script['handle'] );
            $src    = esc_url_raw( $script['src'], [ 'http', 'https' ] );
            if ( '' === $handle || '' === $src ) {
                continue;
            }
            $data = null;
            if ( isset( $script['data']['name'] ) && is_string( $script['data']['name'] )
                && preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/', $script['data']['name'] ) ) {
                $data = [
                    'name'  => $script['data']['name'],
                    'value' => isset( $script['data']['value'] ) ? $script['data']['value'] : null,
                ];
            }
            $clean[] = [
                'handle' => $handle,
                'src'    => $src,
                'data'   => $data,
            ];
        }
        return $clean;
    }

    public function get_settings(){

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $branding_url       = apply_filters('nx_branding_url', NOTIFICATIONX_PLUGIN_URL . '?utm_source=' . esc_url(home_url()) . '&utm_medium=notificationx');
        $settings = [
            // "Powered by" is opt-in: hidden until the setting is saved unticked.
            'disable_powered_by' => Settings::get_instance()->get('settings.disable_powered_by', true),
            'affiliate_link'     => $branding_url,
            'enable_analytics'   => Settings::get_instance()->get('settings.enable_analytics', true),
            'analytics_from'     => Settings::get_instance()->get('settings.analytics_from'),
            'delay_before'       => Settings::get_instance()->get('settings.delay_before', 5),
            'display_for'        => Settings::get_instance()->get('settings.display_for', 5),
            'delay_between'      => Settings::get_instance()->get('settings.delay_between', 5),
            'loop'               => Settings::get_instance()->get('settings.loop', 5),
            'random'             => Settings::get_instance()->get('settings.random', 5),
            'analytics_nonce'    => wp_create_nonce('analytics_nonce'),
        ];
        return $settings;
    }

    public function get_notifications_ids($return_posts = false, $args = []) {
        $args = wp_parse_args($args, [
            'enabled'    => true,
            'updated_at' => ['<=', Helper::mysql_time()],
            // 'global_queue' => true,
        ]);
        $notifications = PostType::get_instance()->get_posts($args);

        $active_notifications = $global_notifications = $bar_notifications = $gdpr_notification = $popup_notifications = $exit_intent_notifications = array();

        foreach ($notifications as $key => $settings) {
            // $settings        = NotificationX::get_instance()->normalize_post($post);

            // IF PRESSBAR TIME RE_CONFIG THEN REMOVE COOKIE
            // if( $settings['source'] == 'press_bar'){
            // if( $_settings->enable_countdown && ( Helper::current_timestamp($_settings->countdown_start_date) < time() || Helper::current_timestamp($_settings->countdown_end_date) > time() ) ) {
            // unset( $_COOKIE["notificationx_{$settings['nx_id']}"] );
            // \setcookie("notificationx_{$settings['nx_id']}", null);
            // }
            // }

            /**
             * Skip a source no plugin registers now (NotificationX Pro off, or
             * a Pro without that feature): nothing can render it.
             */
            if (!ExtensionFactory::get_instance()->has_source($settings['source'] ?? '')) {
                continue;
            }

            /**
             * Check if it's a pro source and pro plugin is disabled.
             */
            if(!NotificationX::is_pro()){
                $ext = ExtensionFactory::get_instance()->get($settings['source']);
                if($ext && $ext->is_pro){
                    continue;
                }
            }

            /**
             * Skip types and themes whose code only a current Pro ships.
             */
            if (NotificationX::is_type_unrenderable($settings['type'] ?? '') || NotificationX::is_theme_unrenderable($settings)) {
                continue;
            }

            $countdown_rand = !empty($settings['countdown_rand']) ? "-{$settings['countdown_rand']}" : '';

            // A popup that opens on a click is still sent: the click always opens
            // it; the browser keeps its automatic opening closed.
            if (!empty($_COOKIE["notificationx_{$settings['nx_id']}$countdown_rand"]) && $_COOKIE["notificationx_{$settings['nx_id']}$countdown_rand"] == true && !PopupNotification::opens_on_click($settings)) {
                unset($notifications[$key]);
                continue;
            }

            if($this->is_logged_in($settings['show_on_display'])){
                continue;
            }

            $locations  = isset($settings['all_locations']) ? $settings['all_locations'] : [];
            $custom_ids = isset($settings['custom_ids']) ? $settings['custom_ids'] : [];
            $taxonomy_ids = isset($settings['taxonomy_ids']) ? $settings['taxonomy_ids'] : [];

            if($this->check_show_on($locations, $custom_ids, $settings['show_on'], $taxonomy_ids)){
                continue;
            }

            /**
             * Check for hiding in mobile device
             */
            // if ($settings['hide_on_mobile'] && wp_is_mobile()) {
            //     continue;
            // }

            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $show_on_exclude = apply_filters('nx_show_on_exclude', false, $settings);
            if ($show_on_exclude) {
                continue;
            }

            // excluding pressBar on rest request. PressBar is printed directly in head.
            // if((empty($args['source']) || $args['source'] !== 'press_bar') && $settings['source'] == 'press_bar'){
            // continue;
            // }

            $this->css_split_settings[ (int) $settings['nx_id'] ] = [
                'type'   => (string) ( $settings['type'] ?? '' ),
                'source' => (string) ( $settings['source'] ?? '' ),
                'themes' => (string) ( $settings['themes'] ?? '' ),
            ];

            $active_global_queue = boolval($settings['global_queue']);
            if ($settings['source'] == 'press_bar') {
                // if(
                // !$_settings->elementor_id &&
                // $_settings->enable_countdown &&
                // !$_settings->evergreen_timer &&
                // (
                // strtotime($_settings->countdown_start_date) > time() ||
                // strtotime($_settings->countdown_end_date) < time()
                // )
                // ){
                // continue;
                // }

                $bar_notifications[] = $return_posts ? $settings : $settings['nx_id'];
                if (!empty($settings['elementor_id']) && class_exists('\Elementor\Plugin')) {
                    // @todo Find a function to only load css instead of building content.
                    \Elementor\Plugin::$instance->frontend->get_builder_content($settings['elementor_id'], false);
                } elseif (!empty($settings['gutenberg_id'])) {
                    $this->enqueue_gutenberg_bar_assets($settings['gutenberg_id']);
                }
            } elseif($settings['source'] == 'gdpr_notification') {
                $gdpr_notification[] = $return_posts ? $settings : $settings['nx_id'];
            } elseif($settings['source'] == 'popup_notification') {
                $popup_notifications[] = $settings['nx_id'];
            } elseif($settings['source'] == 'exit_intent_custom') {
                // "Stop Showing After End Date" is on and the end date has passed.
                if ( ExitIntentNotification::is_past_end( $settings ) ) {
                    continue;
                }
                $exit_intent_notifications[] = $settings['nx_id'];
                // Force Elementor's frontend runtime + per-widget assets onto the
                // page (elementor-frontend.js, the document CSS, and each widget's
                // get_style_depends()/get_script_depends() — e.g. nx-countdown).
                // The popup HTML itself is rendered later via REST, where these
                // enqueues would be discarded, so the countdown widget would lose
                // its layout CSS and timer JS. Mirrors the press_bar branch above.
                if (!empty($settings['elementor_id']) && class_exists('\Elementor\Plugin')) {
                    \Elementor\Plugin::$instance->frontend->get_builder_content($settings['elementor_id'], false);
                }
            } elseif ($active_global_queue && NotificationX::is_pro()) {
                $global_notifications[] = $return_posts ? $settings : $settings['nx_id'];
            } else {
                $active_notifications[] = $return_posts ? $settings : $settings['nx_id'];
            }

            unset($notifications[$key]);
        }
        // do_action('nx_active_notificationx', $notifications);

        // @todo maybe combine two hooks.

        return apply_filters(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            'get_notifications_ids',
            [
                'global'      => $global_notifications,
                'active'      => $active_notifications,
                'pressbar'    => $bar_notifications,
                'gdpr'        => $gdpr_notification,
                'popup'       => $popup_notifications,
                'exit_intent' => $exit_intent_notifications,
                'total'       => (count($global_notifications) + count($active_notifications) + count($bar_notifications) + count($gdpr_notification) + count($popup_notifications) + count($exit_intent_notifications)),
            ],
            $notifications
        );
    }

    public function is_logged_in($show_on_display){
        $logged_in       = is_user_logged_in();

        if (($logged_in && 'logged_out_user' == $show_on_display) || (!$logged_in && 'logged_in_user' == $show_on_display)) {
            return true;
        }
        return false;
    }

    /**
     * @todo filter is not extensive enough.
     */
    public function check_show_on($locations, $custom_ids, $show_on, $taxonomy_ids = ''){
        $check_location = false;

        if ($locations == 'is_custom' || is_array($locations) && in_array('is_custom', $locations)) {
            $custom_ids = !empty($custom_ids) ? $custom_ids : [];
        }
        if (!empty($locations)) {
            // @todo need to pass url.
            $check_location = Locations::get_instance()->check_location($locations, $custom_ids, $taxonomy_ids);
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $check_location = apply_filters('nx_check_location', $check_location, $custom_ids, $show_on);

        if ($show_on == 'on_selected') {
            // show if the page is on selected
            if (!$check_location) {
                return true;
            }
        } elseif ($show_on == 'hide_on_selected') {
            // hide if the page is on selected
            if ($check_location) {
                return true;
            }
        } elseif ($show_on === 'only_shortcode') {
            return true;
        }
        return false;
    }

    public function get_notifications($ids, $device = '') {
        $results       = [];
        $notifications = PostType::get_instance()->get_posts_by_ids($ids);

        foreach ($notifications as $key => $value) {
            /**
             * Check for hiding in mobile device
             */
            if (empty($value['hide_on_mobile']) && $device === 'mobile') {
                continue;
            } 

            /**
             * Check for hiding in tablet device
             */
            if (empty($value['hide_on_tab']) && $device === 'tablet') {
                continue;
            }

            /**
             * Check for hiding in desktop device
             */
            if (empty($value['hide_on_desktop']) && $device === 'desktop') {
                continue;
            }

            /**
             * Skip a source no plugin registers now (NotificationX Pro off, or
             * a Pro without that feature): nothing can render it.
             */
            if (!ExtensionFactory::get_instance()->has_source($value['source'] ?? '')) {
                continue;
            }

            /**
             * Check if it's a pro source and pro plugin is disabled.
             */
            if(!NotificationX::is_pro()){
                $ext = ExtensionFactory::get_instance()->get($value['source']);
                if($ext && $ext->is_pro){
                    continue;
                }
            }

            /**
             * Skip types and themes whose code only a current Pro ships.
             */
            if (NotificationX::is_type_unrenderable($value['type'] ?? '') || NotificationX::is_theme_unrenderable($value)) {
                continue;
            }

            $results[$value['nx_id']] = $value;
        }
        return $results;
    }

    public function get_entries($ids, $notifications,$params) {
        $entries = [];
        if (!empty($ids) && is_array($ids)) {
            $query = [];
            foreach ($ids as $id) {
                if (!empty($notifications[$id])) {
                    $post         = $notifications[$id];
                    // Popup and exit-intent form submissions are leads: they are
                    // never shown on the site, and the Cache Limit doesn't cap
                    // them, so they are not loaded here.
                    if ( in_array( $post['source'], \NotificationX\Core\Rest\Popup::form_sources(), true ) ) {
                        continue;
                    }
                    $global_query =  " nx_id = " . absint($id) . " AND source = '" . esc_sql($post['source']) . "'";
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                    $_q = apply_filters("nx_get_entries_query_part_{$notifications[$id]['source']}",$global_query, $notifications[$id], $params );
                    $query[$id] = " (" . $_q . ")";
                }
            }
            if (!empty($query)) {
                $entries = Entries::get_instance()->get_entries('WHERE' . implode(' OR ', $query));
                foreach ($entries as $key => $value) {
                    if (!empty($value['data'])) {
                        $entries[$key] = array_merge($value, $value['data']);
                        unset($entries[$key]['data']);
                    }
                }
            }
        }
        if (!is_array($entries)) {
            $entries = [];
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $entries = apply_filters('nx_frontend_get_entries', $entries, $ids, $notifications,$params);
        return $entries;
    }

    /**
     * This function is responsible for make ready the link for notifications.
     *
     * @param array $data
     * @return void
     */
    public static function link_url($entry, $post, $params = []) {
        if (empty($entry)) {
            return false;
        }
        $link = isset($entry['link']) ? $entry['link'] : '';
        // removing link if link type is none.
        if (empty($post['link_type']) || $post['link_type'] === 'none') {
            $link = '';
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $link          = apply_filters("nx_notification_link_{$post['source']}", $link, $post, $entry, $params);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $entry['link'] = apply_filters('nx_notification_link', $link, $post, $entry, $params);
        return $entry;
    }

    /**
     * This function is responsible for getting the image url
     * using Product ID or from default image settings.
     *
     * @param array $data
     * @param array $settings
     * @return array of image data, contains url and title as alt text
     */
    public function get_image_url($data, $settings) {
        $source     = $settings['source'];
        $alt_title  = isset($data['name']) ? $data['name'] : '';
        $image_type = isset($settings['show_notification_image']) ? $settings['show_notification_image'] : false;
        if (empty($alt_title)) {
            $alt_title = isset($data['title']) ? $data['title'] : '';
        }
        $image_data = [
            'url' => '',
            'alt' => $alt_title,
        ];

        if (!empty($settings['show_default_image'])) {
            if (!empty($settings['image_url']['url'])) {
                $image_size = (string) Settings::get_instance()->get('settings.notification_image_size', '100_100');
                $image_size = explode('_', $image_size);
                $width      = 100;
                $height     = 100;
                if( !empty( $image_size[0] ) && !empty( $image_size[1] ) ) {
                    $width  = $image_size[0];
                    $height = $image_size[1];
                }
                $image             = wp_get_attachment_image_src($settings['image_url']['id'], [$width, $height], true);
                $image_data['url'] = $image[0];
            } else {
                $default_avatar    = $settings['default_avatar'];
                $image_data['url'] = NOTIFICATIONX_PUBLIC_URL . 'image/icons/' . $default_avatar;
            }
        } else {
            if ($image_type === 'gravatar') {
                $_data = array_change_key_case($data);
                if (isset($_data['email'])) {
                    $image_data['url'] = get_avatar_url($_data['email'], ['size' => '100']);
                }
            }
        }

        $image_data['classes'] = $image_type;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $image_data            = apply_filters("nx_notification_image_$source", $image_data, $data, $settings);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $image_data            = apply_filters('nx_notification_image', $image_data, $data, $settings);

        if (!empty($image_data['url'])) {
            return $image_data;
        }

        return false;
    }

    public function apply_defaults($entry, $defaults) {

        foreach ($defaults as $key => $value) {
            // @todo mukul remove  `|| empty(trim($entry[$key]))`
            if (empty($entry[$key]) || (is_string($entry[$key]) && empty(trim($entry[$key])))) {
                $entry[$key] = $value;
            }
        }

        return $entry;
    }

    public function fallback_data($data, $saved_data, $settings) {
        if ((empty($saved_data['name']) || $data['name'] == __('Someone', 'notificationx')) && isset($saved_data['first_name']) || isset($saved_data['last_name'])) {
            $first_name   = isset($saved_data['first_name']) ? $saved_data['first_name'] : '';
            $last_name    = isset($saved_data['last_name']) ? $saved_data['last_name'] : '';
            $data['name'] = Helper::name($first_name, $last_name);
        }
        if (!empty($saved_data['name']) && empty($saved_data['first_name']) && empty($saved_data['last_name'])) {
            $data['first_name'] = $saved_data['name'];
        }
        $data['title'] = isset($saved_data['post_title']) ? $saved_data['post_title'] : (isset($data['title']) ? $data['title'] : '');
        return $data;
    }

    /**
     * Add NotificationX in Footer
     *
     * @return void
     */
    public function filtered_data($entries, $post, $params) {
        if (is_array($entries) && (!defined('NX_DEBUG') || !NX_DEBUG)) {
            if (!empty($post['display_last']) && !in_array($post['source'], ['google', 'woo_inline', 'edd_inline', 'tutor_inline', 'learndash_inline', 'google_reviews', 'youtube','woocommerce_sales_inline','fluentcart_inline'])) {
                $entries = array_slice($entries, 0, $post['display_last']);
            }
            foreach ($entries as $index => $entry) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
                $_entry = apply_filters("nx_frontend_keep_entry_{$post['source']}", [
                    'nx_id'      => $entry['nx_id'],
                    'timestamp'  => isset($entry['timestamp']) ? $entry['timestamp'] : Helper::current_timestamp($entry['updated_at']),
                    'updated_at' => isset( $entry['updated_at'] ) ? $entry['updated_at'] : '',
                    'image_data' => $entry['image_data'],
                    'link'       => $entry['link'],
                    // Location is rendered by themes (e.g. conv-theme-fifteen) via the
                    // hardcoded {{city_country}} tag, not through a notification-template
                    // param, so the template loop below never whitelists it. Keep the
                    // raw parts here so the frontend can compose "City, Country".
                    'city'       => $entry['city'] ?? '',
                    'country'    => $entry['country'] ?? '',
                ], $entry, $post, $params);
                if (!empty($params['inline_shortcode']) && isset($entry['product_id'])) {
                    $_entry['product_id'] = $entry['product_id'];
                }

                // `notification-template` can be absent for some posts (e.g. advanced-
                // template notifications or imported/migrated posts), so guard against
                // passing null to array_values() — that is a fatal TypeError on PHP 8.
                $template_arr = ( ! empty( $post['notification-template'] ) && is_array( $post['notification-template'] ) )
                    ? array_values( $post['notification-template'] )
                    : [];
                if ( ! empty( $post['template_adv'] ) ) {
                    $adv_template = isset( $post['advanced_template'] ) ? $post['advanced_template'] : '';
                    $pattern = "/{{(.+?)}}/i";
                    if (preg_match_all($pattern, $adv_template, $matches)) {
                        $template_arr = $matches[1];
                    }
                }
                if (is_array($template_arr)) {
                    foreach ($template_arr as $entry_key) {
                        $_entry_key = $entry_key;
                        if ($entry_key == 'tag_siteview' || $entry_key == 'tag_realtime_siteview') {
                            $entry_key = 'views';
                        } elseif ($entry_key == 'ga_title' || $entry_key == 'ga_page_title') {
                            $entry_key = 'title';
                        } elseif (strpos($entry_key, 'tag_product_') === 0) {
                            $entry_key = str_replace('tag_product_', '', $entry_key);
                        } elseif (strpos($entry_key, 'tag_') === 0) {
                            $entry_key = str_replace('tag_', '', $entry_key);
                        } elseif (strpos($entry_key, 'product_') === 0) {
                            $entry_key = str_replace('product_', '', $entry_key);
                        }

                        if (isset($entry[$entry_key])) {
                            $_entry[$entry_key] = $entry[$entry_key];
                        }
                        if (isset($entry[$_entry_key])) {
                            $_entry[$_entry_key] = $entry[$_entry_key];
                        }
                    }
                    $entries[$index] = $_entry;
                }
            }
        }
        return $entries;
    }

    /**
     * Remove unnecessary props from post in frontend.
     *
     * @return void
     */
    public function filtered_post($post, $params = null) {
        if (is_array($post) && empty($params['inline_shortcode']) && (!defined('NX_DEBUG') || !NX_DEBUG)) {
            $ignore_props = [
                'all_locations',
                'category_list',
                'combine_multiorder_display',
                'combine_multiorder_text',
                'content_trim_length',
                'convertkit_form',
                'currentTab',
                'custom_contents',
                'custom_ids',
                'default_avatar',
                'elementor_edit_link',
                'enabled',
                'exclude_categories',
                'exclude_products',
                'form_list',
                'freemius_item_type',
                'freemius_plugins',
                'freemius_themes',
                'give_form_list',
                'give_forms_control',
                'image_url',
                'inline_location',
                'is_confirmed',
                'is_elementor',
                'is_inline',
                'ld_course_list',
                'ld_product_control',
                'activecampaign_form',
                'brevo_list',
                'mailchimp_list',
                'max_stock',
                'nx-bar_with_elementor',
                'nx-bar_with_elementor-remove',
                'nx-bar_with_elementor_install',
                'order_status',
                'press_content',
                'preview',
                'product_control',
                'product_exclude_by',
                'product_list',
                'rest_route',
                'show_default_image',
                'show_notification_image',
                'show_on',
                'show_on_display',
                'source_error',
                'utm_campaign',
                'utm_medium',
                'utm_source',
                'wp_reviews_product_type',
                'wp_reviews_slug',
                'wp_stats_product_type',
                'wp_stats_slug',
                '_locale',
                '__product_list',
                '__form_list',
                '__ld_course_list',
                '__give_form_list',
            ];
            foreach ($ignore_props as $prop) {
                if (isset($post[$prop])) {
                    unset($post[$prop]);
                }
            }
        }
        if (isset($post['template_adv'], $post['advanced_template'])) {
            $post['advanced_template'] = do_shortcode($post['advanced_template']);
        }
        if( !empty( $post['notification-template'] ) ) {
            $post['notification-template'] = array_map( 'esc_html', $post['notification-template'] );
        }
        return $post;
    }

    public function get_bar_content($settings, $suppress_filters = false, $params = []){
        $bar_content  = PressBar::get_instance()->print_bar_notice($settings);
        if(!$suppress_filters){
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $bar_content  = apply_filters("nx_filtered_data_{$settings['source']}", $bar_content, $settings, $params);
        }

        // checking if content is empty
        $_bar_content = str_replace(array("\r\n", "\n", "\r"), '', $bar_content);
        $_bar_content = trim(wp_strip_all_tags($_bar_content));
        if (empty($_bar_content) && !empty($settings['enable_countdown'])) {
            $bar_content = '&nbsp;';
        }
        return $bar_content;
    }

}

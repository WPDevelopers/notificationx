<?php

/**
 * Extension Abstract
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Types;

use NotificationX\Core\Helper;
use NotificationX\Extensions\GlobalFields;
use NotificationX\GetInstance;
use NotificationX\Modules;

/**
 * Extension Abstract for all Extension.
 * @method static NotificationBar get_instance($args = null)
 */
class NotificationBar extends Types {
    /**
     * Instance of Admin
     *
     * @var Admin
     */
    use GetInstance;

    public $priority       = 15;
    public $themes         = [];
    public $module         = [];
    public $default_source = 'press_bar';
    public $link_type      = '-1';


    /**
     * Initially Invoked when initialized.
     */
    public function __construct() {
        parent::__construct();
        $this->id = 'notification_bar';
        add_filter('nx_show_on_exclude', [$this, 'show_on_exclude'], 10, 2);
    }
    


    /**
     * Determines whether to exclude the notification bar from showing:
     * bar reappearance here, the schedule through schedule_excludes()
     * (NotificationX Pro). Country and user-role targeting are global.
     *
     * @param bool $exclude Current exclusion status
     * @param array $settings Notification settings
     * @return bool True if should be excluded, false otherwise
     */
    public function show_on_exclude($exclude, $settings) {
        // Only process if this is a PressBar notification
        // if (empty($settings['type']) || $settings['type'] !== $this->id) {
        //     return $exclude;
        // }

        // 1. Bar Reappearance settings
        if (!empty($settings['bar_reappearance'])) {
            $cookie_name = 'nx_bar_' . $settings['nx_id'];

            // Check if the bar should be permanently hidden for this user
            if ($settings['bar_reappearance'] === 'dont_show_welcomebar' && isset($_COOKIE[$cookie_name])) {
                return true;
            }

            // Check if the bar should only show on new visits (not refreshes/page changes)
            if ($settings['bar_reappearance'] === 'show_welcomebar_next_visit' &&
                isset($_COOKIE[$cookie_name]) &&
                $_COOKIE[$cookie_name] === 'shown' &&
                !empty($_SERVER['HTTP_REFERER']) &&
                strpos(
                    esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])),
                    isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : ''
                ) !== false) {
                return true;
            }
        }

        // 2. Schedule (Customize → Schedule): checked by NotificationX Pro
        // (#242, G-5.4), which overrides schedule_excludes(). Free alone
        // shows the bar whatever its saved schedule; the values are kept.
        if ( $this->schedule_excludes( $settings ) ) {
            return true;
        }

        // Country & user-role targeting are enforced globally for every type in
        // NotificationX\Core\Targeting (also hooked on nx_show_on_exclude).

        // If we've made it here, don't exclude the notification
        return $exclude;
    }

    /**
     * Whether the bar's schedule hides it right now.
     *
     * The hook point for NotificationX Pro (#242, G-5.4): Pro's mirror class
     * (NotificationXPro\Types\NotificationBar) overrides this with the
     * daily, weekly and custom checks, and answers `bar_schedule` on
     * `nx_pro_supports`. Free alone never hides a bar for its schedule.
     *
     * @param array    $settings Notification settings.
     * @param int|null $now      Current UTC timestamp (used by Pro's check).
     * @return bool True when the bar is outside its schedule.
     */
    public function schedule_excludes( $settings, $now = null ) {
        return false;
    }

    public static function restResponse($params) {
         if (empty($params['inputValue'])) {
            return [];
        }
        return array_values(GlobalFields::get_instance()->normalize_fields(Helper::nx_get_all_country($params['inputValue'])));
    }


    /**
     * Runs when modules is enabled.
     *
     * @return void
     */
    public function init() {
        parent::init();
        $this->title = __('Notification Bar', 'notificationx');
    }


}

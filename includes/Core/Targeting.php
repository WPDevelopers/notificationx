<?php
/**
 * Targeting
 *
 * Country- and user-role-based targeting for ALL notification types.
 *
 * This class registers the Targeting section (Country Targeting, Set Target
 * Audience) on the shared `nx_customize_fields` schema, so every type shows
 * it, locked without NotificationX Pro. Applying it is a Pro feature (#242,
 * G-2): Pro's Targeting class extends this one (free's
 * Targeting::get_instance() returns it through GetInstance), enforces the
 * fields on `nx_show_on_exclude` and looks the visitor's country up. Without
 * Pro the saved values are kept but not used, so the notification shows to
 * everyone. With a Pro that does not apply it (an older Pro), a
 * notification that carries a restriction is not shown at all (fail
 * closed). Keep this class, add_targeting_fields() and restResponse(): Pro
 * builds on them.
 *
 * @package NotificationX\Core
 */

namespace NotificationX\Core;

use NotificationX\Admin\InfoTooltipManager;
use NotificationX\Extensions\GlobalFields;
use NotificationX\GetInstance;

/**
 * @method static Targeting get_instance($args = null)
 */
class Targeting {
    /**
     * Instance of Targeting
     *
     * @var Targeting
     */
    use GetInstance;

    /**
     * Initially Invoked when initialized.
     */
    public function __construct() {
        add_filter('nx_customize_fields', [$this, 'add_targeting_fields'], 20);
        add_filter('nx_show_on_exclude', [$this, 'exclude_restricted_without_pro_targeting'], 10, 2);
    }

    /**
     * Fail closed with a Pro that does not apply targeting (an older Pro: it
     * does not answer `targeting` on nx_pro_supports). Such a Pro cannot
     * check a saved country or user-role restriction, so a notification that
     * carries one is not shown at all rather than shown to everyone. Saved
     * values are kept and apply again once Pro is updated. Free alone and a
     * Pro that applies targeting are not affected: free alone ignores the
     * restriction (the section is locked), and Pro checks it itself.
     *
     * @param bool  $exclude  Current exclusion status.
     * @param array $settings Notification settings.
     * @return bool True if the notification should be excluded.
     */
    public function exclude_restricted_without_pro_targeting($exclude, $settings) {
        if ($exclude || !is_array($settings)) {
            return $exclude;
        }
        if (!\NotificationX\NotificationX::is_pro() || \NotificationX\Admin\Admin::pro_supports('targeting')) {
            return $exclude;
        }
        return self::has_restriction($settings) ? true : $exclude;
    }

    /**
     * Whether the settings carry a country or user-role restriction: a
     * country list without "All", or a role list without "Show for All Users".
     *
     * @param array $settings Notification settings.
     * @return bool
     */
    public static function has_restriction($settings) {
        if (!empty($settings['country_targeting']) && is_array($settings['country_targeting'])) {
            // The better-select stores {value,label} objects; older or imported
            // settings may hold plain strings. Like Pro's check, a non-empty
            // list without "All" is a restriction, even if no entry is usable.
            $countries = array_column($settings['country_targeting'], 'value');
            if (empty($countries)) {
                $countries = array_filter($settings['country_targeting'], 'is_string');
            }
            $countries = array_map('strtoupper', array_filter($countries, 'is_string'));
            if (!in_array('ALL', $countries, true)) {
                return true;
            }
        }
        // A role list saved as a single string (an import) counts too, as in Pro.
        $roles = !empty($settings['targeting_user_roles']) ? (array) $settings['targeting_user_roles'] : [];
        if (!empty($roles) && !in_array('all_users', $roles, true)) {
            return true;
        }
        return false;
    }

    /**
     * Get all WordPress roles dynamically.
     *
     * @return array
     */
    public function get_roles() {
        return wp_roles()->role_names;
    }

    /**
     * Inject the "Targeting" section (country + user role) into the shared
     * field schema so it appears for every notification type.
     *
     * @param array $fields Field schema.
     * @return array
     */
    public function add_targeting_fields($fields) {
        // Safety: if some extension already registered the section, don't duplicate.
        if (isset($fields['targeting'])) {
            return $fields;
        }

        // Decision D5 (#242, G-2), kept in its own commit so it can change:
        // with a Pro that does not apply targeting (an older Pro: it does not
        // answer `targeting` on nx_pro_supports), the section is not shown,
        // because nothing would apply it; a notification with a saved
        // restriction is then not shown at all (fail closed, see
        // exclude_restricted_without_pro_targeting()). Saved values are kept
        // and apply again once Pro is updated.
        if (\NotificationX\NotificationX::is_pro() && !\NotificationX\Admin\Admin::pro_supports('targeting')) {
            return $fields;
        }

        $wp_roles = $this->get_roles();

        // Show the Targeting section for every notification type. The two
        // "special" sources (GDPR + Exit Intent) are excluded, mirroring the
        // core `appearance` section rule — a section without any rule is not
        // rendered by the QuickBuilder form engine.
        $targeting_rules = Rules::logicalRule([
            Rules::is('source', 'gdpr_notification', true),
            Rules::is('source', 'exit_intent_custom', true),
        ], 'and');

        $fields['targeting'] = [
            'label'    => __('Targeting', 'notificationx'),
            'name'     => 'targeting',
            'type'     => 'section',
            'id'       => 'targeting',
            'classes'  => 'nx-targeting',
            'priority' => 100,
            'info'     => InfoTooltipManager::get_instance()->render('targeting'),
            'rules'    => $targeting_rules,
            'fields'   => [],
        ];

        // Country Targeting
        $fields['targeting']['fields']['country_targeting'] = [
            'label'    => __('Country Targeting', 'notificationx'),
            'name'     => 'country_targeting',
            'type'     => 'better-select',
            'priority' => 10,
            'is_pro'   => true,
            'multiple' => true,
            'values'   => ['label' => "All Country", 'value' => 'all'],
            'option'   => GlobalFields::get_instance()->normalize_fields(Helper::nx_get_all_country()),
            'ajax'     => [
                'api'  => "/notificationx/v1/get-data",
                'data' => [
                    'type'   => "@type",
                    'source' => "@source",
                    'field'  => "country_targeting",
                ],
            ],
            'info'     => InfoTooltipManager::get_instance()->render('targeting'),
        ];

        // User Role Targeting. Includes a "guest" option so logged-out visitors
        // can be TARGETED (not just excluded); Pro's enforcement honors 'guest'.
        $wp_roles_with_default = array_merge(
            [
                'all_users' => __('Show for All Users', 'notificationx'),
                'guest'     => __('Logged-out Visitors (Guests)', 'notificationx'),
            ],
            is_array($wp_roles) ? $wp_roles : []
        );
        $fields['targeting']['fields']['targeting_user_roles'] = [
            'label'    => __('Set Target Audience', 'notificationx'),
            'name'     => 'targeting_user_roles',
            'type'     => 'select',
            'priority' => 20,
            'is_pro'   => true,
            'default'  => ['all_users'],
            'options'  => GlobalFields::get_instance()->normalize_fields($wp_roles_with_default),
            'multiple' => true,
            'info'     => InfoTooltipManager::get_instance()->render('targeting'),
        ];

        return $fields;
    }

    /**
     * REST handler that powers the country-search AJAX for the
     * country_targeting field (routed by field, for every type).
     *
     * @param array $params Request params.
     * @return array
     */
    public static function restResponse($params) {
        if (empty($params['inputValue'])) {
            return [];
        }
        return array_values(GlobalFields::get_instance()->normalize_fields(Helper::nx_get_all_country($params['inputValue'])));
    }
}

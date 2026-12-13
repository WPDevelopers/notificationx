<?php

namespace NotificationX\Core;


/**
 * NotificationX capability runtime: administrators hold the four
 * NotificationX capabilities, and each edit / analytics capability also grants
 * read_notificationx. Free runs it with fixed_cap_map(); choosing which other
 * roles hold the capabilities is a NotificationX Pro feature (#242, G-6).
 */
class WPDRoleManagement {
    /**
     *  [
     *      'read_notificationx' => [
     *          'roles' => ['administrator'],
     *          'map'   => [],
     *      ],
     *      'edit_notificationx' => [
     *          'roles' => ['administrator'],
     *          'map'   => ['read_notificationx'],
     *      ],
     *      'edit_notificationx_settings' => [
     *          'roles' => ['administrator'],
     *          'map'   => ['read_notificationx'],
     *      ],
     *      'read_notificationx_analytics' => [
     *          'roles' => ['administrator'],
     *          'map'   => ['read_notificationx'],
     *      ],
     *  ];
     *
     * @var array
     */
    public $cap_roles = [];

    /**
     * The capability map free runs with (#242, G-6): the four NotificationX
     * capabilities, each held by administrators, and the dependency map (each
     * edit / analytics capability also grants read_notificationx). No setting
     * changes it. allow_admin() and map_meta_cap() use only the capability
     * names and the dependency map, never the role lists.
     *
     * Which other roles hold the capabilities is stored in the WordPress roles
     * themselves; choosing them (Settings → Advanced → Role Management) is a
     * NotificationX Pro feature.
     *
     * @return array
     */
    public static function fixed_cap_map() {
        return [
            'read_notificationx'           => [
                'roles' => [ 'administrator' ],
                'map'   => [],
            ],
            'edit_notificationx'           => [
                'roles' => [ 'administrator' ],
                'map'   => [ 'read_notificationx' ],
            ],
            'edit_notificationx_settings'  => [
                'roles' => [ 'administrator' ],
                'map'   => [ 'read_notificationx' ],
            ],
            'read_notificationx_analytics' => [
                'roles' => [ 'administrator' ],
                'map'   => [ 'read_notificationx' ],
            ],
        ];
    }

    /**
     * Initial Invoked
     */
    public function __construct($cap_roles){
        $this->cap_roles = $cap_roles;
        add_filter('user_has_cap', array($this, 'allow_admin'), 10, 4);
        add_filter('map_meta_cap', array($this, 'map_meta_cap'), 10, 4);
    }

    // Writing the chosen roles into the WordPress roles (on `wpd_add_cap`) is
    // NotificationX Pro's (#242, G-6): see Pro's Core\RoleManagement.

    /**
     * Enable caps based on passed cap_roles.
     *
     *
     * @return array
     */
    public function allow_admin($allcaps, $caps, $args, $user) {
        foreach ($this->cap_roles as $cap => $_role) {
            // admin has all caps.
            if(!empty($allcaps['administrator'])){
                $allcaps[$cap] = true;
            }
            // if user has cap then also add the mapped(dependency) cap.
            elseif(!empty($allcaps[$cap]) && !empty($_role['map']) && is_array($_role['map'])){
                foreach ($_role['map'] as $key => $map) {
                    if(in_array($map, $caps)){
                        $allcaps[$map] = true;
                    }
                }
            }
        }
        return $allcaps;
    }

    /**
     * Add additional cap for specified cap, based on passed cap_roles.
     *
     *
     * @return array
     */
    public function map_meta_cap($caps, $cap, $user_id, $args) {
        foreach ($this->cap_roles as $_cap => $_role) {
            if($cap == $_cap && !empty($_role['map']) && is_array($_role['map'])){
                foreach ($_role['map'] as $key => $cap) {
                    $caps[] = $cap;
                }
            }
        }
        return $caps;
    }

}

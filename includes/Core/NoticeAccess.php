<?php

namespace NotificationX\Core;

use NotificationX\Extensions\ExitIntent\ExitIntentNotification;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\NotificationX;

/**
 * Checks the notification IDs a public request names (the `notice` and
 * `analytics` REST routes) against each notification's own settings.
 *
 * An ID is kept only when its notification exists, is enabled, is published
 * (its scheduled time has come), can be rendered, and matches the visitor's
 * country rules. A notification with page or login rules is kept on `notice`
 * only when the request's signed ID list (`nx_token`, see AudienceToken)
 * covers it, because a REST request can't check those rules itself. IDs are
 * only ever removed, never added, so a missing or empty token never makes a
 * request get more than it asked for.
 */
class NoticeAccess {

    /**
     * IDs from a request that may be served.
     *
     * @param array       $ids        Requested IDs.
     * @param string|null $token      Signed ID list from the request.
     * @param bool        $need_token Whether notifications with page or login
     *                                rules need the token (`notice`), or not
     *                                (`analytics`).
     * @return int[] The requested IDs that passed, in no particular order.
     */
    public static function allowed_ids( $ids, $token = null, $need_token = true ) {
        $ids = array_values( array_unique( array_filter( array_map( 'absint', array_filter( (array) $ids, 'is_scalar' ) ) ) ) );
        if ( empty( $ids ) ) {
            return [];
        }
        $covered = $need_token ? AudienceToken::allowed_ids( $token ) : null;
        $allowed = [];
        foreach ( PostType::get_instance()->get_posts_by_ids( $ids ) as $settings ) {
            $nx_id = absint( $settings['nx_id'] ?? 0 );
            if ( ! in_array( $nx_id, $ids, true ) || ! self::passes( $settings ) ) {
                continue;
            }
            if ( $need_token && self::is_targeted( $settings ) && ! ( is_array( $covered ) && in_array( $nx_id, $covered, true ) ) ) {
                continue;
            }
            $allowed[] = $nx_id;
        }
        return $allowed;
    }

    /**
     * The `notice` request parameters with every ID group reduced to the IDs
     * that may be served.
     *
     * @param array  $params Request parameters.
     * @param string $token  Signed ID list from the request.
     * @return array
     */
    public static function filter_request( $params, $token ) {
        $requested = [];
        foreach ( AudienceToken::GROUPS as $group ) {
            $params[ $group ] = isset( $params[ $group ] ) ? NotificationX::get_instance()->normalize_multiple_value( $params[ $group ] ) : [];
            $requested        = array_merge( $requested, $params[ $group ] );
        }
        $allowed = self::allowed_ids( $requested, $token );
        foreach ( AudienceToken::GROUPS as $group ) {
            $kept = [];
            foreach ( $params[ $group ] as $id ) {
                if ( is_scalar( $id ) && in_array( absint( $id ), $allowed, true ) ) {
                    $kept[] = absint( $id );
                }
            }
            $params[ $group ] = array_values( array_unique( $kept ) );
        }
        return $params;
    }

    /**
     * Whether a notification may be served to this request by its own
     * settings: enabled, published, renderable, and the country rules match.
     *
     * @param array $settings Notification settings (PostType::get_posts()).
     * @return bool
     */
    public static function passes( $settings ) {
        if ( empty( $settings['enabled'] ) ) {
            return false;
        }
        if ( ! empty( $settings['updated_at'] ) && (string) $settings['updated_at'] > Helper::mysql_time() ) {
            return false;
        }
        $source = $settings['source'] ?? '';
        if ( ! ExtensionFactory::get_instance()->has_source( $source ) ) {
            return false;
        }
        if ( ! NotificationX::is_pro() ) {
            $ext = ExtensionFactory::get_instance()->get( $source );
            if ( $ext && $ext->is_pro ) {
                return false;
            }
        }
        if ( NotificationX::is_type_unrenderable( $settings['type'] ?? '' ) || NotificationX::is_theme_unrenderable( $settings ) ) {
            return false;
        }
        if ( ExitIntentNotification::is_past_end( $settings ) ) {
            return false;
        }
        return ! Targeting::get_instance()->country_excluded( $settings );
    }

    /**
     * Whether a notification has page or login rules, which only the page
     * render can check.
     *
     * @param array $settings Notification settings.
     * @return bool
     */
    public static function is_targeted( $settings ) {
        $show_on = $settings['show_on'] ?? 'everywhere';
        if ( '' !== (string) $show_on && 'everywhere' !== $show_on ) {
            return true;
        }
        if ( in_array( $settings['show_on_display'] ?? '', [ 'logged_in_user', 'logged_out_user' ], true ) ) {
            return true;
        }
        $roles = $settings['targeting_user_roles'] ?? [];
        return ! empty( $roles ) && is_array( $roles ) && ! in_array( 'all_users', $roles, true );
    }
}

<?php

namespace NotificationX\Core;

use NotificationX\Extensions\ExitIntent\ExitIntentNotification;
use NotificationX\Extensions\ExtensionFactory;
use NotificationX\NotificationX;
use NotificationX\Types\NotificationBar;

/**
 * Checks the notification IDs a public request names (the `notice` and
 * `analytics` REST routes) against each notification's own settings.
 *
 * An ID is kept only when its notification exists, is enabled, is published
 * (its scheduled time has come), is inside its schedule, can be rendered, and
 * matches the visitor's country rules. A notification with page or login rules is kept on `notice`
 * only when the request's signed ID list (`nx_token`, see AudienceToken)
 * covers it and was made after those rules last changed, because a REST
 * request can't check those rules itself. IDs are
 * only ever removed, never added, so a missing or empty token never makes a
 * request get more than it asked for.
 */
class NoticeAccess {

    /**
     * Setting that records when the page or login rules last changed.
     */
    const CHANGED_AT = 'nx_rules_changed_at';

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
        $issued  = $need_token ? (int) AudienceToken::issued_at( $token ) : 0;
        $allowed = [];
        foreach ( PostType::get_instance()->get_posts_by_ids( $ids ) as $settings ) {
            $nx_id = absint( $settings['nx_id'] ?? 0 );
            if ( ! in_array( $nx_id, $ids, true ) || ! self::passes( $settings ) ) {
                continue;
            }
            if ( $need_token && self::is_targeted( $settings ) && ! self::covers( $covered, $issued, $nx_id, $settings ) ) {
                continue;
            }
            $allowed[] = $nx_id;
        }
        return $allowed;
    }

    /**
     * Whether a token's IDs include a notification, and the token was made
     * after the notification's page or login rules last changed.
     *
     * @param array|null $covered  IDs from the token.
     * @param int        $issued   Time the token was made.
     * @param int        $nx_id    Notification ID.
     * @param array      $settings Notification settings.
     * @return bool
     */
    protected static function covers( $covered, $issued, $nx_id, $settings ) {
        if ( ! is_array( $covered ) || ! in_array( $nx_id, $covered, true ) ) {
            return false;
        }
        $changed = absint( $settings[ self::CHANGED_AT ] ?? 0 );
        return ! $changed || $issued > $changed;
    }

    /**
     * Records when a notification's page or login rules change on save
     * (`nx_save_post`), so tokens made before then stop covering it.
     *
     * @param array $post  Row about to be saved.
     * @param array $data  Submitted settings.
     * @param int   $nx_id Notification ID (0 for a new one).
     * @return array
     */
    public static function mark_rules_change( $post, $data, $nx_id ) {
        if ( empty( $nx_id ) || ! is_array( $post ) || ! isset( $post['data'] ) || ! is_array( $post['data'] ) ) {
            return $post;
        }
        $old = PostType::get_instance()->get_post( $nx_id );
        if ( ! is_array( $old ) ) {
            return $post;
        }
        $changed = absint( $old[ self::CHANGED_AT ] ?? 0 );
        if ( self::rules_fingerprint( $old ) !== self::rules_fingerprint( $post['data'] ) ) {
            $changed = time();
        }
        if ( $changed ) {
            $post['data'][ self::CHANGED_AT ] = $changed;
        }
        return $post;
    }

    /**
     * The page and login rules of a notification, as one comparable string.
     *
     * @param array $settings Notification settings.
     * @return string
     */
    protected static function rules_fingerprint( $settings ) {
        $rules = [];
        foreach ( [ 'show_on', 'all_locations', 'custom_ids', 'taxonomy_ids', 'show_on_display', 'targeting_user_roles' ] as $key ) {
            $value = $settings[ $key ] ?? null;
            if ( is_array( $value ) ) {
                $value = array_map( 'strval', array_values( wp_list_pluck( array_map( function ( $v ) {
                    return is_array( $v ) ? $v : [ 'value' => $v ];
                }, $value ), 'value' ) ) );
                sort( $value );
            } elseif ( null !== $value ) {
                $value = (string) $value;
            }
            $rules[ $key ] = ( '' === $value || [] === $value ) ? null : $value;
        }
        return (string) wp_json_encode( $rules );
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
        if ( ExitIntentNotification::is_past_end( $settings ) || NotificationBar::get_instance()->outside_schedule( $settings ) ) {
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

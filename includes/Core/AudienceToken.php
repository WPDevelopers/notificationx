<?php

namespace NotificationX\Core;

/**
 * A signed list of the notifications one page render chose for a visitor.
 *
 * The page render decides which notifications a visitor gets, with the page's
 * own context (location rules, login state, filters). The front end then sends
 * those IDs back to the REST endpoints. This class signs the list at render
 * time, so an endpoint can check that an ID it receives is one the page was
 * given, without running the targeting rules again in a REST request that
 * doesn't have the page's context.
 *
 * The token holds the sorted ID list and an HMAC over it. It names no user
 * or session: visitors of the same page get the same token, so full-page
 * caches keep working. It does not expire; rotating the site's salts makes
 * older tokens invalid until pages are rendered again.
 */
class AudienceToken {

    /**
     * The ID groups FrontEnd::get_notifications_ids() returns (plus `shortcode`,
     * which Pro adds through a filter). Other keys are not ID lists.
     */
    const GROUPS = [ 'global', 'active', 'pressbar', 'gdpr', 'popup', 'exit_intent', 'shortcode' ];

    /**
     * Token for a set of notification IDs.
     *
     * @param array $groups get_notifications_ids() output, or any array with
     *                      those group keys.
     * @return string Token, or '' when there are no IDs.
     */
    public static function create( $groups ) {
        $ids = self::collect_ids( $groups );
        if ( empty( $ids ) ) {
            return '';
        }

        $payload = self::base64url_encode( wp_json_encode( $ids ) );

        return $payload . '.' . hash_hmac( 'sha256', $payload, self::key() );
    }

    /**
     * The IDs a token covers.
     *
     * @param string $token Token from create().
     * @return array|null IDs, or null when the token is missing, malformed or
     *                    not signed by this site.
     */
    public static function allowed_ids( $token ) {
        if ( ! is_string( $token ) || '' === $token || substr_count( $token, '.' ) !== 1 ) {
            return null;
        }

        list( $payload, $signature ) = explode( '.', $token );
        if ( '' === $payload || '' === $signature ) {
            return null;
        }

        $expected = hash_hmac( 'sha256', $payload, self::key() );
        if ( ! hash_equals( $expected, $signature ) ) {
            return null;
        }

        $ids = json_decode( self::base64url_decode( $payload ), true );
        if ( ! is_array( $ids ) ) {
            return null;
        }

        return array_map( 'absint', $ids );
    }

    /**
     * Whether a token covers one notification.
     *
     * @param string $token Token from the request.
     * @param int    $nx_id Notification ID.
     * @return bool
     */
    public static function permits( $token, $nx_id ) {
        $allowed = self::allowed_ids( $token );

        return is_array( $allowed ) && in_array( absint( $nx_id ), $allowed, true );
    }

    /**
     * All group IDs as one sorted list without duplicates, so the same set of
     * notifications always gives the same token.
     *
     * @param array $groups ID groups.
     * @return array
     */
    protected static function collect_ids( $groups ) {
        if ( ! is_array( $groups ) ) {
            return [];
        }

        $ids = [];
        foreach ( self::GROUPS as $group ) {
            if ( empty( $groups[ $group ] ) || ! is_array( $groups[ $group ] ) ) {
                continue;
            }
            foreach ( $groups[ $group ] as $id ) {
                if ( is_scalar( $id ) && absint( $id ) ) {
                    $ids[] = absint( $id );
                }
            }
        }

        $ids = array_values( array_unique( $ids ) );
        sort( $ids, SORT_NUMERIC );

        return $ids;
    }

    /**
     * Signing key, derived from the site's nonce salt so it is used only for
     * these tokens.
     *
     * @return string
     */
    protected static function key() {
        return hash_hmac( 'sha256', 'notificationx-audience-token-v1', wp_salt( 'nonce' ) );
    }

    /**
     * @param string $data Data.
     * @return string
     */
    protected static function base64url_encode( $data ) {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }

    /**
     * @param string $data Data.
     * @return string
     */
    protected static function base64url_decode( $data ) {
        return (string) base64_decode( strtr( $data, '-_', '+/' ), true );
    }
}

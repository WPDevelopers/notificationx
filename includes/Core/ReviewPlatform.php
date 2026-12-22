<?php
/**
 * The review platform line ("on Google") on review cards.
 *
 * @package NotificationX\Core
 */

namespace NotificationX\Core;

use NotificationX\GetInstance;

/**
 * The `review_platform` notification setting and its server-side guard.
 *
 * A review notification can add a short line such as "on Google" to its card,
 * away from the stars. The builder offers each platform only to the source its
 * reviews come from. The default, `none`, adds nothing: notifications saved
 * before the setting existed have no key, normalize_post() fills `none`, and
 * their cards don't change.
 *
 * normalize() removes the value from everything the frontend receives unless
 * the platform is known and offered to the notification's source. The
 * frontend checks the same pair again and prints only its own platform names,
 * never the saved value.
 *
 * @method static ReviewPlatform get_instance($args = null)
 */
class ReviewPlatform {
    /**
     * Instance of ReviewPlatform
     *
     * @var ReviewPlatform
     */
    use GetInstance;

    /**
     * The setting's name in the notification data.
     */
    const FIELD = 'review_platform';

    /**
     * The value that adds no line.
     */
    const NONE = 'none';

    /**
     * Each platform: its name (a brand name, not translated) and the sources
     * that offer it. Must match REVIEW_PLATFORMS in the frontend
     * (themes/helpers/ReviewPlatform.tsx).
     */
    const PLATFORMS = [
        'wordpress_org' => [
            'name'    => 'WordPress.org',
            'sources' => [ 'wp_reviews' ],
        ],
        'google'        => [
            'name'    => 'Google',
            'sources' => [ 'google_reviews' ],
        ],
    ];

    /**
     * Registers the guard.
     */
    public function __construct() {
        // Before FrontEnd::filtered_post() (9999), on every settings array the frontend receives.
        add_filter( 'nx_filtered_post', [ $this, 'filtered_post' ], 10, 2 );
        // The builder previews don't pass nx_filtered_post; each source's preview filter does.
        foreach ( self::sources() as $source ) {
            add_filter( "nx_preview_settings_{$source}", [ __CLASS__, 'normalize' ] );
        }
    }

    /**
     * The sources that offer at least one platform.
     *
     * @return string[]
     */
    public static function sources() {
        $sources = [];
        foreach ( self::PLATFORMS as $platform ) {
            foreach ( $platform['sources'] as $source ) {
                if ( ! in_array( $source, $sources, true ) ) {
                    $sources[] = $source;
                }
            }
        }
        return $sources;
    }

    /**
     * Whether a source offers a platform.
     *
     * @param mixed $platform The saved `review_platform` value.
     * @param mixed $source   The saved `source` value.
     * @return bool
     */
    public static function is_allowed( $platform, $source ) {
        return is_string( $platform )
            && is_string( $source )
            && isset( self::PLATFORMS[ $platform ] )
            && in_array( $source, self::PLATFORMS[ $platform ]['sources'], true );
    }

    /**
     * The builder select's options: None for every source, then each
     * platform for the sources that offer it.
     *
     * @return array
     */
    public static function field_options() {
        $options = [
            self::NONE => [
                'value' => self::NONE,
                'label' => __( 'None', 'notificationx' ),
            ],
        ];
        foreach ( self::PLATFORMS as $id => $platform ) {
            $options[ $id ] = [
                'value' => $id,
                'label' => $platform['name'],
                'rules' => Rules::includes( 'source', $platform['sources'] ),
            ];
        }
        return $options;
    }

    /**
     * Keeps `review_platform` only when the platform is offered to the
     * notification's source; otherwise removes it, so the card has no line.
     *
     * @param mixed $settings A notification's settings.
     * @return mixed The settings, without `review_platform` unless it applies.
     */
    public static function normalize( $settings ) {
        if ( ! is_array( $settings ) || ! array_key_exists( self::FIELD, $settings ) ) {
            return $settings;
        }

        $source = isset( $settings['source'] ) ? $settings['source'] : null;
        if ( self::is_allowed( $settings[ self::FIELD ], $source ) ) {
            return $settings;
        }

        unset( $settings[ self::FIELD ] );
        return $settings;
    }

    /**
     * `nx_filtered_post`: the guard for the frontend, cross-domain notices and shortcodes.
     *
     * @param mixed $post   The notification's settings.
     * @param mixed $params The request parameters.
     * @return mixed
     */
    public function filtered_post( $post, $params = null ) {
        return self::normalize( $post );
    }
}

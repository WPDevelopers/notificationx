<?php
/**
 * Sanitise notification settings for users without unfiltered_html.
 *
 * @package NotificationX\Core
 */

namespace NotificationX\Core;

use NotificationX\GetInstance;
use NotificationX\NotificationX;

/**
 * Notification settings are stored as the builder sends them, and several of
 * them are shown as HTML, used as links or added to the page's CSS. WordPress
 * lets only users with the `unfiltered_html` capability store raw markup, so
 * PostType::save_post() passes the settings of every other logged-in user
 * through sanitize_settings() before they are stored:
 *
 * - text that contains markup keeps only the HTML allowed in post content
 *   (wp_kses_post(), plus iframes whose source uses an allowed URL scheme);
 * - link fields keep only URLs whose scheme is in wp_allowed_protocols();
 * - custom CSS loses every `<`;
 * - GDPR cookie scripts are removed;
 * - colour values lose `{ } ; < >`;
 * - the title loses its tags.
 *
 * Saves without a logged-in user (cron, WP-CLI) are left as they are: every
 * route that reaches save_post() needs a logged-in user with the NotificationX
 * capability. Values already stored are not cleaned; FrontEnd::filtered_post()
 * also runs clean_url() on the link settings the browser receives, for everyone.
 *
 * @method static SettingsSanitizer get_instance($args = null)
 */
class SettingsSanitizer {
    /**
     * Instance of SettingsSanitizer
     *
     * @var SettingsSanitizer
     */
    use GetInstance;

    /**
     * Keys holding a link, at any depth (e.g. `custom_contents[].link`).
     */
    const URL_KEYS = array(
        'button_url',
        'popup_button_url',
        'exit_intent_button_url',
        'link',
        'custom_url',
        'gdpr_cookies_policy_link_url',
        'preference_google_Link_url',
        'exit_intent_t4_video_url',
        'exit_intent_image_url',
        'image_url',
    );

    /**
     * Keys holding CSS that is added to the page.
     */
    const CSS_KEYS = array( 'add_custom_css' );

    /**
     * Keys holding code the front end runs, at any depth (GDPR cookie lists).
     */
    const CODE_KEYS = array( 'script_url_pattern' );

    /**
     * Builder field types holding a colour.
     */
    const COLOR_FIELD_TYPES = array( 'colorpicker', 'gradientpicker' );

    /**
     * The rules, filterable so add-ons can name their own keys.
     *
     * @var array|null
     */
    protected $rules = null;

    /**
     * Whether the current save must be sanitised: a logged-in user without
     * `unfiltered_html`.
     *
     * @return bool
     */
    public function should_sanitize() {
        return get_current_user_id() > 0 && ! current_user_can( 'unfiltered_html' );
    }

    /**
     * Sanitise a notification's settings for the current user.
     *
     * @param array $data Settings as sent by the builder, REST or MCP.
     * @return array
     */
    public function sanitize_settings( $data ) {
        if ( ! is_array( $data ) || ! $this->should_sanitize() ) {
            return $data;
        }
        // Read the filtered rules once per save.
        $this->rules = null;

        if ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
            $data['title'] = $this->clean_title( $data['title'] );
        }

        $color_keys = $this->color_keys();
        foreach ( $data as $key => $value ) {
            if ( 'title' === $key ) {
                continue;
            }
            if ( is_string( $value ) && ( in_array( (string) $key, $color_keys, true ) || $this->is_color_key( $key ) ) ) {
                $data[ $key ] = $this->clean_color( $value );
                continue;
            }
            $data[ $key ] = $this->clean_value( $key, $value );
        }
        return $data;
    }

    /**
     * Sanitise one value by its key, recursing into rows and groups.
     *
     * @param string|int $key   The value's key.
     * @param mixed      $value The value.
     * @return mixed
     */
    public function clean_value( $key, $value ) {
        $rules = $this->get_rules();
        $key   = (string) $key;

        if ( is_object( $value ) ) {
            $value = get_object_vars( $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $child_key => $child ) {
                $value[ $child_key ] = $this->clean_value( $child_key, $child );
            }
            // A link key holding a list or an object: see clean_url().
            if ( in_array( $key, $rules['url'], true ) ) {
                $value = self::clean_url( $value );
            }
            return $value;
        }
        if ( ! is_string( $value ) ) {
            return $value;
        }

        if ( in_array( $key, $rules['code'], true ) ) {
            return '';
        }
        if ( in_array( $key, $rules['css'], true ) ) {
            return str_replace( '<', '', $value );
        }

        $value = $this->clean_html( $value );
        if ( in_array( $key, $rules['url'], true ) ) {
            $value = self::clean_url( $value );
        }
        return $value;
    }

    /**
     * Keep only the HTML allowed in post content, plus iframes. Text in which
     * no `<` starts a tag (followed by a letter, `/`, `!` or `?`) is returned
     * as typed, so "Orders <$50" or "Tom & Jerry" are not changed.
     *
     * @param string $value Text to check.
     * @return string
     */
    public function clean_html( $value ) {
        if ( ! self::has_tag( $value ) ) {
            return $value;
        }
        return wp_kses( $value, $this->allowed_html() );
    }

    /**
     * Whether a `<` in the text can start markup.
     *
     * @param string $value Text to check.
     * @return bool
     */
    public static function has_tag( $value ) {
        return (bool) preg_match( '#<[a-zA-Z/!?]#', $value );
    }

    /**
     * Return the link when its URL scheme is in wp_allowed_protocols() or it
     * has none (relative, protocol-relative, `#`, `?` or a bare domain);
     * otherwise an empty string. The scheme is found the way browsers find
     * it: case-insensitive, after entities are decoded and control characters
     * and spaces are removed. The link itself is not rewritten.
     *
     * A list or object under a link key keeps its `url` child, checked the
     * same way (media fields store `{id, url}`); without one it becomes ''.
     *
     * @param mixed $url Link as stored.
     * @return mixed
     */
    public static function clean_url( $url ) {
        if ( is_object( $url ) ) {
            $url = get_object_vars( $url );
        }
        if ( is_array( $url ) ) {
            if ( array_key_exists( 'url', $url ) ) {
                $url['url'] = self::clean_url( $url['url'] );
                return $url;
            }
            return '';
        }
        if ( ! is_string( $url ) || '' === $url ) {
            return $url;
        }

        $probe = html_entity_decode( wp_kses_no_null( $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $probe = preg_replace( '/[\x00-\x20\x7F]+/', '', $probe );
        if ( '' === $probe || in_array( $probe[0], array( '/', '#', '?', '.' ), true ) ) {
            return $url;
        }
        if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $probe, $match ) ) {
            return in_array( strtolower( $match[1] ), wp_allowed_protocols(), true ) ? $url : '';
        }
        return $url;
    }

    /**
     * Remove the characters that would let a colour value add CSS rules.
     *
     * @param string $value Colour value.
     * @return string
     */
    public function clean_color( $value ) {
        return preg_replace( '/[{};<>]/', '', $value );
    }

    /**
     * Remove tags from a notification title.
     *
     * @param string $title Notification title.
     * @return string
     */
    public function clean_title( $title ) {
        if ( ! self::has_tag( $title ) ) {
            return $title;
        }
        return trim( wp_strip_all_tags( $title ) );
    }

    /**
     * Link keys, also used by the front-end link guard.
     *
     * @return array
     */
    public function url_keys() {
        $rules = $this->get_rules();
        return $rules['url'];
    }

    /**
     * HTML allowed for these users: post content plus iframes. wp_kses()
     * already limits `src` to the allowed URL schemes.
     *
     * @return array
     */
    public function allowed_html() {
        $allowed           = wp_kses_allowed_html( 'post' );
        $allowed['iframe'] = array(
            'src'             => true,
            'width'           => true,
            'height'          => true,
            'title'           => true,
            'frameborder'     => true,
            'allow'           => true,
            'allowfullscreen' => true,
            'referrerpolicy'  => true,
            'loading'         => true,
            'class'           => true,
            'style'           => true,
        );
        /**
         * HTML that users without unfiltered_html may store in notification settings.
         *
         * @param array $allowed wp_kses() allowed-HTML list.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        return apply_filters( 'nx_settings_allowed_html', $allowed );
    }

    /**
     * Keys of colour fields: builder fields of a colour type, plus any key
     * ending in `_color` (a field can be missing from the cached field list).
     *
     * @return array
     */
    protected function color_keys() {
        $keys   = array();
        $fields = NotificationX::get_instance()->get_field_names();
        if ( is_array( $fields ) ) {
            foreach ( $fields as $name => $field ) {
                if ( isset( $field['type'] ) && in_array( $field['type'], self::COLOR_FIELD_TYPES, true ) ) {
                    $keys[] = (string) $name;
                }
            }
        }
        return $keys;
    }

    /**
     * Whether a key is named like a colour setting.
     *
     * @param string $key Setting key.
     * @return bool
     */
    protected function is_color_key( $key ) {
        return (bool) preg_match( '/_colou?r$/', (string) $key );
    }

    /**
     * The key lists, filterable.
     *
     * @return array
     */
    public function get_rules() {
        if ( null === $this->rules ) {
            /**
             * Keys sanitised as links, CSS or code for users without unfiltered_html.
             *
             * @param array $rules `url`, `css` and `code` key lists.
             */
            $defaults = array(
                'url'  => self::URL_KEYS,
                'css'  => self::CSS_KEYS,
                'code' => self::CODE_KEYS,
            );
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
            $rules       = apply_filters( 'nx_settings_sanitize_rules', $defaults );
            $this->rules = array();
            foreach ( array( 'url', 'css', 'code' ) as $type ) {
                $this->rules[ $type ] = isset( $rules[ $type ] ) && is_array( $rules[ $type ] ) ? array_map( 'strval', $rules[ $type ] ) : array();
            }
        }
        return $this->rules;
    }
}

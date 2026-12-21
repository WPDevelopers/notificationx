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
 *   (wp_kses_post(), plus iframes from an allowlist of video hosts, https
 *   or protocol-relative);
 * - link fields keep only URLs whose scheme is in wp_allowed_protocols() or
 *   is a common app link scheme (save_url_schemes());
 * - custom CSS loses every `<`;
 * - GDPR cookie scripts are removed, unless an update sends back a script
 *   already stored at the same field path of the same notification;
 * - colour values lose `{ } ; < >`;
 * - the title loses its tags.
 *
 * Saves without a logged-in user (cron, WP-CLI) are left as they are: every
 * route that reaches save_post() needs a logged-in user with the NotificationX
 * capability. Values already stored are not cleaned; FrontEnd::filtered_post()
 * runs guard_url() on the link settings the browser receives, for everyone:
 * that check only removes blocked schemes, so administrators' app links stay.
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
     * URL schemes the front end never sends to the browser in a link
     * (filter `nx_blocked_url_schemes`).
     */
    const BLOCKED_URL_SCHEMES = array( 'javascript', 'vbscript', 'data', 'livescript', 'mocha' );

    /**
     * Blocked schemes the `nx_blocked_url_schemes` filter cannot remove.
     */
    const ALWAYS_BLOCKED_URL_SCHEMES = array( 'javascript', 'vbscript', 'data' );

    /**
     * Video hosts users without unfiltered_html may embed in an iframe
     * (filter `nx_allowed_iframe_hosts`).
     */
    const IFRAME_HOSTS = array( 'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com', 'player.vimeo.com' );

    /**
     * App link schemes users without unfiltered_html may save, on top of
     * wp_allowed_protocols() (filter `nx_allowed_app_url_schemes`).
     */
    const APP_URL_SCHEMES = array( 'whatsapp', 'viber', 'tg', 'skype', 'fb-messenger' );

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
     * Stored code values of the notification being updated, by field path.
     *
     * @var array
     */
    protected $stored_code = array();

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
     * Code fields (GDPR cookie scripts) are emptied, except that on an update
     * a script identical to one already stored at the same field path of the
     * same notification is kept (rows are matched by content, not position).
     * Every other field is cleaned on every save. Values stored before this
     * check are not cleaned.
     *
     * @param array      $data   Settings as sent by the builder, REST or MCP.
     * @param array|null $stored The notification's stored settings (raw row)
     *                           on an update; null on a create.
     * @return array
     */
    public function sanitize_settings( $data, $stored = null ) {
        if ( ! is_array( $data ) || ! $this->should_sanitize() ) {
            return $data;
        }
        // Read the filtered rules once per save.
        $this->rules       = null;
        $this->stored_code = array();
        try {
            return $this->sanitize_settings_with( $data, $stored );
        } finally {
            $this->stored_code = array();
        }
    }

    /**
     * The body of sanitize_settings(), with the stored code index filled.
     *
     * @param array      $data   Settings.
     * @param array|null $stored Stored settings or null.
     * @return array
     */
    protected function sanitize_settings_with( $data, $stored ) {
        if ( is_array( $stored ) ) {
            foreach ( $stored as $key => $value ) {
                $this->collect_stored_code( (string) $key, $value, self::child_path( '', (string) $key ) );
            }
        }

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
            $data[ $key ] = $this->clean_value( $key, $value, self::child_path( '', (string) $key ) );
        }
        return $data;
    }

    /**
     * Path of a child value: `[*]` for list items, `.` plus the hex-encoded
     * key otherwise, so no key can spell another path.
     *
     * @param string     $path      Parent path ('' at the top).
     * @param string|int $child_key Child key.
     * @return string
     */
    protected static function child_path( $path, $child_key ) {
        return is_int( $child_key ) ? $path . '[*]' : $path . '.' . bin2hex( (string) $child_key );
    }

    /**
     * Remember the stored code values (GDPR cookie scripts) by field path.
     *
     * @param string $key   Value's key.
     * @param mixed  $value Stored value.
     * @param string $path  Field path.
     * @return void
     */
    protected function collect_stored_code( $key, $value, $path ) {
        if ( is_object( $value ) ) {
            $value = get_object_vars( $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $child_key => $child ) {
                $this->collect_stored_code( (string) $child_key, $child, self::child_path( $path, $child_key ) );
            }
            return;
        }
        $rules = $this->get_rules();
        if ( is_string( $value ) && '' !== $value && in_array( $key, $rules['code'], true ) ) {
            $this->stored_code[ $path ][] = $value;
        }
    }

    /**
     * Sanitise one value by its key, recursing into rows and groups.
     *
     * @param string|int  $key   The value's key.
     * @param mixed       $value The value.
     * @param string|null $path  The value's field path (defaults to the key).
     * @return mixed
     */
    public function clean_value( $key, $value, $path = null ) {
        $rules = $this->get_rules();
        $key   = (string) $key;
        $path  = null === $path ? self::child_path( '', $key ) : (string) $path;

        if ( is_object( $value ) ) {
            $value = get_object_vars( $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $child_key => $child ) {
                $value[ $child_key ] = $this->clean_value( $child_key, $child, self::child_path( $path, $child_key ) );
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
            $kept = isset( $this->stored_code[ $path ] ) && in_array( $value, $this->stored_code[ $path ], true );
            return $kept ? $value : '';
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
     * Keep only the HTML allowed in post content, plus iframes from the video
     * host allowlist (see iframe_allowed()). Text in which no `<` starts a
     * tag (followed by a letter, `/`, `!` or `?`) is returned as typed, so
     * "Orders <$50" or "Tom & Jerry" are not changed.
     *
     * @param string   $value       Text to check.
     * @param string[] $kept_srcs   Iframe sources kept even when not on the
     *                              allowlist (WPML: the original's own embeds).
     * @return string
     */
    public function clean_html( $value, $kept_srcs = array() ) {
        // The front end removes `{{…}}` and runs shortcodes later, which would
        // join this `<` to the text after them. `< ` never starts a tag.
        $value = str_replace( array( '<{{', '<[' ), array( '< {{', '< [' ), $value );
        if ( ! self::has_tag( $value ) ) {
            return $value;
        }
        $value = self::clean_placeholder_links( wp_kses( $value, $this->allowed_html() ) );
        if ( false === stripos( $value, '<iframe' ) ) {
            return $value;
        }
        $kept_srcs = array_map( array( __CLASS__, 'decode_src' ), (array) $kept_srcs );
        $filter    = function ( $found ) use ( $kept_srcs ) {
            return SettingsSanitizer::iframe_tag_allowed( $found[1], $kept_srcs ) ? $found[0] : '';
        };
        // wp_kses() output has no `>` inside a tag, so `[^>]*` spans one opening
        // tag. A refused iframe is removed with its closing tag only when no
        // comment boundary or other iframe lies between them; otherwise only
        // the opening tag is removed (a stray closing tag is ignored).
        $value = preg_replace_callback(
            '#<iframe\b([^>]*)>(?:(?:(?!<iframe\b|</iframe|<!--|-->).)*?</iframe\s*>)?#is',
            $filter,
            $value
        );
        return null === $value ? '' : $value;
    }

    /**
     * Empty the link attributes whose URL scheme a placeholder or a shortcode
     * could supply after this check, such as `href="{{title}}"`.
     *
     * @param string $html wp_kses() output (quoted attributes, no `>` in a tag).
     * @return string
     */
    protected static function clean_placeholder_links( $html ) {
        if ( false === strpos( $html, '{{' ) && false === strpos( $html, '[' ) ) {
            return $html;
        }
        $names   = array_merge( wp_kses_uri_attributes(), array( 'srcset' ) );
        $pattern = '#(\s(?:' . implode( '|', array_map( 'preg_quote', $names ) ) . ')\s*=\s*)("[^"]*"|\'[^\']*\')#i';
        $clean   = preg_replace_callback(
            '#<[a-z][^>]*>#i',
            function ( $tag ) use ( $pattern ) {
                return preg_replace_callback(
                    $pattern,
                    function ( $attr ) {
                        return SettingsSanitizer::placeholder_link_allowed( substr( $attr[2], 1, -1 ) ) ? $attr[0] : $attr[1] . '""';
                    },
                    $tag[0]
                );
            },
            $html
        );
        return null === $clean ? '' : $clean;
    }

    /**
     * Whether a link with placeholders or shortcodes has a scheme that is
     * known now: an allowed one written out, or a relative link. `{{link}}`
     * may come first, because FrontEnd::link_url() checks the entry's link.
     *
     * @param string $link Attribute value.
     * @return bool
     */
    public static function placeholder_link_allowed( $link ) {
        $link  = self::decode_src( $link );
        $parts = preg_split( '/\{\{.*?\}\}|\[[^\]]*\]/s', $link );
        if ( ! is_array( $parts ) ) {
            return false;
        }
        if ( count( $parts ) < 2 ) {
            return true;
        }
        // What is left when every placeholder turns out empty.
        $scheme = self::url_scheme( implode( '', $parts ) );
        if ( null === $scheme || ( '' !== $scheme && ! in_array( $scheme, self::save_url_schemes(), true ) ) ) {
            return false;
        }
        // Text before the first placeholder settles the scheme, or it is relative.
        if ( '' !== (string) self::url_scheme( $parts[0] ) || preg_match( '@[/?#]@', $parts[0] ) ) {
            return true;
        }
        return (bool) preg_match( '@^\{\{(?:tag_|product_)?link\}\}(?:$|[/?#&])@', $link );
    }

    /**
     * Whether an iframe's attributes may stay: exactly one `src` (any case),
     * no `srcdoc`, and the source is on the allowlist or in $kept_srcs.
     *
     * @param string   $attributes The opening tag's attributes (wp_kses() output).
     * @param string[] $kept_srcs  Decoded sources kept anyway.
     * @return bool
     */
    public static function iframe_tag_allowed( $attributes, $kept_srcs = array() ) {
        $srcs = array();
        foreach ( wp_kses_hair( $attributes, wp_allowed_protocols() ) as $attr ) {
            $name = self::ascii_lower( $attr['name'] );
            if ( 'srcdoc' === $name ) {
                return false;
            }
            if ( 'src' === $name ) {
                $srcs[] = $attr['value'];
            }
        }
        if ( 1 !== count( $srcs ) ) {
            return false;
        }
        return self::iframe_allowed( $srcs[0] ) || ( '' !== $srcs[0] && in_array( self::decode_src( $srcs[0] ), $kept_srcs, true ) );
    }

    /**
     * The `src` of each iframe in some HTML (the first `src` per iframe).
     *
     * @param string $html HTML.
     * @return string[] Decoded sources.
     */
    public static function iframe_sources( $html ) {
        $srcs = array();
        if ( ! is_string( $html ) || ! preg_match_all( '#<iframe\b([^>]*)>#i', $html, $tags ) ) {
            return $srcs;
        }
        foreach ( $tags[1] as $attributes ) {
            foreach ( wp_kses_hair( $attributes, wp_allowed_protocols() ) as $attr ) {
                if ( 'src' === self::ascii_lower( $attr['name'] ) ) {
                    $srcs[] = self::decode_src( $attr['value'] );
                    break;
                }
            }
        }
        return $srcs;
    }

    /**
     * Decode entities in an attribute value.
     *
     * @param string $src Attribute value.
     * @return string
     */
    protected static function decode_src( $src ) {
        return html_entity_decode( (string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * Whether an iframe source is allowed for users without unfiltered_html:
     * https or protocol-relative, with the host right after `//` (no user
     * name, optional port) on iframe_hosts() (exact match, any case).
     *
     * @param string $src Iframe source as stored.
     * @return bool
     */
    public static function iframe_allowed( $src ) {
        if ( ! is_string( $src ) ) {
            return false;
        }
        $src = self::decode_src( $src );
        // No spaces, control characters or backslashes anywhere: browsers read those differently.
        if ( '' === $src || preg_match( '/[\s\x00-\x1F\x7F\\\\]/', $src ) ) {
            return false;
        }
        // Matched here rather than with parse_url(), which some PHP 5.6/7.0 builds read differently.
        if ( ! preg_match( '#^(?:[Hh][Tt][Tt][Pp][Ss]:)?//([A-Za-z0-9.\-]+)(?::[0-9]*)?(?:[/?\#]|$)#', $src, $host ) ) {
            return false;
        }
        return in_array( self::ascii_lower( $host[1] ), self::iframe_hosts(), true );
    }

    /**
     * Video hosts users without unfiltered_html may embed in an iframe.
     *
     * @return string[] Lower-case host names.
     */
    public static function iframe_hosts() {
        /**
         * Hosts users without unfiltered_html may embed in notification iframes (exact host names).
         *
         * @param string[] $hosts Host names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $hosts = apply_filters( 'nx_allowed_iframe_hosts', self::IFRAME_HOSTS );
        $clean = array();
        foreach ( is_array( $hosts ) ? $hosts : self::IFRAME_HOSTS as $host ) {
            if ( is_scalar( $host ) && '' !== trim( (string) $host ) ) {
                $clean[] = self::ascii_lower( trim( (string) $host ) );
            }
        }
        return array_values( array_unique( $clean ) );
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
     * Save-time link check for users without unfiltered_html (strict): keep
     * the link when its URL scheme is in save_url_schemes() (WordPress's
     * allowed protocols plus common app link schemes) or it has none
     * (relative, protocol-relative, `#`, `?` or a bare domain); otherwise
     * return an empty string. See check_url().
     *
     * @param mixed $url Link as stored.
     * @return mixed
     */
    public static function clean_url( $url ) {
        return self::check_url( $url, 'save' );
    }

    /**
     * Front-end link check for everyone (lenient): drop the link only when its
     * URL scheme is on the blocked list (blocked_url_schemes()), so links to
     * apps (messaging, calls, maps) saved by administrators keep working.
     *
     * @param mixed $url Link as stored.
     * @return mixed
     */
    public static function guard_url( $url ) {
        return self::check_url( $url, 'output' );
    }

    /**
     * URL schemes the browser must never receive in a link, whoever saved it:
     * schemes that run code or load inline content.
     *
     * @return string[] Lower-case scheme names.
     */
    public static function blocked_url_schemes() {
        /**
         * URL schemes removed from notification links before they reach the browser.
         *
         * @param string[] $schemes Lower-case scheme names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $schemes = apply_filters( 'nx_blocked_url_schemes', self::BLOCKED_URL_SCHEMES );
        if ( ! is_array( $schemes ) ) {
            $schemes = self::BLOCKED_URL_SCHEMES;
        }
        return array_values( array_unique( array_merge( self::ALWAYS_BLOCKED_URL_SCHEMES, self::clean_scheme_list( $schemes ) ) ) );
    }

    /**
     * Check a translated link: keep it when its scheme is allowed for saves,
     * or is the scheme of the original (stored) link, and is not blocked.
     *
     * @param mixed $original   Stored link.
     * @param mixed $translated Translated link.
     * @return mixed
     */
    public static function clean_translated_url( $original, $translated ) {
        if ( ! is_string( $translated ) ) {
            return $translated;
        }
        $scheme = self::url_scheme( $translated );
        if ( null === $scheme ) {
            return '';
        }
        $same_scheme = is_string( $original ) && self::url_scheme( $original ) === $scheme;
        if ( '' !== $scheme && ! $same_scheme && ! in_array( $scheme, self::save_url_schemes(), true ) ) {
            return '';
        }
        return self::guard_url( $translated );
    }

    /**
     * Schemes a user without unfiltered_html may save in a link:
     * wp_allowed_protocols() plus the app link schemes, never a blocked one.
     *
     * @return string[] Lower-case scheme names.
     */
    public static function save_url_schemes() {
        /**
         * App link schemes users without unfiltered_html may save in notification links.
         *
         * @param string[] $schemes Lower-case scheme names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
        $apps    = apply_filters( 'nx_allowed_app_url_schemes', self::APP_URL_SCHEMES );
        $schemes = array_merge( self::clean_scheme_list( wp_allowed_protocols() ), self::clean_scheme_list( is_array( $apps ) ? $apps : self::APP_URL_SCHEMES ) );
        return array_values( array_diff( array_unique( $schemes ), self::blocked_url_schemes() ) );
    }

    /**
     * Trim, lower-case (ASCII) and drop a trailing `:` from each scalar entry.
     *
     * @param array $schemes Scheme names.
     * @return string[]
     */
    protected static function clean_scheme_list( $schemes ) {
        $clean = array();
        foreach ( (array) $schemes as $scheme ) {
            if ( ! is_scalar( $scheme ) ) {
                continue;
            }
            $scheme = self::ascii_lower( rtrim( trim( (string) $scheme ), ':' ) );
            if ( '' !== $scheme ) {
                $clean[] = $scheme;
            }
        }
        return $clean;
    }

    /**
     * Lower-case ASCII letters only, whatever the server locale.
     *
     * @param string $value Text.
     * @return string
     */
    protected static function ascii_lower( $value ) {
        return strtr( $value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
    }

    /**
     * The URL scheme of a link, found the way browsers and front-end code
     * find it: after entities are decoded and control characters, spaces
     * (Unicode ones too) and invisible format characters are removed,
     * case-insensitive. Relative links (`/`, `#`, `?`, `.`) have none.
     *
     * @param string $url Link.
     * @return string|null Lower-case scheme, '' when there is none, or null
     *                     when the text is not valid UTF-8.
     */
    public static function url_scheme( $url ) {
        $probe = html_entity_decode( wp_kses_no_null( $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $probe = preg_replace( '/[\x00-\x20\x7F]+/', '', $probe );
        $probe = preg_replace( '/[\p{Z}\p{Cf}]+/u', '', $probe );
        if ( null === $probe ) {
            return null;
        }
        if ( '' === $probe || in_array( $probe[0], array( '/', '#', '?', '.' ), true ) ) {
            return '';
        }
        if ( preg_match( '/^([A-Za-z][A-Za-z0-9+.\-]*):/', $probe, $match ) ) {
            return self::ascii_lower( $match[1] );
        }
        return '';
    }

    /**
     * Shared link check. A list or object under a link key keeps its `url`
     * child, checked the same way (media fields store `{id, url}`); without
     * one it becomes ''. The link itself is never rewritten.
     *
     * @param mixed  $url  Link as stored.
     * @param string $mode `save` (allowed schemes only) or `output` (no blocked scheme).
     * @return mixed
     */
    protected static function check_url( $url, $mode ) {
        if ( is_object( $url ) ) {
            $url = get_object_vars( $url );
        }
        if ( is_array( $url ) ) {
            if ( array_key_exists( 'url', $url ) ) {
                $url['url'] = self::check_url( $url['url'], $mode );
                return $url;
            }
            return '';
        }
        if ( ! is_string( $url ) || '' === $url ) {
            return $url;
        }

        $scheme = self::url_scheme( $url );
        if ( null === $scheme ) {
            return '';
        }
        if ( 'output' === $mode ) {
            $blocked = self::blocked_url_schemes();
            // Also fail closed on any other character before the first colon,
            // except in relative links (`/`, `#`, `?`, `.`), which have no scheme.
            $lead   = (string) preg_replace( '/^[\x00-\x20\x7F\p{Z}\p{Cf}]+/u', '', $url );
            $colon  = strpos( $url, ':' );
            $prefix = '';
            if ( false !== $colon && ( '' === $lead || ! in_array( $lead[0], array( '/', '#', '?', '.' ), true ) ) ) {
                $prefix = self::ascii_lower( preg_replace( '/[^A-Za-z0-9+.\-]+/', '', substr( $url, 0, $colon ) ) );
            }
            if ( in_array( $scheme, $blocked, true ) || ( '' !== $prefix && in_array( $prefix, $blocked, true ) ) ) {
                return '';
            }
            return $url;
        }
        if ( '' === $scheme ) {
            return $url;
        }
        return in_array( $scheme, self::save_url_schemes(), true ) ? $url : '';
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
     * HTML allowed for these users: post content plus iframes. clean_html()
     * then keeps an iframe only when its source is on the video host
     * allowlist (iframe_allowed()).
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

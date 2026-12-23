<?php
/**
 * Entries Mail Receiver
 *
 * Sends an email notification to configured receivers each time a new
 * NotificationX entry is inserted (e.g. a form submission).
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\Admin;

use NotificationX\GetInstance;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * @method static EntriesMailReceiver get_instance($args = null)
 */
class EntriesMailReceiver {

    use GetInstance;

    /**
     * Longest subject sent, in characters.
     */
    const SUBJECT_MAX_LENGTH = 200;

    public function __construct() {
        if ( Settings::get_instance()->get( 'settings.enable_entries_mail', false ) ) {
            add_action( 'nx_after_entry_inserted', [ $this, 'notify_on_entry' ] );
        }
    }

    /**
     * Triggered after every new entry insert.
     *
     * @param array $entry
     */
    public function notify_on_entry( $entry ) {
        $emails  = $this->receiver_emails();
        $subject = $this->email_subject();

        if ( empty( $emails ) ) {
            return;
        }

        $body = $this->build_email_body( $entry );

        wp_mail( $emails, $subject, $body, $this->mail_headers() );
    }

    /**
     * REST handler for the "Send Test Email" button.
     *
     * @param \WP_REST_Request $request
     * @return array|\WP_Error
     */
    public function send_test( $request ) {
        $raw_email = $request->get_param( 'entries_mail_email' );
        $subject   = $request->get_param( 'entries_mail_subject' );

        $emails = $this->receiver_emails( ! empty( $raw_email ) ? $raw_email : null );
        if ( empty( $emails ) ) {
            return new \WP_Error( 'nx_invalid_email', __( 'Please provide a valid email address.', 'notificationx' ) );
        }

        // The subject typed on the settings screen, handled like the saved one;
        // the saved subject when none was sent.
        $subject = is_string( $subject ) ? $this->prepare_subject( $subject ) : '';
        if ( '' === $subject ) {
            $subject = $this->email_subject();
        }

        $dummy_entry = [
            'source'    => 'test',
            'entry_key' => 'test_entry',
            'data'      => [
                'name'    => 'John Doe',
                'email'   => 'johndoe@example.com',
                'message' => 'This is a test entry notification from NotificationX.',
            ],
        ];

        $body = $this->build_email_body( $dummy_entry );

        $sent = wp_mail( $emails, $subject, $body, $this->mail_headers() );

        if ( $sent ) {
            return [ 'message' => __( 'Test email sent successfully.', 'notificationx' ) ];
        }

        return new \WP_Error( 'nx_mail_failed', __( 'Failed to send the test email. Please check your mail configuration.', 'notificationx' ) );
    }

    /**
     * Return receiver emails from settings.
     * Handles the simple-repeater array format: [['title' => 'email', ...], ...]
     *
     * @param mixed $raw  Optional override value (e.g. from REST request).
     * @return array
     */
    public function receiver_emails( $raw = null ) {
        if ( is_null( $raw ) ) {
            $raw = Settings::get_instance()->get( 'settings.entries_mail_email', [] );
        }
        $emails = $this->extract_emails( $raw );
        if ( empty( $emails ) ) {
            $emails = [ get_option( 'admin_email' ) ];
        }
        return $emails;
    }

    /**
     * Extract a clean array of validated email strings.
     * Handles simple-repeater format [['title' => 'email@...'], ...] and
     * plain comma/newline-separated strings as a legacy fallback.
     *
     * @param mixed $value
     * @return array
     */
    private function extract_emails( $value ) {
        if ( is_array( $value ) ) {
            $emails = [];
            foreach ( $value as $item ) {
                if ( is_array( $item ) && ! empty( $item['title'] ) ) {
                    $email = trim( $item['title'] );
                    if ( is_email( $email ) ) {
                        $emails[] = $email;
                    }
                }
            }
            return $emails;
        }

        // Legacy plain-string fallback
        $parts = preg_split( '/[\s,]+/', trim( (string) $value ), -1, PREG_SPLIT_NO_EMPTY );
        return array_values( array_filter( $parts, 'is_email' ) );
    }

    /**
     * Return configured subject or a sensible default.
     *
     * @return string
     */
    public function email_subject() {
        $saved   = Settings::get_instance()->get( 'settings.entries_mail_subject', '' );
        $subject = $this->prepare_subject( is_string( $saved ) ? $saved : '' );
        if ( '' === $subject ) {
            /* translators: %s: site name */
            $subject = self::clean_subject( sprintf( __( 'New Entry Received on "%s"', 'notificationx' ), $this->site_name() ) );
        }
        return $subject;
    }

    /**
     * Clean a saved or typed subject; empty when the default should be used.
     *
     * A settings screen saved without editing the subject stored the default
     * built from the HTML-escaped site name. That value is treated as the
     * default, so "&" in the site name is not shown as "&amp;".
     *
     * @param string $subject Subject as saved or typed.
     * @return string
     */
    private function prepare_subject( $subject ) {
        /* translators: %s: site name */
        if ( sprintf( __( 'New Entry Received on "%s"', 'notificationx' ), get_bloginfo( 'name' ) ) === $subject ) {
            return '';
        }
        return self::clean_subject( $subject );
    }

    /**
     * Make a subject safe to hand to wp_mail() without changing its text.
     *
     * Line breaks, tabs and other control characters become a space, runs
     * of spaces become one, and the result is trimmed and kept to
     * SUBJECT_MAX_LENGTH characters. Everything else (quotes, "&", "<",
     * "%", backslashes, non-breaking spaces) stays exactly as typed.
     *
     * @param string $subject Subject as saved or typed.
     * @return string
     */
    public static function clean_subject( $subject ) {
        $subject = self::single_line( $subject );
        if ( strlen( $subject ) <= self::SUBJECT_MAX_LENGTH ) {
            return $subject;
        }
        if ( ! preg_match( '//u', $subject ) ) {
            // Not UTF-8 (a site with another charset): cut by bytes.
            $subject = substr( $subject, 0, self::SUBJECT_MAX_LENGTH );
        } elseif ( function_exists( 'mb_substr' ) ) {
            $subject = mb_substr( $subject, 0, self::SUBJECT_MAX_LENGTH, 'UTF-8' );
        } elseif ( preg_match( '/^.{0,' . self::SUBJECT_MAX_LENGTH . '}/us', $subject, $match ) ) {
            $subject = $match[0];
        }
        return rtrim( $subject );
    }

    /**
     * Turn line breaks, tabs, other control characters and any of $extra
     * into a space, collapse runs of spaces and trim.
     *
     * @param string $text  Text.
     * @param string $extra More characters to replace (plain ASCII).
     * @return string
     */
    private static function single_line( $text, $extra = '' ) {
        $text  = wp_check_invalid_utf8( (string) $text, true );
        $quote = preg_quote( $extra, '/' );
        $clean = preg_replace( '/[\p{Cc}\x{2028}\x{2029}' . $quote . ']+/u', ' ', $text );
        if ( ! is_string( $clean ) ) {
            // Not UTF-8 (a site with another charset): ASCII control characters only.
            $clean = preg_replace( '/[\x00-\x1F\x7F' . $quote . ']+/', ' ', $text );
        }
        return trim( (string) preg_replace( '/ {2,}/', ' ', (string) $clean ) );
    }

    /**
     * Site name as plain text (WordPress stores it HTML-escaped).
     *
     * @return string
     */
    private function site_name() {
        return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    }

    /**
     * Headers for every entries mail: HTML body, sent from the site.
     *
     * The sender is the site name at the address WordPress itself sends
     * from (see wp_mail()). The wp_mail_from and wp_mail_from_name filters
     * still apply after this, so SMTP plugins and site code keep control.
     *
     * @return string[]
     */
    private function mail_headers() {
        // Characters that would break the "Name <address>" form become a space.
        $name = self::single_line( $this->site_name(), '<>"' );
        if ( '' === $name ) {
            $name = 'WordPress';
        }
        return [
            'Content-Type: text/html; charset=UTF-8',
            sprintf( 'From: %s <%s>', $name, $this->default_from_address() ),
        ];
    }

    /**
     * The address wp_mail() uses when no sender is given (WordPress 5.5 and
     * later): wordpress@ and the host of the network's home URL without
     * "www." (on a single site, the site's own host).
     *
     * @return string
     */
    private function default_from_address() {
        $host = wp_parse_url( network_home_url(), PHP_URL_HOST );
        if ( is_string( $host ) && 0 === strpos( $host, 'www.' ) ) {
            $host = substr( $host, 4 );
        }
        return 'wordpress@' . ( is_string( $host ) ? $host : '' );
    }

    /**
     * Build the HTML email body for a given entry.
     *
     * @param array $entry
     * @return string
     */
    private function build_email_body( $entry ) {
        $source    = ! empty( $entry['source'] ) ? esc_html( $entry['source'] ) : __( 'Unknown', 'notificationx' );
        $site_name = get_bloginfo( 'name' );
        $site_url  = get_bloginfo( 'url' );
        $date      = current_time( 'Y-m-d H:i:s' );

        $data_rows = '';
        $data      = ! empty( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : [];
        foreach ( $data as $key => $value ) {
            if ( is_array( $value ) ) {
                $value = implode( ', ', $value );
            }
            $data_rows .= '<tr>'
                . '<td style="padding:8px 12px;font-weight:600;border-bottom:1px solid #eee;white-space:nowrap;">'
                . esc_html( ucwords( str_replace( '_', ' ', $key ) ) )
                . '</td>'
                . '<td style="padding:8px 12px;border-bottom:1px solid #eee;">'
                . esc_html( (string) $value )
                . '</td>'
                . '</tr>';
        }

        $table = $data_rows
            ? '<table style="width:100%;border-collapse:collapse;margin-top:16px;">' . $data_rows . '</table>'
            : '<p style="color:#888;">' . __( 'No entry data available.', 'notificationx' ) . '</p>';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:20px;background:#f4f4f4;font-family:Arial,sans-serif;">
<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">
    <div style="background:#7c3aed;padding:24px;">
        <h2 style="color:#fff;margin:0;font-size:20px;">New Entry Notification</h2>
        <p style="color:#ede9fe;margin:4px 0 0;font-size:13px;">' . esc_html( $site_name ) . '</p>
    </div>
    <div style="padding:24px;">
        <p style="margin:0 0 8px;"><strong>Source:</strong> ' . $source . '</p>
        <p style="margin:0 0 16px;"><strong>Date:</strong> ' . esc_html( $date ) . '</p>
        ' . $table . '
    </div>
    <div style="background:#f9f9f9;padding:12px 24px;font-size:12px;color:#999;text-align:center;">
        Sent by <a href="' . esc_url( $site_url ) . '" style="color:#7c3aed;text-decoration:none;">NotificationX</a>
    </div>
</div>
</body></html>';
    }
}

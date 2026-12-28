<?php
/**
 * NotificationX entries in WordPress's personal data tools.
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\Admin;

use NotificationX\Core\Database;
use NotificationX\Core\PostType;
use NotificationX\GetInstance;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adds NotificationX entries to Tools → Export Personal Data and Tools →
 * Erase Personal Data.
 *
 * Every source keeps its entries in one table (`nx_entries`), with the
 * entry's fields serialized in `data`. A person's entries are the ones where
 * any text value equals their email address (case-insensitive), whatever
 * the field is called, so entries saved from integrations with their own
 * field names are found too. If a WordPress user has that email, entries
 * saved with that user's `user_id` count as well.
 *
 * Erasing empties the personal fields and every field holding that email,
 * and keeps the entry, so counts stay right. Name fields become "Someone",
 * the word sources already use for anonymous entries, so a notification
 * still reads naturally. Contact form entries hold whatever the form asks for,
 * under the form's own field names, so there every field is emptied except
 * the form's title and ID and the time. A site can keep an entry through the
 * `nx_privacy_erase_entry` filter; WordPress then reports it as retained.
 *
 * Each call covers one window of entry IDs, counted from the person's first
 * entry, so a page never shifts when rows are erased or kept between calls,
 * and the last call is the one after which no entry of theirs is left.
 */
class PrivacyData {
    use GetInstance;

    /** Exporter and eraser key, and the export group. */
    const ID = 'notificationx';

    /** Entry IDs covered by one export or erase call. */
    const WINDOW = 20000;

    /**
     * Name fields that become "Someone" when erased, so notifications still
     * read naturally. Other personal fields are emptied.
     *
     * @var string[]
     */
    const NAME_KEYS = array( 'name', 'first_name', 'full_name', 'display_name', 'username' );

    /**
     * Fields that hold personal data, whatever their value.
     *
     * @var string[]
     */
    const PERSONAL_KEYS = array(
        'name',
        'first_name',
        'last_name',
        'full_name',
        'email',
        'username',
        'display_name',
        'ip',
        'city',
        'state',
        'country',
        'postcode',
        'postal_code',
        'zip',
        'address',
        'address_1',
        'address_2',
        'line_1',
        'line_2',
        'phone',
        'message',
        'avatar',
        'user_id',
        'lat',
        'lon',
        'latitude',
        'longitude',
        'map_url',
    );

    /**
     * Contact form sources, Pro's included, and the fields each one writes
     * about the form itself. Every other field comes from the visitor. A
     * source that doesn't store the form's ID has none here: an `id` field in
     * its entries is one of the form's own fields. The form plugin's submission
     * number (`entry__id`, `submission_id`) stays: with it, a saved notification
     * knows the submission is already here and doesn't import it again.
     *
     * @var array<string, string[]>
     */
    const FORM_KEEP_KEYS = array(
        'cf7'            => array( 'title', 'id', 'timestamp' ),
        'wpf'            => array( 'title', 'id', 'timestamp', 'entry__id' ),
        'njf'            => array( 'title', 'timestamp' ),
        'fluentform'     => array( 'title', 'timestamp', 'submission_id' ),
        'grvf'           => array( 'title', 'timestamp' ),
        'elementor_form' => array( 'title', 'form_id', 'timestamp' ),
        'form_webhook'   => array( 'title', 'timestamp' ),
    );

    /**
     * Registers the exporter and the eraser.
     */
    public function __construct() {
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
    }

    /**
     * Adds the exporter to Tools → Export Personal Data.
     *
     * @param array $exporters Exporters.
     * @return array
     */
    public function register_exporter( $exporters ) {
        $exporters[ self::ID ] = array(
            'exporter_friendly_name' => __( 'NotificationX', 'notificationx' ),
            'callback'               => array( $this, 'export' ),
        );
        return $exporters;
    }

    /**
     * Adds the eraser to Tools → Erase Personal Data.
     *
     * @param array $erasers Erasers.
     * @return array
     */
    public function register_eraser( $erasers ) {
        $erasers[ self::ID ] = array(
            'eraser_friendly_name' => __( 'NotificationX', 'notificationx' ),
            'callback'             => array( $this, 'erase' ),
        );
        return $erasers;
    }

    /**
     * Labels for the fields NotificationX's own sources use. Any other field
     * is exported under its stored name.
     *
     * @return array<string, string>
     */
    public function labels() {
        return array(
            'name'         => __( 'Name', 'notificationx' ),
            'first_name'   => __( 'First name', 'notificationx' ),
            'last_name'    => __( 'Last name', 'notificationx' ),
            'email'        => __( 'Email', 'notificationx' ),
            'username'     => __( 'Username', 'notificationx' ),
            'display_name' => __( 'Display name', 'notificationx' ),
            'ip'           => __( 'IP address', 'notificationx' ),
            'city'         => __( 'City', 'notificationx' ),
            'state'        => __( 'State', 'notificationx' ),
            'country'      => __( 'Country', 'notificationx' ),
            'postcode'     => __( 'Postal code', 'notificationx' ),
            'postal_code'  => __( 'Postal code', 'notificationx' ),
            'phone'        => __( 'Phone', 'notificationx' ),
            'message'      => __( 'Message', 'notificationx' ),
            'user_id'      => __( 'User ID', 'notificationx' ),
        );
    }

    /**
     * Personal data export: one item per entry of this person.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array
     */
    public function export( $email, $page = 1 ) {
        $items  = array();
        $labels = $this->labels();
        $scan   = $this->scan( $email, $page );
        $rows   = $scan['rows'];
        $titles = $this->titles( wp_list_pluck( $rows, 'nx_id' ) );
        foreach ( $rows as $row ) {
            $data = array(
                array(
                    'name'  => __( 'Notification', 'notificationx' ),
                    'value' => isset( $titles[ (int) $row['nx_id'] ] ) ? $titles[ (int) $row['nx_id'] ] : (string) $row['nx_id'],
                ),
                array(
                    'name'  => __( 'Source', 'notificationx' ),
                    'value' => (string) $row['source'],
                ),
                array(
                    'name'  => __( 'Date', 'notificationx' ),
                    'value' => (string) $row['created_at'],
                ),
            );
            foreach ( $this->flatten( $row['data'] ) as $key => $value ) {
                if ( '' === $value ) {
                    continue;
                }
                $leaf   = $this->leaf( $key );
                $data[] = array(
                    'name'  => isset( $labels[ $leaf ] ) && $leaf === $key ? $labels[ $leaf ] : $key,
                    'value' => $value,
                );
            }
            $items[] = array(
                'group_id'    => self::ID,
                'group_label' => __( 'NotificationX entries', 'notificationx' ),
                'item_id'     => self::ID . '-entry-' . (int) $row['entry_id'],
                'data'        => $data,
            );
        }
        return array(
            'data' => $items,
            'done' => $scan['done'],
        );
    }

    /**
     * Personal data erasure: this person's entries are anonymized.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array
     */
    public function erase( $email, $page = 1 ) {
        global $wpdb;
        $removed  = false;
        $retained = false;
        $messages = array();
        $scan     = $this->scan( $email, $page );
        foreach ( $scan['rows'] as $row ) {
            /**
             * Whether an entry is erased. Return false to keep it, for
             * example for a legal hold; it is reported as retained.
             *
             * @param bool   $erase Default true.
             * @param array  $entry The entry: entry_id, nx_id, source, entry_key, data (array), created_at, updated_at.
             * @param string $email The email address of the request.
             */
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- Reviewed for the NotificationX codebase: the plugin's hooks use the nx_ prefix.
            if ( ! apply_filters( 'nx_privacy_erase_entry', true, $row, (string) $email ) ) {
                $retained = true;
                continue;
            }
            $data = $this->anonymize( $row['data'], (string) $email, (string) $row['source'], $this->name_fields( $row ) );
            // The dates are written back as they were: on some MySQL and
            // MariaDB setups the first TIMESTAMP column updates itself.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table; nothing caches entries.
            $updated = $wpdb->update(
                Database::$table_entries,
                array(
                    'data'       => maybe_serialize( $data ),
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at'],
                ),
                array( 'entry_id' => (int) $row['entry_id'] ),
                array( '%s', '%s', '%s' ),
                array( '%d' )
            );
            if ( false === $updated ) {
                // Not written: WordPress reports the data as not erased.
                $retained = true;
            } elseif ( $updated ) {
                $removed = true;
            }
        }
        if ( $retained ) {
            $messages[] = __( 'Some NotificationX entries were kept by a site setting.', 'notificationx' );
        }
        return array(
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => $messages,
            'done'           => $scan['done'],
        );
    }

    /**
     * This person's entries in one window of entry IDs.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array[] Rows with `data` unserialized.
     */
    public function rows_for( $email, $page ) {
        return $this->scan( $email, $page )['rows'];
    }

    /**
     * One page: this person's entries in its window of entry IDs, and
     * whether any entry of theirs lies above it.
     *
     * Windows are counted from the person's first entry (found on page 1
     * and kept for a day), so a person whose entries are recent doesn't
     * need a call for every older window. The database narrows the rows to
     * those whose data contains the email (or, for a WordPress user, that
     * user's ID); each row is then checked exactly in PHP.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array{rows: array[], done: bool}
     */
    private function scan( $email, $page ) {
        global $wpdb;
        $email = strtolower( trim( (string) $email ) );
        if ( '' === $email || ! is_email( $email ) ) {
            return array(
                'rows' => array(),
                'done' => true,
            );
        }
        $page    = max( 1, (int) $page );
        $user_id = $this->user_id( $email );
        $table   = Database::$table_entries;

        $where = 'LOWER(data) LIKE %s';
        $match = array( '%' . $wpdb->esc_like( $email ) . '%' );
        if ( $user_id ) {
            // Serialized as an integer or as a numeric string.
            $where  .= ' OR data LIKE %s OR data LIKE %s';
            $match[] = '%' . $wpdb->esc_like( '"user_id";i:' . $user_id . ';' ) . '%';
            $match[] = '%' . $wpdb->esc_like( '"user_id";s:' . strlen( (string) $user_id ) . ':"' . $user_id . '";' ) . '%';
        }

        $key = 'nx_privacy_base_' . md5( $email );
        if ( 1 === $page ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin table; $where holds placeholders only, $match has one value for each.
            $base = max( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(entry_id) FROM {$table} WHERE {$where}", $match ) ) - 1 );
            set_transient( $key, $base, DAY_IN_SECONDS );
        } else {
            // Without it (expired), counting from 0 is slower but still complete.
            $base = (int) get_transient( $key );
        }
        $from = $base + ( $page - 1 ) * $this->window();
        $to   = $base + $page * $this->window();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin table; $where holds placeholders only, the arguments have one value for each.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, nx_id, source, entry_key, data, created_at, updated_at FROM {$table} WHERE entry_id > %d AND entry_id <= %d AND ( {$where} ) ORDER BY entry_id ASC", array_merge( array( $from, $to ), $match ) ), ARRAY_A );
        // Rows above this window are untouched so far, by export and erase alike.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin table; $where holds placeholders only, the arguments have one value for each.
        $more = $wpdb->get_var( $wpdb->prepare( "SELECT entry_id FROM {$table} WHERE entry_id > %d AND ( {$where} ) LIMIT 1", array_merge( array( $to ), $match ) ) );
        if ( ! $more ) {
            delete_transient( $key );
        }

        $mine = array();
        foreach ( $rows as $row ) {
            $row['data'] = maybe_unserialize( $row['data'] );
            if ( ! is_array( $row['data'] ) ) {
                continue;
            }
            if ( $this->has_email( $row['data'], $email ) || ( $user_id && isset( $row['data']['user_id'] ) && (int) $row['data']['user_id'] === $user_id ) ) {
                $mine[] = $row;
            }
        }
        return array(
            'rows' => $mine,
            'done' => ! $more,
        );
    }

    /**
     * Whether any text value in the entry is this email.
     *
     * @param array  $data  Entry data.
     * @param string $email Lower-case email address.
     * @return bool
     */
    public function has_email( $data, $email ) {
        foreach ( $this->flatten( $data ) as $value ) {
            if ( strtolower( trim( $value ) ) === $email ) {
                return true;
            }
        }
        return false;
    }

    /**
     * The entry with its personal fields and every field holding this email
     * emptied, at every level. Name fields become "Someone"; a personal
     * field holding a list keeps its keys with empty values. For a contact
     * form source, every field but FORM_KEEP_KEYS counts as personal, and the
     * fields in `$names` become "Someone" too.
     *
     * @param array    $data   Entry data.
     * @param string   $email  Email address.
     * @param string   $source The entry's source.
     * @param string[] $names  The form's own fields that hold the name.
     * @return array
     */
    public function anonymize( $data, $email, $source = '', $names = array() ) {
        $email = strtolower( trim( (string) $email ) );
        $keep  = isset( self::FORM_KEEP_KEYS[ $source ] ) ? self::FORM_KEEP_KEYS[ $source ] : null;
        foreach ( $data as $key => $value ) {
            if ( in_array( (string) $key, self::NAME_KEYS, true ) && is_scalar( $value ) && '' !== trim( (string) $value ) ) {
                $data[ $key ] = __( 'Someone', 'notificationx' );
            } elseif ( in_array( (string) $key, self::PERSONAL_KEYS, true ) || ( null !== $keep && ! in_array( (string) $key, $keep, true ) ) ) {
                $is_name      = null !== $keep && in_array( (string) $key, $names, true ) && ! in_array( (string) $key, self::PERSONAL_KEYS, true );
                $blank        = $this->blank( $value );
                $data[ $key ] = $is_name && $blank !== $value ? __( 'Someone', 'notificationx' ) : $blank;
            } elseif ( is_array( $value ) ) {
                $data[ $key ] = $this->anonymize( $value, $email );
            } elseif ( is_scalar( $value ) && strtolower( trim( (string) $value ) ) === $email ) {
                $data[ $key ] = '';
            }
        }
        return $data;
    }

    /**
     * The form's own fields that a contact form notification shows as the
     * name: the ones its text starts with, on desktop and on mobile.
     *
     * @param array $row Entry row.
     * @return string[]
     */
    private function name_fields( $row ) {
        if ( ! isset( self::FORM_KEEP_KEYS[ $row['source'] ] ) ) {
            return array();
        }
        $post     = PostType::get_instance()->get_post( (int) $row['nx_id'] );
        $template = isset( $post['notification-template'] ) && is_array( $post['notification-template'] ) ? $post['notification-template'] : array();
        $names    = array();
        foreach ( array( 'first_param', 'res_first_param' ) as $param ) {
            if ( isset( $template[ $param ] ) && is_string( $template[ $param ] ) && 0 === strpos( $template[ $param ], 'tag_' ) ) {
                $names[] = substr( $template[ $param ], strlen( 'tag_' ) );
            }
        }
        return $names;
    }

    /**
     * An emptied value: '' for a single value, the same keys with empty
     * values for a list.
     *
     * @param mixed $value Value.
     * @return mixed
     */
    private function blank( $value ) {
        if ( is_array( $value ) ) {
            return array_map( array( $this, 'blank' ), $value );
        }
        return '';
    }

    /**
     * Scalar values of the entry as `key` or `parent.key` => string.
     *
     * @param mixed  $data   Entry data.
     * @param string $prefix Key prefix.
     * @return array<string, string>
     */
    public function flatten( $data, $prefix = '' ) {
        $out = array();
        if ( ! is_array( $data ) ) {
            return $out;
        }
        foreach ( $data as $key => $value ) {
            $name = '' === $prefix ? (string) $key : $prefix . '.' . $key;
            if ( is_array( $value ) ) {
                $out += $this->flatten( $value, $name );
            } elseif ( is_scalar( $value ) ) {
                $out[ $name ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
            }
        }
        return $out;
    }

    /**
     * Last part of a flattened key.
     *
     * @param string $key Key.
     * @return string
     */
    private function leaf( $key ) {
        $pos = strrpos( $key, '.' );
        return false === $pos ? $key : substr( $key, $pos + 1 );
    }

    /**
     * Entry IDs covered by one call.
     *
     * @return int
     */
    protected function window() {
        return self::WINDOW;
    }

    /**
     * ID of the WordPress user with this email, or 0.
     *
     * @param string $email Email address.
     * @return int
     */
    private function user_id( $email ) {
        $user = get_user_by( 'email', (string) $email );
        return $user ? (int) $user->ID : 0;
    }

    /**
     * Notification titles by ID.
     *
     * @param array $ids Notification IDs.
     * @return array<int, string>
     */
    private function titles( $ids ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
        if ( ! $ids ) {
            return array();
        }
        $table = Database::$table_posts;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- plugin table; one %d per ID.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT nx_id, title FROM {$table} WHERE nx_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ), ARRAY_A );
        $out  = array();
        foreach ( $rows as $row ) {
            $out[ (int) $row['nx_id'] ] = (string) $row['title'];
        }
        return $out;
    }
}

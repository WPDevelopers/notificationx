<?php
/**
 * NotificationX entries in WordPress's personal data tools.
 *
 * @package NotificationX\Admin
 */

namespace NotificationX\Admin;

use NotificationX\Core\Database;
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
 * and keeps the entry, so counts stay right and a notification shows its
 * usual fallback instead of the name. A site can keep an entry through the
 * `nx_privacy_erase_entry` filter; WordPress then reports it as retained.
 *
 * Each call covers one window of entry IDs, so a page never shifts when
 * rows are erased or kept between calls.
 */
class PrivacyData {
    use GetInstance;

    /** Exporter and eraser key, and the export group. */
    const ID = 'notificationx';

    /** Entry IDs covered by one export or erase call. */
    const WINDOW = 2000;

    /**
     * Fields that hold personal data, whatever their value.
     *
     * @var string[]
     */
    const PERSONAL_KEYS = array(
        'name',
        'first_name',
        'last_name',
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
        $rows   = $this->rows_for( $email, $page );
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
            'done' => $this->is_last_page( $page ),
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
        $user_id  = $this->user_id( $email );
        foreach ( $this->rows_for( $email, $page ) as $row ) {
            /**
             * Whether an entry is erased. Return false to keep it, for
             * example for a legal hold; it is reported as retained.
             *
             * @param bool   $erase Default true.
             * @param array  $entry The entry: entry_id, nx_id, source, entry_key, data (array), created_at.
             * @param string $email The email address of the request.
             */
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- Reviewed for the NotificationX codebase: the plugin's hooks use the nx_ prefix.
            if ( ! apply_filters( 'nx_privacy_erase_entry', true, $row, (string) $email ) ) {
                $retained = true;
                continue;
            }
            $data = $this->anonymize( $row['data'], (string) $email, $user_id );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table; nothing caches entries.
            $updated = $wpdb->update( Database::$table_entries, array( 'data' => maybe_serialize( $data ) ), array( 'entry_id' => (int) $row['entry_id'] ), array( '%s' ), array( '%d' ) );
            if ( $updated ) {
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
            'done'           => $this->is_last_page( $page ),
        );
    }

    /**
     * This person's entries in one window of entry IDs.
     *
     * The database narrows the window to rows whose data contains the email
     * (or, for a WordPress user, that user's ID); each row is then checked
     * exactly in PHP.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array[] Rows with `data` unserialized.
     */
    public function rows_for( $email, $page ) {
        global $wpdb;
        $email = strtolower( trim( (string) $email ) );
        if ( '' === $email || ! is_email( $email ) ) {
            return array();
        }
        $page    = max( 1, (int) $page );
        $from    = ( $page - 1 ) * $this->window();
        $to      = $page * $this->window();
        $user_id = $this->user_id( $email );
        $table   = Database::$table_entries;

        $where = 'LOWER(data) LIKE %s';
        $args  = array( '%' . $wpdb->esc_like( $email ) . '%' );
        if ( $user_id ) {
            // Serialized as an integer or as a numeric string.
            $where .= ' OR data LIKE %s OR data LIKE %s';
            $args[] = '%' . $wpdb->esc_like( '"user_id";i:' . $user_id . ';' ) . '%';
            $args[] = '%' . $wpdb->esc_like( '"user_id";s:' . strlen( (string) $user_id ) . ':"' . $user_id . '";' ) . '%';
        }
        $args = array_merge( array( $from, $to ), $args );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin table; $where holds placeholders only, $args has one value for each.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, nx_id, source, entry_key, data, created_at FROM {$table} WHERE entry_id > %d AND entry_id <= %d AND ( {$where} ) ORDER BY entry_id ASC", $args ), ARRAY_A );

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
        return $mine;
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
     * emptied. Nested values are handled at every level.
     *
     * @param array  $data    Entry data.
     * @param string $email   Email address.
     * @param int    $user_id WordPress user ID with that email, or 0.
     * @return array
     */
    public function anonymize( $data, $email, $user_id = 0 ) {
        $email = strtolower( trim( (string) $email ) );
        foreach ( $data as $key => $value ) {
            if ( in_array( (string) $key, self::PERSONAL_KEYS, true ) ) {
                $data[ $key ] = '';
            } elseif ( is_array( $value ) ) {
                $data[ $key ] = $this->anonymize( $value, $email, $user_id );
            } elseif ( is_scalar( $value ) && strtolower( trim( (string) $value ) ) === $email ) {
                $data[ $key ] = '';
            }
        }
        return $data;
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
     * Whether this page's window reaches the last entry.
     *
     * @param int $page Page, from 1.
     * @return bool
     */
    private function is_last_page( $page ) {
        global $wpdb;
        $table = Database::$table_entries;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
        $max = (int) $wpdb->get_var( "SELECT MAX(entry_id) FROM {$table}" );
        return max( 1, (int) $page ) * $this->window() >= $max;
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

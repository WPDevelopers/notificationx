<?php
/**
 * Shared query/formatting for the entry-reading abilities (list + export).
 *
 * Entries are the submissions collected by NotificationX form notifications —
 * the Popup and Exit Intent forms — and stored in the `nx_entries` table. They
 * are the same rows surfaced on the admin "Feedback Entries" screen and its CSV
 * export, so this trait mirrors that feature exactly: the same two form sources,
 * the same search/notification filters, and the same fields (message on Free;
 * NotificationX Pro adds the name and email through `nx_feedback_entries_item`
 * and the CSV export filters, feature key `lead_fields`).
 *
 * @package NotificationX\Abilities\Read
 */

namespace NotificationX\Abilities\Read;

use NotificationX\Core\Rest\Popup;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

trait EntriesReader {

    /**
     * The notification sources whose submissions are treated as form entries —
     * identical to the admin Feedback Entries screen.
     *
     * @return string[]
     */
    protected function form_sources() {
        return array( 'popup_notification', 'exit_intent_custom' );
    }

    /**
     * Whether NotificationX Pro is active, reported as `is_pro`. It does not
     * decide which fields are returned: those come from the filters.
     *
     * @return bool
     */
    protected function entries_is_pro() {
        return \NotificationX\NotificationX::is_pro();
    }

    /**
     * The stored data of a raw entry row.
     *
     * @param array $row Raw DB row.
     * @return array
     */
    protected function entry_data( $row ) {
        $data = maybe_unserialize( isset( $row['data'] ) ? $row['data'] : '' );
        return is_array( $data ) ? $data : array();
    }

    /**
     * Query form entries with optional notification/source/search filters and
     * optional pagination.
     *
     * @param array    $args   nx_id, source, search.
     * @param int|null $limit  Max rows (null = no limit, for export).
     * @param int      $offset Row offset.
     * @return array{0: array[], 1: int} [rows, total_matching]
     */
    protected function query_entries( $args, $limit = null, $offset = 0 ) {
        global $wpdb;

        $entries_table = $wpdb->prefix . 'nx_entries';
        $posts_table   = $wpdb->prefix . 'nx_posts';

        // Default to both form sources; allow narrowing to one of them.
        $sources = $this->form_sources();
        if ( ! empty( $args['source'] ) && in_array( $args['source'], $sources, true ) ) {
            $sources = array( $args['source'] );
        }

        $placeholders = implode( ',', array_fill( 0, count( $sources ), '%s' ) );
        $where        = array( "e.source IN ({$placeholders})" );
        $values       = $sources;

        if ( ! empty( $args['nx_id'] ) ) {
            $where[]  = 'e.nx_id = %d';
            $values[] = (int) $args['nx_id'];
        }
        if ( isset( $args['search'] ) && '' !== $args['search'] ) {
            $where[]  = '(e.data LIKE %s OR e.created_at LIKE %s)';
            $like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
            $values[] = $like;
            $values[] = $like;
        }

        $where_sql = implode( ' AND ', $where );

        // Total matching (before pagination).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared below; only $wpdb->prefix table names and the placeholder list are interpolated.
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$entries_table} e WHERE {$where_sql}", ...$values ) );

        $limit_sql   = '';
        $page_values = $values;
        if ( null !== $limit ) {
            $limit_sql     = ' LIMIT %d OFFSET %d';
            $page_values[] = (int) $limit;
            $page_values[] = max( 0, (int) $offset );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared below; only $wpdb->prefix table names and the placeholder list are interpolated.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT e.entry_id, e.nx_id, e.source, e.data, e.created_at, p.title AS notification_name
                 FROM {$entries_table} e
                 LEFT JOIN {$posts_table} p ON e.nx_id = p.nx_id
                 WHERE {$where_sql}
                 ORDER BY e.created_at DESC{$limit_sql}",
                ...$page_values
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return array( is_array( $rows ) ? $rows : array(), $total );
    }

    /**
     * Flatten a raw entry row into the response shape. `message` is always
     * present; NotificationX Pro adds `name` and `email` through
     * `nx_feedback_entries_item` (context `mcp`).
     *
     * @param array $row Raw DB row (entry_id, nx_id, source, data, created_at, notification_name).
     * @return array
     */
    protected function map_entry_row( $row ) {
        $data = $this->entry_data( $row );

        $nx_id = isset( $row['nx_id'] ) ? (int) $row['nx_id'] : 0;
        $title = ! empty( $row['notification_name'] )
            ? $row['notification_name']
            /* translators: %d: notification id. */
            : sprintf( __( 'Notification #%d', 'notificationx' ), $nx_id );

        $entry = array(
            'entry_id'     => isset( $row['entry_id'] ) ? (int) $row['entry_id'] : 0,
            'nx_id'        => $nx_id,
            'notification' => $title,
            'source'       => isset( $row['source'] ) ? $row['source'] : '',
            'created_at'   => isset( $row['created_at'] ) ? $row['created_at'] : '',
        );

        $entry['message'] = isset( $data['message'] ) ? $data['message'] : '';

        return Popup::entry_item( $entry, $data, 'mcp' );
    }
}

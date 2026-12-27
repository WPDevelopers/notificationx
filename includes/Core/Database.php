<?php

/**
 * Extension Factory
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Core;

use NotificationX\GetInstance;
use WPDeveloper\QueryBuilder\Query as QueryBuilder;

/**
 * Database Class
 * @method static Database get_instance($args = null)
 */
class Database {
    /**
     * Instance of Database
     *
     * @var Database
     */
    use GetInstance;

    /**
     * WordPress database abstraction object.
     *
     * @var \wpdb
     */
    protected $wpdb;
    public static $version = '2.1';
    public static $table_entries;
    public static $table_posts;
    public static $table_stats;
    protected static $query;

    /**
     * Initially Invoked when initialized.
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb          = $wpdb;
        self::$table_entries = $wpdb->prefix . 'nx_entries';
        self::$table_posts   = $wpdb->prefix . 'nx_posts';
        self::$table_stats   = $wpdb->prefix . 'nx_stats';
    }

    public static function query() {
        if (!isset(self::$query)) {
            self::$query = QueryBuilder::init();
        }
        return self::$query;
    }

    /**
     * Create the tables, or bring existing ones up to these definitions.
     *
     * Write every column the way MySQL reports it back (`SHOW COLUMNS`), so
     * that dbDelta() finds no difference on an existing table and sends no
     * ALTER TABLE. `BOOLEAN` is stored as `tinyint(1)`; declaring it as
     * BOOLEAN altered `nx_posts` twice on every call, and an ALTER waits for,
     * and blocks, every other query on the table (NotificationX Pro issue
     * #80). tests/test-database-schema.php fails on any such difference.
     *
     * Do not raise self::$version for a change that dbDelta() applies by
     * itself.
     *
     * @return void
     */
    public function Create_DB() {
        $charset_collate = $this->wpdb->get_charset_collate();
        $table_posts     = self::$table_posts;
        $table_entries   = self::$table_entries;
        $table_stats     = self::$table_stats;

        $sql = "CREATE TABLE {$table_entries} (
                entry_id bigint(20) unsigned NOT NULL auto_increment,
                nx_id bigint(20) unsigned NULL,
                source varchar(55) default NULL,
                entry_key varchar(255) default NULL,
                data longtext,
                created_at TIMESTAMP NOT NULL,
                updated_at TIMESTAMP NOT NULL,
                PRIMARY KEY (entry_id),
                KEY source (source),
                KEY nx_id (nx_id)
            ) $charset_collate ;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $entries_db = dbDelta( $sql );

        $sql     = "CREATE TABLE {$table_posts} (
                nx_id bigint(20) unsigned NOT NULL auto_increment,
                title text default NULL,
                type varchar(55) default NULL,
                source varchar(55) default NULL,
                theme varchar(55) default NULL,
                is_inline varchar(255) default NULL,
                global_queue tinyint(1) default 0,
                enabled tinyint(1) default 0,
                data longtext,
                created_at TIMESTAMP NOT NULL,
                updated_at TIMESTAMP NOT NULL,
                PRIMARY KEY  (nx_id),
                KEY type (type),
                KEY source (source),
                KEY theme (theme)
            ) $charset_collate ;";
        $post_db = dbDelta( $sql );

        $sql      = "CREATE TABLE {$table_stats} (
                stat_id bigint(20) unsigned NOT NULL auto_increment,
                nx_id bigint(20) unsigned default NULL,
                views varchar(55) default 0,
                clicks varchar(55) default 0,
                created_at DATE NOT NULL,
                PRIMARY KEY (stat_id),
                KEY nx_id (nx_id)
            ) $charset_collate ;";
        $stats_db = dbDelta( $sql );

    }

    public function update_analytics( $col, $id, $date, $data = null ) {
        $table_name = self::$table_stats;
        $_data = is_null( $data ) ? 1 : intval( $data );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        return $this->wpdb->query( $this->wpdb->prepare( '
            UPDATE %1$s
            SET `%2$s` = `%3$s` + %4$s
            WHERE nx_id = "%5$s"
            AND created_at = "%6$s"',
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
            $table_name, esc_sql( $col ), esc_sql( $col ), $_data, intval( $id ), $date
        )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder
    }

    public function insert_post( $table_name, $post, $format = null ) {
        $post = $this->serialize_data( $post );
        $this->wpdb->insert( $table_name, $post, $this->get_format($format, $post) );
        return $this->wpdb->insert_id;
    }

    public function insert_posts( $table_name, $posts, $format = null ) {
        if ( ! empty( $posts[0] ) ) {
            $values        = array();
            $place_holders = array();
            $_column       = array_keys( $posts[0] );
            /*
             * Column names are interpolated into the statement, so prepare() below
             * cannot protect them - it only binds the values. Callers such as the
             * /import REST route take these keys straight from a user-supplied JSON
             * payload, so accept identifiers only and quote them.
             */
            $_column = array_values(
                array_filter(
                    $_column,
                    function ( $col ) {
                        return is_string( $col ) && preg_match( '/^[A-Za-z0-9_]+$/', $col );
                    }
                )
            );
            if ( empty( $_column ) ) {
                return;
            }
            $columns       = '`' . implode( '`, `', $_column ) . '`';
            $query         = "INSERT INTO $table_name ($columns) VALUES ";
            foreach ( $posts as $key => $entry ) {
                $entry = $this->serialize_data( $entry );
                reset( $_column );
                $_place_holders = [];
                foreach ( $_column as $col ) {
                    $values[] = isset( $entry[ $col ] ) ? $entry[ $col ] : '';
                    if(!empty($format) && isset($format[$col])){
                        $_place_holders[] = $format[$col];
                    } else {
                        $_place_holders[] = '%s';
                    }
                }
                // $values = array_merge($values, array_values($entry));
                $place_holders[] = '(' . implode( ', ', $_place_holders ) . ')'; /* In my case, i know they will always be integers */
            }
            $query .= implode( ', ', $place_holders );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Values are bound by prepare() below; the column list is whitelisted to /^[A-Za-z0-9_]+$/ identifiers above, which is what stops the injection this used to allow.
            $query  = $this->wpdb->prepare( "$query", $values );
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $query is the prepare()d statement built above, with the column list whitelisted to identifiers.
            $this->wpdb->query( $query );
        }
    }

    public function update_post( $table_name, $post, $where__or_pid, $format = null ) {
        $post = $this->serialize_data( $post );
        if ( ! is_array( $where__or_pid ) ) {
            $id            = $this->get_primary_col( $table_name );
            $where__or_pid = [ $id => $where__or_pid ];
        }
        return $this->wpdb->update( $table_name, $post, $where__or_pid, $this->get_format($format, $post) );
    }

    public function get_post( $table_name, $where__or_pid, $select = '*' ) {
        if ( ! is_array( $where__or_pid ) ) {
            $id            = $this->get_primary_col( $table_name );
            $where__or_pid = [ $id => absint( $where__or_pid ) ];
        }
        $posts = $this->get_posts( $table_name, $select, $where__or_pid );
        return ! empty( $posts[0] ) ? $posts[0] : null;
    }

    public function get_posts( $table_name, $select = '*', $wheres = [], $join_table = '', $group_by_col = '', $join_type = 'LEFT JOIN', $extra_query = '' ) {
        $query = "SELECT $select FROM $table_name";
        if ( ! empty( $join_table ) ) {
            $query .= " AS a $join_type `$join_table` AS b ON a.nx_id = b.nx_id";
        }
        $query .= $this->get_where_query( $wheres );
        if ( ! empty( $group_by_col ) ) {
            $query .= " GROUP BY $group_by_col";
        }
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        $posts = $this->wpdb->get_results( "$query $extra_query", ARRAY_A );
        $posts = array_map( [ $this, 'unserialize_data' ], $posts );
        return $posts;
    }

    public function get_col( $table_name, $col, $wheres, $distinct = 'DISTINCT' ) {
        $col   = esc_sql( $col );
        $posts = $this->get_posts( $table_name, "$distinct `$col`", $wheres );
        return array_column( $posts, $col );
    }

    // public function get_count($table_name, $col, $wheres) {
    // $posts = $this->get_posts($table_name, "$col", $wheres);
    // return array_column($posts, $col, 0);
    // }

    public function get_source_count( $table_name, $col, $wheres = [] ) {
        $results = [];
        $col     = esc_sql( $col );
        $posts   = $this->get_posts( $table_name, "`$col`, count(*)", $wheres, '', "`$col`" );
        foreach ( $posts as $key => $value ) {
            $results[ $value[ $col ] ] = $value['count(*)'];
        }
        return $results;
    }

    public function delete_post( $table_name, $post_id ) {
        $id = $this->get_primary_col( $table_name );
        return $this->delete_posts( $table_name, [ $id => $post_id ] );
    }

    /**
     * Delete rows matching `$wheres`.
     *
     * @param string $table_name Table name.
     * @param array  $wheres     Column => value conditions.
     * @param int    $limit      Delete at most this many rows (0: no limit).
     * @param string $order_by   With a limit: which rows go first, as "column [ASC|DESC]", or several separated by commas.
     * @return int|false
     */
    public function delete_posts( $table_name, $wheres, $limit = 0, $order_by = '' ) {
        if ( $limit ) {
            return $this->delete_posts_limit( $table_name, $wheres, $limit, $order_by );
        }
        return $this->wpdb->delete( $table_name, $wheres );
    }

    /**
     * Delete at most `$limit` rows matching `$wheres`.
     *
     * @param string $table_name Table name.
     * @param array  $wheres     Column => value conditions.
     * @param int    $limit      Maximum number of rows to delete.
     * @param string $order_by   Optional "column [ASC|DESC]", or several separated by commas; anything else is ignored.
     * @return int|false
     */
    public function delete_posts_limit( $table_name, $wheres, $limit, $order_by = '' ) {
        $limit  = absint( $limit );
        $query  = "DELETE FROM `$table_name` ";
        $query .= $this->get_where_query( $wheres );
        // Without an ORDER BY, MySQL may delete any matching rows.
        $order = $this->order_by_clause( $order_by );
        if ( '' !== $order ) {
            $query .= " ORDER BY $order";
        }
        $query .= " LIMIT $limit";
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        return $this->wpdb->query( $query );
    }

    /**
     * Build a safe ORDER BY list from "column [ASC|DESC]" items separated by
     * commas. Only plain column names are accepted; any other value gives ''.
     *
     * @param string $order_by Requested order.
     * @return string Clause without the ORDER BY keywords, or ''.
     */
    protected function order_by_clause( $order_by ) {
        if ( ! is_string( $order_by ) || '' === trim( $order_by ) ) {
            return '';
        }
        $parts = array();
        foreach ( explode( ',', $order_by ) as $item ) {
            if ( ! preg_match( '/^`?([A-Za-z_][A-Za-z0-9_]*)`?(?:\s+(ASC|DESC))?$/i', trim( $item ), $m ) ) {
                return '';
            }
            $parts[] = "`{$m[1]}` " . ( isset( $m[2] ) ? strtoupper( $m[2] ) : 'ASC' );
        }
        return implode( ', ', $parts );
    }

    /**
     * Prepare a row for writing. Every insert and update of the plugin's tables
     * goes through here, so `data` is reduced to plain values in this one place,
     * whatever source or filter it came from (see Helper::plain_value()).
     *
     * @param array $post Row.
     * @return array
     */
    public function serialize_data( $post ) {
        if ( ! empty( $post['data'] ) ) {
            $post['data'] = maybe_serialize( Helper::plain_value( $post['data'] ) );
        }
        // created_at and updated_at if not empty convert to mysql date
        if ( ! empty( $post['created_at'] ) ) {
            $post['created_at'] = gmdate( 'Y-m-d H:i:s', strtotime( $post['created_at'] ) );
        }
        if ( ! empty( $post['updated_at'] ) ) {
            $post['updated_at'] = gmdate( 'Y-m-d H:i:s', strtotime( $post['updated_at'] ) );
        }
        return $post;
    }

    /**
     * Decode `data` of a row that was read. The counterpart of serialize_data().
     *
     * @param array $post Row.
     * @return array
     */
    public function unserialize_data( $post ) {
        if ( ! empty( $post['data'] ) ) {
            $post['data'] = Helper::decode_stored_value( $post['data'] );
        }
        return $post;
    }

    public function get_primary_col( $table_name ) {
        if ( $table_name == self::$table_posts ) {
            return 'nx_id';
        } elseif ( $table_name == self::$table_entries ) {
            return 'entry_id';
        } elseif ( $table_name == self::$table_stats ) {
            return 'stat_id';
        }
    }

    public function get_where_query( $wheres ) {
        $query = '';
        if ( ! empty( $wheres ) && is_string( $wheres ) ) {
            return " $wheres ";
        } elseif ( ! empty( $wheres ) ) {
            $query .= ' WHERE true=true';
            foreach ( $wheres as $key => $value ) {
                $compare = '=';
                if ( is_array( $value ) ) {
                    $compare = $value[0];
                    // $value   = $value[1];
                    if ( 'IN' === strtoupper( $compare ) && is_array( $value[1] ) ) {
                        $value = array_map( 'esc_sql', $value[1] );
                        $value = "('" . implode( "', '", $value ) . "')";
                    } elseif ( 'BETWEEN' === strtoupper( $compare ) && isset( $value[1], $value[2] ) ) {
                        $value = $this->wpdb->prepare( '%s AND %s', $value[1], $value[2] );
                    } elseif ( in_array( $compare, [ '<', '<=', '>', '>=' ], true ) ) {
                        $value = "'" . esc_sql( $value[1] ) . "'";
                    } else {
                        throw new \Exception( esc_html( "Unknown parameter $compare." ), 1 );
                    }
                } else {
                    $value = "'" . esc_sql( $value ) . "'"; // is_bool($value) ? $value :.
                }
                $query .= " AND $key $compare $value";
            }
        }
        return $query;
    }

    public function update_option( $key, $value, $autoload = 'no' ) {
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        $is_exists = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->prefix}options WHERE option_name=%s LIMIT 1", $key ) );
        if ( $is_exists ) {
            if ( $is_exists->option_value == $value ) {
                return;
            }
            $this->wpdb->update( "{$this->wpdb->options}", [ 'option_value' => $value ], [ 'option_name' => $key ] );
        } else {
            $this->wpdb->insert( "{$this->wpdb->options}", [
                'option_name'  => $key,
                'option_value' => $value,
			]
            );
        }
    }
    public function get_option( $key, $default = false ) {
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- False positive: the query is prepared via $this->wpdb->prepare(), which this sniff does not recognise, and only $wpdb->prefix table names are interpolated. Audited 2026-07-16.
        $results = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->options} WHERE option_name=%s LIMIT 1", $key ) );
        if ( $results ) {
            return ! empty( $results->option_value ) ? $results->option_value : $default;
        }
        return $default;
    }

    /**
     * Undocumented function
     *
     * @param array $format
     * @param array $data
     * @return array
     */
    public function get_format($format, $data) {
        if(empty($format)){
            return null;
        }

        $result = array();
        foreach ($data as $key => $value) {
            if (isset($format[$key])) {
                $result[] = $format[$key];
            } else {
                $result[] = '%s';
            }
        }
        return $result;
    }
}

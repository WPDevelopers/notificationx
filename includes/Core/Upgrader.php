<?php

/**
 * Extension Factory
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Core;

use NotificationX\GetInstance;
use NotificationX\NotificationX;

/**
 * @method static Upgrader get_instance($args = null)
 */
class Upgrader {
    /**
     * Instance of Upgrader
     *
     * @var Upgrader
     */
    use GetInstance;

    protected $database;

    /**
     * Option holding the newest plugin version that has run on this site.
     *
     * Written only when the running version is newer than the stored one.
     * While an update is being rolled out, servers with the old and the new
     * version share one database; a marker that every version overwrites with
     * its own number never settles, and each write re-ran the upgrade steps
     * on the next request of the other side (NotificationX Pro issue #80).
     */
    const VERSION_OPTION = 'nx_free_installed_version';

    /**
     * The marker of the versions before VERSION_OPTION existed. They overwrite
     * it with their own number whenever it differs, so this code must leave it
     * alone: it is read to seed VERSION_OPTION and written only when missing.
     */
    const LEGACY_VERSION_OPTION = 'nx_free_version';

    /**
     * Set once the Verified Card credit has been turned off on notifications
     * saved with the old default (#242, G-11). A flag, not a version check, so
     * the step runs exactly once whatever version a site comes from.
     */
    const VC_CREDIT_OFF_OPTION = 'nx_vc_credit_default_off_done';

    /**
     * Initially Invoked when initialized.
     */
    public function __construct() {
        $this->database  = Database::get_instance();
        $stored_version  = $this->database->get_option( self::VERSION_OPTION );
        // A site updated from a version without VERSION_OPTION has only the legacy marker.
        $nx_free_version = $stored_version ? $stored_version : $this->database->get_option( self::LEGACY_VERSION_OPTION );
        $nx_db_version   = $this->database->get_option('nx_db_version');

        // Backward compatibility: installs that already ran NotificationX
        // before the first-activation flag existed must not be treated as a
        // first-ever activation when they are re-activated, or they would be
        // pushed into the Setup Wizard again. A stored free version proves the
        // plugin has run here before, so seed the flag once.
        if ( $nx_free_version && ! NotificationX::has_activated_before() ) {
            update_option( NotificationX::FIRST_ACTIVATION_OPTION, time(), 'no' );
        }

        // Show milestone notification only for 3.1.10
        $force_milstone = get_option('notificationx_force_milestone', '');
        if ( version_compare( NOTIFICATIONX_VERSION, '3.1.10', '==' ) && empty($force_milstone) ) {
            delete_option('notificationx_milestone_level');
        }

        // Show popup notification only for 3.1.10 
        $force_popup = get_option('nx_force_popup_dismissed', '');
        if ( version_compare( NOTIFICATIONX_VERSION, '3.1.10', '==' ) && empty($force_popup) ) {
            delete_option('nx_initial_popup_dismissed');
        }

        $_is_table_created = false;
        // Only for an older schema: a server still on the previous plugin
        // version must not run this again because a newer one already did.
        if ($nx_db_version === false || version_compare( $nx_db_version, Database::$version, '<' )) {
            try {
                Database::get_instance()->Create_DB();
                $this->database->update_option('nx_db_version', Database::$version, 'no');
                $_is_table_created = true;
            } catch (\Exception $th) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate failure logging, not debug output.
                error_log('NX: Database Creation Failed');
            }
        }

        if((!$nx_free_version || version_compare($nx_free_version, '2.0.0', '<')) && $_is_table_created ){
            try {
                Migration::get_instance();
                $this->database->update_option('notificationx_2x_upgraded', true, 'no');
            } catch (\Exception $th) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate failure logging, not debug output.
                error_log('NX: Migration Failed');
            }
            $this->record_version();
            $stored_version = NOTIFICATIONX_VERSION;
        } elseif(!$nx_free_version && $_is_table_created ){
            $this->record_version();
            $stored_version = NOTIFICATIONX_VERSION;
        }
        if ( version_compare($nx_free_version, '2.8.0', '<=') ) {
            $this->migrate_for_donation();
        }
        if ( ! $stored_version || version_compare( $stored_version, NOTIFICATIONX_VERSION, '<' ) ) {
            // The onboarding Setup Wizard is only launched for new users on fresh
            // activation (handled by the activation redirect in NotificationX.php).
            // Existing users updating the plugin should NOT be sent through the
            // wizard again, so we only bump the stored version here.
            //
            // Never on a newer stored version (see VERSION_OPTION). The builder
            // cache is not cleared here: its key holds the plugin version, so
            // the new version does not read what the old one cached.
            $this->record_version();
        }

        // Decide the corner spacing default once. Only a fresh install (no stored
        // version and no notifications, so not a migrated 1.x site either) gets the
        // new spacing; every existing site keeps its layout until an admin opts in.
        $settings = \NotificationX\Admin\Settings::get_instance();
        if ( '__unset__' === $settings->get( 'settings.corner_spacing_v2', '__unset__' ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time count on a plugin table name, no user input.
            $has_notifications = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . Database::$table_posts ) > 0;
            $settings->set( 'settings.corner_spacing_v2', ! $nx_free_version && ! $has_notifications );
        }

        $this->maybe_turn_off_vc_credit();
    }

    /**
     * One-time step (#242, G-11): the "Verified by NotificationX" credit used
     * to default to on, so a stored "on" was the default, not the owner's
     * choice. Turn it off once on every notification that has it on; nothing
     * else in a notification changes. Runs once (VC_CREDIT_OFF_OPTION); an
     * owner who turns the credit on afterwards keeps it.
     *
     * @param int $batch Rows read per query.
     * @return int Number of notifications changed.
     */
    public function maybe_turn_off_vc_credit( $batch = 200 ) {
        if ( get_option( self::VC_CREDIT_OFF_OPTION ) ) {
            return 0;
        }
        $batch   = max( 1, absint( $batch ) );
        $changed = 0;
        $last_id = 0;
        do {
            $rows = $this->database->get_posts(
                Database::$table_posts,
                'nx_id, data',
                array( 'nx_id' => array( '>', $last_id ) ),
                '',
                '',
                'LEFT JOIN',
                'ORDER BY nx_id ASC LIMIT ' . $batch
            );
            foreach ( $rows as $row ) {
                $last_id = (int) $row['nx_id'];
                $data    = isset( $row['data'] ) ? $row['data'] : null;
                if ( ! is_array( $data ) || ! array_key_exists( 'vc_show_credit', $data ) ) {
                    continue;
                }
                if ( ! filter_var( $data['vc_show_credit'], FILTER_VALIDATE_BOOLEAN ) ) {
                    continue;
                }
                $data['vc_show_credit'] = false;
                $this->database->update_post( Database::$table_posts, array( 'data' => $data ), $last_id );
                ++$changed;
            }
            $read = count( $rows );
        } while ( $read === $batch );

        update_option( self::VC_CREDIT_OFF_OPTION, time(), true );
        return $changed;
    }

    /**
     * Store the running version as the newest that has run on this site.
     *
     * @return void
     */
    protected function record_version() {
        $this->database->update_option( self::VERSION_OPTION, NOTIFICATIONX_VERSION, 'no' );
        // After a downgrade, a site without the legacy marker would look like
        // a first install to the older version. Add it once; an existing value
        // belongs to the versions that still write it.
        if ( ! $this->database->get_option( self::LEGACY_VERSION_OPTION ) ) {
            $this->database->update_option( self::LEGACY_VERSION_OPTION, NOTIFICATIONX_VERSION, 'no' );
        }
    }

    /**
     * Clear the cached builder fields and the field list derived from them.
     * NotificationX::clear_builder_cache() does the work, through the action
     * delete_transient() fires for this name.
     *
     * @return void
     */
    public function clear_transient(){
        delete_transient( NotificationX::BUILDER_FIELDS_TRANSIENT );
    }

    public function migrate_for_donation() {
        $posts = Database::get_instance()->get_col( Database::$table_posts, 'data', ['type'  => 'donation'] );

        if ( ! empty( $posts ) ) {
            foreach( $posts as $post ) {
                if ( isset( $post['notification-template']['first_param'] ) && $post['notification-template']['first_param'] === 'tag_sales_count' ) {
                    $post['notification-template']['first_param'] = 'tag_donation_count';
                    Database::get_instance()->update_post( Database::$table_posts, ['data' => $post], $post['nx_id'] );
                }
            }
        }
    }
}

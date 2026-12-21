<?php
/**
 * `php -S` router for rolling-update.js. One instance plays one web server of
 * a site that is being updated: it serves the local WordPress with its own
 * plugin directory (NX_E2E_SET) against the copy of the database that all
 * instances share (NX_E2E_DB), and appends one line per request to NX_E2E_LOG
 * saying what the request wrote.
 *
 * It never runs against any other database: the request ends early when the
 * connection is not to NX_E2E_DB.
 *
 * @package NotificationX
 */

// phpcs:disable -- Test harness, not plugin code: it runs outside WordPress conventions on purpose.

$nx_e2e = array(
	'set'  => getenv( 'NX_E2E_SET' ),
	'root' => getenv( 'NX_E2E_ROOT' ),
	'wp'   => rtrim( (string) getenv( 'NX_E2E_WP_PATH' ), '/' ),
	'db'   => getenv( 'NX_E2E_DB' ),
	'log'  => getenv( 'NX_E2E_LOG' ),
	't0'   => hrtime( true ),
);
foreach ( array( 'set', 'root', 'wp', 'db', 'log' ) as $nx_e2e_key ) {
	if ( empty( $nx_e2e[ $nx_e2e_key ] ) ) {
		http_response_code( 500 );
		echo 'rolling-update-router.php: NX_E2E_' . strtoupper( $nx_e2e_key ) . ' is not set.';
		return true;
	}
}
if ( 0 !== strpos( $nx_e2e['db'], 'nx_e2e_' ) ) {
	http_response_code( 500 );
	echo 'rolling-update-router.php: refusing a database whose name does not start with nx_e2e_.';
	return true;
}

$nx_e2e_path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $nx_e2e_path && is_file( $nx_e2e['wp'] . $nx_e2e_path ) && '.php' !== substr( $nx_e2e_path, -4 ) ) {
	return false;
}

// Defined before wp-config.php, so its own define() calls for these are ignored.
define( 'DB_NAME', $nx_e2e['db'] );
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_LOG', false );
define( 'SAVEQUERIES', true );
// Nothing may leave this machine or start a second request behind the test's back.
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'WP_PLUGIN_DIR', $nx_e2e['root'] . '/' . $nx_e2e['set'] . '/plugins' );
error_reporting( E_ALL & ~E_WARNING & ~E_DEPRECATED & ~E_NOTICE );
ini_set( 'display_errors', '0' );

register_shutdown_function(
	function () use ( $nx_e2e ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || $wpdb->dbname !== $nx_e2e['db'] ) {
			return;
		}
		$row = array(
			'id'          => isset( $_SERVER['HTTP_X_NX_E2E_ID'] ) ? (string) $_SERVER['HTTP_X_NX_E2E_ID'] : '',
			'set'         => $nx_e2e['set'],
			'free'        => defined( 'NOTIFICATIONX_VERSION' ) ? NOTIFICATIONX_VERSION : null,
			'pro'         => defined( 'NOTIFICATIONX_PRO_VERSION' ) ? NOTIFICATIONX_PRO_VERSION : null,
			'ms'          => round( ( hrtime( true ) - $nx_e2e['t0'] ) / 1e6, 1 ),
			'status'      => http_response_code(),
			'alter'       => 0,
			'alter_ms'    => 0,
			'markers'     => array(),
			'cache'       => 0,
			'cache_bytes' => 0,
			'cache_ms'    => 0,
		);
		foreach ( (array) $wpdb->queries as $query ) {
			$sql = ltrim( $query[0] );
			if ( 0 === stripos( $sql, 'ALTER TABLE' ) ) {
				++$row['alter'];
				$row['alter_ms'] += $query[1] * 1000;
				continue;
			}
			if ( ! preg_match( '/^(INSERT|UPDATE|DELETE)\b/i', $sql ) ) {
				continue;
			}
			if ( preg_match( '/nx_builder_(?:fields|field_names|cache_generation)/', $sql ) ) {
				++$row['cache'];
				$row['cache_bytes'] += strlen( $sql );
				$row['cache_ms']    += $query[1] * 1000;
			} elseif ( preg_match( '/nx_(free_installed_version|free_version|pro_installed_version|pro_version|pro_tables_version|pro_db_verified|db_version)/', $sql, $match ) ) {
				$row['markers'][] = $match[1];
			}
		}
		$row['alter_ms'] = round( $row['alter_ms'], 1 );
		$row['cache_ms'] = round( $row['cache_ms'], 1 );
		file_put_contents( $nx_e2e['log'], json_encode( $row ) . "\n", FILE_APPEND | LOCK_EX );
	}
);

// Answer as the site itself, so WordPress builds the same URLs as on the real host.
$nx_e2e_site = parse_url( (string) getenv( 'NX_E2E_SITE_URL' ) );
if ( ! empty( $nx_e2e_site['host'] ) ) {
	$_SERVER['HTTP_HOST'] = $nx_e2e_site['host'] . ( isset( $nx_e2e_site['port'] ) ? ':' . $nx_e2e_site['port'] : '' );
	if ( isset( $nx_e2e_site['scheme'] ) && 'https' === $nx_e2e_site['scheme'] ) {
		$_SERVER['HTTPS'] = 'on';
	}
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $nx_e2e['wp'] . '/index.php';
chdir( $nx_e2e['wp'] );
require $nx_e2e['wp'] . '/index.php';

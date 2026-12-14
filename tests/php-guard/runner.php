<?php
/**
 * PHP guard test runner (#197). Run as a separate PHP process by
 * tests/test-php-guard.php, never by PHPUnit itself.
 *
 * It loads plugin main files the way WordPress does (in the global scope, in
 * the given order) with a few stub WordPress functions, and with
 * NOTIFICATIONX_TEST_PHP_VERSION set to a simulated PHP version. It then prints
 * JSON: the files that were loaded, the NotificationX classes and constants that
 * exist, the hooks that were added, and what the admin notice hooks print.
 *
 * Argument 1: base64 of a JSON object:
 *   files   list of plugin main files to load, in order
 *   php     simulated PHP version
 *   active  active_plugins option
 *   plugins what get_plugins() returns
 *   caps    capabilities the current user has
 *   network   true to act on the network admin screen of a multisite
 *   multisite true for a multisite (default: the value of network)
 *   fire    hooks to run, in order, before the admin notices
 *
 * @package NotificationX
 */

// phpcs:disable -- Test tool with stub functions; not plugin code.

$nxg_cfg = json_decode( base64_decode( $argv[1] ), true );

define( 'WPINC', 'wp-includes' );
define( 'ABSPATH', sys_get_temp_dir() . '/nx-php-guard-no-wp/' );
define( 'NOTIFICATIONX_TEST_PHP_VERSION', $nxg_cfg['php'] );

$nxg_hooks = array();
$nxg_calls = array();

function nxg_sorted( $list ) {
	$list = array_values( $list );
	sort( $list );
	return $list;
}
function nxg_callback_name( $cb ) {
	if ( is_string( $cb ) ) {
		return $cb;
	}
	if ( is_array( $cb ) ) {
		return ( is_object( $cb[0] ) ? get_class( $cb[0] ) : $cb[0] ) . '::' . $cb[1];
	}
	return 'closure';
}
function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['nxg_hooks'][] = array( 'hook' => $hook, 'callback' => nxg_callback_name( $cb ), 'priority' => $priority, 'cb' => $cb );
	return true;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	return add_action( $hook, $cb, $priority, $args );
}
function do_action( $hook ) {
	$run = array();
	foreach ( $GLOBALS['nxg_hooks'] as $n => $h ) {
		if ( $h['hook'] === $hook ) {
			$run[ sprintf( '%05d-%05d', $h['priority'], $n ) ] = $h['cb'];
		}
	}
	ksort( $run );
	foreach ( $run as $cb ) {
		call_user_func( $cb );
	}
}
function register_activation_hook( $file, $cb ) {
	$GLOBALS['nxg_calls'][] = 'register_activation_hook:' . nxg_callback_name( $cb );
}
function register_deactivation_hook( $file, $cb ) {
	$GLOBALS['nxg_calls'][] = 'register_deactivation_hook:' . nxg_callback_name( $cb );
}
function add_shortcode( $tag, $cb ) {
	$GLOBALS['nxg_calls'][] = 'add_shortcode:' . $tag . ':' . nxg_callback_name( $cb );
}
function deactivate_plugins( $plugins ) {
	$GLOBALS['nxg_calls'][] = 'deactivate_plugins';
}
function get_option( $name, $default = false ) {
	return 'active_plugins' === $name ? $GLOBALS['nxg_cfg']['active'] : $default;
}
function get_site_option( $name, $default = false ) {
	return array();
}
function is_multisite() {
	return isset( $GLOBALS['nxg_cfg']['multisite'] ) ? ! empty( $GLOBALS['nxg_cfg']['multisite'] ) : ! empty( $GLOBALS['nxg_cfg']['network'] );
}
function is_network_admin() {
	return ! empty( $GLOBALS['nxg_cfg']['network'] );
}
function get_plugins() {
	return $GLOBALS['nxg_cfg']['plugins'];
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['nxg_cfg']['caps'], true );
}
function __( $text, $domain = 'default' ) {
	return $text;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function plugins_url( $path = '', $plugin = '' ) {
	return 'http://example.test/wp-content/plugins/' . basename( dirname( $plugin ) ) . '/';
}
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

// PHP errors raised by the plugin files (while loading, in hooks and in the
// notices) are collected here, not printed; startup messages of the PHP
// binary itself are not counted.
$nxg_errors = array();
set_error_handler(
	function ( $no, $message, $file, $line ) {
		$GLOBALS['nxg_errors'][] = $message . ' in ' . basename( $file ) . ':' . $line;
		return true;
	}
);

$nxg_before = get_included_files();
foreach ( $nxg_cfg['files'] as $nxg_file ) {
	include $nxg_file;
}
$nxg_loaded = array_values( array_diff( get_included_files(), $nxg_before ) );

$nxg_constants = get_defined_constants( true );
$nxg_out       = array(
	'loaded'    => $nxg_loaded,
	'classes'   => array_values( preg_grep( '/^NotificationX/i', get_declared_classes() ) ),
	'constants' => nxg_sorted( preg_grep( '/^NOTIFICATIONX/', array_keys( $nxg_constants['user'] ) ) ),
	'hooks'     => array_map(
		function ( $h ) {
			return $h['hook'] . ':' . $h['callback'];
		},
		$nxg_hooks
	),
	'calls'     => $nxg_calls,
);

// Hooks to run before the notices, e.g. plugins_loaded.
foreach ( isset( $nxg_cfg['fire'] ) ? $nxg_cfg['fire'] : array() as $nxg_hook ) {
	do_action( $nxg_hook );
}
$nxg_out['classes_after_hooks'] = array_values( preg_grep( '/^NotificationX/i', get_declared_classes() ) );
$nxg_out['hooks_after_hooks']   = array_map(
	function ( $h ) {
		return $h['hook'] . ':' . $h['callback'];
	},
	$nxg_hooks
);

ob_start();
do_action( is_network_admin() ? 'network_admin_notices' : 'admin_notices' );
$nxg_out['notices'] = ob_get_clean();

$nxg_out['errors'] = $nxg_errors;

echo json_encode( $nxg_out );

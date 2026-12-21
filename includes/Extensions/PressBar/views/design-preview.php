<?php
/**
 * Bare page for the builder's Design tab: an Elementor bar's design, as the
 * live site renders it (PressBar::design_preview_setup()).
 *
 * The site's head and footer load Elementor's styles, scripts and fonts as
 * on the live site. The wrapper sets what the live `.nx-bar` gives the
 * design to inherit (centred text, 14px, Open Sans, black), so text and
 * buttons sit where they do on the site. Everything else they print into
 * <body> is hidden, links and forms do nothing, and the page tells the
 * builder its height: `{ type: 'nx-bar-design-preview', height, ready }`,
 * posted only to the admin's origin. `ready` is true from the window's
 * load event on.
 *
 * @package NotificationX\Extensions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nx_bar_preview = isset( $nx_bar_preview ) ? $nx_bar_preview : \NotificationX\Extensions\PressBar\PressBar::get_instance();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
<style id="nx-bar-design-preview-css">
html, body { margin: 0 !important; padding: 0 !important; min-height: 0 !important; height: auto !important; background: transparent !important; overflow: hidden !important; }
body > *:not(#nx-bar-design-preview):not(script):not(style):not(link) { display: none !important; }
#nx-bar-design-preview { display: flow-root; width: 100%; text-align: center; font-size: 14px; font-family: "Open Sans", sans-serif; color: #000; }
</style>
</head>
<body <?php body_class( 'nx-bar-design-preview' ); ?>>
<div id="nx-bar-design-preview">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's rendered design, the same HTML the live bar prints.
echo $nx_bar_preview->design_preview_html();
?>
</div>
<?php wp_footer(); ?>
<script id="nx-bar-design-preview-js">
(function () {
	var origin = <?php echo wp_json_encode( $nx_bar_preview->design_preview_admin_origin() ); ?>;
	var root = document.getElementById( 'nx-bar-design-preview' );
	var ready = false;
	var last = '';
	function send() {
		if ( ! root || ! origin || ! window.parent || window.parent === window ) {
			return;
		}
		var height = Math.ceil( root.getBoundingClientRect().height );
		var key = height + ':' + ready;
		if ( key === last ) {
			return;
		}
		last = key;
		try {
			window.parent.postMessage( { type: 'nx-bar-design-preview', height: height, ready: ready }, origin );
		} catch ( e ) {}
	}
	document.addEventListener( 'click', function ( event ) {
		if ( event.target && event.target.closest && event.target.closest( 'a, button, [role="button"]' ) ) {
			event.preventDefault();
		}
	}, true );
	document.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
	}, true );
	if ( window.ResizeObserver && root ) {
		new window.ResizeObserver( send ).observe( root );
	}
	window.addEventListener( 'resize', send );
	window.addEventListener( 'load', function () {
		ready = true;
		send();
	} );
	send();
})();
</script>
</body>
</html>

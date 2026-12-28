<?php
/**
 * Bare page with only a custom bar's design (PressBar::bar_frame_setup()).
 *
 * A Cross Domain Notice site shows it in a frame inside the bar. It prints the
 * queued styles and scripts itself instead of calling wp_head() and
 * wp_footer(), where other plugins add statistics, chat and cookie banners.
 * The page tells the parent its height and which links are clicked, and takes
 * no messages.
 *
 * @package NotificationX
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$notificationx_bar_frame_html = \NotificationX\Extensions\PressBar\PressBar::get_instance()->render_bar_frame( get_queried_object_id() );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<base target="_top">
<?php
wp_styles()->do_items();
if ( function_exists( 'wp_print_font_faces' ) ) {
    wp_print_font_faces();
}
wp_custom_css_cb();
?>
<style id="nx-bar-frame-css">
html, body { margin: 0 !important; padding: 0 !important; border: 0 !important; min-height: 0 !important; height: auto !important; background: transparent !important; overflow: hidden !important; color-scheme: light; }
html::before, html::after, body::before, body::after { display: none !important; }
#nx-bar-frame { display: flow-root; width: 100%; text-align: center; font-size: 14px; font-family: "Open Sans", sans-serif; color: #000; }
</style>
</head>
<body <?php body_class( 'nx-bar-frame' ); ?>>
<div id="nx-bar-frame">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The rendered design, the same HTML the bar prints on this site.
echo $notificationx_bar_frame_html;
?>
</div>
<?php wp_scripts()->do_items(); ?>
<script id="nx-bar-frame-js" data-no-optimize="1" data-cfasync="false" nowprocket>
(function () {
    var root = document.getElementById( 'nx-bar-frame' );
    var ready = false;
    var last = '';
    if ( window.parent === window ) {
        return;
    }
    function send( message ) {
        message.type = 'nx-bar-frame';
        // Any site may show the bar, and nothing here is private.
        window.parent.postMessage( message, '*' );
    }
    function size() {
        var height = root.getBoundingClientRect().height;
        if ( height + ':' + ready !== last ) {
            last = height + ':' + ready;
            send( { height: height, ready: ready } );
        }
    }
    document.addEventListener( 'click', function ( event ) {
        var target = event.target && event.target.closest ? event.target : null;
        var link = target && target.closest( 'a[href]' );
        var accept = target && target.closest( '#nx-consent-accept' );
        var href = link ? link.getAttribute( 'href' ) : '';
        if ( ! link && ! accept ) {
            return;
        }
        send( {
            click: !! link,
            accept: !! accept,
            hash: '#' === href.charAt( 0 ) && ! event.defaultPrevented ? href : ''
        } );
        // "#section" means the page around the bar, not this one.
        if ( '#' === href.charAt( 0 ) ) {
            event.preventDefault();
        }
    } );
    if ( window.ResizeObserver ) {
        new window.ResizeObserver( size ).observe( root );
    }
    window.addEventListener( 'resize', size );
    window.addEventListener( 'load', function () {
        ready = true;
        size();
    } );
})();
</script>
</body>
</html>

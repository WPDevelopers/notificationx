<?php
/**
 * Bare page for the builder's live preview panel (Preview::panel_template()):
 * the site's head and footer, which print its styles and the NotificationX and
 * add-on scripts, without the page content.
 *
 * @package NotificationX\FrontEnd
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'nx-preview-panel' ); ?>>
<?php wp_footer(); ?>
</body>
</html>

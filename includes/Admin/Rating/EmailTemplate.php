<?php
namespace NotificationX\Admin\Rating;

class EmailTemplate 
{
    public function template_body($data, $frequency) {
        // Only what the user chose to send (#242, G-10): no admin email, user
        // name, site name or site URL.
        $rating     = isset( $data['rating'] ) ? (int) $data['rating'] : 0;
        $review     = isset( $data['review'] ) ? (string) $data['review'] : '';
        $contact    = isset( $data['contact'] ) && is_email( $data['contact'] ) ? $data['contact'] : '';
        $wp_version = get_bloginfo( 'version' );
        $nx_version = defined( 'NOTIFICATIONX_VERSION' ) ? NOTIFICATIONX_VERSION : '';

        $contact_row = '';
        if ( '' !== $contact ) {
            $contact_row = '
                                                <tr>
                                                    <td colspan="2" style="border-bottom: 1px solid #eee; text-align:left; padding: 6px 15px;">
                                                        <strong style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">Reply to:</strong>
                                                        <a href="mailto:' . esc_attr( $contact ) . '">' . esc_html( $contact ) . '</a>
                                                    </td>
                                                </tr>';
        }

        // phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- False positive for this context: these are HTML email bodies and remote documentation/tutorial links in admin help text, not offloaded plugin assets. Audited 2026-07-16.
        // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- HTML email body; wp_enqueue_style() has no effect in a mail. Audited 2026-07-16.
        $emailTemplate = '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>NotificationX Feedback Received</title>
            <style>
                @media (max-width: 600px) {
                    .notificationx-email-container .notificationx-email-body {
                        width: 100% !important;
                        max-width: 100%;
                    }
                }
            </style>
        </head>
        <body class="notificationx-email-wrapper" style="background-color: #f3f7fa; margin: 0; padding: 0">
        <table class="notificationx-email-container" cellpadding="25" cellspacing="0" border="0" width="100%" align="center"
               bgcolor="#f3f7fa" style="background-color: #f3f7fa; margin: 0; padding: 25px 0 0">
            <tbody>
            <tr>
                <td>
                    <table width="540" cellpadding="0" cellspacing="0" border="0" class="notificationx-email-body" bgcolor="#fff"
                           align="center"
                           style="box-shadow: 0 0 15px rgba(0,0,0,0.15); width: 800px;border-radius: 10px; text-align: left">
                        <tbody>
                        <tr>
                            <td>
                                <table width="100%" cellpadding="0" cellspacing="0" align="center" border="0"
                                       style="border-bottom: 1px solid #eee;">
                                    <tbody>
                                    <tr>
                                        <td style="text-align: center; padding: 20px">
                                            <a href="https://notificationx.com" target="_blank"
                                               style="text-align: center">
                                                <img src="https://notificationx.com/wp-content/uploads/2025/02/NotificationX-300x80.png" alt="NotificationX Logo">
                                            </a>
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <table width="100%" cellpadding="0" cellspacing="0" align="center" border="0">
                                    <tbody>
                                    <tr>
                                        <td style="text-align: center; padding: 20px 10px 10px">
                                            <h3 style="font-size: 20px; font-weight: 700; font-family: Lato, sans-serif; color: #052d3d;">
                                                Feedback Overview</h3>
                                        </td>
                                    </tr>

                                    <tr>
                                        <td>
                                            <table cellpadding="5" cellspacing="2" align="center" border="0" style="border: 1px solid #eee; margin-bottom: 20px; border-collapse: collapse; min-width: 75%">
                                                <tr>
                                                    <td style="border-bottom: 1px solid #eee; padding: 6px 15px">
                                                        <strong style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">Rating:</strong>
                                                        <span style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">
                                                           ' . esc_html( (string) $rating ) . ' ⭐
                                                        </span>
                                                    </td>
                                                </tr>' . $contact_row . '
                                                <tr>
                                                    <td colspan="2" style="border-bottom: 1px solid #eee;text-align:left; padding: 6px 15px;">
                                                        <strong style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">Versions:</strong>
                                                        WordPress ' . esc_html( $wp_version ) . ', NotificationX ' . esc_html( $nx_version ) . '
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td colspan="2" style="text-align:left;padding: 6px 15px">
                                                        <strong style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">Feedback:</strong>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td colspan="2" style="border-bottom: 1px solid #eee;text-align: justify; padding: 8px 15px">
                                                        <span style="font-size: 16px; font-family: Lato, sans-serif; color: #052d3d;">
                                                           ' . nl2br( esc_html( $review ) ) . '
                                                        </span>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
            </tbody>
        </table>
        </body>
        </html>';
        // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
        // phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
        
        return $emailTemplate;
    }
}

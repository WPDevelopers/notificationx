<?php

namespace NotificationX\Admin;

use NotificationX\GetInstance;

class InfoTooltipManager {

    use GetInstance;

    private static $tooltips = [
        'advanced_template' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/notificationx-advanced-template/" target="_blank">Advanced Template</a> works',
            'content' => 'advanceTemplate.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'animation' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/notificationx-advanced-template/" target="_blank">Animation</a> works',
            'content' => 'notificationAnimation.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'button' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/configure-notification-button/" target="_blank">Button</a> works',
            'content' => 'notificationButton.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'custom_css' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/custom-css-in-notificationx/" target="_blank">Custom CSS</a> works',
            'content' => 'customCSS.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'exclude_by' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/how-exclude-by-works-in-notificationx/" target="_blank">Exclude By</a> works',
            'content' => 'excludeBy.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'global_queue_management' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/centralized-queue/" target="_blank">Global Queue Management</a> works',
            'content' => 'globalQueueManagement.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'order_status' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/how-order-status-works/" target="_blank">Order Status</a> works',
            'content' => 'orderStatus.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'random_order' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/random-order-notificationx/" target="_blank">Random Order</a> functions',
            'content' => 'randomOrder.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'reporting_frequency' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/how-reporting-frequency-works/" target="_blank">Reporting Frequency</a> works',
            'content' => 'reportingFrequency.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'show_purchase_of' => [
            'type'    => 'video',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/how-show-purchase-of-works/" target="_blank">Show Purchase Of</a> works',
            'content' => 'showPurchaseOf.mp4',
            'width'   => '704',
            'height'  => '528',
        ],
        'schedule_type' => [
            'type'    => 'content',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/notificationx-advanced-template/" target="_blank">Schedule Type</a> works',
            'content' => '',
            'width'   => '450',
            'height'  => '235',
        ],
        'targeting' => [
            'type'    => 'content',
            'title'   => 'Learn how <a href="https://notificationx.com/docs/how-audience-targeting-works/" target="_blank">Targeting</a> works',
            'content' => '',
            'width'   => '450',
            'height'  => '235',
        ],
        'popup_notification_message_field' => [
            'type'    => 'content',
            'title'   => 'Enable this field to let users send messages or feedback.','notificationx',
            'content' => '',
            'width'   => '450',
            'height'  => '235',
        ],
        'popup_notification_email_field' => [
            'type'    => 'content',
            'title'   => 'Enable this field to collect user\'s email addresses.','notificationx',
            'content' => '',
            'width'   => '450',
            'height'  => '235',
        ],
    ];
    

    /**
     * Get full tooltip HTML for a given feature
     *
     * @param string $id Pro feature ID
     * @return string Full HTML or empty string if not found
     */
    public static function render($id) {
        if (!isset(self::$tooltips[$id])) {
            return '';
        }
        $tooltip = self::$tooltips[$id];
        $html = '<div class="nx-pro-feature-tooltip" style="padding:10px; border:1px solid #ccc; max-width:450px; background:#fff;">';

        // 'image' and 'video' content is a file name in assets/admin/images/help/ (#242 G-14).
        if ($tooltip['type'] === 'video') {
            $html .= sprintf(
                '<video width="%d" height="%d" autoplay loop muted playsinline aria-hidden="true">
                    <source src="%s" type="video/mp4">
                  </video>',
                $tooltip['width'],
                $tooltip['height'],
                esc_url(\NotificationX\Core\Helper::admin_help_asset_url($tooltip['content']))
            );
        } elseif ($tooltip['type'] === 'image') {
            $html .= sprintf(
                '<img src="%s" alt="%s" style="max-width:100%%;">',
                esc_url(\NotificationX\Core\Helper::admin_help_asset_url($tooltip['content'])),
                esc_attr($tooltip['title'])
            );
        } else {
            if( !empty($tooltip['content']) ) {
                $html .= sprintf('<p style="margin-bottom:5px;">%s</p>', wp_kses_post($tooltip['content']));
            }
        }

        if (!empty($tooltip['title'])) {
            $html .= '<h3 style="margin-bottom:5px;">' . wp_kses_post($tooltip['title']);
            $html .= '</h3>';
        }

        $html .= '</div>';
        return $html;
    }
}

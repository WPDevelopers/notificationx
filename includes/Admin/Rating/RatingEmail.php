<?php

namespace NotificationX\Admin\Rating;

use NotificationX\GetInstance;
use WP_REST_Server;

/**
 * This class is responsible for sending weekly email with reports
 * @method static RatingEmail get_instance($args = null)
 *
 * @since 1.4.4
 */
class RatingEmail {
    private static $_namespace   = 'notificationx';
    private static $_version     = 1;
    private static $_mail_sendto = 'support@wpdeveloper.com';

    /**
     * Longest feedback message emailed, in characters.
     */
    const MAX_MESSAGE_LENGTH = 5000;
    /**
     * Instance of RatingEmail
     *
     * @var RatingEmail
     */
    use GetInstance;

    /**
     * Initially Invoked by Default.
     */
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes()
    {
        $namespace = self::_namespace();

        register_rest_route($namespace, '/send-rating', array(
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array($this, 'send_rating'),
                'permission_callback' => array($this, 'can_send_rating'),
                'args'                => [],
            ),
        ));
    }


    /**
     * Set Email Subject
     * By Default, subject will be "Weekly Reporting for NotificationX"
     * Admin can set Custom Subject from NotificationX Advanced Settings Panel
     * @return subject||String
     */
    public function email_subject() {
        $subject = __( "[IMPORTANT] New feedback received from a NotificationX user", 'notificationx' );
        return $subject;
    }

    /**
     * Only users who can use NotificationX may send a rating. The sole caller is
     * the "Rate NotificationX" widget in the admin builder; without this check any
     * visitor could make the site email support@wpdeveloper.com.
     *
     * @return bool
     */
    public function can_send_rating() {
        return current_user_can('read_notificationx');
    }

    /**
     * "Rate NotificationX" widget (#242, G-10).
     *
     * - `dismiss`: hide the widget. Stores the local flag only; nothing is sent.
     * - Otherwise a rating (1-5) and a written message, sent only from the
     *   widget's explicit "Send feedback" step. The email to WPDeveloper holds
     *   the rating, the message, a contact address if the user typed one, and
     *   the WordPress and NotificationX versions. No admin email, user name,
     *   site name or site URL. A rating without a message sends nothing.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response
     */
    public function send_rating($request)
    {
        $params = $request->get_params();

        if ( ! empty( $params['dismiss'] ) ) {
            update_option( 'nx_feedback_shared', true );
            return new \WP_REST_Response(
                array(
                    'success' => true,
                    'message' => 'Hidden',
                ),
                200
            );
        }

        $rating  = isset( $params['rating'] ) && is_scalar( $params['rating'] ) ? intval( $params['rating'] ) : 0;
        $review  = isset( $params['review'] ) && is_string( $params['review'] ) ? trim( sanitize_textarea_field( $params['review'] ) ) : '';
        $contact = isset( $params['contact'] ) && is_string( $params['contact'] ) ? sanitize_email( $params['contact'] ) : '';
        if ( '' !== $contact && ! is_email( $contact ) ) {
            $contact = '';
        }

        if ( $rating < 1 || $rating > 5 ) {
            return new \WP_REST_Response( array( 'message' => 'Invalid rating' ), 400 );
        }
        if ( '' === $review ) {
            return new \WP_REST_Response( array( 'message' => 'Write your feedback first' ), 400 );
        }
        $review = mb_substr( $review, 0, self::MAX_MESSAGE_LENGTH );

        // One email per user every few minutes: the box sends once, so more is
        // a script, and each one lands in WPDeveloper's support inbox.
        $throttle_key = 'nx_feedback_sent_' . get_current_user_id();
        if ( get_transient( $throttle_key ) ) {
            return new \WP_REST_Response( array( 'message' => 'Feedback was just sent. Please try again later.' ), 429 );
        }

        $data = array(
            'rating'  => $rating,
            'review'  => $review,
            'contact' => $contact,
        );

        $template = new EmailTemplate();
        $message  = $template->template_body( $data, 'weekly' );

        $headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: NotificationX <support@wpdeveloper.com>' );
        if ( '' !== $contact ) {
            $headers[] = 'Reply-To: ' . $contact;
        }

        $sent = wp_mail( self::$_mail_sendto, $this->email_subject(), $message, $headers );

        if ( $sent ) {
            set_transient( $throttle_key, 1, 10 * MINUTE_IN_SECONDS );
            update_option( 'nx_feedback_shared', true );
            return new \WP_REST_Response(
                array(
                    'success' => true,
                    'message' => 'Email sent successfully',
                ),
                200
            );
        }
        return new \WP_REST_Response( array( 'message' => 'Failed to send email' ), 500 );
    }



    public static function _namespace(){
        return  self::$_namespace . '/v' . self::$_version;
    }
}
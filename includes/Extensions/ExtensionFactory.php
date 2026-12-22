<?php
/**
 * Extension Factory
 *
 * @package NotificationX\Extensions
 */

namespace NotificationX\Extensions;

use Exception;
use NotificationX\Core\Database;
use NotificationX\GetInstance;
use NotificationX\Core\Modules;
use NotificationX\Types\TypeFactory;

/**
 * ExtensionFactory Class
 *
 * @method static ExtensionFactory get_instance($args = null)
 */
class ExtensionFactory {
    /**
     * Instance of Admin
     *
     * @var Admin
     */
	use GetInstance;

	public $active_items;
	public $types = [];
	public $extensions = [];
	public $extension_classes = [
			'woo_inline'                         => 'NotificationX\Extensions\WooCommerce\WooInline',
			'edd_inline'                         => 'NotificationX\Extensions\EDD\EDDInline',
			'tutor_inline'                       => 'NotificationX\Extensions\Tutor\TutorInline',
			'learndash_inline'                   => 'NotificationX\Extensions\LearnDash\LearnDashInline',
			'learnpress_inline'                  => 'NotificationX\Extensions\LearnPress\LearnPressInline',
			'cf7'                                => 'NotificationX\Extensions\CF7\CF7',
			'convertkit'                         => 'NotificationX\Extensions\ConvertKit\ConvertKit',
			'custom_notification'                => 'NotificationX\Extensions\CustomNotification\CustomNotification',
			'custom_notification_conversions'    => 'NotificationX\Extensions\CustomNotification\CustomNotificationConversions',
			'announcements'                      => 'NotificationX\Extensions\OfferAnnouncement\Announcements',
			'edd'                                => 'NotificationX\Extensions\EDD\EDD',
			'envato'                             => 'NotificationX\Extensions\Envato\Envato',
			'freemius_conversions'               => 'NotificationX\Extensions\Freemius\FreemiusConversions',
			'freemius_reviews'                   => 'NotificationX\Extensions\Freemius\FreemiusReviews',
			'freemius_stats'                     => 'NotificationX\Extensions\Freemius\FreemiusStats',
			'grvf'                               => 'NotificationX\Extensions\GRVF\GravityForms',
			'give'                               => 'NotificationX\Extensions\Give\Give',
			'google'                             => 'NotificationX\Extensions\Google_Analytics\Google_Analytics',
			'live_visitors'                      => 'NotificationX\Extensions\LiveVisitors\LiveVisitors',
			'google_reviews'                     => 'NotificationX\Extensions\Google\GoogleReviews',
			'learndash'                          => 'NotificationX\Extensions\LearnDash\LearnDash',
			'learnpress'                         => 'NotificationX\Extensions\LearnPress\LearnPress',
			'mailchimp'                          => 'NotificationX\Extensions\MailChimp\MailChimp',
			'njf'                                => 'NotificationX\Extensions\NJF\NinjaForms',
			'press_bar'                          => 'NotificationX\Extensions\PressBar\PressBar',
			'tutor'                              => 'NotificationX\Extensions\Tutor\Tutor',
			'wpf'                                => 'NotificationX\Extensions\WPF\WPForms',
			'reviewx'                            => 'NotificationX\Extensions\ReviewX\ReviewX',
			'woocommerce'                        => 'NotificationX\Extensions\WooCommerce\WooCommerce',
			'woocommerce_sales'                  => 'NotificationX\Extensions\WooCommerce\WooCommerceSales',
			'woocommerce_cart_peek'              => 'NotificationX\Extensions\WooCommerce\WooCommerceCartPeek',
			'woocommerce_sales_reviews'          => 'NotificationX\Extensions\WooCommerce\WooCommerceSalesReviews',
			'woocommerce_sales_inline'           => 'NotificationX\Extensions\WooCommerce\WooCommerceSalesInline',
			'woo_reviews'                        => 'NotificationX\Extensions\WooCommerce\WooReviews',
			'wp_comments'                        => 'NotificationX\Extensions\WordPress\WPComments',
			'wp_reviews'                         => 'NotificationX\Extensions\WordPress\WPOrgReview',
			'wp_stats'                           => 'NotificationX\Extensions\WordPress\WPOrgStats',
			'zapier_conversions'                 => 'NotificationX\Extensions\Zapier\ZapierConversions',
			'zapier_email_subscription'          => 'NotificationX\Extensions\Zapier\ZapierEmailSubscription',
			'zapier_reviews'                     => 'NotificationX\Extensions\Zapier\ZapierReviews',
			'exit_intent_custom'                 => 'NotificationX\Extensions\ExitIntent\ExitIntentNotification',
			'elementor_form'                     => 'NotificationX\Extensions\Elementor\From',
			'flashing_tab'                       => 'NotificationX\Extensions\FlashingTab\FlashingTab',
			'fluentform'                         => 'NotificationX\Extensions\FluentForm\FluentForm',
			'youtube'                            => 'NotificationX\Extensions\Google\YouTube',
			'vimeo'                              => 'NotificationX\Extensions\Vimeo\Vimeo',
			'wistia'                             => 'NotificationX\Extensions\Wistia\Wistia',
			'surecart'                           => 'NotificationX\Extensions\SureCart\SureCart',
			'ActiveCampaign'                     => 'NotificationX\Extensions\ActiveCampaign\ActiveCampaign',
			'brevo'                              => 'NotificationX\Extensions\Brevo\Brevo',
			'popup_notification'                 => 'NotificationX\Extensions\Popup\PopupNotification',
			'fluentcart'                         => 'NotificationX\Extensions\FluentCart\FluentCart',
			'fluentcart_inline'                  => 'NotificationX\Extensions\FluentCart\FluentCartInline',
			'gdpr_notification'                  => 'NotificationX\Extensions\GDPR\GDPR_Notification',
			'ccpa_notification'                  => 'NotificationX\Extensions\CCPA\CCPA_Notification',
			'bitintegrations_conversions'        => 'NotificationX\Extensions\BitIntegrations\BitIntegrationsConversions',
			'bitintegrations_email_subscription' => 'NotificationX\Extensions\BitIntegrations\BitIntegrationsEmailSubscription',
			'bitintegrations_reviews' 			 => 'NotificationX\Extensions\BitIntegrations\BitIntegrtionsReviews',
		];

	/**
	 * Initially Invoked when initialized.
	 */
	public function __construct(){
		// GlobalFields::get_instance();
		$this->register_extensions();
	}

	public function register_extensions(){
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reviewed for the NotificationX codebase: acceptable in this context.
		$this->extension_classes = apply_filters( 'nx_extension_classes', $this->extension_classes );
		$type_classes = TypeFactory::get_instance()->types;
		foreach ($this->extension_classes as $extension) {
			// initializing extension.
			if(class_exists($extension)){
				// Skip a source whose Type is not registered, e.g. the Cart Peek
				// stub without NotificationX Pro, which registers that Type.
				$class_vars = get_class_vars($extension);
				if ( isset( $class_vars['types'] ) && is_string( $class_vars['types'] ) && '' !== $class_vars['types'] && ! isset( $type_classes[ $class_vars['types'] ] ) ) {
					continue;
				}
				$obj = $extension::get_instance();
				if(Modules::get_instance()->is_enabled($obj->module)){
					$this->add($obj);
				}
			}
		}
	}

	/**
     * This function is responsible for adding an extension to the extensions array!
     *
     * @param array $extensions
     * @param string $classname
     * @return void
     */
    protected function add( $extension) {
		$this->extensions[ $extension->id ] = $extension;
		$this->types[$extension->types][ $extension->id ] = $extension;
		return $this->extensions;
	}

	/**
	 * Get Extensions data
	 *
	 * @param Extension $extension The notifications type.
	 * @param array     $args Settings arguments for notificationx.
	 * @return array
	 */
	public static function getExtension( Extension $extension, $args = array() ){
		return $extension->get_data( $args );
	}

    /**
     * This function is responsible for getting the extension from loaded extension.
     *
     * @param string $key
     * @return Extension
     */
    public function get( $key ){
        if( empty( $key ) || ! is_string( $key ) ) {
            return false;
        }
		try {
			// A saved notification can name a source no plugin registers now
			// (NotificationX Pro off, or a Pro without that feature): no
			// class, so fall through to `false` without a warning.
			$class = isset( $this->extension_classes[ $key ] ) ? $this->extension_classes[ $key ] : '';
			if ( is_string( $class ) && '' !== $class && class_exists( $class ) ) {
				return $class::get_instance();
			}
		}
		catch (\Exception $e) {

		}
        return isset( $this->extensions[ $key ] ) ? $this->extensions[ $key ] : false;
	}

    /**
     * Whether a source is registered now. A notification saved with a source
     * that isn't (NotificationX Pro off, or a Pro without that feature) is not
     * shown on the site; it stays in the admin list.
     *
     * @since x.x.x
     * @param string $key Source id.
     * @return bool
     */
    public function has_source( $key ) {
        return false !== $this->get( $key );
    }

    /**
     * This function is responsible for getting the extension from loaded extension.
     *
     * @param string $key
     * @return array|bool
     */
    public function get_type( $type ){
        if( empty( $type ) ) {
            return false;
        }
        return isset( $this->types[ $type ] ) ? $this->types[ $type ] : false;
	}

    /**
     * This function is responsible for getting the extension from loaded extension.
     *
     * @param string $key
     * @return array
     */
    public function get_themes_for_type( $type ){
		$themes = [];

		$extensions = $this->get_type($type);

		if(is_array($extensions)){
			foreach($extensions as $extension){
				if(!$extension->exclude_custom_themes){
					$themes = array_merge($themes, $extension->get_themes_name());
				}
			}
		}

		return array_unique($themes);
	}

    /**
     * This function is responsible for getting the extension from loaded extension.
     *
     * @param string $key
     * @return bool|void
     */
    public function get_all(){
        return $this->extensions;
    }
}

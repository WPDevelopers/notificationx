<?php
/**
 * Notification settings saved by users without the unfiltered_html capability.
 *
 * PostType::save_post() passes their settings through SettingsSanitizer:
 * markup keeps only the HTML allowed in post content (plus iframes), links keep
 * only WordPress's URL schemes and common app link schemes, custom CSS loses
 * `<`, GDPR cookie scripts are removed unless an update sends back a script
 * already stored at the same field path of the same notification, colours lose
 * `{ } ; < >` and titles lose their tags. Values already stored are not changed
 * until the notification is saved again. Users with
 * unfiltered_html and saves without a user are stored as sent. For everyone,
 * the front end drops links with a blocked URL scheme (app links stay), and
 * WPML translations get the HTML and title rules and the front-end link rule.
 *
 * The tests use a harmless custom element (`<nx-qa-mark>`) and an unknown URL
 * scheme (`nxqa:`) as markers; front-end tests add `nxqa` to the blocked
 * schemes through the `nx_blocked_url_schemes` filter.
 *
 * @package Notificationx
 */

namespace Elementor {
	if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
		/**
		 * Minimal stand-in so FormWidget can be loaded without Elementor.
		 */
		abstract class Widget_Base {
			public function __construct( $data = array(), $args = null ) {}
		}
	}
}

namespace {

use NotificationX\Core\PostType;
use NotificationX\Core\REST;
use NotificationX\Core\SettingsSanitizer;
use NotificationX\FrontEnd\FrontEnd;
use NotificationX\ThirdParty\WPML;

class Test_Settings_Sanitizer extends WP_UnitTestCase {

	const MARK = '<nx-qa-mark>m</nx-qa-mark>';

	/**
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * @var int Author given edit_notificationx (no unfiltered_html).
	 */
	protected $author;

	/**
	 * @var int Administrator (has unfiltered_html on a single site).
	 */
	protected $admin;

	public function setUp(): void {
		parent::setUp();

		REST::get_instance();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		$this->author = self::factory()->user->create( array( 'role' => 'author' ) );
		$author       = get_user_by( 'id', $this->author );
		$author->add_cap( 'edit_notificationx' );
		$author->add_cap( 'read_notificationx' );

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $this->admin )->add_cap( 'edit_notificationx' );
		if ( is_multisite() ) {
			// On a network only super admins have unfiltered_html.
			grant_super_admin( $this->admin );
		}
	}

	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		unset( $_GET['frontend'] );
		wp_set_current_user( 0 );
		// Forget rules cached while a test filter was active.
		$rules = new ReflectionProperty( SettingsSanitizer::class, 'rules' );
		$rules->setAccessible( true );
		$rules->setValue( SettingsSanitizer::get_instance(), null );
		parent::tearDown();
	}

	protected function bar( $extra = array() ) {
		return array_merge(
			array(
				'type'    => 'notification_bar',
				'source'  => 'press_bar',
				'themes'  => 'press_bar_theme-one',
				'enabled' => false,
				'title'   => 'Bar',
			),
			$extra
		);
	}

	protected function stored( $nx_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, data FROM {$wpdb->prefix}nx_posts WHERE nx_id = %d", $nx_id ), ARRAY_A );
		$data          = maybe_unserialize( $row['data'] );
		$data['nx_id']  = (int) $nx_id;
		$data['_title'] = $row['title'];
		return $data;
	}

	protected function save_as( $user_id, $data ) {
		wp_set_current_user( $user_id );
		$saved = PostType::get_instance()->save_post( $data );
		return $this->stored( $saved['nx_id'] );
	}

	protected function clean( $data ) {
		wp_set_current_user( $this->author );
		return SettingsSanitizer::get_instance()->sanitize_settings( $data );
	}

	/* ---------------------------------------------------------------------
	 * Who is sanitised
	 * ------------------------------------------------------------------- */

	public function test_only_logged_in_users_without_unfiltered_html_are_sanitised() {
		$sanitizer = SettingsSanitizer::get_instance();

		wp_set_current_user( 0 );
		$this->assertFalse( $sanitizer->should_sanitize(), 'No user (cron, WP-CLI).' );

		wp_set_current_user( $this->admin );
		$this->assertFalse( $sanitizer->should_sanitize(), 'Administrator with unfiltered_html.' );

		wp_set_current_user( $this->author );
		$this->assertTrue( $sanitizer->should_sanitize(), 'Author without unfiltered_html.' );
	}

	public function test_administrator_without_unfiltered_html_is_sanitised() {
		$deny = function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$stored = $this->save_as( $this->admin, $this->bar( array( 'press_content' => '<p>ok</p>' . self::MARK ) ) );
		remove_filter( 'map_meta_cap', $deny, 10 );

		$this->assertSame( '<p>ok</p>m', $stored['press_content'] );
	}

	public function test_admin_save_is_stored_as_sent() {
		$data   = $this->bar(
			array(
				'press_content'  => '<p>ok</p>' . self::MARK,
				'button_url'     => 'nxqa://x',
				'add_custom_css' => '.a{color:red}</style>' . self::MARK,
				'title'          => 'Bar ' . self::MARK,
			)
		);
		$stored = $this->save_as( $this->admin, $data );

		$this->assertSame( $data['press_content'], $stored['press_content'] );
		$this->assertSame( $data['button_url'], $stored['button_url'] );
		$this->assertSame( $data['add_custom_css'], $stored['add_custom_css'] );
		$this->assertSame( $data['title'], $stored['_title'] );
	}

	public function test_save_without_a_user_is_stored_as_sent() {
		$data   = $this->bar(
			array(
				'press_content'  => '<p>ok</p>' . self::MARK,
				'add_custom_css' => '.a{}</style>' . self::MARK,
			)
		);
		$stored = $this->save_as( 0, $data );

		$this->assertSame( $data['press_content'], $stored['press_content'] );
		$this->assertSame( $data['add_custom_css'], $stored['add_custom_css'] );
	}

	/* ---------------------------------------------------------------------
	 * Field categories
	 * ------------------------------------------------------------------- */

	public function test_html_fields_keep_only_allowed_html() {
		$clean = $this->clean(
			array(
				'press_content'     => '<p><strong>Sale</strong> <a href="https://example.com/">now</a></p>' . self::MARK,
				'advanced_template' => '<span>{{name}}</span>' . self::MARK,
				'popup_content'     => '<p>Hi</p>' . self::MARK,
				'close_button_icon' => self::MARK,
			)
		);

		$this->assertSame( '<p><strong>Sale</strong> <a href="https://example.com/">now</a></p>m', $clean['press_content'] );
		$this->assertSame( '<span>{{name}}</span>m', $clean['advanced_template'] );
		$this->assertSame( '<p>Hi</p>m', $clean['popup_content'] );
		$this->assertSame( 'm', $clean['close_button_icon'] );
	}

	/**
	 * The front end removes placeholders and runs shortcodes after the save.
	 *
	 * @dataProvider placeholder_markup
	 */
	public function test_placeholders_cannot_complete_a_tag( $value ) {
		foreach ( array( 'advanced_template', 'press_content', 'custom_first_param' ) as $key ) {
			$clean = $this->clean( array( $key => $value ) );
			$shown = preg_replace( '/{{.*?}}|\[[^\]]*\]/', '', $clean[ $key ] );
			$this->assertStringNotContainsString( '<nx-qa-mark', $shown, $key );
			$this->assertStringNotContainsString( 'data-qa-on', $shown, $key );
		}
	}

	public function placeholder_markup() {
		return array(
			array( '<{{x}}nx-qa-mark>m' ),
			array( '<{{x}}{{y}}nx-qa-mark>m' ),
			array( '<[x]nx-qa-mark>m' ),
			array( '<[x]{{y}}nx-qa-mark>m' ),
			array( '<b>ok</b> <{{x}}nx-qa-mark>m' ),
			array( '<nx-{{x}}qa-mark>m' ),
			array( '<b on{{x}}qa="data-qa-on">m</b>' ),
		);
	}

	/**
	 * @dataProvider placeholder_links
	 */
	public function test_placeholders_cannot_supply_a_link_scheme( $href, $kept ) {
		$clean = $this->clean( array( 'advanced_template' => '<a href="' . $href . '" title="{{title}}">{{title}}</a>' ) );
		$this->assertSame( '<a href="' . ( $kept ? $href : '' ) . '" title="{{title}}">{{title}}</a>', $clean['advanced_template'] );
	}

	public function placeholder_links() {
		return array(
			'entry link'                 => array( '{{link}}', true ),
			'entry link, tag form'       => array( '{{tag_link}}', true ),
			'entry link and query'       => array( '{{link}}?ref=nx', true ),
			'written scheme'             => array( 'https://example.com/{{title}}', true ),
			'mailto'                     => array( 'mailto:{{email}}', true ),
			'relative'                   => array( '/p/{{title}}', true ),
			'shortcode in the path'      => array( 'https://example.com/[x]', true ),
			'no placeholder'             => array( 'https://example.com/', true ),
			'text value'                 => array( '{{title}}', false ),
			'text value then path'       => array( '{{title}}/x', false ),
			'shortcode'                  => array( '[x]', false ),
			'link then text'             => array( '{{link}}nxqa', false ),
			'space entity then value'    => array( '&#32;{{title}}', false ),
			'empty placeholder with a /' => array( '{{x/?}}nxqa:1', false ),
		);
	}

	public function test_text_next_to_placeholders_is_kept() {
		$data = array(
			'advanced_template'  => '<strong>{{name}}</strong> bought {{title}} [x]' . "\n" . 'Under <$50 {{time}}',
			'custom_first_param' => '{{name}} & co <3',
		);
		$this->assertSame( '{{name}} & co <3', $this->clean( $data )['custom_first_param'] );
		$this->assertStringContainsString( '<strong>{{name}}</strong> bought {{title}} [x]', $this->clean( $data )['advanced_template'] );
	}

	public function test_card_links_are_checked_for_everyone() {
		$this->block_marker_scheme();
		$post = array( 'source' => 'custom_notification', 'link_type' => 'url' );
		$this->assertSame( '', FrontEnd::link_url( array( 'link' => 'nxqa://x' ), $post )['link'] );
		$this->assertSame( 'https://example.com/a?b=1&c=2', FrontEnd::link_url( array( 'link' => 'https://example.com/a?b=1&c=2' ), $post )['link'] );
		$this->assertSame( 'whatsapp://send', FrontEnd::link_url( array( 'link' => 'whatsapp://send' ), $post )['link'], 'App links stay.' );

		// Custom URL: a filter replaces the link.
		$custom = function () {
			return 'nxqa://custom';
		};
		add_filter( 'nx_notification_link', $custom );
		$this->assertSame( '', FrontEnd::link_url( array( 'link' => 'https://example.com' ), $post )['link'] );
		remove_filter( 'nx_notification_link', $custom );
		remove_filter( 'nx_blocked_url_schemes', array( $this, 'add_marker_scheme' ) );
	}

	public function test_repeater_rows_are_sanitised() {
		$clean = $this->clean(
			array(
				'sliding_content'        => array( array( 'title' => '<b>One</b>' . self::MARK ) ),
				'popup_content_repeater' => array( array( 'repeater_title' => self::MARK, 'repeater_subtitle' => 'Plain' ) ),
				'custom_contents'        => array(
					array(
						'title' => 'Item' . self::MARK,
						'link'  => 'nxqa://x',
						'name'  => 'Sam',
					),
					array(
						'title' => 'Item',
						'link'  => 'https://example.com/item',
					),
				),
			)
		);

		$this->assertSame( '<b>One</b>m', $clean['sliding_content'][0]['title'] );
		$this->assertSame( 'm', $clean['popup_content_repeater'][0]['repeater_title'] );
		$this->assertSame( 'Plain', $clean['popup_content_repeater'][0]['repeater_subtitle'] );
		$this->assertSame( 'Itemm', $clean['custom_contents'][0]['title'] );
		$this->assertSame( '', $clean['custom_contents'][0]['link'] );
		$this->assertSame( 'Sam', $clean['custom_contents'][0]['name'] );
		$this->assertSame( 'https://example.com/item', $clean['custom_contents'][1]['link'] );
	}

	public function test_unregistered_and_add_on_keys_get_the_generic_rule() {
		// Keys the builder field list doesn't know (e.g. fields added by Pro).
		$clean = $this->clean(
			array(
				'nx_qa_unknown_key'    => '<em>x</em>' . self::MARK,
				'offer_description'    => 'Deal' . self::MARK,
				'ft_theme_one_message' => 'Tab' . self::MARK,
				'nested_group'         => array( 'inner' => array( 'deep' => self::MARK ) ),
			)
		);

		$this->assertSame( '<em>x</em>m', $clean['nx_qa_unknown_key'] );
		$this->assertSame( 'Dealm', $clean['offer_description'] );
		$this->assertSame( 'Tabm', $clean['ft_theme_one_message'] );
		$this->assertSame( 'm', $clean['nested_group']['inner']['deep'] );
	}

	public function test_plain_text_without_markup_is_unchanged() {
		$data  = array(
			'button_text'   => 'Tom & Jerry',
			'coupon_text'   => '50% off, 2 > 1',
			'popup_title'   => 'Quotes "and" apostrophes\'',
			'number_value'  => 5,
			'toggle_value'  => true,
			'empty_value'   => '',
		);
		$clean = $this->clean( $data );

		$this->assertSame( $data, $clean );
	}

	public function test_iframe_allowlist() {
		$clean = $this->clean(
			array(
				'popup_content' => '<iframe src="https://www.youtube.com/embed/qa" width="560" height="315" title="Video" frameborder="0" allow="autoplay" allowfullscreen name="qa"></iframe>',
				'press_content' => '<iframe src="nxqa://x"></iframe>',
			)
		);

		$this->assertStringContainsString( 'src="https://www.youtube.com/embed/qa"', $clean['popup_content'] );
		$this->assertStringContainsString( 'allowfullscreen', $clean['popup_content'] );
		$this->assertStringContainsString( 'width="560"', $clean['popup_content'] );
		$this->assertStringNotContainsString( 'name=', $clean['popup_content'], 'Attributes not on the list are removed.' );
		$this->assertStringNotContainsString( 'nxqa', $clean['press_content'], 'Only allowed URL schemes may be an iframe source.' );
	}

	public function iframe_host_provider() {
		return array(
			'youtube www'             => array( 'https://www.youtube.com/embed/qa', true ),
			'youtube'                 => array( 'https://youtube.com/embed/qa', true ),
			'youtube-nocookie www'    => array( 'https://www.youtube-nocookie.com/embed/qa', true ),
			'youtube-nocookie'        => array( 'https://youtube-nocookie.com/embed/qa', true ),
			'vimeo player'            => array( 'https://player.vimeo.com/video/1', true ),
			'protocol-relative'       => array( '//www.youtube.com/embed/qa', true ),
			'upper-case host'         => array( 'https://WWW.YouTube.com/embed/qa', true ),
			'upper-case scheme'       => array( 'HTTPS://player.vimeo.com/video/1', true ),
			'query with amp'          => array( 'https://www.youtube.com/embed/qa?a=1&amp;b=2', true ),
			'other https host'        => array( 'https://example.com/page', false ),
			'look-alike host'         => array( 'https://youtube.com.example.org/embed/qa', false ),
			'sub-domain of host'      => array( 'https://qa.player.vimeo.com/video/1', false ),
			'vimeo main site'         => array( 'https://vimeo.com/1', false ),
			'user info before host'   => array( 'https://www.youtube.com@example.com/', false ),
			'http'                    => array( 'http://www.youtube.com/embed/qa', false ),
			'other allowed scheme'    => array( 'ftp://www.youtube.com/qa', false ),
			'relative'                => array( '/embed/qa', false ),
			'space in source'         => array( 'https://www.youtube.com /embed/qa', false ),
			'port'                    => array( 'https://www.youtube.com:443/embed/qa', true ),
			'protocol-relative port'  => array( '//player.vimeo.com:443/video/1', false ), // wp_kses() rewrites this source.
			'user info after port'    => array( 'https://www.youtube.com:443@example.com/', false ),
			'host after fragment'     => array( 'https://example.com#@www.youtube.com/', false ),
			'host after query'        => array( 'https://example.com?@www.youtube.com/', false ),
		);
	}

	/**
	 * @dataProvider iframe_host_provider
	 */
	public function test_iframe_video_host_allowlist( $src, $kept ) {
		$clean = $this->clean( array( 'popup_content' => '<p>Before</p><iframe src="' . $src . '" width="560"></iframe><p>After</p>' ) );

		if ( $kept ) {
			// wp_kses() writes the scheme in lower case.
			$expected = preg_replace( '#^HTTPS:#', 'https:', $src );
			$this->assertSame( '<p>Before</p><iframe src="' . $expected . '" width="560"></iframe><p>After</p>', $clean['popup_content'] );
		} else {
			$this->assertSame( '<p>Before</p><p>After</p>', $clean['popup_content'], 'The whole iframe is removed.' );
		}
	}

	public function test_iframe_with_two_sources_or_srcdoc_is_refused() {
		$this->assertFalse( SettingsSanitizer::iframe_tag_allowed( ' SRC="https://example.com/a" src="https://www.youtube.com/embed/qa"' ) );
		$this->assertTrue( SettingsSanitizer::iframe_tag_allowed( ' src="https://www.youtube.com/embed/qa"' ) );

		foreach ( array(
			'<iframe SRC="https://example.com/a" src="https://www.youtube.com/embed/qa"></iframe>',
			'<iframe src="https://www.youtube.com/embed/qa" SRC="https://example.com/a"></iframe>',
		) as $html ) {
			$clean = $this->clean( array( 'popup_content' => $html ) );
			$this->assertStringNotContainsString( 'example.com', $clean['popup_content'], $html );
		}

		$srcdoc = function ( $allowed ) {
			$allowed['iframe']['srcdoc'] = true;
			return $allowed;
		};
		add_filter( 'nx_settings_allowed_html', $srcdoc );
		$clean = $this->clean( array( 'popup_content' => '<iframe src="https://www.youtube.com/embed/qa" srcdoc="qa"></iframe>' ) );
		remove_filter( 'nx_settings_allowed_html', $srcdoc );
		$this->assertSame( '', $clean['popup_content'] );
	}

	public function test_iframe_removal_keeps_comments_and_other_markup_balanced() {
		$clean = $this->clean(
			array(
				'popup_content' => '<!-- <iframe src="https://example.com/a"></iframe> --><p>After</p><iframe src="https://www.youtube.com/embed/qa"></iframe><p>End</p>',
				'press_content' => '<p>A</p><iframe src="https://example.com/a"><p>B</p><iframe src="https://www.youtube.com/embed/qa"></iframe><p>C</p>',
				'advanced_template' => '<p>A</p><iframe src="https://example.com/a"><p>Not closed</p>',
			)
		);

		$this->assertStringContainsString( '<p>After</p><iframe src="https://www.youtube.com/embed/qa"></iframe><p>End</p>', $clean['popup_content'] );
		$this->assertSame( substr_count( $clean['popup_content'], '<!--' ), substr_count( $clean['popup_content'], '-->' ), 'Comments stay balanced.' );
		$this->assertStringNotContainsString( 'example.com', $clean['popup_content'] );
		$this->assertStringNotContainsString( 'example.com', $clean['press_content'] );
		$this->assertStringContainsString( '<iframe src="https://www.youtube.com/embed/qa"></iframe><p>C</p>', $clean['press_content'] );
		$this->assertSame( '<p>A</p><p>Not closed</p>', $clean['advanced_template'] );
	}

	public function test_iframe_without_source_is_removed() {
		$clean = $this->clean(
			array(
				'popup_content' => '<p>A</p><iframe width="560"></iframe><p>B</p>',
				'press_content' => '<iframe src=""></iframe>Text',
			)
		);
		$this->assertSame( '<p>A</p><p>B</p>', $clean['popup_content'] );
		$this->assertSame( 'Text', $clean['press_content'] );
	}

	public function test_iframe_hosts_filter() {
		$this->assertSame( array( 'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com', 'player.vimeo.com' ), SettingsSanitizer::IFRAME_HOSTS );

		$add = function ( $hosts ) {
			$hosts[] = ' Video.Example.COM ';
			$hosts[] = new stdClass();
			return $hosts;
		};
		add_filter( 'nx_allowed_iframe_hosts', $add );
		$clean = $this->clean( array( 'popup_content' => '<iframe src="https://video.example.com/embed/1"></iframe>' ) );
		remove_filter( 'nx_allowed_iframe_hosts', $add );
		$this->assertStringContainsString( 'src="https://video.example.com/embed/1"', $clean['popup_content'] );

		$clean = $this->clean( array( 'popup_content' => '<iframe src="https://video.example.com/embed/1"></iframe>' ) );
		$this->assertSame( '', $clean['popup_content'] );
	}

	public function test_wpml_translated_iframes_follow_the_host_allowlist() {
		$wpml = WPML::get_instance();
		$this->assertSame( '<p>Hola</p>', $wpml->clean_translation( 'press_content', '<p>Hi</p>', '<p>Hola</p><iframe src="https://example.com/page"></iframe>' ) );
		$this->assertStringContainsString( 'player.vimeo.com', $wpml->clean_translation( 'press_content', '<p>Hi</p>', '<iframe src="https://player.vimeo.com/video/1"></iframe>' ) );

		// An embed the original (saved by an administrator) already has is kept in the translation.
		$original   = '<p>Map</p><iframe src="https://maps.example.com/embed?q=1&amp;z=2"></iframe>';
		$translated = '<p>Mapa</p><iframe src="https://maps.example.com/embed?q=1&amp;z=2"></iframe>';
		$this->assertSame( $translated, $wpml->clean_translation( 'press_content', $original, $translated ) );
		$this->assertSame( '<p>Mapa</p>', $wpml->clean_translation( 'press_content', $original, '<p>Mapa</p><iframe src="https://maps.example.com/embed?q=2"></iframe>' ), 'A different source is not kept.' );
	}

	public function test_admin_iframes_are_stored_as_sent() {
		$html   = '<iframe src="https://example.com/page"></iframe>';
		$stored = $this->save_as( $this->admin, $this->bar( array( 'press_content' => $html ) ) );
		$this->assertSame( $html, $stored['press_content'] );
	}

	public function test_popup_theme_two_default_content_survives() {
		// Popup theme two's default content is a YouTube embed.
		$youtube = '<iframe width="560" height="315" src="https://www.youtube.com/embed/dw176Jmk74M?si=3suUqkCkQuYQrh2G" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>';
		$clean   = $this->clean( array( 'popup_content' => $youtube ) );

		$this->assertSame( $youtube, $clean['popup_content'] );
	}

	/**
	 * @dataProvider url_provider
	 */
	public function test_url_schemes( $url, $expected ) {
		$clean = $this->clean(
			array(
				'button_url'                   => $url,
				'popup_button_url'             => $url,
				'exit_intent_button_url'       => $url,
				'link'                         => $url,
				'custom_url'                   => $url,
				'gdpr_cookies_policy_link_url' => $url,
				'preference_google_Link_url'   => $url,
				'exit_intent_t4_video_url'     => $url,
			)
		);
		foreach ( $clean as $key => $value ) {
			$this->assertSame( $expected, $value, $key );
		}
	}

	public function url_provider() {
		return array(
			'https'                   => array( 'https://example.com/a?b=1#c', 'https://example.com/a?b=1#c' ),
			'uppercase scheme'        => array( 'HTTPS://example.com/', 'HTTPS://example.com/' ),
			'leading space'           => array( ' https://example.com/', ' https://example.com/' ),
			'space after tel:'        => array( 'tel: +123', 'tel: +123' ),
			'colon in query'          => array( '/events?t=10:30', '/events?t=10:30' ),
			'colon in fragment'       => array( '#a:b', '#a:b' ),
			'colon in query only'     => array( '?t=10:30', '?t=10:30' ),
			'http'                    => array( 'http://example.com', 'http://example.com' ),
			'protocol-relative'       => array( '//example.com/x', '//example.com/x' ),
			'relative path'           => array( '/shop/', '/shop/' ),
			'dot relative'            => array( './page', './page' ),
			'bare domain'             => array( 'example.com/sale', 'example.com/sale' ),
			'query only'              => array( '?ref=bar', '?ref=bar' ),
			'mailto'                  => array( 'mailto:team@example.com', 'mailto:team@example.com' ),
			'tel'                     => array( 'tel:+123', 'tel:+123' ),
			'unknown scheme'          => array( 'nxqa://x', '' ),
			'unknown scheme with //'  => array( 'nxqa://x//y', '' ),
			'encoded colon'           => array( 'nxqa&#58;//x', '' ),
			'mixed case'              => array( 'NxQa://x', '' ),
			'tab inside scheme'       => array( "nx\tqa://x", '' ),
			'encoded letter'          => array( '&#x6e;xqa://x', '' ),
			'empty'                   => array( '', '' ),
		);
	}

	public function test_link_lists_and_objects() {
		$media = new stdClass();
		$media->id  = 7;
		$media->url = 'nxqa://x';
		$clean = $this->clean(
			array(
				'custom_contents'       => array( array( 'link' => array( 'nxqa://x' ) ) ),
				'button_url'            => array( 'https://example.com' ),
				'image_url'             => array( 'id' => 5, 'url' => 'https://example.com/a.png' ),
				'exit_intent_image_url' => $media,
			)
		);

		$this->assertSame( '', $clean['custom_contents'][0]['link'], 'A list under a link key is not a link.' );
		$this->assertSame( '', $clean['button_url'] );
		$this->assertSame( array( 'id' => 5, 'url' => 'https://example.com/a.png' ), $clean['image_url'] );
		$this->assertSame( array( 'id' => 7, 'url' => '' ), $clean['exit_intent_image_url'], 'Objects are cleaned as arrays.' );
	}

	public function test_text_with_a_lone_angle_bracket_is_kept() {
		$data  = array(
			'button_text' => 'Orders <$50 ship free',
			'coupon_text' => '2 < 3 & 4 > 1',
			'popup_title' => '<3 Tom & Jerry',
		);
		$clean = $this->clean( $data );
		$this->assertSame( $data, $clean );

		$stored = $this->save_as( $this->author, $this->bar( array( 'title' => 'Spend <$50' ) ) );
		$this->assertSame( 'Spend <$50', $stored['_title'] );
	}

	public function test_custom_css_loses_angle_brackets_only() {
		$clean = $this->clean(
			array(
				'add_custom_css' => '.nx-bar > .inner{color:red}</style>' . self::MARK,
			)
		);

		$this->assertSame( '.nx-bar > .inner{color:red}/style>nx-qa-mark>m/nx-qa-mark>', $clean['add_custom_css'] );
		$this->assertStringNotContainsString( '<', $clean['add_custom_css'] );
	}

	public function test_gdpr_cookie_scripts_are_removed() {
		$row   = array(
			'cookies_id'         => 'qa',
			'domain'             => 'example.com',
			'duration'           => '1 day',
			'description'        => 'Cookie',
			'is_add_script'      => true,
			'load_inside'        => 'head',
			'script_url_pattern' => self::MARK,
		);
		$clean = $this->clean(
			array(
				'necessary_cookie_lists' => array( $row ),
				'analytics_cookie_lists' => array( $row ),
			)
		);

		foreach ( array( 'necessary_cookie_lists', 'analytics_cookie_lists' ) as $list ) {
			$this->assertSame( '', $clean[ $list ][0]['script_url_pattern'], $list );
			$this->assertSame( 'qa', $clean[ $list ][0]['cookies_id'] );
			$this->assertSame( 'head', $clean[ $list ][0]['load_inside'] );
		}
	}

	/* ---------------------------------------------------------------------
	 * GDPR scripts on updates by users without unfiltered_html
	 * ------------------------------------------------------------------- */

	protected function gdpr( $extra = array() ) {
		return array_merge(
			array(
				'type'    => 'gdpr',
				'source'  => 'gdpr_notification',
				'themes'  => 'gdpr_theme-light-one',
				'enabled' => false,
				'title'   => 'GDPR',
			),
			$extra
		);
	}

	protected function cookie_row( $id, $script ) {
		return array(
			'cookies_id'         => $id,
			'is_add_script'      => true,
			'load_inside'        => 'head',
			'script_url_pattern' => $script,
		);
	}

	/**
	 * An administrator's GDPR notification with three scripts in two lists.
	 */
	protected function admin_gdpr() {
		$a = '<nx-qa-mark>a</nx-qa-mark>';
		$b = '<nx-qa-mark>b</nx-qa-mark>';
		$c = '<nx-qa-mark>c</nx-qa-mark>';
		$stored = $this->save_as(
			$this->admin,
			$this->gdpr(
				array(
					'necessary_cookie_lists' => array( $this->cookie_row( 'one', $a ), $this->cookie_row( 'two', $b ) ),
					'analytics_cookie_lists' => array( $this->cookie_row( 'three', $c ) ),
				)
			)
		);
		return array( $stored, $a, $b, $c );
	}

	/**
	 * The stored settings as a builder update would send them back.
	 */
	protected function resend( $stored ) {
		$data          = $stored;
		$data['title'] = $stored['_title'];
		unset( $data['_title'] );
		return $data;
	}

	protected function update_as_author( $data ) {
		wp_set_current_user( $this->author );
		$request = new WP_REST_Request( 'PUT', '/notificationx/v1/nx/' . $data['nx_id'] );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $data ) );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		return $this->stored( $data['nx_id'] );
	}

	public function test_unchanged_gdpr_scripts_are_kept_on_update() {
		list( $stored, $a, $b, $c ) = $this->admin_gdpr();

		$data                        = $this->resend( $stored );
		$data['gdpr_cookies_policy_link_url'] = 'https://example.com/policy';
		$after                       = $this->update_as_author( $data );

		$this->assertSame( $a, $after['necessary_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( $b, $after['necessary_cookie_lists'][1]['script_url_pattern'] );
		$this->assertSame( $c, $after['analytics_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( 'https://example.com/policy', $after['gdpr_cookies_policy_link_url'] );
	}

	public function test_changed_gdpr_script_is_emptied() {
		list( $stored, $a, $b ) = $this->admin_gdpr();

		$data = $this->resend( $stored );
		$data['necessary_cookie_lists'][0]['script_url_pattern'] = $a . ' ';
		$data['necessary_cookie_lists'][] = $this->cookie_row( 'new', '<nx-qa-mark>new</nx-qa-mark>' );
		$after = $this->update_as_author( $data );

		$this->assertSame( '', $after['necessary_cookie_lists'][0]['script_url_pattern'], 'Changed.' );
		$this->assertSame( $b, $after['necessary_cookie_lists'][1]['script_url_pattern'], 'Unchanged.' );
		$this->assertSame( '', $after['necessary_cookie_lists'][2]['script_url_pattern'], 'New.' );
	}

	public function test_gdpr_rows_reordered_deleted_or_duplicated_keep_their_scripts() {
		list( $stored, $a, $b ) = $this->admin_gdpr();

		$data = $this->resend( $stored );
		// Reorder, delete one, and duplicate one inside the same list (accepted).
		$data['necessary_cookie_lists'] = array(
			$stored['necessary_cookie_lists'][1],
			$stored['necessary_cookie_lists'][1],
		);
		$after = $this->update_as_author( $data );

		$this->assertCount( 2, $after['necessary_cookie_lists'] );
		$this->assertSame( $b, $after['necessary_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( $b, $after['necessary_cookie_lists'][1]['script_url_pattern'] );
	}

	public function test_gdpr_script_moved_to_another_list_or_field_is_emptied() {
		list( $stored, $a ) = $this->admin_gdpr();

		$data = $this->resend( $stored );
		$data['functional_cookie_lists'] = array( $this->cookie_row( 'moved', $a ) );
		$data['analytics_cookie_lists'][] = $this->cookie_row( 'moved', $a );
		$data['necessary_cookie_lists'][0]['nested'] = array( 'script_url_pattern' => $a );
		$after = $this->update_as_author( $data );

		$this->assertSame( '', $after['functional_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( '', $after['analytics_cookie_lists'][1]['script_url_pattern'] );
		$this->assertSame( '', $after['necessary_cookie_lists'][0]['nested']['script_url_pattern'], 'A deeper path is another field.' );
		$this->assertSame( $a, $after['necessary_cookie_lists'][0]['script_url_pattern'] );
	}

	public function test_gdpr_script_from_another_notification_is_emptied() {
		list( $first, $a ) = $this->admin_gdpr();
		$second            = $this->save_as( $this->admin, $this->gdpr( array( 'necessary_cookie_lists' => array( $this->cookie_row( 'x', '<nx-qa-mark>x</nx-qa-mark>' ) ) ) ) );

		$data = $this->resend( $second );
		$data['necessary_cookie_lists'][] = $this->cookie_row( 'copied', $a );
		$after = $this->update_as_author( $data );

		$this->assertSame( '<nx-qa-mark>x</nx-qa-mark>', $after['necessary_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( '', $after['necessary_cookie_lists'][1]['script_url_pattern'] );
	}

	public function test_gdpr_scripts_are_emptied_on_create_import_and_duplicate() {
		list( $stored, $a ) = $this->admin_gdpr();

		// Create, and the builder's Duplicate (the copy is POSTed without nx_id).
		wp_set_current_user( $this->author );
		$copy = $this->resend( $stored );
		unset( $copy['nx_id'] );
		$request = new WP_REST_Request( 'POST', '/notificationx/v1/nx' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $copy ) );
		$data = $this->server->dispatch( $request )->get_data();
		$this->assertSame( '', $this->stored( $data['nx_id'] )['necessary_cookie_lists'][0]['script_url_pattern'], 'Create / Duplicate.' );

		// Import (ImportExport drops the file's nx_id).
		global $wpdb;
		$before = (int) $wpdb->get_var( "SELECT MAX(nx_id) FROM {$wpdb->prefix}nx_posts" );
		$import = new WP_REST_Request( 'POST', '/notificationx/v1/import' );
		$import->set_param( 'import', wp_json_encode( array( 'notifications' => array( $this->resend( $stored ) ) ) ) );
		\NotificationX\Admin\ImportExport::get_instance()->import( $import );
		$imported = (int) $wpdb->get_var( "SELECT MAX(nx_id) FROM {$wpdb->prefix}nx_posts" );
		$this->assertGreaterThan( $before, $imported, 'The import created a new notification.' );
		$this->assertSame( '', $this->stored( $imported )['necessary_cookie_lists'][0]['script_url_pattern'], 'Import.' );

		// MCP Duplicate by a user with manage_options but no unfiltered_html.
		$deny = function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		wp_set_current_user( $this->admin );
		$ability = new \NotificationX\Abilities\Manage\DuplicateNotification();
		$result  = $ability->execute( array( 'nx_id' => (int) $stored['nx_id'] ) );
		remove_filter( 'map_meta_cap', $deny, 10 );
		$this->assertNotWPError( $result );
		$this->assertSame( '', $this->stored( $result['nx_id'] )['necessary_cookie_lists'][0]['script_url_pattern'], 'MCP Duplicate.' );
		$this->assertSame( $a, $this->stored( $stored['nx_id'] )['necessary_cookie_lists'][0]['script_url_pattern'], 'The original is untouched.' );
	}

	public function test_gdpr_scripts_are_not_kept_when_nx_id_is_not_plain_digits() {
		list( $stored, $a ) = $this->admin_gdpr();
		$data               = $this->resend( $stored );
		$data['nx_id']      = (string) $stored['nx_id'];
		$after              = $this->update_as_author( $data );
		$this->assertSame( $a, $after['necessary_cookie_lists'][0]['script_url_pattern'], 'A numeric string is fine.' );

		foreach ( array( 'leading zero' => '0%d', 'decimal' => '%d.0', 'trailing newline' => "%d\n" ) as $form => $pattern ) {
			list( $stored, $a ) = $this->admin_gdpr();
			$data               = $this->resend( $stored );
			$data['nx_id']      = sprintf( $pattern, $stored['nx_id'] );
			wp_set_current_user( $this->author );
			PostType::get_instance()->save_post( $data );
			$after = $this->stored( $stored['nx_id'] );
			$this->assertSame( '', $after['necessary_cookie_lists'][0]['script_url_pattern'], $form . ': nothing is kept.' );
		}
	}

	public function test_made_up_keys_cannot_match_a_stored_script_path() {
		list( $stored, $a ) = $this->admin_gdpr();

		$data = $this->resend( $stored );
		$data['necessary_cookie_lists[*]']               = array( 'script_url_pattern' => $a );
		// A key that only looks like a path: not a script field, so the HTML rule applies.
		$data['necessary_cookie_lists']['0.script_url_pattern'] = $a;
		$after = $this->update_as_author( $data );

		$this->assertSame( '', $after['necessary_cookie_lists[*]']['script_url_pattern'] );
		$this->assertSame( 'a', $after['necessary_cookie_lists']['0.script_url_pattern'], 'Not a script field: the HTML rule removes the markup.' );
		$this->assertSame( $a, $after['necessary_cookie_lists'][0]['script_url_pattern'] );
	}

	public function test_gdpr_scripts_compare_with_the_raw_stored_row() {
		list( $stored, $a ) = $this->admin_gdpr();

		// A read filter (as WPML or an add-on might add) must not change what counts as stored.
		$read = function ( $post ) {
			if ( isset( $post['necessary_cookie_lists'][0]['script_url_pattern'] ) ) {
				$post['necessary_cookie_lists'][0]['script_url_pattern'] = 'filtered';
			}
			return $post;
		};
		add_filter( 'nx_get_post', $read );
		$data = $this->resend( $stored );
		$data['necessary_cookie_lists'][1]['script_url_pattern'] = 'filtered';
		$after = $this->update_as_author( $data );
		remove_filter( 'nx_get_post', $read );

		$this->assertSame( $a, $after['necessary_cookie_lists'][0]['script_url_pattern'] );
		$this->assertSame( '', $after['necessary_cookie_lists'][1]['script_url_pattern'] );
	}

	public function test_gdpr_values_saved_before_the_fix_are_not_cleaned() {
		// A value stored before this check (simulated with a save that has no user):
		// it stays as stored, and an unchanged restricted re-save keeps it.
		$stored = $this->save_as( 0, $this->gdpr( array( 'necessary_cookie_lists' => array( $this->cookie_row( 'old', '<nx-qa-mark>old</nx-qa-mark>' ) ) ) ) );
		$this->assertSame( '<nx-qa-mark>old</nx-qa-mark>', $stored['necessary_cookie_lists'][0]['script_url_pattern'] );

		$after = $this->update_as_author( $this->resend( $stored ) );
		$this->assertSame( '<nx-qa-mark>old</nx-qa-mark>', $after['necessary_cookie_lists'][0]['script_url_pattern'] );
	}

	public function test_other_fields_are_still_cleaned_on_every_save() {
		$stored = $this->save_as( $this->admin, $this->bar( array( 'press_content' => '<p>ok</p>' . self::MARK, 'add_custom_css' => '.a{}</style>' ) ) );
		$after  = $this->update_as_author( $this->resend( $stored ) );

		$this->assertSame( '<p>ok</p>m', $after['press_content'] );
		$this->assertSame( '.a{}/style>', $after['add_custom_css'] );
	}

	public function test_admin_gdpr_cookie_scripts_are_kept() {
		$data   = array(
			'type'                   => 'gdpr',
			'source'                 => 'gdpr_notification',
			'themes'                 => 'gdpr_theme-light-one',
			'enabled'                => false,
			'title'                  => 'GDPR',
			'necessary_cookie_lists' => array( array( 'cookies_id' => 'qa', 'script_url_pattern' => self::MARK ) ),
		);
		$stored = $this->save_as( $this->admin, $data );

		$this->assertSame( self::MARK, $stored['necessary_cookie_lists'][0]['script_url_pattern'] );
	}

	public function test_colour_values_cannot_add_css_rules() {
		$clean = $this->clean(
			array(
				'text_color'                    => '#fff;}' . self::MARK,
				'popup_email_placeholder_color' => 'red}{',
				'bar_bg_color'                  => 'linear-gradient(90deg, #94F9FC 0%, #E2DAFE 100%)',
				'bg_color'                      => 'rgba(0, 0, 0, 0.5)',
			)
		);

		$this->assertSame( '#fffnx-qa-markm/nx-qa-mark', $clean['text_color'] );
		$this->assertSame( 'red', $clean['popup_email_placeholder_color'] );
		$this->assertSame( 'linear-gradient(90deg, #94F9FC 0%, #E2DAFE 100%)', $clean['bar_bg_color'] );
		$this->assertSame( 'rgba(0, 0, 0, 0.5)', $clean['bg_color'] );
	}

	public function test_title_loses_tags() {
		$stored = $this->save_as( $this->author, $this->bar( array( 'title' => 'Summer ' . self::MARK ) ) );
		$this->assertSame( 'Summer m', $stored['_title'] );

		$stored = $this->save_as( $this->author, $this->bar( array( 'title' => 'Tom & Jerry 50%' ) ) );
		$this->assertSame( 'Tom & Jerry 50%', $stored['_title'] );
	}

	public function test_rules_filter_adds_keys() {
		$add = function ( $rules ) {
			$rules['url'][] = 'nx_qa_link';
			$rules['css'][] = 'nx_qa_css';
			return $rules;
		};
		add_filter( 'nx_settings_sanitize_rules', $add );
		$clean = $this->clean(
			array(
				'nx_qa_link' => 'nxqa://x',
				'nx_qa_css'  => 'a{}</style>',
			)
		);
		remove_filter( 'nx_settings_sanitize_rules', $add );

		$this->assertSame( '', $clean['nx_qa_link'] );
		$this->assertSame( 'a{}/style>', $clean['nx_qa_css'] );
	}

	/* ---------------------------------------------------------------------
	 * Through the REST routes
	 * ------------------------------------------------------------------- */

	public function test_rest_create_and_update_as_author_store_clean_values() {
		wp_set_current_user( $this->author );

		$request = new WP_REST_Request( 'POST', '/notificationx/v1/nx' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				$this->bar(
					array(
						'title'          => 'Bar ' . self::MARK,
						'press_content'  => '<p>ok</p>' . self::MARK,
						'button_url'     => 'nxqa://x//y',
						'add_custom_css' => '.a{}</style>',
					)
				)
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data  = $response->get_data();
		$nx_id = $data['nx_id'];

		$stored = $this->stored( $nx_id );
		$this->assertSame( 'Bar m', $stored['_title'] );
		$this->assertSame( '<p>ok</p>m', $stored['press_content'] );
		$this->assertSame( '', $stored['button_url'] );
		$this->assertSame( '.a{}/style>', $stored['add_custom_css'] );
		$this->assertSame( '<p>ok</p>m', $data['press_content'], 'The response carries the stored values.' );

		$request = new WP_REST_Request( 'PUT', '/notificationx/v1/nx/' . $nx_id );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				$this->bar(
					array(
						'nx_id'         => $nx_id,
						'press_content' => '<p>two</p>' . self::MARK,
						'button_url'    => 'https://example.com/',
					)
				)
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$stored = $this->stored( $nx_id );
		$this->assertSame( '<p>two</p>m', $stored['press_content'] );
		$this->assertSame( 'https://example.com/', $stored['button_url'] );
	}

	public function test_author_resave_of_admin_notification_is_cleaned() {
		$admin_bar = $this->save_as( $this->admin, $this->bar( array( 'press_content' => '<p>ok</p>' . self::MARK ) ) );
		$this->assertSame( '<p>ok</p>' . self::MARK, $admin_bar['press_content'] );

		$resave          = $admin_bar;
		$resave['title'] = $admin_bar['_title'];
		unset( $resave['_title'] );
		$stored = $this->save_as( $this->author, $resave );

		$this->assertSame( '<p>ok</p>m', $stored['press_content'] );
	}

	/* ---------------------------------------------------------------------
	 * Output side and translations
	 * ------------------------------------------------------------------- */

	/**
	 * Treat the marker scheme `nxqa:` as blocked, like the default blocked schemes.
	 */
	protected function block_marker_scheme() {
		add_filter( 'nx_blocked_url_schemes', array( $this, 'add_marker_scheme' ) );
	}

	public function add_marker_scheme( $schemes ) {
		$schemes[] = 'nxqa';
		return $schemes;
	}

	public function app_link_provider() {
		return array(
			'whatsapp'     => array( 'whatsapp://send?text=Hi' ),
			'viber'        => array( 'viber://chat?number=123' ),
			'telegram'     => array( 'tg://resolve?domain=example' ),
			'skype'        => array( 'skype:example?call' ),
			'android'      => array( 'intent://scan/#Intent;scheme=example;end' ),
			'messenger'    => array( 'fb-messenger://user-thread/1' ),
			'maps'         => array( 'geo:0,0?q=Dhaka' ),
			'unknown'      => array( 'nxqa://x' ),
		);
	}

	/**
	 * @dataProvider app_link_provider
	 */
	public function test_frontend_keeps_admin_app_links( $link ) {
		$stored = $this->save_as(
			$this->admin,
			$this->bar(
				array(
					'button_url'       => $link,
					'popup_button_url' => $link,
					'custom_url'       => $link,
				)
			)
		);
		$this->assertSame( $link, $stored['button_url'], 'Administrators save app links as typed.' );

		$post = FrontEnd::get_instance()->filtered_post( $stored, array() );
		$this->assertSame( $link, $post['button_url'] );
		$this->assertSame( $link, $post['popup_button_url'] );
		$this->assertSame( $link, $post['custom_url'] );
	}

	public function restricted_link_provider() {
		return array(
			'whatsapp'      => array( 'whatsapp://send?text=Hi', true ),
			'viber'         => array( 'viber://chat?number=123', true ),
			'telegram'      => array( 'tg://resolve?domain=example', true ),
			'skype'         => array( 'skype:example?call', true ),
			'messenger'     => array( 'fb-messenger://user-thread/1', true ),
			'uppercase app' => array( 'WhatsApp://send', true ),
			'space prefix'  => array( "\u{00A0}tg://resolve", true ),
			'android'       => array( 'intent://scan/#Intent;scheme=example;end', false ),
			'maps'          => array( 'geo:0,0?q=Dhaka', false ),
			'unknown'       => array( 'nxqa://x', false ),
			'https'         => array( 'https://example.com/', true ),
			'tel'           => array( 'tel:+123', true ),
		);
	}

	/**
	 * Users without unfiltered_html: WordPress's schemes plus common app links.
	 *
	 * @dataProvider restricted_link_provider
	 */
	public function test_restricted_save_allows_wordpress_and_app_schemes( $link, $kept ) {
		$stored = $this->save_as( $this->author, $this->bar( array( 'button_url' => $link ) ) );
		$this->assertSame( $kept ? $link : '', $stored['button_url'] );
	}

	public function test_app_scheme_list_is_filterable_but_never_allows_blocked_schemes() {
		$this->assertSame( array( 'whatsapp', 'viber', 'tg', 'skype', 'fb-messenger' ), SettingsSanitizer::APP_URL_SCHEMES );
		$this->assertNotContains( 'intent', SettingsSanitizer::save_url_schemes() );

		$this->block_marker_scheme();
		$apps = function ( $schemes ) {
			$schemes[] = ' GEO: ';
			$schemes[] = 'nxqa';
			$schemes[] = new stdClass();
			return $schemes;
		};
		add_filter( 'nx_allowed_app_url_schemes', $apps );
		$this->assertSame( 'geo:0,0', SettingsSanitizer::clean_url( 'geo:0,0' ) );
		$this->assertSame( '', SettingsSanitizer::clean_url( 'nxqa://x' ), 'A blocked scheme is never allowed.' );
		foreach ( SettingsSanitizer::ALWAYS_BLOCKED_URL_SCHEMES as $scheme ) {
			$this->assertNotContains( $scheme, SettingsSanitizer::save_url_schemes() );
		}
		remove_filter( 'nx_allowed_app_url_schemes', $apps );

		$this->assertSame( '', SettingsSanitizer::clean_url( 'geo:0,0' ) );
	}

	public function test_frontend_drops_default_blocked_schemes() {
		$this->assertSame( array( 'javascript', 'vbscript', 'data', 'livescript', 'mocha' ), SettingsSanitizer::blocked_url_schemes() );

		foreach ( SettingsSanitizer::blocked_url_schemes() as $scheme ) {
			foreach ( array( $scheme, strtoupper( $scheme ) ) as $written ) {
				$link = $written . ':nxqa';
				$post = FrontEnd::get_instance()->filtered_post(
					array(
						'button_url'            => $link,
						'link'                  => $link,
						'exit_intent_image_url' => array( 'id' => 1, 'url' => $link ),
					),
					array()
				);
				$this->assertSame( '', $post['button_url'], $written );
				$this->assertSame( '', $post['link'], $written );
				$this->assertSame( '', $post['exit_intent_image_url']['url'], $written );
			}
		}
	}

	public function test_blocked_schemes_filter() {
		$this->block_marker_scheme();
		$this->assertSame( '', SettingsSanitizer::guard_url( 'nxqa://x' ) );
		$this->assertSame( '', SettingsSanitizer::guard_url( "nx\tqa://x" ), 'Found the way browsers read it.' );
		$this->assertSame( '', SettingsSanitizer::guard_url( 'NXQA&#58;//x' ) );
		remove_filter( 'nx_blocked_url_schemes', array( $this, 'add_marker_scheme' ) );

		$this->assertSame( 'nxqa://x', SettingsSanitizer::guard_url( 'nxqa://x' ) );
	}

	public function test_scheme_is_found_after_unicode_spaces_and_format_characters() {
		$this->block_marker_scheme();
		$prefixes = array( "\u{00A0}", "\u{FEFF}", "\u{2003}", "\u{200B}", "\u{3000}", "\u{2028}", "\u{2029}", "\u{1680}", "\u{00A0}\u{FEFF} " );
		foreach ( $prefixes as $prefix ) {
			$link = $prefix . 'nxqa://x';
			$this->assertSame( 'nxqa', SettingsSanitizer::url_scheme( $link ), bin2hex( $prefix ) );
			$this->assertSame( '', SettingsSanitizer::guard_url( $link ), 'Front end: ' . bin2hex( $prefix ) );
			$this->assertSame( '', SettingsSanitizer::clean_url( $link ), 'Save: ' . bin2hex( $prefix ) );
		}
		$this->assertSame( "\u{00A0}https://example.com", SettingsSanitizer::clean_url( "\u{00A0}https://example.com" ) );
		$this->assertSame( '', SettingsSanitizer::guard_url( "nx\u{200B}qa://x" ), 'Invisible characters inside the scheme.' );
	}

	public function test_link_that_is_not_valid_utf8_is_dropped() {
		$link = "\xFF" . 'https://example.com';
		$this->assertNull( SettingsSanitizer::url_scheme( $link ) );
		$this->assertSame( '', SettingsSanitizer::guard_url( $link ) );
		$this->assertSame( '', SettingsSanitizer::clean_url( $link ) );
	}

	public function test_text_before_the_colon_is_checked_too() {
		$this->block_marker_scheme();
		$this->assertSame( '', SettingsSanitizer::guard_url( '[nxqa]:x' ), 'Fails closed on other characters before the colon.' );
		$this->assertSame( '/events?t=10:30', SettingsSanitizer::guard_url( '/events?t=10:30' ) );
		$this->assertSame( 'https://example.com/nxqa:1', SettingsSanitizer::guard_url( 'https://example.com/nxqa:1' ) );
		foreach ( array( '/nxqa:2024', '#nxqa:intro', '?nxqa:x', './nxqa:x' ) as $relative ) {
			$this->assertSame( $relative, SettingsSanitizer::guard_url( $relative ), 'Relative links have no scheme.' );
		}
	}

	public function test_blocked_schemes_filter_input_is_cleaned() {
		$replace = function () {
			return array( ' NXQA: ', new stdClass(), array( 'x' ), '', 5 );
		};
		add_filter( 'nx_blocked_url_schemes', $replace );
		$schemes = SettingsSanitizer::blocked_url_schemes();
		remove_filter( 'nx_blocked_url_schemes', $replace );

		$this->assertSame( array( 'javascript', 'vbscript', 'data', 'nxqa', '5' ), $schemes, 'Bad entries are skipped and the base list cannot be removed.' );

		$not_a_list = function () {
			return 'nxqa';
		};
		add_filter( 'nx_blocked_url_schemes', $not_a_list );
		$this->assertSame( SettingsSanitizer::BLOCKED_URL_SCHEMES, SettingsSanitizer::blocked_url_schemes() );
		remove_filter( 'nx_blocked_url_schemes', $not_a_list );
	}

	public function test_url_scheme() {
		$this->assertSame( 'https', SettingsSanitizer::url_scheme( 'HTTPS://example.com' ) );
		$this->assertSame( 'whatsapp', SettingsSanitizer::url_scheme( ' whatsapp://send' ) );
		$this->assertSame( '', SettingsSanitizer::url_scheme( '/events?t=10:30' ) );
		$this->assertSame( '', SettingsSanitizer::url_scheme( '#a:b' ) );
		$this->assertSame( '', SettingsSanitizer::url_scheme( 'example.com/sale' ) );
	}

	public function test_frontend_checks_link_schemes_for_everyone() {
		$this->block_marker_scheme();
		$post = FrontEnd::get_instance()->filtered_post(
			array(
				'nx_id'                        => 1,
				'button_url'                   => 'nxqa://x//y',
				'popup_button_url'             => 'nxqa://x',
				'gdpr_cookies_policy_link_url' => 'https://example.com/policy',
				'exit_intent_button_url'       => '/checkout',
			),
			array()
		);

		$this->assertSame( '', $post['button_url'] );
		$this->assertSame( '', $post['popup_button_url'] );
		$this->assertSame( 'https://example.com/policy', $post['gdpr_cookies_policy_link_url'] );
		$this->assertSame( '/checkout', $post['exit_intent_button_url'] );

		$post = FrontEnd::get_instance()->filtered_post(
			array( 'exit_intent_image_url' => array( 'id' => 1, 'url' => 'nxqa://x' ) ),
			array()
		);
		$this->assertSame( '', $post['exit_intent_image_url']['url'] );
		remove_filter( 'nx_blocked_url_schemes', array( $this, 'add_marker_scheme' ) );
	}

	public function test_wpml_translations_are_sanitised() {
		$wpml = WPML::get_instance();
		$this->block_marker_scheme();
		$this->assertSame( '', $wpml->clean_translation( 'button_url', 'https://example.com', 'geo:0,0' ), 'A translation cannot bring in a scheme that is not allowed for saves.' );
		$this->assertSame( 'whatsapp://send', $wpml->clean_translation( 'button_url', 'https://example.com', 'whatsapp://send' ), 'App link schemes allowed for saves are allowed.' );
		$this->assertSame( 'geo:1,1', $wpml->clean_translation( 'button_url', 'geo:0,0', 'geo:1,1' ), "The original link's own scheme is kept." );
		$this->assertSame( 'whatsapp://send?text=Hola', $wpml->clean_translation( 'button_url', 'whatsapp://send?text=Hi', 'whatsapp://send?text=Hola' ), "The original link's own scheme is kept." );
		$this->assertSame( '/es/oferta', $wpml->clean_translation( 'button_url', 'https://example.com', '/es/oferta' ) );
		$this->assertSame( '', $wpml->clean_translation( 'button_url', 'nxqa://a', 'nxqa://b' ), 'The same scheme is still dropped when it is blocked.' );

		$this->assertSame( '<p>Hola</p>m', $wpml->clean_translation( 'press_content', '<p>Hi</p>', '<p>Hola</p>' . self::MARK ) );
		$this->assertSame( '', $wpml->clean_translation( 'button_url', 'https://example.com', 'nxqa://x' ) );
		$this->assertSame( 'https://example.es', $wpml->clean_translation( 'button_url', 'https://example.com', 'https://example.es' ) );
		$this->assertSame( 'Barra m', $wpml->clean_translation( 'title', 'Bar', 'Barra ' . self::MARK ), 'Translated titles lose their tags, as on save.' );
		$this->assertSame( '<p>Hi</p>' . self::MARK, $wpml->clean_translation( 'press_content', '<p>Hi</p>' . self::MARK, '<p>Hi</p>' . self::MARK ), 'An untranslated value is returned as stored.' );

		// End to end through translate_values() with a stand-in for WPML's filter.
		$translate = function ( $value, $key ) {
			$map = array(
				'press_content' => '<p>Hola</p>' . self::MARK,
				'button_url'    => 'nxqa://x',
			);
			return isset( $map[ $key ] ) ? $map[ $key ] : $value;
		};
		add_filter( 'wpml_translate_string', $translate, 10, 2 );
		$_GET['frontend'] = '1';
		$post             = $wpml->translate_values(
			array(
				'nx_id'         => 1,
				'title'         => 'Bar',
				'source'        => 'press_bar',
				'type'          => 'notification_bar',
				'themes'        => 'press_bar_theme-one',
				'press_content' => '<p>Hi</p>',
				'button_url'    => 'https://example.com',
			)
		);
		remove_filter( 'wpml_translate_string', $translate, 10 );
		remove_filter( 'nx_blocked_url_schemes', array( $this, 'add_marker_scheme' ) );

		$this->assertSame( '<p>Hola</p>m', $post['press_content'] );
		$this->assertSame( '', $post['button_url'] );
	}

	public function test_elementor_form_widget_escapes_campaign_titles() {
		$this->save_as(
			$this->admin,
			array(
				'type'    => 'popup',
				'source'  => 'popup_notification',
				'themes'  => 'popup_notification_theme-one',
				'enabled' => false,
				'title'   => 'Spring ' . self::MARK,
			)
		);

		require_once dirname( __DIR__ ) . '/includes/Extensions/Elementor/FormWidget.php';
		$class  = new ReflectionClass( '\NotificationX\Extensions\Elementor\FormWidget' );
		$widget = $class->newInstanceWithoutConstructor();
		$method = $class->getMethod( 'get_nx_campaigns' );
		$method->setAccessible( true );
		$options = $method->invoke( $widget );

		$labels = implode( '|', $options );
		$this->assertStringContainsString( 'Spring &lt;nx-qa-mark&gt;m&lt;/nx-qa-mark&gt; (Popup)', $labels );
		$this->assertStringNotContainsString( '<nx-qa-mark>', $labels );
	}
}

}

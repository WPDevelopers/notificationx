<?php
/**
 * Minimal Elementor test doubles for the "NotificationX Form" widget tests.
 *
 * Elementor is not loaded in the PHPUnit run. These classes give the widget
 * just enough of Elementor's API to register its controls and render: every
 * control is recorded in order, settings are set by the test.
 *
 * Load it only in a test that runs in a separate process, so no other test
 * sees an Elementor class.
 *
 * @package Notificationx
 */

namespace Elementor;

class Controls_Manager {
	const TAB_CONTENT = 'content';
	const TAB_STYLE   = 'style';
	const TEXT        = 'text';
	const TEXTAREA    = 'textarea';
	const NUMBER      = 'number';
	const SELECT      = 'select';
	const SWITCHER    = 'switcher';
	const HEADING     = 'heading';
	const RAW_HTML    = 'raw_html';
	const COLOR       = 'color';
	const DIMENSIONS  = 'dimensions';
	const SLIDER      = 'slider';
	const CHOOSE      = 'choose';
}

class Group_Control_Typography {
	public static function get_type() {
		return 'typography';
	}
}

class Group_Control_Border {
	public static function get_type() {
		return 'border';
	}
}

class Group_Control_Box_Shadow {
	public static function get_type() {
		return 'box-shadow';
	}
}

abstract class Widget_Base {

	/** @var array Control id => args, in registration order. */
	public $nx_controls = array();

	/** @var array Settings returned by get_settings_for_display(). */
	public $nx_settings = array();

	public function __construct( $data = array(), $args = null ) {}

	public function start_controls_section( $id, $args = array() ) {
		$this->nx_controls[ $id ] = array( 'type' => 'section' ) + $args;
	}

	public function end_controls_section() {}

	public function start_controls_tabs( $id, $args = array() ) {}

	public function end_controls_tabs() {}

	public function start_controls_tab( $id, $args = array() ) {}

	public function end_controls_tab() {}

	public function add_control( $id, $args, $options = array() ) {
		$this->nx_controls[ $id ] = $args;
		return true;
	}

	public function add_responsive_control( $id, $args, $options = array() ) {
		$this->nx_controls[ $id ] = $args;
		return true;
	}

	public function add_group_control( $type, $args = array(), $options = array() ) {}

	public function get_settings_for_display( $key = null ) {
		return $this->nx_settings;
	}

	public function get_id() {
		return 'nxtest1';
	}

	/** Runs the protected register_controls(). */
	public function nx_register() {
		$this->register_controls();
		return array_keys( $this->nx_controls );
	}

	/** Runs the protected render() and returns its output. */
	public function nx_render( $settings ) {
		$this->nx_settings = $settings;
		ob_start();
		$this->render();
		return ob_get_clean();
	}
}

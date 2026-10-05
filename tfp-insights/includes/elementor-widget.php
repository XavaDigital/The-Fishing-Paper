<?php
/**
 * Elementor widget "TFP Ad": one ad or a group of ads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TFP_Insights_Elementor_Ad_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'tfp_ad';
	}

	public function get_title() {
		return 'TFP Ad';
	}

	public function get_icon() {
		return 'eicon-image-rollover';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'ad', 'advert', 'banner', 'sponsor' );
	}

	private function ad_options() {
		$options = array( '' => 'Choose an ad' );
		foreach ( get_posts(
			array(
				'post_type'      => TFP_INS_AD,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) as $ad ) {
			$options[ (string) $ad->ID ] = $ad->post_title;
		}
		return $options;
	}

	private function group_options() {
		$options = array( '' => 'Choose a group' );
		$terms   = get_terms(
			array(
				'taxonomy'   => TFP_INS_GROUP,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$options[ $term->slug ] = $term->name . ' (' . $term->count . ')';
		}
		return $options;
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => 'Ad' ) );

		$this->add_control(
			'source',
			array(
				'label'   => 'Show',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'group',
				'options' => array(
					'group' => 'An ad group',
					'ad'    => 'One ad',
				),
			)
		);
		$this->add_control(
			'group',
			array(
				'label'     => 'Ad group',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => $this->group_options(),
				'condition' => array( 'source' => 'group' ),
			)
		);
		$this->add_control(
			'display',
			array(
				'label'     => 'Display',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'slider',
				'options'   => array(
					'slider' => 'One at a time, rotating',
					'random' => 'One, picked at random on each page load',
					'stack'  => 'All, one after another',
				),
				'condition' => array( 'source' => 'group' ),
			)
		);
		$this->add_control(
			'interval',
			array(
				'label'     => 'Seconds per ad',
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 6,
				'min'       => 2,
				'max'       => 30,
				'condition' => array(
					'source'  => 'group',
					'display' => 'slider',
				),
			)
		);
		$this->add_control(
			'ad',
			array(
				'label'     => 'Ad',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => $this->ad_options(),
				'condition' => array( 'source' => 'ad' ),
			)
		);
		$this->add_control(
			'align',
			array(
				'label'   => 'Alignment',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'center',
				'options' => array(
					'center' => 'Centre',
					'left'   => 'Left',
					'right'  => 'Right',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( 'ad' === $s['source'] ) {
			$html = tfp_ins_render_ad( absint( $s['ad'] ), array( 'align' => $s['align'] ) );
		} else {
			$html = tfp_ins_render_group( $s['group'], $s['display'], absint( $s['interval'] ), 0, $s['align'] );
		}
		if ( '' === $html && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$html = '<p style="padding:12px;border:1px dashed #ccc;text-align:center">TFP Ad: nothing showing today. Choose an ad or group, and check the ad has an image and is within its dates.</p>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built with escaping.
	}
}

<?php
/**
 * Public case studies.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpis;
use Masar\Models\Nps;
use Masar\Models\Updates;

defined( 'ABSPATH' ) || exit;

/**
 * Stores anonymized case studies as a public post type with a shortcode and a
 * server rendered block.
 */
final class Case_Study {

	const POST_TYPE = 'masar_case';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_shortcode( 'masar_case_study', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register the post type, block and its editor script.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Case studies', 'masar-client-portal' ),
					'singular_name' => __( 'Case study', 'masar-client-portal' ),
					'add_new_item'  => __( 'Add case study', 'masar-client-portal' ),
					'edit_item'     => __( 'Edit case study', 'masar-client-portal' ),
					'search_items'  => __( 'Search case studies', 'masar-client-portal' ),
					'not_found'     => __( 'No case studies yet.', 'masar-client-portal' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => false,
				'menu_icon'    => 'dashicons-awards',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'rewrite'      => array( 'slug' => 'case-study' ),
			)
		);

		wp_register_script(
			'masar-case-block',
			MASAR_URL . 'assets/blocks/case-study.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			MASAR_VERSION,
			true
		);

		register_block_type(
			'masar/case-study',
			array(
				'api_version'     => 2,
				'title'           => __( 'Masar case study', 'masar-client-portal' ),
				'category'        => 'widgets',
				'icon'            => 'awards',
				'editor_script'   => 'masar-case-block',
				'attributes'      => array(
					'id' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'render_callback' => array( __CLASS__, 'block' ),
			)
		);
	}

	/**
	 * Case studies for a client.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function for_client( $client_id ) {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 5,
				'meta_key'       => '_masar_client_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => (int) $client_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * Stored case study settings.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function data( $post_id ) {
		$data = get_post_meta( (int) $post_id, '_masar_case', true );
		$data = is_array( $data ) ? $data : array();
		$data = wp_parse_args(
			$data,
			array(
				'client_id'           => 0,
				'anonymized_name'     => '',
				'intro'               => '',
				'kpi_ids'             => array(),
				'hide_absolutes'      => 0,
				'include_events'      => 0,
				'include_experiments' => 0,
				'use_testimonial'     => 0,
			)
		);
		$data['kpi_ids'] = array_map( 'intval', (array) $data['kpi_ids'] );
		return $data;
	}

	/**
	 * Create or update the case study of a client.
	 *
	 * @param int   $client_id Client id.
	 * @param int   $post_id   Existing post id, 0 for new.
	 * @param array $data      Settings.
	 * @return int|\WP_Error
	 */
	public static function save( $client_id, $post_id, array $data ) {
		$client = Clients::get( (int) $client_id );
		if ( ! $client ) {
			return new \WP_Error( 'masar_case_client', __( 'Client not found.', 'masar-client-portal' ) );
		}

		$title = ! empty( $data['anonymized_name'] ) ? $data['anonymized_name'] : $client['name'];
		$post  = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => sanitize_text_field( $title ),
		);
		if ( $post_id ) {
			$post['ID'] = (int) $post_id;
			$result     = wp_update_post( $post, true );
		} else {
			$result = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$post_id = (int) $result;
		$clean   = array(
			'client_id'           => (int) $client_id,
			'anonymized_name'     => isset( $data['anonymized_name'] ) ? sanitize_text_field( $data['anonymized_name'] ) : '',
			'intro'               => isset( $data['intro'] ) ? wp_kses_post( $data['intro'] ) : '',
			'kpi_ids'             => isset( $data['kpi_ids'] ) ? array_map( 'absint', (array) $data['kpi_ids'] ) : array(),
			'hide_absolutes'      => empty( $data['hide_absolutes'] ) ? 0 : 1,
			'include_events'      => empty( $data['include_events'] ) ? 0 : 1,
			'include_experiments' => empty( $data['include_experiments'] ) ? 0 : 1,
			'use_testimonial'     => empty( $data['use_testimonial'] ) ? 0 : 1,
		);
		update_post_meta( $post_id, '_masar_client_id', (int) $client_id );
		update_post_meta( $post_id, '_masar_case', $clean );

		$content = get_post_field( 'post_content', $post_id );
		if ( '' === trim( (string) $content ) ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => '<!-- wp:masar/case-study {"id":' . $post_id . '} /-->',
				)
			);
		}

		return $post_id;
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'masar_case_study' );
		$id   = (int) $atts['id'];
		if ( ! $id ) {
			$id = get_the_ID();
		}
		return self::render( $id );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function block( $attributes ) {
		$id = isset( $attributes['id'] ) ? (int) $attributes['id'] : 0;
		if ( ! $id ) {
			$id = get_the_ID();
		}
		return self::render( $id );
	}

	/**
	 * Render one case study.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function render( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return '';
		}
		$data   = self::data( (int) $post->ID );
		$client = Clients::get( (int) $data['client_id'] );
		if ( ! $client ) {
			return '';
		}

		$html  = '<div class="masar-case">';
		$html .= '<h2>' . esc_html( get_the_title( $post ) ) . '</h2>';
		if ( ! empty( $data['intro'] ) ) {
			$html .= '<p class="masar-case-intro">' . esc_html( wp_strip_all_tags( $data['intro'] ) ) . '</p>';
		}

		$results = array();
		foreach ( $data['kpi_ids'] as $kpi_id ) {
			$kpi = Kpis::get( (int) $kpi_id );
			if ( ! $kpi ) {
				continue;
			}
			$summary = Kpis::summary( $kpi );
			$change  = $summary['change'];
			$value   = Helpers::pct_label( $change );
			if ( ! $data['hide_absolutes'] && null !== $summary['latest_value'] ) {
				$value .= ' (' . Kpis::format_value( $kpi, $summary['latest_value'] ) . ')';
			}
			$results[] = array(
				'name'   => $kpi['name'],
				'value'  => $value,
				'trend'  => $summary['trend'],
			);
		}
		if ( $results ) {
			$html .= '<ul class="masar-case-results">';
			foreach ( $results as $result ) {
				$html .= '<li class="is-' . esc_attr( $result['trend'] ) . '"><strong>' . esc_html( $result['name'] ) . '</strong> <span>' . esc_html( $result['value'] ) . '</span></li>';
			}
			$html .= '</ul>';
		}

		if ( $data['include_events'] ) {
			$events = Events::for_client( (int) $client['id'], true );
			if ( $events ) {
				$html .= '<h3>' . esc_html__( 'What happened', 'masar-client-portal' ) . '</h3><ol class="masar-case-timeline">';
				foreach ( $events as $event ) {
					$html .= '<li><span>' . esc_html( Helpers::date( $event['event_date'] ) ) . '</span> <strong>' . esc_html( $event['label'] ) . '</strong>';
					if ( ! empty( $event['description'] ) ) {
						$html .= ' ' . esc_html( $event['description'] );
					}
					$html .= '</li>';
				}
				$html .= '</ol>';
			}
		}

		if ( $data['include_experiments'] ) {
			$experiments = array();
			foreach ( Updates::for_client( (int) $client['id'], true ) as $update ) {
				if ( 'experiment' === $update['type'] ) {
					$experiments[] = $update;
				}
			}
			if ( $experiments ) {
				$html .= '<h3>' . esc_html__( 'Experiments', 'masar-client-portal' ) . '</h3><ul class="masar-case-experiments">';
				foreach ( $experiments as $experiment ) {
					$html .= '<li><strong>' . esc_html( $experiment['title'] ) . '</strong> ' . esc_html( wp_strip_all_tags( (string) $experiment['body'] ) ) . '</li>';
				}
				$html .= '</ul>';
			}
		}

		if ( $data['use_testimonial'] ) {
			$testimonial = Nps::testimonial( (int) $client['id'] );
			if ( $testimonial && ! empty( $testimonial['comment'] ) ) {
				$html .= '<blockquote class="masar-case-quote">' . esc_html( $testimonial['comment'] ) . '</blockquote>';
			}
		}

		$html .= '</div>';
		return $html;
	}
}

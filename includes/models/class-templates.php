<?php
/**
 * Templates model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Reusable plan templates.
 */
final class Templates extends Model {

	protected static $table    = 'templates';
	protected static $log_type = 'template';

	protected static $casts = array(
		'name'        => 'text',
		'description' => 'textarea',
		'structure'   => 'json',
	);

	/**
	 * All templates.
	 *
	 * @return array
	 */
	public static function all( array $where = array(), $order = 'id ASC', $limit = 0 ) {
		return parent::all( $where, $order, $limit );
	}

	/**
	 * The four templates shipped with the plugin.
	 *
	 * @return array
	 */
	public static function defaults() {
		$base = array(
			array(
				'name'        => __( 'Monthly SEO plan', 'masar-client-portal' ),
				'description' => __( 'A four week SEO sprint: technical audit, on-page work, then content and authority.', 'masar-client-portal' ),
				'structure'   => array(
					'phases' => array(
						array(
							'title'    => __( 'Technical audit', 'masar-client-portal' ),
							'offset'   => 0,
							'duration' => 7,
							'tasks'    => array(
								array(
									'title'       => __( 'Crawl the site and list technical issues', 'masar-client-portal' ),
									'lane'        => 'now',
									'due_offset'  => 2,
									'visibility'  => 'public',
								),
								array(
									'title'      => __( 'Fix broken links and redirect chains', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 4,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Core Web Vitals report', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 6,
									'visibility' => 'public',
								),
							),
						),
						array(
							'title'    => __( 'On-page optimization', 'masar-client-portal' ),
							'offset'   => 7,
							'duration' => 14,
							'tasks'    => array(
								array(
									'title'      => __( 'Optimize the 10 highest value pages', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 4,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Internal linking pass', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 9,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Add schema markup', 'masar-client-portal' ),
									'lane'       => 'later',
									'due_offset' => 13,
									'visibility' => 'public',
								),
							),
						),
						array(
							'title'    => __( 'Content and authority', 'masar-client-portal' ),
							'offset'   => 21,
							'duration' => 9,
							'tasks'    => array(
								array(
									'title'      => __( 'Publish four articles', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 5,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Outreach for five backlinks', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 7,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Prepare the monthly report', 'masar-client-portal' ),
									'lane'       => 'later',
									'due_offset' => 9,
									'visibility' => 'public',
								),
							),
						),
					),
					'kpis'   => array(
						array(
							'name'      => __( 'Organic sessions', 'masar-client-portal' ),
							'unit'      => 'number',
							'direction' => 'higher_better',
						),
						array(
							'name'      => __( 'Organic conversions', 'masar-client-portal' ),
							'unit'      => 'number',
							'direction' => 'higher_better',
						),
						array(
							'name'      => __( 'Average position', 'masar-client-portal' ),
							'unit'      => 'number',
							'direction' => 'lower_better',
						),
					),
				),
			),
			array(
				'name'        => __( 'Meta ads campaign launch', 'masar-client-portal' ),
				'description' => __( 'Setup and tracking, creative and launch, then the first optimization round.', 'masar-client-portal' ),
				'structure'   => array(
					'phases' => array(
						array(
							'title'    => __( 'Setup and tracking', 'masar-client-portal' ),
							'offset'   => 0,
							'duration' => 5,
							'tasks'    => array(
								array(
									'title'      => __( 'Get Business Manager access', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 1,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Verify pixel and Conversions API', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 3,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Build the audiences', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 4,
									'visibility' => 'public',
								),
							),
						),
						array(
							'title'    => __( 'Creative and launch', 'masar-client-portal' ),
							'offset'   => 5,
							'duration' => 7,
							'tasks'    => array(
								array(
									'title'      => __( 'Produce six ad creatives', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 4,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Set up the campaign structure', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 5,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Launch the campaign', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 7,
									'visibility' => 'public',
								),
							),
						),
						array(
							'title'    => __( 'Optimization', 'masar-client-portal' ),
							'offset'   => 12,
							'duration' => 18,
							'tasks'    => array(
								array(
									'title'      => __( 'First optimization round', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 7,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Creative refresh', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 14,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Month one report', 'masar-client-portal' ),
									'lane'       => 'later',
									'due_offset' => 18,
									'visibility' => 'public',
								),
							),
						),
					),
					'kpis'   => array(
						array(
							'name'      => __( 'ROAS', 'masar-client-portal' ),
							'unit'      => 'number',
							'direction' => 'higher_better',
						),
						array(
							'name'      => __( 'Cost per acquisition', 'masar-client-portal' ),
							'unit'      => 'currency',
							'direction' => 'lower_better',
						),
					),
				),
			),
			array(
				'name'        => __( 'Ad account audit', 'masar-client-portal' ),
				'description' => __( 'A one week audit of structure, tracking, creative and audiences.', 'masar-client-portal' ),
				'structure'   => array(
					'phases' => array(
						array(
							'title'    => __( 'Audit', 'masar-client-portal' ),
							'offset'   => 0,
							'duration' => 7,
							'tasks'    => array(
								array(
									'title'      => __( 'Review the account structure', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 2,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Verify tracking and attribution', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 3,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Review creative performance', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 5,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Check audience overlap and frequency', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 6,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Deliver the audit report and roadmap', 'masar-client-portal' ),
									'lane'       => 'later',
									'due_offset' => 7,
									'visibility' => 'public',
								),
							),
						),
					),
					'kpis'   => array(
						array(
							'name'      => __( 'Cost per acquisition', 'masar-client-portal' ),
							'unit'      => 'currency',
							'direction' => 'lower_better',
						),
						array(
							'name'      => __( 'ROAS', 'masar-client-portal' ),
							'unit'      => 'number',
							'direction' => 'higher_better',
						),
					),
				),
			),
			array(
				'name'        => __( 'New client onboarding checklist', 'masar-client-portal' ),
				'description' => __( 'Everything needed before work starts: access, tracking, assets and analytics.', 'masar-client-portal' ),
				'structure'   => array(
					'phases' => array(
						array(
							'title'    => __( 'Access and assets', 'masar-client-portal' ),
							'offset'   => 0,
							'duration' => 10,
							'tasks'    => array(
								array(
									'title'      => __( 'Business Manager access', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 1,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Ad account access', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 2,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Pixel and Conversions API access', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 3,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Domain verification', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 4,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Brand assets: logo, fonts and colors', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 5,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Website admin access', 'masar-client-portal' ),
									'lane'       => 'next',
									'due_offset' => 6,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Analytics access', 'masar-client-portal' ),
									'lane'       => 'now',
									'due_offset' => 4,
									'visibility' => 'public',
								),
								array(
									'title'      => __( 'Kickoff call notes', 'masar-client-portal' ),
									'lane'       => 'later',
									'due_offset' => 7,
									'visibility' => 'public',
								),
							),
						),
					),
					'kpis'   => array(),
				),
			),
		);
		return array_merge( $base, self::extra() );
	}

	/** Verify the nested schema before storing or using a plan. */
	public static function valid_structure( $plan ) {
		if ( ! is_array( $plan ) || ! is_array( $plan['phases'] ?? null ) || ! is_array( $plan['kpis'] ?? array() ) ) {
			return false;
		}
		if ( isset( $plan['type'] ) && ! in_array( $plan['type'], array_keys( Helpers::project_types() ), true ) ) {
			return false;
		}
		foreach ( $plan['phases'] as $phase ) {
			if ( ! is_string( $phase['title'] ?? null ) || ! is_array( $phase['tasks'] ?? array() ) || ! is_numeric( $phase['duration'] ?? 7 ) || ! is_numeric( $phase['offset'] ?? 0 ) ) {
				return false;
			}
			foreach ( $phase['tasks'] ?? array() as $task ) {
				if ( ! is_string( $task['title'] ?? null ) || ! is_numeric( $task['due_offset'] ?? 0 ) || ! in_array( $task['visibility'] ?? 'public', array( 'public', 'internal' ), true ) || ! in_array( $task['lane'] ?? 'next', array( 'now', 'next', 'later' ), true ) ) {
					return false;
				}
			}
		}
		foreach ( $plan['kpis'] ?? array() as $kpi ) {
			if ( ! is_string( $kpi['name'] ?? null ) || ! is_string( $kpi['unit'] ?? 'number' ) || ! is_string( $kpi['direction'] ?? 'higher_better' ) ) {
				return false;
			}
		}
		return true;
	}

	public static function extra() {
		$plans = array(
			array( 'ads', __( 'Google Ads', 'masar-client-portal' ), __( 'Map search intent', 'masar-client-portal' ), __( 'Set up conversion tracking', 'masar-client-portal' ), __( 'Launch search campaigns', 'masar-client-portal' ), __( 'Review negative keywords', 'masar-client-portal' ), __( 'Conversions', 'masar-client-portal' ) ),
			array( 'other', __( 'Social media management', 'masar-client-portal' ), __( 'Audit profiles', 'masar-client-portal' ), __( 'Plan the publishing calendar', 'masar-client-portal' ), __( 'Schedule posts', 'masar-client-portal' ), __( 'Review engagement', 'masar-client-portal' ), __( 'Engagements', 'masar-client-portal' ) ),
			array( 'website', __( 'Website design', 'masar-client-portal' ), __( 'Define the sitemap', 'masar-client-portal' ), __( 'Design wireframes', 'masar-client-portal' ), __( 'Build responsive pages', 'masar-client-portal' ), __( 'Test and launch', 'masar-client-portal' ), __( 'Published pages', 'masar-client-portal' ) ),
			array( 'other', __( 'Brand identity', 'masar-client-portal' ), __( 'Interview stakeholders', 'masar-client-portal' ), __( 'Define visual direction', 'masar-client-portal' ), __( 'Create logo variations', 'masar-client-portal' ), __( 'Deliver brand guidelines', 'masar-client-portal' ), __( 'Delivered assets', 'masar-client-portal' ) ),
			array( 'store', __( 'E-commerce', 'masar-client-portal' ), __( 'Audit catalog', 'masar-client-portal' ), __( 'Configure payments and shipping', 'masar-client-portal' ), __( 'Test checkout', 'masar-client-portal' ), __( 'Optimize product pages', 'masar-client-portal' ), __( 'Orders', 'masar-client-portal' ) ),
			array( 'other', __( 'Content marketing', 'masar-client-portal' ), __( 'Research audience questions', 'masar-client-portal' ), __( 'Build a topic map', 'masar-client-portal' ), __( 'Publish articles', 'masar-client-portal' ), __( 'Measure qualified traffic', 'masar-client-portal' ), __( 'Qualified visits', 'masar-client-portal' ) ),
		);
		$items = array();
		foreach ( $plans as $plan ) {
			$phases = array();
			foreach ( array( __( 'Preparation', 'masar-client-portal' ), __( 'Delivery and review', 'masar-client-portal' ) ) as $i => $title ) {
				$phases[] = array(
					'title' => $title, 'offset' => $i * 7, 'duration' => 7,
					'tasks' => array(
						array( 'title' => $plan[ 2 + $i * 2 ], 'lane' => $i ? 'next' : 'now', 'due_offset' => 2, 'visibility' => 'public' ),
						array( 'title' => $plan[ 3 + $i * 2 ], 'lane' => $i ? 'later' : 'next', 'due_offset' => 6, 'visibility' => 'public' ),
					),
				);
			}
			$items[] = array(
				'name' => $plan[1], 'description' => $plan[2] . ' · ' . $plan[5],
				'structure' => array( 'type' => $plan[0], 'phases' => $phases, 'kpis' => array( array( 'name' => $plan[6], 'unit' => 'number', 'direction' => 'higher_better' ) ) ),
			);
		}
		return $items;
	}

	public static function install_extra() {
		$known = array_column( self::all(), 'name' );
		foreach ( self::extra() as $item ) {
			if ( ! in_array( $item['name'], $known, true ) ) {
				$item['structure'] = wp_json_encode( $item['structure'] );
				self::insert( $item );
			}
		}
	}

	public static function seed_defaults() {
		if ( self::count() > 0 ) {
			return;
		}
		foreach ( self::defaults() as $template ) {
			self::insert(
				array(
					'name'        => $template['name'],
					'description' => $template['description'],
					'structure'   => wp_json_encode( $template['structure'] ),
				)
			);
		}
	}

	/**
	 * Apply a template to a client, creating a project with phases, tasks and KPIs.
	 *
	 * @param int    $template_id Template id.
	 * @param int    $client_id   Client id.
	 * @param string $start_date  Start date Y-m-d.
	 * @param string $source      Source.
	 * @return int|\WP_Error Project id.
	 */
	public static function apply( $template_id, $client_id, $start_date, $source = '' ) {
		$template = self::get( (int) $template_id );
		if ( ! $template ) {
			return new \WP_Error( 'masar_template_missing', __( 'That template does not exist.', 'masar-client-portal' ) );
		}
		$client = Clients::get( (int) $client_id );
		if ( ! $client ) {
			return new \WP_Error( 'masar_client_missing', __( 'That client does not exist.', 'masar-client-portal' ) );
		}

		$start = Helpers::sanitize_date( $start_date );
		if ( ! $start ) {
			$start = Helpers::today();
		}
		$structure = Helpers::json( $template['structure'] );
		if ( ! self::valid_structure( $structure ) ) {
			return new \WP_Error( 'masar_template_json', __( 'The structure must be valid JSON.', 'masar-client-portal' ) );
		}
		$phases    = isset( $structure['phases'] ) && is_array( $structure['phases'] ) ? $structure['phases'] : array();

		$end = $start;
		foreach ( $phases as $phase ) {
			$offset   = isset( $phase['offset'] ) ? (int) $phase['offset'] : 0;
			$duration = isset( $phase['duration'] ) ? (int) $phase['duration'] : 7;
			$phase_end = gmdate( 'Y-m-d', strtotime( $start . ' +' . ( $offset + $duration ) . ' days' ) );
			if ( $phase_end > $end ) {
				$end = $phase_end;
			}
		}

		$project_id = Projects::create(
			array(
				'client_id'  => (int) $client_id,
				'title'      => $template['name'],
				'type'       => $structure['type'] ?? ( false !== stripos( $template['name'], 'seo' ) ? 'seo' : 'ads' ),
				'start_date' => $start,
				'end_date'   => $end,
				'status'     => 'active',
			),
			$source
		);

		foreach ( $phases as $index => $phase ) {
			$offset       = isset( $phase['offset'] ) ? (int) $phase['offset'] : 0;
			$duration     = isset( $phase['duration'] ) ? (int) $phase['duration'] : 7;
			$phase_start  = gmdate( 'Y-m-d', strtotime( $start . ' +' . $offset . ' days' ) );
			$phase_end    = gmdate( 'Y-m-d', strtotime( $start . ' +' . ( $offset + $duration ) . ' days' ) );
			$phase_id     = Phases::create(
				array(
					'project_id' => $project_id,
					'title'      => isset( $phase['title'] ) ? $phase['title'] : '',
					'start_date' => $phase_start,
					'end_date'   => $phase_end,
					'status'     => 0 === $index ? 'active' : 'planned',
					'sort'       => $index + 1,
				),
				$source
			);

			$tasks = isset( $phase['tasks'] ) && is_array( $phase['tasks'] ) ? $phase['tasks'] : array();
			foreach ( $tasks as $task_index => $task ) {
				$due_offset = isset( $task['due_offset'] ) ? (int) $task['due_offset'] : $duration;
				$due        = gmdate( 'Y-m-d', strtotime( $phase_start . ' +' . $due_offset . ' days' ) );
				Tasks::create(
					array(
						'project_id' => $project_id,
						'phase_id'   => $phase_id,
						'title'      => isset( $task['title'] ) ? $task['title'] : '',
						'lane'       => isset( $task['lane'] ) ? $task['lane'] : 'next',
						'visibility' => isset( $task['visibility'] ) ? $task['visibility'] : 'public',
						'status'     => 'planned',
						'due_date'   => $due,
						'sort'       => $task_index + 1,
					),
					$source
				);
			}
		}

		$kpis = isset( $structure['kpis'] ) && is_array( $structure['kpis'] ) ? $structure['kpis'] : array();
		foreach ( $kpis as $index => $kpi ) {
			Kpis::create(
				array(
					'client_id'  => (int) $client_id,
					'project_id' => $project_id,
					'name'       => isset( $kpi['name'] ) ? $kpi['name'] : '',
					'unit'       => isset( $kpi['unit'] ) ? $kpi['unit'] : 'number',
					'direction'  => isset( $kpi['direction'] ) ? $kpi['direction'] : 'higher_better',
					'sort'       => $index + 1,
				),
				$source
			);
		}

		return $project_id;
	}
}

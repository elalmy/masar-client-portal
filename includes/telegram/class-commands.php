<?php
/**
 * Telegram commands.
 *
 * @package Masar
 */

namespace Masar\Telegram;

use Masar\Helpers;
use Masar\Logger;
use Masar\Models\Access_Links;
use Masar\Models\Budgets;
use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Snapshots;
use Masar\Models\Tasks;
use Masar\Models\Tg_Users;
use Masar\Models\Updates;

defined( 'ABSPATH' ) || exit;

/**
 * Implements every bot command, the multi step flows and the button callbacks.
 */
final class Commands {

	const PAGE = 8;
	const SRC  = 'telegram';

	/**
	 * Send a reply.
	 *
	 * @param array      $ctx      Context.
	 * @param string     $text     Plain text, escaped here.
	 * @param array|null $keyboard Inline keyboard.
	 * @return void
	 */
	private static function reply( array $ctx, $text, $keyboard = null ) {
		Api::send_message( $ctx['chat_id'], Bot::escape( $text ), $keyboard );
	}

	/**
	 * Run a command.
	 *
	 * @param array  $ctx     Context.
	 * @param string $command Command without slash.
	 * @param string $args    Remaining text.
	 * @return void
	 */
	public static function run( array $ctx, $command, $args = '' ) {
		switch ( $command ) {
			case 'start':
			case 'help':
				self::help( $ctx );
				return;
			case 'clients':
				self::clients( $ctx );
				return;
			case 'client':
				self::client_switch( $ctx );
				return;
			case 'today':
				self::today( $ctx );
				return;
			case 'next':
				self::next_steps( $ctx );
				return;
			case 'add':
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_title', 'data' => array() ) );
				self::reply( $ctx, __( 'Task title? Send it now, or /cancel.', 'masar-client-portal' ) );
				return;
			case 'phase':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'phase_title', 'data' => array() ) );
				self::reply( $ctx, __( 'Phase title? Send it now, or /cancel.', 'masar-client-portal' ) );
				return;
			case 'done':
				self::list_tasks( $ctx, 'done', 0 );
				return;
			case 'now':
				self::list_tasks( $ctx, 'now', 0 );
				return;
			case 'wait':
				self::list_tasks( $ctx, 'wait', 0 );
				return;
			case 'kpi':
				self::kpi_list( $ctx );
				return;
			case 'event':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'event_label', 'data' => array() ) );
				self::reply( $ctx, __( 'Event label? For example: Launched retargeting.', 'masar-client-portal' ) );
				return;
			case 'update':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'update_text', 'data' => array() ) );
				self::reply( $ctx, __( 'Write the update the client will see.', 'masar-client-portal' ) );
				return;
			case 'note':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'note_text', 'data' => array() ) );
				self::reply( $ctx, __( 'Write the internal note. The client never sees it.', 'masar-client-portal' ) );
				return;
			case 'decision':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'decision_title', 'data' => array() ) );
				self::reply( $ctx, __( 'What was decided?', 'masar-client-portal' ) );
				return;
			case 'experiment':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'exp_hypothesis', 'data' => array() ) );
				self::reply( $ctx, __( 'Experiment hypothesis?', 'masar-client-portal' ) );
				return;
			case 'budget':
				self::budget( $ctx );
				return;
			case 'status':
				self::status( $ctx );
				return;
			case 'link':
				self::links( $ctx );
				return;
			case 'report':
				self::report( $ctx );
				return;
			case 'find':
				if ( '' !== trim( $args ) ) {
					self::find( $ctx, $args );
					return;
				}
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'find_query', 'data' => array() ) );
				self::reply( $ctx, __( 'What are you looking for?', 'masar-client-portal' ) );
				return;
			case 'undo':
				self::undo( $ctx );
				return;
			default:
				self::reply( $ctx, __( 'Unknown command. Send /help.', 'masar-client-portal' ) );
		}
	}

	/**
	 * Help text.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function help( array $ctx ) {
		$lines   = array();
		$lines[] = '<b>' . __( 'Masar commands', 'masar-client-portal' ) . '</b>';
		$lines[] = '/clients · /client · /today · /next';
		$lines[] = '/add · /phase · /done · /now · /wait';
		$lines[] = '/kpi · /event · /update · /note · /decision · /experiment';
		$lines[] = '/budget · /status · /link · /report · /find · /undo';
		$lines[] = '/cancel · /logout';
		$active  = self::active_label( $ctx );
		if ( $active ) {
			$lines[] = '';
			$lines[] = __( 'Active:', 'masar-client-portal' ) . ' ' . $active;
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", $lines ) );
	}

	/**
	 * Label of the active client and project.
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	private static function active_label( array $ctx ) {
		if ( ! $ctx['client_id'] ) {
			return '';
		}
		$client = Clients::get( (int) $ctx['client_id'] );
		if ( ! $client || ! Helpers::can_access_client( (int) $client['id'] ) ) {
			return '';
		}
		$label = $client['name'];
		if ( $ctx['project_id'] ) {
			$project = Projects::get( (int) $ctx['project_id'] );
			if ( $project ) {
				$label .= ' · ' . $project['title'];
			}
		}
		return $label;
	}

	/**
	 * Make sure a client is selected.
	 *
	 * @param array $ctx Context.
	 * @return bool
	 */
	private static function require_client( array $ctx ) {
		if ( $ctx['client_id'] && Helpers::can_access_client( (int) $ctx['client_id'] ) ) {
			return true;
		}
		self::reply( $ctx, __( 'Pick a client first with /client.', 'masar-client-portal' ) );
		return false;
	}

	/**
	 * Active project, falling back to the primary one.
	 *
	 * @param array $ctx Context.
	 * @return array|null
	 */
	private static function project( array $ctx ) {
		if ( $ctx['project_id'] ) {
			$project = Projects::get( (int) $ctx['project_id'] );
			if ( $project && (int) $project['client_id'] === (int) $ctx['client_id'] ) {
				return $project;
			}
		}
		return Clients::primary_project( (int) $ctx['client_id'] );
	}

	/**
	 * /clients.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function clients( array $ctx ) {
		$clients = Helpers::visible_clients( array( 'status' => array( 'active', 'paused' ) ) );
		if ( empty( $clients ) ) {
			self::reply( $ctx, __( 'No clients yet.', 'masar-client-portal' ) );
			return;
		}
		$lines    = array( '<b>' . __( 'Clients', 'masar-client-portal' ) . '</b>' );
		$keyboard = array();
		$row      = array();
		foreach ( $clients as $client ) {
			$progress = Clients::progress( (int) $client['id'] );
			$lines[]  = Helpers::health_emoji( $client['health'] ) . ' ' . $client['name'] . ' · ' . Helpers::number( $progress['percent'] ) . '%';
			$row[]    = array(
				'text'          => $client['name'],
				'callback_data' => 'c:s:' . (int) $client['id'],
			);
			if ( count( $row ) >= 2 ) {
				$keyboard[] = $row;
				$row        = array();
			}
		}
		if ( $row ) {
			$keyboard[] = $row;
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ), $keyboard );
	}

	/**
	 * Escape helper for prebuilt lines.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	public static function esc( $line ) {
		if ( 0 === strpos( $line, '<b>' ) ) {
			return $line;
		}
		return Bot::escape( $line );
	}

	/**
	 * /client.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function client_switch( array $ctx ) {
		$clients = Helpers::visible_clients( array( 'status' => array( 'active', 'paused' ) ) );
		if ( empty( $clients ) ) {
			self::reply( $ctx, __( 'No clients yet.', 'masar-client-portal' ) );
			return;
		}
		$keyboard = array();
		$row      = array();
		foreach ( $clients as $client ) {
			$row[] = array(
				'text'          => $client['name'],
				'callback_data' => 'c:s:' . (int) $client['id'],
			);
			if ( count( $row ) >= 2 ) {
				$keyboard[] = $row;
				$row        = array();
			}
		}
		if ( $row ) {
			$keyboard[] = $row;
		}
		self::reply( $ctx, __( 'Which client are you working on?', 'masar-client-portal' ), $keyboard );
	}

	/**
	 * /today.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function today( array $ctx ) {
		$scope   = Helpers::client_scope_ids();
		$today   = Tasks::due_on( Helpers::today(), $scope );
		$overdue = Tasks::overdue( $scope );

		$lines = array( '<b>' . __( 'Today', 'masar-client-portal' ) . '</b>' );
		if ( empty( $today ) && empty( $overdue ) ) {
			$lines[] = __( 'Nothing due and nothing overdue.', 'masar-client-portal' );
			Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ) );
			return;
		}

		$keyboard = array();
		foreach ( array_slice( $overdue, 0, 5 ) as $task ) {
			$lines[]    = '🔴 ' . $task['title'] . ' · ' . Clients::name( Tasks::client_id( (int) $task['id'] ) );
			$keyboard[] = array(
				array(
					'text'          => '✅ ' . mb_substr( $task['title'], 0, 20 ),
					'callback_data' => 't:d:' . (int) $task['id'],
				),
			);
		}
		foreach ( array_slice( $today, 0, 8 ) as $task ) {
			$lines[]    = '• ' . $task['title'] . ' · ' . Clients::name( Tasks::client_id( (int) $task['id'] ) );
			$keyboard[] = array(
				array(
					'text'          => '✅ ' . mb_substr( $task['title'], 0, 20 ),
					'callback_data' => 't:d:' . (int) $task['id'],
				),
			);
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ), $keyboard );
	}

	/**
	 * /next.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function next_steps( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$project = self::project( $ctx );
		if ( ! $project ) {
			self::reply( $ctx, __( 'This client has no project yet.', 'masar-client-portal' ) );
			return;
		}
		$tasks = Tasks::for_project( (int) $project['id'] );
		$lanes = Tasks::by_lane( $tasks );
		$lines = array( '<b>' . self::esc( $project['title'] ) . '</b>' );
		foreach ( Helpers::lanes() as $key => $label ) {
			$lines[] = '<b>' . self::esc( $label ) . '</b>';
			if ( empty( $lanes[ $key ] ) ) {
				$lines[] = '—';
				continue;
			}
			foreach ( array_slice( $lanes[ $key ], 0, 8 ) as $task ) {
				$mark    = 'done' === $task['status'] ? '✅' : ( 'waiting_client' === $task['status'] ? '⏳' : '•' );
				$lines[] = $mark . ' ' . $task['title'];
			}
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ) );
	}

	/**
	 * Task list with action buttons.
	 *
	 * @param array  $ctx  Context.
	 * @param string $list List key: done, now, wait.
	 * @param int    $page Page index.
	 * @return void
	 */
	private static function list_tasks( array $ctx, $list, $page = 0 ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$project = self::project( $ctx );
		if ( ! $project ) {
			self::reply( $ctx, __( 'This client has no project yet.', 'masar-client-portal' ) );
			return;
		}

		$tasks = array();
		foreach ( Tasks::for_project( (int) $project['id'] ) as $task ) {
			if ( 'done' === $task['status'] ) {
				continue;
			}
			$tasks[] = $task;
		}

		$titles = array(
			'done' => __( 'Which task is done?', 'masar-client-portal' ),
			'now'  => __( 'Which task are you working on now?', 'masar-client-portal' ),
			'wait' => __( 'Which task is waiting on the client?', 'masar-client-portal' ),
		);
		$verbs  = array(
			'done' => 'd',
			'now'  => 'n',
			'wait' => 'w',
		);

		if ( empty( $tasks ) ) {
			self::reply( $ctx, __( 'There are no open tasks.', 'masar-client-portal' ) );
			return;
		}

		$page  = max( 0, (int) $page );
		$slice = array_slice( $tasks, $page * self::PAGE, self::PAGE );

		$keyboard = array();
		foreach ( $slice as $task ) {
			$keyboard[] = array(
				array(
					'text'          => mb_substr( $task['title'], 0, 45 ),
					'callback_data' => 't:' . $verbs[ $list ] . ':' . (int) $task['id'],
				),
			);
		}

		$nav = array();
		if ( $page > 0 ) {
			$nav[] = array(
				'text'          => '← ' . __( 'Back', 'masar-client-portal' ),
				'callback_data' => 'p:' . $list . ':' . ( $page - 1 ),
			);
		}
		if ( count( $tasks ) > ( $page + 1 ) * self::PAGE ) {
			$nav[] = array(
				'text'          => __( 'More', 'masar-client-portal' ) . ' →',
				'callback_data' => 'p:' . $list . ':' . ( $page + 1 ),
			);
		}
		if ( $nav ) {
			$keyboard[] = $nav;
		}

		self::reply( $ctx, $titles[ $list ], $keyboard );
	}

	/**
	 * KPI picker.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function kpi_list( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$kpis = Kpis::for_client( (int) $ctx['client_id'] );
		if ( empty( $kpis ) ) {
			self::reply( $ctx, __( 'No KPIs for this client yet.', 'masar-client-portal' ) );
			return;
		}
		$keyboard = array();
		foreach ( $kpis as $kpi ) {
			$keyboard[] = array(
				array(
					'text'          => mb_substr( $kpi['name'], 0, 45 ),
					'callback_data' => 'k:k:' . (int) $kpi['id'],
				),
			);
		}
		self::reply( $ctx, __( 'Which KPI?', 'masar-client-portal' ), $keyboard );
	}

	/**
	 * /budget.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function budget( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$project = self::project( $ctx );
		if ( ! $project ) {
			self::reply( $ctx, __( 'This client has no project yet.', 'masar-client-portal' ) );
			return;
		}
		$row = Budgets::for_period( (int) $project['id'], Helpers::current_period() );
		Tg_Users::set_state(
			$ctx['chat_id'],
			array(
				'step' => 'budget_spent',
				'data' => array( 'project_id' => (int) $project['id'] ),
			)
		);
		self::reply(
			$ctx,
			sprintf(
				/* translators: 1: month, 2: planned, 3: spent. */
				__( '%1$s budget. Planned %2$s, spent %3$s. Send the new spent amount.', 'masar-client-portal' ),
				Helpers::period_label( Helpers::current_period() ),
				$row ? Helpers::number( $row['planned'], 2 ) : '0',
				$row ? Helpers::number( $row['spent'], 2 ) : '0'
			)
		);
	}

	/**
	 * /status.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function status( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$levels = Helpers::health_levels();
		self::reply(
			$ctx,
			__( 'How is this client?', 'masar-client-portal' ),
			array(
				array(
					array( 'text' => '🟢 ' . $levels['green'], 'callback_data' => 'h:g' ),
					array( 'text' => '🟡 ' . $levels['yellow'], 'callback_data' => 'h:y' ),
					array( 'text' => '🔴 ' . $levels['red'], 'callback_data' => 'h:r' ),
				),
			)
		);
	}

	/**
	 * /link.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function links( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		$links = Access_Links::for_client( (int) $ctx['client_id'] );
		if ( empty( $links ) ) {
			self::reply( $ctx, __( 'No portal links yet. Create one in WP Admin.', 'masar-client-portal' ) );
			return;
		}
		$lines    = array( '<b>' . __( 'Portal links', 'masar-client-portal' ) . '</b>' );
		$keyboard = array();
		foreach ( $links as $link ) {
			$valid   = Access_Links::is_valid( $link );
			$lines[] = ( $valid ? '🟢 ' : '⚪ ' ) . $link['label'] . ' · ' . Helpers::number( (int) $link['view_count'] ) . ' ' . __( 'views', 'masar-client-portal' );
			$keyboard[] = array(
				array(
					'text' => '🔗 ' . mb_substr( $link['label'], 0, 18 ),
					'url'  => Helpers::portal_url( $link['token'] ),
				),
				array(
					'text'          => __( 'Regenerate', 'masar-client-portal' ),
					'callback_data' => 'l:r:' . (int) $link['id'],
				),
				array(
					'text'          => __( 'Revoke', 'masar-client-portal' ),
					'callback_data' => 'l:v:' . (int) $link['id'],
				),
			);
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ), $keyboard );
	}

	/**
	 * /report.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function report( array $ctx ) {
		if ( ! self::require_client( $ctx ) ) {
			return;
		}
		self::reply(
			$ctx,
			sprintf(
				/* translators: %s: month. */
				__( 'Lock the report for %s? A locked month never changes again.', 'masar-client-portal' ),
				Helpers::period_label( Helpers::current_period() )
			),
			array(
				array(
					array( 'text' => __( 'Generate and lock', 'masar-client-portal' ), 'callback_data' => 'r:l' ),
					array( 'text' => __( 'Cancel', 'masar-client-portal' ), 'callback_data' => 'f:x' ),
				),
			)
		);
	}

	/**
	 * /find.
	 *
	 * @param array $ctx  Context.
	 * @param string $term Term.
	 * @return void
	 */
	private static function find( array $ctx, $term ) {
		$term = sanitize_text_field( $term );
		$lines = array( '<b>' . __( 'Search results', 'masar-client-portal' ) . '</b>' );
		$found = 0;

		foreach ( Helpers::visible_clients( array( 'status' => array( 'active', 'paused' ) ) ) as $client ) {
			foreach ( Tasks::search( (int) $client['id'], $term ) as $task ) {
				$lines[] = '📋 ' . $task['title'] . ' · ' . $client['name'];
				++$found;
			}
			foreach ( Updates::search( (int) $client['id'], $term ) as $update ) {
				$lines[] = '📝 ' . $update['title'] . ' · ' . $client['name'];
				++$found;
			}
			if ( $found > 20 ) {
				break;
			}
		}

		if ( 0 === $found ) {
			$lines[] = __( 'Nothing found.', 'masar-client-portal' );
		}
		Api::send_message( $ctx['chat_id'], implode( "\n", array_map( array( __CLASS__, 'esc' ), $lines ) ) );
	}

	/**
	 * /undo.
	 *
	 * @param array $ctx Context.
	 * @return void
	 */
	private static function undo( array $ctx ) {
		$entry = Logger::last_undoable( (int) $ctx['user_id'] );
		if ( $entry && ! Logger::can_undo( (int) $entry['id'] ) ) {
			self::reply( $ctx, __( 'You do not have permission to undo that action.', 'masar-client-portal' ) );
			return;
		}
		if ( ! $entry ) {
			self::reply( $ctx, __( 'Nothing to undo.', 'masar-client-portal' ) );
			return;
		}
		$result = Logger::undo( (int) $entry['id'] );
		if ( is_wp_error( $result ) ) {
			self::reply( $ctx, $result->get_error_message() );
			return;
		}
		self::reply(
			$ctx,
			sprintf(
				/* translators: %s: action. */
				__( 'Undone: %s', 'masar-client-portal' ),
				$entry['action']
			)
		);
	}

	/**
	 * Multi step flows.
	 *
	 * @param array  $ctx   Context.
	 * @param array  $state State.
	 * @param string $text  Incoming text.
	 * @return bool Whether the text was consumed.
	 */
	public static function handle_state( array $ctx, array $state, $text ) {
		$step = isset( $state['step'] ) ? $state['step'] : '';
		$data = isset( $state['data'] ) && is_array( $state['data'] ) ? $state['data'] : array();
		$text = trim( (string) $text );

		switch ( $step ) {
			case 'add_title':
				if ( '' === $text ) {
					self::reply( $ctx, __( 'Send the task title as text.', 'masar-client-portal' ) );
					return true;
				}
				if ( ! self::require_client( $ctx ) ) {
					Tg_Users::clear_state( $ctx['chat_id'] );
					return true;
				}
				$data['title'] = $text;
				$project       = self::project( $ctx );
				$phases        = $project ? Phases::for_project( (int) $project['id'] ) : array();
				$keyboard      = array();
				$row           = array();
				foreach ( $phases as $phase ) {
					$row[] = array(
						'text'          => mb_substr( $phase['title'], 0, 20 ),
						'callback_data' => 'a:ph:' . (int) $phase['id'],
					);
					if ( count( $row ) >= 2 ) {
						$keyboard[] = $row;
						$row        = array();
					}
				}
				if ( $row ) {
					$keyboard[] = $row;
				}
				$keyboard[] = array(
					array( 'text' => __( 'No phase', 'masar-client-portal' ), 'callback_data' => 'a:ph:0' ),
				);
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_phase', 'data' => $data ) );
				self::reply( $ctx, __( 'Which phase?', 'masar-client-portal' ), $keyboard );
				return true;

			case 'add_due':
				$date = self::parse_date( $text );
				if ( '' === $date && ! self::is_skip( $text ) ) {
					self::reply( $ctx, __( 'Send a date like 2026-12-20, or - to skip.', 'masar-client-portal' ) );
					return true;
				}
				$data['due_date'] = $date;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_vis', 'data' => $data ) );
				self::reply(
					$ctx,
					__( 'Public or internal?', 'masar-client-portal' ),
					array(
						array(
							array( 'text' => __( 'Public', 'masar-client-portal' ), 'callback_data' => 'a:vi:public' ),
							array( 'text' => __( 'Internal', 'masar-client-portal' ), 'callback_data' => 'a:vi:internal' ),
						),
					)
				);
				return true;

			case 'add_scope':
				Tg_Users::clear_state( $ctx['chat_id'] );
				self::reply( $ctx, __( 'Use the buttons above to choose the scope.', 'masar-client-portal' ) );
				return true;

			case 'phase_title':
				$project = self::project( $ctx );
				if ( ! $project || '' === $text ) {
					self::reply( $ctx, __( 'Send the phase title as text.', 'masar-client-portal' ) );
					return true;
				}
				$data['title']     = $text;
				$data['project_id'] = (int) $project['id'];
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'phase_start', 'data' => $data ) );
				self::reply( $ctx, __( 'Start date? YYYY-MM-DD, or - to skip.', 'masar-client-portal' ) );
				return true;

			case 'phase_start':
				$date = self::parse_date( $text );
				if ( '' === $date && ! self::is_skip( $text ) ) {
					self::reply( $ctx, __( 'Send a date like 2026-12-20, or - to skip.', 'masar-client-portal' ) );
					return true;
				}
				$data['start_date'] = $date;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'phase_end', 'data' => $data ) );
				self::reply( $ctx, __( 'End date? YYYY-MM-DD, or - to skip.', 'masar-client-portal' ) );
				return true;

			case 'phase_end':
				$date = self::parse_date( $text );
				if ( '' === $date && ! self::is_skip( $text ) ) {
					self::reply( $ctx, __( 'Send a date like 2026-12-20, or - to skip.', 'masar-client-portal' ) );
					return true;
				}
				Tg_Users::clear_state( $ctx['chat_id'] );
				Phases::create(
					array(
						'project_id' => (int) $data['project_id'],
						'title'      => $data['title'],
						'start_date' => isset( $data['start_date'] ) ? $data['start_date'] : '',
						'end_date'   => $date,
						'status'     => 'planned',
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Phase created.', 'masar-client-portal' ) );
				return true;

			case 'kpi_value':
				if ( ! is_numeric( str_replace( ',', '', $text ) ) ) {
					self::reply( $ctx, __( 'Send a number.', 'masar-client-portal' ) );
					return true;
				}
				$data['value'] = (float) str_replace( ',', '', $text );
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'kpi_date', 'data' => $data ) );
				self::reply( $ctx, __( 'Date? YYYY-MM-DD, or - for today.', 'masar-client-portal' ) );
				return true;

			case 'kpi_date':
				$date = self::parse_date( $text );
				if ( '' === $date ) {
					$date = Helpers::today();
				}
				Tg_Users::clear_state( $ctx['chat_id'] );
				$result = Kpi_Readings::upsert( (int) $data['kpi_id'], $date, $data['value'], self::SRC );
				if ( is_wp_error( $result ) ) {
					self::reply( $ctx, $result->get_error_message() );
					return true;
				}
				self::reply( $ctx, __( 'Reading saved.', 'masar-client-portal' ) );
				return true;

			case 'event_label':
				if ( '' === $text ) {
					self::reply( $ctx, __( 'Send the event label as text.', 'masar-client-portal' ) );
					return true;
				}
				$data['label'] = $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'event_date', 'data' => $data ) );
				self::reply( $ctx, __( 'Date? YYYY-MM-DD, or - for today.', 'masar-client-portal' ) );
				return true;

			case 'event_date':
				$date = self::parse_date( $text );
				if ( '' === $date ) {
					$date = Helpers::today();
				}
				Tg_Users::clear_state( $ctx['chat_id'] );
				Events::create(
					array(
						'client_id'  => (int) $ctx['client_id'],
						'project_id' => (int) $ctx['project_id'],
						'label'      => $data['label'],
						'event_date' => $date,
						'visibility' => 'public',
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Event added to the charts.', 'masar-client-portal' ) );
				return true;

			case 'update_text':
				Tg_Users::clear_state( $ctx['chat_id'] );
				if ( '' === $text ) {
					self::reply( $ctx, __( 'Send the update as text.', 'masar-client-portal' ) );
					return true;
				}
				Updates::create(
					array(
						'client_id'  => (int) $ctx['client_id'],
						'project_id' => (int) $ctx['project_id'],
						'type'       => 'update',
						'visibility' => 'public',
						'body'       => $text,
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Update published to the portal.', 'masar-client-portal' ) );
				return true;

			case 'note_text':
				Tg_Users::clear_state( $ctx['chat_id'] );
				if ( '' === $text ) {
					self::reply( $ctx, __( 'Send the note as text.', 'masar-client-portal' ) );
					return true;
				}
				Updates::create(
					array(
						'client_id'  => (int) $ctx['client_id'],
						'project_id' => (int) $ctx['project_id'],
						'type'       => 'internal_note',
						'visibility' => 'internal',
						'body'       => $text,
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Internal note saved.', 'masar-client-portal' ) );
				return true;

			case 'decision_title':
				$data['title'] = $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'decision_reason', 'data' => $data ) );
				self::reply( $ctx, __( 'Why? Send the reason.', 'masar-client-portal' ) );
				return true;

			case 'decision_reason':
				Tg_Users::clear_state( $ctx['chat_id'] );
				Updates::create(
					array(
						'client_id'  => (int) $ctx['client_id'],
						'project_id' => (int) $ctx['project_id'],
						'type'       => 'decision',
						'visibility' => 'public',
						'title'      => $data['title'],
						'meta'       => wp_json_encode( array( 'reason' => $text ) ),
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Decision logged.', 'masar-client-portal' ) );
				return true;

			case 'exp_hypothesis':
				$data['hypothesis'] = $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'exp_a', 'data' => $data ) );
				self::reply( $ctx, __( 'Variant A?', 'masar-client-portal' ) );
				return true;

			case 'exp_a':
				$data['variant_a'] = $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'exp_b', 'data' => $data ) );
				self::reply( $ctx, __( 'Variant B?', 'masar-client-portal' ) );
				return true;

			case 'exp_b':
				$data['variant_b'] = $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'exp_result', 'data' => $data ) );
				self::reply( $ctx, __( 'Result? Send - if it is still running.', 'masar-client-portal' ) );
				return true;

			case 'exp_result':
				$data['result'] = self::is_skip( $text ) ? '' : $text;
				Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'exp_decision', 'data' => $data ) );
				self::reply( $ctx, __( 'Decision? Send - to skip.', 'masar-client-portal' ) );
				return true;

			case 'exp_decision':
				Tg_Users::clear_state( $ctx['chat_id'] );
				$data['decision'] = self::is_skip( $text ) ? '' : $text;
				Updates::create(
					array(
						'client_id'  => (int) $ctx['client_id'],
						'project_id' => (int) $ctx['project_id'],
						'type'       => 'experiment',
						'visibility' => 'public',
						'title'      => $data['hypothesis'],
						'meta'       => wp_json_encode( $data ),
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Experiment logged.', 'masar-client-portal' ) );
				return true;

			case 'budget_spent':
				if ( ! is_numeric( str_replace( ',', '', $text ) ) ) {
					self::reply( $ctx, __( 'Send the spent amount as a number.', 'masar-client-portal' ) );
					return true;
				}
				Tg_Users::clear_state( $ctx['chat_id'] );
				$project = Projects::get( (int) $data['project_id'] );
				$row     = Budgets::for_period( (int) $data['project_id'], Helpers::current_period() );
				$client  = Clients::get( (int) $ctx['client_id'] );
				Budgets::save_month(
					(int) $data['project_id'],
					Helpers::current_period(),
					$row ? (float) $row['planned'] : 0,
					(float) str_replace( ',', '', $text ),
					$client ? $client['currency'] : 'EGP',
					self::SRC
				);
				self::reply(
					$ctx,
					sprintf(
						/* translators: %s: project. */
						__( 'Budget updated for %s.', 'masar-client-portal' ),
						$project ? $project['title'] : ''
					)
				);
				return true;

			case 'status_reason':
				Tg_Users::clear_state( $ctx['chat_id'] );
				$client = Clients::get( (int) $ctx['client_id'] );
				if ( ! $client ) {
					self::reply( $ctx, __( 'Client not found.', 'masar-client-portal' ) );
					return true;
				}
				Clients::save(
					(int) $client['id'],
					array(
						'health'        => $data['health'],
						'health_reason' => self::is_skip( $text ) ? '' : $text,
					),
					self::SRC
				);
				self::reply( $ctx, __( 'Client health updated.', 'masar-client-portal' ) );
				return true;

			case 'find_query':
				Tg_Users::clear_state( $ctx['chat_id'] );
				self::find( $ctx, $text );
				return true;

			case 'free_text':
				Tg_Users::clear_state( $ctx['chat_id'] );
				self::reply( $ctx, __( 'Use the buttons above to choose what to do.', 'masar-client-portal' ) );
				return true;
		}

		return false;
	}

	/**
	 * Whether the text means skip.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function is_skip( $text ) {
		return in_array( strtolower( trim( (string) $text ) ), array( '-', 'skip', 'لا', 'تخطي', 'none' ), true );
	}

	/**
	 * Parse a date from free text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function parse_date( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text || self::is_skip( $text ) ) {
			return '';
		}
		$lower = strtolower( $text );
		if ( 'today' === $lower || 'اليوم' === $text ) {
			return Helpers::today();
		}
		if ( 'tomorrow' === $lower || 'غدا' === $text || 'غداً' === $text ) {
			return gmdate( 'Y-m-d', strtotime( Helpers::today() . ' +1 day' ) );
		}
		return Helpers::sanitize_date( $text );
	}

	/**
	 * Handle a button callback.
	 *
	 * @param array  $ctx   Context.
	 * @param string $kind  Kind.
	 * @param string $verb  Verb.
	 * @param string $value Value.
	 * @return void
	 */
	public static function callback( array $ctx, $kind, $verb, $value ) {
		switch ( $kind ) {
			case 'c':
				if ( 's' === $verb ) {
					$client_id = (int) $value;
					if ( ! $client_id || ! Helpers::can_access_client( $client_id ) ) {
						self::reply( $ctx, __( 'You cannot open that client.', 'masar-client-portal' ) );
						return;
					}
					$projects = Projects::for_client( $client_id );
					Tg_Users::set_active( $ctx['chat_id'], $client_id, 0 );
					$client = Clients::get( $client_id );
					if ( count( $projects ) > 1 ) {
						$keyboard = array();
						foreach ( $projects as $project ) {
							$keyboard[] = array(
								array(
									'text'          => mb_substr( $project['title'], 0, 40 ),
									'callback_data' => 'c:p:' . (int) $project['id'],
								),
							);
						}
						self::reply(
							$ctx,
							sprintf(
								/* translators: %s: client. */
								__( 'Active client: %s. Which project?', 'masar-client-portal' ),
								$client ? $client['name'] : ''
							),
							$keyboard
						);
						return;
					}
					if ( $projects ) {
						Tg_Users::set_active( $ctx['chat_id'], $client_id, (int) $projects[0]['id'] );
					}
					self::reply(
						$ctx,
						sprintf(
							/* translators: %s: client. */
							__( 'Active client: %s.', 'masar-client-portal' ),
							$client ? $client['name'] : ''
						)
					);
					return;
				}
				if ( 'p' === $verb ) {
					$project = Projects::get( (int) $value );
					if ( ! $project || ! Helpers::can_access_client( (int) $project['client_id'] ) ) {
						self::reply( $ctx, __( 'You cannot open that project.', 'masar-client-portal' ) );
						return;
					}
					Tg_Users::set_active( $ctx['chat_id'], (int) $project['client_id'], (int) $project['id'] );
					self::reply( $ctx, __( 'Project selected.', 'masar-client-portal' ) );
					return;
				}
				return;

			case 'm':
				if ( 'a' === $verb ) {
					$task = Tasks::get( (int) $value );
					if ( ! $task || ! Helpers::can_access_client( Tasks::client_id( (int) $task['id'] ) ) ) {
						self::reply( $ctx, __( 'You cannot open that task.', 'masar-client-portal' ) );
						return;
					}
					$state = Tg_Users::get_state( $ctx['chat_id'] );
					if ( ! $state || 'attach_file' !== $state['step'] || empty( $state['data']['attachment_id'] ) ) {
						self::reply( $ctx, __( 'Send the file again first.', 'masar-client-portal' ) );
						return;
					}
					Files::attach( (int) $task['id'], (int) $state['data']['attachment_id'], $state['data'] );
					Tg_Users::clear_state( $ctx['chat_id'] );
					self::reply(
						$ctx,
						sprintf(
							/* translators: %s: task title. */
							__( 'Attached to "%s".', 'masar-client-portal' ),
							$task['title']
						)
					);
					return;
				}
				return;

			case 't':
				self::task_callback( $ctx, $verb, (int) $value );
				return;

			case 'k':
				if ( 'k' === $verb ) {
					$kpi = Kpis::get( (int) $value );
					if ( ! $kpi || ! Helpers::can_access_client( (int) $kpi['client_id'] ) ) {
						self::reply( $ctx, __( 'KPI not found.', 'masar-client-portal' ) );
						return;
					}
					Tg_Users::set_state(
						$ctx['chat_id'],
						array(
							'step' => 'kpi_value',
							'data' => array( 'kpi_id' => (int) $kpi['id'] ),
						)
					);
					self::reply(
						$ctx,
						sprintf(
							/* translators: %s: KPI name. */
							__( 'New value for %s?', 'masar-client-portal' ),
							$kpi['name']
						)
					);
				}
				return;

			case 'h':
				$map = array(
					'g' => 'green',
					'y' => 'yellow',
					'r' => 'red',
				);
				if ( ! isset( $map[ $verb ] ) || ! self::require_client( $ctx ) ) {
					return;
				}
				Tg_Users::set_state(
					$ctx['chat_id'],
					array(
						'step' => 'status_reason',
						'data' => array( 'health' => $map[ $verb ] ),
					)
				);
				self::reply( $ctx, __( 'Reason? Send - to leave it empty.', 'masar-client-portal' ) );
				return;

			case 'l':
				if ( ! self::require_client( $ctx ) ) {
					return;
				}
				$link = Access_Links::get( (int) $value );
				if ( ! $link || (int) $link['client_id'] !== (int) $ctx['client_id'] ) {
					self::reply( $ctx, __( 'Link not found.', 'masar-client-portal' ) );
					return;
				}
				// r / v only ask; R / V (sent by the confirm button) act.
				if ( 'r' === $verb || 'v' === $verb ) {
					$question = ( 'r' === $verb )
						/* translators: %s: link label. */
						? __( 'Regenerate "%s"? The current link stops working right away and the client needs the new one.', 'masar-client-portal' )
						/* translators: %s: link label. */
						: __( 'Revoke "%s"? The client loses access through this link right away.', 'masar-client-portal' );
					self::reply(
						$ctx,
						sprintf( $question, $link['label'] ),
						array(
							array(
								array(
									'text'          => ( 'r' === $verb ) ? __( 'Yes, regenerate', 'masar-client-portal' ) : __( 'Yes, revoke', 'masar-client-portal' ),
									'callback_data' => 'l:' . strtoupper( $verb ) . ':' . (int) $link['id'],
								),
								array(
									'text'          => __( 'Cancel', 'masar-client-portal' ),
									'callback_data' => 'f:x',
								),
							),
						)
					);
					return;
				}
				if ( 'R' === $verb ) {
					Access_Links::regenerate( (int) $link['id'], self::SRC );
					self::reply( $ctx, __( 'New token generated. The old link stopped working.', 'masar-client-portal' ) );
				} elseif ( 'V' === $verb ) {
					if ( ! empty( $link['revoked_at'] ) ) {
						self::reply( $ctx, __( 'Link revoked.', 'masar-client-portal' ) );
						return;
					}
					Access_Links::revoke( (int) $link['id'], self::SRC );
					self::reply( $ctx, __( 'Link revoked.', 'masar-client-portal' ) );
				}
				return;

			case 'r':
				if ( 'l' === $verb ) {
					if ( ! self::require_client( $ctx ) ) {
						return;
					}
					$result = Snapshots::build( (int) $ctx['client_id'], Helpers::current_period(), self::SRC );
					if ( is_wp_error( $result ) ) {
						self::reply( $ctx, $result->get_error_message() );
						return;
					}
					self::reply( $ctx, __( 'Month locked.', 'masar-client-portal' ) );
				}
				return;

			case 'f':
				self::free_text_callback( $ctx, $verb );
				return;

			case 'a':
				self::add_callback( $ctx, $verb, $value );
				return;

			case 'p':
				if ( in_array( $verb, array( 'done', 'now', 'wait' ), true ) ) {
					self::list_tasks( $ctx, $verb, (int) $value );
				}
				return;
		}
	}

	/**
	 * Task action callbacks.
	 *
	 * @param array  $ctx     Context.
	 * @param string $verb    d, p, n, w.
	 * @param int    $task_id Task id.
	 * @return void
	 */
	private static function task_callback( array $ctx, $verb, $task_id ) {
		$task = Tasks::get( $task_id );
		if ( ! $task ) {
			self::reply( $ctx, __( 'Task not found.', 'masar-client-portal' ) );
			return;
		}
		$client_id = Tasks::client_id( $task_id );
		if ( ! $client_id || ! Helpers::can_access_client( $client_id ) ) {
			self::reply( $ctx, __( 'You cannot change that task.', 'masar-client-portal' ) );
			return;
		}

		switch ( $verb ) {
			case 'd':
				Tasks::set_status( $task_id, 'done', self::SRC );
				self::reply( $ctx, __( 'Marked done.', 'masar-client-portal' ) );
				return;
			case 'n':
				Tasks::set_current( $task_id, self::SRC );
				self::reply( $ctx, __( 'This is now the working-on-now task.', 'masar-client-portal' ) );
				return;
			case 'w':
				Tasks::set_status( $task_id, 'waiting_client', self::SRC );
				self::reply( $ctx, __( 'Marked as waiting on the client.', 'masar-client-portal' ) );
				return;
			case 'p':
				$current = ! empty( $task['due_date'] ) ? $task['due_date'] : Helpers::today();
				$new     = gmdate( 'Y-m-d', strtotime( $current . ' +1 day' ) );
				Tasks::save( $task_id, array( 'due_date' => $new ), self::SRC );
				self::reply(
					$ctx,
					sprintf(
						/* translators: %s: date. */
						__( 'Postponed to %s.', 'masar-client-portal' ),
						Helpers::date( $new )
					)
				);
				return;
		}
	}

	/**
	 * Free text buttons.
	 *
	 * @param array  $ctx  Context.
	 * @param string $verb u, n, t, x.
	 * @return void
	 */
	private static function free_text_callback( array $ctx, $verb ) {
		$state = Tg_Users::get_state( $ctx['chat_id'] );
		$text  = isset( $state['data']['text'] ) ? $state['data']['text'] : '';

		if ( 'x' === $verb || '' === $text ) {
			Tg_Users::clear_state( $ctx['chat_id'] );
			self::reply( $ctx, __( 'Cancelled.', 'masar-client-portal' ) );
			return;
		}
		if ( ! self::require_client( $ctx ) ) {
			Tg_Users::clear_state( $ctx['chat_id'] );
			return;
		}

		if ( 'u' === $verb ) {
			Tg_Users::clear_state( $ctx['chat_id'] );
			Updates::create(
				array(
					'client_id'  => (int) $ctx['client_id'],
					'project_id' => (int) $ctx['project_id'],
					'type'       => 'update',
					'visibility' => 'public',
					'body'       => $text,
				),
				self::SRC
			);
			self::reply( $ctx, __( 'Update published to the portal.', 'masar-client-portal' ) );
			return;
		}
		if ( 'n' === $verb ) {
			Tg_Users::clear_state( $ctx['chat_id'] );
			Updates::create(
				array(
					'client_id'  => (int) $ctx['client_id'],
					'project_id' => (int) $ctx['project_id'],
					'type'       => 'internal_note',
					'visibility' => 'internal',
					'body'       => $text,
				),
				self::SRC
			);
			self::reply( $ctx, __( 'Internal note saved.', 'masar-client-portal' ) );
			return;
		}
		if ( 't' === $verb ) {
			Tg_Users::set_state(
				$ctx['chat_id'],
				array(
					'step' => 'add_title',
					'data' => array( 'title' => $text ),
				)
			);
			self::handle_state( $ctx, array( 'step' => 'add_title', 'data' => array() ), $text );
		}
	}

	/**
	 * Add task flow buttons.
	 *
	 * @param array  $ctx   Context.
	 * @param string $verb  ph, ln, vi, sc.
	 * @param string $value Value.
	 * @return void
	 */
	private static function add_callback( array $ctx, $verb, $value ) {
		$state = Tg_Users::get_state( $ctx['chat_id'] );
		if ( ! $state || ! isset( $state['data'] ) ) {
			self::reply( $ctx, __( 'That flow expired. Start again with /add.', 'masar-client-portal' ) );
			return;
		}
		$data = $state['data'];

		if ( 'ph' === $verb ) {
			$data['phase_id'] = (int) $value;
			Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_lane', 'data' => $data ) );
			$keyboard = array();
			foreach ( Helpers::lanes() as $key => $label ) {
				$keyboard[] = array(
					array(
						'text'          => $label,
						'callback_data' => 'a:ln:' . $key,
					),
				);
			}
			self::reply( $ctx, __( 'Which lane?', 'masar-client-portal' ), $keyboard );
			return;
		}

		if ( 'ln' === $verb ) {
			if ( ! array_key_exists( $value, Helpers::lanes() ) ) {
				return;
			}
			$data['lane'] = $value;
			Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_due', 'data' => $data ) );
			self::reply( $ctx, __( 'Due date? YYYY-MM-DD, or - to skip.', 'masar-client-portal' ) );
			return;
		}

		if ( 'vi' === $verb ) {
			$data['visibility'] = 'internal' === $value ? 'internal' : 'public';
			Tg_Users::set_state( $ctx['chat_id'], array( 'step' => 'add_scope', 'data' => $data ) );
			self::reply(
				$ctx,
				__( 'Is it in scope or a change request?', 'masar-client-portal' ),
				array(
					array(
						array( 'text' => __( 'In scope', 'masar-client-portal' ), 'callback_data' => 'a:sc:in_scope' ),
						array( 'text' => __( 'Change request', 'masar-client-portal' ), 'callback_data' => 'a:sc:change_request' ),
					),
				)
			);
			return;
		}

		if ( 'sc' === $verb ) {
			Tg_Users::clear_state( $ctx['chat_id'] );
			$project = self::project( $ctx );
			if ( ! $project ) {
				self::reply( $ctx, __( 'This client has no project yet.', 'masar-client-portal' ) );
				return;
			}
			$data['scope_type'] = 'change_request' === $value ? 'change_request' : 'in_scope';
			Tasks::create(
				array(
					'project_id' => (int) $project['id'],
					'phase_id'   => isset( $data['phase_id'] ) ? (int) $data['phase_id'] : 0,
					'title'      => isset( $data['title'] ) ? $data['title'] : '',
					'lane'       => isset( $data['lane'] ) ? $data['lane'] : 'next',
					'visibility' => isset( $data['visibility'] ) ? $data['visibility'] : 'public',
					'scope_type' => $data['scope_type'],
					'due_date'   => isset( $data['due_date'] ) ? $data['due_date'] : '',
					'status'     => 'planned',
				),
				self::SRC
			);
			self::reply( $ctx, __( 'Task created.', 'masar-client-portal' ) );
		}
	}
}

<?php
/**
 * Today screen and command bar.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\DB;
use Masar\Helpers;
use Masar\Models\Clients;
use Masar\Models\Tasks;

defined( 'ABSPATH' ) || exit;

/**
 * One page with the day's work and a search across clients, tasks and KPIs.
 */
final class Today_Screen {

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( \Masar\Roles::CAP_WORK ) ) {
			wp_die( esc_html__( 'You are not allowed to open this page.', 'masar-client-portal' ) );
		}

		$term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only search.

		echo '<div class="wrap masar-wrap masar-today">';
		echo '<h1>' . esc_html__( 'Today', 'masar-client-portal' ) . '</h1>';

		self::command_bar( $term );

		if ( '' !== $term ) {
			self::results( $term );
			echo '</div>';
			return;
		}

		self::board();
		echo '</div>';
	}

	/**
	 * Search box, focused with / or Ctrl+K.
	 *
	 * @param string $term Current term.
	 * @return void
	 */
	private static function command_bar( $term ) {
		echo '<form class="masar-command" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="masar-today">';
		echo '<label class="screen-reader-text" for="masar-command-input">' . esc_html__( 'Search clients, tasks and KPIs', 'masar-client-portal' ) . '</label>';
		echo '<input id="masar-command-input" class="masar-command-input" type="search" name="q" value="' . esc_attr( $term ) . '" placeholder="' . esc_attr__( 'Search clients, tasks and KPIs', 'masar-client-portal' ) . '" autocomplete="off">';
		echo '<button type="submit" class="button">' . esc_html__( 'Search', 'masar-client-portal' ) . '</button>';
		echo '<span class="description" dir="auto">' . esc_html__( 'Press / or Ctrl+K to jump here.', 'masar-client-portal' ) . '</span>';
		echo '</form>';

		wp_print_inline_script_tag(
			"(function(){var i=document.getElementById('masar-command-input');if(!i){return;}document.addEventListener('keydown',function(e){var t=e.target;var typing=t&&(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.isContentEditable);if(e.key==='/'&&!typing){e.preventDefault();i.focus();}else if(e.key.toLowerCase()==='k'&&(e.ctrlKey||e.metaKey)){e.preventDefault();i.focus();i.select();}});})();"
		);
	}

	/**
	 * Search results grouped by type.
	 *
	 * @param string $term Term.
	 * @return void
	 */
	private static function results( $term ) {
		$like = '%' . $GLOBALS['wpdb']->esc_like( $term ) . '%';

		echo '<h2>' . esc_html__( 'Search results', 'masar-client-portal' ) . '</h2>';

		$clients = array();
		foreach ( Clients::all( array(), 'name ASC', 500 ) as $client ) {
			if ( ! Helpers::can_access_client( (int) $client['id'] ) ) {
				continue;
			}
			if ( false !== mb_stripos( (string) $client['name'], $term ) || false !== mb_stripos( (string) $client['contact_name'], $term ) ) {
				$clients[] = $client;
			}
		}

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Clients', 'masar-client-portal' ) . '</h2>';
		if ( ! $clients ) {
			echo '<p class="description">' . esc_html__( 'No clients match.', 'masar-client-portal' ) . '</p>';
		} else {
			echo '<ul class="masar-list masar-today-list">';
			foreach ( array_slice( $clients, 0, 10 ) as $client ) {
				echo '<li><bdi><a href="' . esc_url( Helpers::client_url( (int) $client['id'] ) ) . '">' . esc_html( $client['name'] ) . '</a></bdi></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		$tasks_table = DB::table( 'tasks' );
		$projects    = DB::table( 'projects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built here, value prepared.
		$task_rows = DB::get_results( "SELECT t.id, t.title, t.status, t.due_date, p.client_id FROM {$tasks_table} t INNER JOIN {$projects} p ON p.id = t.project_id WHERE t.title LIKE %s ORDER BY t.id DESC LIMIT 40", array( $like ) );

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Tasks', 'masar-client-portal' ) . '</h2>';
		$shown = 0;
		echo '<ul class="masar-list masar-today-list">';
		foreach ( $task_rows as $task ) {
			if ( ! Helpers::can_access_client( (int) $task['client_id'] ) ) {
				continue;
			}
			++$shown;
			echo '<li><a href="' . esc_url( Helpers::client_url( (int) $task['client_id'], 'plan' ) ) . '">' . esc_html( $task['title'] ) . '</a>';
			self::meta( array( Clients::name( (int) $task['client_id'] ), Helpers::label( Helpers::task_statuses(), $task['status'] ) ) );
			echo '</li>';
			if ( $shown >= 10 ) {
				break;
			}
		}
		if ( ! $shown ) {
			echo '<li class="description">' . esc_html__( 'No tasks match.', 'masar-client-portal' ) . '</li>';
		}
		echo '</ul></div>';

		$kpis_table = DB::table( 'kpis' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built here, value prepared.
		$kpi_rows = DB::get_results( "SELECT id, name, client_id FROM {$kpis_table} WHERE name LIKE %s ORDER BY name ASC LIMIT 40", array( $like ) );

		echo '<div class="masar-panel"><h2>' . esc_html__( 'KPIs', 'masar-client-portal' ) . '</h2>';
		$shown = 0;
		echo '<ul class="masar-list masar-today-list">';
		foreach ( $kpi_rows as $kpi ) {
			if ( ! Helpers::can_access_client( (int) $kpi['client_id'] ) ) {
				continue;
			}
			++$shown;
			echo '<li><a href="' . esc_url( Helpers::client_url( (int) $kpi['client_id'], 'kpis' ) ) . '">' . esc_html( $kpi['name'] ) . '</a>';
			self::meta( array( Clients::name( (int) $kpi['client_id'] ) ) );
			echo '</li>';
			if ( $shown >= 10 ) {
				break;
			}
		}
		if ( ! $shown ) {
			echo '<li class="description">' . esc_html__( 'No KPIs match.', 'masar-client-portal' ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * The day's work.
	 *
	 * @return void
	 */
	private static function board() {
		$today   = Helpers::today();
		$due     = self::filter( Tasks::due_on( $today ) );
		$overdue = self::filter( Tasks::overdue() );
		$waiting = self::filter( Tasks::waiting() );
		$quiet   = \Masar\Notifications\Notifier::quiet_clients();

		echo '<div class="masar-stats">';
		self::stat( __( 'Due today', 'masar-client-portal' ), count( $due ), '#2271b1' );
		self::stat( __( 'Overdue', 'masar-client-portal' ), count( $overdue ), '#b32d2e' );
		self::stat( __( 'Waiting on clients', 'masar-client-portal' ), count( $waiting ), '#92400e' );
		self::stat( __( 'Quiet clients', 'masar-client-portal' ), count( $quiet ), '#50575e' );
		echo '</div>';

		self::task_panel( __( 'Overdue', 'masar-client-portal' ), $overdue, 'due_date' );
		self::task_panel( __( 'Due today', 'masar-client-portal' ), $due, 'due_date' );
		self::task_panel( __( 'Waiting on clients', 'masar-client-portal' ), $waiting, 'waiting_since' );
		self::activity();

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Quiet clients', 'masar-client-portal' ) . '</h2>';
		if ( ! $quiet ) {
			echo '<p class="description">' . esc_html__( 'Every client opened the portal recently.', 'masar-client-portal' ) . '</p>';
		} else {
			echo '<ul class="masar-list masar-today-list">';
			foreach ( array_slice( $quiet, 0, 8 ) as $row ) {
				echo '<li><a href="' . esc_url( Helpers::client_url( (int) $row['id'] ) ) . '">' . esc_html( $row['name'] ) . '</a>';
				self::meta( array( $row['label'] ) );
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * Keep only tasks of clients the user may see.
	 *
	 * @param array $tasks Task rows.
	 * @return array
	 */
	private static function filter( array $tasks ) {
		$out = array();
		foreach ( $tasks as $task ) {
			$client_id = (int) Tasks::client_id( (int) $task['id'] );
			if ( $client_id && Helpers::can_access_client( $client_id ) ) {
				$task['client_id'] = $client_id;
				$out[]             = $task;
			}
		}

		return $out;
	}

	/**
	 * One counter.
	 *
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param string $color Colour.
	 * @return void
	 */
	private static function stat( $label, $value, $color ) {
		echo '<div class="masar-stat"><span class="masar-stat-value" style="color:' . esc_attr( $color ) . '">' . esc_html( Helpers::number( (int) $value ) ) . '</span>';
		echo '<span class="masar-stat-label">' . esc_html( $label ) . '</span></div>';
	}

	/**
	 * A list of tasks.
	 *
	 * @param string $title  Panel title.
	 * @param array  $tasks  Tasks.
	 * @param string $column Column to show as the date.
	 * @return void
	 */
	private static function task_panel( $title, array $tasks, $column ) {
		echo '<div class="masar-panel"><h2>' . esc_html( $title ) . '</h2>';
		if ( ! $tasks ) {
			echo '<p class="description">' . esc_html__( 'Nothing here.', 'masar-client-portal' ) . '</p>';
		} else {
			echo '<ul class="masar-list masar-today-list">';
			foreach ( array_slice( $tasks, 0, 8 ) as $task ) {
				$when = isset( $task[ $column ] ) && $task[ $column ] ? $task[ $column ] : '';
				echo '<li><a href="' . esc_url( Helpers::client_url( (int) $task['client_id'], 'plan' ) ) . '">' . esc_html( $task['title'] ) . '</a>';
				self::meta( array( Clients::name( (int) $task['client_id'] ), $when ? self::when_label( $when, $column ) : '' ) );
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
	/**
	 * Meta line under a row: each part isolated so Arabic and numbers keep their order.
	 *
	 * @param array $parts Text parts.
	 * @return void
	 */
	private static function meta( array $parts ) {
		$clean = array();
		foreach ( $parts as $part ) {
			$part = (string) $part;
			if ( '' !== $part ) {
				$clean[] = '<bdi>' . esc_html( $part ) . '</bdi>';
			}
		}

		if ( ! $clean ) {
			return;
		}

		\Masar\Portal\Assets::the_markup( '<span class="description" dir="ltr">' . implode( ' · ', $clean ) . '</span>' );
	}

	/**
	 * Date label, with days waiting for waiting tasks.
	 *
	 * @param string $when   Stored date.
	 * @param string $column Column name.
	 * @return string
	 */
	private static function when_label( $when, $column ) {
		$label = Helpers::date( $when );

		if ( 'waiting_since' !== $column ) {
			return $label;
		}

		$days = (int) floor( ( strtotime( Helpers::today() . ' 00:00:00' ) - strtotime( substr( (string) $when, 0, 10 ) . ' 00:00:00' ) ) / DAY_IN_SECONDS );
		if ( $days > 0 ) {
			/* translators: %s: number of days. */
			$label .= ' · ' . sprintf( __( '%s days waiting', 'masar-client-portal' ), Helpers::number( $days ) );
		}

		return $label;
	}

	/**
	 * What clients did today: responses and uploads.
	 *
	 * @return void
	 */
	private static function activity() {
		$since = Helpers::today() . ' 00:00:00';
		$tasks = DB::table( 'tasks' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built here, value prepared.
		$responses = DB::get_results( 'SELECT r.id, r.task_id, r.client_id, r.kind, r.created_at, t.title FROM ' . DB::table( 'task_responses' ) . " r LEFT JOIN {$tasks} t ON t.id = r.task_id WHERE r.created_at >= %s ORDER BY r.id DESC LIMIT 20", array( $since ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built here, value prepared.
		$uploads = DB::get_results( 'SELECT a.id, a.task_id, a.attachment_id, a.original_name, a.created_at FROM ' . DB::table( 'attachments' ) . ' a WHERE a.created_at >= %s AND a.access_link_id > 0 ORDER BY a.id DESC LIMIT 20', array( $since ) );

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Client activity today', 'masar-client-portal' ) . '</h2>';

		$rows = 0;
		echo '<ul class="masar-list masar-today-list">';
		foreach ( $responses as $row ) {
			if ( ! Helpers::can_access_client( (int) $row['client_id'] ) ) {
				continue;
			}
			++$rows;
			echo '<li><a href="' . esc_url( Helpers::client_url( (int) $row['client_id'], 'plan' ) ) . '">' . esc_html( \Masar\Models\Task_Responses::label( $row['kind'] ) ) . '</a>';
			self::meta( array( (string) $row['title'], Clients::name( (int) $row['client_id'] ), Helpers::datetime( $row['created_at'] ) ) );
			echo '</li>';
		}
		foreach ( $uploads as $row ) {
			$client_id = (int) get_post_meta( (int) $row['attachment_id'], \Masar\Uploads::META_CLIENT, true );

			if ( ! $client_id || ! Helpers::can_access_client( $client_id ) ) {
				continue;
			}

			++$rows;
			echo '<li><a href="' . esc_url( Helpers::client_url( $client_id, 'plan' ) ) . '">' . esc_html__( 'File upload', 'masar-client-portal' ) . '</a>';
			self::meta( array( (string) $row['original_name'], Clients::name( $client_id ), Helpers::datetime( $row['created_at'] ) ) );
			echo '</li>';
		}
		if ( ! $rows ) {
			echo '<li class="description">' . esc_html__( 'No client activity yet today.', 'masar-client-portal' ) . '</li>';
		}
		echo '</ul></div>';
	}
}

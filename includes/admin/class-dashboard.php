<?php
/**
 * Dashboard screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Tasks;
use Masar\Models\Views;

defined( 'ABSPATH' ) || exit;

/**
 * Cross client overview.
 */
final class Dashboard {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_work() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$clients = Helpers::visible_clients( array( 'status' => array( 'active', 'paused' ) ) );
		$scope   = Helpers::client_scope_ids();
		$today   = Tasks::due_on( Helpers::today(), $scope );
		$overdue = Tasks::overdue( $scope );
		$waiting = Tasks::waiting( $scope );

		echo '<div class="wrap masar-wrap">';
		?>
		<?php \Masar\Workspace::bar(); ?>
		<div class="masar-hero">
			<div>
				<span class="masar-brand"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span> MASAR</span>
				<h1><?php echo esc_html( __( 'Welcome', 'masar-client-portal' ) . '، ' . wp_get_current_user()->display_name ); ?></h1>
				<p><?php echo esc_html( wp_date( 'd / m / Y' ) ); ?></p>
			</div>
			<div class="masar-actions">
				<a class="button" href="<?php echo esc_url( Helpers::admin_url( 'masar-today' ) ); ?>"><?php esc_html_e( 'Today', 'masar-client-portal' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( Helpers::admin_url( 'masar-clients', array( 'action' => 'new' ) ) ); ?>">＋ <?php esc_html_e( 'Add client', 'masar-client-portal' ); ?></a>
			</div>
		</div>
		<?php
		\Masar\Workspace::insights( $clients, $today, $overdue, $waiting );
		if ( empty( $clients ) ) {
			echo '<div class="masar-panel"><h2>' . esc_html__( 'No clients yet. Add your first client to get started.', 'masar-client-portal' ) . '</h2>';
			echo '<ol class="masar-steps"><li>' . esc_html__( 'Add a client', 'masar-client-portal' ) . '</li><li>' . esc_html__( 'Apply a template', 'masar-client-portal' ) . '</li><li>' . esc_html__( 'Create link', 'masar-client-portal' ) . '</li></ol></div>';
			echo '</div>';
			return;
		}

		$metrics = array(
			array( 'groups', __( 'Clients', 'masar-client-portal' ), count( $clients ), 'clients' ),
			array( 'calendar-alt', __( 'Due today', 'masar-client-portal' ), count( $today ), 'due' ),
			array( 'clock', __( 'Overdue', 'masar-client-portal' ), count( $overdue ), 'late' ),
			array( 'format-chat', __( 'Waiting on the client', 'masar-client-portal' ), count( $waiting ), 'waiting' ),
		);
		?>
		<div class="masar-metrics">
			<?php foreach ( $metrics as $metric ) : ?>
				<a href="#masar-<?php echo esc_attr( $metric[3] ); ?>">
					<span class="dashicons dashicons-<?php echo esc_attr( $metric[0] ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( Helpers::number( $metric[2] ) ); ?></strong>
					<span><?php echo esc_html( $metric[1] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<div class="masar-section-head" id="masar-clients">
			<h2><?php esc_html_e( 'Clients', 'masar-client-portal' ); ?></h2>
			<input hidden type="search" id="masar-find" aria-label="<?php esc_attr_e( 'Search clients', 'masar-client-portal' ); ?>" placeholder="<?php esc_attr_e( 'Search clients', 'masar-client-portal' ); ?>">
			<a href="<?php echo esc_url( Helpers::admin_url( 'masar-clients' ) ); ?>"><?php esc_html_e( 'All clients', 'masar-client-portal' ); ?></a>
		</div>
		<p role="status" hidden id="masar-no-results"><?php esc_html_e( 'No clients match these filters.', 'masar-client-portal' ); ?></p>
		<div class="masar-client-grid">
		<?php
		foreach ( $clients as $client ) {
			$stats = Clients::stats( (int) $client['id'] );
			echo '<div class="masar-client-card masar-health-border-' . esc_attr( $client['health'] ) . '">';
			echo '<h2><a href="' . esc_url( Helpers::client_url( (int) $client['id'] ) ) . '">' . esc_html( $client['name'] ) . '</a></h2>';
			echo '<p class="masar-health-line">' . esc_html( Helpers::health_emoji( $client['health'] ) . ' ' . Helpers::label( Helpers::health_levels(), $client['health'] ) ) . '</p>';
			if ( ! empty( $client['health_reason'] ) ) {
				echo '<p class="description">' . esc_html( $client['health_reason'] ) . '</p>';
			}
			echo '<div class="masar-progress"><span style="width:' . esc_attr( $stats['progress'] ) . '%"></span></div>';
			echo '<p class="masar-stat-line">';
			printf(
				/* translators: 1: percent, 2: phase title. */
				esc_html__( '%1$s%% of %2$s', 'masar-client-portal' ),
				esc_html( Helpers::number( $stats['progress'] ) ),
				esc_html( $stats['phase'] ? $stats['phase']['title'] : __( 'no phase', 'masar-client-portal' ) )
			);
			echo '</p>';
			echo '<ul class="masar-stat-list">';
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %s: count. */
						_n( '%s task overdue', '%s tasks overdue', $stats['overdue'], 'masar-client-portal' ),
						Helpers::number( $stats['overdue'] )
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %s: count. */
						_n( '%s waiting on client', '%s waiting on client', $stats['waiting'], 'masar-client-portal' ),
						Helpers::number( $stats['waiting'] )
					)
				)
			);
			echo '</ul>';
			$links = Access_Links::for_client( (int) $client['id'] );
			$valid = 0;
			foreach ( $links as $link ) {
				if ( 'portal' === ( $link['kind'] ?? 'portal' ) && Access_Links::is_valid( $link ) ) {
					++$valid;
				}
			}
			echo '<p class="description">';
			printf(
				/* translators: %s: number of links. */
				esc_html( _n( '%s portal link', '%s portal links', $valid, 'masar-client-portal' ) ),
				esc_html( Helpers::number( $valid ) )
			);
			echo '</p>';
			echo '<p><a class="button" href="' . esc_url( Helpers::client_url( (int) $client['id'], 'plan' ) ) . '">' . esc_html__( 'Open plan', 'masar-client-portal' ) . '</a> <a class="button" href="' . esc_url( Helpers::client_url( (int) $client['id'], 'updates' ) ) . '">' . esc_html__( 'Updates', 'masar-client-portal' ) . '</a> <a class="button" href="' . esc_url( Helpers::client_url( (int) $client['id'], 'links' ) ) . '">' . esc_html__( 'Access links', 'masar-client-portal' ) . '</a></p>';
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="masar-two-col">';

		echo '<div class="masar-panel" id="masar-due"><h2>' . esc_html__( 'Due today', 'masar-client-portal' ) . '</h2>';
		if ( empty( $today ) ) {
			UI::empty_state( __( 'Nothing due today.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $today as $task ) {
				echo '<li><a href="' . esc_url( Helpers::client_url( Tasks::client_id( (int) $task['id'] ), 'plan' ) . '#masar-task-' . (int) $task['id'] ) . '">' . esc_html( $task['title'] ) . '</a><span class="description">' . esc_html( Clients::name( Tasks::client_id( (int) $task['id'] ) ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<div class="masar-panel" id="masar-late"><h2>' . esc_html__( 'Overdue', 'masar-client-portal' ) . '</h2>';
		if ( empty( $overdue ) ) {
			UI::empty_state( __( 'Nothing overdue. Good.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $overdue as $task ) {
				echo '<li><a href="' . esc_url( Helpers::client_url( Tasks::client_id( (int) $task['id'] ), 'plan' ) . '#masar-task-' . (int) $task['id'] ) . '">' . esc_html( $task['title'] ) . '</a><span class="masar-late">';
				printf(
					/* translators: 1: days, 2: client name. */
					esc_html__( '%1$s days late · %2$s', 'masar-client-portal' ),
					esc_html( Helpers::number( Helpers::days_overdue( $task['due_date'] ) ) ),
					esc_html( Clients::name( Tasks::client_id( (int) $task['id'] ) ) )
				);
				echo '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<div class="masar-panel" id="masar-waiting"><h2>' . esc_html__( 'Waiting on the client', 'masar-client-portal' ) . '</h2>';
		if ( empty( $waiting ) ) {
			UI::empty_state( __( 'Nothing is waiting on a client.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $waiting as $task ) {
				echo '<li><a href="' . esc_url( Helpers::client_url( Tasks::client_id( (int) $task['id'] ), 'plan' ) . '#masar-task-' . (int) $task['id'] ) . '">' . esc_html( $task['title'] ) . '</a><span>';
				printf(
					/* translators: 1: days, 2: client name. */
					esc_html__( '%1$s days · %2$s', 'masar-client-portal' ),
					esc_html( Helpers::number( Helpers::days_since( $task['waiting_since'] ) ) ),
					esc_html( Clients::name( Tasks::client_id( (int) $task['id'] ) ) )
				);
				echo '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Portal engagement', 'masar-client-portal' ) . '</h2>';
		$engagement = array();
		foreach ( Clients::all( array(), 'name ASC', 100 ) as $engagement_client ) {
			if ( ! Helpers::can_access_client( (int) $engagement_client['id'] ) ) {
				continue;
			}
			$engagement[] = array(
				'client' => $engagement_client,
				'state'  => Helpers::engagement( (int) $engagement_client['id'] ),
			);
		}
		if ( empty( $engagement ) ) {
			UI::empty_state( __( 'No clients yet.', 'masar-client-portal' ) );
		} else {
			usort(
				$engagement,
				static function ( $a, $b ) {
					$one = null === $a['state']['days'] ? 9999 : (int) $a['state']['days'];
					$two = null === $b['state']['days'] ? 9999 : (int) $b['state']['days'];
					return $two <=> $one;
				}
			);
			echo '<p class="description">' . esc_html__( 'Longest without opening the portal first.', 'masar-client-portal' ) . '</p>';
			echo '<ul class="masar-engagement-list">';
			foreach ( $engagement as $row ) {
				printf(
					'<li><a href="%1$s">%2$s</a><span class="masar-chip is-%3$s">%4$s</span>%5$s</li>',
					esc_url( Helpers::client_url( (int) $row['client']['id'] ) ),
					esc_html( $row['client']['name'] ),
					esc_attr( $row['state']['level'] ),
					esc_html( $row['state']['label'] ),
					wp_kses( \Masar\Portal\Graphics::sparkline( array_values( $row['state']['views'] ), __( 'Portal views in the last 30 days', 'masar-client-portal' ), 120, 28 ), \Masar\Portal\Assets::allowed_html() )
				);
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Recent portal views', 'masar-client-portal' ) . '</h2>';
		$views = Views::recent( 10 );
		if ( empty( $views ) ) {
			UI::empty_state( __( 'No portal views yet.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $views as $view ) {
				$link_row = Access_Links::get( (int) $view['access_link_id'] );
				if ( ! $link_row || ! Helpers::can_access_client( (int) $link_row['client_id'] ) ) {
					continue;
				}
				echo '<li><span>' . esc_html( Clients::name( (int) $link_row['client_id'] ) ) . '</span><span class="description">' . esc_html( Helpers::datetime( $view['viewed_at'] ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '</div>';
		echo '</div>';
	}
}

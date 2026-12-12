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
		UI::heading( __( 'Masar dashboard', 'masar-client-portal' ), __( 'Every client, what is late, and what is waiting on them.', 'masar-client-portal' ) );
		echo '<p><a class="button button-primary" href="' . esc_url( Helpers::admin_url( 'masar-clients', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add client', 'masar-client-portal' ) . '</a></p>';

		if ( empty( $clients ) ) {
			UI::empty_state( __( 'No clients yet. Add your first client to get started.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		echo '<div class="masar-client-grid">';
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
				if ( Access_Links::is_valid( $link ) ) {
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
			echo '<p><a class="button" href="' . esc_url( Helpers::client_url( (int) $client['id'], 'plan' ) ) . '">' . esc_html__( 'Open plan', 'masar-client-portal' ) . '</a></p>';
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="masar-two-col">';

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Due today', 'masar-client-portal' ) . '</h2>';
		if ( empty( $today ) ) {
			UI::empty_state( __( 'Nothing due today.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $today as $task ) {
				echo '<li><span>' . esc_html( $task['title'] ) . '</span><span class="description">' . esc_html( Clients::name( Tasks::client_id( (int) $task['id'] ) ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Overdue', 'masar-client-portal' ) . '</h2>';
		if ( empty( $overdue ) ) {
			UI::empty_state( __( 'Nothing overdue. Good.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( array_slice( $overdue, 0, 12 ) as $task ) {
				echo '<li><span>' . esc_html( $task['title'] ) . '</span><span class="masar-late">';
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

		echo '<div class="masar-panel"><h2>' . esc_html__( 'Waiting on the client', 'masar-client-portal' ) . '</h2>';
		if ( empty( $waiting ) ) {
			UI::empty_state( __( 'Nothing is waiting on a client.', 'masar-client-portal' ) );
		} else {
			echo '<ul class="masar-list">';
			foreach ( $waiting as $task ) {
				echo '<li><span>' . esc_html( $task['title'] ) . '</span><span>';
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

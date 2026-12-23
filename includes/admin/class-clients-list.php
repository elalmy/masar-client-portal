<?php
/**
 * Clients list screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Lists clients and hosts the add form.
 */
final class Clients_List {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_work() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$health = isset( $_GET['health'] ) ? sanitize_key( wp_unslash( $_GET['health'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_new = isset( $_GET['action'] ) && 'new' === $_GET['action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $is_new ) {
			echo '<div class="wrap masar-wrap masar-onboarding">';
			\Masar\Workspace::bar();
			echo '<a href="' . esc_url( Helpers::admin_url( 'masar-clients' ) ) . '">' . esc_html__( 'All clients', 'masar-client-portal' ) . '</a>';
			self::new_form();
			echo '</div>';
			return;
		}

		$where = array();
		if ( $status && array_key_exists( $status, Helpers::client_statuses() ) ) {
			$where['status'] = $status;
		}
		if ( $health && array_key_exists( $health, Helpers::health_levels() ) ) {
			$where['health'] = $health;
		}

		$clients = Helpers::visible_clients( $where );
		if ( $search ) {
			$clients = array_values(
				array_filter(
					$clients,
					static function ( $client ) use ( $search ) {
						return false !== mb_stripos( $client['name'], $search ) || false !== mb_stripos( $client['contact_name'], $search ) || false !== mb_stripos( $client['contact_email'], $search );
					}
				)
			);
		}

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Clients', 'masar-client-portal' ), __( 'Search, filter and open a client workspace.', 'masar-client-portal' ) );
		echo '<a class="page-title-action" href="' . esc_url( Helpers::admin_url( 'masar-clients', array( 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add client', 'masar-client-portal' ) . '</a>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="masar-filter-form">';
		echo '<input type="hidden" name="page" value="masar-clients">';
		echo '<p class="search-box masar-filters">';
		printf( '<input type="search" name="s" value="%s" placeholder="%s">', esc_attr( $search ), esc_attr__( 'Search clients', 'masar-client-portal' ) );
		UI::select( 'status', array_merge( array( '' => __( 'Any status', 'masar-client-portal' ) ), Helpers::client_statuses() ), $status );
		UI::select( 'health', array_merge( array( '' => __( 'Any health', 'masar-client-portal' ) ), Helpers::health_levels() ), $health );
		UI::submit( __( 'Filter', 'masar-client-portal' ), 'button' );
		echo '</p>';
		echo '</form>';

		echo '<table class="widefat masar-table masar-directory">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Client', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Health', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Progress', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Portal', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'masar-client-portal' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $clients ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No clients match these filters.', 'masar-client-portal' ) . '</td></tr>';
		}

		foreach ( $clients as $client ) {
			$stats = Clients::stats( (int) $client['id'] );
			$links = Access_Links::for_client( (int) $client['id'] );
			$valid = null;
			foreach ( $links as $link ) {
				if ( 'portal' === ( $link['kind'] ?? 'portal' ) && Access_Links::is_valid( $link ) ) {
					$valid = $link;
					break;
				}
			}
			echo '<tr>';
			echo '<td><strong><a href="' . esc_url( Helpers::client_url( (int) $client['id'] ) ) . '">' . esc_html( $client['name'] ) . '</a></strong>';
			if ( ! empty( $client['contact_name'] ) ) {
				echo '<br><span class="description">' . esc_html( $client['contact_name'] ) . '</span>';
			}
			if ( ! empty( $client['is_demo'] ) ) {
				\Masar\Portal\Assets::the_markup( ' ' . UI::badge( __( 'Demo', 'masar-client-portal' ) ) );
			}
			echo '</td>';
			echo '<td data-label="' . esc_attr__( 'Status', 'masar-client-portal' ) . '">' . esc_html( Helpers::label( Helpers::client_statuses(), $client['status'] ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Health', 'masar-client-portal' ) . '">' . esc_html( Helpers::health_emoji( $client['health'] ) . ' ' . Helpers::label( Helpers::health_levels(), $client['health'] ) ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Progress', 'masar-client-portal' ) . '">' . esc_html( Helpers::number( $stats['progress'] ) . '%' ) . '</td>';
			echo '<td>';
			if ( $valid ) {
				echo '<a href="' . esc_url( Helpers::portal_url( $valid['token'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open portal', 'masar-client-portal' ) . '</a>';
			} else {
				echo '<a href="' . esc_url( Helpers::client_url( (int) $client['id'], 'links' ) ) . '">' . esc_html__( 'Create link', 'masar-client-portal' ) . '</a>';
			}
			echo '</td>';
			echo '<td class="masar-actions">';
			printf( '<a href="%s">%s</a>', esc_url( Helpers::client_url( (int) $client['id'], 'details' ) ), esc_html__( 'Edit', 'masar-client-portal' ) );

			UI::form_open( 'client_clone', array( 'client_id' => (int) $client['id'] ), 'masar-inline-form' );
			UI::submit( __( 'Clone', 'masar-client-portal' ), 'button-link' );
			UI::form_close();

			$next_status = 'active' === $client['status'] ? 'archived' : 'active';
			UI::form_open( 'client_status', array( 'client_id' => (int) $client['id'], 'status' => $next_status ), 'masar-inline-form' );
			UI::submit( 'active' === $client['status'] ? __( 'Archive', 'masar-client-portal' ) : __( 'Activate', 'masar-client-portal' ), 'button-link' );
			UI::form_close();

			if ( Helpers::can_manage() ) {
				UI::form_open( 'client_delete', array( 'client_id' => (int) $client['id'] ), 'masar-inline-form masar-danger' );
				UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
				UI::form_close();
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( empty( $clients ) && ! $search && ! $status && ! $health ) {
			self::new_form();
		}

		echo '</div>';
	}

	/**
	 * Add client form.
	 *
	 * @return void
	 */
	private static function new_form() {
		$templates = Templates::all();
		$options   = array( 0 => __( '— No template —', 'masar-client-portal' ) );
		foreach ( $templates as $template ) {
			$options[ (int) $template['id'] ] = $template['name'];
		}

		echo '<div class="masar-panel" id="masar-new-client">';
		echo '<h1>' . esc_html__( 'Add a client', 'masar-client-portal' ) . '</h1>';
		UI::form_open( 'client_save' );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Client name', 'masar-client-portal' ),
			static function () {
				UI::input( 'name', '', 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Contact name', 'masar-client-portal' ),
			static function () {
				UI::input( 'contact_name', '' );
			}
		);
		UI::row(
			__( 'Contact email', 'masar-client-portal' ),
			static function () {
				UI::input( 'contact_email', '', 'email' );
			},
			__( 'Used for portal and report notifications when enabled.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Currency', 'masar-client-portal' ),
			static function () {
				UI::input( 'currency', 'EGP', 'text', array( 'class' => 'small-text' ) );
			},
			__( 'Three letter code such as EGP, SAR, AED or USD.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Portal language', 'masar-client-portal' ),
			static function () {
				UI::select(
					'portal_language',
					array(
						'ar' => __( 'Arabic', 'masar-client-portal' ),
						'en' => __( 'English', 'masar-client-portal' ),
					),
					\Masar\Settings::get( 'default_language', 'ar' )
				);
			}
		);
		UI::row(
			__( 'Start from template', 'masar-client-portal' ),
			static function () use ( $options ) {
				UI::select( 'template_id', $options, 0 );
			},
			__( 'Creates a project with phases, tasks and KPI definitions.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Start date', 'masar-client-portal' ),
			static function () {
				UI::input( 'start_date', Helpers::today(), 'date' );
			}
		);
		UI::row(
			__( 'Scope of the package', 'masar-client-portal' ),
			static function () {
				UI::textarea( 'scope_text', '', 3 );
			}
		);
		echo '</tbody></table>';
		\Masar\Workspace::wizard();
		UI::submit( __( 'Create client', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';
	}
}

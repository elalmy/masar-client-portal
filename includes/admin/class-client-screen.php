<?php
/**
 * Client workspace screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Logger;
use Masar\Models\Clients;
use Masar\Models\Views;

defined( 'ABSPATH' ) || exit;

/**
 * Client screen with tabs.
 */
final class Client_Screen {

	/**
	 * Tabs and their render callbacks.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'overview' => array( __( 'Overview', 'masar-client-portal' ), array( __CLASS__, 'tab_overview' ) ),
			'details'  => array( __( 'Client details', 'masar-client-portal' ), array( __CLASS__, 'tab_details' ) ),
			'design'   => array( __( 'Portal appearance', 'masar-client-portal' ), array( __CLASS__, 'render_appearance' ) ),
			'plan'     => array( __( 'Plan', 'masar-client-portal' ), array( 'Masar\Admin\Client_Plan', 'render' ) ),
			'kpis'     => array( __( 'KPIs', 'masar-client-portal' ), array( 'Masar\Admin\Client_Kpis', 'render' ) ),
			'events'   => array( __( 'Events', 'masar-client-portal' ), array( 'Masar\Admin\Client_Events', 'render' ) ),
			'budget'   => array( __( 'Budget', 'masar-client-portal' ), array( 'Masar\Admin\Client_Budget', 'render' ) ),
			'updates'  => array( __( 'Updates', 'masar-client-portal' ), array( 'Masar\Admin\Client_Updates', 'render' ) ),
			'links'    => array( __( 'Access links', 'masar-client-portal' ), array( 'Masar\Admin\Client_Links', 'render' ) ),
			'reports'  => array( __( 'Reports', 'masar-client-portal' ), array( 'Masar\Admin\Client_Reports', 'render' ) ),
			'feedback' => array( __( 'Feedback', 'masar-client-portal' ), array( 'Masar\Admin\Client_Feedback', 'render_feedback' ) ),
			'case'     => array( __( 'Case study', 'masar-client-portal' ), array( 'Masar\Admin\Client_Feedback', 'render_case' ) ),
			'activity' => array( __( 'Activity', 'masar-client-portal' ), array( __CLASS__, 'tab_activity' ) ),
		);
		if ( Helpers::can_manage() ) {
			$tabs['finance'] = array( __( 'Finances', 'masar-client-portal' ), array( 'Masar\Workspace', 'finance' ) );
		}
		return $tabs;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render() {
		$client_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$client    = Clients::get( $client_id );

		if ( ! $client ) {
			echo '<div class="wrap masar-wrap"><p>' . esc_html__( 'That client does not exist.', 'masar-client-portal' ) . '</p></div>';
			return;
		}
		if ( ! Helpers::can_access_client( $client_id ) ) {
			wp_die( esc_html__( 'You do not have permission to view this client.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}

		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}

		echo '<div class="wrap masar-wrap">';
		\Masar\Workspace::bar();
		echo '<p class="masar-breadcrumb"><a href="' . esc_url( Helpers::admin_url( 'masar-clients' ) ) . '">&larr; ' . esc_html__( 'All clients', 'masar-client-portal' ) . '</a></p>';
		echo '<h1 class="wp-heading-inline">' . esc_html( $client['name'] ) . '</h1>';
		echo ' <span class="masar-health masar-health-' . esc_attr( $client['health'] ) . '">' . esc_html( Helpers::label( Helpers::health_levels(), $client['health'] ) ) . '</span>';
		if ( 'archived' === $client['status'] ) {
			\Masar\Portal\Assets::the_markup( ' ' . UI::badge( __( 'Archived', 'masar-client-portal' ) ) );
		}

		$groups = array(
			array( 'overview', 'plan', 'updates', 'feedback' ),
			array( 'kpis', 'events', 'budget', 'reports', 'case', 'finance' ),
			array( 'links', 'design', 'details', 'activity' ),
		);
		$icons = array( 'dashboard', 'screenoptions', 'edit', 'format-chat', 'chart-line', 'calendar-alt', 'money-alt', 'media-document', 'portfolio', 'money-alt', 'admin-links', 'art', 'admin-users', 'backup' );
		echo '<div class="masar-workspace"><nav class="masar-side">';
		foreach ( $groups as $group ) {
			echo '<div>';
			foreach ( $group as $slug ) {
				$icon = array_shift( $icons );
				if ( ! isset( $tabs[ $slug ] ) ) {
					continue;
				}
				printf(
					'<a href="%1$s" aria-current="%2$s"><span class="dashicons dashicons-%3$s" aria-hidden="true"></span>%4$s</a>',
					esc_url( Helpers::client_url( $client_id, $slug ) ),
					$tab === $slug ? 'page' : 'false',
					esc_attr( $icon ),
					esc_html( $tabs[ $slug ][0] )
				);
			}
			echo '</div>';
		}
		echo '</nav>';

		echo '<div class="masar-tab-panel">';
		call_user_func( $tabs[ $tab ][1], $client );
		echo '</div>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Overview tab.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function tab_overview( array $client ) {
		$id = (int) $client['id'];
		$plan = Clients::primary_project( $id );
		$live = false;
		foreach ( \Masar\Models\Access_Links::for_client( $id ) as $link ) {
			if ( 'portal' === ( $link['kind'] ?? 'portal' ) && \Masar\Models\Access_Links::is_valid( $link ) ) {
				$live = true;
				break;
			}
		}
		$steps = array(
			'plan' => $plan ? __( 'Open plan', 'masar-client-portal' ) : __( 'Apply a template', 'masar-client-portal' ),
			'design' => __( 'Portal appearance', 'masar-client-portal' ),
			'links' => $live ? __( 'Access links', 'masar-client-portal' ) : __( 'Create link', 'masar-client-portal' ),
		);
		echo '<ol class="masar-steps">';
		foreach ( $steps as $slug => $label ) {
			echo '<li><a href="' . esc_url( Helpers::client_url( $id, $slug ) ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ol>';
		$state = Helpers::engagement( (int) $client['id'] );

		echo '<div class="masar-panel masar-engagement">';
		echo '<h2>' . esc_html__( 'Portal engagement', 'masar-client-portal' ) . '</h2>';
		echo '<p class="masar-engagement-line">';
		echo '<span>' . esc_html__( 'Last portal open', 'masar-client-portal' ) . '</span>';
		echo '<span class="masar-chip is-' . esc_attr( $state['level'] ) . '">' . esc_html( $state['label'] ) . '</span>';
		if ( '' !== $state['last'] ) {
			echo '<span class="description">' . esc_html( Helpers::datetime( $state['last'] ) ) . '</span>';
		}
		echo '</p>';
		echo '<p class="masar-engagement-chart">';
		\Masar\Portal\Assets::the_markup( \Masar\Portal\Graphics::sparkline( array_values( $state['views'] ), __( 'Portal views in the last 30 days', 'masar-client-portal' ), 220, 36 ) );
		echo '<span class="description">' . esc_html__( 'Views in the last 30 days', 'masar-client-portal' ) . '</span>';
		echo '</p>';
		echo '</div>';

		echo '<div class="masar-panel masar-wins-panel">';
		echo '<h2>' . esc_html__( 'Monthly wins', 'masar-client-portal' ) . '</h2>';
		\Masar\Portal\Assets::the_markup( \Masar\Monthly_Wins::card( \Masar\Monthly_Wins::for_client( (int) $client['id'] ), true ) );
		echo '</div>';

		$share = \Masar\Models\Access_Links::share_link( (int) $client['id'] );
		echo '<div class="masar-panel masar-share-panel">';
		echo '<h2>' . esc_html__( 'Before / after page', 'masar-client-portal' ) . '</h2>';
		if ( $share && empty( $share['revoked_at'] ) ) {
			echo '<p class="description">' . esc_html__( 'A read-only page with the monthly wins. Anyone with the link can open it, search engines are told to ignore it, and you can revoke it at any time.', 'masar-client-portal' ) . '</p>';
			echo '<p><input type="text" readonly class="large-text code" value="' . esc_attr( Helpers::portal_url( $share['token'] ) ) . '" onclick="this.select();" aria-label="' . esc_attr__( 'Before and after link', 'masar-client-portal' ) . '"></p>';
			echo '<p class="masar-share-mode">' . esc_html__( 'Absolute values', 'masar-client-portal' ) . ': <strong>' . ( ! empty( $share['show_absolute'] ) ? esc_html__( 'shown', 'masar-client-portal' ) : esc_html__( 'hidden, percentages only', 'masar-client-portal' ) ) . '</strong></p>';
			UI::form_open( 'share_mode', array( 'client_id' => (int) $client['id'] ) );
			UI::checkbox( 'show_absolute', ! empty( $share['show_absolute'] ), __( 'Show absolute values next to the percentages', 'masar-client-portal' ) );
			submit_button( __( 'Save', 'masar-client-portal' ), 'secondary', 'submit', false );
			UI::form_close();
			echo '<p>';
			UI::form_open( 'share_revoke', array( 'client_id' => (int) $client['id'] ) );
			submit_button( __( 'Revoke the link', 'masar-client-portal' ), 'delete', 'submit', false );
			UI::form_close();
			echo '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Create a read-only page that shows the client what changed, without opening the portal.', 'masar-client-portal' ) . '</p>';
			UI::form_open( 'share_create', array( 'client_id' => (int) $client['id'] ) );
			submit_button( $share ? __( 'Re-enable the link', 'masar-client-portal' ) : __( 'Create the page', 'masar-client-portal' ), 'secondary', 'submit', false );
			UI::form_close();
		}
		echo '</div>';

	}

	/** Client profile and team assignments. */
	public static function tab_details( array $client ) {
		$stats = Clients::stats( (int) $client['id'] );
		$links = array_filter( \Masar\Models\Access_Links::for_client( (int) $client['id'] ), array( 'Masar\Models\Access_Links', 'is_valid' ) );
		echo '<div class="masar-two-col">';
		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Client details', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'client_save', array( 'client_id' => (int) $client['id'] ) );
		echo '<table class="form-table" role="presentation"><tbody>';

		UI::row(
			__( 'Name', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::input( 'name', $client['name'], 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Contact name', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::input( 'contact_name', $client['contact_name'] );
			}
		);
		UI::row(
			__( 'Contact email', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::input( 'contact_email', $client['contact_email'], 'email' );
			}
		);
		UI::row(
			__( 'Currency', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::input( 'currency', $client['currency'], 'text', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Portal language', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::select(
					'portal_language',
					array(
						'ar' => __( 'Arabic', 'masar-client-portal' ),
						'en' => __( 'English', 'masar-client-portal' ),
					),
					$client['portal_language']
				);
			}
		);
		UI::row(
			__( 'Status', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::select( 'status', Helpers::client_statuses(), $client['status'] );
			}
		);
		UI::row(
			__( 'Health', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::select( 'health', Helpers::health_levels(), $client['health'] );
			}
		);
		UI::row(
			__( 'Health reason', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::textarea( 'health_reason', $client['health_reason'], 2 );
			},
			__( 'Shown to the client next to the health badge.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Scope of the package', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::textarea( 'scope_text', $client['scope_text'], 4 );
			}
		);
		UI::row(
			__( 'Logo', 'masar-client-portal' ),
			static function () use ( $client ) {
				printf(
					'<input type="hidden" name="logo_attachment_id" id="masar-logo-id" value="%d">',
					(int) $client['logo_attachment_id']
				);
				echo '<button type="button" class="button" data-masar-media="masar-logo-id">' . esc_html__( 'Choose logo', 'masar-client-portal' ) . '</button> ';
				echo '<button type="button" class="button" data-masar-media-clear="masar-logo-id">' . esc_html__( 'Remove', 'masar-client-portal' ) . '</button>';
				if ( ! empty( $client['logo_attachment_id'] ) ) {
					$url = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'thumbnail' );
					if ( $url ) {
						echo '<div><img class="masar-logo-preview" src="' . esc_url( $url ) . '" alt=""></div>';
					}
				}
			}
		);
		UI::row(
			__( 'Email the client', 'masar-client-portal' ),
			static function () use ( $client ) {
				UI::checkbox( 'notify_client_email', ! empty( $client['notify_client_email'] ), __( 'Send phase and report emails to the contact email', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'weekly_report', ! empty( $client['weekly_report'] ), __( 'Send this client a weekly report email', 'masar-client-portal' ) );
			}
		);
		echo '</tbody></table>';
		UI::submit( __( 'Save client', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Snapshot', 'masar-client-portal' ) . '</h2>';
		echo '<ul class="masar-stat-list">';
		echo '<li>' . esc_html(
			sprintf(
				/* translators: %s: percent. */
				__( 'Phase progress: %s%%', 'masar-client-portal' ),
				Helpers::number( $stats['progress'] )
			)
		) . '</li>';
		echo '<li>' . esc_html(
			sprintf(
				/* translators: %s: count. */
				__( 'Overdue tasks: %s', 'masar-client-portal' ),
				Helpers::number( $stats['overdue'] )
			)
		) . '</li>';
		echo '<li>' . esc_html(
			sprintf(
				/* translators: %s: count. */
				__( 'Waiting on client: %s', 'masar-client-portal' ),
				Helpers::number( $stats['waiting'] )
			)
		) . '</li>';
		echo '<li>' . esc_html(
			sprintf(
				/* translators: %s: count. */
				__( 'Active links: %s', 'masar-client-portal' ),
				Helpers::number( count( $links ) )
			)
		) . '</li>';
		echo '</ul>';

		echo '<h2>' . esc_html__( 'Team members', 'masar-client-portal' ) . '</h2>';
		if ( Helpers::can_manage() ) {
			$assigned = array();
			$users    = get_users(
				array(
					'capability__in' => array( \Masar\Roles::CAP_WORK ),
					'number'         => 200,
				)
			);
			foreach ( $users as $user ) {
				if ( in_array( (int) $client['id'], Helpers::assigned_client_ids( (int) $user->ID ), true ) ) {
					$assigned[] = $user;
				}
			}
			if ( $assigned ) {
				echo '<ul class="masar-list">';
				foreach ( $assigned as $user ) {
					echo '<li><span>' . esc_html( $user->display_name ) . '</span></li>';
				}
				echo '</ul>';
			} else {
				UI::empty_state( __( 'No team members assigned yet.', 'masar-client-portal' ) );
			}
			echo '<p class="description">' . esc_html__( 'Assign clients to a team member from Users → Profile.', 'masar-client-portal' ) . '</p>';
		} else {
			UI::empty_state( __( 'Only managers can change team assignments.', 'masar-client-portal' ) );
		}
		echo '</div>';
		echo '</div>';

	}

	/**
	 * Theme picker, brand colours and live preview.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render_appearance( array $client ) {
		\Masar\Workspace::designer( $client );
		$current = \Masar\Portal_Themes::for_client( $client );
		$brand   = \Masar\Portal_Themes::brand( $client );
		$checks  = \Masar\Portal_Themes::contrast_checks( $client );
		$components = \Masar\Portal_Themes::component_checks( $client );
		$links   = \Masar\Models\Access_Links::for_client( (int) $client['id'] );
		$preview = '';
		foreach ( (array) $links as $link ) {
			if ( 'portal' === ( $link['kind'] ?? 'portal' ) && \Masar\Models\Access_Links::is_valid( $link ) ) {
				$preview = Helpers::portal_url( $link['token'] );
				break;
			}
		}

		$defaults = array();
		foreach ( \Masar\Portal_Themes::all() as $slug => $theme ) {
			$defaults[ $slug ] = array(
				'primary' => $theme['brand'],
				'accent'  => $theme['accent'],
			);
		}

		printf(
			'<div class="masar-panel masar-appearance" data-masar-appearance data-theme-defaults="%s">',
			esc_attr( (string) wp_json_encode( $defaults ) )
		);
		echo '<h2>' . esc_html__( 'Portal appearance', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Pick a layout for this client, then set the logo and brand colours. Every theme uses the same colours.', 'masar-client-portal' ) . '</p>';

		UI::form_open( 'client_appearance', array( 'client_id' => (int) $client['id'] ) );

		echo '<fieldset class="masar-theme-picker"><legend class="screen-reader-text">' . esc_html__( 'Portal theme', 'masar-client-portal' ) . '</legend>';
		foreach ( \Masar\Portal_Themes::all() as $slug => $theme ) {
			$thumb_style = sprintf(
				'--t-bg:%1$s;--t-surface:%2$s;--t-text:%3$s;--t-accent:%4$s;--t-brand:%5$s;--t-radius:%6$s',
				$theme['bg'],
				$theme['surface'],
				$theme['text'],
				$theme['accent'],
				$theme['brand'],
				$theme['radius']
			);
			printf(
				'<label class="masar-theme-option"><input type="radio" name="portal_theme" value="%1$s"%2$s data-masar-theme-option><span class="masar-thumb masar-thumb-%1$s" style="%3$s" aria-hidden="true"><span class="masar-thumb-head"></span><span class="masar-thumb-cards"><i></i><i></i></span><span class="masar-thumb-lines"><i></i><i></i><i></i></span></span><span class="masar-theme-name">%4$s</span><span class="masar-theme-desc">%5$s</span></label>',
				esc_attr( $slug ),
				checked( $current, $slug, false ),
				esc_attr( $thumb_style ),
				esc_html( $theme['label'] ),
				esc_html( $theme['description'] )
			);
		}
		echo '</fieldset>';

		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Primary colour', 'masar-client-portal' ),
			static function () use ( $brand, $client ) {
				printf(
					'<input type="color" class="masar-color" name="brand_primary" value="%1$s" data-masar-color="primary"> ',
					esc_attr( $brand['primary'] )
				);
				printf(
					'<label class="masar-inline"><input type="checkbox" name="brand_primary_reset" value="1" data-masar-reset="primary"> %s</label>',
					esc_html__( 'Use the theme default', 'masar-client-portal' )
				);
				echo '<p class="description">' . esc_html__( 'Header bands, buttons and accents on the Bold and Midnight themes.', 'masar-client-portal' ) . '</p>';
			}
		);
		UI::row(
			__( 'Accent colour', 'masar-client-portal' ),
			static function () use ( $brand ) {
				printf(
					'<input type="color" class="masar-color" name="brand_accent" value="%1$s" data-masar-color="accent"> ',
					esc_attr( $brand['accent'] )
				);
				printf(
					'<label class="masar-inline"><input type="checkbox" name="brand_accent_reset" value="1" data-masar-reset="accent"> %s</label>',
					esc_html__( 'Use the theme default', 'masar-client-portal' )
				);
				echo '<p class="description">' . esc_html__( 'Links, percentages and highlighted numbers.', 'masar-client-portal' ) . '</p>';
			}
		);
		UI::row(
			__( 'Logo', 'masar-client-portal' ),
			static function () use ( $client ) {
				echo '<p class="description">' . esc_html__( 'The logo comes from the Logo field above. Without one, the client name shows as initials.', 'masar-client-portal' ) . '</p>';
				if ( ! empty( $client['logo_attachment_id'] ) ) {
					$url = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'thumbnail' );
					if ( $url ) {
						echo '<img class="masar-logo-preview" src="' . esc_url( $url ) . '" alt="">';
					}
					echo '<p class="description">' . esc_html(
						\Masar\Helpers::logo_is_square( (int) $client['logo_attachment_id'] )
							? __( 'Square, so it is also used as the phone app icon.', 'masar-client-portal' )
							: __( 'Not square, so it is left out of the phone app icon.', 'masar-client-portal' )
					) . '</p>';
				}
			}
		);
		echo '</tbody></table>';

		echo '<div class="masar-contrast" data-masar-contrast>';
		echo '<h3>' . esc_html__( 'Contrast check', 'masar-client-portal' ) . '</h3>';
		echo '<ul class="masar-contrast-list">';
		foreach ( $checks as $check ) {
			self::render_contrast_row( $check );
		}
		echo '</ul>';

		echo '<h4>' . esc_html__( 'Component states by theme', 'masar-client-portal' ) . '</h4>';
		$group = '';
		foreach ( $components as $row ) {
			if ( $row['group'] !== $group ) {
				if ( '' !== $group ) {
					echo '</ul>';
				}
				$group = $row['group'];
				echo '<h5 class="masar-contrast-group">' . esc_html( $group ) . '</h5><ul class="masar-contrast-list">';
			}
			self::render_contrast_row( $row );
		}
		echo '</ul>';

		printf(
			'<p class="masar-warning"%1$s>%2$s</p>',
			\Masar\Portal_Themes::has_contrast_warning( $client ) ? '' : ' hidden',
			esc_html__( 'One of these pairs is too low to read comfortably. Pick a stronger colour or a different theme.', 'masar-client-portal' )
		);
		echo '</div>';

		UI::submit( __( 'Save appearance', 'masar-client-portal' ) );
		UI::form_close();

		if ( $preview ) {
			$src = add_query_arg(
				array(
					'masar_preview' => 1,
					'masar_theme'   => $current,
					'masar_primary' => ltrim( $brand['primary'], '#' ),
					'masar_accent'  => ltrim( $brand['accent'], '#' ),
				),
				$preview
			);
			echo '<div class="masar-preview">';
			echo '<div class="masar-preview-bar">';
			echo '<strong>' . esc_html__( 'Live preview', 'masar-client-portal' ) . '</strong>';
			echo '<button type="button" class="button" data-masar-preview-size="desktop">' . esc_html__( 'Desktop', 'masar-client-portal' ) . '</button>';
			echo '<button type="button" class="button" data-masar-preview-size="mobile">' . esc_html__( 'Mobile', 'masar-client-portal' ) . '</button>';
			echo '<a class="button" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the portal', 'masar-client-portal' ) . '</a>';
			echo '</div>';
			printf(
				'<iframe class="masar-preview-frame" data-masar-preview data-preview-base="%1$s" data-preview-theme="%2$s" data-preview-primary="%3$s" data-preview-accent="%4$s" src="%5$s" title="%6$s"></iframe>',
				esc_url( $preview ),
				esc_attr( $current ),
				esc_attr( $brand['primary'] ),
				esc_attr( $brand['accent'] ),
				esc_url( $src ),
				esc_attr__( 'Portal preview', 'masar-client-portal' )
			);
			echo '<p class="description">' . esc_html__( 'The preview shows this client’s real data and is never counted as a visit.', 'masar-client-portal' ) . '</p>';
			echo '</div>';
		} else {
			UI::empty_state( __( 'Create an access link to see the live preview.', 'masar-client-portal' ) );
		}

		echo '</div>';
	}

	/**
	 * Activity tab.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function tab_activity( array $client ) {
		$entries = Logger::recent( 300, (int) $client['id'] );
		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Activity', 'masar-client-portal' ) . '</h2>';
		if ( empty( $entries ) ) {
			UI::empty_state( __( 'No activity recorded for this client yet.', 'masar-client-portal' ) );
		} else {
			echo '<table class="wp-list-table widefat striped masar-table"><thead><tr>';
			echo '<th>' . esc_html__( 'When', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Who', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Action', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Source', 'masar-client-portal' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $entries as $entry ) {
				$user = $entry['user_id'] ? get_userdata( (int) $entry['user_id'] ) : null;
				echo '<tr>';
				echo '<td>' . esc_html( Helpers::datetime( $entry['created_at'] ) ) . '</td>';
				echo '<td>' . esc_html( $user ? $user->display_name : __( 'System', 'masar-client-portal' ) ) . '</td>';
				echo '<td>' . esc_html( $entry['action'] ) . ( (int) $entry['undone'] ? ' (' . esc_html__( 'undone', 'masar-client-portal' ) . ')' : '' ) . '</td>';
				echo '<td>' . esc_html( Helpers::label( Helpers::sources(), $entry['source'] ) ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
	/**
	 * One contrast row in the appearance panel.
	 *
	 * @param array $row Check row from Portal_Themes.
	 */
	private static function render_contrast_row( array $row ) {
		printf(
			'<li class="%1$s" data-contrast-row="%2$s" data-contrast-first="%3$s" data-contrast-use="%4$s" data-contrast-soft="%5$s" data-contrast-surface="%6$s" data-contrast-second="%7$s"><span class="masar-contrast-swatch" style="background:%7$s;color:%3$s">Aa</span> %2$s <strong>%8$s:1</strong> <em class="masar-contrast-verdict">%9$s</em></li>',
			$row['pass'] ? 'is-pass' : 'is-fail',
			esc_attr( $row['label'] ),
			esc_attr( $row['first'] ),
			esc_attr( isset( $row['use'] ) ? $row['use'] : '' ),
			esc_attr( isset( $row['soft'] ) ? $row['soft'] : '' ),
			esc_attr( isset( $row['surface'] ) ? $row['surface'] : '' ),
			esc_attr( $row['second'] ),
			esc_html( number_format_i18n( $row['ratio'], 2 ) ),
			$row['pass'] ? esc_html__( 'passes AA', 'masar-client-portal' ) : esc_html__( 'fails AA (needs 4.5:1)', 'masar-client-portal' )
		);
	}

}

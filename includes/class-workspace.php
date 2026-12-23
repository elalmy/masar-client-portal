<?php
/** Masar workspace. */
namespace Masar;

use Masar\Admin\UI;
use Masar\Models\{Clients,Projects,Tasks,Templates,Access_Links,Kpis,Budgets,Snapshots,Phases};

defined( 'ABSPATH' ) || exit;

final class Workspace {
	public static function init() {
		add_action( 'wp_ajax_masar_edit_task', array( __CLASS__, 'edit_task' ) );
		add_action( 'admin_post_masar_workspace', array( __CLASS__, 'save' ) );
		add_action( 'masar_daily_digest', array( __CLASS__, 'daily' ) );
	}

	public static function bar() {
		$nav = array(
			'masar' => array( 'dashboard', __( 'Dashboard', 'masar-client-portal' ) ),
			'masar-today' => array( 'calendar-alt', __( 'Today', 'masar-client-portal' ) ),
			'masar-clients' => array( 'groups', __( 'Clients', 'masar-client-portal' ) ),
		);
		if ( Helpers::can_manage() ) {
			$nav += array(
				'masar-templates' => array( 'layout', __( 'Templates', 'masar-client-portal' ) ),
				'masar-settings' => array( 'admin-settings', __( 'Settings', 'masar-client-portal' ) ),
			);
		}
		echo '<div class="mr-bar"><button type="button" class="mr-icon" data-mr-toggle="nav" aria-expanded="false" aria-label="' . esc_attr( __( 'Navigation', 'masar-client-portal' ) ) . '"><span class="dashicons dashicons-menu"></span></button><b>MASAR</b>';
		echo '<button type="button" class="mr-icon" data-mr-toggle="dark" aria-pressed="false" aria-label="' . esc_attr( __( 'Night mode', 'masar-client-portal' ) ) . '"><span aria-hidden="true">◐</span> ' . esc_html( __( 'Night mode', 'masar-client-portal' ) ) . '</button>';
		echo '<details><summary>＋ ' . esc_html( __( 'Quick add', 'masar-client-portal' ) ) . '</summary><div class="mr-menu">';
		echo '<a href="' . esc_url( Helpers::admin_url( 'masar-clients', array( 'action' => 'new' ) ) ) . '">' . esc_html( __( 'Add client', 'masar-client-portal' ) ) . '</a>';
		$clients = Helpers::visible_clients( array( 'status' => 'active' ) );
		if ( $clients ) {
			echo '<select aria-label="' . esc_attr( __( 'Client', 'masar-client-portal' ) ) . '">';
			foreach ( $clients as $c ) {
				echo '<option value="' . absint( $c['id'] ) . '">' . esc_html( $c['name'] ) . '</option>';
			}
			echo '</select>';
			foreach ( array( 'plan' => __( 'Add a task', 'masar-client-portal' ), 'updates' => __( 'Add update', 'masar-client-portal' ) ) as $tab => $label ) {
				echo '<a data-mr-quick href="' . esc_url( Helpers::client_url( $clients[0]['id'], $tab ) . '#mr-new' ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		echo '</div></details></div><nav class="mr-nav" hidden>';
		foreach ( $nav as $page => $item ) {
			echo '<a href="' . esc_url( Helpers::admin_url( $page ) ) . '"><span class="dashicons dashicons-' . esc_attr( $item[0] ) . '"></span>' . esc_html( $item[1] ) . '</a>';
		}
		echo '</nav>';
	}

	public static function insights( $clients, $today, $overdue, $waiting ) {
		$alerts = array();
		foreach ( array( array( $overdue, __( 'Overdue', 'masar-client-portal' ) ), array( $today, __( 'Due today', 'masar-client-portal' ) ), array( $waiting, __( 'Waiting on client', 'masar-client-portal' ) ) ) as $group ) {
			foreach ( $group[0] as $task ) {
				$alerts[] = array( Helpers::client_url( Tasks::client_id( $task['id'] ), 'plan' ) . '#masar-task-' . $task['id'], $group[1] . ' · ' . $task['title'] );
			}
		}
		if ( Helpers::can_manage() ) {
			foreach ( $clients as $c ) {
				$renew = get_option( 'masar_renew_' . $c['id'], '' );
				if ( $renew && $renew <= current_datetime()->modify( '+7 days' )->format( 'Y-m-d' ) ) {
					$alerts[] = array( Helpers::client_url( $c['id'], 'finance' ), __( 'Renewal', 'masar-client-portal' ) . ' · ' . $c['name'] . ' · ' . $renew );
				}
			}
		}
		echo '<details class="mr-alerts"><summary><span class="dashicons dashicons-bell"></span> ' . esc_html( __( 'Notifications', 'masar-client-portal' ) ) . ' (' . count( $alerts ) . ')</summary>';
		foreach ( $alerts as $alert ) {
			echo '<a href="' . esc_url( $alert[0] ) . '">' . esc_html( $alert[1] ) . '</a>';
		}
		echo '</details>';
		if ( ! $clients ) {
			return;
		}
		$days = array();
		for ( $i = 6; $i >= 0; --$i ) {
			$days[ current_datetime()->modify( "-$i days" )->format( 'Y-m-d' ) ] = 0;
		}
		$projects = array_column( Projects::all(), 'client_id', 'id' );
		$scope = array_flip( array_column( $clients, 'id' ) );
		$counts = array();
		foreach ( Tasks::all() as $task ) {
			$id = $projects[ $task['project_id'] ] ?? 0;
			if ( ! isset( $scope[ $id ] ) ) {
				continue;
			}
			$counts[ $id ] = $counts[ $id ] ?? array( 0, 0 );
			++$counts[ $id ][1];
			if ( 'done' === $task['status'] ) {
				++$counts[ $id ][0];
				$day = substr( (string) $task['completed_at'], 0, 10 );
				if ( isset( $days[ $day ] ) ) {
					++$days[ $day ];
				}
			}
		}
		echo '<div class="masar-two-col"><section class="masar-panel"><h2>' . esc_html( __( 'Tasks completed in seven days', 'masar-client-portal' ) ) . '</h2><div class="mr-bars">';
		foreach ( $days as $date => $total ) {
			echo '<div><b>' . absint( $total ) . '</b><i style="height:' . absint( 72 * $total / max( 1, max( $days ) ) ) . 'px"></i><small dir="ltr">' . esc_html( substr( $date, 5 ) ) . '</small></div>';
		}
		echo '</div></section><section class="masar-panel mr-rank"><h2>' . esc_html( __( 'Task completion by client', 'masar-client-portal' ) ) . '</h2>';
		foreach ( $clients as $client ) {
			list( $done, $total ) = $counts[ $client['id'] ] ?? array( 0, 0 );
			echo '<a href="' . esc_url( Helpers::client_url( $client['id'], 'plan' ) ) . '">' . esc_html( $client['name'] ) . '<progress value="' . absint( $done ) . '" max="' . absint( max( 1, $total ) ) . '"></progress><b dir="ltr">' . absint( $done ) . '/' . absint( $total ) . '</b></a>';
		}
		echo '</section></div>';
	}

	public static function wizard() {
		echo '<div class="mr-setup">';
		UI::input( 'logo_attachment_id', 0, 'hidden', array( 'id' => 'masar-logo-id' ) );
		echo '<button type="button" class="button" data-masar-media="masar-logo-id">' . esc_html( __( 'Choose logo', 'masar-client-portal' ) ) . '</button>';
		echo '<label>' . esc_html( __( 'Service', 'masar-client-portal' ) );
		UI::select( 'service', Helpers::project_types(), 'other' );
		echo '</label><label>' . esc_html( __( 'Ad budget', 'masar-client-portal' ) );
		UI::input( 'planned', '', 'number', array( 'min' => 0, 'step' => '0.01' ) );
		echo '</label><label>' . esc_html( __( 'Goal name', 'masar-client-portal' ) );
		UI::input( 'goal', '' );
		echo '</label><label>' . esc_html( __( 'Target value', 'masar-client-portal' ) );
		UI::input( 'target', '', 'number', array( 'step' => 'any' ) );
		echo '</label><label>' . esc_html( __( 'Portal appearance', 'masar-client-portal' ) );
		UI::select( 'portal_theme', array_combine( Portal_Themes::slugs(), array_map( 'ucfirst', Portal_Themes::slugs() ) ), Portal_Themes::default_slug() );
		echo '</label><label>' . esc_html( __( 'Brand color', 'masar-client-portal' ) );
		UI::input( 'brand_primary', '#076c62', 'color' );
		echo '</label><label><input type="checkbox" name="create_access" value="1"> ' . esc_html( __( 'Create a private link and show sharing options', 'masar-client-portal' ) ) . '</label></div>';
	}

	public static function onboard( $id, $project, $args ) {
		if ( ! Helpers::can_manage() ) {
			$ids = Helpers::assigned_client_ids();
			$ids[] = $id;
			Helpers::set_assigned_clients( get_current_user_id(), $ids );
		}
		$service = $args['service'];
		$types = Helpers::project_types();
		$start = Helpers::sanitize_date( $args['start_date'] ) ?: Helpers::today();
		if ( isset( $types[ $service ] ) && ! $project ) {
			$project = Projects::create( array( 'client_id' => $id, 'title' => $types[ $service ], 'type' => $service, 'status' => 'active', 'start_date' => $start ) );
		} elseif ( $project && isset( $types[ $service ] ) && 'other' !== $service ) {
			Projects::update( $project, array( 'type' => $service ) );
		}
		if ( $project && is_numeric( $args['planned'] ) && $args['planned'] >= 0 ) {
			Budgets::save_month( $project, substr( $start, 0, 7 ), $args['planned'], 0, Clients::get( $id )['currency'] );
		}
		if ( $args['goal'] && is_numeric( $args['target'] ) ) {
			Kpis::create( array( 'client_id' => $id, 'project_id' => $project, 'name' => $args['goal'], 'target_value' => $args['target'], 'visible_to_client' => 1 ) );
		}
		if ( $args['create_access'] ) {
			Access_Links::create( array( 'client_id' => $id, 'can_see_kpis' => 1 ) );
		}
	}

	public static function task_fields( $task = array() ) {
		$meta = Helpers::json( $task['workspace'] ?? '' );
		echo '<div class="mr-extra"><label>' . esc_html( __( 'Priority', 'masar-client-portal' ) );
		UI::select( 'priority', self::priorities(), $meta['priority'] ?? 'normal' );
		echo '</label>';
		foreach ( array( 'subtasks' => __( 'Subtasks', 'masar-client-portal' ), 'checks' => __( 'Checklist', 'masar-client-portal' ) ) as $group => $label ) {
			echo '<fieldset data-list="' . esc_attr( $group ) . '"><legend>' . esc_html( $label ) . '</legend>';
			foreach ( $meta[ $group ] ?? array() as $i => $item ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $group ) . '[' . absint( $i ) . '][done]" value="1" ' . checked( $item['done'], 1, false ) . '><input type="text" name="' . esc_attr( $group ) . '[' . absint( $i ) . '][text]" value="' . esc_attr( $item['text'] ) . '"></label>';
			}
			echo '<button type="button" class="button mr-add">＋ ' . esc_html( $label ) . '</button></fieldset>';
		}
		echo '<progress max="100" value="0"></progress><output></output>';
		foreach ( $meta['comments'] ?? array() as $note ) {
			echo '<p><b>' . esc_html( $note['by'] . ' · ' . $note['time'] ) . '</b><br>' . esc_html( $note['text'] ) . '</p>';
		}
		echo '<label>' . esc_html( __( 'Private team comment', 'masar-client-portal' ) ) . '<textarea name="team_comment"></textarea></label>';
		echo '<label class="mr-drop">' . esc_html( __( 'Drop a private file or browse', 'masar-client-portal' ) ) . '<input type="file" name="task_upload"></label></div>';
	}

	public static function priorities() {
		return array( 'low' => __( 'Low', 'masar-client-portal' ), 'normal' => __( 'Normal', 'masar-client-portal' ), 'high' => __( 'High', 'masar-client-portal' ), 'urgent' => __( 'Urgent', 'masar-client-portal' ) );
	}

	public static function task_meta( $task ) {
		check_admin_referer( 'masar_action' );
		$meta = Helpers::json( $task['workspace'] ?? '' );
		$key = isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : 'normal';
		$meta['priority'] = isset( self::priorities()[ $key ] ) ? $key : 'normal';
		foreach ( array( 'checks', 'subtasks' ) as $group ) {
			$meta[ $group ] = array();
			$items = isset( $_POST[ $group ] ) ? map_deep( wp_unslash( (array) $_POST[ $group ] ), 'sanitize_text_field' ) : array();
			foreach ( $items as $item ) {
				if ( ! empty( $item['text'] ) && is_string( $item['text'] ) ) {
					$meta[ $group ][] = array( 'text' => $item['text'], 'done' => (int) ! empty( $item['done'] ) );
				}
			}
		}
		$note = isset( $_POST['team_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['team_comment'] ) ) : '';
		if ( $note ) {
			$meta['comments'][] = array( 'by' => wp_get_current_user()->display_name, 'time' => Helpers::now(), 'text' => $note );
		}
		return wp_json_encode( $meta );
	}

	public static function attach( $id, $client ) {
		check_admin_referer( 'masar_action' );
		if ( ! empty( $_FILES['task_upload']['name'] ) ) {
			if ( ! isset( $_FILES['task_upload']['size'], $_FILES['task_upload']['error'], $_FILES['task_upload']['tmp_name'] ) || ! is_string( $_FILES['task_upload']['name'] ) || ! is_string( $_FILES['task_upload']['tmp_name'] ) ) {
				return new \WP_Error( 'masar_invalid_upload', __( 'Upload failed', 'masar-client-portal' ) );
			}
			$file = array(
				'name' => sanitize_file_name( wp_unslash( $_FILES['task_upload']['name'] ) ),
				'tmp_name' => $_FILES['task_upload']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- verified by is_uploaded_file.
				'error' => absint( $_FILES['task_upload']['error'] ),
				'size' => absint( $_FILES['task_upload']['size'] ),
				'type' => '',
			);
			$result = Uploads::handle( Clients::get( $client ), $file, $id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	public static function edit_task() {
		check_ajax_referer( 'masar_action', '_wpnonce' );
		$id = isset( $_POST['task_id'] ) ? absint( $_POST['task_id'] ) : 0;
		$client = Tasks::client_id( $id );
		if ( ! $id || ! $client || ! Helpers::can_work() || ! Helpers::can_access_client( $client ) ) {
			wp_send_json_error( null, 403 );
		}
		$result = Admin\Forms::task_save();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
		$project = Projects::get( Tasks::get( $id )['project_id'] );
		if ( ! $project ) {
			wp_send_json_error( null, 404 );
		}
		ob_start();
		Admin\Client_Plan::render_project( Clients::get( $client ), $project );
		wp_send_json_success( ob_get_clean() );
	}

	public static function sections() {
		return array(
			'summary' => __( 'Summary', 'masar-client-portal' ), 'waiting' => __( 'Waiting on you', 'masar-client-portal' ), 'focus' => __( 'Current and next', 'masar-client-portal' ),
			'phase' => __( 'Progress', 'masar-client-portal' ), 'plan' => __( 'Plan', 'masar-client-portal' ), 'updates' => __( 'Updates', 'masar-client-portal' ),
			'results' => __( 'Results', 'masar-client-portal' ), 'budget' => __( 'Budget', 'masar-client-portal' ), 'scope' => __( 'Scope', 'masar-client-portal' ),
			'reports' => __( 'Reports', 'masar-client-portal' ), 'feedback' => __( 'Feedback', 'masar-client-portal' ),
		);
	}

	public static function layout( $id ) {
		$defaults = array_fill_keys( array_keys( self::sections() ), 1 );
		return array_intersect_key( (array) get_option( 'masar_layout_' . $id, array() ), $defaults ) + $defaults;
	}

	public static function form( $id, $mode ) {
		echo '<form method="post" class="mr-config" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="masar_workspace"><input type="hidden" name="client_id" value="' . absint( $id ) . '"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
		wp_nonce_field( 'masar_workspace_' . $id );
	}

	public static function designer( $client ) {
		$id = (int) $client['id'];
		echo '<details class="masar-panel"><summary>' . esc_html( __( 'Arrange or hide portal sections', 'masar-client-portal' ) ) . '</summary>';
		self::form( $id, 'design' );
		echo '<div class="mr-sections">';
		foreach ( self::layout( $id ) as $key => $enabled ) {
			echo '<div><span class="dashicons dashicons-move"></span><input type="hidden" name="order[]" value="' . esc_attr( $key ) . '"><label><input type="checkbox" name="visible[]" value="' . esc_attr( $key ) . '" ' . checked( $enabled, 1, false ) . '> ' . esc_html( self::sections()[ $key ] ) . '</label><button type="button" class="button" data-shift="-1">↑</button><button type="button" class="button" data-shift="1">↓</button></div>';
		}
		echo '</div>';
		UI::submit( __( 'Save changes', 'masar-client-portal' ) );
		echo '</form></details>';
	}

	public static function fields( $mode ) {
		return 'finance' === $mode ? array(
			'fee' => __( 'Monthly service fee', 'masar-client-portal' ), 'paid' => __( 'Amount paid', 'masar-client-portal' ), 'cost' => __( 'Agency expenses', 'masar-client-portal' ),
		) : array(
			'sales' => __( 'Ad revenue', 'masar-client-portal' ), 'leads' => __( 'Leads', 'masar-client-portal' ), 'orders' => __( 'Acquisitions', 'masar-client-portal' ),
		);
	}

	public static function finance( $client ) {
		self::ledger( $client, 'finance' );
	}

	public static function ledger( $client, $mode = 'reports' ) {
		$id = (int) $client['id'];
		$finance = 'finance' === $mode;
		if ( $finance && ! Helpers::can_manage() ) {
			return;
		}
		$period = isset( $_GET['month'] ) ? Helpers::sanitize_period( sanitize_text_field( wp_unslash( $_GET['month'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$period = $period ?: Helpers::current_period();
		$data = get_option( 'masar_' . $mode . '_' . $id, array() );
		$row = $data[ $period ] ?? array();
		$currency = $row['currency'] ?? $client['currency'];
		echo '<section class="masar-panel mr-ledger"><h2>' . esc_html( $finance ? __( 'Finances', 'masar-client-portal' ) : __( 'Marketing results', 'masar-client-portal' ) ) . ' · ' . esc_html( $currency ) . '</h2>';
		echo '<form method="get" class="masar-inline-form"><input type="hidden" name="page" value="masar-clients"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="' . absint( $id ) . '"><input type="hidden" name="tab" value="' . esc_attr( $mode ) . '">';
		UI::input( 'month', $period, 'month' );
		UI::submit( __( 'View month', 'masar-client-portal' ), 'secondary' );
		echo '</form>';
		self::form( $id, $mode );
		echo '<input type="hidden" name="period" value="' . esc_attr( $period ) . '"><div class="mr-grid">';
		foreach ( self::fields( $mode ) as $key => $label ) {
			echo '<label>' . esc_html( $label );
			UI::input( $key, $row[ $key ] ?? '', 'number', array( 'step' => in_array( $key, array( 'orders', 'leads' ), true ) ? '1' : '0.01', 'min' => 0 ) );
			echo '</label>';
		}
		echo '</div>';
		if ( $finance ) {
			echo '<label>' . esc_html( __( 'Next renewal', 'masar-client-portal' ) );
			UI::input( 'renew', get_option( 'masar_renew_' . $id, '' ), 'date' );
			echo '</label><label>' . esc_html( __( 'Invoice issuer', 'masar-client-portal' ) );
			UI::input( 'issuer', $row['issuer'] ?? Helpers::platform_name() );
			echo '</label><label>' . esc_html( __( 'Expense details', 'masar-client-portal' ) );
			UI::textarea( 'memo', $row['memo'] ?? '', 2 );
			echo '</label>';
		} else {
			echo '<p>' . esc_html( __( 'Uses monthly ad spend from Budget. Set these values before locking a report.', 'masar-client-portal' ) ) . '</p>';
			if ( Helpers::can_manage() ) {
				UI::checkbox( 'auto', (bool) get_option( 'masar_auto_' . $id ), __( 'Automatically lock the previous month and email its link to the client each month', 'masar-client-portal' ) );
			}
		}
		UI::submit( __( 'Save changes', 'masar-client-portal' ) );
		echo '</form>';
		if ( $finance && $row ) {
			$balance = round( $row['fee'] - $row['paid'], 2 );
			echo '<div class="mr-grid">';
			foreach ( array( __( 'Outstanding', 'masar-client-portal' ) => $balance, __( 'Profit before tax', 'masar-client-portal' ) => $row['fee'] - $row['cost'], __( 'Net cash', 'masar-client-portal' ) => $row['paid'] - $row['cost'] ) as $label => $amount ) {
				echo '<div>' . esc_html( $label ) . '<h2>' . esc_html( Helpers::money( $amount, $currency ) ) . '</h2></div>';
			}
			echo '</div><article class="mr-invoice">';
			$logo = get_site_icon_url( 128 );
			if ( $logo ) {
				echo '<img width="54" alt="" src="' . esc_url( $logo ) . '">';
			}
			echo '<h2>' . esc_html( $row['issuer'] ) . '</h2><h3>' . esc_html( __( 'Invoice', 'masar-client-portal' ) . ' #M-' . $id . '-' . $period ) . '</h3><p>' . esc_html( $client['name'] . ' · ' . $period ) . '</p>';
			foreach ( array( 'fee' => $row['fee'], 'paid' => $row['paid'], 'balance' => $balance ) as $key => $value ) {
				echo '<p>' . esc_html( self::fields( $mode )[ $key ] ?? __( 'Outstanding', 'masar-client-portal' ) ) . '<b>' . esc_html( Helpers::money( $value, $currency ) ) . '</b></p>';
			}
			echo '</article><button type="button" class="button mr-print">' . esc_html( __( 'Print / Save PDF', 'masar-client-portal' ) ) . '</button>';
		} elseif ( ! $finance ) {
			self::metrics_html( self::metrics( $id, $period ) );
		}
		echo '</section>';
	}

	public static function metrics( $id, $month ) {
		$history = get_option( 'masar_reports_' . $id, array() );
		$out = array();
		foreach ( array( $month, gmdate( 'Y-m', strtotime( $month . '-01 -1 month' ) ) ) as $key ) {
			$row = $history[ $key ] ?? array();
			$budget = Budgets::totals( $id, $key );
			$spend = $budget['spent'];
			if ( ! $row || $spend <= 0 || count( array_unique( array_column( $budget['rows'], 'currency' ) ) ) !== 1 || $budget['currency'] !== $row['currency'] ) {
				continue;
			}
			$out[ $key ] = array(
				'ROAS' => null !== $row['sales'] ? round( $row['sales'] / $spend, 2 ) : null,
				'CPL' => $row['leads'] > 0 ? round( $spend / $row['leads'], 2 ) : null,
				'CPA' => $row['orders'] > 0 ? round( $spend / $row['orders'], 2 ) : null,
				'currency' => $row['currency'],
			);
		}
		return $out;
	}

	public static function metrics_html( $metrics ) {
		if ( ! $metrics ) {
			return;
		}
		echo '<div class="masar-card"><h2>' . esc_html( __( 'Month comparison', 'masar-client-portal' ) ) . '</h2>';
		foreach ( $metrics as $month => $values ) {
			echo '<p><b>' . esc_html( $month ) . '</b>';
			foreach ( array( 'ROAS', 'CPL', 'CPA' ) as $key ) {
				$value = $values[ $key ];
				echo ' · ' . esc_html( $key . ' ' . ( null === $value ? '—' : $value . ( 'ROAS' === $key ? '×' : ' ' . $values['currency'] ) ) );
			}
			echo '</p>';
		}
		echo '</div>';
	}

	public static function save() {
		$id = isset( $_POST['client_id'] ) ? absint( $_POST['client_id'] ) : 0;
		check_admin_referer( 'masar_workspace_' . $id );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$client = Clients::get( $id );
		if ( ! $client || ! Helpers::can_work() || ! Helpers::can_access_client( $id ) || ! in_array( $mode, array( 'finance', 'reports', 'design' ), true ) || ( 'finance' === $mode && ! Helpers::can_manage() ) ) {
			wp_die( esc_html( __( 'Access denied', 'masar-client-portal' ) ), '', array( 'response' => 403 ) );
		}
		$url = Helpers::client_url( $id, $mode );
		if ( 'design' === $mode ) {
			$order = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['order'] ?? array() ) ) );
			$visible = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['visible'] ?? array() ) ) );
			$layout = array();
			foreach ( array_intersect( $order, array_keys( self::sections() ) ) as $key ) {
				$layout[ $key ] = (int) in_array( $key, $visible, true );
			}
			update_option( 'masar_layout_' . $id, $layout, false );
		} else {
			$period = isset( $_POST['period'] ) ? Helpers::sanitize_period( sanitize_text_field( wp_unslash( $_POST['period'] ) ) ) : '';
			if ( ! $period ) {
				wp_die( esc_html( __( 'Invalid month', 'masar-client-portal' ) ) );
			}
			$name = 'masar_' . $mode . '_' . $id;
			$rows = get_option( $name, array() );
			$row = array( 'currency' => $rows[ $period ]['currency'] ?? $client['currency'] );
			foreach ( self::fields( $mode ) as $key => $label ) {
				$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
				if ( '' !== $value && ! preg_match( '/^\d{1,12}(?:\.\d{1,2})?$/', $value ) ) {
					wp_die( esc_html( $label ) );
				}
				$row[ $key ] = '' === $value && 'reports' === $mode ? null : round( (float) $value, 2 );
			}
			if ( 'finance' === $mode ) {
				$row['memo'] = isset( $_POST['memo'] ) ? sanitize_textarea_field( wp_unslash( $_POST['memo'] ) ) : '';
				$row['issuer'] = isset( $_POST['issuer'] ) ? sanitize_text_field( wp_unslash( $_POST['issuer'] ) ) : '';
				$renew = isset( $_POST['renew'] ) ? Helpers::sanitize_date( sanitize_text_field( wp_unslash( $_POST['renew'] ) ) ) : '';
				update_option( 'masar_renew_' . $id, $renew, false );
			} elseif ( Helpers::can_manage() ) {
				update_option( 'masar_auto_' . $id, ! empty( $_POST['auto'] ), false );
			}
			$rows[ $period ] = $row;
			update_option( $name, $rows, false );
			$url = add_query_arg( 'month', $period, $url );
		}
		Admin\Menu::add_notice( __( 'Saved', 'masar-client-portal' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function daily() {
		$period = current_datetime()->modify( 'first day of last month' )->format( 'Y-m' );
		foreach ( Clients::all( array( 'status' => 'active' ) ) as $client ) {
			$id = $client['id'];
			if ( ! get_option( 'masar_auto_' . $id ) || ! is_email( $client['contact_email'] ) || get_option( 'masar_sent_' . $id ) === $period ) {
				continue;
			}
			foreach ( Access_Links::for_client( $id ) as $link ) {
				if ( 'portal' !== $link['kind'] || ! Access_Links::is_valid( $link ) ) {
					continue;
				}
				$report = Snapshots::for_period( $id, $period );
				if ( empty( $report['locked_at'] ) && is_wp_error( Snapshots::build( $id, $period, 'monthly' ) ) ) {
					break;
				}
				$url = add_query_arg( 'masar_report', $period, Helpers::portal_url( $link['token'] ) );
				if ( wp_mail( $client['contact_email'], __( 'Your monthly report is ready', 'masar-client-portal' ) . ' · ' . $period, $client['name'] . "\n" . $url ) ) {
					update_option( 'masar_sent_' . $id, $period, false );
				}
				break;
			}
		}
	}
}

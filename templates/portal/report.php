<?php
/**
 * Printable monthly report built from a locked snapshot.
 *
 * @package Masar
 *
 * @var array $data Report data.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $data ) {

$client   = $data['client'];
$payload  = $data['payload'];
$snapshot = $data['snapshot'];
$lang     = $data['language'];
$dir      = 'ar' === $lang ? 'rtl' : 'ltr';
$currency = isset( $payload['client']['currency'] ) ? $payload['client']['currency'] : '';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $client['name'] . ' — ' . Masar\Helpers::period_label( $snapshot['period'] ) ); ?></title>
<?php Masar\Portal\Assets::print_styles( $client ); ?>
</head>
<body class="masar-portal masar-report masar-theme-<?php echo esc_attr( Masar\Portal_Themes::for_client( $client ) ); ?>">
<header class="masar-header">
	<div class="masar-header-inner">
		<div class="masar-brand">
			<?php if ( ! empty( $client['logo_attachment_id'] ) ) : ?>
				<?php $masar_logo = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'medium' ); ?>
				<?php if ( $masar_logo ) : ?>
					<img class="masar-logo" src="<?php echo esc_url( $masar_logo ); ?>" alt="<?php echo esc_attr( $client['name'] ); ?>">
				<?php endif; ?>
			<?php else : ?>
				<span class="masar-monogram" aria-hidden="true"><?php echo esc_html( Masar\Helpers::monogram( $client['name'] ) ); ?></span>
			<?php endif; ?>
			<div>
			<h1 class="masar-client-name"><?php echo esc_html( $client['name'] ); ?></h1>
			<p class="masar-updated">
				<?php
				printf(
					/* translators: 1: month, 2: lock date. */
					esc_html__( 'Monthly report for %1$s, locked %2$s', 'masar-client-portal' ),
					esc_html( Masar\Helpers::period_label( $snapshot['period'] ) ),
					esc_html( Masar\Helpers::date( $snapshot['locked_at'] ) )
				);
				?>
			</p>
			</div>
		</div>
		<button type="button" class="masar-icon-button" data-masar-print>
			<span aria-hidden="true">⎙</span>
			<span class="screen-reader-text"><?php esc_html_e( 'Print or save as PDF', 'masar-client-portal' ); ?></span>
		</button>
	</div>
</header>

<main class="masar-main">
	<?php if ( ( $payload['version'] ?? 1 ) >= 2 ) : ?>
	<section class="masar-card">
		<h2><?php echo esc_html( __( 'Monthly review', 'masar-client-portal' ) ); ?></h2>
		<p><?php echo esc_html( __( 'Completed out of tasks due or completed this month', 'masar-client-portal' ) ); ?> <b dir="ltr"><?php echo absint( $payload['progress']['done'] ) . ' / ' . absint( $payload['progress']['total'] ); ?></b></p>
		<ul>
		<?php foreach ( $payload['tasks'] as $masar_task ) : ?>
			<?php if ( 'done' === $masar_task['status'] ) : ?><li>✓ <?php echo esc_html( $masar_task['title'] ); ?></li><?php endif; ?>
		<?php endforeach; ?>
		</ul>
		<p><?php echo esc_html( $payload['progress']['done'] < $payload['progress']['total'] ? __( 'Review outstanding deadlines and confirm the next delivery dates.', 'masar-client-portal' ) : __( 'Review next month goals and confirm priorities.', 'masar-client-portal' ) ); ?></p>
		<?php foreach ( $payload['kpis'] ?? array() as $masar_kpi ) : ?>
			<?php if ( null !== $masar_kpi['month_change'] && 'down' === Masar\Helpers::trend( $masar_kpi['month_change'], $masar_kpi['direction'] ) ) : ?>
			<p><?php echo esc_html( $masar_kpi['name'] . ' · ' . __( 'Performance declined. Compare traffic sources and review recent changes.', 'masar-client-portal' ) ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
	</section>
	<?php Masar\Workspace::metrics_html( $payload['metrics'] ?? array() ); ?>
	<?php endif; ?>
	<?php if ( ! empty( $payload['project'] ) ) : ?>
		<section class="masar-card">
			<h2><?php echo esc_html( $payload['project']['title'] ); ?></h2>
			<?php if ( ! empty( $payload['phase'] ) ) : ?>
				<p class="masar-muted">
					<?php echo esc_html( $payload['phase']['title'] ); ?>
					<?php
					printf(
						/* translators: 1: start date, 2: end date. */
						esc_html__( '(%1$s to %2$s)', 'masar-client-portal' ),
						esc_html( Masar\Helpers::date( $payload['phase']['start_date'] ) ),
						esc_html( Masar\Helpers::date( $payload['phase']['end_date'] ) )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! empty( $payload['progress'] ) ) : ?>
				<div class="masar-progress">
					<span style="width: <?php echo esc_attr( (int) $payload['progress']['percent'] ); ?>%"></span>
				</div>
				<p class="masar-muted">
					<?php
					printf(
						/* translators: 1: done, 2: total. */
						esc_html__( '%1$s of %2$s tasks done', 'masar-client-portal' ),
						esc_html( Masar\Helpers::number( $payload['progress']['done'] ) ),
						esc_html( Masar\Helpers::number( $payload['progress']['total'] ) )
					);
					?>
				</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $payload['kpis'] ) ) : ?>
		<section class="masar-card">
			<h2><?php esc_html_e( 'Results', 'masar-client-portal' ); ?></h2>
			<table class="masar-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'KPI', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Baseline', 'masar-client-portal' ); ?></th>
						<th><?php echo esc_html( __( 'vs previous month', 'masar-client-portal' ) ); ?></th><th><?php esc_html_e( 'Latest', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Change', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Target', 'masar-client-portal' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $payload['kpis'] as $kpi ) : ?>
						<tr>
							<td><?php echo esc_html( $kpi['name'] ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::number( $kpi['baseline_value'], $kpi['decimals'] ) ); ?></td>
							<td><?php echo isset( $kpi['month_change'] ) ? esc_html( Masar\Helpers::pct_label( $kpi['month_change'] ) ) : '—'; ?></td>
							<td><?php echo null === $kpi['latest'] ? '—' : esc_html( Masar\Helpers::number( $kpi['latest'], $kpi['decimals'] ) ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::pct_label( $kpi['change'] ) ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::number( $kpi['target_value'], $kpi['decimals'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $payload['updates'] ) ) : ?>
		<section class="masar-card">
			<h2><?php esc_html_e( 'What happened', 'masar-client-portal' ); ?></h2>
			<ol class="masar-timeline-list">
				<?php foreach ( $payload['updates'] as $update ) : ?>
					<li class="masar-update">
						<div class="masar-update-head">
							<span class="masar-type"><?php echo esc_html( Masar\Helpers::label( Masar\Helpers::update_types(), $update['type'] ) ); ?></span>
							<time><?php echo esc_html( Masar\Helpers::date( $update['date'] ) ); ?></time>
						</div>
						<?php if ( ! empty( $update['title'] ) ) : ?>
							<h3><?php echo esc_html( $update['title'] ); ?></h3>
						<?php endif; ?>
						<?php if ( ! empty( $update['body'] ) ) : ?>
							<div class="masar-update-body"><?php echo wp_kses_post( wpautop( esc_html( $update['body'] ) ) ); ?></div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $payload['budget']['rows'] ) ) : ?>
		<section class="masar-card">
			<h2><?php esc_html_e( 'Budget', 'masar-client-portal' ); ?></h2>
			<table class="masar-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Project', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Planned', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Spent', 'masar-client-portal' ); ?></th>
						<th><?php esc_html_e( 'Remaining', 'masar-client-portal' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $payload['budget']['rows'] as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row['project_title'] ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::money( $row['planned'], $row['currency'] ) ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::money( $row['spent'], $row['currency'] ) ); ?></td>
							<td><?php echo esc_html( Masar\Helpers::money( $row['remaining_balance'], $row['currency'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>
</main>

<footer class="masar-footer">
	<p><?php echo esc_html( $client['name'] ); ?> — <?php echo esc_html( Masar\Helpers::period_label( $snapshot['period'] ) ); ?></p>
</footer>
<?php Masar\Portal\Assets::print_report_script(); ?>
</body>
</html>
<?php
} )( $data );

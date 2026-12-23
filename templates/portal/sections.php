<?php
/**
 * Portal sections.
 *
 * @package Masar
 *
 * @var array $data Portal payload.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $data ) {

$client  = $data['client'];
$link    = $data['link'];
$project = $data['project'];
$phase   = $data['phase'];
?>

<?php
$masar_layout = Masar\Workspace::layout( $client['id'] );
$masar_sections = Masar\Workspace::sections();
?>
<div class="mr-welcome">
	<div><small><?php echo esc_html( Masar\Helpers::platform_name() ); ?></small>
	<h2><?php echo esc_html( __( 'Welcome', 'masar-client-portal' ) . '، ' . ( $client['contact_name'] ?: $client['name'] ) ); ?></h2>
	<?php if ( $phase && $masar_layout['phase'] ) : ?><p><?php echo esc_html( $phase['title'] ); ?></p><?php endif; ?>
	<?php if ( $masar_layout['waiting'] && $data['waiting'] ) : ?><a href="#masar-waiting"><?php echo esc_html( __( 'Waiting on you', 'masar-client-portal' ) . '  ·  ' . count( $data['waiting'] ) ); ?></a><?php endif; ?>
	</div>
	<?php if ( $masar_layout['phase'] && $data['progress']['total'] ) : ?>
	<div class="mr-ring" style="--pct:<?php echo absint( $data['progress']['percent'] ); ?>%"><b><?php echo absint( $data['progress']['percent'] ); ?>%</b></div>
	<?php endif; ?>
</div>
<?php if ( $project && $masar_layout['plan'] ) : ?>
<ol class="mr-road">
<?php foreach ( Masar\Models\Phases::for_project( $project['id'] ) as $masar_phase ) : ?>
	<li class="<?php echo $phase && $phase['id'] === $masar_phase['id'] ? 'active' : ''; ?>"><b><?php echo esc_html( $masar_phase['title'] ); ?></b><small><?php echo esc_html( Masar\Helpers::date( $masar_phase['start_date'] ) ); ?></small></li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
<nav class="mr-anchor" hidden></nav>
<?php foreach ( $masar_layout as $masar_key => $masar_on ) : ?>
<?php if ( ! $masar_on ) { continue; } ?>
<?php if ( 'summary' === $masar_key ) : ?>
<div class="mr-marker" id="mr-summary" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['summary'] ) ) : ?>
<section class="masar-card masar-summary" aria-label="<?php esc_attr_e( 'Summary', 'masar-client-portal' ); ?>">
	<ul class="masar-summary-list">
		<?php foreach ( $data['summary'] as $line ) : ?>
			<li><?php echo esc_html( $line ); ?></li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'focus' === $masar_key ) : ?>
<div class="mr-marker" id="mr-focus" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<section class="masar-two-col">
	<article class="masar-card masar-now">
		<?php Masar\Helpers::the_section_heading( 'now', __( 'Working on now', 'masar-client-portal' ) ); ?>
		<?php if ( ! empty( $data['current_task'] ) ) : ?>
			<p class="masar-now-title"><?php echo esc_html( $data['current_task']['title'] ); ?></p>
			<?php if ( ! empty( $data['current_task']['description'] ) ) : ?>
				<p class="masar-muted"><?php echo esc_html( wp_trim_words( $data['current_task']['description'], 40 ) ); ?></p>
			<?php endif; ?>
			<p class="masar-muted">
				<?php if ( ! empty( $data['current_task']['due_date'] ) ) : ?>
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Due %s', 'masar-client-portal' ),
						esc_html( Masar\Helpers::date( $data['current_task']['due_date'] ) )
					);
					?>
				<?php endif; ?>
			</p>
		<?php else : ?>
			<p class="masar-muted"><?php esc_html_e( 'Nothing is in progress right now.', 'masar-client-portal' ); ?></p>
		<?php endif; ?>
	</article>

	<article class="masar-card masar-next">
		<?php Masar\Helpers::the_section_heading( 'next', __( 'Next step', 'masar-client-portal' ) ); ?>
		<?php if ( ! empty( $data['next_task'] ) ) : ?>
			<p class="masar-next-title"><?php echo esc_html( $data['next_task']['title'] ); ?></p>
			<?php if ( ! empty( $data['next_task']['due_date'] ) ) : ?>
				<p class="masar-muted">
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Planned for %s', 'masar-client-portal' ),
						esc_html( Masar\Helpers::date( $data['next_task']['due_date'] ) )
					);
					?>
				</p>
			<?php endif; ?>
		<?php else : ?>
			<p class="masar-muted"><?php esc_html_e( 'The next step will appear here.', 'masar-client-portal' ); ?></p>
		<?php endif; ?>
	</article>
</section>

<?php endif; ?>
<?php if ( 'waiting' === $masar_key ) : ?>
<div class="mr-marker" id="mr-waiting" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['waiting'] ) ) : ?>
<section class="masar-card masar-waiting" id="masar-waiting">
	<?php Masar\Helpers::the_section_heading( 'waiting', __( 'Waiting on you', 'masar-client-portal' ) ); ?>
	<?php $response_code = isset( $_GET['masar_response'] ) ? sanitize_key( wp_unslash( $_GET['masar_response'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
	<?php if ( 'done' === $response_code ) : ?>
		<p class="masar-notice is-good" role="status"><?php esc_html_e( 'Thank you. It is marked as done on our side and we will pick it up from here.', 'masar-client-portal' ); ?></p>
	<?php elseif ( 'question' === $response_code ) : ?>
		<p class="masar-notice is-good" role="status"><?php esc_html_e( 'Thank you. Your question reached us and we will answer it here.', 'masar-client-portal' ); ?></p>
	<?php elseif ( 'limit' === $response_code ) : ?>
		<p class="masar-notice is-warn" role="status"><?php esc_html_e( 'That is a lot of updates in one hour. Please try again later.', 'masar-client-portal' ); ?></p>
	<?php elseif ( 'error' === $response_code ) : ?>
		<p class="masar-notice is-warn" role="status"><?php esc_html_e( 'That update could not be saved. Reload the page and try again.', 'masar-client-portal' ); ?></p>
	<?php endif; ?>
	<?php $upload_code = isset( $_GET['masar_upload'] ) ? sanitize_key( wp_unslash( $_GET['masar_upload'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
	<?php if ( 'ok' === $upload_code ) : ?>
		<p class="masar-notice is-good" role="status"><?php esc_html_e( 'The file arrived. Thank you.', 'masar-client-portal' ); ?></p>
	<?php elseif ( 'limit' === $upload_code ) : ?>
		<p class="masar-notice is-warn" role="status"><?php esc_html_e( 'That is a lot of files in one hour. Please try again later.', 'masar-client-portal' ); ?></p>
	<?php elseif ( 'failed' === $upload_code || 'error' === $upload_code ) : ?>
		<p class="masar-notice is-warn" role="status"><?php esc_html_e( 'That file could not be sent. Check its type and size, then try again.', 'masar-client-portal'); ?></p>
	<?php endif; ?>
	<ul class="masar-list masar-waiting-list">
		<?php foreach ( $data['waiting'] as $task ) : ?>
			<?php $days = Masar\Helpers::days_since( $task['waiting_since'] ); ?>
			<li class="masar-waiting-item">
				<div class="masar-waiting-head">
					<span class="masar-list-title"><?php echo esc_html( $task['title'] ); ?></span>
					<span class="masar-badge masar-badge-waiting">
						<?php
						printf(
							/* translators: %s: number of days. */
							esc_html( _n( 'Waiting %s day', 'Waiting %s days', $days, 'masar-client-portal' ) ),
							esc_html( Masar\Helpers::number( $days ) )
						);
						?>
					</span>
				</div>
				<form class="masar-response" method="post" action="<?php echo esc_url( Masar\Helpers::portal_url( $link['token'] ) ); ?>">
					<?php wp_nonce_field( 'masar_response_' . (int) $link['id'] ); ?>
					<input type="hidden" name="masar_task_id" value="<?php echo esc_attr( (int) $task['id'] ); ?>">
					<label class="masar-response-label" for="masar-comment-<?php echo esc_attr( (int) $task['id'] ); ?>"><?php esc_html_e( 'Add a note for us (optional)', 'masar-client-portal' ); ?></label>
					<textarea id="masar-comment-<?php echo esc_attr( (int) $task['id'] ); ?>" name="masar_comment" rows="2" maxlength="500"></textarea>
					<div class="masar-response-actions">
						<button type="submit" name="masar_response" value="done" class="masar-button"><?php esc_html_e( 'Mark as done', 'masar-client-portal' ); ?></button>
						<button type="submit" name="masar_response" value="question" class="masar-button masar-button-quiet"><?php esc_html_e( 'I need clarification', 'masar-client-portal' ); ?></button>
					</div>
				</form>
				<?php $files = Masar\Uploads::for_task( (int) $task['id'] ); ?>
				<?php if ( $files ) : ?>
					<ul class="masar-file-list">
						<?php foreach ( $files as $file ) : ?>
							<li>
								<a href="<?php echo esc_url( add_query_arg( 'masar_file', (int) $file['id'], Masar\Helpers::portal_url( $link['token'] ) ) ); ?>"><?php echo esc_html( Masar\Models\Attachments::name( $file ) ); ?></a>
								<span class="description"><?php echo esc_html( size_format( (int) $file['size'], 1 ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<form class="masar-upload" method="post" enctype="multipart/form-data" action="<?php echo esc_url( Masar\Helpers::portal_url( $link['token'] ) ); ?>">
					<?php wp_nonce_field( 'masar_upload_' . (int) $link['id'] ); ?>
					<input type="hidden" name="masar_upload" value="1">
					<input type="hidden" name="masar_task_id" value="<?php echo esc_attr( (int) $task['id'] ); ?>">
					<label class="masar-response-label" for="masar-file-<?php echo esc_attr( (int) $task['id'] ); ?>">
						<?php
						printf(
							/* translators: %s: size in megabytes. */
							esc_html__( 'Attach a file (up to %s MB)', 'masar-client-portal' ),
							esc_html( Masar\Helpers::number( (int) Masar\Settings::get( 'upload_max_mb', 10 ) ) )
						);
						?>
					</label>
					<div class="masar-response-actions">
						<input id="masar-file-<?php echo esc_attr( (int) $task['id'] ); ?>" type="file" name="masar_file" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.csv,.txt,.docx,.xlsx">
						<button type="submit" class="masar-button masar-button-quiet"><?php esc_html_e( 'Send the file', 'masar-client-portal' ); ?></button>
					</div>
				</form>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'phase' === $masar_key ) : ?>
<div class="mr-marker" id="mr-phase" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<section class="masar-card masar-phase">
	<h2 class="masar-section-title">
		<?php \Masar\Portal\Assets::the_markup( Masar\Portal\Graphics::icon( 'phase', 20 ) ); ?>
		<span><?php echo esc_html( $phase ? $phase['title'] : __( 'Current phase', 'masar-client-portal' ) ); ?></span>
	</h2>
	<?php if ( $phase ) : ?>
		<p class="masar-muted">
			<?php
			printf(
				/* translators: 1: start date, 2: end date. */
				esc_html__( '%1$s to %2$s', 'masar-client-portal' ),
				esc_html( Masar\Helpers::date( $phase['start_date'] ) ),
				esc_html( Masar\Helpers::date( $phase['end_date'] ) )
			);
			?>
		</p>
	<?php endif; ?>
	<?php
	$counts   = isset( $data['status_counts'] ) ? $data['status_counts'] : array();
	$segments = array(
		array(
			'label' => Masar\Helpers::label( Masar\Helpers::task_statuses(), 'done' ),
			'value' => isset( $counts['done'] ) ? (int) $counts['done'] : 0,
			'class' => 'done',
		),
		array(
			'label' => Masar\Helpers::label( Masar\Helpers::task_statuses(), 'in_progress' ),
			'value' => isset( $counts['in_progress'] ) ? (int) $counts['in_progress'] : 0,
			'class' => 'progress',
		),
		array(
			'label' => Masar\Helpers::label( Masar\Helpers::task_statuses(), 'waiting_client' ),
			'value' => isset( $counts['waiting_client'] ) ? (int) $counts['waiting_client'] : 0,
			'class' => 'waiting',
		),
		array(
			'label' => Masar\Helpers::label( Masar\Helpers::task_statuses(), 'planned' ),
			'value' => isset( $counts['planned'] ) ? (int) $counts['planned'] : 0,
			'class' => 'planned',
		),
	);
	?>
	<div class="masar-phase-figures">
		<div class="masar-figure masar-figure-ring">
			<?php \Masar\Portal\Assets::the_markup( Masar\Portal\Graphics::ring( (int) $data['progress']['percent'], __( 'Phase progress', 'masar-client-portal' ) ) ); ?>
			<p class="masar-figure-label">
				<?php
				printf(
					/* translators: 1: done count, 2: total count. */
					esc_html__( '%1$s of %2$s tasks done', 'masar-client-portal' ),
					esc_html( Masar\Helpers::number( $data['progress']['done'] ) ),
					esc_html( Masar\Helpers::number( $data['progress']['total'] ) )
				);
				?>
			</p>
		</div>
		<div class="masar-figure masar-figure-donut">
			<?php \Masar\Portal\Assets::the_markup( Masar\Portal\Graphics::doughnut( $segments, __( 'Task status in this phase', 'masar-client-portal' ) ) ); ?>
			<ul class="masar-donut-legend">
				<?php foreach ( $segments as $segment ) : ?>
					<?php if ( (int) $segment['value'] < 1 ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<li>
						<span class="masar-donut-key is-<?php echo esc_attr( $segment['class'] ); ?>"></span>
						<?php echo esc_html( $segment['label'] ); ?>
						<strong><?php echo esc_html( Masar\Helpers::number( (int) $segment['value'] ) ); ?></strong>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
</section>

<?php endif; ?>
<?php if ( 'plan' === $masar_key ) : ?>
<div class="mr-marker" id="mr-plan" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<section class="masar-lanes" aria-label="<?php esc_attr_e( 'Plan', 'masar-client-portal' ); ?>">
	<?php
	$lane_labels = Masar\Helpers::lanes();
	foreach ( $lane_labels as $lane_key => $lane_label ) :
		$lane_tasks = isset( $data['lanes'][ $lane_key ] ) ? $data['lanes'][ $lane_key ] : array();
		?>
		<div class="masar-lane">
			<h3><?php echo esc_html( $lane_label ); ?></h3>
			<?php if ( empty( $lane_tasks ) ) : ?>
				<p class="masar-muted masar-empty"><?php esc_html_e( 'Nothing here yet.', 'masar-client-portal' ); ?></p>
			<?php else : ?>
				<ul class="masar-list">
					<?php foreach ( $lane_tasks as $task ) : ?>
						<li class="masar-task <?php echo 'done' === $task['status'] ? 'is-done' : ''; ?>">
							<span class="masar-list-title"><?php echo esc_html( $task['title'] ); ?></span>
							<span class="masar-task-meta">
								<span class="masar-badge <?php echo esc_attr( Masar\Helpers::status_class( $task['status'] ) ); ?>">
									<?php echo esc_html( Masar\Helpers::label( Masar\Helpers::task_statuses(), $task['status'] ) ); ?>
								</span>
								<?php if ( ! empty( $task['due_date'] ) ) : ?>
									<span class="masar-date"><?php echo esc_html( Masar\Helpers::date( $task['due_date'] ) ); ?></span>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</section>

<?php endif; ?>
<?php if ( 'updates' === $masar_key ) : ?>
<div class="mr-marker" id="mr-updates" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['updates'] ) ) : ?>
<section class="masar-card masar-timeline">
	<?php Masar\Helpers::the_section_heading( 'timeline', __( 'Timeline', 'masar-client-portal' ) ); ?>
	<ol class="masar-timeline-list">
		<?php foreach ( $data['updates'] as $update ) : ?>
			<li class="masar-update masar-update-<?php echo esc_attr( $update['type'] ); ?>">
				<div class="masar-update-head">
					<span class="masar-type"><?php echo esc_html( Masar\Helpers::label( Masar\Helpers::update_types(), $update['type'] ) ); ?></span>
					<time datetime="<?php echo esc_attr( $update['created_at'] ); ?>"><?php echo esc_html( Masar\Helpers::date( $update['created_at'] ) ); ?></time>
				</div>
				<?php if ( ! empty( $update['title'] ) ) : ?>
					<h3><?php echo esc_html( $update['title'] ); ?></h3>
				<?php endif; ?>
				<?php if ( ! empty( $update['body'] ) ) : ?>
					<div class="masar-update-body"><?php echo wp_kses_post( wpautop( esc_html( $update['body'] ) ) ); ?></div>
				<?php endif; ?>
				<?php if ( 'experiment' === $update['type'] && ! empty( $update['meta_data'] ) ) : ?>
					<dl class="masar-meta">
						<?php
						$meta_labels = array(
							'hypothesis' => __( 'Hypothesis', 'masar-client-portal' ),
							'variant_a'  => __( 'Variant A', 'masar-client-portal' ),
							'variant_b'  => __( 'Variant B', 'masar-client-portal' ),
							'result'     => __( 'Result', 'masar-client-portal' ),
							'decision'   => __( 'Decision', 'masar-client-portal' ),
						);
						foreach ( $meta_labels as $meta_key => $meta_label ) :
							if ( empty( $update['meta_data'][ $meta_key ] ) ) {
								continue;
							}
							?>
							<dt><?php echo esc_html( $meta_label ); ?></dt>
							<dd><?php echo esc_html( $update['meta_data'][ $meta_key ] ); ?></dd>
						<?php endforeach; ?>
					</dl>
				<?php elseif ( 'decision' === $update['type'] && ! empty( $update['meta_data']['reason'] ) ) : ?>
					<p class="masar-muted">
						<strong><?php esc_html_e( 'Reason:', 'masar-client-portal' ); ?></strong>
						<?php echo esc_html( $update['meta_data']['reason'] ); ?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $update['attachments'] ) ) : ?>
					<ul class="masar-attachments">
						<?php foreach ( $update['attachments'] as $attachment ) : ?>
							<?php $file_url = Masar\Models\Attachments::url( $attachment ); ?>
							<?php if ( $file_url ) : ?>
								<li>
									<a href="<?php echo esc_url( $file_url ); ?>" rel="noopener" target="_blank">
										<?php echo esc_html( Masar\Models\Attachments::name( $attachment ) ); ?>
									</a>
								</li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'results' === $masar_key ) : ?>
<div class="mr-marker" id="mr-results" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['hero'] ) ) : ?>
	<?php
	$hero        = $data['hero'];
	$hero_kpi    = $hero['kpi'];
	$hero_values = array();
	foreach ( $hero['readings'] as $hero_reading ) {
		$hero_values[] = (float) $hero_reading['value'];
	}
	$hero_first = $hero['readings'] ? Masar\Helpers::date( $hero['readings'][0]['recorded_on'] ) : '';
	$hero_last  = $hero['readings'] ? Masar\Helpers::date( $hero['readings'][ count( $hero['readings'] ) - 1 ]['recorded_on'] ) : '';
	$hero_class = 'is-flat';
	if ( 'up' === $hero['trend'] ) {
		$hero_class = 'is-good';
	} elseif ( 'down' === $hero['trend'] ) {
		$hero_class = 'is-bad';
	}
	?>
	<section class="masar-hero-card" aria-label="<?php esc_attr_e( 'Main result', 'masar-client-portal' ); ?>">
		<div class="masar-hero-head">
			<div class="masar-hero-title">
				<p class="masar-eyebrow">
					<?php \Masar\Portal\Assets::the_markup( Masar\Portal\Graphics::icon( 'chart', 16 ) ); ?>
					<?php esc_html_e( 'Main result', 'masar-client-portal' ); ?>
				</p>
				<h2><?php echo esc_html( $hero_kpi['name'] ); ?></h2>
			</div>
			<div class="masar-hero-figures">
				<p class="masar-hero-value"><?php echo esc_html( Masar\Models\Kpis::format_value( $hero_kpi, $hero['latest_value'] ) ); ?></p>
				<p class="masar-hero-delta <?php echo esc_attr( $hero_class ); ?>">
					<?php echo esc_html( Masar\Helpers::pct_label( $hero['change'] ) ); ?>
					<span><?php esc_html_e( 'vs baseline', 'masar-client-portal' ); ?></span>
				</p>
			</div>
		</div>
		<div class="masar-hero-canvas">
			<?php
			\Masar\Portal\Assets::the_markup(
				Masar\Portal\Graphics::hero_chart(
					$hero_values,
					/* translators: %s: KPI name. */
					sprintf( __( '%s over time', 'masar-client-portal' ), $hero_kpi['name'] ),
					$hero_kpi['target_value']
				)
			);
			?>
			<div class="masar-hero-axis">
				<span><?php echo esc_html( $hero_first ); ?></span>
				<span><?php echo esc_html( $hero_last ); ?></span>
			</div>
		</div>
		<ul class="masar-hero-facts">
			<li><span><?php esc_html_e( 'Baseline', 'masar-client-portal' ); ?></span><strong><?php echo esc_html( Masar\Models\Kpis::format_value( $hero_kpi, $hero_kpi['baseline_value'] ) ); ?></strong></li>
			<li><span><?php esc_html_e( 'Target', 'masar-client-portal' ); ?></span><strong><?php echo esc_html( Masar\Models\Kpis::format_value( $hero_kpi, $hero_kpi['target_value'] ) ); ?></strong></li>
			<li><span><?php esc_html_e( 'Last reading', 'masar-client-portal' ); ?></span><strong><?php echo esc_html( $hero_last ); ?></strong></li>
			<li><span><?php esc_html_e( 'Source', 'masar-client-portal' ); ?></span><strong><?php echo esc_html( $hero_kpi['data_source_label'] ); ?></strong></li>
		</ul>
	</section>
<?php endif; ?>

<?php if ( ! empty( $data['kpis'] ) ) : ?>
<section class="masar-kpis">
	<?php Masar\Helpers::the_section_heading( 'results', __( 'Results', 'masar-client-portal' ) ); ?>
	<div class="masar-kpi-grid">
		<?php foreach ( $data['kpis'] as $summary ) : ?>
			<?php
			$kpi         = $summary['kpi'];
			$trend_class = 'is-flat';
			if ( 'up' === $summary['trend'] ) {
				$trend_class = 'is-good';
			} elseif ( 'down' === $summary['trend'] ) {
				$trend_class = 'is-bad';
			}
			?>
			<article class="masar-card masar-kpi">
				<h3><?php echo esc_html( $kpi['name'] ); ?></h3>
				<p class="masar-kpi-latest"><?php echo esc_html( Masar\Models\Kpis::format_value( $kpi, $summary['latest_value'] ) ); ?></p>
				<?php if ( null !== $summary['monthly'] ) : ?>
					<p class="mr-change"><?php echo esc_html( Masar\Helpers::pct_label( $summary['monthly'] ) . ' ' . __( 'vs previous month', 'masar-client-portal' ) ); ?></p>
				<?php endif; ?>
				<p class="masar-kpi-change <?php echo esc_attr( $trend_class ); ?>">
					<?php echo esc_html( Masar\Helpers::pct_label( $summary['change'] ) ); ?>
					<span class="masar-muted"><?php esc_html_e( 'vs baseline', 'masar-client-portal' ); ?></span>
				</p>
				<?php
				$spark = array();
				foreach ( $summary['readings'] as $spark_reading ) {
					$spark[] = (float) $spark_reading['value'];
				}
				if ( count( $spark ) > 1 ) {
					\Masar\Portal\Assets::the_markup(
						Masar\Portal\Graphics::sparkline(
							$spark,
							/* translators: %s: KPI name. */
							sprintf( __( '%s trend', 'masar-client-portal' ), $kpi['name'] )
						)
					);
				}
				?>
				<dl class="masar-kpi-facts">
					<dt><?php esc_html_e( 'Baseline', 'masar-client-portal' ); ?></dt>
					<dd><?php echo esc_html( Masar\Models\Kpis::format_value( $kpi, $kpi['baseline_value'] ) ); ?></dd>
					<dt><?php esc_html_e( 'Target', 'masar-client-portal' ); ?></dt>
					<dd><?php echo esc_html( Masar\Models\Kpis::format_value( $kpi, $kpi['target_value'] ) ); ?></dd>
					<dt><?php esc_html_e( 'Source', 'masar-client-portal' ); ?></dt>
					<dd><?php echo esc_html( $kpi['data_source_label'] ); ?></dd>
					<dt><?php esc_html_e( 'Last reading', 'masar-client-portal' ); ?></dt>
					<dd><?php echo esc_html( $summary['latest'] ? Masar\Helpers::date( $summary['latest']['recorded_on'] ) : '—' ); ?></dd>
				</dl>
				<?php if ( ! empty( $summary['readings'] ) ) : ?>
					<div class="masar-chart-wrap">
						<canvas id="masar-chart-<?php echo esc_attr( (int) $kpi['id'] ); ?>" height="220" aria-label="<?php echo esc_attr( $kpi['name'] ); ?>" role="img"></canvas>
					</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'budget' === $masar_key ) : ?>
<div class="mr-marker" id="mr-budget" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['budget'] ) && $data['budget']['rows'] ) : ?>
<section class="masar-card masar-budget">
	<?php Masar\Helpers::the_section_heading( 'budget', __( 'Budget', 'masar-client-portal' ) ); ?>
	<div class="masar-budget-grid">
	<div class="masar-table-wrap">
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
			<?php foreach ( $data['budget']['rows'] as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['project_title'] ); ?></td>
					<td><?php echo esc_html( Masar\Helpers::money( $row['planned'], $row['currency'] ) ); ?></td>
					<td><?php echo esc_html( Masar\Helpers::money( $row['spent'], $row['currency'] ) ); ?></td>
					<td><?php echo esc_html( Masar\Helpers::money( $row['remaining_balance'], $row['currency'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
		<tfoot>
			<tr>
				<th><?php esc_html_e( 'Total', 'masar-client-portal' ); ?></th>
				<th><?php echo esc_html( Masar\Helpers::money( $data['budget']['planned'], $data['budget']['currency'] ) ); ?></th>
				<th><?php echo esc_html( Masar\Helpers::money( $data['budget']['spent'], $data['budget']['currency'] ) ); ?></th>
				<th><?php echo esc_html( Masar\Helpers::money( $data['budget']['remaining'], $data['budget']['currency'] ) ); ?></th>
			</tr>
		</tfoot>
	</table>
	</div>
	<div class="masar-budget-bars">
		<h3><?php esc_html_e( 'Planned vs spent', 'masar-client-portal' ); ?></h3>
		<?php \Masar\Portal\Assets::the_markup( Masar\Portal\Graphics::bars( $data['budget']['rows'] ) ); ?>
		<p class="masar-budget-remaining">
			<?php esc_html_e( 'Remaining', 'masar-client-portal' ); ?>
			<strong><?php echo esc_html( Masar\Helpers::money( $data['budget']['remaining'], $data['budget']['currency'] ) ); ?></strong>
		</p>
	</div>
	</div>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'scope' === $masar_key ) : ?>
<div class="mr-marker" id="mr-scope" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $client['scope_text'] ) || ! empty( $data['change_requests'] ) ) : ?>
<section class="masar-card masar-scope">
	<?php Masar\Helpers::the_section_heading( 'scope', __( 'What is included', 'masar-client-portal' ) ); ?>
	<?php if ( ! empty( $client['scope_text'] ) ) : ?>
		<div class="masar-scope-text"><?php echo wp_kses_post( wpautop( esc_html( $client['scope_text'] ) ) ); ?></div>
	<?php endif; ?>
	<?php if ( ! empty( $data['change_requests'] ) ) : ?>
		<h3><?php esc_html_e( 'Change requests', 'masar-client-portal' ); ?></h3>
		<ul class="masar-list">
			<?php foreach ( $data['change_requests'] as $task ) : ?>
				<li>
					<span class="masar-list-title"><?php echo esc_html( $task['title'] ); ?></span>
					<span class="masar-badge <?php echo esc_attr( Masar\Helpers::status_class( $task['status'] ) ); ?>">
						<?php echo esc_html( Masar\Helpers::label( Masar\Helpers::task_statuses(), $task['status'] ) ); ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'reports' === $masar_key ) : ?>
<div class="mr-marker" id="mr-reports" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<?php if ( ! empty( $data['snapshots'] ) ) : ?>
<section class="masar-card masar-reports">
	<?php Masar\Helpers::the_section_heading( 'reports', __( 'Monthly reports', 'masar-client-portal' ) ); ?>
	<ul class="masar-list">
		<?php foreach ( $data['snapshots'] as $snapshot ) : ?>
			<li>
				<a href="<?php echo esc_url( add_query_arg( 'masar_report', $snapshot['period'], Masar\Helpers::portal_url( $link['token'] ) ) ); ?>">
					<?php echo esc_html( Masar\Helpers::period_label( $snapshot['period'] ) ); ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<?php endif; ?>
<?php if ( 'feedback' === $masar_key ) : ?>
<div class="mr-marker" id="mr-feedback" data-title="<?php echo esc_attr( $masar_sections[ $masar_key ] ); ?>"></div>
<section class="masar-card masar-nps" id="masar-feedback">
	<?php Masar\Helpers::the_section_heading( 'feedback', __( 'How are we doing?', 'masar-client-portal' ) ); ?>
	<?php if ( isset( $_GET['nps'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
		<p class="masar-thanks"><?php esc_html_e( 'Thank you. Your feedback was saved.', 'masar-client-portal' ); ?></p>
	<?php elseif ( ! empty( $data['nps'] ) ) : ?>
		<p class="masar-muted">
			<?php
			printf(
				/* translators: %s: score. */
				esc_html__( 'You rated this month %s out of 10. Thank you.', 'masar-client-portal' ),
				esc_html( Masar\Helpers::number( (int) $data['nps']['score'] ) )
			);
			?>
		</p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( Masar\Helpers::portal_url( $link['token'] ) ); ?>" class="masar-nps-form">
			<?php wp_nonce_field( 'masar_nps_' . (int) $link['id'] ); ?>
			<input type="hidden" name="masar_nps_period" value="<?php echo esc_attr( Masar\Helpers::current_period() ); ?>">
			<fieldset>
				<legend><?php esc_html_e( 'How likely are you to recommend us? 0 is not likely, 10 is very likely.', 'masar-client-portal' ); ?></legend>
				<div class="masar-scale">
					<?php for ( $score = 0; $score <= 10; $score++ ) : ?>
						<label>
							<input type="radio" name="masar_nps_score" value="<?php echo esc_attr( $score ); ?>" required>
							<span><?php echo esc_html( Masar\Helpers::number( $score ) ); ?></span>
						</label>
					<?php endfor; ?>
				</div>
			</fieldset>
			<label for="masar-nps-comment"><?php esc_html_e( 'Anything you want to add?', 'masar-client-portal' ); ?></label>
			<textarea id="masar-nps-comment" name="masar_nps_comment" rows="3"></textarea>
			<label class="masar-checkbox">
				<input type="checkbox" name="masar_nps_testimonial" value="1">
				<?php esc_html_e( 'You may use this as a testimonial', 'masar-client-portal' ); ?>
			</label>
			<button type="submit" name="masar_nps_submit" value="1" class="masar-button"><?php esc_html_e( 'Send feedback', 'masar-client-portal' ); ?></button>
		</form>
	<?php endif; ?>
</section>

<?php endif; ?>
<?php endforeach; ?>
<?php
} )( $data );

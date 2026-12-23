<?php
/**
 * Portal shell.
 *
 * @package Masar
 *
 * @var array $data   Portal payload.
 * @var array $chart_data Chart payloads.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $data, $chart_data ) {

$client      = $data['client'];
$link        = $data['link'];
$lang        = $data['language'];
$dir         = 'ar' === $lang ? 'rtl' : 'ltr';
$theme_slug  = Masar\Portal_Themes::for_client( $client );
$theme       = Masar\Portal_Themes::get( $theme_slug );
$brand       = Masar\Portal_Themes::brand( $client );
$logo        = '';
if ( ! empty( $client['logo_attachment_id'] ) ) {
	$logo = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'medium' );
}
$monogram    = Masar\Helpers::monogram( $client['name'] );
$portal_url  = Masar\Helpers::portal_url( $link['token'] );
$fixed_theme = ! empty( $theme['dark'] ) ? 'dark' : '';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo esc_attr( $dir ); ?>"<?php echo $fixed_theme ? ' data-theme="dark" data-masar-fixed-theme="dark"' : ''; ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="<?php echo esc_attr( $brand['primary'] ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( $client['name'] ); ?>">
<?php if ( $logo ) : ?>
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="<?php echo esc_url( $logo ); ?>">
<?php endif; ?>
<link rel="manifest" href="<?php echo esc_url( add_query_arg( 'masar_manifest', '1', $portal_url ) ); ?>">
<title><?php echo esc_html( $client['name'] ); ?> — <?php esc_html_e( 'Client portal', 'masar-client-portal' ); ?></title>
<link rel="preload" as="font" type="font/woff2" href="<?php echo esc_url( MASAR_URL . 'assets/fonts/cairo-arabic-400.woff2' ); ?>" crossorigin>
<link rel="preload" as="font" type="font/woff2" href="<?php echo esc_url( MASAR_URL . 'assets/fonts/cairo-latin-400.woff2' ); ?>" crossorigin>
<?php Masar\Portal\Assets::print_styles( $client ); ?>
<noscript><style>.masar-chart-wrap{display:none}</style></noscript>
</head>
<body class="masar-portal masar-theme-<?php echo esc_attr( $theme_slug ); ?>" data-masar-portal>
<a class="masar-skip" href="#masar-main"><?php esc_html_e( 'Skip to content', 'masar-client-portal' ); ?></a>

<header class="masar-header">
	<div class="masar-header-inner">
		<div class="masar-brand">
			<?php if ( $logo ) : ?>
				<img class="masar-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $client['name'] ); ?>">
			<?php else : ?>
				<span class="masar-monogram" aria-hidden="true"><?php echo esc_html( $monogram ); ?></span>
			<?php endif; ?>
			<div>
				<h1 class="masar-client-name"><?php echo esc_html( $client['name'] ); ?></h1>
				<p class="masar-updated">
					<?php
					printf(
						/* translators: %s: date and time. */
						esc_html__( 'Last updated %s', 'masar-client-portal' ),
						esc_html( Masar\Helpers::datetime( $data['last_updated'] ) )
					);
					?>
				</p>
			</div>
		</div>
		<div class="masar-header-actions">
			<?php if ( count( $data['projects'] ) > 1 ) : ?>
				<form class="masar-project-switch" method="get" action="<?php echo esc_url( $portal_url ); ?>">
					<label class="screen-reader-text" for="masar-project"><?php esc_html_e( 'Project', 'masar-client-portal' ); ?></label>
					<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
					<input type="hidden" name="masar_portal" value="<?php echo esc_attr( $link['token'] ); ?>">
					<?php endif; ?>
					<select id="masar-project" name="project" data-masar-project-switch>
						<?php foreach ( $data['projects'] as $project_row ) : ?>
							<option value="<?php echo esc_attr( (int) $project_row['id'] ); ?>" <?php selected( $data['project'] ? (int) $data['project']['id'] : 0, (int) $project_row['id'] ); ?>>
								<?php echo esc_html( $project_row['title'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<noscript><button type="submit"><?php esc_html_e( 'Go', 'masar-client-portal' ); ?></button></noscript>
				</form>
			<?php elseif ( $data['project'] ) : ?>
				<span class="masar-project-name"><?php echo esc_html( $data['project']['title'] ); ?></span>
			<?php endif; ?>
			<span class="masar-health masar-health-<?php echo esc_attr( $client['health'] ); ?>">
				<?php echo esc_html( Masar\Helpers::label( Masar\Helpers::health_levels(), $client['health'] ) ); ?>
			</span>
			<?php if ( ! $fixed_theme ) : ?>
				<button type="button" class="masar-icon-button" data-masar-theme-toggle aria-pressed="false">
					<span aria-hidden="true">◐</span>
					<span class="screen-reader-text"><?php esc_html_e( 'Toggle dark mode', 'masar-client-portal' ); ?></span>
				</button>
			<?php endif; ?>
			<button type="button" class="masar-icon-button" data-masar-print>
				<span aria-hidden="true">⎙</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Print or save as PDF', 'masar-client-portal' ); ?></span>
			</button>
		</div>
	</div>
	<?php if ( ! empty( $client['health_reason'] ) ) : ?>
		<p class="masar-health-reason"><?php echo esc_html( $client['health_reason'] ); ?></p>
	<?php endif; ?>
</header>

<main id="masar-main" class="masar-main">
<?php include MASAR_DIR . 'templates/portal/sections.php'; ?>
</main>

<footer class="masar-footer">
	<p><?php esc_html_e( 'Private client portal. Do not share this link.', 'masar-client-portal' ); ?></p>
	<?php if ( Masar\Settings::get( 'portal_credit' ) ) : ?>
		<p>
			<?php
			printf(
				/* translators: %s: platform name. */
				esc_html__( 'Powered by %s', 'masar-client-portal' ),
				esc_html( Masar\Helpers::platform_name() )
			);
			?>
		</p>
	<?php endif; ?>
	<?php $platform_logo = Masar\Helpers::platform_logo_url(); ?>
	<?php if ( $platform_logo ) : ?>
		<p class="masar-platform-logo"><img src="<?php echo esc_url( $platform_logo ); ?>" alt="<?php echo esc_attr( Masar\Helpers::platform_name() ); ?>" loading="lazy"></p>
	<?php endif; ?>
</footer>

<?php Masar\Portal\Assets::print_scripts( $chart_data ); ?>
</body>
</html>
<?php
} )( $data, $chart_data );

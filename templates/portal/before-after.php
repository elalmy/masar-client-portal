<?php
/**
 * Read-only before/after share page.
 *
 * @package Masar
 *
 * @var array $client Client row.
 * @var array $link   Share link row.
 * @var array $wins   Monthly wins.
 * @var string $lang  Language code.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $client, $link, $wins, $lang ) {

$dir         = 'ar' === $lang ? 'rtl' : 'ltr';
$theme_slug  = Masar\Portal_Themes::for_client( $client );
$brand       = Masar\Portal_Themes::brand( $client );
$logo        = '';
$show_abs    = ! isset( $link['show_absolute'] ) || ! empty( $link['show_absolute'] );
if ( ! empty( $client['logo_attachment_id'] ) ) {
	$logo = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'medium' );
}
$monogram = Masar\Helpers::monogram( $client['name'] );
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="<?php echo esc_attr( $brand['primary'] ); ?>">
<title><?php echo esc_html( $client['name'] ); ?> — <?php esc_html_e( 'Before and after', 'masar-client-portal' ); ?></title>
<?php Masar\Portal\Assets::print_styles( $client ); ?>
</head>
<body class="masar-portal masar-share masar-theme-<?php echo esc_attr( $theme_slug ); ?>">
<main class="masar-share-main" id="masar-main">
	<header class="masar-share-head">
		<?php if ( $logo ) : ?>
			<img class="masar-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $client['name'] ); ?>">
		<?php else : ?>
			<span class="masar-monogram" aria-hidden="true"><?php echo esc_html( $monogram ); ?></span>
		<?php endif; ?>
		<div>
			<h1><?php echo esc_html( $client['name'] ); ?></h1>
			<p><?php esc_html_e( 'Before and after', 'masar-client-portal' ); ?></p>
		</div>
	</header>

	<?php \Masar\Portal\Assets::the_markup( Masar\Monthly_Wins::card( $wins, $show_abs ) ); ?>

	<p class="masar-share-foot description">
		<?php esc_html_e( 'This page is read only and is not indexed. The link can be revoked at any time.', 'masar-client-portal' ); ?>
	</p>
	<?php $share_logo = Masar\Helpers::platform_logo_url(); ?>
	<?php if ( $share_logo ) : ?>
		<p class="masar-share-credit description"><img src="<?php echo esc_url( $share_logo ); ?>" alt="" loading="lazy"></p>
	<?php endif; ?>
	<?php if ( Masar\Settings::get( 'portal_credit' ) ) : ?>
		<p class="masar-share-credit description">
			<?php
			printf(
				/* translators: %s: platform name. */
				esc_html__( 'Powered by %s', 'masar-client-portal' ),
				esc_html( Masar\Helpers::platform_name() )
			);
			?>
		</p>
	<?php endif; ?>
</main>
</body>
</html>
<?php
} )( $client, $link, $wins, $lang );

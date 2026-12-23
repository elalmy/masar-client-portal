<?php
/**
 * Password gate.
 *
 * @package Masar
 *
 * @var array $data Gate data.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $data ) {

$client = $data['client'];
$link   = $data['link'];
$lang   = ( 'en' === $client['portal_language'] ) ? 'en' : 'ar';
$dir    = 'ar' === $lang ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $client['name'] ); ?> — <?php esc_html_e( 'Protected portal', 'masar-client-portal' ); ?></title>
<?php Masar\Portal\Assets::print_styles( $client ); ?>
</head>
<body class="masar-portal masar-gate masar-theme-<?php echo esc_attr( Masar\Portal_Themes::for_client( $client ) ); ?>">
<main class="masar-gate-box">
	<?php if ( ! empty( $client['logo_attachment_id'] ) ) : ?>
		<?php $masar_logo = wp_get_attachment_image_url( (int) $client['logo_attachment_id'], 'medium' ); ?>
		<?php if ( $masar_logo ) : ?>
			<img class="masar-logo" src="<?php echo esc_url( $masar_logo ); ?>" alt="<?php echo esc_attr( $client['name'] ); ?>">
		<?php endif; ?>
	<?php endif; ?>
	<h1><?php echo esc_html( $client['name'] ); ?></h1>
	<p class="masar-muted"><?php esc_html_e( 'This portal is protected. Enter the password you received.', 'masar-client-portal' ); ?></p>
	<?php if ( ! empty( $data['error'] ) ) : ?>
		<p class="masar-error" role="alert"><?php echo esc_html( $data['error'] ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( Masar\Helpers::portal_url( $link['token'] ) ); ?>">
		<?php wp_nonce_field( 'masar_portal_pw_' . (int) $link['id'] ); ?>
		<label for="masar-password"><?php esc_html_e( 'Password', 'masar-client-portal' ); ?></label>
		<input type="password" id="masar-password" name="masar_password" autocomplete="current-password" required <?php echo ! empty( $data['blocked'] ) ? 'disabled' : ''; ?>>
		<button type="submit" name="masar_password_submit" value="1" class="masar-button" <?php echo ! empty( $data['blocked'] ) ? 'disabled' : ''; ?>>
			<?php esc_html_e( 'Open portal', 'masar-client-portal' ); ?>
		</button>
	</form>
</main>
</body>
</html>
<?php
} )( $data );

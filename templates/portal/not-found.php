<?php
/**
 * Generic 404 for invalid portal links.
 *
 * @package Masar
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?php esc_html_e( 'Page not found', 'masar-client-portal' ); ?></title>
</head>
<body style="font-family:system-ui,-apple-system,'Segoe UI',sans-serif;padding:3rem;text-align:center;color:#334155;">
	<h1 style="font-size:1.5rem;"><?php esc_html_e( 'Page not found', 'masar-client-portal' ); ?></h1>
	<p><?php esc_html_e( 'This link is not available. Please ask your account manager for a new one.', 'masar-client-portal' ); ?></p>
</body>
</html>

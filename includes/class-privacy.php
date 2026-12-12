<?php
/**
 * Privacy tools.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Clients;
use Masar\Models\Nps;

defined( 'ABSPATH' ) || exit;

/**
 * Registers exporters, erasers and suggested policy text.
 */
final class Privacy {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'Masar – Client Portal stores the client name, contact name, contact email, project plans, tasks, KPIs and monthly reports you enter. The client portal records a salted hash of the visitor IP address and the browser user agent for each view; the raw IP address is never stored.', 'masar-client-portal' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If you configure a Telegram bot, messages you send to the bot are processed by Telegram according to their privacy policy, and the bot replies are stored in your WordPress database. No data is sent anywhere else.', 'masar-client-portal' ) . '</p>';
		wp_add_privacy_policy_content( 'Masar – Client Portal', $content );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['masar-client-portal'] = array(
			'exporter_friendly_name' => __( 'Masar – Client Portal', 'masar-client-portal' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['masar-client-portal'] = array(
			'eraser_friendly_name' => __( 'Masar – Client Portal', 'masar-client-portal' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export client contact data and feedback for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$email = sanitize_email( $email );
		$items = array();

		foreach ( Clients::all() as $client ) {
			if ( ! $email || strtolower( $client['contact_email'] ) !== strtolower( $email ) ) {
				continue;
			}
			$items[] = array(
				'group_id'    => 'masar-client',
				'group_label' => __( 'Client records', 'masar-client-portal' ),
				'item_id'     => 'masar-client-' . (int) $client['id'],
				'data'        => array(
					array(
						'name'  => __( 'Client', 'masar-client-portal' ),
						'value' => $client['name'],
					),
					array(
						'name'  => __( 'Contact name', 'masar-client-portal' ),
						'value' => $client['contact_name'],
					),
					array(
						'name'  => __( 'Contact email', 'masar-client-portal' ),
						'value' => $client['contact_email'],
					),
					array(
						'name'  => __( 'Currency', 'masar-client-portal' ),
						'value' => $client['currency'],
					),
				),
			);

			foreach ( Nps::for_client( (int) $client['id'] ) as $score ) {
				$items[] = array(
					'group_id'    => 'masar-feedback',
					'group_label' => __( 'Portal feedback', 'masar-client-portal' ),
					'item_id'     => 'masar-nps-' . (int) $score['id'],
					'data'        => array(
						array(
							'name'  => __( 'Month', 'masar-client-portal' ),
							'value' => Helpers::period_label( $score['period'] ),
						),
						array(
							'name'  => __( 'Score', 'masar-client-portal' ),
							'value' => (string) (int) $score['score'],
						),
						array(
							'name'  => __( 'Comment', 'masar-client-portal' ),
							'value' => $score['comment'],
						),
					),
				);
			}
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase client contact data and feedback for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$email    = sanitize_email( $email );
		$removed  = false;
		$retained = array();

		foreach ( Clients::all() as $client ) {
			if ( ! $email || strtolower( $client['contact_email'] ) !== strtolower( $email ) ) {
				continue;
			}
			Clients::update(
				(int) $client['id'],
				array(
					'contact_name'        => '',
					'contact_email'       => '',
					'notify_client_email' => 0,
				)
			);
			$removed = true;

			foreach ( Nps::for_client( (int) $client['id'] ) as $score ) {
				Nps::update( (int) $score['id'], array( 'comment' => '' ) );
				$removed = true;
			}
		}

		$retained[] = __( 'Project plans, tasks and reports are kept because they are the work record for the account.', 'masar-client-portal' );

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $retained,
			'done'           => true,
		);
	}
}

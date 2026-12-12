<?php
/**
 * Telegram bot: private chats only, pairing limits, confirmations, webhook dedupe.
 *
 * No request leaves the test: every Bot API call is captured.
 *
 * @package Masar
 */

use Masar\Models\Access_Links;
use Masar\Models\Tg_Users;
use Masar\Telegram\Bot;
use Masar\Telegram\Setup;

/**
 * Telegram tests.
 */
class Test_Masar_Telegram extends Masar_Test_Case {

	const CHAT = 555001;

	/**
	 * Captured Bot API calls: method => list of payloads.
	 *
	 * @var array
	 */
	private $calls = array();

	public function set_up() {
		parent::set_up();
		update_option( Setup::OPT_TOKEN, Setup::encrypt( '123456:TEST-TOKEN' ) );
		update_option( Setup::OPT_SECRET, 'test-secret' );
		add_filter( 'pre_http_request', array( $this, 'capture' ), 10, 3 );
		add_filter( 'masar_telegram_defer', '__return_false' );
		$this->calls = array();
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'capture' ), 10 );
		remove_filter( 'masar_telegram_defer', '__return_false' );
		parent::tear_down();
	}

	/**
	 * Record a Bot API call instead of sending it.
	 *
	 * @param mixed  $pre  Short circuit value.
	 * @param array  $args Request args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function capture( $pre, $args, $url ) {
		if ( false === strpos( $url, 'api.telegram.org' ) ) {
			return $pre;
		}
		$method                   = substr( $url, strrpos( $url, '/' ) + 1 );
		$this->calls[ $method ][] = json_decode( (string) $args['body'], true );
		return array(
			'headers'  => array(),
			'body'     => '{"ok":true,"result":{}}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Texts sent with sendMessage.
	 *
	 * @return string[]
	 */
	private function sent_texts() {
		return isset( $this->calls['sendMessage'] ) ? wp_list_pluck( $this->calls['sendMessage'], 'text' ) : array();
	}

	/**
	 * A message update.
	 *
	 * @param string $text Text.
	 * @param string $type Chat type.
	 * @return array
	 */
	private function message( $text, $type = 'private' ) {
		return array(
			'update_id' => wp_rand( 1, 1000000 ),
			'message'   => array(
				'message_id' => 1,
				'chat'       => array(
					'id'   => self::CHAT,
					'type' => $type,
				),
				'from'       => array(
					'id'            => self::CHAT,
					'language_code' => 'en',
				),
				'text'       => $text,
			),
		);
	}

	/**
	 * A callback query update.
	 *
	 * @param string $data Callback data.
	 * @return array
	 */
	private function tap( $data ) {
		return array(
			'callback_query' => array(
				'id'      => 'cb1',
				'data'    => $data,
				'message' => array(
					'message_id' => 2,
					'chat'       => array(
						'id'   => self::CHAT,
						'type' => 'private',
					),
				),
			),
		);
	}

	/**
	 * Link the team member to the test chat with client A active.
	 *
	 * @return void
	 */
	private function link_member() {
		Tg_Users::link( $this->member, self::CHAT, 'member' );
		Tg_Users::set_active( self::CHAT, $this->a['client'], $this->a['project'] );
	}

	public function test_group_chat_is_ignored_even_when_linked() {
		$this->link_member();
		Bot::handle_update( $this->message( '/clients', 'group' ) );
		$this->assertEmpty( $this->calls );
	}

	public function test_unlinked_chat_gets_one_refusal_then_silence() {
		Bot::handle_update( $this->message( '/today' ) );
		Bot::handle_update( $this->message( '/today' ) );
		$this->assertCount( 1, $this->sent_texts() );
	}

	public function test_pairing_code_tries_are_limited() {
		for ( $i = 0; $i < 6; $i++ ) {
			Bot::handle_update( $this->message( '/start WRONG' . $i ) );
		}
		$texts = $this->sent_texts();
		$this->assertCount( 6, $texts );
		$this->assertStringContainsString( 'Too many attempts', end( $texts ) );
	}

	public function test_valid_pairing_code_links_the_chat() {
		$code = Setup::create_link_code( $this->member );
		$this->assertIsString( $code );
		Bot::handle_update( $this->message( '/start ' . $code ) );
		$this->assertSame( $this->member, (int) Tg_Users::by_chat( self::CHAT )['wp_user_id'] );
	}

	public function test_revoke_asks_before_acting() {
		$this->link_member();

		Bot::handle_update( $this->tap( 'l:v:' . $this->a['link'] ) );
		$this->assertEmpty( Access_Links::get( $this->a['link'] )['revoked_at'], 'The first tap must only ask.' );

		$keyboard = end( $this->calls['sendMessage'] )['reply_markup']['inline_keyboard'];
		$this->assertSame( 'l:V:' . $this->a['link'], $keyboard[0][0]['callback_data'] );

		Bot::handle_update( $this->tap( 'l:V:' . $this->a['link'] ) );
		$this->assertNotEmpty( Access_Links::get( $this->a['link'] )['revoked_at'] );
	}

	public function test_regenerate_asks_before_acting() {
		$this->link_member();
		$token = Access_Links::get( $this->a['link'] )['token'];

		Bot::handle_update( $this->tap( 'l:r:' . $this->a['link'] ) );
		$this->assertSame( $token, Access_Links::get( $this->a['link'] )['token'] );

		Bot::handle_update( $this->tap( 'l:R:' . $this->a['link'] ) );
		$this->assertNotSame( $token, Access_Links::get( $this->a['link'] )['token'] );
	}

	public function test_bot_cannot_touch_link_of_unassigned_client() {
		$this->link_member();
		Bot::handle_update( $this->tap( 'l:V:' . $this->b['link'] ) );
		$this->assertEmpty( Access_Links::get( $this->b['link'] )['revoked_at'] );
	}

	public function test_webhook_processes_a_redelivered_update_once() {
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$update              = $this->message( '/today' );
		$update['update_id'] = 900001;

		$before = did_action( 'masar_telegram_action' );
		for ( $i = 0; $i < 2; $i++ ) {
			$request = new WP_REST_Request( 'POST', '/masar/v1/telegram' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_header( 'X-Telegram-Bot-Api-Secret-Token', 'test-secret' );
			$request->set_body( wp_json_encode( $update ) );
			$this->assertSame( 200, rest_do_request( $request )->get_status() );
		}
		$this->assertSame( 1, did_action( 'masar_telegram_action' ) - $before );

		$wp_rest_server = null;
	}

	public function test_webhook_rejects_a_wrong_secret() {
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$request = new WP_REST_Request( 'POST', '/masar/v1/telegram' );
		$request->set_header( 'X-Telegram-Bot-Api-Secret-Token', 'wrong' );
		$request->set_body( wp_json_encode( $this->message( '/today' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		$wp_rest_server = null;
	}
}

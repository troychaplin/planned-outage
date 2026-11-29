<?php
/**
 * Tests for Pobt_Bots.
 *
 * @package Planned_Outage
 */

/**
 * Bot verifier with canned DNS answers.
 */
class Pobt_Bots_Fake_DNS extends Pobt_Bots {

	/**
	 * Reverse DNS answers: IP => hostname.
	 *
	 * @var array<string, string>
	 */
	public $ptr = array();

	/**
	 * Forward DNS answers: hostname => IPs.
	 *
	 * @var array<string, string[]>
	 */
	public $a = array();

	/**
	 * Canned reverse lookup.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	protected function reverse_lookup( $ip ) {
		return isset( $this->ptr[ $ip ] ) ? $this->ptr[ $ip ] : $ip;
	}

	/**
	 * Canned forward lookup.
	 *
	 * @param string $host Hostname.
	 * @return string[]
	 */
	protected function forward_lookup( $host ) {
		return isset( $this->a[ $host ] ) ? $this->a[ $host ] : array();
	}
}

/**
 * Forward-confirmed reverse DNS verification.
 */
class BotsTest extends WP_UnitTestCase {

	const GOOGLE_UA = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

	public function tear_down() {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	/**
	 * Builds a verifier for a request from $ip with $user_agent.
	 *
	 * @param string $ip         Client IP.
	 * @param string $user_agent User agent.
	 * @return Pobt_Bots_Fake_DNS
	 */
	private function request( $ip, $user_agent ) {
		$_SERVER['REMOTE_ADDR']     = $ip;
		$_SERVER['HTTP_USER_AGENT'] = $user_agent;
		delete_transient( 'pobt_bot_' . md5( $ip ) );
		return new Pobt_Bots_Fake_DNS();
	}

	public function test_genuine_googlebot_is_verified() {
		$bots      = $this->request( '66.249.66.1', self::GOOGLE_UA );
		$bots->ptr = array( '66.249.66.1' => 'crawl-66-249-66-1.googlebot.com' );
		$bots->a   = array( 'crawl-66-249-66-1.googlebot.com' => array( '66.249.66.1' ) );

		$this->assertTrue( $bots->is_verified_bot() );
	}

	public function test_spoofed_user_agent_is_rejected() {
		$bots = $this->request( '203.0.113.9', self::GOOGLE_UA );

		$this->assertFalse( $bots->is_verified_bot() );
	}

	public function test_hostname_on_wrong_domain_is_rejected() {
		$bots      = $this->request( '203.0.113.9', self::GOOGLE_UA );
		$bots->ptr = array( '203.0.113.9' => 'googlebot.com.attacker.example' );
		$bots->a   = array( 'googlebot.com.attacker.example' => array( '203.0.113.9' ) );

		$this->assertFalse( $bots->is_verified_bot() );
	}

	public function test_forged_ptr_without_matching_forward_record_is_rejected() {
		$bots      = $this->request( '203.0.113.9', self::GOOGLE_UA );
		$bots->ptr = array( '203.0.113.9' => 'crawl-1.googlebot.com' );
		$bots->a   = array( 'crawl-1.googlebot.com' => array( '66.249.66.1' ) );

		$this->assertFalse( $bots->is_verified_bot() );
	}

	public function test_ipv6_addresses_compare_by_value() {
		$bots      = $this->request( '2001:4860:4801:10::1', self::GOOGLE_UA );
		$bots->ptr = array( '2001:4860:4801:10::1' => 'crawl.googlebot.com' );
		$bots->a   = array( 'crawl.googlebot.com' => array( '2001:4860:4801:0010:0000:0000:0000:0001' ) );

		$this->assertTrue( $bots->is_verified_bot() );
	}

	public function test_non_bot_user_agent_skips_dns() {
		$bots      = $this->request( '66.249.66.1', 'Mozilla/5.0 (Macintosh)' );
		$bots->ptr = array( '66.249.66.1' => 'crawl.googlebot.com' );
		$bots->a   = array( 'crawl.googlebot.com' => array( '66.249.66.1' ) );

		$this->assertFalse( $bots->is_verified_bot() );
	}

	public function test_result_is_cached_per_ip() {
		$bots      = $this->request( '66.249.66.1', self::GOOGLE_UA );
		$bots->ptr = array( '66.249.66.1' => 'crawl.googlebot.com' );
		$bots->a   = array( 'crawl.googlebot.com' => array( '66.249.66.1' ) );
		$bots->is_verified_bot();

		// A new request from the same IP with DNS now failing still uses the cached answer.
		$cached = new Pobt_Bots_Fake_DNS();
		$this->assertTrue( $cached->is_verified_bot() );
		$this->assertSame( 'yes', get_transient( 'pobt_bot_' . md5( '66.249.66.1' ) ) );
	}

	public function test_client_ip_filter() {
		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
		$filter                 = static function () {
			return '66.249.66.1';
		};
		add_filter( 'pobt_client_ip', $filter );

		$this->assertSame( '66.249.66.1', ( new Pobt_Bots() )->get_client_ip() );

		remove_filter( 'pobt_client_ip', $filter );
	}
}

<?php
/**
 * Search engine crawler verification.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verifies search engine crawlers by forward-confirmed reverse DNS, so a
 * spoofed User-Agent header alone cannot bypass maintenance mode.
 */
class Pobt_Bots {

	/**
	 * How long a verification result is cached per IP.
	 */
	const CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Memoized result for the current request.
	 *
	 * @var bool|null
	 */
	private $verified = null;

	/**
	 * Crawler User-Agent tokens mapped to the hostname suffixes their
	 * operators publish for reverse DNS verification.
	 *
	 * @return array<string, string[]>
	 */
	public function get_bots() {
		$bots = array(
			'googlebot'   => array( '.googlebot.com', '.google.com', '.googleusercontent.com' ),
			'bingbot'     => array( '.search.msn.com' ),
			'applebot'    => array( '.applebot.apple.com' ),
			'yandex'      => array( '.yandex.ru', '.yandex.net', '.yandex.com' ),
			'baiduspider' => array( '.baidu.com', '.baidu.jp' ),
		);

		/**
		 * Filters the verifiable crawlers.
		 *
		 * @param array<string, string[]> $bots Lowercase User-Agent token => allowed rDNS hostname suffixes.
		 */
		return (array) apply_filters( 'pobt_search_engine_bots', $bots );
	}

	/**
	 * Returns the client IP address.
	 *
	 * @return string Valid IP address, or empty string.
	 */
	public function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client IP used for crawler verification.
		 *
		 * Sites behind a reverse proxy or CDN should return the real visitor
		 * IP from a trusted header here.
		 *
		 * @param string $ip IP address from REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'pobt_client_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether the current request comes from a verified search engine crawler.
	 *
	 * @return bool
	 */
	public function is_verified_bot() {
		if ( null !== $this->verified ) {
			return $this->verified;
		}

		$this->verified = false;

		$suffixes = $this->match_user_agent();
		if ( ! $suffixes ) {
			return false;
		}

		$ip = $this->get_client_ip();
		if ( '' === $ip ) {
			return false;
		}

		$cache_key = 'pobt_bot_' . md5( $ip );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			$this->verified = ( 'yes' === $cached );
			return $this->verified;
		}

		$this->verified = $this->verify_ip( $ip, $suffixes );
		set_transient( $cache_key, $this->verified ? 'yes' : 'no', self::CACHE_TTL );

		return $this->verified;
	}

	/**
	 * Returns the allowed hostname suffixes for the claimed crawler, if any.
	 *
	 * @return string[]
	 */
	private function match_user_agent() {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return array();
		}

		$user_agent = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) );

		foreach ( $this->get_bots() as $token => $suffixes ) {
			if ( false !== strpos( $user_agent, strtolower( $token ) ) ) {
				return (array) $suffixes;
			}
		}

		return array();
	}

	/**
	 * Forward-confirmed reverse DNS check.
	 *
	 * @param string   $ip       Client IP.
	 * @param string[] $suffixes Allowed hostname suffixes.
	 * @return bool
	 */
	public function verify_ip( $ip, array $suffixes ) {
		$host = strtolower( (string) $this->reverse_lookup( $ip ) );

		if ( '' === $host || $host === $ip ) {
			return false;
		}

		$matches = false;
		foreach ( $suffixes as $suffix ) {
			$suffix = strtolower( $suffix );
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				$matches = true;
				break;
			}
		}

		if ( ! $matches ) {
			return false;
		}

		// Compare packed addresses so IPv6 notation differences don't matter.
		$packed = inet_pton( $ip );
		foreach ( $this->forward_lookup( $host ) as $resolved ) {
			if ( false !== $packed && inet_pton( $resolved ) === $packed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Reverse DNS lookup. Separate method so tests can stub it.
	 *
	 * @param string $ip IP address.
	 * @return string Hostname, or the IP / empty string on failure.
	 */
	protected function reverse_lookup( $ip ) {
		$host = function_exists( 'gethostbyaddr' ) ? gethostbyaddr( $ip ) : false;
		return false === $host ? '' : $host;
	}

	/**
	 * Forward DNS lookup (A and AAAA). Separate method so tests can stub it.
	 *
	 * @param string $host Hostname.
	 * @return string[] IP addresses.
	 */
	protected function forward_lookup( $host ) {
		$ips = array();

		if ( function_exists( 'dns_get_record' ) ) {
			$records = dns_get_record( $host, DNS_A | DNS_AAAA );
			foreach ( (array) $records as $record ) {
				if ( isset( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				} elseif ( isset( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		if ( empty( $ips ) && function_exists( 'gethostbynamel' ) ) {
			$ips = (array) gethostbynamel( $host );
		}

		return array_values( array_filter( $ips ) );
	}
}

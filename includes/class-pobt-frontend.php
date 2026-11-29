<?php
/**
 * Front-end maintenance handling.
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves the maintenance template with a 503 on every front-end URL, handles
 * the bypass link, and locks down REST, feeds and sitemaps in pre-launch.
 */
class Pobt_Frontend {

	/**
	 * Cookie and query-arg name for the bypass link.
	 */
	const BYPASS_PARAM = 'pobt_bypass';

	/**
	 * Settings model.
	 *
	 * @var Pobt_Settings
	 */
	private $settings;

	/**
	 * Bot verifier.
	 *
	 * @var Pobt_Bots
	 */
	private $bots;

	/**
	 * Memoized visitor_is_exempt() results, keyed by user ID.
	 *
	 * @var array<int, bool>
	 */
	private $exempt = array();

	/**
	 * Constructor.
	 *
	 * @param Pobt_Settings $settings Settings model.
	 * @param Pobt_Bots     $bots     Bot verifier.
	 */
	public function __construct( Pobt_Settings $settings, Pobt_Bots $bots ) {
		$this->settings = $settings;
		$this->bots     = $bots;
	}

	/**
	 * Registers front-end hooks.
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'handle_bypass_link' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_disable_canonical_redirect' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_block_feed' ), 1 );
		add_filter( 'template_include', array( $this, 'maybe_show_maintenance' ), 99 );
		add_filter( 'rest_pre_dispatch', array( $this, 'maybe_block_rest' ), 10, 3 );
		add_filter( 'wp_sitemaps_enabled', array( $this, 'filter_sitemaps_enabled' ) );
	}

	/**
	 * Whether the current visitor sees the real site during maintenance.
	 *
	 * @return bool
	 */
	private function visitor_is_exempt() {
		$user_id = get_current_user_id();

		if ( ! isset( $this->exempt[ $user_id ] ) ) {
			$this->exempt[ $user_id ] = $user_id > 0
				|| $this->has_bypass_cookie()
				|| ( get_option( 'pobt_allow_bots', false ) && $this->bots->is_verified_bot() );
		}

		return $this->exempt[ $user_id ];
	}

	/**
	 * Whether pre-launch lockdown applies to the current request.
	 *
	 * @return bool
	 */
	private function prelaunch_lockdown_applies() {
		return $this->settings->is_prelaunch() && ! $this->visitor_is_exempt();
	}

	/**
	 * Returns the bypass key when the bypass link feature is on.
	 *
	 * @return string
	 */
	private function get_bypass_key() {
		if ( ! get_option( 'pobt_bypass_enabled', false ) ) {
			return '';
		}
		return (string) get_option( 'pobt_bypass_key', '' );
	}

	/**
	 * Whether the visitor holds a valid bypass cookie.
	 *
	 * @return bool
	 */
	private function has_bypass_cookie() {
		$key = $this->get_bypass_key();

		if ( '' === $key || empty( $_COOKIE[ self::BYPASS_PARAM ] ) ) {
			return false;
		}

		return hash_equals( $key, sanitize_text_field( wp_unslash( $_COOKIE[ self::BYPASS_PARAM ] ) ) );
	}

	/**
	 * Exchanges a valid ?pobt_bypass= token for a cookie, then redirects to
	 * the same URL without the token so it does not leak via Referer headers,
	 * analytics or browser history.
	 */
	public function handle_bypass_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public bypass token, not a form submission.
		if ( ! isset( $_GET[ self::BYPASS_PARAM ] ) ) {
			return;
		}

		$key = $this->get_bypass_key();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public bypass token, not a form submission.
		$token = sanitize_text_field( wp_unslash( $_GET[ self::BYPASS_PARAM ] ) );

		if ( '' !== $key && hash_equals( $key, $token ) ) {
			setcookie(
				self::BYPASS_PARAM,
				$key,
				array(
					'expires'  => time() + 12 * HOUR_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		nocache_headers();
		wp_safe_redirect( remove_query_arg( self::BYPASS_PARAM ) );
		exit;
	}

	/**
	 * Skips canonical redirects for visitors who will see the maintenance page,
	 * so every URL answers with the 503 directly and ?p=123 style URLs don't
	 * reveal post slugs.
	 */
	public function maybe_disable_canonical_redirect() {
		if ( $this->settings->is_active() && ! $this->visitor_is_exempt() ) {
			remove_action( 'template_redirect', 'redirect_canonical' );
		}
	}

	/**
	 * Returns a 503 for feeds in pre-launch mode.
	 */
	public function maybe_block_feed() {
		if ( ! is_feed() || ! $this->prelaunch_lockdown_applies() ) {
			return;
		}

		$this->send_maintenance_headers();
		wp_die(
			esc_html__( 'This site is not available yet.', 'planned-outage' ),
			esc_html__( 'Maintenance', 'planned-outage' ),
			array( 'response' => 503 )
		);
	}

	/**
	 * Blocks anonymous REST API requests in pre-launch mode.
	 *
	 * Runs after authentication, so logged-in users (cookie + nonce,
	 * application passwords) are unaffected.
	 *
	 * @param mixed           $result  Response to replace the requested one with.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function maybe_block_rest( $result, $server, $request ) {
		if ( null !== $result || ! $this->prelaunch_lockdown_applies() ) {
			return $result;
		}

		/**
		 * Filters REST route prefixes that stay public during pre-launch.
		 *
		 * @param string[] $routes Route prefixes, e.g. '/my-plugin/v1/public'.
		 */
		$allowed = (array) apply_filters( 'pobt_prelaunch_rest_allowed_routes', array() );
		$route   = $request->get_route();

		foreach ( $allowed as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $route, $prefix ) ) {
				return $result;
			}
		}

		return new WP_Error(
			'pobt_prelaunch',
			__( 'This site is not available yet.', 'planned-outage' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Disables core sitemaps in pre-launch mode.
	 *
	 * @param bool $enabled Whether sitemaps are enabled.
	 * @return bool
	 */
	public function filter_sitemaps_enabled( $enabled ) {
		return $enabled && ! $this->prelaunch_lockdown_applies();
	}

	/**
	 * Sends the 503 + Retry-After headers.
	 */
	private function send_maintenance_headers() {
		nocache_headers();
		status_header( 503 );

		$retry_after = $this->settings->current_retry_after();
		if ( $retry_after > 0 && ! headers_sent() ) {
			header( 'Retry-After: ' . $retry_after );
		}
	}

	/**
	 * Swaps in the maintenance template for non-exempt visitors.
	 *
	 * The maintenance template is served on the requested URL itself — no
	 * redirect — so search engines see a 503 for every URL rather than a
	 * redirect to the homepage.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	public function maybe_show_maintenance( $template ) {
		if ( ! $this->settings->is_active() ) {
			return $template;
		}

		if ( $this->visitor_is_exempt() ) {
			nocache_headers();
			return $template;
		}

		// Resolves the highest-priority maintenance template (Site Editor,
		// theme file, then the plugin default) and sets the block template globals.
		$canvas = locate_block_template( '', 'maintenance', array( 'maintenance' ) );

		if ( ! $canvas ) {
			return $template;
		}

		$this->send_maintenance_headers();

		// Stop get_the_block_template_html() from entering the singular post
		// loop for the originally requested object.
		global $wp_query;
		$wp_query->is_singular   = false;
		$wp_query->is_page       = false;
		$wp_query->is_single     = false;
		$wp_query->is_home       = false;
		$wp_query->is_front_page = false;
		$wp_query->is_archive    = false;
		$wp_query->is_404        = false;

		add_filter( 'document_title_parts', array( $this, 'filter_title' ) );

		return $canvas;
	}

	/**
	 * Titles the maintenance page.
	 *
	 * @param array $parts Document title parts.
	 * @return array
	 */
	public function filter_title( $parts ) {
		unset( $parts );
		return array(
			'title' => __( 'Maintenance', 'planned-outage' ),
			'site'  => get_bloginfo( 'name', 'display' ),
		);
	}
}

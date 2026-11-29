<?php
/**
 * Tests for Pobt_Frontend.
 *
 * @package Planned_Outage
 */

/**
 * Template swapping and pre-launch lockdown.
 */
class FrontendTest extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Creates shared fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
		$factory->post->create( array( 'post_status' => 'publish' ) );
	}

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		foreach ( Pobt_Settings::ALL_OPTIONS as $option ) {
			if ( 'pobt_db_version' !== $option ) {
				delete_option( $option );
			}
		}
		parent::tear_down();
	}

	/**
	 * A fresh front-end handler (no memoized state between tests).
	 *
	 * @return Pobt_Frontend
	 */
	private function frontend() {
		return new Pobt_Frontend( Pobt_Plugin::settings(), new Pobt_Bots() );
	}

	/**
	 * Turns maintenance on.
	 *
	 * @param int $retry_after Expected duration; 0 = pre-launch.
	 */
	private function enable( $retry_after = 3600 ) {
		Pobt_Plugin::settings()->save(
			array(
				'mode'        => 'enabled',
				'retry_after' => $retry_after,
			)
		);
	}

	public function test_inactive_maintenance_leaves_template_alone() {
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'original.php', $this->frontend()->maybe_show_maintenance( 'original.php' ) );
	}

	public function test_logged_out_visitor_gets_maintenance_canvas_on_any_url() {
		$this->enable();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $post_id ) );

		$template = $this->frontend()->maybe_show_maintenance( 'single.php' );

		$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', $template );
		$this->assertStringContainsString( 'maintenance', $GLOBALS['_wp_current_template_id'] );
		$this->assertFalse( is_singular(), 'The singular loop must not render the requested post.' );
	}

	public function test_logged_in_user_sees_the_real_site() {
		$this->enable();
		wp_set_current_user( self::$admin_id );
		$this->go_to( home_url( '/' ) );

		$this->assertSame( 'index.php', $this->frontend()->maybe_show_maintenance( 'index.php' ) );
	}

	public function test_canonical_redirects_are_skipped_for_maintenance_visitors() {
		$this->enable();
		add_action( 'template_redirect', 'redirect_canonical' );

		$this->frontend()->maybe_disable_canonical_redirect();

		$this->assertFalse( has_action( 'template_redirect', 'redirect_canonical' ) );
	}

	public function test_prelaunch_blocks_anonymous_rest_requests() {
		$this->enable( 0 );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'pobt_prelaunch', $response->as_error()->get_error_code() );
	}

	public function test_prelaunch_rest_allows_logged_in_users() {
		$this->enable( 0 );
		wp_set_current_user( self::$admin_id );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_regular_maintenance_leaves_rest_open() {
		$this->enable( 3600 );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_prelaunch_rest_allowlist_filter() {
		$this->enable( 0 );
		$allow = static function () {
			return array( '/wp/v2/posts' );
		};
		add_filter( 'pobt_prelaunch_rest_allowed_routes', $allow );

		$result = $this->frontend()->maybe_block_rest( null, rest_get_server(), new WP_REST_Request( 'GET', '/wp/v2/posts' ) );

		$this->assertNull( $result );
	}

	public function test_prelaunch_disables_sitemaps() {
		$this->enable( 0 );
		$this->assertFalse( $this->frontend()->filter_sitemaps_enabled( true ) );

		$this->enable( 3600 );
		$this->assertTrue( $this->frontend()->filter_sitemaps_enabled( true ) );
	}

	public function test_bypass_cookie_exempts_the_visitor() {
		$this->enable();
		update_option( 'pobt_bypass_enabled', true );
		$_COOKIE[ Pobt_Frontend::BYPASS_PARAM ] = get_option( 'pobt_bypass_key' );
		$this->go_to( home_url( '/' ) );

		$template = $this->frontend()->maybe_show_maintenance( 'index.php' );
		unset( $_COOKIE[ Pobt_Frontend::BYPASS_PARAM ] );

		$this->assertSame( 'index.php', $template );
	}

	public function test_wrong_bypass_cookie_is_ignored() {
		$this->enable();
		update_option( 'pobt_bypass_enabled', true );
		$_COOKIE[ Pobt_Frontend::BYPASS_PARAM ] = 'not-the-key';
		$this->go_to( home_url( '/' ) );

		$template = $this->frontend()->maybe_show_maintenance( 'index.php' );
		unset( $_COOKIE[ Pobt_Frontend::BYPASS_PARAM ] );

		$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', $template );
	}
}

<?php
/**
 * Tests that nothing the test addon does can be reached from the web.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Request;

/**
 * Settled before building, on issue 2: callers and the seed have no address on the web, WP-CLI
 * commands only (part b of the guard), and the test addon adds no way to sign in (question 2, B).
 *
 * Seen on a local site, where the test addon runs, in a request that is not WP-CLI.
 */
final class NoAddressOnTheWebTest extends CommittingTestCase {

	/**
	 * Hooks through which a request from the web, or a sign-in, would reach the test addon.
	 */
	private const WEB = array(
		'rest_api_init',
		'determine_current_user',
		'authenticate',
		'rest_authentication_errors',
		'auth_cookie_valid',
		'set_logged_in_cookie',
		'send_auth_cookies',
		'login_init',
		'login_form_login',
		'admin_menu',
		'network_admin_menu',
		'admin_init',
		'parse_request',
		'template_redirect',
		'init',
		'wp_loaded',
		'xmlrpc_methods',
	);

	/**
	 * Found once: what a request to a local site hooks.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $found = null;

	/**
	 * What a request to a local site, not from WP-CLI, found.
	 *
	 * @return array<string, mixed>
	 */
	private function found(): array {
		self::$found ??= Request::run( 'test-addon', '/', 'local', false );
		$this->assertTrue( self::$found['loaded'], 'The test addon loaded.' );
		$this->assertSame( 'local', self::$found['environment'] );
		return self::$found;
	}

	/**
	 * It adds no REST route.
	 */
	public function test_it_adds_no_route(): void {
		$this->assertSame( array(), $this->found()['routes'] );
	}

	/**
	 * It adds nothing to a hook a web request or a sign-in passes through.
	 */
	public function test_it_hooks_nothing_a_web_request_or_a_sign_in_passes_through(): void {
		$hooks = $this->found()['hooks'];

		$this->assertSame( array(), array_values( array_intersect( $hooks, self::WEB ) ) );
		foreach ( $hooks as $hook ) {
			$this->assertDoesNotMatchRegularExpression( '/^(wp_ajax_|admin_post_|load-|rest_)/', $hook );
		}
	}

	/**
	 * Without WP-CLI it adds no command, because there is none to add to.
	 */
	public function test_its_commands_exist_only_under_wp_cli(): void {
		$this->assertNull( $this->found()['commands'] );
		$this->assertContains( 'capstan-test', Request::run( 'test-addon', '/', 'local', true )['commands'] );
	}
}

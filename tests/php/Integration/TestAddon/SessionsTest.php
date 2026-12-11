<?php
/**
 * Tests for the sessions the test addon starts for each caller.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\TestAddon\Sessions;
use Capstan\Tests\Integration\TestCase;

/**
 * Settled before building, on issue 2, question 2, B: a real session. The test addon adds no way to
 * sign in. Its command prints, for each caller, the request headers of a real session: the
 * logged-in cookie and the REST nonce.
 */
final class SessionsTest extends TestCase {

	/**
	 * A caller's user.
	 *
	 * @var \WP_User
	 */
	private \WP_User $user;

	/**
	 * Makes the caller's user.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->user = new \WP_User( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_set_current_user( 0 );
	}

	/**
	 * Puts back the cookies and the current user.
	 */
	public function tear_down(): void {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The value of the logged-in cookie in the headers.
	 *
	 * @param array{Cookie: string, X-WP-Nonce: string} $headers The headers.
	 */
	private function cookie( array $headers ): string {
		$match = array();
		$this->assertSame( 1, preg_match( '/^' . preg_quote( LOGGED_IN_COOKIE, '/' ) . '=([^;]+)$/', $headers['Cookie'], $match ), 'The Cookie header is the logged-in cookie, and nothing else.' );
		return urldecode( (string) ( $match[1] ?? '' ) );
	}

	/**
	 * Sends a request in the session the headers carry, as WordPress reads it: the user comes from
	 * the cookie, and the nonce is checked against that user and session.
	 *
	 * @param string $cookie The cookie's value.
	 * @param string $nonce  The nonce.
	 * @return array{user: int, nonce: int|false}
	 */
	private function request_with( string $cookie, string $nonce ): array {
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		$user                        = (int) wp_validate_auth_cookie( '', 'logged_in' );
		wp_set_current_user( $user );
		return array(
			'user'  => $user,
			'nonce' => wp_verify_nonce( $nonce, 'wp_rest' ),
		);
	}

	/**
	 * The headers carry the logged-in cookie and the REST nonce, and nothing else.
	 */
	public function test_the_headers_are_the_cookie_and_the_rest_nonce(): void {
		$headers = Sessions::start( $this->user );

		$this->assertEqualsCanonicalizing( array( 'Cookie', 'X-WP-Nonce' ), array_keys( $headers ) );
		$this->assertNotSame( '', $headers['X-WP-Nonce'] );
	}

	/**
	 * WordPress takes the cookie for the caller, and the nonce for the caller in that session.
	 */
	public function test_wordpress_accepts_the_session_as_the_caller(): void {
		$headers = Sessions::start( $this->user );

		$seen = $this->request_with( $this->cookie( $headers ), $headers['X-WP-Nonce'] );

		$this->assertSame( $this->user->ID, $seen['user'] );
		$this->assertSame( 1, $seen['nonce'] );
	}

	/**
	 * The cookie is a real session, which WordPress keeps among the user's sessions.
	 */
	public function test_the_session_is_one_of_the_users_sessions(): void {
		$headers = Sessions::start( $this->user );

		$parts = wp_parse_auth_cookie( $this->cookie( $headers ), 'logged_in' );

		$this->assertIsArray( $parts );
		$this->assertTrue( \WP_Session_Tokens::get_instance( $this->user->ID )->verify( $parts['token'] ) );
		$this->assertGreaterThan( time(), (int) $parts['expiration'] );
	}

	/**
	 * The nonce belongs to the session in the cookie: with another session's cookie, it fails.
	 */
	public function test_the_nonce_belongs_to_its_own_session(): void {
		$one = Sessions::start( $this->user );
		$two = Sessions::start( $this->user );

		$seen = $this->request_with( $this->cookie( $two ), $one['X-WP-Nonce'] );

		$this->assertSame( $this->user->ID, $seen['user'] );
		$this->assertFalse( $seen['nonce'] );
	}

	/**
	 * Each caller's session is its own: the cookie names the caller it was started for.
	 */
	public function test_a_session_signs_in_only_its_own_caller(): void {
		$other = new \WP_User( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( $other->ID, $this->request_with( $this->cookie( Sessions::start( $other ) ), '' )['user'] );
		$this->assertSame( $this->user->ID, $this->request_with( $this->cookie( Sessions::start( $this->user ) ), '' )['user'] );
	}

	/**
	 * Starting a session changes nothing about who this request is.
	 */
	public function test_starting_a_session_does_not_sign_this_request_in(): void {
		Sessions::start( $this->user );

		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * Choice 10 of #22, follow-up 4 of its review (issue #23): a session lasts an hour. The cookie and
	 * the session WordPress keeps for it both end an hour after it was started, so headers that reach a
	 * log are no use for long, and a run of the contract tests does not outlive them.
	 */
	public function test_a_session_lasts_an_hour(): void {
		$before  = time();
		$headers = Sessions::start( $this->user );
		$after   = time();

		$parts = wp_parse_auth_cookie( $this->cookie( $headers ), 'logged_in' );
		$this->assertIsArray( $parts );
		$expiration = (int) $parts['expiration'];
		$this->assertGreaterThanOrEqual( $before + HOUR_IN_SECONDS, $expiration, 'The cookie lasts an hour.' );
		$this->assertLessThanOrEqual( $after + HOUR_IN_SECONDS, $expiration, 'The cookie lasts no more than an hour.' );

		$session = \WP_Session_Tokens::get_instance( $this->user->ID )->get( $parts['token'] );
		$this->assertIsArray( $session );
		$this->assertSame( $expiration, (int) $session['expiration'], 'The session WordPress keeps ends with the cookie.' );
	}
}

<?php
/**
 * Starts a real WordPress session for a caller.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon;

/**
 * Starts a real WordPress session for a caller, and gives the request headers that carry it.
 *
 * The test addon adds no way to sign in. In local mode a caller proves itself with the site's own
 * session, so a test sends what a signed-in browser sends: the logged-in cookie, and the nonce
 * WordPress's REST API asks for beside a cookie. WordPress checks both exactly as it does for a
 * person. The session is started here, where a person would have typed a password, and that is the
 * only step a test skips.
 */
final class Sessions {

	/**
	 * How long a session lasts, in seconds. A test run takes minutes.
	 */
	private const LIFETIME = 3600;

	/**
	 * Starts a session for a user and returns the headers of a request made in it.
	 *
	 * @param \WP_User $user The caller's WordPress user.
	 * @return array{Cookie: string, X-WP-Nonce: string}
	 */
	public static function start( \WP_User $user ): array {
		$expires = time() + self::LIFETIME;
		$token   = \WP_Session_Tokens::get_instance( $user->ID )->create( $expires );
		$cookie  = wp_generate_auth_cookie( $user->ID, $expires, 'logged_in', $token );

		/*
		 * WordPress makes a nonce for the current user and the session in the request's cookie. So
		 * for one call this request is given the caller's user and cookie, and both are put back.
		 */
		$user_before   = get_current_user_id();
		$cookie_before = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;

		wp_set_current_user( $user->ID );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		try {
			$nonce = wp_create_nonce( 'wp_rest' );
		} finally {
			if ( null === $cookie_before ) {
				unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
			} else {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie_before;
			}
			wp_set_current_user( $user_before );
		}

		return array(
			// A browser sends the value as WordPress set it, which is URL-encoded.
			'Cookie'     => LOGGED_IN_COOKIE . '=' . rawurlencode( $cookie ),
			'X-WP-Nonce' => $nonce,
		);
	}
}

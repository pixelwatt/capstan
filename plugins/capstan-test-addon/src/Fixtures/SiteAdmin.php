<?php
/**
 * The caller who is a site admin.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon\Fixtures;

/**
 * The caller who is a site admin: a WordPress administrator of this site.
 *
 * Its login is lowercase letters and numbers only, the only kind a network lets anyone register.
 *
 * On a network the user is an administrator of the one site, and not a super admin, so that a test
 * can tell what the site's own admin may do from what WordPress gives a super admin everywhere.
 */
final class SiteAdmin implements Fixture {

	public const NAME   = 'site_admin';
	private const LOGIN = 'capstantestsiteadmin';
	private const EMAIL = 'site-admin@example.org';

	/**
	 * Whether a user with the caller's login or address already exists, which the seed did not make.
	 */
	public function site_holds_records(): bool {
		return false !== get_user_by( 'login', self::LOGIN ) || false !== get_user_by( 'email', self::EMAIL );
	}

	/**
	 * Makes the WordPress user.
	 *
	 * Its password is random and is never shown or kept: a caller signs in with a session that the
	 * callers command starts, so there is no password for anyone to know.
	 *
	 * @param Known $known What has been made so far.
	 * @throws \RuntimeException When WordPress could not make the user.
	 */
	public function create( Known $known ): void {
		$user = wp_insert_user(
			array(
				'user_login'   => self::LOGIN,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => self::EMAIL,
				'display_name' => 'Capstan test: site admin',
				'role'         => 'administrator',
			)
		);
		if ( is_wp_error( $user ) ) {
			throw new \RuntimeException( 'The site admin could not be made.' );
		}
		$known->add_caller( self::NAME, self::LOGIN );
	}
}

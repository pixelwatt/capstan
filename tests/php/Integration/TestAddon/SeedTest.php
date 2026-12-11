<?php
/**
 * Tests for the seed: the known callers and records a run starts from.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\TestAddon\Fixtures\Fixtures;
use Capstan\TestAddon\Fixtures\SiteAdmin;
use Capstan\TestAddon\Refused;
use Capstan\TestAddon\Seeder;
use Capstan\Tests\Integration\TestCase;

/**
 * The brief's third and fifth rules: the reset puts the site back to a known set of records before
 * a run, and each later brief adds the callers and records it introduces, to a mechanism this brief
 * builds, with whatever exists so far.
 *
 * Settled on issue 2, and decision 83: no plugin, the core included, holds code that empties
 * Capstan's records for a test, so the seed is the half of the reset inside WordPress. Part c of the guard: the seed refuses on a site that holds records
 * it did not make. The six callers of contract/tests/README.md include a site admin, which is the
 * one that can exist today.
 */
final class SeedTest extends TestCase {

	/**
	 * The seed makes the site admin, as a WordPress administrator of this site, and says so.
	 */
	public function test_the_seed_makes_the_site_admin(): void {
		$known = ( new Seeder( Fixtures::all() ) )->seed();

		$this->assertArrayHasKey( SiteAdmin::NAME, $known->callers() );
		$user = get_user_by( 'login', $known->callers()[ SiteAdmin::NAME ] );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertTrue( user_can( $user, 'manage_options' ), 'An administrator of this site.' );
		$this->assertContains( 'administrator', $user->roles );
	}

	/**
	 * What the seed made can be read back later, as the contract tests' runner reads it.
	 */
	public function test_what_the_seed_made_is_known_afterwards(): void {
		$made = ( new Seeder( Fixtures::all() ) )->seed();

		$known = Seeder::known();

		$this->assertSame( $made->callers(), $known->callers() );
		$this->assertSame( $made->records(), $known->records() );
	}

	/**
	 * Every fixture's callers are in what the seed made: a fixture added to the list is seeded.
	 */
	public function test_each_fixture_is_seeded(): void {
		$this->assertNotEmpty( Fixtures::all() );
		$known = ( new Seeder( Fixtures::all() ) )->seed();

		foreach ( $known->callers() as $name => $login ) {
			$this->assertInstanceOf( \WP_User::class, get_user_by( 'login', $login ), "The caller $name exists." );
		}
		foreach ( $known->records() as $name => $id ) {
			$this->assertTrue( wp_is_uuid( $id ), "The record $name has a UUID." );
		}
	}

	/**
	 * A site that has been seeded is not seeded again: a second seed refuses, and makes nothing.
	 */
	public function test_a_second_seed_refuses(): void {
		( new Seeder( Fixtures::all() ) )->seed();
		$users = count_users()['total_users'];

		try {
			( new Seeder( Fixtures::all() ) )->seed();
			$this->fail( 'The second seed refused.' );
		} catch ( Refused $refused ) {
			$this->assertNotSame( '', $refused->getMessage() );
		}
		$this->assertSame( $users, count_users()['total_users'] );
	}

	/**
	 * A site that holds a record the seed would make, which the seed did not make, is refused, and
	 * the record is left as it was.
	 */
	public function test_a_site_holding_records_the_seed_did_not_make_is_refused(): void {
		$probe = ( new Seeder( Fixtures::all() ) )->seed();
		$login = $probe->callers()[ SiteAdmin::NAME ];
		$this->rollback_and_start_again();
		$theirs = self::factory()->user->create(
			array(
				'user_login' => $login,
				'role'       => 'subscriber',
			)
		);

		try {
			( new Seeder( Fixtures::all() ) )->seed();
			$this->fail( 'The seed refused.' );
		} catch ( Refused $refused ) {
			$this->assertNotSame( '', $refused->getMessage() );
		}
		$user = get_user_by( 'id', $theirs );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array( 'subscriber' ), $user->roles, 'The user it did not make is left alone.' );
		$this->expectException( Refused::class );
		Seeder::known();
	}

	/**
	 * Before any seed, there is nothing known.
	 */
	public function test_nothing_is_known_before_a_seed(): void {
		$this->expectException( Refused::class );
		Seeder::known();
	}

	/*
	 * Follow-up 4 of the review of #22 (issue #23), and choice 9 of #22: the site admin is a user the
	 * network would let register, an administrator of the one site and not a super admin, and the
	 * seed refuses on a site that holds a user with the site admin's email, as it does for its login.
	 */

	/**
	 * The site admin's login passes the network's own rule for a login: lowercase letters and digits
	 * only. wp_insert_user() does not apply the rule, so the seed would work with any login, and the
	 * caller would be a user the network would not have let anyone register.
	 */
	public function test_the_site_admins_login_is_one_the_network_allows(): void {
		$login = $this->site_admin_as_seeded()['login'];

		$this->assertMatchesRegularExpression( '/^[a-z0-9]+$/', $login, 'Lowercase letters and digits only, as wpmu_validate_user_signup() asks.' );
		if ( is_multisite() ) {
			$this->rollback_and_start_again();
			$checked = wpmu_validate_user_signup( $login, 'someone-else@example.org' );
			$this->assertSame( array(), $checked['errors']->get_error_messages( 'user_name' ), 'The network takes the login.' );
		}
	}

	/**
	 * The site admin is an administrator of the site and not a super admin, so that a test can tell
	 * the two apart. On a network it is a member of the first site only.
	 */
	public function test_the_site_admin_is_not_a_super_admin(): void {
		$second = $this->second_site();
		$known  = ( new Seeder( Fixtures::all() ) )->seed();
		$user   = get_user_by( 'login', $known->callers()[ SiteAdmin::NAME ] );
		$this->assertInstanceOf( \WP_User::class, $user );

		$this->assertFalse( is_super_admin( $user->ID ), 'Not a super admin.' );
		$this->assertNotContains( $user->user_login, get_super_admins() );
		$this->assertFalse( user_can( $user, 'manage_network' ), 'It cannot manage the network.' );
		$this->assertTrue( is_user_member_of_blog( $user->ID, get_current_blog_id() ), 'A member of the first site.' );
		$this->assertFalse( is_user_member_of_blog( $user->ID, $second ), 'Not a member of the second site.' );
	}

	/**
	 * The site admin is an administrator, with no other role, and cannot do what only a network can
	 * grant. On a single site, where every administrator counts as a super admin, this is what tells
	 * the two apart; on a network the test above says more.
	 */
	public function test_the_site_admin_is_an_administrator_and_holds_no_network_capability(): void {
		$known = ( new Seeder( Fixtures::all() ) )->seed();
		$user  = get_user_by( 'login', $known->callers()[ SiteAdmin::NAME ] );
		$this->assertInstanceOf( \WP_User::class, $user );

		$this->assertSame( array( 'administrator' ), array_values( $user->roles ) );
		$this->assertFalse( user_can( $user, 'manage_network' ) );
	}

	/**
	 * A site that holds a user with the site admin's email, under another login, is refused, and the
	 * user is left as it was. WordPress allows one user for each email, so the seed could not make the
	 * site admin there and stay a site the test addon made.
	 */
	public function test_a_site_holding_a_user_with_the_site_admins_email_is_refused(): void {
		$email = $this->site_admin_as_seeded()['email'];
		$this->rollback_and_start_again();
		$theirs = self::factory()->user->create(
			array(
				'user_login' => 'theirs',
				'user_email' => $email,
				'role'       => 'subscriber',
			)
		);
		$users  = count_users()['total_users'];

		try {
			( new Seeder( Fixtures::all() ) )->seed();
			$this->fail( 'The seed refused.' );
		} catch ( Refused $refused ) {
			$this->assertNotSame( '', $refused->getMessage() );
		}
		$this->assertSame( $users, count_users()['total_users'], 'The seed made no user.' );
		$user = get_user_by( 'id', $theirs );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( 'theirs', $user->user_login );
		$this->assertSame( array( 'subscriber' ), $user->roles, 'The user it did not make is left alone.' );
	}

	/**
	 * The site admin's login and email, as a seed makes them. The seed is left in place: a test that
	 * needs a clean site rolls back.
	 *
	 * @return array{login: string, email: string}
	 */
	private function site_admin_as_seeded(): array {
		$known = ( new Seeder( Fixtures::all() ) )->seed();
		$user  = get_user_by( 'login', $known->callers()[ SiteAdmin::NAME ] );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertNotSame( '', $user->user_email );
		return array(
			'login' => $user->user_login,
			'email' => $user->user_email,
		);
	}

	/**
	 * Undoes what the test has written so far, and starts a new transaction.
	 */
	private function rollback_and_start_again(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		self::flush_cache();
		$this->start_transaction();
	}
}

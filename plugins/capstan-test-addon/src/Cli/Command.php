<?php
/**
 * The test addon's WP-CLI commands.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon\Cli;

use Capstan\TestAddon\Fixtures\Fixtures;
use Capstan\TestAddon\Refused;
use Capstan\TestAddon\Seeder;
use Capstan\TestAddon\Sessions;

/**
 * Supplies the callers and the known records for a test run.
 *
 * These commands are the only way to reach what the test addon does. Nothing it does has an address
 * on the web: there is no route, no admin screen and no form. It takes a shell on the server.
 */
final class Command {

	/**
	 * Adds the known set of callers and records to this site, once.
	 *
	 * Prints what it made, as JSON: the name of each caller, and the id of each known record by name.
	 *
	 * It refuses on a site that holds records it did not make, and on a site it has seeded already.
	 * To start again, empty the site's database from outside WordPress: npm run env:reset
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp capstan-test seed
	 *     {"callers":["site_admin"],"records":{}}
	 */
	public function seed(): void {
		try {
			$known = ( new Seeder( Fixtures::all() ) )->seed();
		} catch ( Refused $refused ) {
			\WP_CLI::error( $refused->getMessage() );
		} catch ( \RuntimeException $stopped ) {
			// Something could not be made or stored. A site that was marked keeps its mark, so the next seed refuses and does not add to half a set.
			\WP_CLI::error(
				sprintf(
					/* translators: %s: what could not be made, in English. */
					__( 'The seed did not finish: %s Reset the site before the next run: npm run env:reset', 'capstan-test-addon' ),
					$stopped->getMessage()
				)
			);
		}

		\WP_CLI::line(
			(string) wp_json_encode(
				array(
					'callers' => array_keys( $known->callers() ),
					'records' => (object) $known->records(),
				)
			)
		);
	}

	/**
	 * Starts a session for each caller and prints the request headers that carry it, as JSON.
	 *
	 * The headers are those of a real WordPress session: the logged-in cookie and the REST nonce.
	 * Each call starts new sessions, which last an hour. The output signs in as each caller, so
	 * keep it out of logs.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp capstan-test callers
	 *     {"site_admin":{"Cookie":"wordpress_logged_in_…=…","X-WP-Nonce":"…"}}
	 */
	public function callers(): void {
		try {
			$known = Seeder::known();
		} catch ( Refused $refused ) {
			\WP_CLI::error( $refused->getMessage() );
		}

		$headers = array();
		foreach ( $known->callers() as $name => $login ) {
			$user = get_user_by( 'login', $login );
			if ( false === $user ) {
				\WP_CLI::error(
					sprintf(
						/* translators: %s: the name of a caller, such as site_admin. */
						__( 'The caller %s no longer has a WordPress user. Reset the site first: npm run env:reset', 'capstan-test-addon' ),
						$name
					)
				);
			}
			$headers[ $name ] = Sessions::start( $user );
		}

		\WP_CLI::line( (string) wp_json_encode( (object) $headers ) );
	}
}

<?php
/**
 * Adds the known set of callers and records to a site.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon;

use Capstan\TestAddon\Fixtures\Fixture;
use Capstan\TestAddon\Fixtures\Known;

/**
 * Adds the known set of callers and records to a site, once.
 *
 * No plugin, the core included, holds code that empties Capstan's records for a test, so the seed is
 * half of a reset and never the whole of one.
 * The test site's database is emptied from outside WordPress, Capstan upgrades from nothing, and
 * then this adds the known set. It therefore only ever runs on a site that holds none of the
 * records it makes: it refuses on a site that holds records it did not make, and on a site it has
 * seeded already, where it could only add a second copy.
 */
final class Seeder {

	/**
	 * The site option that marks a site as seeded, and holds what the seed made, as JSON.
	 */
	private const OPTION = 'capstan_test_addon_seed';

	private const SEEDING = 'seeding';
	private const SEEDED  = 'seeded';

	/**
	 * Constructor.
	 *
	 * @param array<int, Fixture> $fixtures What to make, in order.
	 */
	public function __construct( private readonly array $fixtures ) {
	}

	/**
	 * Adds the known set to this site.
	 *
	 * @return Known What was made.
	 * @throws Refused When the site is not local, is seeded already, or holds records the seed did not make.
	 * @throws \RuntimeException When a fixture could not make something. The site is then left marked, and wants a reset.
	 */
	public function seed(): Known {
		global $wpdb;

		// The commands are not registered where the test addon is switched off. This holds for a caller that reaches the class another way.
		if ( ! Environment::allows( wp_get_environment_type() ) ) {
			throw new Refused( esc_html__( 'The test addon makes nothing on a site that does not report a local environment.', 'capstan-test-addon' ) );
		}

		if ( null !== self::mark() ) {
			throw new Refused( esc_html__( 'This site is seeded already, or a seed did not finish on it. The test addon deletes nothing, so reset the site first: npm run env:reset', 'capstan-test-addon' ) );
		}

		// Asked before the site is marked, so that a site with records of its own is left exactly as it was.
		foreach ( $this->fixtures as $fixture ) {
			if ( $fixture->site_holds_records() ) {
				throw new Refused( esc_html__( 'This site holds records that the test addon did not make, so the test addon adds nothing to it.', 'capstan-test-addon' ) );
			}
		}

		/*
		 * The mark is written before the first record, and only when no mark exists, in one
		 * statement. Of two seeds started together one gets the site. A seed that stops half way
		 * leaves the mark, and the next one refuses and does not add to half a set.
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot insert only when the row is absent.
		$marked = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
				$wpdb->options,
				self::OPTION,
				(string) wp_json_encode( array( 'state' => self::SEEDING ) ),
				'off'
			)
		);
		if ( 1 !== $marked ) {
			throw new Refused( esc_html__( 'Another seed has this site, or the site could not be marked as seeded.', 'capstan-test-addon' ) );
		}

		$known = new Known();
		foreach ( $this->fixtures as $fixture ) {
			$fixture->create( $known );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The same row as above, which was not written through the options API.
		$finished = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET option_value = %s WHERE option_name = %s',
				$wpdb->options,
				(string) wp_json_encode(
					array(
						'state'   => self::SEEDED,
						'callers' => (object) $known->callers(),
						'records' => (object) $known->records(),
					)
				),
				self::OPTION
			)
		);
		if ( 1 !== $finished ) {
			throw new \RuntimeException( 'What the seed made could not be stored.' );
		}

		return $known;
	}

	/**
	 * What the seed made on this site.
	 *
	 * @throws Refused When the site has not been seeded, or a seed did not finish on it.
	 */
	public static function known(): Known {
		$mark = self::mark();
		if ( null === $mark ) {
			throw new Refused( esc_html__( 'This site has not been seeded. Run the seed first: wp capstan-test seed', 'capstan-test-addon' ) );
		}

		$data = json_decode( $mark, true );
		if ( ! is_array( $data ) || self::SEEDED !== ( $data['state'] ?? null ) || ! is_array( $data['callers'] ?? null ) || ! is_array( $data['records'] ?? null ) ) {
			throw new Refused( esc_html__( 'A seed did not finish on this site. Reset the site first: npm run env:reset', 'capstan-test-addon' ) );
		}

		$known = new Known();
		foreach ( $data['callers'] as $name => $login ) {
			$known->add_caller( (string) $name, (string) $login );
		}
		foreach ( $data['records'] as $name => $id ) {
			$known->add_record( (string) $name, (string) $id );
		}
		return $known;
	}

	/**
	 * The mark as it is stored, or null when the site has none.
	 *
	 * @throws \RuntimeException When the database could not be read. Never taken for "no mark".
	 */
	private static function mark(): ?string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself: a cached "no such option" must not let a second seed in.
		$mark = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) );
		if ( null === $mark && '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'The seed mark could not be read.' );
		}
		return null === $mark ? null : (string) $mark;
	}
}

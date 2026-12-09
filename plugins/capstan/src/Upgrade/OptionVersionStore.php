<?php
/**
 * Keeps Capstan's schema version in an option of the site.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Keeps Capstan's schema version in an option of the site.
 *
 * It reads with get_option(), which on multisite belongs to the current site. get_site_option()
 * would be the network's, and every site would then share one version.
 *
 * It does not write with update_option(), which stores whatever it is given. The version moves by
 * one UPDATE that names the value it expects to replace, so the database applies it to one row or
 * to none, and there is no moment between a check and a write in which another request can slip in.
 */
final class OptionVersionStore implements VersionStore {

	/**
	 * The option that holds the number of the last upgrade step that finished on this site.
	 */
	private const OPTION = 'capstan_schema_version';

	/**
	 * The version as this request can cheaply see it.
	 *
	 * The option is autoloaded, so once a site has stored a version this costs no query. While the
	 * option is absent, which is every site until the first step ships, get_option() finds it in no
	 * cache and asks the database once on each request, on a site with no persistent object cache.
	 *
	 * @throws \UnexpectedValueException When what is stored is not a version.
	 */
	public function read(): int {
		$stored = get_option( self::OPTION, 0 );
		if ( is_int( $stored ) && $stored >= 0 ) {
			return $stored;
		}

		/*
		 * Only a whole number written the one way advance() writes it. The move names the value it
		 * replaces, so a version that reads as 3 and is stored as "03" would never match and never move.
		 */
		if ( is_string( $stored ) && 1 === preg_match( '/\A(?:0|[1-9][0-9]{0,17})\z/', $stored ) ) {
			return (int) $stored;
		}

		/*
		 * Anything else is not treated as 0. That would run every step again on a site that already
		 * has later ones, and a step is only safe to repeat straight after itself.
		 */
		throw new \UnexpectedValueException( 'The stored schema version is not a whole number.' );
	}

	/**
	 * The version as the database holds it now.
	 *
	 * @throws \UnexpectedValueException When what is stored is not a version.
	 */
	public function reload(): int {
		$this->forget_cached();
		return $this->read();
	}

	/**
	 * Moves the stored version from $from to $from + 1, if it is still $from.
	 *
	 * @param int $from The version the site was at before the step that just finished.
	 * @return bool False when the stored version was not $from, so nothing moved.
	 * @throws \InvalidArgumentException When $from is below 0.
	 * @throws \RuntimeException When the database refused a statement.
	 */
	public function advance( int $from ): bool {
		global $wpdb;

		if ( $from < 0 ) {
			throw new \InvalidArgumentException( 'A schema version is never below zero.' );
		}

		if ( 0 === $from ) {
			/*
			 * A site that has run no step has no row, and an UPDATE cannot match a row that is not
			 * there. This writes down the 0 that the missing row already means. It is not a move:
			 * INSERT IGNORE changes nothing when the row exists, whatever the row holds.
			 */
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot insert only when the row is absent.
			$seeded = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
					$wpdb->options,
					self::OPTION,
					'0',
					'on'
				)
			);
			if ( false === $seeded ) {
				$this->forget_cached();
				throw new \RuntimeException( 'The schema version could not be stored.' );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot update only when the row still holds the expected value.
		$moved = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				(string) ( $from + 1 ),
				self::OPTION,
				(string) $from
			)
		);

		// The row was written past the options API, so what the API has cached is out of date, or was already.
		$this->forget_cached();

		if ( false === $moved ) {
			throw new \RuntimeException( 'The schema version could not be stored.' );
		}
		return 1 === $moved;
	}

	/**
	 * Drops what WordPress has cached about the option. With these three gone, get_option() has
	 * nothing to answer from but the database.
	 */
	private function forget_cached(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}

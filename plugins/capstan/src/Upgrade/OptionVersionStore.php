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
 * It uses get_option() and update_option(), which on multisite belong to the current site.
 * get_site_option() would be the network's, and every site would then share one version.
 */
final class OptionVersionStore implements VersionStore {

	/**
	 * The option that holds the number of the last upgrade step that finished on this site.
	 */
	private const OPTION = 'capstan_schema_version';

	/**
	 * The version as this request can cheaply see it. The option is autoloaded, so this costs no query.
	 *
	 * @throws \UnexpectedValueException When what is stored is not a version.
	 */
	public function read(): int {
		$stored = get_option( self::OPTION, 0 );
		if ( is_int( $stored ) && $stored >= 0 ) {
			return $stored;
		}
		if ( is_string( $stored ) && 1 === preg_match( '/^\d+$/', $stored ) ) {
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
		// With these three gone, get_option() has nothing to answer from but the database.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $this->read();
	}

	/**
	 * Stores the version.
	 *
	 * @param int $version The number of the step that just finished.
	 * @throws \RuntimeException When the version could not be stored.
	 */
	public function write( int $version ): void {
		if ( update_option( self::OPTION, $version, true ) ) {
			return;
		}
		// update_option() also returns false when the value was already there, so look before failing.
		if ( $this->reload() !== $version ) {
			throw new \RuntimeException( 'The schema version could not be stored.' );
		}
	}
}

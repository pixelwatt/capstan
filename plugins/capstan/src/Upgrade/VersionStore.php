<?php
/**
 * Where a site's schema version is kept.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Where a site's schema version is kept: the number of the last upgrade step that finished there.
 *
 * A site that has run no step is at 0.
 */
interface VersionStore {

	/**
	 * The version as this request can cheaply see it. It may be out of date.
	 *
	 * @throws \UnexpectedValueException When what is stored is not a version.
	 */
	public function read(): int;

	/**
	 * The version as it is stored now, past any cache. The upgrader calls this while it holds the lock.
	 *
	 * @throws \UnexpectedValueException When what is stored is not a version.
	 */
	public function reload(): int;

	/**
	 * Stores the version.
	 *
	 * @param int $version The number of the step that just finished.
	 * @throws \RuntimeException When the version could not be stored.
	 */
	public function write( int $version ): void;
}

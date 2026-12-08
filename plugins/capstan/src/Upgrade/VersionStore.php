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
 *
 * There is no way to set the version. It only moves forward, one step at a time, and only from the
 * value the caller names, so a request that was overtaken cannot move it back or past a step.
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
	 * Moves the stored version from $from to $from + 1, if it is still $from.
	 *
	 * The test and the move are one act: no other request can change the version between them.
	 *
	 * @param int $from The version the site was at before the step that just finished.
	 * @return bool False when the stored version was not $from, so nothing moved. Another request has
	 *              moved it, and the caller must run nothing more.
	 * @throws \InvalidArgumentException When $from is below 0.
	 * @throws \RuntimeException When the storage refused the attempt, which is not the same as the version having moved.
	 */
	public function advance( int $from ): bool;
}

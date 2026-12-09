<?php
/**
 * Where a site remembers an upgrade that did not finish.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Where a site remembers an upgrade that did not finish, so that the next request knows of it.
 *
 * A site remembers one failure at most.
 *
 * There is no way to write here without naming what the write replaces. A request reads what is
 * stored with reload(), decides, and hands what it read back to remember() or forget(), which apply
 * only while that is still what is stored. A request that was taken for dead, and whose lock another
 * request took over, therefore cannot replace or remove a record that it never saw. Holding the lock
 * is no proof of being alone: see Lock.
 */
interface FailureStore {

	/**
	 * The failure as this request can cheaply see it. It may be out of date, and nothing is written
	 * on the strength of it.
	 *
	 * Something stored that cannot be read as a failure is no failure: it returns null.
	 *
	 * @return Failure|null Null when nothing is remembered.
	 */
	public function recall(): ?Failure;

	/**
	 * The failure as it is stored now, past any cache.
	 *
	 * Something stored that cannot be read as a failure is no failure: it returns null.
	 *
	 * @return Failure|null Null when nothing is remembered.
	 * @throws \RuntimeException When the storage could not be read.
	 */
	public function reload(): ?Failure;

	/**
	 * Remembers a failure in place of what this request last read, if that is still what is stored.
	 *
	 * The test and the write are one act: no other request can change what is stored between them.
	 *
	 * @param Failure      $failure     The step that did not finish, and when.
	 * @param Failure|null $in_place_of What reload() last returned, which this replaces. Null when it
	 *                                  returned null.
	 * @return bool False when what is stored is no longer what reload() last returned, so nothing was
	 *              written. Another request has written since, and the caller reads again before it
	 *              decides anything.
	 * @throws \RuntimeException When the storage refused the attempt, which is not the same as the record having changed.
	 */
	public function remember( Failure $failure, ?Failure $in_place_of ): bool;

	/**
	 * Forgets a failure, if it is still what is stored.
	 *
	 * The test and the removal are one act. A record that another request has written since is not
	 * the one named, and stays.
	 *
	 * It never raises: a failure that could not be forgotten is about a step that has finished, and
	 * Failure::stands_at() tells the upgrader so.
	 *
	 * @param Failure $failure What this request last read with reload(), or last stored with remember().
	 */
	public function forget( Failure $failure ): void;
}

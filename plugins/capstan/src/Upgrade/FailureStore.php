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
 * A site remembers one failure at most: the latest.
 */
interface FailureStore {

	/**
	 * The failure as this request can cheaply see it. It may be out of date.
	 *
	 * Something stored that cannot be read as a failure is no failure: it returns null.
	 *
	 * @return Failure|null Null when nothing is remembered.
	 */
	public function recall(): ?Failure;

	/**
	 * The failure as it is stored now, past any cache. The upgrader calls this while it holds the lock.
	 *
	 * @return Failure|null Null when nothing is remembered.
	 */
	public function reload(): ?Failure;

	/**
	 * Remembers a failure, in place of any remembered before.
	 *
	 * @param Failure $failure The step that did not finish, and when.
	 * @throws \RuntimeException When it could not be stored.
	 */
	public function remember( Failure $failure ): void;

	/**
	 * Forgets what is remembered. It never raises: a failure that could not be forgotten is about a
	 * step that has finished, and Failure::stands_at() tells the upgrader so.
	 */
	public function forget(): void;
}

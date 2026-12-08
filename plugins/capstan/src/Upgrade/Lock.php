<?php
/**
 * Lets one request at a time run upgrade steps on a site.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Lets one request at a time run upgrade steps on a site.
 */
interface Lock {

	/**
	 * Takes the lock, without waiting.
	 *
	 * @return bool False when another request holds it.
	 * @throws \RuntimeException When the lock's storage refused the attempt, which is not the same as the lock being held.
	 */
	public function acquire(): bool;

	/**
	 * Says this request is still at work, so that the lock is not taken for one left by a request that died.
	 *
	 * @return bool False when this request no longer holds the lock. It must then run nothing more.
	 * @throws \RuntimeException When the lock's storage refused the attempt.
	 */
	public function renew(): bool;

	/**
	 * Gives the lock up, if this request still holds it. It never removes another request's lock.
	 */
	public function release(): void;
}

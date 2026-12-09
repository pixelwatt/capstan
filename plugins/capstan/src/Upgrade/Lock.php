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
 *
 * A request that dies leaves its lock behind. A lock that has not been renewed for a while is
 * therefore taken over by the next request that asks, and the lock says which step its holder was
 * starting, so that the step can be recorded as failed.
 *
 * A lock that was taken over may have belonged to a run that was slow and not dead. Holding the lock
 * is therefore no proof of being alone, and nothing is written on the strength of it. The version
 * moves only from the value its mover names, and a remembered failure is replaced or removed only
 * while it is the one its writer read: see VersionStore::advance() and FailureStore.
 */
interface Lock {

	/**
	 * Takes the lock, without waiting.
	 *
	 * @return Claim Whether this request holds the lock, and what the lock said when it was taken over.
	 * @throws \RuntimeException When the lock's storage refused the attempt, which is not the same as the lock being held.
	 */
	public function acquire(): Claim;

	/**
	 * Says this request is still at work, and which step it is about to start.
	 *
	 * @param int $step The number of the step about to start.
	 * @return bool False when this request no longer holds the lock. It must then run nothing more.
	 * @throws \RuntimeException When the lock's storage refused the attempt.
	 */
	public function renew( int $step ): bool;

	/**
	 * Gives the lock up, if this request still holds it. It never removes another request's lock,
	 * and it never raises.
	 */
	public function release(): void;
}

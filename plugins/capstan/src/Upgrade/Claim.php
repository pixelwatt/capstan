<?php
/**
 * The answer to a request for the upgrade lock.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * The answer to a request for the upgrade lock.
 *
 * There are three: another request holds it, it was free, or it was taken over from a run that had
 * stopped renewing it. The third says what the lock said about that run, because a run that died
 * counts as failed (decision 72).
 */
final class Claim {

	/**
	 * Constructor.
	 *
	 * @param bool     $held      Whether this request now holds the lock.
	 * @param bool     $took_over Whether it was taken over from a run that had stopped renewing it.
	 * @param int|null $step      The step that run named as the one it was starting, or null when it named none.
	 * @param int|null $since     When that run last renewed the lock, in seconds since the Unix epoch.
	 */
	private function __construct(
		public readonly bool $held,
		public readonly bool $took_over = false,
		public readonly ?int $step = null,
		public readonly ?int $since = null,
	) {
	}

	/**
	 * Another request holds the lock. This request must run nothing.
	 */
	public static function refused(): self {
		return new self( false );
	}

	/**
	 * The lock was free, and this request holds it.
	 */
	public static function granted(): self {
		return new self( true );
	}

	/**
	 * This request holds the lock, which it took over from a run that had stopped renewing it.
	 *
	 * @param int|null $step  The step that run named as the one it was starting, or null when it named none.
	 * @param int      $since When that run last renewed the lock, in seconds since the Unix epoch.
	 */
	public static function taken_over( ?int $step, int $since ): self {
		return new self( true, true, $step, $since );
	}
}

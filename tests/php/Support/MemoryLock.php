<?php
/**
 * A lock kept in memory, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Upgrade\Lock;

/**
 * A lock kept in memory, which another request may already hold.
 */
final class MemoryLock implements Lock {

	/**
	 * Whether this request holds the lock.
	 *
	 * @var bool
	 */
	public bool $held = false;

	/**
	 * Constructor.
	 *
	 * @param bool $held_elsewhere Whether another request holds the lock.
	 */
	public function __construct( public bool $held_elsewhere = false ) {
	}

	/**
	 * Takes the lock, without waiting.
	 */
	public function acquire(): bool {
		if ( $this->held_elsewhere || $this->held ) {
			return false;
		}
		$this->held = true;
		return true;
	}

	/**
	 * Says this request is still at work.
	 */
	public function renew(): bool {
		return $this->held;
	}

	/**
	 * Gives the lock up.
	 */
	public function release(): void {
		$this->held = false;
	}
}

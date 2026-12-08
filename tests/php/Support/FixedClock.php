<?php
/**
 * A clock the test sets, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Upgrade\Clock;

/**
 * A clock that tells the time the test set.
 */
final class FixedClock implements Clock {

	/**
	 * Constructor.
	 *
	 * @param int $time The time, in seconds since the Unix epoch.
	 */
	public function __construct( public int $time = 1_800_000_000 ) {
	}

	/**
	 * The time the test set.
	 */
	public function now(): int {
		return $this->time;
	}
}

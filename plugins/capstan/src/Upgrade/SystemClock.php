<?php
/**
 * The server's clock.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * The server's clock.
 */
final class SystemClock implements Clock {

	/**
	 * The time now, in seconds since the Unix epoch, which is UTC.
	 */
	public function now(): int {
		return time();
	}
}

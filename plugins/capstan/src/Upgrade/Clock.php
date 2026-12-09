<?php
/**
 * Tells the upgrade runner the time.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Tells the upgrade runner the time.
 *
 * The runner waits 15 minutes after a failed attempt, and a lock counts as left behind after 15
 * minutes. Both read the time from here, so that neither depends on the moment a test happens to run.
 */
interface Clock {

	/**
	 * The time now, in seconds since the Unix epoch, which is UTC.
	 */
	public function now(): int;
}

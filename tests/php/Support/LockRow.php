<?php
/**
 * The one lock a site has, kept in memory, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

/**
 * The one lock a site has, which several requests' MemoryLock handles share, as requests share the
 * options table.
 */
final class LockRow {

	/**
	 * The handle that holds the lock, or null when it is free.
	 *
	 * @var MemoryLock|null
	 */
	public ?MemoryLock $holder = null;

	/**
	 * The step the holder said it was starting, or null before its first.
	 *
	 * @var int|null
	 */
	public ?int $step = null;

	/**
	 * When the holder last took or renewed the lock.
	 *
	 * @var int
	 */
	public int $at = 0;

	/**
	 * Whether the next request to ask takes the lock over, as it would once the holder stopped renewing it.
	 *
	 * The test decides, and not the clock, so that a takeover can happen while the holder is inside a
	 * step and still alive.
	 *
	 * @var bool
	 */
	public bool $abandoned = false;

	/**
	 * How many times any handle took the lock, freely or by taking it over.
	 *
	 * @var int
	 */
	public int $taken = 0;

	/**
	 * A lock another request holds.
	 *
	 * @param int|null $step      The step it said it was starting.
	 * @param int      $at        When it last renewed the lock.
	 * @param bool     $abandoned Whether the next request takes it over.
	 */
	public static function held_elsewhere( ?int $step = null, int $at = 0, bool $abandoned = false ): self {
		$row            = new self();
		$row->holder    = new MemoryLock( new self(), new FixedClock( $at ) );
		$row->step      = $step;
		$row->at        = $at;
		$row->abandoned = $abandoned;
		return $row;
	}
}

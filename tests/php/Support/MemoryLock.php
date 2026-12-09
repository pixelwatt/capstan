<?php
/**
 * One request's hold on a lock kept in memory, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Upgrade\Claim;
use Capstan\Upgrade\Lock;

/**
 * One request's hold on the site's lock. Two handles over one LockRow are two requests.
 */
final class MemoryLock implements Lock {

	/**
	 * Whether acquire() raises, as storage that refused the attempt would.
	 *
	 * @var bool
	 */
	public bool $acquire_raises = false;

	/**
	 * The step whose renew() raises, or null when none does.
	 *
	 * @var int|null
	 */
	public ?int $renew_raises_at = null;

	/**
	 * Constructor.
	 *
	 * @param LockRow    $row   The site's lock.
	 * @param FixedClock $clock Tells the time.
	 */
	public function __construct( public readonly LockRow $row, private readonly FixedClock $clock ) {
	}

	/**
	 * Whether this request holds the lock.
	 */
	public function held(): bool {
		return $this === $this->row->holder;
	}

	/**
	 * Takes the lock if it is free, or takes it over if it was abandoned.
	 *
	 * @throws \RuntimeException When told to.
	 */
	public function acquire(): Claim {
		if ( $this->acquire_raises ) {
			throw new \RuntimeException( 'The lock could not be written.' );
		}
		if ( null === $this->row->holder ) {
			$this->hold( null );
			return Claim::granted();
		}
		if ( $this->row->abandoned && ! $this->held() ) {
			$step  = $this->row->step;
			$since = $this->row->at;
			$this->hold( null );
			return Claim::taken_over( $step, $since );
		}
		return Claim::refused();
	}

	/**
	 * Says this request is still at work, if it still holds the lock.
	 *
	 * @param int $step The step about to start.
	 * @throws \RuntimeException When told to.
	 */
	public function renew( int $step ): bool {
		if ( $step === $this->renew_raises_at ) {
			throw new \RuntimeException( 'The lock could not be renewed.' );
		}
		if ( ! $this->held() ) {
			return false;
		}
		$this->row->step = $step;
		$this->row->at   = $this->clock->now();
		return true;
	}

	/**
	 * Gives the lock up, if this request still holds it.
	 */
	public function release(): void {
		if ( $this->held() ) {
			$this->row->holder = null;
			$this->row->step   = null;
		}
	}

	/**
	 * Takes the lock.
	 *
	 * @param int|null $step The step about to start.
	 */
	private function hold( ?int $step ): void {
		$this->row->holder    = $this;
		$this->row->step      = $step;
		$this->row->at        = $this->clock->now();
		$this->row->abandoned = false;
		++$this->row->taken;
	}
}

<?php
/**
 * A remembered upgrade failure kept in memory, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Upgrade\Failure;
use Capstan\Upgrade\FailureStore;

/**
 * A remembered upgrade failure kept in memory, which two upgraders can share.
 *
 * Like a request's copy of the options, recall() can be left showing what was stored earlier, while
 * reload() always reads what is stored now. It can also be told to raise, as storage that went away would.
 *
 * Like the real store, it writes only in place of what the caller names: remember() and forget()
 * apply only while what is stored is still that record. Two failures are the same record when they
 * name the same step and the same time, as two rows that hold the same JSON are.
 */
final class MemoryFailureStore implements FailureStore {

	/**
	 * Whether recall() shows $seen in place of what is stored now.
	 *
	 * @var bool
	 */
	private bool $stale = false;

	/**
	 * What recall() shows while it is stale.
	 *
	 * @var Failure|null
	 */
	private ?Failure $seen = null;

	/**
	 * Whether remember() raises.
	 *
	 * @var bool
	 */
	public bool $remember_raises = false;

	/**
	 * Whether reload() raises.
	 *
	 * @var bool
	 */
	public bool $reload_raises = false;

	/**
	 * What another request does between this request's read and its next write. It runs once, or
	 * before every write while $keep_between is true, and is handed this store.
	 *
	 * @var \Closure|null
	 */
	public ?\Closure $between = null;

	/**
	 * Whether $between runs before every write and not only the next.
	 *
	 * @var bool
	 */
	public bool $keep_between = false;

	/**
	 * Every write offered to remember(), as the failure and what it was to replace, whether or not it applied.
	 *
	 * @var list<array{Failure, Failure|null}>
	 */
	public array $offers = array();

	/**
	 * Every record named to forget(), whether or not it was forgotten.
	 *
	 * @var list<Failure>
	 */
	public array $forgets = array();

	/**
	 * Every write that applied, in order: a failure remembered, or null for one forgotten.
	 *
	 * @var list<Failure|null>
	 */
	public array $written = array();

	/**
	 * Constructor.
	 *
	 * @param Failure|null $stored What is remembered.
	 */
	public function __construct( public ?Failure $stored = null ) {
	}

	/**
	 * Keeps recall() showing what is stored now, however it changes later, as a request's cached
	 * copy of the options would.
	 */
	public function freeze_recall(): void {
		$this->stale = true;
		$this->seen  = $this->stored;
	}

	/**
	 * What is remembered, as this request saw it.
	 */
	public function recall(): ?Failure {
		return $this->stale ? $this->seen : $this->stored;
	}

	/**
	 * What is remembered now.
	 *
	 * @throws \RuntimeException When told to.
	 */
	public function reload(): ?Failure {
		if ( $this->reload_raises ) {
			throw new \RuntimeException( 'What is remembered could not be read.' );
		}
		return $this->stored;
	}

	/**
	 * Remembers a failure in place of what the caller read, if that is still what is stored.
	 *
	 * @param Failure      $failure     The failure.
	 * @param Failure|null $in_place_of What the caller read.
	 * @throws \RuntimeException When told to.
	 */
	public function remember( Failure $failure, ?Failure $in_place_of ): bool {
		$this->offers[] = array( $failure, $in_place_of );
		if ( $this->remember_raises ) {
			throw new \RuntimeException( 'The failure could not be stored.' );
		}
		$this->between();
		if ( ! self::same( $this->stored, $in_place_of ) ) {
			return false;
		}
		$this->stored    = $failure;
		$this->written[] = $failure;
		return true;
	}

	/**
	 * Forgets a failure, if it is still what is stored.
	 *
	 * @param Failure $failure What the caller read or stored.
	 */
	public function forget( Failure $failure ): void {
		$this->forgets[] = $failure;
		$this->between();
		if ( self::same( $this->stored, $failure ) ) {
			$this->stored    = null;
			$this->written[] = null;
		}
	}

	/**
	 * Whether two records are the same record.
	 *
	 * @param Failure|null $one   One.
	 * @param Failure|null $other The other.
	 */
	public static function same( ?Failure $one, ?Failure $other ): bool {
		if ( null === $one || null === $other ) {
			return null === $one && null === $other;
		}
		return $one->step === $other->step && $one->at === $other->at;
	}

	/**
	 * Runs what another request does between this request's read and its write, if anything.
	 */
	private function between(): void {
		if ( null === $this->between ) {
			return;
		}
		$between = $this->between;
		if ( ! $this->keep_between ) {
			$this->between = null;
		}
		$between( $this );
	}
}

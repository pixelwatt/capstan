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
	 * Remembers a failure.
	 *
	 * @param Failure $failure The failure.
	 * @throws \RuntimeException When told to.
	 */
	public function remember( Failure $failure ): void {
		if ( $this->remember_raises ) {
			throw new \RuntimeException( 'The failure could not be stored.' );
		}
		$this->stored = $failure;
	}

	/**
	 * Forgets what is remembered.
	 */
	public function forget(): void {
		$this->stored = null;
	}
}

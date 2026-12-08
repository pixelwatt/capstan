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
 */
final class MemoryFailureStore implements FailureStore {

	/**
	 * Constructor.
	 *
	 * @param Failure|null $stored What is remembered.
	 */
	public function __construct( public ?Failure $stored = null ) {
	}

	/**
	 * What is remembered.
	 */
	public function recall(): ?Failure {
		return $this->stored;
	}

	/**
	 * What is remembered.
	 */
	public function reload(): ?Failure {
		return $this->stored;
	}

	/**
	 * Remembers a failure.
	 *
	 * @param Failure $failure The failure.
	 */
	public function remember( Failure $failure ): void {
		$this->stored = $failure;
	}

	/**
	 * Forgets what is remembered.
	 */
	public function forget(): void {
		$this->stored = null;
	}
}

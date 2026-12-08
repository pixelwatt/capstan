<?php
/**
 * A schema version kept in memory, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Upgrade\VersionStore;

/**
 * A schema version kept in memory, which two upgraders can share as two requests share a database.
 *
 * It can show a stale version to read(), as a cache would, and can refuse a move.
 */
final class MemoryVersionStore implements VersionStore {

	/**
	 * Every version the store has held, in order, starting with the first.
	 *
	 * @var list<int>
	 */
	public array $history;

	/**
	 * Every move asked for, as the version it was asked to move from, whether or not it applied.
	 *
	 * @var list<int>
	 */
	public array $asked = array();

	/**
	 * Whether the next move raises, as a database that went away would.
	 *
	 * @var bool
	 */
	public bool $fail_next_advance = false;

	/**
	 * Whether what is stored is not a version, so read() and reload() raise.
	 *
	 * @var bool
	 */
	public bool $unreadable = false;

	/**
	 * Whether reload() raises, as a database that went away between the cheap read and the lock would.
	 *
	 * @var bool
	 */
	public bool $reload_raises = false;

	/**
	 * Constructor.
	 *
	 * @param int      $stored The version as the database holds it.
	 * @param int|null $cached What read() shows, when it differs from what is stored.
	 */
	public function __construct( public int $stored = 0, public ?int $cached = null ) {
		$this->history = array( $stored );
	}

	/**
	 * The version as this request can cheaply see it.
	 *
	 * @throws \UnexpectedValueException When told what is stored is not a version.
	 */
	public function read(): int {
		if ( $this->unreadable ) {
			throw new \UnexpectedValueException( 'The stored version is not a version.' );
		}
		return $this->cached ?? $this->stored;
	}

	/**
	 * The version as the database holds it.
	 *
	 * @throws \UnexpectedValueException When told what is stored is not a version.
	 * @throws \RuntimeException When told the database went away.
	 */
	public function reload(): int {
		if ( $this->unreadable ) {
			throw new \UnexpectedValueException( 'The stored version is not a version.' );
		}
		if ( $this->reload_raises ) {
			throw new \RuntimeException( 'The version could not be read.' );
		}
		return $this->stored;
	}

	/**
	 * Moves the version from $from to $from + 1, if it is still $from.
	 *
	 * @param int $from The version before the step that finished.
	 * @throws \RuntimeException When told to fail.
	 */
	public function advance( int $from ): bool {
		$this->asked[] = $from;
		if ( $this->fail_next_advance ) {
			$this->fail_next_advance = false;
			throw new \RuntimeException( 'The version could not be stored.' );
		}
		if ( $this->stored !== $from ) {
			return false;
		}
		$this->stored    = $from + 1;
		$this->cached    = null;
		$this->history[] = $this->stored;
		return true;
	}
}

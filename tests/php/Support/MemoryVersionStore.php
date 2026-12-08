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
 * A schema version kept in memory.
 *
 * It can show a stale version to read(), as a cache would, and can refuse to store a version.
 */
final class MemoryVersionStore implements VersionStore {

	/**
	 * Every version written, in order.
	 *
	 * @var list<int>
	 */
	public array $writes = array();

	/**
	 * Whether the next write raises, as a database that went away would.
	 *
	 * @var bool
	 */
	public bool $fail_next_write = false;

	/**
	 * Constructor.
	 *
	 * @param int      $stored The version as the database holds it.
	 * @param int|null $cached What read() shows, when it differs from what is stored.
	 */
	public function __construct( public int $stored = 0, public ?int $cached = null ) {
	}

	/**
	 * The version as this request can cheaply see it.
	 */
	public function read(): int {
		return $this->cached ?? $this->stored;
	}

	/**
	 * The version as the database holds it.
	 */
	public function reload(): int {
		return $this->stored;
	}

	/**
	 * Stores the version.
	 *
	 * @param int $version The version.
	 * @throws \RuntimeException When told to fail.
	 */
	public function write( int $version ): void {
		if ( $this->fail_next_write ) {
			$this->fail_next_write = false;
			throw new \RuntimeException( 'The version could not be stored.' );
		}
		$this->stored   = $version;
		$this->cached   = null;
		$this->writes[] = $version;
	}
}

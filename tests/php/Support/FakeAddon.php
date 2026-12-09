<?php
/**
 * An addon that records what Capstan did with it, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Contracts\Registration\Addon;
use Capstan\Contracts\Registration\Registry;

/**
 * An addon that records each call to register().
 */
final class FakeAddon implements Addon {

	/**
	 * The registry each call to register() received.
	 *
	 * @var list<Registry>
	 */
	public array $registered_with = array();

	/**
	 * Constructor.
	 *
	 * @param string $requires The lowest API version the addon needs.
	 * @param string $name     The addon's name.
	 */
	public function __construct( private readonly string $requires, private readonly string $name = 'sample' ) {
	}

	/**
	 * The addon's name.
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * The addon's own version.
	 */
	public function version(): string {
		return '1.0.0';
	}

	/**
	 * The lowest Capstan API version the addon works with.
	 */
	public function requires_api(): string {
		return $this->requires;
	}

	/**
	 * Records the call.
	 *
	 * @param Registry $registry Where to add things.
	 */
	public function register( Registry $registry ): void {
		$this->registered_with[] = $registry;
	}
}

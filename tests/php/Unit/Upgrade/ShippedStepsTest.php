<?php
/**
 * Tests for the list of steps Capstan ships.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Upgrade;

use Capstan\Storage\Tables;
use Capstan\Tests\Support\FixedClock;
use Capstan\Tests\Support\LockRow;
use Capstan\Tests\Support\MemoryFailureStore;
use Capstan\Tests\Support\MemoryLock;
use Capstan\Tests\Support\MemoryVersionStore;
use Capstan\Upgrade\Step;
use Capstan\Upgrade\Steps;
use Capstan\Upgrade\Upgrader;
use PHPUnit\Framework\TestCase;

/**
 * The shipped steps are numbered 1, 2, 3 with no gaps, so the runner takes them and skips none.
 */
final class ShippedStepsTest extends TestCase {

	/**
	 * The shipped steps are numbered from one with no gaps.
	 */
	public function test_the_shipped_steps_are_numbered_from_one_with_no_gaps(): void {
		$steps = Steps::all();

		$this->assertSame( count( $steps ) > 0 ? range( 1, count( $steps ) ) : array(), array_keys( $steps ) );
		$this->assertContainsOnlyInstancesOf( Step::class, $steps );
	}

	/**
	 * The runner accepts the shipped steps.
	 */
	public function test_the_runner_accepts_the_shipped_steps(): void {
		$upgrader = new Upgrader( Steps::all(), new MemoryVersionStore(), new MemoryLock( new LockRow(), new FixedClock() ), new MemoryFailureStore(), new Tables( 'wp_' ), new FixedClock() );

		$this->assertSame( count( Steps::all() ), $upgrader->shipped() );
	}
}

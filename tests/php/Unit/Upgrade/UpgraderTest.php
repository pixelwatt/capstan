<?php
/**
 * Tests for the upgrade runner.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Upgrade;

use Capstan\Storage\Tables;
use Capstan\Tests\Support\Journal;
use Capstan\Tests\Support\MemoryLock;
use Capstan\Tests\Support\MemoryVersionStore;
use Capstan\Tests\Support\RecordingStep;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Upgrader;
use PHPUnit\Framework\TestCase;

/**
 * Schema versions and upgrades, in capstan-core.md: numbered steps run in order, each once, and a
 * step that fails stops the run and leaves the stored version where it was.
 */
final class UpgraderTest extends TestCase {

	/**
	 * What the steps did.
	 *
	 * @var Journal
	 */
	private Journal $journal;

	/**
	 * Sets up an empty journal.
	 */
	protected function setUp(): void {
		$this->journal = new Journal();
	}

	/**
	 * Steps numbered 1 to $count, keyed by number.
	 *
	 * @param int $count How many.
	 * @return array<int, RecordingStep>
	 */
	private function steps( int $count ): array {
		$steps = array();
		for ( $number = 1; $number <= $count; $number++ ) {
			$steps[ $number ] = new RecordingStep( $number, $this->journal );
		}
		return $steps;
	}

	/**
	 * An upgrader over the given steps.
	 *
	 * @param array<int, RecordingStep> $steps    The steps.
	 * @param MemoryVersionStore        $versions The site's version.
	 * @param MemoryLock|null           $lock     The site's lock.
	 */
	private function upgrader( array $steps, MemoryVersionStore $versions, ?MemoryLock $lock = null ): Upgrader {
		return new Upgrader( $steps, $versions, $lock ?? new MemoryLock(), new Tables( 'wp_' ) );
	}

	/**
	 * Steps run in the order of their numbers.
	 */
	public function test_steps_run_in_the_order_of_their_numbers(): void {
		$versions = new MemoryVersionStore( 0 );

		$outcome = $this->upgrader( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array( 1, 2, 3 ), $this->journal->runs );
		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( 3, $versions->stored );
	}

	/**
	 * Each step runs once across two loads.
	 */
	public function test_each_step_runs_once_across_two_loads(): void {
		$versions = new MemoryVersionStore( 0 );
		$steps    = $this->steps( 3 );

		$this->upgrader( $steps, $versions )->run();
		$second = $this->upgrader( $steps, $versions )->run();

		$this->assertSame( array( 1, 2, 3 ), $this->journal->runs );
		$this->assertSame( Outcome::CURRENT, $second->state );
		$this->assertSame( 3, $versions->stored );
	}

	/**
	 * Only the missing steps run.
	 */
	public function test_only_the_missing_steps_run(): void {
		$versions = new MemoryVersionStore( 2 );

		$this->upgrader( $this->steps( 4 ), $versions )->run();

		$this->assertSame( array( 3, 4 ), $this->journal->runs );
		$this->assertSame( 4, $versions->stored );
	}

	/**
	 * The shipped version is the number of the last step.
	 */
	public function test_the_shipped_version_is_the_number_of_the_last_step(): void {
		$this->assertSame( 4, $this->upgrader( $this->steps( 4 ), new MemoryVersionStore() )->shipped() );
		$this->assertSame( 0, $this->upgrader( array(), new MemoryVersionStore() )->shipped() );
	}

	/**
	 * A failing step stops the run.
	 */
	public function test_a_failing_step_stops_the_run(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$outcome = $this->upgrader( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertSame( array( 1, 2 ), $this->journal->runs, 'Step 3 must not run after step 2 failed.' );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failed_step );
	}

	/**
	 * A failing step does not move the stored version to or past itself.
	 */
	public function test_a_failing_step_does_not_move_the_stored_version_to_or_past_itself(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;
		$versions        = new MemoryVersionStore( 0 );

		$this->upgrader( $steps, $versions )->run();

		$this->assertLessThan( 2, $versions->stored );
		foreach ( $versions->writes as $written ) {
			$this->assertLessThan( 2, $written, 'No version at or past the failed step may be stored, even for a moment.' );
		}
	}

	/**
	 * A failing step is reported not raised so the site still loads.
	 */
	public function test_a_failing_step_is_reported_not_raised_so_the_site_still_loads(): void {
		$steps           = $this->steps( 1 );
		$steps[1]->fails = true;

		$outcome = $this->upgrader( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state, 'The admin notice is drawn from a failed outcome.' );
	}

	/**
	 * A failed step is tried again on the next load.
	 */
	public function test_a_failed_step_is_tried_again_on_the_next_load(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 0 );
		$lock            = new MemoryLock();
		$steps[2]->fails = true;
		$this->upgrader( $steps, $versions, $lock )->run();

		$steps[2]->fails = false;
		$outcome         = $this->upgrader( $steps, $versions, $lock )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( 3, $versions->stored );
		$this->assertSame( array( 1, 2, 3 ), array_keys( $this->journal->done ) );
	}

	/**
	 * A failed run leaves the site unlocked.
	 */
	public function test_a_failed_run_leaves_the_site_unlocked(): void {
		$steps           = $this->steps( 1 );
		$steps[1]->fails = true;
		$lock            = new MemoryLock();

		$this->upgrader( $steps, new MemoryVersionStore( 0 ), $lock )->run();

		$this->assertFalse( $lock->held, 'A held lock would keep the next load from trying the step again.' );
	}

	/**
	 * A step whose version was not stored is run again and not skipped.
	 */
	public function test_a_step_whose_version_was_not_stored_is_run_again_and_not_skipped(): void {
		$steps                     = $this->steps( 2 );
		$versions                  = new MemoryVersionStore( 0 );
		$versions->fail_next_write = true;

		$first = $this->upgrader( $steps, $versions )->run();
		$this->assertSame( Outcome::FAILED, $first->state );
		$this->assertSame( 0, $versions->stored );

		$this->upgrader( $steps, $versions )->run();

		$this->assertSame( array( 1, 1, 2 ), $this->journal->runs, 'Step 1 runs a second time, which is why a step must be safe to run again.' );
		$this->assertSame( 2, $versions->stored );
	}

	/**
	 * A site locked by another request runs no step.
	 */
	public function test_a_site_locked_by_another_request_runs_no_step(): void {
		$versions = new MemoryVersionStore( 0 );

		$outcome = $this->upgrader( $this->steps( 2 ), $versions, new MemoryLock( true ) )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( Outcome::BUSY, $outcome->state );
		$this->assertSame( 0, $versions->stored );
	}

	/**
	 * A stale version does not run steps another request has finished.
	 */
	public function test_a_stale_version_does_not_run_steps_another_request_has_finished(): void {
		$versions = new MemoryVersionStore( 2, 0 );

		$this->upgrader( $this->steps( 2 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( 2, $versions->stored );
	}

	/**
	 * A site ahead of this copy runs nothing and keeps its version.
	 */
	public function test_a_site_ahead_of_this_copy_runs_nothing_and_keeps_its_version(): void {
		$versions = new MemoryVersionStore( 5 );

		$outcome = $this->upgrader( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( array(), $versions->writes );
		$this->assertSame( Outcome::AHEAD, $outcome->state );
	}

	/**
	 * Steps with a gap in their numbers are refused.
	 */
	public function test_steps_with_a_gap_in_their_numbers_are_refused(): void {
		$steps = $this->steps( 3 );
		unset( $steps[2] );

		$this->expectException( \InvalidArgumentException::class );
		$this->upgrader( $steps, new MemoryVersionStore() );
	}

	/**
	 * Steps that do not start at one are refused.
	 */
	public function test_steps_that_do_not_start_at_one_are_refused(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->upgrader( array( 2 => new RecordingStep( 2, $this->journal ) ), new MemoryVersionStore() );
	}

	/**
	 * Steps listed out of order still never run out of order.
	 */
	public function test_steps_listed_out_of_order_still_never_run_out_of_order(): void {
		$steps = $this->steps( 2 );

		try {
			$this->upgrader(
				array(
					2 => $steps[2],
					1 => $steps[1],
				),
				new MemoryVersionStore( 0 )
			)->run();
		} catch ( \InvalidArgumentException $refused ) {
			$this->assertSame( array(), $this->journal->runs );
			return;
		}

		$this->assertSame( array( 1, 2 ), $this->journal->runs );
	}
}

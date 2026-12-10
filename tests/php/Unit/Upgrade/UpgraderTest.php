<?php
/**
 * Tests for the upgrade runner.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Upgrade;

use Capstan\Storage\Tables;
use Capstan\Tests\Support\FixedClock;
use Capstan\Tests\Support\Journal;
use Capstan\Tests\Support\LockRow;
use Capstan\Tests\Support\MemoryFailureStore;
use Capstan\Tests\Support\MemoryLock;
use Capstan\Tests\Support\MemoryVersionStore;
use Capstan\Tests\Support\RecordingStep;
use Capstan\Upgrade\Failure;
use Capstan\Upgrade\Outcome;
use Capstan\Upgrade\Upgrader;
use PHPUnit\Framework\TestCase;

/**
 * Schema versions and upgrades, in capstan-core.md, with decision 72 and the review of pull request 15.
 *
 * Each call to request() is one request to the site. Requests share the site's version, its lock and
 * what it remembers of a failure, as requests share a database.
 */
final class UpgraderTest extends TestCase {

	/**
	 * Fifteen minutes, in seconds (decision 72).
	 */
	private const FIFTEEN_MINUTES = 900;

	/**
	 * The time the first request runs.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * What the steps did.
	 *
	 * @var Journal
	 */
	private Journal $journal;

	/**
	 * The site's lock.
	 *
	 * @var LockRow
	 */
	private LockRow $row;

	/**
	 * What the site remembers of a failure.
	 *
	 * @var MemoryFailureStore
	 */
	private MemoryFailureStore $failures;

	/**
	 * The time.
	 *
	 * @var FixedClock
	 */
	private FixedClock $clock;

	/**
	 * Sets up an empty site.
	 */
	protected function setUp(): void {
		$this->journal  = new Journal();
		$this->row      = new LockRow();
		$this->failures = new MemoryFailureStore();
		$this->clock    = new FixedClock( self::T0 );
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
	 * An upgrader for one request to the site, with a hold on the lock of its own.
	 *
	 * @param array<int, RecordingStep> $steps    The steps.
	 * @param MemoryVersionStore        $versions The site's version.
	 * @param MemoryLock|null           $lock     This request's hold on the lock, when the test needs to see it.
	 */
	private function request( array $steps, MemoryVersionStore $versions, ?MemoryLock $lock = null ): Upgrader {
		return new Upgrader(
			$steps,
			$versions,
			$lock ?? new MemoryLock( $this->row, $this->clock ),
			$this->failures,
			new Tables( 'wp_' ),
			$this->clock
		);
	}

	/**
	 * Steps run in the order of their numbers.
	 */
	public function test_steps_run_in_the_order_of_their_numbers(): void {
		$versions = new MemoryVersionStore( 0 );

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array( 1, 2, 3 ), $this->journal->runs );
		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertTrue( $outcome->is_current() );
		$this->assertSame( 3, $versions->stored );
	}

	/**
	 * Review finding 1: the version moves from N-1 to N after step N, one step at a time, and only by
	 * the conditional move.
	 */
	public function test_the_version_moves_one_step_at_a_time_from_the_number_before(): void {
		$versions = new MemoryVersionStore( 0 );

		$this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array( 0, 1, 2 ), $versions->asked );
		$this->assertSame( array( 0, 1, 2, 3 ), $versions->history );
	}

	/**
	 * Each step runs once across two loads.
	 */
	public function test_each_step_runs_once_across_two_loads(): void {
		$versions = new MemoryVersionStore( 0 );
		$steps    = $this->steps( 3 );

		$this->request( $steps, $versions )->run();
		$second = $this->request( $steps, $versions )->run();

		$this->assertSame( array( 1, 2, 3 ), $this->journal->runs );
		$this->assertSame( Outcome::CURRENT, $second->state );
		$this->assertTrue( $second->is_current() );
		$this->assertSame( 3, $versions->stored );
	}

	/**
	 * Only the missing steps run.
	 */
	public function test_only_the_missing_steps_run(): void {
		$versions = new MemoryVersionStore( 2 );

		$this->request( $this->steps( 4 ), $versions )->run();

		$this->assertSame( array( 3, 4 ), $this->journal->runs );
		$this->assertSame( 4, $versions->stored );
	}

	/**
	 * The shipped version is the number of the last step.
	 */
	public function test_the_shipped_version_is_the_number_of_the_last_step(): void {
		$this->assertSame( 4, $this->request( $this->steps( 4 ), new MemoryVersionStore() )->shipped() );
		$this->assertSame( 0, $this->request( array(), new MemoryVersionStore() )->shipped() );
	}

	/**
	 * A failing step stops the run.
	 */
	public function test_a_failing_step_stops_the_run(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$outcome = $this->request( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertSame( array( 1, 2 ), $this->journal->runs, 'Step 3 must not run after step 2 failed.' );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertFalse( $outcome->is_current() );
		$this->assertSame( 2, $outcome->failure?->step );
	}

	/**
	 * A failing step does not move the stored version to or past itself.
	 */
	public function test_a_failing_step_does_not_move_the_stored_version_to_or_past_itself(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;
		$versions        = new MemoryVersionStore( 0 );

		$this->request( $steps, $versions )->run();

		$this->assertSame( array( 0, 1 ), $versions->history, 'No version at or past the failed step may be stored, even for a moment.' );
	}

	/**
	 * A failing step is reported and not raised, so the site still loads.
	 */
	public function test_a_failing_step_is_reported_not_raised_so_the_site_still_loads(): void {
		$steps           = $this->steps( 1 );
		$steps[1]->fails = true;

		$outcome = $this->request( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
	}

	/**
	 * A failed run leaves the site unlocked.
	 */
	public function test_a_failed_run_leaves_the_site_unlocked(): void {
		$steps           = $this->steps( 1 );
		$steps[1]->fails = true;

		$this->request( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertNull( $this->row->holder, 'A held lock would keep the next attempt from starting.' );
	}

	/**
	 * A run that finished leaves the site unlocked.
	 */
	public function test_a_finished_run_leaves_the_site_unlocked(): void {
		$this->request( $this->steps( 2 ), new MemoryVersionStore( 0 ) )->run();

		$this->assertNull( $this->row->holder );
	}

	/**
	 * A site locked by another request runs no step.
	 */
	public function test_a_site_locked_by_another_request_runs_no_step(): void {
		$this->row = LockRow::held_elsewhere( 1, self::T0 );
		$versions  = new MemoryVersionStore( 0 );

		$outcome = $this->request( $this->steps( 2 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( Outcome::BUSY, $outcome->state );
		$this->assertFalse( $outcome->is_current() );
		$this->assertSame( array( 0 ), $versions->history );
	}

	/**
	 * A stale version does not run steps another request has finished.
	 */
	public function test_a_stale_version_does_not_run_steps_another_request_has_finished(): void {
		$versions = new MemoryVersionStore( 2, 0 );

		$this->request( $this->steps( 2 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( 2, $versions->stored );
	}

	/**
	 * Review finding 1: when the conditional move does not apply, another request has moved the
	 * version. This request stops, reports busy, and runs nothing more.
	 */
	public function test_a_move_that_does_not_apply_stops_the_run_and_reports_busy(): void {
		$versions         = new MemoryVersionStore( 0 );
		$steps            = $this->steps( 3 );
		$steps[1]->during = static function () use ( $versions ): void {
			$versions->stored    = 1;
			$versions->history[] = 1;
		};

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::BUSY, $outcome->state );
		$this->assertSame( array( 1 ), $this->journal->runs, 'Nothing more runs once the move did not apply.' );
		$this->assertSame( array( 0, 1 ), $versions->history, 'The version is never written outside the conditional move.' );
	}

	/**
	 * A request whose lock was taken over between two steps starts no further step.
	 */
	public function test_a_request_whose_lock_was_taken_over_starts_no_further_step(): void {
		$versions         = new MemoryVersionStore( 0 );
		$steps            = $this->steps( 3 );
		$row              = $this->row;
		$clock            = $this->clock;
		$steps[1]->during = static function () use ( $row, $clock ): void {
			$row->abandoned = true;
			( new MemoryLock( $row, $clock ) )->acquire();
		};

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( array( 1 ), $this->journal->runs );
		$this->assertFalse( $outcome->is_current() );
		$this->assertLessThanOrEqual( 1, $versions->stored );
	}

	/**
	 * Round two, item 3: a second request takes the lock over while the first is inside a step, and
	 * finishes the upgrade. The first must not move the version back, and must start no step after
	 * the second has finished a later one.
	 */
	public function test_a_lock_lost_inside_a_step_never_moves_the_version_back_or_reruns_a_later_step(): void {
		$versions = new MemoryVersionStore( 0 );
		$steps    = $this->steps( 3 );
		$second   = array();

		$steps[2]->during = function () use ( $steps, $versions, &$second ): void {
			// The first request is inside step 2 when the second finds its lock left too long, as if it had died.
			$this->clock->time   += self::FIFTEEN_MINUTES + 60;
			$this->row->abandoned = true;
			for ( $request = 0; $request < 3 && $versions->stored < 3; $request++ ) {
				$second[] = $this->request( $steps, $versions )->run();
			}
		};

		$first = $this->request( $steps, $versions )->run();

		$this->assertNotSame( array(), $second );
		$this->assertSame( 3, $versions->stored, 'The second request finished the upgrade.' );
		$this->assertSame( array( 0, 1, 2, 3 ), $versions->history, 'The version only ever moved forward, one step at a time.' );
		$this->assertSame( array( 1, 2, 2, 3 ), $this->journal->runs, 'The first request started nothing after the second finished step 3.' );
		$this->assertSame( Outcome::BUSY, $first->state );
		$this->assertNull( $this->failures->stored, 'The upgrade finished, so no failure is remembered.' );
	}

	/**
	 * A site ahead of this copy runs nothing and keeps its version (decision 73).
	 */
	public function test_a_site_ahead_of_this_copy_runs_nothing_and_keeps_its_version(): void {
		$versions = new MemoryVersionStore( 5 );

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( array(), $versions->asked );
		$this->assertSame( Outcome::AHEAD, $outcome->state );
		$this->assertFalse( $outcome->is_current() );
	}

	/**
	 * Steps with a gap in their numbers are refused.
	 */
	public function test_steps_with_a_gap_in_their_numbers_are_refused(): void {
		$steps = $this->steps( 3 );
		unset( $steps[2] );

		$this->expectException( \InvalidArgumentException::class );
		$this->request( $steps, new MemoryVersionStore() );
	}

	/**
	 * Steps that do not start at one are refused.
	 */
	public function test_steps_that_do_not_start_at_one_are_refused(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->request( array( 2 => new RecordingStep( 2, $this->journal ) ), new MemoryVersionStore() );
	}

	/**
	 * Steps listed out of order still never run out of order.
	 */
	public function test_steps_listed_out_of_order_still_never_run_out_of_order(): void {
		$steps = $this->steps( 2 );

		try {
			$this->request(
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

	/**
	 * Decision 72: a failed step is remembered, with its number and the time.
	 */
	public function test_a_failed_step_is_remembered_with_its_number_and_the_time(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$this->request( $steps, new MemoryVersionStore( 0 ) )->run();

		$this->assertNotNull( $this->failures->stored );
		$this->assertSame( 2, $this->failures->stored->step );
		$this->assertSame( self::T0, $this->failures->stored->at );
	}

	/**
	 * Decision 72: what is remembered is the step's number and the time, and nothing that could hold
	 * the error's message.
	 */
	public function test_what_is_remembered_holds_no_error_message(): void {
		$names = array_map(
			static fn( \ReflectionProperty $property ): string => $property->getName(),
			( new \ReflectionClass( Failure::class ) )->getProperties()
		);

		$this->assertSame( array( 'step', 'at' ), $names );
	}

	/**
	 * Decision 72: a step whose version could not be stored has failed, and is run again on a later
	 * attempt rather than skipped.
	 */
	public function test_a_step_whose_version_was_not_stored_has_failed_and_runs_again_later(): void {
		$steps                       = $this->steps( 2 );
		$versions                    = new MemoryVersionStore( 0 );
		$versions->fail_next_advance = true;

		$first = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::FAILED, $first->state );
		$this->assertSame( 0, $versions->stored );
		$this->assertSame( 1, $this->failures->stored?->step );

		$this->clock->time += self::FIFTEEN_MINUTES;
		$this->request( $steps, $versions )->run();

		$this->assertSame( array( 1, 1, 2 ), $this->journal->runs, 'Step 1 runs a second time, which is why a step must be safe to run again.' );
		$this->assertSame( 2, $versions->stored );
	}

	/**
	 * Decision 72: the failure is still known on the next request, which runs nothing and does not
	 * take the lock while it is too soon to try again.
	 */
	public function test_the_next_request_knows_of_the_failure_and_runs_nothing_inside_fifteen_minutes(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 0 );
		$steps[2]->fails = true;
		$this->request( $steps, $versions )->run();
		$steps[2]->fails = false;
		$runs            = $this->journal->runs;
		$taken           = $this->row->taken;

		foreach ( array( 1, 60, self::FIFTEEN_MINUTES - 1 ) as $later ) {
			$this->clock->time = self::T0 + $later;

			$outcome = $this->request( $steps, $versions )->run();

			$this->assertSame( Outcome::WAITING, $outcome->state, $later . ' seconds after the failure.' );
			$this->assertFalse( $outcome->is_current() );
			$this->assertSame( 2, $outcome->failure?->step, 'The outcome carries what is remembered, for the notice.' );
		}

		$this->assertSame( $runs, $this->journal->runs, 'No step is tried inside 15 minutes.' );
		$this->assertSame( $taken, $this->row->taken, 'A request that is told to wait does not take the lock.' );
		$this->assertSame( 1, $versions->stored );
	}

	/**
	 * Decision 72: 15 minutes after the failed attempt the step is tried again, and its success
	 * clears what was remembered.
	 */
	public function test_the_step_is_tried_again_after_fifteen_minutes_and_success_clears_the_failure(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 0 );
		$steps[2]->fails = true;
		$this->request( $steps, $versions )->run();
		$steps[2]->fails = false;

		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES;
		$outcome           = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( array( 1, 2, 2, 3 ), $this->journal->runs );
		$this->assertSame( 3, $versions->stored );
		$this->assertNull( $this->failures->stored, 'A success clears what was remembered.' );
		$this->assertNull( $outcome->failure );
	}

	/**
	 * Decision 72: a retry that fails again is remembered again, with the time of the new attempt.
	 */
	public function test_a_retry_that_fails_again_is_remembered_from_the_new_attempt(): void {
		$steps           = $this->steps( 2 );
		$versions        = new MemoryVersionStore( 0 );
		$steps[2]->fails = true;
		$this->request( $steps, $versions )->run();

		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES + 30;
		$this->request( $steps, $versions )->run();

		$this->assertSame( 2, $this->failures->stored?->step );
		$this->assertSame( self::T0 + self::FIFTEEN_MINUTES + 30, $this->failures->stored->at );

		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES + 60;
		$this->assertSame( Outcome::WAITING, $this->request( $steps, $versions )->run()->state, 'The 15 minutes count from the latest attempt.' );
	}

	/**
	 * Decision 72: when a later step fails after the remembered one succeeded, the later one is what
	 * is remembered.
	 */
	public function test_a_later_failure_replaces_the_one_remembered(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 0 );
		$steps[2]->fails = true;
		$this->request( $steps, $versions )->run();

		$steps[2]->fails   = false;
		$steps[3]->fails   = true;
		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES;
		$outcome           = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 3, $this->failures->stored?->step );
		$this->assertSame( 2, $versions->stored );
	}

	/**
	 * Decision 72: a run that died counts as failed. A lock left behind that names the step its
	 * holder was starting is that step's failure, so the step is not started again inside 15 minutes
	 * of when the dead run was last known to be at work.
	 */
	public function test_a_stale_lock_that_names_a_step_counts_as_that_steps_failure(): void {
		$this->row = LockRow::held_elsewhere( 2, self::T0 - 100, true );
		$versions  = new MemoryVersionStore( 1 );
		$steps     = $this->steps( 3 );

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( array(), $this->journal->runs, 'The step the dead run was inside is not started again at once.' );
		$this->assertFalse( $outcome->is_current() );
		$this->assertSame( 2, $outcome->failure?->step );
		$this->assertSame( 2, $this->failures->stored?->step, 'The failure is remembered for later requests and for the notice.' );
		$this->assertSame( 1, $versions->stored );
	}

	/**
	 * Decision 72: the step a dead run was inside is tried again once 15 minutes have passed.
	 */
	public function test_the_step_a_dead_run_was_inside_is_tried_again_after_fifteen_minutes(): void {
		$this->row = LockRow::held_elsewhere( 2, self::T0 - 100, true );
		$versions  = new MemoryVersionStore( 1 );
		$steps     = $this->steps( 3 );
		$this->request( $steps, $versions )->run();

		$this->clock->time    = self::T0 + self::FIFTEEN_MINUTES;
		$this->row->abandoned = true;
		$outcome              = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( array( 2, 3 ), $this->journal->runs );
		$this->assertNull( $this->failures->stored );
	}

	/**
	 * Decision 72: the notice stays until the step succeeds, so a request that finds another one
	 * upgrading still carries what the site remembers.
	 */
	public function test_a_busy_request_still_carries_the_remembered_failure(): void {
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 - 2 * self::FIFTEEN_MINUTES ) );
		$this->row      = LockRow::held_elsewhere( 2, self::T0 );

		$outcome = $this->request( $this->steps( 3 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( Outcome::BUSY, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step );
	}

	/**
	 * A remembered failure of a step that has since finished says nothing: the site is current.
	 */
	public function test_a_remembered_failure_of_a_finished_step_says_nothing(): void {
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 - 60 ) );

		$outcome = $this->request( $this->steps( 3 ), new MemoryVersionStore( 3 ) )->run();

		$this->assertTrue( $outcome->is_current() );
		$this->assertSame( array(), $this->journal->runs );
	}

	/*
	 * Round three, review two finding 1: two requests at once, each with its own copy of the options.
	 */

	/**
	 * Decision 72: a request that saw a failure as due before another request retried it and failed
	 * again does not run the step again seconds later. It reads the failure again under the lock.
	 */
	public function test_a_failure_seen_stale_before_the_lock_is_read_again_under_it(): void {
		$steps          = $this->steps( 3 );
		$versions       = new MemoryVersionStore( 1 );
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 ) );

		// Request B loaded its options at T0 + 900, when the failure from T0 was due.
		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES;
		$this->failures->freeze_recall();

		// Request A, at the same moment, retries step 2, which fails again.
		$steps[2]->fails = true;
		$retry           = $this->request( $steps, $versions )->run();
		$this->assertSame( Outcome::FAILED, $retry->state, 'The situation was not set up.' );
		$this->assertSame( self::T0 + self::FIFTEEN_MINUTES, $this->failures->stored?->at );
		$steps[2]->fails = false;

		// Request B goes on, seconds later, with the failure from T0 still in its copy.
		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES + 5;
		$outcome           = $this->request( $steps, $versions )->run();

		$this->assertSame( array( 2 ), $this->journal->runs, 'Step 2 ran once, in request A, and not again 5 seconds later.' );
		$this->assertFalse( $outcome->is_current() );
		$this->assertSame( 1, $versions->stored );
		$this->assertSame( self::T0 + self::FIFTEEN_MINUTES, $this->failures->stored->at, 'The failure is still timed from request A\'s attempt.' );
		$this->assertNull( $this->row->holder, 'Request B let the lock go.' );
	}

	/*
	 * Round three, review two finding 2: a stored version that cannot be read.
	 */

	/**
	 * A stored version that is not a version is not taken for 0, which would run every step again on
	 * a site that already has them. Nothing runs, and the site is not current.
	 */
	public function test_an_unreadable_stored_version_runs_no_step_and_is_not_taken_for_zero(): void {
		$versions             = new MemoryVersionStore( 2 );
		$versions->unreadable = true;

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs, 'No step runs again on a site whose version cannot be read.' );
		$this->assertSame( array(), $versions->asked, 'The version is never moved.' );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertFalse( $outcome->is_current() );
		$this->assertNull( $outcome->version, 'The outcome says the version could not be read.' );
		$this->assertNull( $this->row->holder );
	}

	/**
	 * A version that reads cheaply but cannot be read again under the lock runs no step, and the lock
	 * is let go.
	 */
	public function test_a_version_that_cannot_be_read_under_the_lock_runs_no_step(): void {
		$versions                = new MemoryVersionStore( 0 );
		$versions->reload_raises = true;

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( array(), $versions->asked );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertNull( $this->row->holder, 'The lock is let go.' );
	}

	/*
	 * Round three, review two finding 3: storage that raises inside the upgrader. run() never raises,
	 * and a storage error is a failure, never "another request is upgrading".
	 */

	/**
	 * A lock that could not be written is a failure and not busy, or the site would never run a step
	 * and never say why. Decision 80: it is shown as the next step, which did not finish.
	 */
	public function test_a_lock_that_could_not_be_written_is_a_failure_of_the_next_step_and_not_busy(): void {
		$lock                 = new MemoryLock( $this->row, $this->clock );
		$lock->acquire_raises = true;
		$versions             = new MemoryVersionStore( 1 );

		$outcome = $this->request( $this->steps( 3 ), $versions, $lock )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertNotSame( Outcome::BUSY, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step, 'The next step is the one that did not finish.' );
		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( 1, $versions->stored );
		// Round five, follow-up 3 (choice 5): the failure is remembered, so the next request waits 15 minutes.
		$this->assertEquals( new Failure( 2, self::T0 ), $this->failures->stored, 'Step 2 is remembered, at the time of the attempt.' );
	}

	/**
	 * Round five, follow-up 3 (choice 5): because a lock that could not be written is remembered, the
	 * next request inside 15 minutes tries no write and runs nothing.
	 */
	public function test_a_lock_that_could_not_be_written_makes_the_next_request_wait(): void {
		$lock                 = new MemoryLock( $this->row, $this->clock );
		$lock->acquire_raises = true;
		$versions             = new MemoryVersionStore( 1 );
		$this->request( $this->steps( 3 ), $versions, $lock )->run();

		$this->clock->time = self::T0 + self::FIFTEEN_MINUTES - 1;
		$later             = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( Outcome::WAITING, $later->state );
		$this->assertSame( array(), $this->journal->runs );
	}

	/**
	 * A renewal that raises before a step stops the run before that step, and decision 80 shows it as
	 * that step, which did not finish.
	 */
	public function test_a_renewal_that_raises_stops_the_run_before_the_step(): void {
		$lock                  = new MemoryLock( $this->row, $this->clock );
		$lock->renew_raises_at = 2;
		$versions              = new MemoryVersionStore( 0 );

		$outcome = $this->request( $this->steps( 3 ), $versions, $lock )->run();

		$this->assertSame( array( 1 ), $this->journal->runs, 'Step 2 never started.' );
		$this->assertSame( 1, $versions->stored );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step );
		$this->assertSame( 2, $this->failures->stored?->step, 'The failure is remembered, so the next request waits.' );
		$this->assertNull( $this->row->holder, 'The lock is let go.' );
	}

	/**
	 * A record of failures that cannot be read under the lock runs no step, and the lock is let go.
	 */
	public function test_a_record_of_failures_that_cannot_be_read_under_the_lock_runs_no_step(): void {
		$this->failures->reload_raises = true;
		$versions                      = new MemoryVersionStore( 0 );

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( array(), $this->journal->runs );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 0, $versions->stored );
		$this->assertNull( $this->row->holder );
	}

	/**
	 * A failure that cannot be remembered is still reported on this request, and the lock is let go.
	 */
	public function test_a_failure_that_cannot_be_remembered_is_still_reported(): void {
		$this->failures->remember_raises = true;
		$steps                           = $this->steps( 3 );
		$steps[2]->fails                 = true;
		$versions                        = new MemoryVersionStore( 0 );

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step );
		$this->assertSame( array( 1, 2 ), $this->journal->runs );
		$this->assertSame( 1, $versions->stored );
		$this->assertNull( $this->row->holder );
	}

	/**
	 * A dead run's failure that cannot be remembered, when its lock is taken over, is still reported,
	 * no step runs, and the lock is let go.
	 */
	public function test_a_dead_runs_failure_that_cannot_be_remembered_is_still_reported(): void {
		$this->row                       = LockRow::held_elsewhere( 2, self::T0 - 100, true );
		$this->failures->remember_raises = true;
		$versions                        = new MemoryVersionStore( 1 );

		try {
			$outcome = $this->request( $this->steps( 3 ), $versions )->run();
		} catch ( \Throwable $raised ) {
			$this->fail( 'run() raised: ' . get_class( $raised ) );
		}

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step );
		$this->assertSame( array(), $this->journal->runs );
		$this->assertNull( $this->row->holder );
	}

	/**
	 * It never raises: the same holds for every storage error at once.
	 */
	public function test_run_never_raises_whatever_the_storage_does(): void {
		foreach ( array( 'acquire', 'renew', 'read', 'reload', 'advance', 'failures', 'remember' ) as $case ) {
			$this->setUp();
			$lock     = new MemoryLock( $this->row, $this->clock );
			$versions = new MemoryVersionStore( 0 );
			switch ( $case ) {
				case 'acquire':
					$lock->acquire_raises = true;
					break;
				case 'renew':
					$lock->renew_raises_at = 2;
					break;
				case 'read':
					$versions->unreadable = true;
					break;
				case 'reload':
					$versions->reload_raises = true;
					break;
				case 'advance':
					$versions->fail_next_advance = true;
					break;
				case 'failures':
					$this->failures->reload_raises = true;
					break;
				case 'remember':
					$this->failures->remember_raises = true;
					$versions->fail_next_advance     = true;
					break;
			}

			try {
				$outcome = $this->request( $this->steps( 2 ), $versions, $lock )->run();
			} catch ( \Throwable $raised ) {
				$this->fail( 'run() raised when ' . $case . ' raised: ' . get_class( $raised ) );
			}

			$this->assertSame( Outcome::FAILED, $outcome->state, 'When ' . $case . ' raised.' );
			$this->assertNull( $this->row->holder, 'The lock is let go when ' . $case . ' raised.' );
		}
	}

	/*
	 * Round three: decision 80, how a run that died is timed.
	 */

	/**
	 * Decision 80: a run that died is timed from the last moment it was known to be alive, which is
	 * its last renewal of the lock, and not from when the next request found it.
	 */
	public function test_a_dead_run_is_timed_from_its_last_renewal(): void {
		$renewed   = self::T0 - 600;
		$this->row = LockRow::held_elsewhere( 2, $renewed, true );
		$versions  = new MemoryVersionStore( 1 );
		$steps     = $this->steps( 3 );

		$this->request( $steps, $versions )->run();

		$this->assertSame( $renewed, $this->failures->stored?->at, 'The failure is timed from the last renewal.' );

		$this->clock->time = $renewed + self::FIFTEEN_MINUTES - 1;
		$this->assertSame( Outcome::WAITING, $this->request( $steps, $versions )->run()->state );

		$this->clock->time = $renewed + self::FIFTEEN_MINUTES;
		$outcome           = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state, '15 minutes after the last renewal, before 15 minutes after it was found.' );
		$this->assertSame( array( 2, 3 ), $this->journal->runs );
	}

	/*
	 * Round five, review four: a remembered failure is replaced only by a later one (choice 30). A
	 * request that was overtaken still reports its own failure (choice 31), and gives up on storing
	 * it after three offers (choice 32).
	 */

	/**
	 * Review four, finding 1, as the review ran it. Request A is inside step 2 for more than 15
	 * minutes. Request B takes the lock over, finishes step 2, and step 3 raises. A's step 2 then
	 * raises. B's record of step 3 stays, so request C, 15 seconds after step 3 failed, waits
	 * (decision 72) and does not run step 3 again.
	 */
	public function test_an_overtaken_request_that_fails_leaves_the_later_steps_failure_and_the_next_request_waits(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 1 );
		$steps[3]->fails = true;
		$second          = null;

		$steps[2]->during = function () use ( $steps, $versions, &$second ): void {
			// A has been inside step 2 for 16 minutes when B finds its lock and takes it over.
			$this->clock->time    = self::T0 + 960;
			$this->row->abandoned = true;
			$second               = $this->request( $steps, $versions )->run();

			// Five seconds later, A's step 2 raises.
			$this->clock->time = self::T0 + 965;
			$steps[2]->fails   = true;
		};

		$first = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::FAILED, $second?->state, 'The situation was not set up: B\'s step 3 failed.' );
		$this->assertSame( 2, $versions->stored, 'B finished step 2.' );
		$this->assertSame( array( 2, 2, 3 ), $this->journal->runs );
		$this->assertSame( 3, $this->failures->stored?->step, 'A\'s failure of step 2 did not replace B\'s failure of step 3.' );
		$this->assertSame( self::T0 + 960, $this->failures->stored->at );

		$this->assertSame( Outcome::FAILED, $first->state, 'Choice 31: A still reports its own failure.' );
		$this->assertSame( 2, $first->failure?->step );

		$steps[2]->fails   = false;
		$this->clock->time = self::T0 + 975;
		$third             = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::WAITING, $third->state, 'C waits 15 minutes from step 3\'s failure.' );
		$this->assertSame( 3, $third->failure?->step );
		$this->assertSame( array( 2, 2, 3 ), $this->journal->runs, 'C ran nothing.' );
	}

	/**
	 * Choice 30, and the round-five table: an overtaken request whose step then succeeds does not
	 * forget the later step's failure, which another request wrote after this one read the record.
	 */
	public function test_an_overtaken_request_whose_step_succeeds_does_not_forget_a_later_failure(): void {
		$steps           = $this->steps( 3 );
		$versions        = new MemoryVersionStore( 1 );
		$this->failures  = new MemoryFailureStore( new Failure( 2, self::T0 - self::FIFTEEN_MINUTES ) );
		$steps[3]->fails = true;

		$steps[2]->during = function () use ( $steps, $versions ): void {
			$this->clock->time    = self::T0 + 960;
			$this->row->abandoned = true;
			$this->request( $steps, $versions )->run();
			$this->clock->time = self::T0 + 965;
		};

		$this->request( $steps, $versions )->run();

		$this->assertSame( 3, $this->failures->stored?->step, 'Step 3\'s failure is still remembered.' );
		$this->assertSame( self::T0 + 960, $this->failures->stored->at );
	}

	/**
	 * The round-five table: when a step succeeds, the request forgets only the record it read. One
	 * that another request wrote while the step ran is not the one named, and stays.
	 */
	public function test_a_request_whose_step_succeeds_forgets_only_the_record_it_read(): void {
		$steps          = $this->steps( 2 );
		$versions       = new MemoryVersionStore( 1 );
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 - self::FIFTEEN_MINUTES ) );
		$written        = new Failure( 2, self::T0 + 5 );

		$steps[2]->during = function () use ( $written ): void {
			$this->failures->stored = $written;
		};

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state, 'The situation was not set up.' );
		$this->assertSame( $written, $this->failures->stored );
	}

	/**
	 * Review four, finding 1, the rarer case at the lock (choice 36): a request whose cached version
	 * is out of date cannot write the lock. The failure it records, of the step after the cached
	 * version, does not replace another request's failure of a later step.
	 */
	public function test_a_lock_that_could_not_be_written_from_a_cached_version_leaves_a_later_failure(): void {
		$later                = new Failure( 3, self::T0 - 60 );
		$this->failures       = new MemoryFailureStore( null );
		$lock                 = new MemoryLock( $this->row, $this->clock );
		$lock->acquire_raises = true;
		$this->failures->freeze_recall();
		$this->failures->stored = $later;

		$outcome = $this->request( $this->steps( 3 ), new MemoryVersionStore( 2, 1 ), $lock )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step, 'Choice 31: it reports its own failure.' );
		$this->assertSame( $later, $this->failures->stored, 'The failure of step 3 stays.' );
		$this->assertSame( array(), $this->journal->runs );
	}

	/**
	 * Choice 30: a failure of a later step replaces the one remembered whatever the two times say,
	 * because a step runs only after the one before it finished.
	 */
	public function test_a_failure_of_a_later_step_replaces_one_dated_after_it(): void {
		$this->failures  = new MemoryFailureStore( new Failure( 2, self::T0 + 100 ) );
		$steps           = $this->steps( 3 );
		$steps[3]->fails = true;

		$this->request( $steps, new MemoryVersionStore( 2 ) )->run();

		$this->assertSame( 3, $this->failures->stored?->step );
		$this->assertSame( self::T0, $this->failures->stored->at );
	}

	/**
	 * Choice 30, the same step: when another request remembered a later failure of the same step
	 * between this request's read and its write, the later one stays.
	 */
	public function test_a_later_failure_of_the_same_step_written_between_the_read_and_the_write_stays(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;
		$later           = new Failure( 2, self::T0 + 5 );

		$this->failures->between = static function ( MemoryFailureStore $store ) use ( $later ): void {
			$store->stored = $later;
		};

		$outcome = $this->request( $steps, new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( self::T0, $outcome->failure?->at, 'It reports its own attempt.' );
		$this->assertSame( $later, $this->failures->stored, 'The later failure stays.' );
	}

	/**
	 * Choice 30: a failure of a later step that another request wrote between this request's read
	 * and its write stays, even when it carries the same time as the record this request read.
	 */
	public function test_a_later_steps_failure_written_between_the_read_and_the_write_stays_whatever_its_time(): void {
		$read            = new Failure( 2, self::T0 - 2 * self::FIFTEEN_MINUTES );
		$later           = new Failure( 3, $read->at );
		$this->failures  = new MemoryFailureStore( $read );
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$this->failures->between = static function ( MemoryFailureStore $store ) use ( $later ): void {
			$store->stored = $later;
		};

		$this->request( $steps, new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( $later, $this->failures->stored );
	}

	/**
	 * Choice 30, the same step: when another request remembered an earlier failure of the same step
	 * between this request's read and its write, this request reads again and its own later one
	 * replaces it.
	 */
	public function test_an_earlier_failure_written_between_the_read_and_the_write_is_replaced_after_reading_again(): void {
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$this->failures->between = static function ( MemoryFailureStore $store ): void {
			$store->stored = new Failure( 2, self::T0 - 5 );
		};

		$this->request( $steps, new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( 2, $this->failures->stored?->step );
		$this->assertSame( self::T0, $this->failures->stored->at );
	}

	/**
	 * Choice 32: when the record changes between every read and write, the request gives up on
	 * storing its failure after three offers, still reports it, and lets the lock go.
	 */
	public function test_a_record_that_never_stops_changing_is_offered_three_writes_and_the_failure_is_still_reported(): void {
		$steps                        = $this->steps( 3 );
		$steps[2]->fails              = true;
		$this->failures->keep_between = true;
		$this->failures->between      = static function ( MemoryFailureStore $store ): void {
			// Another request's failure of an earlier step, a different one each time.
			$store->stored = new Failure( 1, self::T0 - 100 - count( $store->offers ) );
		};

		try {
			$outcome = $this->request( $steps, new MemoryVersionStore( 1 ) )->run();
		} catch ( \Throwable $raised ) {
			$this->fail( 'run() raised: ' . get_class( $raised ) );
		}

		$this->assertCount( 3, $this->failures->offers );
		$this->assertSame( Outcome::FAILED, $outcome->state );
		$this->assertSame( 2, $outcome->failure?->step );
		$this->assertNull( $this->row->holder );
	}

	/**
	 * Every write to the record names what it replaces: what reload() last returned.
	 */
	public function test_every_write_names_the_record_it_replaces(): void {
		$read            = new Failure( 2, self::T0 - 2 * self::FIFTEEN_MINUTES );
		$this->failures  = new MemoryFailureStore( $read );
		$steps           = $this->steps( 3 );
		$steps[2]->fails = true;

		$this->request( $steps, new MemoryVersionStore( 1 ) )->run();

		$this->assertCount( 1, $this->failures->offers );
		$this->assertTrue( MemoryFailureStore::same( $read, $this->failures->offers[0][1] ) );
	}

	/**
	 * Review four, finding 2, and choice 6: a remembered failure of a finished step says nothing, so
	 * on a site at 2 of 3 a failure of step 2 from a minute ago does not hold back step 3.
	 */
	public function test_a_recent_failure_of_the_step_the_site_has_reached_does_not_hold_back_the_next(): void {
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 - 60 ) );
		$versions       = new MemoryVersionStore( 2 );

		$outcome = $this->request( $this->steps( 3 ), $versions )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( array( 3 ), $this->journal->runs );
		$this->assertSame( 3, $versions->stored );
		$this->assertNull( $this->failures->stored );
	}

	/**
	 * Review four, finding 5, choice 6: a record of a finished step found under the lock is forgotten,
	 * even when this request then finishes nothing itself.
	 */
	public function test_a_record_of_a_finished_step_is_forgotten_under_the_lock(): void {
		$this->failures = new MemoryFailureStore( new Failure( 1, self::T0 - 60 ) );
		$versions       = new MemoryVersionStore( 1 );
		$steps          = $this->steps( 2 );

		// Another request finishes step 2 while this one runs it, so this one finishes nothing.
		$steps[2]->during = static function () use ( $versions ): void {
			$versions->stored    = 2;
			$versions->history[] = 2;
		};

		$outcome = $this->request( $steps, $versions )->run();

		$this->assertSame( Outcome::BUSY, $outcome->state, 'The situation was not set up.' );
		$this->assertNull( $this->failures->stored, 'The record of step 1, which had finished, is gone.' );
	}

	/**
	 * Review four, finding 5, choice 9: a failure dated more than 15 minutes ahead of the clock is not
	 * believed, so the step runs now and does not wait for a date that may never come.
	 */
	public function test_a_failure_dated_more_than_fifteen_minutes_ahead_is_not_believed(): void {
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 + self::FIFTEEN_MINUTES + 1 ) );

		$outcome = $this->request( $this->steps( 2 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( Outcome::UPGRADED, $outcome->state );
		$this->assertSame( array( 2 ), $this->journal->runs );
	}

	/**
	 * Choice 9, the edge: a failure dated 15 minutes ahead, and no more, is believed.
	 */
	public function test_a_failure_dated_fifteen_minutes_ahead_is_believed(): void {
		$this->failures = new MemoryFailureStore( new Failure( 2, self::T0 + self::FIFTEEN_MINUTES ) );

		$outcome = $this->request( $this->steps( 2 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( Outcome::WAITING, $outcome->state );
		$this->assertSame( array(), $this->journal->runs );
	}

	/**
	 * Review four, finding 5, choice 30: on taking over a dead run's lock, the dead run's failure,
	 * timed from its last renewal, does not replace a later failure of the same step, and the step
	 * waits 15 minutes from that later one.
	 */
	public function test_a_dead_runs_older_time_does_not_replace_a_newer_failure_of_the_same_step(): void {
		$newer          = new Failure( 2, self::T0 - 100 );
		$this->row      = LockRow::held_elsewhere( 2, self::T0 - 1000, true );
		$this->failures = new MemoryFailureStore( null );
		$this->failures->freeze_recall();
		$this->failures->stored = $newer;

		$outcome = $this->request( $this->steps( 3 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertSame( $newer, $this->failures->stored );
		$this->assertSame( array(), $this->journal->runs, 'Step 2 failed 100 seconds ago, so it waits.' );
		$this->assertFalse( $outcome->is_current() );
	}

	/**
	 * Choice 34: on taking over a dead run's lock, a remembered failure dated more than 15 minutes
	 * ahead is not believed, and the dead run's record replaces it.
	 */
	public function test_a_dead_runs_failure_replaces_one_dated_too_far_ahead(): void {
		$this->row      = LockRow::held_elsewhere( 2, self::T0 - 100, true );
		$this->failures = new MemoryFailureStore( null );
		$this->failures->freeze_recall();
		$this->failures->stored = new Failure( 2, self::T0 + 2 * self::FIFTEEN_MINUTES );

		$this->request( $this->steps( 3 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertEquals( new Failure( 2, self::T0 - 100 ), $this->failures->stored );
	}

	/**
	 * Round five, follow-up 4, the edge of choice 34: on taking over a dead run's lock, a remembered
	 * failure dated exactly 15 minutes ahead is believed. It is later than the dead run's, so it stays.
	 */
	public function test_a_dead_runs_failure_does_not_replace_one_dated_exactly_fifteen_minutes_ahead(): void {
		$this->row      = LockRow::held_elsewhere( 2, self::T0 - 100, true );
		$this->failures = new MemoryFailureStore( null );
		$this->failures->freeze_recall();
		$this->failures->stored = new Failure( 2, self::T0 + self::FIFTEEN_MINUTES );

		$this->request( $this->steps( 3 ), new MemoryVersionStore( 1 ) )->run();

		$this->assertEquals( new Failure( 2, self::T0 + self::FIFTEEN_MINUTES ), $this->failures->stored );
	}
}

<?php
/**
 * Tests for the upgrade lock's SQL, on MySQL.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Upgrade;

use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Between;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Tests\Support\FixedClock;
use Capstan\Upgrade\Claim;
use Capstan\Upgrade\OptionLock;

/**
 * Carried from CAP-01 to issue 2, item 1: the lock's SQL on MySQL. Two connections that race for a
 * free lock: one wins. Two that race for a stale lock: one wins. release() never deletes a lock that
 * another request has since taken over. A lock left by a dead run says which step it was in.
 *
 * Only one request at a time upgrades a site (Schema versions and upgrades, capstan-core.md), and a
 * run that died counts as failed from the last moment it was known to be alive (decision 72).
 *
 * Each request is a connection of its own, with a cache of its own, and every statement commits.
 */
final class OptionLockTest extends CommittingTestCase {

	/**
	 * The lock's row.
	 */
	private const OPTION = 'capstan_upgrade_lock';

	/**
	 * A time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * Fifteen minutes, after which a lock that was not renewed is left behind.
	 */
	private const FIFTEEN_MINUTES = 900;

	/**
	 * Starts each test with no lock.
	 */
	public function set_up(): void {
		parent::set_up();
		Rows::delete( self::OPTION );
	}

	/**
	 * A lock for one request, whose clock reads the given time.
	 *
	 * @param int $time The time.
	 */
	private static function lock_at( int $time ): OptionLock {
		return new OptionLock( new FixedClock( $time ) );
	}

	/**
	 * Takes the lock in a named request.
	 *
	 * @param OptionLock $lock    The request's lock.
	 * @param string     $request The request.
	 */
	private function acquire_in( OptionLock $lock, string $request ): Claim {
		return $this->as_another_request( static fn (): Claim => $lock->acquire(), $request );
	}

	/**
	 * Leaves a lock behind as a run that died inside a step would: taken, renewed before the step,
	 * and never given up.
	 *
	 * @param int $step The step the run was starting.
	 * @param int $at   When it renewed the lock for that step.
	 */
	private function dead_run( int $step, int $at ): void {
		$clock = new FixedClock( $at - 5 );
		$lock  = new OptionLock( $clock );
		$this->assertTrue( $this->acquire_in( $lock, 'dead' )->held, 'The dead run took the lock.' );
		$clock->time = $at;
		$this->assertTrue( $this->as_another_request( static fn (): bool => $lock->renew( $step ), 'dead' ), 'The dead run renewed it.' );
	}

	/**
	 * A free lock goes to the request that asks.
	 */
	public function test_a_free_lock_is_granted_and_written(): void {
		$claim = $this->acquire_in( self::lock_at( self::T0 ), 'a' );

		$this->assertTrue( $claim->held );
		$this->assertFalse( $claim->took_over );
		$this->assertNotNull( Rows::get( self::OPTION ), 'The lock is a row in the options table.' );
	}

	/**
	 * A lock another request holds, and renews, is refused.
	 */
	public function test_a_held_lock_is_refused_to_a_second_request(): void {
		$this->acquire_in( self::lock_at( self::T0 ), 'a' );

		$claim = $this->acquire_in( self::lock_at( self::T0 + self::FIFTEEN_MINUTES - 1 ), 'b' );

		$this->assertFalse( $claim->held );
	}

	/**
	 * Two connections race for a free lock, each reading it free before the other writes: one wins.
	 */
	public function test_of_two_requests_racing_for_a_free_lock_one_wins(): void {
		$a       = self::lock_at( self::T0 );
		$b       = self::lock_at( self::T0 );
		$a_claim = null;
		$between = new Between(
			self::OPTION,
			function () use ( $a, &$a_claim ): void {
				$a_claim = $this->acquire_in( $a, 'a' );
			}
		);
		try {
			$b_claim = $this->acquire_in( $b, 'b' );
		} finally {
			$between->stop();
		}

		$this->assertTrue( $between->ran, 'Request a ran between b\'s read and its write.' );
		$this->assertInstanceOf( Claim::class, $a_claim );
		$this->assertSame( 1, (int) $a_claim->held + (int) $b_claim->held, 'Exactly one request holds the lock.' );
		$this->assertTrue( $a_claim->held, 'The request that wrote first holds it.' );
	}

	/**
	 * Two connections race for a stale lock, each reading it stale before the other takes it over:
	 * one wins. The other request runs just before this one's UPDATE, which is how a lock is taken
	 * over, so both have read the stale lock.
	 */
	public function test_of_two_requests_racing_for_a_stale_lock_one_wins(): void {
		$this->dead_run( 3, self::T0 );
		$now     = self::T0 + self::FIFTEEN_MINUTES + 100;
		$a       = self::lock_at( $now );
		$b       = self::lock_at( $now );
		$a_claim = null;
		$between = new Between(
			self::OPTION,
			function () use ( $a, &$a_claim ): void {
				$a_claim = $this->acquire_in( $a, 'a' );
			},
			'UPDATE'
		);
		try {
			$b_claim = $this->acquire_in( $b, 'b' );
		} finally {
			$between->stop();
		}

		$this->assertTrue( $between->ran, 'Request a ran between b\'s read and its write.' );
		$this->assertInstanceOf( Claim::class, $a_claim );
		$this->assertTrue( $a_claim->held, 'Request a took the lock over.' );
		$this->assertTrue( $a_claim->took_over );
		$this->assertFalse( $b_claim->held, 'Request b read a stale lock that was no longer there when it wrote.' );
	}

	/**
	 * Two connections take over a stale lock one after the other: the second finds it fresh.
	 */
	public function test_a_stale_lock_is_taken_over_once(): void {
		$this->dead_run( 3, self::T0 );
		$now = self::T0 + self::FIFTEEN_MINUTES + 100;

		$first  = $this->acquire_in( self::lock_at( $now ), 'a' );
		$second = $this->acquire_in( self::lock_at( $now ), 'b' );

		$this->assertTrue( $first->held );
		$this->assertFalse( $second->held );
	}

	/**
	 * A lock left by a dead run says which step it was in, and when it was last known to be alive.
	 */
	public function test_a_lock_left_by_a_dead_run_says_which_step_it_was_in(): void {
		$this->dead_run( 3, self::T0 );

		$claim = $this->acquire_in( self::lock_at( self::T0 + self::FIFTEEN_MINUTES + 100 ), 'a' );

		$this->assertTrue( $claim->held );
		$this->assertTrue( $claim->took_over );
		$this->assertSame( 3, $claim->step );
		$this->assertSame( self::T0, $claim->since, 'Timed from its last renewal.' );
	}

	/**
	 * A lock renewed less than 15 minutes ago is not left behind, however long ago it was taken.
	 */
	public function test_a_renewed_lock_is_not_taken_over(): void {
		$this->dead_run( 2, self::T0 );

		$claim = $this->acquire_in( self::lock_at( self::T0 + self::FIFTEEN_MINUTES - 1 ), 'a' );

		$this->assertFalse( $claim->held );
	}

	/**
	 * A release never deletes a lock that another request has since taken over.
	 */
	public function test_release_never_deletes_a_lock_another_request_took_over(): void {
		$slow = self::lock_at( self::T0 );
		$this->assertTrue( $this->acquire_in( $slow, 'slow' )->held );
		$now   = self::T0 + self::FIFTEEN_MINUTES + 100;
		$taker = self::lock_at( $now );
		$this->assertTrue( $this->acquire_in( $taker, 'taker' )->took_over );
		$taken = Rows::get( self::OPTION );

		$this->as_another_request( static fn () => $slow->release(), 'slow' );

		$this->assertSame( $taken, Rows::get( self::OPTION ), 'The row is the taker\'s, as it wrote it.' );
		$this->assertFalse( $this->acquire_in( self::lock_at( $now ), 'third' )->held, 'The lock is still held.' );
		$this->assertTrue( $this->as_another_request( static fn (): bool => $taker->renew( 1 ), 'taker' ), 'The taker still holds it.' );
	}

	/**
	 * A request whose lock was taken over learns so when it renews, and writes nothing.
	 */
	public function test_a_request_whose_lock_was_taken_over_cannot_renew_it(): void {
		$slow = self::lock_at( self::T0 );
		$this->acquire_in( $slow, 'slow' );
		$this->acquire_in( self::lock_at( self::T0 + self::FIFTEEN_MINUTES + 100 ), 'taker' );
		$taken = Rows::get( self::OPTION );

		$renewed = $this->as_another_request( static fn (): bool => $slow->renew( 2 ), 'slow' );

		$this->assertFalse( $renewed );
		$this->assertSame( $taken, Rows::get( self::OPTION ) );
	}

	/**
	 * A request gives up its own lock, and the next request is granted it.
	 */
	public function test_release_gives_up_the_requests_own_lock(): void {
		$a = self::lock_at( self::T0 );
		$this->acquire_in( $a, 'a' );

		$this->as_another_request( static fn () => $a->release(), 'a' );

		$this->assertNull( Rows::get( self::OPTION ) );
		$this->assertTrue( $this->acquire_in( self::lock_at( self::T0 ), 'b' )->held );
	}

	/**
	 * Renewal keeps the lock alive: a lock renewed at T0 + 10 minutes is fresh at T0 + 20 minutes.
	 */
	public function test_renewal_keeps_the_lock_from_being_taken_over(): void {
		$clock = new FixedClock( self::T0 );
		$a     = new OptionLock( $clock );
		$this->acquire_in( $a, 'a' );
		$clock->time = self::T0 + 600;
		$this->as_another_request( static fn (): bool => $a->renew( 1 ), 'a' );

		$claim = $this->acquire_in( self::lock_at( self::T0 + 1200 ), 'b' );

		$this->assertFalse( $claim->held );
	}

	/*
	 * Follow-up 1 of the review of #22 (issue #23): the lock's edges. A run that died counts as
	 * failed from the last moment it was known to be alive, and its step is tried again once that
	 * moment is 15 minutes old (decision 72). A lock that cannot say when it was last alive must not
	 * keep every later request out for good.
	 */

	/**
	 * A lock last renewed exactly 15 minutes ago is left behind: "once that moment is 15 minutes old"
	 * (decision 72). One second sooner it is still held, which test_a_renewed_lock_is_not_taken_over
	 * shows.
	 */
	public function test_a_lock_renewed_exactly_15_minutes_ago_is_taken_over(): void {
		$this->dead_run( 3, self::T0 );

		$claim = $this->acquire_in( self::lock_at( self::T0 + self::FIFTEEN_MINUTES ), 'a' );

		$this->assertTrue( $claim->held, 'The lock is taken over at 15 minutes, not one second later.' );
		$this->assertTrue( $claim->took_over );
		$this->assertSame( 3, $claim->step );
		$this->assertSame( self::T0, $claim->since );
	}

	/**
	 * A lock dated far ahead of this request's clock, as a server with a wrong clock would write it,
	 * is taken over. Read as fresh, it would stay fresh for as long as it is dated ahead, and keep
	 * every request out, so no step would run and no failure would be remembered.
	 */
	public function test_a_lock_dated_far_ahead_is_taken_over(): void {
		$this->dead_run( 3, self::T0 + 86_400 );

		$claim = $this->acquire_in( self::lock_at( self::T0 ), 'a' );

		$this->assertTrue( $claim->held, 'A lock dated a day ahead does not keep the site out.' );
		$this->assertTrue( $claim->took_over );
		$this->assertSame( 3, $claim->step );
	}

	/**
	 * A lock dated a little ahead, as a server whose clock runs a minute fast writes it, is a lock a
	 * live run holds, and is refused. The rule above takes over only a lock that cannot be a live
	 * run's.
	 */
	public function test_a_lock_dated_a_minute_ahead_is_still_held(): void {
		$this->dead_run( 3, self::T0 + 60 );

		$claim = $this->acquire_in( self::lock_at( self::T0 ), 'a' );

		$this->assertFalse( $claim->held );
	}

	/**
	 * The edge of a lock dated ahead, as Rob settled it after the first review of #25: a lock dated up
	 * to 15 minutes ahead is held, and one dated further ahead is taken over. One second either side.
	 */
	public function test_a_lock_dated_15_minutes_ahead_is_held_and_one_second_more_is_taken_over(): void {
		$this->dead_run( 3, self::T0 + self::FIFTEEN_MINUTES );

		$this->assertFalse( $this->acquire_in( self::lock_at( self::T0 ), 'a' )->held, 'Dated exactly 15 minutes ahead, it is held.' );

		Rows::delete( self::OPTION );
		$this->dead_run( 3, self::T0 + self::FIFTEEN_MINUTES + 1 );

		$claim = $this->acquire_in( self::lock_at( self::T0 ), 'b' );
		$this->assertTrue( $claim->held, 'Dated 15 minutes and a second ahead, it is taken over.' );
		$this->assertTrue( $claim->took_over );
	}

	/**
	 * A lock whose time cannot be read is left behind, and the next request takes it over. Each value
	 * is one a run of other code, or a damaged row, could leave.
	 */
	public function test_a_lock_with_no_readable_time_is_taken_over(): void {
		$rows = array(
			'no time'          => '{"step":3,"token":"left"}',
			'a null time'      => '{"at":null,"step":3,"token":"left"}',
			'a time in words'  => '{"at":"soon","step":3,"token":"left"}',
			'a time in a list' => '{"at":[1800000000],"step":3,"token":"left"}',
			'not JSON'         => 'locked',
			'a JSON string'    => '"1800000000"',
		);
		foreach ( $rows as $what => $row ) {
			Rows::put( self::OPTION, $row );

			$claim = $this->acquire_in( self::lock_at( self::T0 ), 'a-' . sanitize_key( $what ) );

			$this->assertTrue( $claim->held, "A lock with $what is taken over." );
			$this->assertNotSame( $row, Rows::get( self::OPTION ), "The row with $what is now this request's." );
			$this->assertFalse( $this->acquire_in( self::lock_at( self::T0 ), 'b-' . sanitize_key( $what ) )->held, "After a lock with $what is taken over, it is held." );
			Rows::delete( self::OPTION );
		}
	}
}

<?php
/**
 * Brings a site's schema up to the version this copy ships.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

use Capstan\Storage\Tables;

/**
 * Brings a site's schema up to the version this copy ships, one numbered step at a time.
 *
 * It needs no WordPress: the version, the lock, the record of failures and the clock are behind
 * interfaces. It does not know the site's data mode either. Whoever builds it decides whether it runs.
 *
 * What it holds to, whatever a step does:
 *
 * - Steps run in the order of their numbers. The list must be numbered 1, 2, 3 and so on, or it is refused.
 * - The stored version only moves from a step's number minus one to that step's number, after the
 *   step returned, by VersionStore::advance(). When that move does not apply, another request has
 *   moved the version, and this one stops. The version therefore never moves back and never skips
 *   a step, even when this request was taken for dead and its lock was taken over.
 * - A step that raises anything stops the run. The version stays at the last step that finished.
 * - A step that did not finish is remembered: its number and the time, and never what it raised.
 *   That covers a step that raised, a step whose version could not be stored, and a run that died,
 *   which the next request learns of from the lock it left behind.
 * - What is remembered is replaced only by a later failure: of a later step, or of the same step at a
 *   later time. It is written by FailureStore::remember() and removed by FailureStore::forget(),
 *   which name the record they replace and apply only while that is still what is stored. A request
 *   that was taken for dead therefore cannot put its own failure, of a step that another request
 *   has since finished, in place of that request's later one, and cannot remove a record it never saw.
 * - Nothing is tried again sooner than RETRY_AFTER seconds after a failed attempt.
 * - Only a request that holds the lock starts a step, and it reads the version and the remembered
 *   failure again once it holds it, so two requests that both saw an old version, or both saw that
 *   a retry was due, do not both run.
 * - A stored version this code cannot upgrade from, because it is newer or is not a version at all,
 *   runs nothing and is left as it is.
 */
final class Upgrader {

	/**
	 * How long after a failed attempt the next one may start, in seconds (decision 72).
	 */
	public const RETRY_AFTER = 900;

	/**
	 * How many times one failure is offered to the record before this request gives up on storing it.
	 *
	 * An offer is turned down only when another request wrote to the record in the moment between
	 * this request's read of it and its write. This request then reads again and decides again.
	 */
	private const OFFERS = 3;

	/**
	 * The steps, keyed by number, from 1 with no gaps.
	 *
	 * @var array<int, Step>
	 */
	private array $steps;

	/**
	 * Constructor.
	 *
	 * @param array<int, Step> $steps    Every step, keyed by its number: 1, 2, 3 and so on, in that order.
	 * @param VersionStore     $versions Where the site's schema version is kept.
	 * @param Lock             $lock     Lets one request at a time run steps on the site.
	 * @param FailureStore     $failures Where the site remembers a step that did not finish.
	 * @param Tables           $tables   Names tables with the site's prefix, for the steps.
	 * @param Clock            $clock    Tells the time.
	 * @throws \InvalidArgumentException When the steps are not numbered from 1 in order, with no gaps.
	 */
	public function __construct(
		array $steps,
		private readonly VersionStore $versions,
		private readonly Lock $lock,
		private readonly FailureStore $failures,
		private readonly Tables $tables,
		private readonly Clock $clock,
	) {
		$count = count( $steps );
		if ( $count > 0 && array_keys( $steps ) !== range( 1, $count ) ) {
			throw new \InvalidArgumentException( 'Upgrade steps are keyed by number, from 1, in order and with no gaps.' );
		}
		foreach ( $steps as $step ) {
			if ( ! $step instanceof Step ) {
				throw new \InvalidArgumentException( 'Every upgrade step implements Step.' );
			}
		}
		$this->steps = $steps;
	}

	/**
	 * The schema version this copy ships, which is the number of its last step.
	 */
	public function shipped(): int {
		return count( $this->steps );
	}

	/**
	 * Runs the steps the site is missing, unless an earlier attempt failed too recently.
	 *
	 * It never raises. Whatever goes wrong comes back as an outcome, so that the site still loads.
	 */
	public function run(): Outcome {
		try {
			$stored = $this->versions->read();
		} catch ( \Throwable $error ) {
			return Outcome::failed( null, null, $error );
		}

		$settled = $this->settled( $stored );
		if ( null !== $settled ) {
			return $settled;
		}

		// Steps are missing. Only now is the record of failures read, so a site that is current never pays for it.
		try {
			$failure = $this->standing( $this->failures->recall(), $stored );
		} catch ( \Throwable $error ) {
			return Outcome::failed( $stored, null, $error );
		}
		if ( null !== $failure && ! $this->due( $failure ) ) {
			return Outcome::waiting( $stored, $failure );
		}

		try {
			$claim = $this->lock->acquire();
		} catch ( \Throwable $error ) {
			/*
			 * This version may have come from a cache, so the step named may have finished since. The
			 * record is written only in place of an earlier failure, so one of a later step stays.
			 */
			return $this->fail( $stored, $stored + 1, $error );
		}
		if ( ! $claim->held ) {
			return Outcome::busy( $stored, $failure );
		}
		try {
			return $this->run_holding_the_lock( $claim );
		} finally {
			$this->lock->release();
		}
	}

	/**
	 * Runs the missing steps. Only a request that holds the lock gets here.
	 *
	 * @param Claim $claim How the lock was taken.
	 */
	private function run_holding_the_lock( Claim $claim ): Outcome {
		// The first reads may have come from a cache, and another request may have finished or failed since.
		try {
			$stored = $this->versions->reload();
		} catch ( \Throwable $error ) {
			return Outcome::failed( null, null, $error );
		}
		try {
			$recalled = $this->failures->reload();
		} catch ( \Throwable $error ) {
			return Outcome::failed( $stored, null, $error );
		}

		$failure = $this->standing( $recalled, $stored );
		if ( null !== $recalled && null === $failure ) {
			// It is about a step that has since finished. Only this record goes: one written since stays.
			$this->failures->forget( $recalled );
		}

		$settled = $this->settled( $stored );
		if ( null !== $settled ) {
			return $settled;
		}

		if ( $claim->took_over ) {
			/*
			 * The run that held the lock stopped renewing it, so it counts as failed. It failed in the
			 * step the lock names. When the lock names none, or names one whose version is stored, the
			 * run died between steps, and the step it did not get to is the next one.
			 */
			$died = new Failure(
				null !== $claim->step && $claim->step > $stored ? $claim->step : $stored + 1,
				$claim->since ?? $this->clock->now()
			);
			try {
				// A later failure than the run's last renewal stays, and is then what holds the next attempt back.
				$failure = $this->record( $died );
			} catch ( \Throwable $error ) {
				return Outcome::failed( $stored, $died, $error );
			}
		}
		if ( null !== $failure && ! $this->due( $failure ) ) {
			return Outcome::waiting( $stored, $failure );
		}

		$shipped = $this->shipped();
		for ( $number = $stored + 1; $number <= $shipped; ++$number ) {
			try {
				$held = $this->lock->renew( $number );
			} catch ( \Throwable $error ) {
				return $this->fail( $number - 1, $number, $error );
			}
			// A lock that was taken over means another request now runs the steps. Start nothing more.
			if ( ! $held ) {
				return Outcome::busy( $number - 1, $failure );
			}

			try {
				$this->steps[ $number ]->run( $this->tables );
				$moved = $this->versions->advance( $number - 1 );
			} catch ( \Throwable $error ) {
				return $this->fail( $number - 1, $number, $error );
			}

			/*
			 * The version was no longer where this request left it, so another request has moved it:
			 * this one was taken for dead while it was inside the step. Nothing was written, and
			 * nothing more may run here.
			 */
			if ( ! $moved ) {
				return Outcome::busy( $number - 1 );
			}

			if ( null !== $failure ) {
				// Only the record this request read or wrote goes. One that another request wrote since stays.
				$this->failures->forget( $failure );
				$failure = null;
			}
		}
		return Outcome::upgraded( $shipped );
	}

	/**
	 * The outcome when a stored version leaves no step to run, or null when steps are missing.
	 *
	 * @param int $stored The site's schema version.
	 */
	private function settled( int $stored ): ?Outcome {
		$shipped = $this->shipped();
		if ( $stored === $shipped ) {
			return Outcome::current( $stored );
		}
		if ( $stored > $shipped ) {
			return Outcome::ahead( $stored );
		}
		if ( $stored < 0 ) {
			return Outcome::failed( null, null, new \UnexpectedValueException( 'A schema version is never below zero.' ) );
		}
		return null;
	}

	/**
	 * A remembered failure, when it is about a step the site still has not finished.
	 *
	 * @param Failure|null $failure What is remembered.
	 * @param int          $stored  The site's schema version.
	 */
	private function standing( ?Failure $failure, int $stored ): ?Failure {
		if ( null === $failure || ! $failure->stands_at( $stored ) ) {
			return null;
		}
		return $failure;
	}

	/**
	 * Whether enough time has passed since a failed attempt to try again.
	 *
	 * A failure dated further ahead than the wait itself was not written by a clock that agrees with
	 * this one, so it holds nothing back. Otherwise one bad date would stop every later attempt.
	 *
	 * @param Failure $failure The failed attempt.
	 */
	private function due( Failure $failure ): bool {
		$now = $this->clock->now();
		return $now >= $failure->at + self::RETRY_AFTER || $failure->at > $now + self::RETRY_AFTER;
	}

	/**
	 * Remembers that a step did not finish, unless a later failure is remembered, and reports the
	 * run as failed.
	 *
	 * The outcome names this run's own failure, whichever is remembered.
	 *
	 * @param int        $version The site's schema version, which the failure did not move.
	 * @param int        $step    The step that did not finish.
	 * @param \Throwable $error   What was raised.
	 */
	private function fail( int $version, int $step, \Throwable $error ): Outcome {
		$failure = new Failure( $step, $this->clock->now() );
		try {
			$this->record( $failure );
		} catch ( \Throwable ) {
			// It could not be stored either. This request still reports it, and the next one starts afresh.
			return Outcome::failed( $version, $failure, $error );
		}
		return Outcome::failed( $version, $failure, $error );
	}

	/**
	 * Remembers a failure, unless the site remembers a later one, and says which is remembered now.
	 *
	 * Nothing this request read earlier decides it: not the version, not an earlier read of the
	 * record, and not the lock, which another request may have taken over. The record is read here,
	 * the failure is compared with what was read, and the write applies only while that is still
	 * what is stored. When it is not, another request has written, and this one reads and compares again.
	 *
	 * @param Failure $failure The step that did not finish, and when.
	 * @return Failure What the site remembers now: the failure given, or the later one that stays.
	 * @throws \RuntimeException When the failure could not be stored.
	 */
	private function record( Failure $failure ): Failure {
		for ( $offer = 0; $offer < self::OFFERS; ++$offer ) {
			$kept = $this->failures->reload();
			if ( null !== $kept && ! $this->is_later( $failure, $kept ) ) {
				return $kept;
			}
			if ( $this->failures->remember( $failure, $kept ) ) {
				return $failure;
			}
		}
		throw new \RuntimeException( 'The failed upgrade step could not be stored.' );
	}

	/**
	 * Whether a failure is later than the one the site remembers, and so replaces it.
	 *
	 * A step runs only after the step before it has finished, so a failure of a later step is the
	 * later failure, whatever the two times say. A failure of an earlier step is about a step that
	 * has finished, so it says nothing now. It comes from a request that another one overtook, or
	 * from one that named its step from a cached version.
	 *
	 * Two failures of the same step are told apart by their times. One with the same time is the
	 * same record, and is not written again. A remembered time further ahead than the wait itself
	 * is not believed, as in due(), or one bad date would keep every later failure of the step out.
	 *
	 * @param Failure $failure The failure to remember.
	 * @param Failure $kept    What the site remembers.
	 */
	private function is_later( Failure $failure, Failure $kept ): bool {
		if ( $failure->step !== $kept->step ) {
			return $failure->step > $kept->step;
		}
		return $failure->at > $kept->at || $kept->at > $this->clock->now() + self::RETRY_AFTER;
	}
}

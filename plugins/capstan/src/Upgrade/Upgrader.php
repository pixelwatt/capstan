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
 * It needs no WordPress: the version and the lock are behind interfaces.
 *
 * What it holds to, whatever a step does:
 *
 * - Steps run in the order of their numbers. The list must be numbered 1, 2, 3 and so on, or it is refused.
 * - The stored version moves to a step's number only after that step returned, and before the next
 *   one starts. A step that finished is therefore not run again when a later one fails.
 * - A step that raises anything stops the run. The version stays at the last step that finished.
 * - Only the request that holds the lock runs a step, and it reads the version again once it holds
 *   it, so two requests that both saw an old version do not both run the same steps.
 * - A stored version this code cannot upgrade from, because it is newer or is not a version at all,
 *   runs nothing and is left as it is.
 */
final class Upgrader {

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
	 * @param Tables           $tables   Names tables with the site's prefix, for the steps.
	 * @throws \InvalidArgumentException When the steps are not numbered from 1 in order, with no gaps.
	 */
	public function __construct(
		array $steps,
		private readonly VersionStore $versions,
		private readonly Lock $lock,
		private readonly Tables $tables,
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
	 * Runs the steps the site is missing.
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

		try {
			$acquired = $this->lock->acquire();
		} catch ( \Throwable $error ) {
			return Outcome::failed( $stored, null, $error );
		}
		if ( ! $acquired ) {
			return Outcome::busy( $stored );
		}
		try {
			return $this->run_holding_the_lock();
		} finally {
			$this->lock->release();
		}
	}

	/**
	 * Runs the missing steps. Only the request that holds the lock gets here.
	 */
	private function run_holding_the_lock(): Outcome {
		// The first read may have come from a cache, and another request may have finished since.
		try {
			$stored = $this->versions->reload();
		} catch ( \Throwable $error ) {
			return Outcome::failed( null, null, $error );
		}

		$settled = $this->settled( $stored );
		if ( null !== $settled ) {
			return $settled;
		}

		$shipped = $this->shipped();
		for ( $number = $stored + 1; $number <= $shipped; ++$number ) {
			try {
				$held = $this->lock->renew();
			} catch ( \Throwable $error ) {
				return Outcome::failed( $number - 1, null, $error );
			}
			// A lock that was taken over means another request now runs the steps. Start nothing more.
			if ( ! $held ) {
				return Outcome::busy( $number - 1 );
			}
			try {
				$this->steps[ $number ]->run( $this->tables );
				$this->versions->write( $number );
			} catch ( \Throwable $error ) {
				return Outcome::failed( $number - 1, $number, $error );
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
}

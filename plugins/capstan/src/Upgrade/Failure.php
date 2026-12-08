<?php
/**
 * What is remembered about an upgrade that did not finish.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * What is remembered about an upgrade that did not finish: the step it stopped at, and when.
 *
 * It never holds what the step raised. An error's message can hold stored data (decision 72).
 */
final class Failure {

	/**
	 * Constructor.
	 *
	 * @param int $step The number of the step that did not finish. That is the step that raised, the
	 *                  step a run died inside, or the step a run could not start.
	 * @param int $at   When the attempt failed, in seconds since the Unix epoch. For a run that died,
	 *                  the last time it was known to be at work.
	 * @throws \InvalidArgumentException When the step's number is below 1.
	 */
	public function __construct(
		public readonly int $step,
		public readonly int $at,
	) {
		if ( $step < 1 ) {
			throw new \InvalidArgumentException( 'Upgrade steps are numbered from 1.' );
		}
	}

	/**
	 * Whether the step is still unfinished on a site at the given schema version.
	 *
	 * The version moves to a step's number when that step finishes. A failure of a step at or below
	 * the version is therefore about a step that has since succeeded, and says nothing now.
	 *
	 * @param int $version The site's schema version.
	 */
	public function stands_at( int $version ): bool {
		return $this->step > $version;
	}
}

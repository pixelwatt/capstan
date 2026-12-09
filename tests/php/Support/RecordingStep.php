<?php
/**
 * An upgrade step that records each time it runs, for the unit tests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

use Capstan\Storage\Tables;
use Capstan\Upgrade\Step;

/**
 * An upgrade step that writes its number into a shared journal, and can be told to fail.
 */
final class RecordingStep implements Step {

	/**
	 * Whether the step raises instead of finishing.
	 *
	 * @var bool
	 */
	public bool $fails = false;

	/**
	 * What happens while the step is under way, after it started and before it finishes. Called once.
	 *
	 * @var (\Closure(): void)|null
	 */
	public ?\Closure $during = null;

	/**
	 * The message the step raises when it fails.
	 *
	 * @var string
	 */
	public string $message = 'The step failed.';

	/**
	 * Constructor.
	 *
	 * @param int     $number  The step's number.
	 * @param Journal $journal Where each run is written.
	 */
	public function __construct( private readonly int $number, private readonly Journal $journal ) {
	}

	/**
	 * Makes the change.
	 *
	 * @param Tables $tables Names the site's tables.
	 * @throws \RuntimeException When told to fail.
	 */
	public function run( Tables $tables ): void {
		$this->journal->runs[] = $this->number;
		if ( null !== $this->during ) {
			$during       = $this->during;
			$this->during = null;
			$during();
		}
		if ( $this->fails ) {
			throw new \RuntimeException( $this->message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A test's own message.
		}
		$this->journal->done[ $this->number ] = true;
		$this->journal->finished[]            = $this->number;
	}
}

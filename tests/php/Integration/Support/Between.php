<?php
/**
 * Runs another request between one request's read and its write.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Support;

/**
 * Runs another request between one request's read and its write.
 *
 * Two requests race when each writes between the other's read and its write. Run one after the
 * other, the second always reads what the first wrote, and a condition missing from its write is
 * never seen. So this waits for the first statement of a kind that writes to a named option, on
 * any connection, and runs the other request just before the database receives it.
 *
 * It watches WordPress's "query" filter, which every connection applies to each statement.
 */
final class Between {

	/**
	 * Whether the other request has run.
	 *
	 * @var bool
	 */
	public bool $ran = false;

	/**
	 * Whether the other request is running, so that its own statements are not watched.
	 *
	 * @var bool
	 */
	private bool $busy = false;

	/**
	 * The filter, while it is added.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $filter = null;

	/**
	 * Starts watching.
	 *
	 * @param string   $option The option whose write the other request runs before.
	 * @param callable $other  What the other request does. Statements it sends are not watched.
	 * @param string   $kinds  The kinds of statement to wait for, such as UPDATE, as a pattern.
	 */
	public function __construct( string $option, callable $other, string $kinds = 'INSERT|UPDATE|DELETE|REPLACE' ) {
		$this->filter = function ( $query ) use ( $option, $other, $kinds ) {
			if ( $this->ran || $this->busy ) {
				return $query;
			}
			if ( 1 === preg_match( '/^\s*(' . $kinds . ')\b/i', $query ) && str_contains( $query, "'" . $option . "'" ) ) {
				$this->busy = true;
				$this->ran  = true;
				try {
					$other();
				} finally {
					$this->busy = false;
				}
			}
			return $query;
		};
		add_filter( 'query', $this->filter );
	}

	/**
	 * Stops watching.
	 */
	public function stop(): void {
		if ( null !== $this->filter ) {
			remove_filter( 'query', $this->filter );
			$this->filter = null;
		}
	}
}

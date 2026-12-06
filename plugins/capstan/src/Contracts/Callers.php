<?php
/**
 * Holds the current caller.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * Holds the caller that services act for.
 *
 * A REST request sets it once, from the session in local mode or the token in remote mode.
 * Services read it and never take a caller as a parameter.
 */
interface Callers {

	/**
	 * The caller that services act for right now.
	 */
	public function current(): Caller;

	/**
	 * Runs a callback as another caller, then restores the one before.
	 *
	 * @template T
	 * @param Caller        $caller   The caller to act as.
	 * @param callable(): T $callback What to run.
	 * @return T
	 */
	public function run_as( Caller $caller, callable $callback ): mixed;
}

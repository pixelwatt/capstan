<?php
/**
 * Capstan's upgrade steps.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Capstan's upgrade steps, by number.
 *
 * The highest number is the schema version this copy of Capstan ships. Add a step at the end, with
 * the next number. Never edit, renumber or remove one that has been released.
 */
final class Steps {

	/**
	 * Every step, keyed by its number, from 1.
	 *
	 * There are none yet, so the schema version is 0 and no site stores one. The first brief that
	 * needs a table adds step 1.
	 *
	 * @return array<int, Step>
	 */
	public static function all(): array {
		return array();
	}
}

<?php
/**
 * An addon that is switched off, and why.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Registration;

use Capstan\Contracts\Registration\Addon;

/**
 * An addon that is switched off, and why. Each reason has its own admin notice.
 */
final class Refusal {

	/**
	 * The addon needs a newer API version than this copy of Capstan has.
	 */
	public const NEEDS_NEWER = 'needs_newer';

	/**
	 * The API version the addon says it needs cannot be read: it is not a whole number from 1 up,
	 * written without leading zeros (decisions 70 and 80).
	 */
	public const UNREADABLE = 'unreadable';

	/**
	 * Another addon announced the same name first (decision 71).
	 */
	public const NAME_TAKEN = 'name_taken';

	/**
	 * Constructor.
	 *
	 * @param Addon                                   $addon  The addon. Its register() was never called.
	 * @param 'needs_newer'|'unreadable'|'name_taken' $reason Why it is switched off.
	 */
	public function __construct(
		public readonly Addon $addon,
		public readonly string $reason,
	) {
	}
}

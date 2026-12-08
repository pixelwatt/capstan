<?php
/**
 * What the recording steps did.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Support;

/**
 * What the recording steps did.
 */
final class Journal {

	/**
	 * The number of each step that started, in order.
	 *
	 * @var list<int>
	 */
	public array $runs = array();

	/**
	 * The steps whose change is in place, keyed by number. Setting one twice changes nothing.
	 *
	 * @var array<int, true>
	 */
	public array $done = array();

	/**
	 * The number of each step that finished, in the order they finished, across every request.
	 *
	 * @var list<int>
	 */
	public array $finished = array();
}

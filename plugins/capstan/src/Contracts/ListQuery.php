<?php
/**
 * What a list route is asked for.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * What a list route is asked for (rules 9 and 10).
 */
final class ListQuery {

	public const DEFAULT_LIMIT = 20;
	public const MAX_LIMIT     = 100;

	/**
	 * Constructor.
	 *
	 * @param int                  $limit         How many to return, at most 100.
	 * @param string|null          $cursor        The next_cursor of the page before.
	 * @param string|null          $updated_since Only records changed at or after this time, in ISO 8601.
	 * @param array<string, mixed> $filters       The route's own query parameters, by name.
	 */
	public function __construct(
		public readonly int $limit = self::DEFAULT_LIMIT,
		public readonly ?string $cursor = null,
		public readonly ?string $updated_since = null,
		public readonly array $filters = array(),
	) {
	}
}

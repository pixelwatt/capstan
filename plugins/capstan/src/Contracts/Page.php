<?php
/**
 * One page of a list.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * One page of a list (rule 10). There are no page numbers and no totals.
 *
 * @template T
 */
final class Page {

	/**
	 * Constructor.
	 *
	 * @param T[]                  $items       The records, in the order the route defines.
	 * @param string|null          $next_cursor Pass it back to get the next page. Null on the last page.
	 * @param array<string, mixed> $extra       What a route adds beside the items, such as HELM's facets.
	 */
	public function __construct(
		public readonly array $items,
		public readonly ?string $next_cursor = null,
		public readonly array $extra = array(),
	) {
	}
}

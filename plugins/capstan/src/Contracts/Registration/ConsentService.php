<?php
/**
 * A third-party service that needs cookie consent.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A third-party service that needs cookie consent.
 */
final class ConsentService {

	/**
	 * Constructor.
	 *
	 * @param string                                              $key      The service's key, such as mapbox.
	 * @param string                                              $label    The service's name.
	 * @param 'functional'|'preferences'|'statistics'|'marketing' $category The consent category it needs.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $category,
	) {
	}
}

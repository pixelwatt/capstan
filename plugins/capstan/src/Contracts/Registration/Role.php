<?php
/**
 * A built-in bundle of capabilities for one job.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A built-in bundle of capabilities for one job.
 */
final class Role {

	/**
	 * Constructor.
	 *
	 * @param string $key         The role's key, such as listing_editor.
	 * @param string $label       The role's name.
	 * @param string $description What the role is for.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $description = '',
	) {
	}
}

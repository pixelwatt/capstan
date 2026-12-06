<?php
/**
 * A namespaced permission. Its name never changes once shipped.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A namespaced permission. Its name never changes once shipped.
 */
final class Capability {

	/**
	 * Constructor.
	 *
	 * @param string   $name  The name, as plugin.record.action.
	 * @param string   $label What it allows, for the Members screen.
	 * @param string[] $roles The keys of the built-in roles that include it.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $label,
		public readonly array $roles = array(),
	) {
	}
}

<?php
/**
 * An API key an addon needs.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * An API key an addon needs.
 */
final class CredentialSlot {

	/**
	 * Constructor.
	 *
	 * @param string       $key        The slot's key.
	 * @param string       $label      The slot's name.
	 * @param 'site'|'org' $scope      Whether one key serves the site or each org has its own.
	 * @param string       $capability The capability that may set it.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $scope,
		public readonly string $capability,
	) {
	}
}

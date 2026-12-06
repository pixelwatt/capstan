<?php
/**
 * The caller is not allowed.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * The caller is not allowed.
 */
final class Forbidden extends ContractException {

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'forbidden';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 403;
	}
}

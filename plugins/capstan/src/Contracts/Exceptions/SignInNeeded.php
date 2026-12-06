<?php
/**
 * Sign-in is needed.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * Sign-in is needed.
 */
final class SignInNeeded extends ContractException {

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'sign_in_needed';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 401;
	}
}

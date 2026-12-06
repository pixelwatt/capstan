<?php
/**
 * The record does not exist, or the caller may not know that it does.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * The record does not exist, or the caller may not know that it does.
 */
final class NotFound extends ContractException {

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'not_found';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 404;
	}
}

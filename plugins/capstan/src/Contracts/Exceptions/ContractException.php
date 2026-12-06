<?php
/**
 * The base of every error a service can raise.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * The base of every error a service can raise.
 *
 * Each one maps to the contract's single error shape (rule 11), so a REST route turns it into a response without a table of cases.
 */
abstract class ContractException extends \RuntimeException {

	/**
	 * The stable code for programs, in lower case with underscores.
	 */
	abstract public function error_code(): string;

	/**
	 * The HTTP status.
	 */
	abstract public function status(): int;

	/**
	 * The error in the contract's shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'code'    => $this->error_code(),
			'message' => $this->getMessage(),
			'status'  => $this->status(),
		);
	}
}

<?php
/**
 * Too many requests.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * Too many requests. It says how long to wait.
 */
final class RateLimited extends ContractException {

	/**
	 * Constructor.
	 *
	 * @param string $message     For people.
	 * @param int    $retry_after Seconds to wait.
	 */
	public function __construct( string $message, public readonly int $retry_after ) {
		parent::__construct( $message );
	}

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'rate_limited';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 429;
	}

	/**
	 * The error in the contract's shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return parent::to_array() + array( 'retry_after' => $this->retry_after );
	}
}

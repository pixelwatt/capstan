<?php
/**
 * A request body was rejected.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * A request body was rejected. It names each field and the reason.
 */
final class Invalid extends ContractException {

	/**
	 * Constructor.
	 *
	 * @param string                                     $message For people.
	 * @param list<array{field: string, reason: string}> $fields  Each rejected field and why.
	 */
	public function __construct( string $message, public readonly array $fields = array() ) {
		parent::__construct( $message );
	}

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'invalid';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 400;
	}

	/**
	 * The error in the contract's shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return parent::to_array() + array( 'fields' => $this->fields );
	}
}

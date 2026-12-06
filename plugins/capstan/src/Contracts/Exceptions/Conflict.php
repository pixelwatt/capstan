<?php
/**
 * Someone else changed one of the same fields.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Exceptions;

/**
 * Someone else changed one of the same fields (rule 7). It carries both values for each.
 */
final class Conflict extends ContractException {

	/**
	 * Constructor.
	 *
	 * @param string                                                  $message   For people.
	 * @param list<array{field: string, yours: mixed, theirs: mixed}> $conflicts Each field in conflict, with both values.
	 * @param int                                                     $version   The record's version now.
	 */
	public function __construct( string $message, public readonly array $conflicts, public readonly int $version ) {
		parent::__construct( $message );
	}

	/**
	 * The stable code for programs.
	 */
	public function error_code(): string {
		return 'conflict';
	}

	/**
	 * The HTTP status.
	 */
	public function status(): int {
		return 409;
	}

	/**
	 * The error in the contract's shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return parent::to_array() + array(
			'conflicts' => $this->conflicts,
			'version'   => $this->version,
		);
	}
}

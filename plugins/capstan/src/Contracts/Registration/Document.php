<?php
/**
 * A versioned document and where it is accepted.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A versioned document and where it is accepted.
 */
final class Document {

	/**
	 * Constructor.
	 *
	 * @param string   $key          The document's key.
	 * @param string   $label        The document's name.
	 * @param string[] $incorporates The keys of documents it includes by reference.
	 * @param bool     $read_first   Whether the wizard shows it before the organization form.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly array $incorporates = array(),
		public readonly bool $read_first = false,
	) {
	}
}

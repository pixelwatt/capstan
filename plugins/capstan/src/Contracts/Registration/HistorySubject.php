<?php
/**
 * A kind of record whose edits are kept.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A kind of record whose edits are kept in the edit history.
 *
 * Capstan records and reverts changes through this, so every history reads the same way.
 */
interface HistorySubject {

	/**
	 * The kind of record, as a reference names it: helm.listing.
	 */
	public function type(): string;

	/**
	 * The record's fields as they stand, by name.
	 *
	 * @param string $id The record's id.
	 * @return array<string, mixed>
	 */
	public function read( string $id ): array;

	/**
	 * Writes fields back, when an admin reverts a change.
	 *
	 * @param string               $id     The record's id.
	 * @param array<string, mixed> $fields The fields to restore, by name.
	 */
	public function write( string $id, array $fields ): void;

	/**
	 * The id of the org that owns the record.
	 *
	 * @param string $id The record's id.
	 */
	public function org( string $id ): string;
}

<?php
/**
 * What the seed made.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon\Fixtures;

/**
 * What the seed made: each caller and each known record, by name.
 */
final class Known {

	/**
	 * Each caller's WordPress login, by the caller's name, such as site_admin.
	 *
	 * @var array<string, string>
	 */
	private array $callers = array();

	/**
	 * Each known record's id, by the record's name, such as sample_org.
	 *
	 * @var array<string, string>
	 */
	private array $records = array();

	/**
	 * Adds a caller.
	 *
	 * @param string $name  The caller's name, in lower case with underscores, such as site_admin.
	 * @param string $login The login of the caller's WordPress user.
	 * @throws \InvalidArgumentException When the name is not in that form, or is taken.
	 */
	public function add_caller( string $name, string $login ): void {
		self::check( $name, $this->callers );
		$this->callers[ $name ] = $login;
	}

	/**
	 * Adds a known record.
	 *
	 * @param string $name The record's name, in lower case with underscores, such as sample_org.
	 * @param string $id   The record's id, which is a UUID.
	 * @throws \InvalidArgumentException When the name is not in that form, or is taken.
	 */
	public function add_record( string $name, string $id ): void {
		self::check( $name, $this->records );
		$this->records[ $name ] = $id;
	}

	/**
	 * Each caller's WordPress login, by the caller's name.
	 *
	 * @return array<string, string>
	 */
	public function callers(): array {
		return $this->callers;
	}

	/**
	 * Each known record's id, by the record's name.
	 *
	 * @return array<string, string>
	 */
	public function records(): array {
		return $this->records;
	}

	/**
	 * Refuses a name that is not lower-case words joined by underscores, or that is already used.
	 *
	 * @param string                $name  The name.
	 * @param array<string, string> $taken What has a name already.
	 * @throws \InvalidArgumentException When the name is refused.
	 */
	private static function check( string $name, array $taken ): void {
		if ( 1 !== preg_match( '/\A[a-z][a-z0-9]*(_[a-z0-9]+)*\z/', $name ) ) {
			throw new \InvalidArgumentException( 'A name is lower-case words joined by underscores.' );
		}
		if ( isset( $taken[ $name ] ) ) {
			throw new \InvalidArgumentException( 'Two fixtures used one name.' );
		}
	}
}

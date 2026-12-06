<?php
/**
 * Who a request comes from.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * Who a request comes from (rule 3).
 *
 * A request comes from nobody, from one account, or from the system itself, as when a scheduled sync runs.
 */
final class Caller {

	public const ANONYMOUS = 'anonymous';
	public const ACCOUNT   = 'account';
	public const SYSTEM    = 'system';

	/**
	 * Constructor.
	 *
	 * @param 'anonymous'|'account'|'system' $kind    The kind of caller.
	 * @param string|null                    $account The account's id, for an account.
	 */
	private function __construct(
		public readonly string $kind,
		public readonly ?string $account = null,
	) {
	}

	/**
	 * Nobody is signed in.
	 */
	public static function anonymous(): self {
		return new self( self::ANONYMOUS );
	}

	/**
	 * A signed-in account.
	 *
	 * @param string $account The account's id.
	 */
	public static function account( string $account ): self {
		return new self( self::ACCOUNT, $account );
	}

	/**
	 * The system itself. It passes every permission check, so only trusted code may use it.
	 */
	public static function system(): self {
		return new self( self::SYSTEM );
	}

	/**
	 * Whether an account is signed in.
	 */
	public function is_signed_in(): bool {
		return self::ACCOUNT === $this->kind;
	}
}

<?php
/**
 * The one permission check.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts;

/**
 * The one permission check (rule 4).
 *
 * Every access decision goes through can(). Addons add capabilities and roles as data and never add code here.
 */
interface Access {

	/**
	 * Whether an account holds a capability on an org, or on one record inside it.
	 *
	 * @param string                 $account    The account's id.
	 * @param string                 $capability A registered capability, such as helm.listing.edit.
	 * @param string|null            $org        The org's id.
	 * @param Records\Reference|null $record     One record inside the org, for a binding scoped to it.
	 */
	public function can( string $account, string $capability, ?string $org = null, ?Records\Reference $record = null ): bool;

	/**
	 * Whether the server treats an account as a site admin, which passes every check.
	 *
	 * @param string $account The account's id.
	 */
	public function is_site_admin( string $account ): bool;

	/**
	 * Every capability an account holds across an org.
	 *
	 * @param string $account The account's id.
	 * @param string $org     The org's id.
	 * @return string[]
	 */
	public function capabilities( string $account, string $org ): array;
}

<?php
/**
 * Service interface: Mail
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\ListQuery;
use Capstan\Contracts\Page;
use Capstan\Contracts\Records;

/**
 * Email preferences, unsubscribing and the mail log.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Mail {

	/**
	 * Email opt-outs by type and by org.
	 *
	 * Who: Signed in, or a signed link.
	 *
	 * Route: capstan/v1 GET /me/email-preferences
	 *
	 * @param string|null $token The signed link's token, for a contact with no account.
	 * @return Records\EmailPreferences
	 */
	public function email_preferences( ?string $token = null ): Records\EmailPreferences;

	/**
	 * Save the email opt-outs.
	 *
	 * Who: Signed in, or a signed link.
	 *
	 * Route: capstan/v1 PUT /me/email-preferences
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @param string|null          $token The signed link's token, for a contact with no account.
	 * @return Records\EmailPreferences
	 * @throws Exceptions\Invalid When a field is rejected.
	 */
	public function save_email_preferences( array $input, ?string $token = null ): Records\EmailPreferences;

	/**
	 * One-click unsubscribe with no sign-in.
	 *
	 * Who: A signed link.
	 *
	 * Route: capstan/v1 POST /unsubscribe
	 *
	 * @param string $token The token from the emailed link.
	 * @param bool   $all   Whether to apply it to everything.
	 * @throws Exceptions\Invalid When a field is rejected.
	 */
	public function unsubscribe( string $token, bool $all = false ): void;

	/**
	 * The mail log, which holds no message bodies.
	 *
	 * Who: A site admin.
	 *
	 * Route: capstan/v1 GET /mail-log
	 *
	 * @param ListQuery $query Paging, syncing and filters.
	 * @return Page<Records\MailLogEntry|Records\Deleted>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 */
	public function log( ListQuery $query ): Page;
}

<?php
/**
 * Service interface: Duplicates
 *
 * @package Helm
 */

declare( strict_types=1 );

namespace Helm\Contracts\Services;

use Capstan\Contracts\Exceptions;

/**
 * The duplicate check on a wizard draft.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Duplicates {

	/**
	 * Compare a draft with published listings.
	 *
	 * A listing matches when it shares a website domain, a phone number or an EIN with the draft, or when its name is at least as similar as the site's threshold and one of its locations is in the same city. An EIN counts only when both have one. The answer never says which fields matched.
	 *
	 * Who: Signed in, from the wizard.
	 *
	 * Route: helm/v1 POST /duplicate-check
	 *
	 * @param array<string, mixed> $input The fields sent.
	 * @return array<string, mixed>
	 * @throws Exceptions\SignInNeeded When nobody is signed in.
	 * @throws Exceptions\Forbidden    When the caller is not allowed.
	 * @throws Exceptions\Invalid      When a field is rejected.
	 */
	public function check( array $input ): array;
}

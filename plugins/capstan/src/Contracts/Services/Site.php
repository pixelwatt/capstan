<?php
/**
 * Service interface: Site
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Services;

use Capstan\Contracts\Exceptions;
use Capstan\Contracts\Records;

/**
 * Where a client starts: discovery, the session and form tokens.
 *
 * Every method acts for the current caller and backs one route of the contract.
 */
interface Site {

	/**
	 * The mode, the base address, the sign-in endpoints and the addons.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /discovery
	 *
	 * @return Records\Discovery
	 */
	public function discovery(): Records\Discovery;

	/**
	 * Who the caller is, or that nobody is signed in.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 GET /session
	 *
	 * @return Records\Session
	 */
	public function session(): Records\Session;

	/**
	 * A short-lived token for a public form.
	 *
	 * Who: Anyone.
	 *
	 * Route: capstan/v1 POST /form-tokens
	 *
	 * @param string $form    Which form the token is for.
	 * @param string $captcha The captcha response.
	 * @return Records\FormToken
	 * @throws Exceptions\Invalid When a field is rejected.
	 */
	public function issue_form_token( string $form, string $captcha ): Records\FormToken;
}

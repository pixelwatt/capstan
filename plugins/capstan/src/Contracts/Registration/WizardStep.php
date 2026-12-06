<?php
/**
 * A step of the Add my organization wizard.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

use Capstan\Contracts\Exceptions\Invalid;

/**
 * A step of the Add my organization wizard.
 *
 * A step's answers are saved in the addon's part of the request's payload.
 */
interface WizardStep {

	/**
	 * The step's key, reported to analytics as org_wizard_step.
	 */
	public function key(): string;

	/**
	 * The step's name.
	 */
	public function label(): string;

	/**
	 * Where the step sits among addon steps. Lower runs first.
	 */
	public function priority(): int;

	/**
	 * Checks the step's answers before the wizard moves on.
	 *
	 * @param array<string, mixed> $answers The addon's part of the payload.
	 * @throws Invalid When a field is rejected.
	 */
	public function validate( array $answers ): void;

	/**
	 * The handle of the script that draws the step.
	 */
	public function script_handle(): string;
}

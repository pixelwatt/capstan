<?php
/**
 * A step of the setup wizard.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Contracts\Registration;

/**
 * A step of the setup wizard that runs after activation.
 */
interface InstallStep {

	/**
	 * The step's key.
	 */
	public function key(): string;

	/**
	 * The step's name.
	 */
	public function label(): string;

	/**
	 * Whether the step still has something to set up.
	 */
	public function is_complete(): bool;

	/**
	 * Prints the step's form.
	 */
	public function render(): void;

	/**
	 * Saves the step's form.
	 *
	 * @param array<string, mixed> $input The submitted values.
	 */
	public function save( array $input ): void;
}

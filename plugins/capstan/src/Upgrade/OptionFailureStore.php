<?php
/**
 * Remembers an upgrade that did not finish, in an option of the site.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * Remembers an upgrade that did not finish, in an option of the site.
 *
 * The value is JSON with two fields: "step", the number of the step that did not finish, and "at",
 * the time in seconds since the Unix epoch. It never holds an error's message.
 *
 * The option is autoloaded. A site whose step keeps failing reads this on every request until the
 * step succeeds, and that read should cost no query. The upgrader reads it only while steps are
 * missing, so a site that is current never looks for it.
 */
final class OptionFailureStore implements FailureStore {

	/**
	 * The option that holds the failure. On multisite it belongs to the current site.
	 */
	private const OPTION = 'capstan_upgrade_failure';

	/**
	 * The failure as this request can cheaply see it.
	 *
	 * @return Failure|null Null when nothing is remembered, or when what is stored cannot be read as a failure.
	 */
	public function recall(): ?Failure {
		$stored = get_option( self::OPTION, null );
		if ( ! is_string( $stored ) ) {
			return null;
		}
		$data = json_decode( $stored, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$step = $data['step'] ?? null;
		$at   = $data['at'] ?? null;
		if ( ! is_int( $step ) || $step < 1 || ! is_int( $at ) ) {
			return null;
		}
		return new Failure( $step, $at );
	}

	/**
	 * The failure as the database holds it now.
	 *
	 * @return Failure|null Null when nothing is remembered.
	 */
	public function reload(): ?Failure {
		// With these three gone, get_option() has nothing to answer from but the database.
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $this->recall();
	}

	/**
	 * Remembers a failure, in place of any remembered before.
	 *
	 * @param Failure $failure The step that did not finish, and when.
	 * @throws \RuntimeException When it could not be stored.
	 */
	public function remember( Failure $failure ): void {
		$value = wp_json_encode(
			array(
				'step' => $failure->step,
				'at'   => $failure->at,
			)
		);
		if ( false === $value ) {
			throw new \RuntimeException( 'The failed upgrade step could not be stored.' );
		}
		if ( update_option( self::OPTION, $value, true ) ) {
			return;
		}
		// update_option() also returns false when the value was already there, so look before failing.
		$now = $this->reload();
		if ( null === $now || $now->step !== $failure->step || $now->at !== $failure->at ) {
			throw new \RuntimeException( 'The failed upgrade step could not be stored.' );
		}
	}

	/**
	 * Forgets what is remembered.
	 */
	public function forget(): void {
		delete_option( self::OPTION );
	}
}

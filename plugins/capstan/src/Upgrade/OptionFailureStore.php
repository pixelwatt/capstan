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
 *
 * It is not written with update_option() or removed with delete_option(), which act on the row
 * whatever it holds. Each write is a single statement that the database applies to one row or to
 * none, so there is no moment between a check and a write in which another request can slip in:
 *
 * - Remembering where nothing was stored is an INSERT IGNORE. The options table allows one row for
 *   each name, so it writes nothing when another request has stored a failure since.
 * - Remembering in place of a stored value is an UPDATE that names the value it expects to replace.
 * - Forgetting is a DELETE that names the value it expects to remove.
 *
 * The value named is the row exactly as reload() found it, and not a failure written out again, so
 * a row that cannot be read as a failure can still be replaced, and only while it is unchanged.
 */
final class OptionFailureStore implements FailureStore {

	/**
	 * The option that holds the failure. On multisite it belongs to the current site.
	 */
	private const OPTION = 'capstan_upgrade_failure';

	/**
	 * Whether this request knows what the row held: reload() has read it, and nothing since has left
	 * that in doubt.
	 *
	 * @var bool
	 */
	private bool $known = false;

	/**
	 * The row's value as this request last read or wrote it, or null when there was no row.
	 *
	 * @var string|null
	 */
	private ?string $row = null;

	/**
	 * The failure that value holds, or null when there was no row or it could not be read as a failure.
	 *
	 * @var Failure|null
	 */
	private ?Failure $held = null;

	/**
	 * The failure as this request can cheaply see it.
	 *
	 * @return Failure|null Null when nothing is remembered, or when what is stored cannot be read as a failure.
	 */
	public function recall(): ?Failure {
		return self::parse( get_option( self::OPTION, null ) );
	}

	/**
	 * The failure as the database holds it now.
	 *
	 * The row is read past the options API, as the lock's is. A write names this value as the one
	 * it replaces, so it has to be the row itself and not what a cache or a filter made of it.
	 *
	 * @return Failure|null Null when nothing is remembered, or when what is stored cannot be read as a failure.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	public function reload(): ?Failure {
		global $wpdb;

		$this->known = false;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A write names the row's exact value, which the options API does not give.
		$value = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT option_value FROM %i WHERE option_name = %s',
				$wpdb->options,
				self::OPTION
			)
		);
		if ( ! is_string( $value ) ) {
			if ( '' !== $wpdb->last_error ) {
				throw new \RuntimeException( 'The record of a failed upgrade step could not be read.' );
			}
			$value = null;
		}

		$this->row   = $value;
		$this->held  = self::parse( $value );
		$this->known = true;
		return $this->held;
	}

	/**
	 * Remembers a failure in place of what reload() last returned, if the row still holds that.
	 *
	 * @param Failure      $failure     The step that did not finish, and when.
	 * @param Failure|null $in_place_of What reload() last returned.
	 * @return bool False when the row is no longer what reload() found, so nothing was written.
	 * @throws \RuntimeException When the value could not be encoded, or the database refused the statement.
	 */
	public function remember( Failure $failure, ?Failure $in_place_of ): bool {
		global $wpdb;

		// Without a read of the row that the caller's answer came from, there is no value to name. Nothing is written.
		if ( ! $this->known || ! self::same( $in_place_of, $this->held ) ) {
			return false;
		}

		$value = wp_json_encode(
			array(
				'step' => $failure->step,
				'at'   => $failure->at,
			)
		);
		if ( false === $value ) {
			throw new \RuntimeException( 'The failed upgrade step could not be stored.' );
		}

		if ( null === $this->row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot insert only when the row is absent.
			$written = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
					$wpdb->options,
					self::OPTION,
					$value,
					'on'
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot update only when the row still holds the expected value.
			$written = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
					$wpdb->options,
					$value,
					self::OPTION,
					$this->row
				)
			);
		}

		// The row was written past the options API, so what the API has cached is out of date, or was already.
		$this->forget_cached();

		if ( 1 !== $written ) {
			// What the row holds now is not known until it is read again.
			$this->known = false;
			if ( false === $written ) {
				throw new \RuntimeException( 'The failed upgrade step could not be stored.' );
			}
			return false;
		}

		$this->row  = $value;
		$this->held = $failure;
		return true;
	}

	/**
	 * Forgets a failure, if the row still holds the value this request read it from or wrote it as.
	 *
	 * @param Failure $failure What reload() last returned, or what remember() last stored.
	 */
	public function forget( Failure $failure ): void {
		global $wpdb;

		if ( ! $this->known || null === $this->row || ! self::same( $failure, $this->held ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot delete only when the row still holds the expected value.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				self::OPTION,
				$this->row
			)
		);

		$this->forget_cached();

		// Whether the row went or had already changed, what it holds now is not known until it is read again.
		$this->known = false;
	}

	/**
	 * Reads a stored value as a failure.
	 *
	 * @param mixed $stored What the option or the row holds.
	 * @return Failure|null Null when it is not a failure as remember() writes one.
	 */
	private static function parse( mixed $stored ): ?Failure {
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
	 * Whether two answers from reload() are the same answer.
	 *
	 * @param Failure|null $one   One answer.
	 * @param Failure|null $other The other.
	 */
	private static function same( ?Failure $one, ?Failure $other ): bool {
		if ( null === $one || null === $other ) {
			return null === $one && null === $other;
		}
		return $one->step === $other->step && $one->at === $other->at;
	}

	/**
	 * Drops what WordPress has cached about the option. With these three gone, get_option() has
	 * nothing to answer from but the database.
	 */
	private function forget_cached(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}

<?php
/**
 * A lock held as one row of the site's options table.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * A lock held as one row of the site's options table.
 *
 * Each of the three moves is a single statement that the database applies to one row or to none, so
 * there is no moment between a check and a write in which a second request can slip in:
 *
 * - Taking the lock is an INSERT IGNORE. The options table allows one row for each name, so one
 *   request inserts and every other inserts nothing. add_option() is not used, because it updates a
 *   row that already exists and reports success.
 * - Taking over a lock left by a request that died, and renewing one, are an UPDATE that names the
 *   value it expects to replace. Of two requests that both saw the same old lock, one matches.
 * - Giving it up is a DELETE that names this request's own value, so it cannot remove a lock that
 *   another request has since taken over.
 *
 * The row is read and written past the options API, as WordPress does for its own upgrade lock,
 * because a cached answer about a lock is worse than no answer.
 */
final class OptionLock implements Lock {

	/**
	 * The row's name in the options table.
	 */
	private const OPTION = 'capstan_upgrade_lock';

	/**
	 * How long a lock goes without being renewed before it counts as left behind, in seconds.
	 *
	 * The lock is renewed before each step, so this is the longest one step may take. It is far above
	 * any limit a web request runs under, because two requests inside the same step is the worse failure.
	 */
	private const STALE_AFTER = 900;

	/**
	 * The value this request wrote to the row, while it holds the lock.
	 *
	 * @var string|null
	 */
	private ?string $token = null;

	/**
	 * Takes the lock, without waiting.
	 *
	 * @return bool False when another request holds it.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	public function acquire(): bool {
		global $wpdb;

		$token = $this->new_token();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be answered from a cache, and the options API cannot insert only when the row is absent.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
				$wpdb->options,
				self::OPTION,
				$token,
				'off'
			)
		);
		if ( false === $inserted ) {
			// Not "held by another request": reported as busy, this would never run a step and never say why.
			throw new \RuntimeException( 'The upgrade lock could not be written.' );
		}
		if ( 1 === $inserted ) {
			$this->token = $token;
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be answered from a cache.
		$held = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT option_value FROM %i WHERE option_name = %s',
				$wpdb->options,
				self::OPTION
			)
		);
		// The value starts with the time it was written. One that does not reads as 0, which is long ago.
		if ( ! is_string( $held ) || (int) $held > time() - self::STALE_AFTER ) {
			return false;
		}
		return $this->replace( $held, $token );
	}

	/**
	 * Says this request is still at work.
	 *
	 * @return bool False when this request no longer holds the lock.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	public function renew(): bool {
		if ( null === $this->token ) {
			return false;
		}
		if ( $this->replace( $this->token, $this->new_token() ) ) {
			return true;
		}
		$this->token = null;
		return false;
	}

	/**
	 * Gives the lock up, if this request still holds it.
	 */
	public function release(): void {
		global $wpdb;

		if ( null === $this->token ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot delete only when the row still holds this request's value.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				self::OPTION,
				$this->token
			)
		);
		$this->token = null;
	}

	/**
	 * Writes this request's value over the one it expects to find, and holds the lock if that matched.
	 *
	 * @param string $expected The value the row must still hold.
	 * @param string $token    The value to write.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	private function replace( string $expected, string $token ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot update only when the row still holds the expected value.
		$replaced = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				$token,
				self::OPTION,
				$expected
			)
		);
		if ( false === $replaced ) {
			throw new \RuntimeException( 'The upgrade lock could not be written.' );
		}
		if ( 1 !== $replaced ) {
			return false;
		}
		$this->token = $token;
		return true;
	}

	/**
	 * A value no other request will write: the time, so that a lock left behind can be told, and random bytes.
	 */
	private function new_token(): string {
		return time() . ':' . bin2hex( random_bytes( 16 ) );
	}
}

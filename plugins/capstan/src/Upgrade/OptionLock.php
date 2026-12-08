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
 *
 * The row's value is JSON with three fields: "at", the time it was written; "step", the step its
 * holder was starting, or null before the first; and "token", which no other request will write.
 * A later version may add a field and must not rename or remove one, because a request running the
 * older code can hold the lock while the newer code reads it.
 */
final class OptionLock implements Lock {

	/**
	 * The row's name in the options table.
	 */
	private const OPTION = 'capstan_upgrade_lock';

	/**
	 * How long a lock goes without being renewed before it counts as left behind, in seconds.
	 *
	 * The lock is renewed before each step, so this is the longest one step may take before a second
	 * request starts the same step. It is far above any limit a web request runs under.
	 */
	private const STALE_AFTER = 900;

	/**
	 * The value this request wrote to the row, while it holds the lock.
	 *
	 * @var string|null
	 */
	private ?string $value = null;

	/**
	 * Constructor.
	 *
	 * @param Clock $clock Tells the time.
	 */
	public function __construct( private readonly Clock $clock ) {
	}

	/**
	 * Takes the lock, without waiting.
	 *
	 * @return Claim Whether this request holds the lock, and what the lock said when it was taken over.
	 * @throws \RuntimeException When the database refused a statement.
	 */
	public function acquire(): Claim {
		global $wpdb;

		// A request that already holds the lock is not given it twice.
		if ( null !== $this->value ) {
			return Claim::refused();
		}

		$now   = $this->clock->now();
		$value = $this->new_value( $now, null );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be answered from a cache, and the options API cannot insert only when the row is absent.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
				$wpdb->options,
				self::OPTION,
				$value,
				'off'
			)
		);
		if ( false === $inserted ) {
			// Not "held by another request": reported as busy, this would never run a step and never say why.
			throw new \RuntimeException( 'The upgrade lock could not be written.' );
		}
		if ( 1 === $inserted ) {
			$this->value = $value;
			return Claim::granted();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must not be answered from a cache.
		$held = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT option_value FROM %i WHERE option_name = %s',
				$wpdb->options,
				self::OPTION
			)
		);
		if ( ! is_string( $held ) ) {
			if ( '' !== $wpdb->last_error ) {
				throw new \RuntimeException( 'The upgrade lock could not be read.' );
			}
			// The row went between the two statements: its holder has just finished. The next request takes it.
			return Claim::refused();
		}

		$data = json_decode( $held, true );
		$at   = is_array( $data ) && is_int( $data['at'] ?? null ) ? $data['at'] : null;
		$step = is_array( $data ) && is_int( $data['step'] ?? null ) && $data['step'] > 0 ? $data['step'] : null;

		/*
		 * A lock is fresh when it was written within the last STALE_AFTER seconds. One with no
		 * readable time, or dated further ahead than that, was not written by this code on a clock
		 * that agrees with this one, and counts as left behind. Otherwise a single bad value would
		 * keep every later request out, with nothing to tell an admin why.
		 */
		if ( null !== $at && $at > $now - self::STALE_AFTER && $at <= $now + self::STALE_AFTER ) {
			return Claim::refused();
		}
		if ( ! $this->replace( $held, $value ) ) {
			// Another request took it over first.
			return Claim::refused();
		}
		return Claim::taken_over( $step, $at ?? $now );
	}

	/**
	 * Says this request is still at work, and which step it is about to start.
	 *
	 * @param int $step The number of the step about to start.
	 * @return bool False when this request no longer holds the lock.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	public function renew( int $step ): bool {
		if ( null === $this->value ) {
			return false;
		}
		if ( $this->replace( $this->value, $this->new_value( $this->clock->now(), $step ) ) ) {
			return true;
		}
		$this->value = null;
		return false;
	}

	/**
	 * Gives the lock up, if this request still holds it.
	 */
	public function release(): void {
		global $wpdb;

		if ( null === $this->value ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot delete only when the row still holds this request's value.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				self::OPTION,
				$this->value
			)
		);
		$this->value = null;
	}

	/**
	 * Writes this request's value over the one it expects to find, and holds the lock if that matched.
	 *
	 * @param string $expected The value the row must still hold.
	 * @param string $value    The value to write.
	 * @throws \RuntimeException When the database refused the statement.
	 */
	private function replace( string $expected, string $value ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API cannot update only when the row still holds the expected value.
		$replaced = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				$value,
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
		$this->value = $value;
		return true;
	}

	/**
	 * A value for the row that no other request will write.
	 *
	 * @param int      $now  The time.
	 * @param int|null $step The step this request is about to start, or null before the first.
	 * @throws \RuntimeException When the value could not be encoded.
	 */
	private function new_value( int $now, ?int $step ): string {
		$value = wp_json_encode(
			array(
				'at'    => $now,
				'step'  => $step,
				'token' => bin2hex( random_bytes( 16 ) ),
			)
		);
		if ( false === $value ) {
			throw new \RuntimeException( 'The upgrade lock could not be written.' );
		}
		return $value;
	}
}

<?php
/**
 * What one run of the upgrader found or did.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * What one run of the upgrader found or did.
 *
 * Only two states leave the site's schema at the version this copy ships: current and upgraded.
 * In every other state Capstan's services refuse (decision 74).
 */
final class Outcome {

	/**
	 * The site was already at the version this copy ships. Nothing ran.
	 */
	public const CURRENT = 'current';

	/**
	 * Every missing step ran, and the site is at the version this copy ships.
	 */
	public const UPGRADED = 'upgraded';

	/**
	 * Another request is upgrading the site. This request ran nothing, or stopped when it found out.
	 */
	public const BUSY = 'busy';

	/**
	 * This run failed: a step did not finish, or the stored version, the lock or the record of
	 * failures could not be reached. The run stopped there.
	 */
	public const FAILED = 'failed';

	/**
	 * An earlier attempt failed less than 15 minutes ago. Nothing ran, and it is too soon to try again.
	 */
	public const WAITING = 'waiting';

	/**
	 * The site is at a newer version than this copy ships. Downgrades are not supported, so nothing ran.
	 */
	public const AHEAD = 'ahead';

	/**
	 * Constructor.
	 *
	 * @param 'current'|'upgraded'|'busy'|'failed'|'waiting'|'ahead' $state   What happened.
	 * @param int|null                                               $version The site's schema version as this run last saw it, or null when it could not be read.
	 * @param Failure|null                                           $failure The step that has not finished and when it failed: what this run failed at, or what the site
	 *                                                                        remembers of an earlier one. Null when no failed step is known.
	 * @param \Throwable|null                                        $error   What this run's failure raised. It is never shown to anyone and never stored: its message can hold stored data.
	 */
	private function __construct(
		public readonly string $state,
		public readonly ?int $version,
		public readonly ?Failure $failure = null,
		public readonly ?\Throwable $error = null,
	) {
	}

	/**
	 * Whether the site's schema is at the version this copy ships.
	 */
	public function is_current(): bool {
		return self::CURRENT === $this->state || self::UPGRADED === $this->state;
	}

	/**
	 * Nothing to do.
	 *
	 * @param int $version The site's schema version.
	 */
	public static function current( int $version ): self {
		return new self( self::CURRENT, $version );
	}

	/**
	 * Every missing step ran.
	 *
	 * @param int $version The site's schema version now.
	 */
	public static function upgraded( int $version ): self {
		return new self( self::UPGRADED, $version );
	}

	/**
	 * Another request is upgrading the site.
	 *
	 * @param int          $version The site's schema version when this request last saw it.
	 * @param Failure|null $failure What the site remembers of an earlier attempt, if anything.
	 */
	public static function busy( int $version, ?Failure $failure = null ): self {
		return new self( self::BUSY, $version, $failure );
	}

	/**
	 * This run failed.
	 *
	 * @param int|null     $version The site's schema version, which the failure did not move, or null when it could not be read.
	 * @param Failure|null $failure The step that did not finish, or null when the run failed before it knew which step was next.
	 * @param \Throwable   $error   What was raised.
	 */
	public static function failed( ?int $version, ?Failure $failure, \Throwable $error ): self {
		return new self( self::FAILED, $version, $failure, $error );
	}

	/**
	 * An earlier attempt failed, and it is too soon to try again.
	 *
	 * @param int     $version The site's schema version.
	 * @param Failure $failure What the site remembers of that attempt.
	 */
	public static function waiting( int $version, Failure $failure ): self {
		return new self( self::WAITING, $version, $failure );
	}

	/**
	 * The site is at a newer version than this copy ships.
	 *
	 * @param int $version The site's schema version.
	 */
	public static function ahead( int $version ): self {
		return new self( self::AHEAD, $version );
	}
}

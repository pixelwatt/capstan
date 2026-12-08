<?php
/**
 * What one run of the upgrader did.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Upgrade;

/**
 * What one run of the upgrader did.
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
	 * Another request holds the lock and is running the steps. This request ran nothing, or stopped.
	 */
	public const BUSY = 'busy';

	/**
	 * A step failed, or the stored version or the lock could not be reached. The run stopped there.
	 */
	public const FAILED = 'failed';

	/**
	 * The site is at a newer version than this copy ships. Downgrades are not supported, so nothing ran.
	 */
	public const AHEAD = 'ahead';

	/**
	 * Constructor.
	 *
	 * @param 'current'|'upgraded'|'busy'|'failed'|'ahead' $state       What happened.
	 * @param int|null                                     $version     The site's schema version when the run ended, or null when it could not be read.
	 * @param int|null                                     $failed_step The step that failed, or null when the failure was not inside a step.
	 * @param \Throwable|null                              $error       What a failure raised. It is never shown to anyone: its message can hold stored data.
	 */
	private function __construct(
		public readonly string $state,
		public readonly ?int $version,
		public readonly ?int $failed_step = null,
		public readonly ?\Throwable $error = null,
	) {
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
	 * Another request is running the steps.
	 *
	 * @param int $version The site's schema version when this request last saw it.
	 */
	public static function busy( int $version ): self {
		return new self( self::BUSY, $version );
	}

	/**
	 * A step failed, or the stored version or the lock could not be reached.
	 *
	 * @param int|null   $version     The site's schema version, which the failure did not move, or null when it could not be read.
	 * @param int|null   $failed_step The step that failed, or null when the failure was not inside a step.
	 * @param \Throwable $error       What was raised.
	 */
	public static function failed( ?int $version, ?int $failed_step, \Throwable $error ): self {
		return new self( self::FAILED, $version, $failed_step, $error );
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

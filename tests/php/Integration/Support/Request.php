<?php
/**
 * A new request to one site of the suite's install, in a process of its own.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Support;

/**
 * A new request to one site of the suite's install, in a process of its own.
 *
 * Capstan checks a site's schema once, when plugins have loaded, and the test addon decides once,
 * when its file loads, whether it runs. Neither happens again in the suite's own process, so a rule
 * about either is seen in a new one. The new request reads only what is committed: use it from a
 * CommittingTestCase.
 */
final class Request {

	/**
	 * Loads WordPress for one site and returns what the probe found.
	 *
	 * @param string      $probe       What to report: "schema", "test-addon" or "seed", which runs the seed.
	 * @param string      $path        The site's path, such as "/" or "/second/".
	 * @param string|null $environment What WP_ENVIRONMENT_TYPE is, or null for a site that declares no
	 *                                 environment type at all, as most live sites do.
	 * @param bool        $cli         Whether to load as WP-CLI does.
	 * @return array<string, mixed>
	 * @throws \RuntimeException When the request did not finish.
	 */
	public static function run( string $probe, string $path = '/', ?string $environment = 'local', bool $cli = false ): array {
		$arguments = (string) wp_json_encode(
			array(
				'probe'       => $probe,
				'path'        => $path,
				'environment' => $environment,
				'cli'         => $cli,
			)
		);
		$command   = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/load-site.php' ) . ' ' . escapeshellarg( $arguments ) . ' 2>&1';
		$output    = array();
		$status    = 0;
		exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- A request of its own.
		$text = implode( "\n", $output );
		if ( 0 !== $status || 1 !== preg_match( '/^CAPSTAN-REQUEST (.+)$/m', $text, $found ) ) {
			throw new \RuntimeException( "The request did not finish ($status):\n$text" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Read on a terminal.
		}
		$result = json_decode( $found[1], true );
		if ( ! is_array( $result ) ) {
			throw new \RuntimeException( "The request's answer could not be read:\n$text" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Read on a terminal.
		}
		return $result;
	}
}

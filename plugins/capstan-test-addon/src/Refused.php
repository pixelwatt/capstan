<?php
/**
 * The test addon will not do what it was asked.
 *
 * @package Capstan\TestAddon
 */

declare( strict_types=1 );

namespace Capstan\TestAddon;

/**
 * The test addon will not do what it was asked, with a message for the person who asked.
 */
final class Refused extends \RuntimeException {
}

<?php
/**
 * Tests for the API version check on addons.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Registration;

use Capstan\Registration\AddonList;
use Capstan\Registration\Registrations;
use Capstan\Tests\Support\FakeAddon;
use PHPUnit\Framework\TestCase;

/**
 * Dependencies and versions, in capstan-core.md: an addon that needs a newer API version than
 * Capstan has is switched off. Settled on issue 1: switched off means register() is never called.
 */
final class AddonListTest extends TestCase {

	/**
	 * An addon that needs a newer api version is never registered.
	 */
	public function test_an_addon_that_needs_a_newer_api_version_is_never_registered(): void {
		$list  = new AddonList( '1', new Registrations() );
		$addon = new FakeAddon( '2' );

		$list->add( $addon );

		$this->assertSame( array(), $addon->registered_with );
		$this->assertSame( array( $addon ), $list->refused(), 'A switched-off addon is kept, so that the notice can name it.' );
		$this->assertSame( array(), $list->accepted() );
	}

	/**
	 * An addon that needs the same api version registers once with the registry.
	 */
	public function test_an_addon_that_needs_the_same_api_version_registers_once_with_the_registry(): void {
		$registry = new Registrations();
		$list     = new AddonList( '1', $registry );
		$addon    = new FakeAddon( '1' );

		$list->add( $addon );

		$this->assertCount( 1, $addon->registered_with );
		$this->assertSame( $registry, $addon->registered_with[0] );
		$this->assertSame( array( $addon ), $list->accepted() );
		$this->assertSame( array(), $list->refused() );
	}

	/**
	 * An addon that needs an older api version is registered.
	 */
	public function test_an_addon_that_needs_an_older_api_version_is_registered(): void {
		$list  = new AddonList( '2', new Registrations() );
		$addon = new FakeAddon( '1' );

		$list->add( $addon );

		$this->assertCount( 1, $addon->registered_with );
	}

	/**
	 * Dotted versions compare as numbers and not as text.
	 */
	public function test_dotted_versions_compare_as_numbers_and_not_as_text(): void {
		$list  = new AddonList( '1.10', new Registrations() );
		$older = new FakeAddon( '1.9', 'older' );
		$newer = new FakeAddon( '1.11', 'newer' );

		$list->add( $older );
		$list->add( $newer );

		$this->assertSame( array( $older ), $list->accepted() );
		$this->assertSame( array( $newer ), $list->refused() );
	}

	/**
	 * Minimums that cannot be compared with a version.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unreadable_minimums(): array {
		return array(
			'letters' => array( 'abc' ),
			'empty'   => array( '' ),
		);
	}

	/**
	 * A minimum Capstan cannot read is not one Capstan can show that it meets.
	 *
	 * @dataProvider unreadable_minimums
	 * @param string $minimum The minimum.
	 */
	public function test_an_addon_whose_minimum_cannot_be_read_is_switched_off( string $minimum ): void {
		$list  = new AddonList( '1', new Registrations() );
		$addon = new FakeAddon( $minimum );

		$list->add( $addon );

		$this->assertSame( array(), $addon->registered_with );
		$this->assertSame( array( $addon ), $list->refused() );
	}

	/**
	 * One addon switched off does not stop the others.
	 */
	public function test_one_addon_switched_off_does_not_stop_the_others(): void {
		$list    = new AddonList( '1', new Registrations() );
		$refused = new FakeAddon( '9', 'refused' );
		$first   = new FakeAddon( '1', 'first' );
		$second  = new FakeAddon( '1', 'second' );

		$list->add( $first );
		$list->add( $refused );
		$list->add( $second );

		$this->assertSame( array( $first, $second ), $list->accepted() );
		$this->assertCount( 1, $first->registered_with );
		$this->assertCount( 1, $second->registered_with );
	}

	/**
	 * The list is what the announcement action hands to addons.
	 */
	public function test_the_list_is_what_the_announcement_action_hands_to_addons(): void {
		$this->assertInstanceOf(
			\Capstan\Contracts\Registration\Addons::class,
			new AddonList( '1', new Registrations() )
		);
	}
}

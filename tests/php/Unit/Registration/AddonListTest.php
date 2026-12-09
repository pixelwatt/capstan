<?php
/**
 * Tests for the checks on an addon that announces itself.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Unit\Registration;

use Capstan\Registration\AddonList;
use Capstan\Registration\Refusal;
use Capstan\Registration\Registrations;
use Capstan\Tests\Support\FakeAddon;
use PHPUnit\Framework\TestCase;

/**
 * Dependencies and versions, in capstan-core.md, with decisions 70, 71 and 77.
 *
 * The API version is a whole number and only ever a minimum. A declaration that is not a whole number
 * is refused as unreadable, which is not the same refusal as needing a newer version. Names are
 * unique. Switched off means register() is never called.
 */
final class AddonListTest extends TestCase {

	/**
	 * The reason the list gives for an addon, or null when it was accepted.
	 *
	 * @param AddonList $addons The list.
	 * @param FakeAddon $addon  The addon.
	 */
	private function reason( AddonList $addons, FakeAddon $addon ): ?string {
		foreach ( $addons->refusals() as $refusal ) {
			if ( $refusal->addon === $addon ) {
				return $refusal->reason;
			}
		}
		return null;
	}

	/**
	 * Decision 70: an addon that asks for 1 runs on API 1.
	 */
	public function test_an_addon_that_asks_for_1_runs_on_api_1(): void {
		$registry = new Registrations();
		$list     = new AddonList( '1', $registry );
		$addon    = new FakeAddon( '1' );

		$list->add( $addon );

		$this->assertSame( array( $registry ), $addon->registered_with, 'It registers once, with the registry.' );
		$this->assertSame( array( $addon ), $list->accepted() );
		$this->assertSame( array(), $list->refused() );
	}

	/**
	 * Decision 70: the version only ever means a minimum, so an addon that asks for 1 runs on API 2.
	 */
	public function test_an_addon_that_asks_for_1_runs_on_api_2(): void {
		$list  = new AddonList( '2', new Registrations() );
		$addon = new FakeAddon( '1' );

		$list->add( $addon );

		$this->assertCount( 1, $addon->registered_with );
		$this->assertSame( array( $addon ), $list->accepted() );
	}

	/**
	 * Decision 70: an addon that asks for 2 on API 1 is switched off, as needing a newer version.
	 */
	public function test_an_addon_that_asks_for_2_on_api_1_is_refused_as_needing_a_newer_version(): void {
		$list  = new AddonList( '1', new Registrations() );
		$addon = new FakeAddon( '2' );

		$list->add( $addon );

		$this->assertSame( array(), $addon->registered_with );
		$this->assertSame( array( $addon ), $list->refused(), 'A switched-off addon is kept, so that the notice can name it.' );
		$this->assertSame( array(), $list->accepted() );
		$this->assertSame( Refusal::NEEDS_NEWER, $this->reason( $list, $addon ) );
	}

	/**
	 * Whole numbers compare as numbers and not as text.
	 */
	public function test_whole_numbers_compare_as_numbers_and_not_as_text(): void {
		$list  = new AddonList( '10', new Registrations() );
		$nine  = new FakeAddon( '9', 'nine' );
		$elevn = new FakeAddon( '11', 'eleven' );

		$list->add( $nine );
		$list->add( $elevn );

		$this->assertSame( array( $nine ), $list->accepted() );
		$this->assertSame( Refusal::NEEDS_NEWER, $this->reason( $list, $elevn ) );
	}

	/**
	 * Declarations that are not a whole number from 1 up, written without leading zeros (decisions 70 and 80).
	 *
	 * @return array<string, array{string}>
	 */
	public static function unreadable_declarations(): array {
		return array(
			'1.0'          => array( '1.0' ),
			'1.0.0'        => array( '1.0.0' ),
			'letters'      => array( 'abc' ),
			'empty string' => array( '' ),
			'zero'         => array( '0' ),
			'leading zero' => array( '01' ),
			'newline'      => array( "1\n" ),
		);
	}

	/**
	 * Decision 70: a declaration that is not a whole number is refused as unreadable, on API 1 and on
	 * API 2, and never as needing a newer version.
	 *
	 * @dataProvider unreadable_declarations
	 * @param string $declared What the addon declared.
	 */
	public function test_a_declaration_that_is_not_a_whole_number_is_refused_as_unreadable( string $declared ): void {
		foreach ( array( '1', '2' ) as $api ) {
			$list  = new AddonList( $api, new Registrations() );
			$addon = new FakeAddon( $declared );

			$list->add( $addon );

			$this->assertSame( array(), $addon->registered_with, 'On API ' . $api . '.' );
			$this->assertSame( array( $addon ), $list->refused() );
			$this->assertSame( Refusal::UNREADABLE, $this->reason( $list, $addon ), 'On API ' . $api . '.' );
		}
	}

	/**
	 * Decision 71: of two addons with one name, the first is accepted and the second is switched off.
	 */
	public function test_of_two_addons_with_one_name_the_first_is_accepted_and_the_second_refused(): void {
		$list   = new AddonList( '1', new Registrations() );
		$first  = new FakeAddon( '1', 'directory' );
		$second = new FakeAddon( '1', 'directory' );

		$list->add( $first );
		$list->add( $second );

		$this->assertSame( array( $first ), $list->accepted() );
		$this->assertCount( 1, $first->registered_with );
		$this->assertSame( array(), $second->registered_with );
		$this->assertSame( array( $second ), $list->refused() );
		$this->assertSame( Refusal::NAME_TAKEN, $this->reason( $list, $second ) );
	}

	/**
	 * Each refusal is kept with its reason, in the order the addons announced themselves.
	 */
	public function test_each_refusal_is_kept_with_its_reason_in_order(): void {
		$list     = new AddonList( '1', new Registrations() );
		$newer    = new FakeAddon( '2', 'newer' );
		$unread   = new FakeAddon( '1.0', 'unread' );
		$original = new FakeAddon( '1', 'taken' );
		$copy     = new FakeAddon( '1', 'taken' );

		foreach ( array( $newer, $unread, $original, $copy ) as $addon ) {
			$list->add( $addon );
		}

		$this->assertSame(
			array( Refusal::NEEDS_NEWER, Refusal::UNREADABLE, Refusal::NAME_TAKEN ),
			array_map( static fn( Refusal $refusal ): string => $refusal->reason, $list->refusals() )
		);
		$this->assertSame( array( $newer, $unread, $copy ), $list->refused() );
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

	/**
	 * Decision 70: Capstan's own API version is a whole number.
	 */
	public function test_capstans_own_api_version_is_a_whole_number(): void {
		$text = (string) file_get_contents( dirname( __DIR__, 4 ) . '/plugins/capstan/capstan.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Runs without WordPress.

		$this->assertMatchesRegularExpression( "/define\(\s*'CAPSTAN_API_VERSION',\s*'[1-9][0-9]*'\s*\)/", $text );
	}

	/**
	 * Decision 80: 1 and 10 are read, and each runs on an API that has it.
	 */
	public function test_whole_numbers_from_1_up_are_read(): void {
		$list = new AddonList( '10', new Registrations() );
		$one  = new FakeAddon( '1', 'one' );
		$ten  = new FakeAddon( '10', 'ten' );

		$list->add( $one );
		$list->add( $ten );

		$this->assertSame( array( $one, $ten ), $list->accepted() );
		$this->assertCount( 1, $ten->registered_with );
	}

	/**
	 * A first addon that is switched off, by what it declared and why.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function first_addon_switched_off(): array {
		return array(
			'needs a newer version' => array( '2', Refusal::NEEDS_NEWER ),
			'unreadable'            => array( '1.0', Refusal::UNREADABLE ),
		);
	}

	/**
	 * Decision 80: a name belongs to the first addon that announces it, even when that addon was
	 * itself switched off, so a second addon with the name is switched off too.
	 *
	 * @dataProvider first_addon_switched_off
	 * @param string $first_requires What the first addon declared.
	 * @param string $first_reason   Why the first addon is switched off.
	 */
	public function test_a_name_stays_with_the_first_addon_when_that_addon_was_switched_off( string $first_requires, string $first_reason ): void {
		$list   = new AddonList( '1', new Registrations() );
		$first  = new FakeAddon( $first_requires, 'directory' );
		$second = new FakeAddon( '1', 'directory' );

		$list->add( $first );
		$list->add( $second );

		$this->assertSame( array(), $list->accepted() );
		$this->assertSame( array(), $second->registered_with );
		$this->assertSame( $first_reason, $this->reason( $list, $first ) );
		$this->assertSame( Refusal::NAME_TAKEN, $this->reason( $list, $second ) );
	}

	/*
	 * Round five, review four finding 5.
	 */

	/**
	 * Choice 22: once the announcement has finished, add() raises and the addon never registers.
	 */
	public function test_an_addon_added_after_the_list_is_closed_raises_and_never_registers(): void {
		$list  = new AddonList( '1', new Registrations() );
		$addon = new FakeAddon( '1' );
		$list->close();

		try {
			$list->add( $addon );
			$this->fail( 'add() accepted an addon after close().' );
		} catch ( \LogicException $raised ) {
			$this->assertSame( array(), $addon->registered_with );
			$this->assertSame( array(), $list->accepted() );
			$this->assertSame( array(), $list->refused() );
		}
	}

	/**
	 * Choice 22: the same addon object announced twice does nothing the second time. It is accepted
	 * once, registers once, and is not refused as a taken name.
	 */
	public function test_the_same_addon_announced_twice_is_accepted_once_and_not_refused(): void {
		$list  = new AddonList( '1', new Registrations() );
		$addon = new FakeAddon( '1', 'directory' );

		$list->add( $addon );
		$list->add( $addon );

		$this->assertSame( array( $addon ), $list->accepted() );
		$this->assertCount( 1, $addon->registered_with );
		$this->assertSame( array(), $list->refusals() );
	}

	/**
	 * Capstan's own API versions that are not written as a whole number from 1 up.
	 *
	 * @return array<string, array{string}>
	 */
	public static function own_versions_not_whole_numbers(): array {
		return array(
			'zero'         => array( '0' ),
			'leading zero' => array( '01' ),
			'empty'        => array( '' ),
			'a decimal'    => array( '1.0' ),
			'a newline'    => array( "1\n" ),
		);
	}

	/**
	 * Choice 29: Capstan's own API version is held to the form of decision 80, so a list is never
	 * built for one that is not.
	 *
	 * @dataProvider own_versions_not_whole_numbers
	 * @param string $version Capstan's own API version.
	 */
	public function test_a_list_is_not_built_for_an_own_api_version_that_is_not_a_whole_number( string $version ): void {
		$this->expectException( \InvalidArgumentException::class );

		new AddonList( $version, new Registrations() );
	}
}

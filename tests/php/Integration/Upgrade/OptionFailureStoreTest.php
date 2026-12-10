<?php
/**
 * Tests for the record of a failed upgrade, on MySQL.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\Upgrade;

use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Rows;
use Capstan\Upgrade\Failure;
use Capstan\Upgrade\OptionFailureStore;

/**
 * Carried from CAP-01 to issue 2, round five, item 1: the failure record's four statements on MySQL.
 *
 * A failed step is remembered, its number and the time (decision 72). Every write names the value it
 * replaces, so a request that was overtaken cannot put its failure in place of a later one, and
 * cannot remove one it never saw (choice 30). Each test has two connections, each writing between
 * the other's read and its write.
 */
final class OptionFailureStoreTest extends CommittingTestCase {

	/**
	 * The option.
	 */
	private const OPTION = 'capstan_upgrade_failure';

	/**
	 * A time.
	 */
	private const T0 = 1_800_000_000;

	/**
	 * Starts each test with nothing remembered.
	 */
	public function set_up(): void {
		parent::set_up();
		Rows::delete( self::OPTION );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Runs a callback in a named request.
	 *
	 * @template T
	 * @param string        $request  The request.
	 * @param callable(): T $callback What it does.
	 * @return T
	 */
	private function in( string $request, callable $callback ): mixed {
		return $this->as_another_request( $callback, $request );
	}

	/**
	 * What the database holds, read by a request that has read nothing before.
	 */
	private function stored(): ?Failure {
		static $fresh = 0;
		++$fresh;
		return $this->in( 'fresh-' . $fresh, static fn (): ?Failure => ( new OptionFailureStore() )->reload() );
	}

	/**
	 * Remembers a failure on a site that remembers none, from a request of its own.
	 *
	 * @param Failure $failure The failure.
	 */
	private function remembered( Failure $failure ): void {
		$this->in(
			'setup',
			function () use ( $failure ): void {
				$store = new OptionFailureStore();
				$this->assertNull( $store->reload() );
				$this->assertTrue( $store->remember( $failure, null ) );
			}
		);
	}

	/**
	 * A failure is remembered, and a later request reads it back.
	 */
	public function test_a_failure_is_remembered_and_read_back(): void {
		$this->remembered( new Failure( 2, self::T0 ) );

		$this->assertEquals( new Failure( 2, self::T0 ), $this->stored() );
		$this->assertNotNull( Rows::get( self::OPTION ) );
	}

	/**
	 * The SELECT: reload() returns what the row holds, and not what a warm cache holds, after another
	 * connection has written the row.
	 */
	public function test_reload_reads_the_row_past_a_warm_cache(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$first = new OptionFailureStore();
		$this->assertEquals( new Failure( 2, self::T0 ), $first->recall(), 'This request has read, and cached, the failure of step 2.' );
		$this->in(
			'other',
			function (): void {
				$store = new OptionFailureStore();
				$read  = $store->reload();
				$this->assertTrue( $store->remember( new Failure( 3, self::T0 + 60 ), $read ) );
			}
		);

		$this->assertEquals( new Failure( 3, self::T0 + 60 ), $first->reload() );
	}

	/**
	 * A reload sees that another connection removed the row, past a warm cache.
	 */
	public function test_reload_sees_a_row_removed_past_a_warm_cache(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$first = new OptionFailureStore();
		$first->recall();
		$this->in(
			'other',
			static function (): void {
				$store = new OptionFailureStore();
				$read  = $store->reload();
				self::assertNotNull( $read );
				$store->forget( $read );
			}
		);

		$this->assertNull( $first->reload() );
	}

	/**
	 * The INSERT IGNORE: of two connections that each read "no row", the second gets false from
	 * remember() and leaves the first connection's row in place.
	 */
	public function test_of_two_requests_that_read_no_row_the_second_writes_nothing(): void {
		$a = new OptionFailureStore();
		$b = new OptionFailureStore();
		$this->assertNull( $this->in( 'a', static fn (): ?Failure => $a->reload() ) );
		$this->assertNull( $this->in( 'b', static fn (): ?Failure => $b->reload() ) );

		$this->assertTrue( $this->in( 'a', static fn (): bool => $a->remember( new Failure( 2, self::T0 ), null ) ) );
		$this->assertFalse( $this->in( 'b', static fn (): bool => $b->remember( new Failure( 3, self::T0 + 1 ), null ) ) );

		$this->assertEquals( new Failure( 2, self::T0 ), $this->stored() );
	}

	/**
	 * The UPDATE: a connection whose read is out of date gets false and leaves the row as the other
	 * connection wrote it.
	 */
	public function test_a_request_whose_read_is_out_of_date_cannot_replace_the_row(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a      = new OptionFailureStore();
		$b      = new OptionFailureStore();
		$a_read = $this->in( 'a', static fn (): ?Failure => $a->reload() );
		$b_read = $this->in( 'b', static fn (): ?Failure => $b->reload() );

		$this->assertTrue( $this->in( 'a', static fn (): bool => $a->remember( new Failure( 3, self::T0 + 60 ), $a_read ) ) );
		$this->assertFalse( $this->in( 'b', static fn (): bool => $b->remember( new Failure( 2, self::T0 + 120 ), $b_read ) ) );

		$this->assertEquals( new Failure( 3, self::T0 + 60 ), $this->stored() );
	}

	/**
	 * The UPDATE, when the row it replaces is the one the request read: it applies.
	 */
	public function test_a_request_replaces_the_row_it_read(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a    = new OptionFailureStore();
		$read = $this->in( 'a', static fn (): ?Failure => $a->reload() );

		$this->assertTrue( $this->in( 'a', static fn (): bool => $a->remember( new Failure( 2, self::T0 + 900 ), $read ) ) );

		$this->assertEquals( new Failure( 2, self::T0 + 900 ), $this->stored() );
	}

	/**
	 * The DELETE: a row that another connection wrote since this one read it stays.
	 */
	public function test_forget_leaves_a_row_another_request_wrote_since(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a      = new OptionFailureStore();
		$b      = new OptionFailureStore();
		$b_read = $this->in( 'b', static fn (): ?Failure => $b->reload() );
		$this->assertNotNull( $b_read );
		$this->in(
			'a',
			static function () use ( $a ): void {
				$a->remember( new Failure( 3, self::T0 + 60 ), $a->reload() );
			}
		);

		$this->in( 'b', static fn () => $b->forget( $b_read ) );

		$this->assertEquals( new Failure( 3, self::T0 + 60 ), $this->stored() );
	}

	/**
	 * The DELETE, when the row is the one the request read: it goes.
	 */
	public function test_forget_removes_the_row_it_read(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a    = new OptionFailureStore();
		$read = $this->in( 'a', static fn (): ?Failure => $a->reload() );
		$this->assertNotNull( $read );

		$this->in( 'a', static fn () => $a->forget( $read ) );

		$this->assertNull( $this->stored() );
		$this->assertNull( Rows::get( self::OPTION ) );
	}

	/**
	 * A request forgets what it stored itself.
	 */
	public function test_forget_removes_the_row_the_request_wrote(): void {
		$a = new OptionFailureStore();
		$this->in(
			'a',
			static function () use ( $a ): void {
				$a->reload();
				$a->remember( new Failure( 2, self::T0 ), null );
				$a->forget( new Failure( 2, self::T0 ) );
			}
		);

		$this->assertNull( $this->stored() );
	}

	/**
	 * A remembered failure names what it replaces: a write that says it replaces nothing, on a site that
	 * remembers a failure, writes nothing.
	 */
	public function test_remember_that_names_no_row_does_not_replace_one(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a = new OptionFailureStore();
		$this->in( 'a', static fn (): ?Failure => $a->reload() );

		$this->assertFalse( $this->in( 'a', static fn (): bool => $a->remember( new Failure( 3, self::T0 + 60 ), null ) ) );

		$this->assertEquals( new Failure( 2, self::T0 ), $this->stored() );
	}

	/**
	 * A remembered failure names what it replaces: a write that names a failure the row does not hold writes
	 * nothing.
	 */
	public function test_remember_that_names_another_failure_does_not_replace_the_row(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a = new OptionFailureStore();
		$this->in( 'a', static fn (): ?Failure => $a->reload() );

		$this->assertFalse( $this->in( 'a', static fn (): bool => $a->remember( new Failure( 3, self::T0 + 60 ), new Failure( 4, self::T0 ) ) ) );

		$this->assertEquals( new Failure( 2, self::T0 ), $this->stored() );
	}

	/**
	 * Forgetting names what it removes: a failure the row does not hold is not removed in its place.
	 */
	public function test_forget_of_another_failure_leaves_the_row(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$a = new OptionFailureStore();
		$this->in( 'a', static fn (): ?Failure => $a->reload() );

		$this->in( 'a', static fn () => $a->forget( new Failure( 3, self::T0 ) ) );

		$this->assertEquals( new Failure( 2, self::T0 ), $this->stored() );
	}

	/**
	 * What is stored holds the step and the time, and nothing else (decision 72).
	 */
	public function test_the_row_holds_only_the_step_and_the_time(): void {
		$this->remembered( new Failure( 2, self::T0 ) );

		$row = json_decode( (string) Rows::get( self::OPTION ), true );

		$this->assertIsArray( $row );
		$this->assertEqualsCanonicalizing( array( 'step', 'at' ), array_keys( $row ) );
	}

	/*
	 * Follow-up 2 of the review of #22 (issue #23): a write drops what the cache holds of the option.
	 * On a site with a persistent object cache, every request reads options through one cache. If a
	 * write left the cache as it was, recall() would answer from it: after remember(), no failure, so
	 * the failing step would run on every request, which decision 72 was made to end; after forget(),
	 * a failure, so the notice would stay after the step succeeded.
	 *
	 * Each test is one request whose cache is warm before it writes, and a second store in the same
	 * request reads after the write, as a later request does through a persistent cache. A store that
	 * answered recall() from what it wrote itself would hide the cache, so the reader is a new one.
	 */

	/**
	 * After a failure is remembered where none was, recall() through the same cache sees it.
	 */
	public function test_recall_after_remember_sees_the_failure_through_a_warm_cache(): void {
		$this->in(
			'warm',
			function (): void {
				$this->assertNull( ( new OptionFailureStore() )->recall(), 'The cache now holds "no failure".' );

				$writer = new OptionFailureStore();
				$this->assertTrue( $writer->remember( new Failure( 2, self::T0 ), $writer->reload() ) );

				$this->assertEquals( new Failure( 2, self::T0 ), ( new OptionFailureStore() )->recall() );
				$this->assertEquals( new Failure( 2, self::T0 ), $writer->recall() );
			}
		);
	}

	/**
	 * After a failure is remembered in place of another, recall() through the same cache sees the
	 * new one.
	 */
	public function test_recall_after_a_replacing_remember_sees_the_new_failure_through_a_warm_cache(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$this->in(
			'warm',
			function (): void {
				$this->assertEquals( new Failure( 2, self::T0 ), ( new OptionFailureStore() )->recall(), 'The cache now holds the failure of step 2.' );

				$writer = new OptionFailureStore();
				$this->assertTrue( $writer->remember( new Failure( 3, self::T0 + 900 ), $writer->reload() ) );

				$this->assertEquals( new Failure( 3, self::T0 + 900 ), ( new OptionFailureStore() )->recall() );
			}
		);
	}

	/**
	 * After a failure is forgotten, recall() through the same cache sees none.
	 */
	public function test_recall_after_forget_sees_no_failure_through_a_warm_cache(): void {
		$this->remembered( new Failure( 2, self::T0 ) );
		$this->in(
			'warm',
			function (): void {
				$this->assertEquals( new Failure( 2, self::T0 ), ( new OptionFailureStore() )->recall(), 'The cache now holds the failure of step 2.' );

				$writer = new OptionFailureStore();
				$read   = $writer->reload();
				$this->assertNotNull( $read );
				$writer->forget( $read );

				$this->assertNull( Rows::get( self::OPTION ), 'The row is gone.' );
				$this->assertNull( ( new OptionFailureStore() )->recall() );
			}
		);
	}
}

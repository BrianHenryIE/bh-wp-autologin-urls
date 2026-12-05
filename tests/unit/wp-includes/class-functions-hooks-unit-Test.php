<?php
/**
 * Tests the `BrianHenryIE\WP_Autologin_URLs\add_action()` and `BrianHenryIE\WP_Autologin_URLs\add_filter()` wrappers.
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\WP_Includes;

use BrianHenryIE\WP_Autologin_URLs\Unit_Testcase;
use RuntimeException;
use WP_Mock;

use function BrianHenryIE\WP_Autologin_URLs\add_action;
use function BrianHenryIE\WP_Autologin_URLs\add_filter;
use function BrianHenryIE\WP_Autologin_URLs\wrap_callback;

/**
 * The wrappers register the callback then swap in a closure built by `wrap_callback()`; the closure is tested by firing
 * it as WordPress would. The swap itself needs real WordPress hooks, and is tested in the wpunit suite.
 */
class Functions_Hooks_Unit_Test extends Unit_Testcase {
	protected function setUp(): void {
		parent::setUp();

		// The wrappers report to the plugin's logger; record with the test logger instead.
		WP_Mock::userFunction( 'BrianHenryIE\\WP_Autologin_URLs\\hooks_logger' )->andReturn( $this->logger );
	}

	/**
	 * @param string $environment What `wp_get_environment_type()` says.
	 */
	protected function in_environment( string $environment ): void {
		WP_Mock::userFunction( 'wp_get_environment_type' )->andReturn( $environment );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\add_action
	 */
	public function test_add_action_registers_the_callback_with_the_priority_and_argument_count(): void {
		WP_Mock::expectActionAdded(
			'bh_wp_autologin_urls_test_action',
			'strtoupper',
			20,
			2,
		);

		$this->assertTrue( add_action( 'bh_wp_autologin_urls_test_action', 'strtoupper', 20, 2 ) );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\add_filter
	 */
	public function test_add_filter_registers_the_callback_with_the_priority_and_argument_count(): void {
		WP_Mock::expectFilterAdded(
			'bh_wp_autologin_urls_test_filter',
			'strtoupper',
			20,
			2,
		);

		$this->assertTrue( add_filter( 'bh_wp_autologin_urls_test_filter', 'strtoupper', 20, 2 ) );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\wrap_callback
	 */
	public function test_the_callback_receives_its_arguments_and_its_value_is_returned(): void {
		$received = null;
		$wrapped  = wrap_callback(
			function ( int $first, string $second ) use ( &$received ): string {
				$received = array( $first, $second );

				return 'done';
			},
			false,
		);

		$this->assertSame( 'done', $wrapped( 7, 'seven' ) );
		$this->assertSame( array( 7, 'seven' ), $received );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\wrap_callback
	 * @covers \BrianHenryIE\WP_Autologin_URLs\handle_throwable
	 */
	public function test_an_action_exception_is_logged_and_swallowed_in_production(): void {
		$this->in_environment( 'production' );

		$wrapped = wrap_callback(
			function (): void {
				throw new RuntimeException( 'Callback failed.' );
			},
			false,
		);

		$this->assertNull( $wrapped( 1, 2 ) );
		$this->assertTrue( $this->logger->hasErrorThatContains( 'Callback failed.' ) );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\wrap_callback
	 * @covers \BrianHenryIE\WP_Autologin_URLs\handle_throwable
	 */
	public function test_an_exception_is_logged_then_rethrown_outside_production(): void {
		$this->in_environment( 'local' );

		$wrapped = wrap_callback(
			function (): void {
				throw new RuntimeException( 'Callback failed.' );
			},
			false,
		);

		try {
			$wrapped( 1, 2 );
			$this->fail( 'Expected the exception to be rethrown.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Callback failed.', $exception->getMessage() );
		}

		$this->assertTrue(
			$this->logger->hasErrorThatContains( 'Callback failed.' ),
			'Logged before rethrowing.',
		);
	}

	/**
	 * A filter which fails hands on the value it was given, as though it had never been added.
	 *
	 * @covers \BrianHenryIE\WP_Autologin_URLs\wrap_callback
	 */
	public function test_a_filter_exception_returns_the_unfiltered_value_in_production(): void {
		$this->in_environment( 'production' );

		$wrapped = wrap_callback(
			function ( array $tabs ): array {
				throw new RuntimeException( 'Filter failed.' );
			},
			true,
		);

		$this->assertSame( array( 'a' ), $wrapped( array( 'a' ), 'b' ) );
		$this->assertTrue( $this->logger->hasErrorThatContains( 'Filter failed.' ) );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\wrap_callback
	 */
	public function test_a_filter_exception_is_rethrown_on_staging(): void {
		$this->in_environment( 'staging' );

		$wrapped = wrap_callback(
			function ( array $tabs ): array {
				throw new RuntimeException( 'Filter failed.' );
			},
			true,
		);

		$this->expectException( RuntimeException::class );
		$wrapped( array( 'a' ), 'b' );
	}
}

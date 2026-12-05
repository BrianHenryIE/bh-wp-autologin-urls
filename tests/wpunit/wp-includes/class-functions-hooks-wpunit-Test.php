<?php
/**
 * Tests the hook wrappers against real WordPress hooks: the catching closure is stored under the original callback's id.
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\WP_Includes;

use ArrayObject;
use BrianHenryIE\WP_Autologin_URLs\WPUnit_Testcase;
use Closure;
use RuntimeException;

use function BrianHenryIE\WP_Autologin_URLs\add_action;
use function BrianHenryIE\WP_Autologin_URLs\add_filter;

/**
 * @see src/wp-includes/functions-hooks.php
 */
class Functions_Hooks_WPUnit_Test extends WPUnit_Testcase {
	/**
	 * A callback registered through the wrapper can be seen and removed by other code naming the original callback.
	 *
	 * @covers \BrianHenryIE\WP_Autologin_URLs\add_action
	 * @covers \BrianHenryIE\WP_Autologin_URLs\swap_registered_callback
	 */
	public function test_other_code_can_remove_the_action_by_its_original_callback(): void {
		$calls    = new ArrayObject();
		$callback = function () use ( $calls ): void {
			$calls->append( current_action() );
		};

		add_action( 'bh_wp_autologin_urls_test_wrapped_action', $callback, 20 );

		$this->assertSame(
			20,
			has_action( 'bh_wp_autologin_urls_test_wrapped_action', $callback ),
		);

		do_action( 'bh_wp_autologin_urls_test_wrapped_action' );
		$this->assertCount( 1, $calls );

		$this->assertTrue( remove_action( 'bh_wp_autologin_urls_test_wrapped_action', $callback, 20 ) );
		$this->assertFalse( has_action( 'bh_wp_autologin_urls_test_wrapped_action', $callback ) );

		do_action( 'bh_wp_autologin_urls_test_wrapped_action' );
		$this->assertCount( 1, $calls, 'Removed, so not called again.' );
	}

	/**
	 * What WordPress actually runs is the catching closure, not the original callback.
	 *
	 * @covers \BrianHenryIE\WP_Autologin_URLs\add_action
	 * @covers \BrianHenryIE\WP_Autologin_URLs\swap_registered_callback
	 */
	public function test_the_stored_function_is_the_catching_closure(): void {
		$callback = array( $this, 'throwing_callback' );

		add_action( 'bh_wp_autologin_urls_test_swapped_action', $callback, 20, 2 );

		global $wp_filter;
		$stored = $wp_filter['bh_wp_autologin_urls_test_swapped_action']->callbacks[20][ _wp_filter_build_unique_id( 'bh_wp_autologin_urls_test_swapped_action', $callback, 20 ) ];

		$this->assertInstanceOf( Closure::class, $stored['function'] );
		$this->assertSame( 2, $stored['accepted_args'] );

		remove_action( 'bh_wp_autologin_urls_test_swapped_action', $callback, 20 );
	}

	/**
	 * @covers \BrianHenryIE\WP_Autologin_URLs\add_filter
	 * @covers \BrianHenryIE\WP_Autologin_URLs\swap_registered_callback
	 */
	public function test_a_filter_can_be_removed_by_its_original_callback_and_runs_until_then(): void {
		$callback = fn ( array $items ): array => array_merge( $items, array( 'added' ) );

		add_filter( 'bh_wp_autologin_urls_test_wrapped_filter', $callback, 20 );

		$this->assertSame(
			array( 'a', 'added' ),
			apply_filters( 'bh_wp_autologin_urls_test_wrapped_filter', array( 'a' ) ),
		);

		$this->assertTrue( remove_filter( 'bh_wp_autologin_urls_test_wrapped_filter', $callback, 20 ) );
		$this->assertSame(
			array( 'a' ),
			apply_filters( 'bh_wp_autologin_urls_test_wrapped_filter', array( 'a' ) ),
		);
	}

	/**
	 * The wpunit suite runs with no WP_ENVIRONMENT_TYPE, so WordPress reports production: a throwing callback is
	 * logged and swallowed, and the action completes.
	 *
	 * @covers \BrianHenryIE\WP_Autologin_URLs\handle_throwable
	 */
	public function test_a_throwing_callback_is_swallowed_in_production(): void {
		$this->assertSame(
			'production',
			wp_get_environment_type(),
			'The suite is expected to run as production.',
		);

		add_action(
			'bh_wp_autologin_urls_test_throwing_action',
			array( $this, 'throwing_callback' ),
			20,
			2,
		);

		try {
			do_action( 'bh_wp_autologin_urls_test_throwing_action', 1, 2 );
			$this->assertSame( 1, did_action( 'bh_wp_autologin_urls_test_throwing_action' ) );
		} finally {
			remove_action(
				'bh_wp_autologin_urls_test_throwing_action',
				array( $this, 'throwing_callback' ),
				20,
			);
		}
	}

	/**
	 * A callback to register by array, so the stored id is predictable.
	 *
	 * @param mixed $first  Unused.
	 * @param mixed $second Unused.
	 *
	 * @throws RuntimeException Always.
	 */
	public function throwing_callback( $first, $second ): void {
		unset( $first, $second );
		throw new RuntimeException( 'Callback failed.' );
	}
}

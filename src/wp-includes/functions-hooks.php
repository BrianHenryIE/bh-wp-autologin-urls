<?php
/**
 * `add_action()` and `add_filter()` which catch what their callbacks throw.
 *
 * The plugin's classes import these (`use function BrianHenryIE\WP_Autologin_URLs\add_action;`), so an exception in one of the plugin's hooked
 * methods is logged rather than taking the site down. Outside production it is rethrown after logging, so development
 * and the test suites still see it.
 *
 * The original callback is registered with WordPress, then the entry's function is swapped for the catching closure,
 * so WordPress still keys the hook by the original callable: `remove_action()`, `remove_filter()` and `has_action()`
 * with the original callback keep working for other code.
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs;

use BrianHenryIE\WP_Autologin_URLs\API\Settings;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerInterface;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\Logger;
use Closure;
use Throwable;
use WP_Hook;

// Only declares functions, but nothing here is of use outside WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Wrap WordPress's `add_action()` so the callback's exceptions are caught.
 *
 * @see \add_action()
 *
 * @param string   $hook_name     The name of the action.
 * @param callable $callback      The function to run when the action fires.
 * @param int      $priority      Low for early, high for later.
 * @param int      $accepted_args How many of the action's arguments the callback takes.
 */
function add_action( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	\add_action( $hook_name, $callback, $priority, $accepted_args );
	swap_registered_callback( $hook_name, $callback, $priority, false );

	// As WordPress's does; always.
	return true;
}

/**
 * Wrap WordPress's `add_filter()` so the callback's exceptions are caught. When it throws, the value is passed on
 * unfiltered, as though the plugin had not added the filter.
 *
 * @see \add_filter()
 *
 * @param string   $hook_name     The name of the filter.
 * @param callable $callback      The function to filter the value.
 * @param int      $priority      Low for early, high for later.
 * @param int      $accepted_args How many of the filter's arguments the callback takes.
 */
function add_filter( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	\add_filter( $hook_name, $callback, $priority, $accepted_args );
	swap_registered_callback( $hook_name, $callback, $priority, true );

	// As WordPress's does; always.
	return true;
}

/**
 * Replace the function WordPress just stored for the callback with the catching closure, leaving the entry under
 * the id WordPress built from the original callable.
 *
 * @see WP_Hook::add_filter()
 * @see _wp_filter_build_unique_id()
 *
 * @param string   $hook_name The hook.
 * @param callable $callback  The callback as registered.
 * @param int      $priority  Its priority.
 * @param bool     $is_filter Whether a failure should hand on the value being filtered.
 */
function swap_registered_callback( string $hook_name, callable $callback, int $priority, bool $is_filter ): void {
	global $wp_filter;

	// The same id WP_Hook stored the callback under; WordPress's own removal computes it the same way.
	$id = _wp_filter_build_unique_id( $hook_name, $callback, $priority ); // @phpstan-ignore no.private.function

	$hook = is_array( $wp_filter ) ? ( $wp_filter[ $hook_name ] ?? null ) : null;

	if ( ! $hook instanceof WP_Hook || ! isset( $hook->callbacks[ $priority ][ $id ] ) ) {
		return;
	}

	// WP_Hook is an object, so this changes the one WordPress holds.
	$hook->callbacks[ $priority ][ $id ]['function'] = wrap_callback( $callback, $is_filter );
}

/**
 * The closure WordPress is given in place of the callback: it runs the callback and catches what it throws.
 *
 * @param callable $callback  The plugin's callback.
 * @param bool     $is_filter Whether a failure should hand on the first argument, the value being filtered.
 */
function wrap_callback( callable $callback, bool $is_filter ): Closure {
	return static function () use ( $callback, $is_filter ): mixed {
		try {
			return call_user_func_array( $callback, func_get_args() );
		} catch ( Throwable $throwable ) {
			handle_throwable( $throwable );

			return $is_filter ? func_get_arg( 0 ) : null;
		}
	};
}

/**
 * Log what a callback threw, and rethrow it anywhere but production so it is not hidden while developing or testing.
 *
 * @param Throwable $throwable What the callback threw.
 *
 * @throws Throwable On a non-production site, the same throwable.
 */
function handle_throwable( Throwable $throwable ): void {
	hooks_logger()->error(
		$throwable->getMessage(),
		array( 'throwable' => $throwable ),
	);

	if ( 'production' !== wp_get_environment_type() ) {
		throw $throwable;
	}
}

/**
 * The logger the wrappers report to: the plugin's. A function, so tests can swap in a recording logger.
 *
 * Given the plugin's settings so a log level of "none" is respected should this be the first call.
 */
function hooks_logger(): LoggerInterface {
	return Logger::instance( new Settings() );
}

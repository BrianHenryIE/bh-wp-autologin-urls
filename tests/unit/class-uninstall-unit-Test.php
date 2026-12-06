<?php
/**
 * Tests the uninstallion procedure.
 *
 * @package bh-wp-autologin-urls
 * @author Brian Henry <BrianHenryIE@gmail.com>
 */

namespace BrianHenryIE\WP_Autologin_URLs;

use wpdb;

/**
 * Class Uninstall_WP_Mock_Test
 */
class Uninstall_Unit_Test extends \BrianHenryIE\WP_Autologin_URLs\Unit_Testcase {

	/**
	 * Verifies uninstall does not run without 'WP_UNINSTALL_PLUGIN' defined.
	 */
	public function test_exit_without_defined(): void {

		$this->markTestIncomplete( 'Needs runInSeparateProcess' );

		/** @var string $plugin_root_dir */
		global $plugin_root_dir;

		/** @var wpdb $wpdb */
		global $wpdb;

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$wpdb = \Mockery::mock( '\wpdb' );

		// phpcs:disable WordPress.WhiteSpace.PrecisionAlignment.Found
		$wpdb->shouldReceive( 'query' )
			->never();

		$caught_exception = null;
		try {
			include $plugin_root_dir . '/uninstall.php';
		} catch ( \Exception $e ) {
			$caught_exception = $e;
		}

		$this->assertNotNull( $caught_exception );
	}

	/**
	 * Verifies transients are deleted during uninstall.
	 */
	public function test_transients_deleted(): void {

		define( 'WP_UNINSTALL_PLUGIN', 'WP_UNINSTALL_PLUGIN' );

		/** @var string $plugin_root_dir */
		global $plugin_root_dir;

		\WP_Mock::userFunction(
			'plugin_dir_path',
			array(
				'return' => $plugin_root_dir . '/',
			)
		);

		// Make the mock available globally to be used in uninstall.php.
		/** @var wpdb $wpdb */
		global $wpdb;

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.P
		$wpdb         = \Mockery::mock( '\wpdb' );
		$wpdb->prefix = 'wp_';

		$delete_transients_sql = "DELETE
            FROM wp_options
            WHERE option_name LIKE '\_transient\_bh_autologin_\_%'
            OR option_name LIKE '\_transient\_timeout\_bh_autologin_\_%'";

		$delete_transients_sql = str_replace( array( "\n", "\r", "\t" ), '', $delete_transients_sql );

		$delete_transients_sql = trim( (string) preg_replace( '!\s+!', ' ', $delete_transients_sql ) );

		$wpdb->shouldReceive( 'query' )
			->once()
			->with( $delete_transients_sql );

		$wpdb->shouldReceive( 'prepare' )
			->once()
			->with( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', 'wp_options', \Mockery::type( 'string' ), \Mockery::type( 'string' ) )
			->andReturn( $delete_transients_sql );

		$wpdb->shouldReceive( 'esc_like' )
			->andReturn( '\_transient\_timeout\_bh\_autologin\_\%' );

		$wpdb->options = 'wp_options';

		// Should delete all three options.
		\WP_Mock::userFunction(
			'delete_option',
			array(
				'times' => 3,
			)
		);

		$drop_table_sql = 'DROP TABLE IF EXISTS wp_autologin_urls';
		$wpdb->shouldReceive( 'prepare' )
			->once()
			->with( 'DROP TABLE IF EXISTS %i', 'wp_autologin_urls' )
			->andReturn( $drop_table_sql );
		$wpdb->shouldReceive( 'query' )
			->once()
			->with( $drop_table_sql );

		include $plugin_root_dir . '/uninstall.php';

		\Mockery::close();
	}
}

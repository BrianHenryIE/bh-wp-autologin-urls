<?php
/**
 * Tests for the settings page's changes to the values WP Wireframe is about to save.
 *
 * The page itself is covered by `tests/e2e-pw/settings.spec.ts`.
 *
 * @see Settings_Page
 *
 * @package bh-wp-autologin-urls
 * @author Brian Henry <BrianHenryIE@gmail.com>
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Admin;

use BrianHenryIE\WP_Autologin_URLs\API\Settings;
use BrianHenryIE\WP_Autologin_URLs\Settings_Interface;
use BrianHenryIE\WP_Autologin_URLs\Unit_Testcase;
use Mockery;
use WP_Mock;

/**
 * @coversDefaultClass \BrianHenryIE\WP_Autologin_URLs\Admin\Settings_Page
 */
class Settings_Page_Unit_Test extends Unit_Testcase {

	protected function get_sut(): Settings_Page {
		return new Settings_Page( Mockery::mock( Settings_Interface::class ), $this->logger );
	}

	/**
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function expiry_ages(): array {
		return array(
			'a number of seconds'      => array( '3600', 3600 ),
			'a product'                => array( '60*60*24', 86400 ),
			'a product with spaces'    => array( '60 * 60', 3600 ),
			'an integer'               => array( 7200, 7200 ),
			'characters to be removed' => array( '36s00', 3600 ),
			'a negative number'        => array( '-3600', 3600 ),
			'nothing numeric'          => array( 'abc', 0 ),
		);
	}

	/**
	 * @dataProvider expiry_ages
	 * @covers ::calculate_expiry_age
	 *
	 * @param mixed $entered What was entered in the field.
	 * @param int   $expected The number of seconds to save.
	 */
	public function test_calculate_expiry_age( mixed $entered, int $expected ): void {

		$result = $this->get_sut()->calculate_expiry_age(
			array(
				Settings::SECONDS_UNTIL_EXPIRY => $entered,
				Settings::LOG_LEVEL            => 'notice',
			)
		);

		$this->assertSame(
			array(
				Settings::SECONDS_UNTIL_EXPIRY => $expected,
				Settings::LOG_LEVEL            => 'notice',
			),
			$result
		);
	}

	/**
	 * The filter is shared with other plugins' settings pages.
	 *
	 * @covers ::calculate_expiry_age
	 */
	public function test_calculate_expiry_age_ignores_other_pages(): void {

		$other_plugins_values = array( 'seconds_until_expiry' => '60*60' );

		$this->assertSame( $other_plugins_values, $this->get_sut()->calculate_expiry_age( $other_plugins_values ) );
	}

	/**
	 * @covers ::remove_unsaved_defaults
	 */
	public function test_remove_unsaved_defaults_when_there_is_no_row(): void {

		WP_Mock::userFunction( 'get_option' )->andReturn( false );

		$result = $this->get_sut()->remove_unsaved_defaults(
			array(
				Settings::MAGIC_LINK_ENABLED   => 'magic_links_is_not_enabled',
				Settings::SECONDS_UNTIL_EXPIRY => 604800,
				Settings::SHOULD_USE_WP_LOGIN  => 'use_wp_login_is_not_enabled',
				Settings::ADMIN_ENABLED        => 'admin_is_not_enabled',
				Settings::KLAVIYO_PRIVATE_KEY  => '',
				Settings::LOG_LEVEL            => 'notice',
			)
		);

		$this->assertSame(
			array(
				Settings::ADMIN_ENABLED       => 'admin_is_not_enabled',
				Settings::KLAVIYO_PRIVATE_KEY => '',
				Settings::LOG_LEVEL           => 'notice',
			),
			$result
		);
	}

	/**
	 * Once a row exists, a setting changed back to its default must be saved.
	 *
	 * @covers ::remove_unsaved_defaults
	 */
	public function test_remove_unsaved_defaults_keeps_defaults_when_there_is_a_row(): void {

		WP_Mock::userFunction( 'get_option' )
			->with( Settings::MAGIC_LINK_ENABLED, false )
			->andReturn( 'magic_links_is_enabled' );

		$values = array( Settings::MAGIC_LINK_ENABLED => 'magic_links_is_not_enabled' );

		$this->assertSame( $values, $this->get_sut()->remove_unsaved_defaults( $values ) );
	}

	/**
	 * @covers ::remove_unsaved_defaults
	 */
	public function test_remove_unsaved_defaults_keeps_changed_values(): void {

		WP_Mock::userFunction( 'get_option' )->never();

		$values = array(
			Settings::MAGIC_LINK_ENABLED   => 'magic_links_is_enabled',
			Settings::SECONDS_UNTIL_EXPIRY => 3600,
			Settings::SHOULD_USE_WP_LOGIN  => 'use_wp_login_is_enabled',
		);

		$this->assertSame( $values, $this->get_sut()->remove_unsaved_defaults( $values ) );
	}

	/**
	 * Every filter the plugin applies is listed in the page's "Actions and Filters" section.
	 *
	 * @covers ::get_filters
	 */
	public function test_every_filter_applied_by_the_plugin_is_listed(): void {

		/** @var string $plugin_root_dir */
		global $plugin_root_dir;

		$applied_filters = array();

		$source_files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $plugin_root_dir . '/src' ) );
		/** @var \SplFileInfo $source_file */
		foreach ( $source_files as $source_file ) {
			if ( 'php' !== $source_file->getExtension() ) {
				continue;
			}
			preg_match_all( "/apply_filters\\(\\s*'([^']+)'/", (string) file_get_contents( $source_file->getPathname() ), $matches );
			$applied_filters = array_merge( $applied_filters, $matches[1] );
		}

		WP_Mock::passthruFunction( '__' );

		$get_filters = new \ReflectionMethod( Settings_Page::class, 'get_filters' );
		$get_filters->setAccessible( true );
		/** @var array<string,string> $listed_filters */
		$listed_filters = $get_filters->invoke( $this->get_sut() );

		$applied_filters = array_values( array_unique( $applied_filters ) );
		sort( $applied_filters );

		$listed_filter_names = array_keys( $listed_filters );
		sort( $listed_filter_names );

		$this->assertNotEmpty( $applied_filters );
		$this->assertSame( $applied_filters, $listed_filter_names );
	}

	/**
	 * Every WP-CLI command the plugin registers is listed in the page's "WP CLI" section.
	 *
	 * @covers ::get_cli_commands
	 */
	public function test_every_cli_command_registered_by_the_plugin_is_listed(): void {

		/** @var string $plugin_root_dir */
		global $plugin_root_dir;

		preg_match_all(
			"/WP_CLI::add_command\\(\\s*'([^']+)'/",
			(string) file_get_contents( $plugin_root_dir . '/src/class-bh-wp-autologin-urls.php' ),
			$matches
		);
		$registered_commands = $matches[1];

		WP_Mock::passthruFunction( '__' );

		$get_cli_commands = new \ReflectionMethod( Settings_Page::class, 'get_cli_commands' );
		$get_cli_commands->setAccessible( true );
		/** @var array<string,string> $listed_commands */
		$listed_commands = $get_cli_commands->invoke( $this->get_sut() );

		$this->assertNotEmpty( $registered_commands );
		$this->assertCount( count( $registered_commands ), $listed_commands );

		foreach ( $registered_commands as $registered_command ) {
			$this->assertNotEmpty(
				array_filter(
					array_keys( $listed_commands ),
					fn( string $listed_command ) => str_starts_with( $listed_command, 'wp ' . $registered_command . ' ' )
				),
				"`wp {$registered_command}` is not listed."
			);
		}
	}
}

<?php

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Logger;

use BrianHenryIE\WP_Autologin_URLs\Unit_Testcase;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\API\BH_WP_PSR_Logger;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\Logger_Settings_Interface;
use Mockery;
use ReflectionClass;
use WP_Mock;
use WP_User;

/**
 * @coversDefaultClass \BrianHenryIE\WP_Autologin_URLs\Logger\Klaviyo_Logs
 */
class Klaviyo_Logs_Unit_Test extends Unit_Testcase {

	/**
	 * Call the method with the arguments bh-wp-logger passes to its `{$plugin_slug}_bh_wp_logger_column` filter.
	 *
	 * @see \BrianHenryIE\WP_Autologin_URLs\WP_Logger\Admin\Logs_List_Table::column_default()
	 *
	 * @param string $column_output The cell's HTML so far.
	 * @param string $column_name   Which column the cell is in.
	 */
	protected function apply_column_filter( string $column_output, string $column_name ): string {

		$sut = new Klaviyo_Logs();

		$filter_arguments = array(
			$column_output,
			'bh-wp-autologin-urls',
			array(
				'time'    => '2026-12-05T12:00:00+00:00',
				'level'   => 'notice',
				'message' => $column_output,
				'context' => null,
			),
			$column_name,
			Mockery::mock( Logger_Settings_Interface::class ),
			Mockery::mock( BH_WP_PSR_Logger::class ),
		);

		return $sut->link_to_klaviyo_profile_search( ...$filter_arguments );
	}

	/**
	 * @covers ::link_to_klaviyo_profile_search
	 */
	public function test_klaviyo_user_is_linked_to_klaviyo_search(): void {

		// Without the constructor, which queries WordPress; `WP_User::__get()` reads from `data`.
		$wp_user       = ( new ReflectionClass( WP_User::class ) )->newInstanceWithoutConstructor();
		$wp_user->data = (object) array( 'user_email' => 'customer@example.org' );

		WP_Mock::userFunction( 'get_user_by' )
			->once()
			->with( 'id', '123' )
			->andReturn( $wp_user );

		$result = $this->apply_column_filter( 'Found user klaviyo:123 a1b2c3 from the querystring.', 'message' );

		$this->assertSame(
			'Found user <a href="https://www.klaviyo.com/search?q=customer@example.org">Klaviyo user a1b2c3</a> from the querystring.',
			$result
		);
	}

	/**
	 * @covers ::link_to_klaviyo_profile_search
	 */
	public function test_unknown_wp_user_is_left_as_text(): void {

		WP_Mock::userFunction( 'get_user_by' )
			->once()
			->with( 'id', '123' )
			->andReturn( false );

		$result = $this->apply_column_filter( 'Found user klaviyo:123 a1b2c3 from the querystring.', 'message' );

		$this->assertSame( 'Found user klaviyo:123 a1b2c3 from the querystring.', $result );
	}

	/**
	 * @covers ::link_to_klaviyo_profile_search
	 */
	public function test_other_columns_are_returned_unchanged(): void {

		WP_Mock::userFunction( 'get_user_by' )->never();

		$result = $this->apply_column_filter( 'klaviyo:123 a1b2c3', 'context' );

		$this->assertSame( 'klaviyo:123 a1b2c3', $result );
	}
}

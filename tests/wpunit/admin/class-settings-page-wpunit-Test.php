<?php
/**
 * The settings page's template, and the filter which replaced it, were removed in 3.0.0.
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Admin;

use BrianHenryIE\WP_Autologin_URLs\API\Settings;
use BrianHenryIE\WP_Autologin_URLs\WPUnit_Testcase;

/**
 * @coversDefaultClass \BrianHenryIE\WP_Autologin_URLs\Admin\Settings_Page
 */
class Settings_Page_WPUnit_Test extends WPUnit_Testcase {

	/**
	 * @covers ::warn_of_removed_template_filter
	 */
	public function test_a_site_using_the_removed_template_filter_is_warned(): void {

		add_filter( Settings_Page::REMOVED_TEMPLATE_FILTER, fn( string $template ) => $template );

		$this->setExpectedDeprecated( Settings_Page::REMOVED_TEMPLATE_FILTER );

		$sut = new Settings_Page( new Settings(), $this->logger );

		$sut->warn_of_removed_template_filter();

		$this->assertTrue( $this->logger->hasWarningThatContains( 'is deprecated since' ) );
	}

	/**
	 * @covers ::warn_of_removed_template_filter
	 */
	public function test_a_site_not_using_the_removed_template_filter_is_not_warned(): void {

		$sut = new Settings_Page( new Settings(), $this->logger );

		$sut->warn_of_removed_template_filter();

		$this->assertFalse( $this->logger->hasWarningRecords() );
	}
}

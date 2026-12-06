<?php

namespace BrianHenryIE\WP_Autologin_URLs;

use BrianHenryIE\ColorLogger\ColorLogger;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerInterface;
use Codeception\Test\Unit;
use WP_Mock;
use function Patchwork\restoreAll;

class Unit_Testcase extends Unit {

	protected LoggerInterface $logger;

	protected function setUp(): void {
		parent::setUp();
		WP_Mock::setUp();

		// Use the Strauss-prefixed logger interface for this project.
		$this->logger = new class() extends ColorLogger implements LoggerInterface {
		};

		// Called by the plugin's `add_action()` and `add_filter()` wrappers; WP_Mock does not define it.
		WP_Mock::userFunction( '_wp_filter_build_unique_id' )->andReturn( 'unique-id' );
	}

	protected function tearDown(): void {
		parent::_tearDown();
		WP_Mock::tearDown();
		restoreAll();
	}
}

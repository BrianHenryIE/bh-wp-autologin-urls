<?php
/**
 * The two filters applied when deciding whether to add autologin codes to an email were renamed in
 * 3.0.0. The old names must keep working, with a deprecation warning.
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\WP_Includes;

use BrianHenryIE\WP_Autologin_URLs\API_Interface;
use BrianHenryIE\WP_Autologin_URLs\Settings_Interface;
use BrianHenryIE\WP_Autologin_URLs\WPUnit_Testcase;
use Mockery;
use WP_User;

/**
 * @coversDefaultClass \BrianHenryIE\WP_Autologin_URLs\WP_Includes\WP_Mail
 */
class WP_Mail_WPUnit_Test extends WPUnit_Testcase {

	const CHANGED_MESSAGE = 'message with autologin codes';

	/**
	 * @param bool $expect_codes_added Should the API be asked to add autologin codes to the message.
	 */
	protected function get_sut( bool $expect_codes_added ): WP_Mail {

		$api = Mockery::mock( API_Interface::class );
		$api->shouldReceive( 'add_autologin_to_message' )
			->times( $expect_codes_added ? 1 : 0 )
			->andReturn( self::CHANGED_MESSAGE );

		$settings = Mockery::mock( Settings_Interface::class );
		$settings->shouldReceive( 'get_add_autologin_for_admins_is_enabled' )->andReturnFalse();
		$settings->shouldReceive( 'get_disallowed_subjects_regex_array' )->andReturn( array() );

		return new WP_Mail( $api, $settings, $this->logger );
	}

	/**
	 * @param string $role The recipient's role.
	 *
	 * @return array{to:string, subject:string, message:string, attachments:array<string>}
	 */
	protected function get_wp_mail_args( string $role ): array {

		/** @var WP_User $user */
		$user = self::factory()->user->create_and_get( array( 'role' => $role ) );

		return array(
			'to'          => $user->user_email,
			'subject'     => 'Your order is complete',
			'message'     => 'See ' . get_site_url() . '/my-account/',
			'attachments' => array(),
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function for_users_filter_names(): array {
		return array(
			'new name' => array( 'bh_wp_autologin_urls_for_users' ),
			'old name' => array( 'autologin_urls_for_users' ),
		);
	}

	/**
	 * Administrators' emails are not changed by default; the filter can allow it.
	 *
	 * @dataProvider for_users_filter_names
	 * @covers ::add_autologin_links_to_email
	 * @covers ::apply_renamed_filter
	 *
	 * @param string $filter_name The filter's new or old name.
	 */
	public function test_for_users_filter( string $filter_name ): void {

		$is_deprecated = ! str_starts_with( $filter_name, 'bh_wp_' );
		if ( $is_deprecated ) {
			$this->setExpectedDeprecated( $filter_name );
		}

		$filter_arguments = array();
		add_filter(
			$filter_name,
			function ( bool $should_add_autologin, WP_User $user, array $wp_mail_args ) use ( &$filter_arguments ) {
				$filter_arguments = func_get_args();
				return true;
			},
			10,
			3
		);

		$wp_mail_args = $this->get_wp_mail_args( 'administrator' );

		$result = $this->get_sut( true )->add_autologin_links_to_email( $wp_mail_args );

		$this->assertSame( self::CHANGED_MESSAGE, $result['message'] );
		$this->assertFalse( $filter_arguments[0] );
		$this->assertSame( $wp_mail_args['to'], $filter_arguments[1]->user_email );
		$this->assertSame( $wp_mail_args, $filter_arguments[2] );

		$this->assertSame( $is_deprecated, $this->logger->hasWarningThatContains( 'is deprecated since' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function disallowed_subject_regexes_filter_names(): array {
		return array(
			'new name' => array( 'bh_wp_autologin_urls_disallowed_subject_regexes' ),
			'old name' => array( 'autologin_urls_disallowed_subject_regexes' ),
		);
	}

	/**
	 * A subject matched by a regex added with the filter is not given autologin codes.
	 *
	 * @dataProvider disallowed_subject_regexes_filter_names
	 * @covers ::add_autologin_links_to_email
	 * @covers ::apply_renamed_filter
	 *
	 * @param string $filter_name The filter's new or old name.
	 */
	public function test_disallowed_subject_regexes_filter( string $filter_name ): void {

		$is_deprecated = ! str_starts_with( $filter_name, 'bh_wp_' );
		if ( $is_deprecated ) {
			$this->setExpectedDeprecated( $filter_name );
		}

		add_filter(
			$filter_name,
			function ( array $disallowed_subjects_regex_array, WP_User $user, array $wp_mail_args ): array {
				$disallowed_subjects_regex_array[] = '/^Your order.*$/';
				return $disallowed_subjects_regex_array;
			},
			10,
			3
		);

		$wp_mail_args = $this->get_wp_mail_args( 'subscriber' );

		$result = $this->get_sut( false )->add_autologin_links_to_email( $wp_mail_args );

		$this->assertSame( $wp_mail_args['message'], $result['message'] );

		$this->assertSame( $is_deprecated, $this->logger->hasWarningThatContains( 'is deprecated since' ) );
	}

	/**
	 * A value changed by the old name's filter is passed on to the new name's.
	 *
	 * @covers ::apply_renamed_filter
	 */
	public function test_the_old_filter_runs_before_the_new_one(): void {

		$this->setExpectedDeprecated( 'autologin_urls_for_users' );

		add_filter( 'autologin_urls_for_users', '__return_true' );

		$value_given_to_new_filter = null;
		add_filter(
			'bh_wp_autologin_urls_for_users',
			function ( bool $should_add_autologin ) use ( &$value_given_to_new_filter ): bool {
				$value_given_to_new_filter = $should_add_autologin;
				return false;
			}
		);

		$wp_mail_args = $this->get_wp_mail_args( 'administrator' );

		$result = $this->get_sut( false )->add_autologin_links_to_email( $wp_mail_args );

		$this->assertTrue( $value_given_to_new_filter );
		$this->assertSame( $wp_mail_args['message'], $result['message'] );
	}

	/**
	 * @covers ::apply_renamed_filter
	 */
	public function test_nothing_is_logged_when_the_old_names_are_not_used(): void {

		$this->get_sut( true )->add_autologin_links_to_email( $this->get_wp_mail_args( 'subscriber' ) );

		$this->assertFalse( $this->logger->hasWarningRecords() );
	}
}

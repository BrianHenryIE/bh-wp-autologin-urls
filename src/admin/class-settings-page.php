<?php
/**
 * The wp-admin settings page, at Settings › Autologin URLs.
 *
 * Built with WP Wireframe: the fields are described in an array, and the library prints the page,
 * and saves it over REST.
 *
 * Every field is saved to its own row in `wp_options`, named by the field's id, with exactly the
 * values {@see Settings} has always read. Do not change an id, an option value or a field type
 * without migrating the options already saved on sites.
 *
 * @link       https://BrianHenry.ie
 * @since      1.0.0
 *
 * @package    bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Admin;

use BrianHenryIE\WP_Autologin_URLs\API\Settings;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerAwareTrait;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerInterface;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LogLevel;
use BrianHenryIE\WP_Autologin_URLs\Settings_Interface;
use BrianHenryIE\WP_Autologin_URLs\Wireframe\App;

use function BrianHenryIE\WP_Autologin_URLs\add_filter;

/**
 * Registers the settings page with WP Wireframe, and describes its fields.
 */
class Settings_Page {
	use LoggerAwareTrait;

	/**
	 * Settings which are not given a row in `wp_options` until they are changed from their default.
	 *
	 * The page used to register these three with WordPress's Settings API with a default, and
	 * `update_option()` does nothing when the new value is the value `get_option()` already returns.
	 *
	 * @var array<string,string|int> The default value, keyed by option name.
	 */
	const NOT_SAVED_WHILE_DEFAULT = array(
		Settings::MAGIC_LINK_ENABLED   => 'magic_links_is_not_enabled',
		Settings::SECONDS_UNTIL_EXPIRY => 604800,
		Settings::SHOULD_USE_WP_LOGIN  => 'use_wp_login_is_not_enabled',
	);

	/**
	 * Settings_Page constructor.
	 *
	 * @param Settings_Interface $settings The plugin's settings, for its slug and version.
	 * @param LoggerInterface    $logger PSR logger.
	 */
	public function __construct(
		protected Settings_Interface $settings,
		LoggerInterface $logger
	) {
		$this->setLogger( $logger );
	}

	/**
	 * Add the page, at `wp-admin/options-general.php?page=bh-wp-autologin-urls`, and its REST routes,
	 * at `bh-wp-autologin-urls/v1/settings/default`.
	 *
	 * Runs on every request, not only in wp-admin, because the page is saved over REST.
	 *
	 * @hooked init
	 * @see \BrianHenryIE\WP_Autologin_URLs\BH_WP_Autologin_URLs::define_admin_ui_hooks()
	 */
	public function register_page(): void {

		App::boot(
			array(
				'prefix'     => $this->settings->get_plugin_slug(),
				'page_title' => 'Autologin URLs',
				'parent'     => 'settings',
				'capability' => 'manage_options',
				'version'    => $this->settings->get_plugin_version(),
				'config'     => $this->get_config(),
			)
		);

		add_filter( 'wp-wireframe/save/payload', array( $this, 'calculate_expiry_age' ), 10, 1 );
		add_filter( 'wp-wireframe/save/payload', array( $this, 'remove_unsaved_defaults' ), 11, 1 );

		// The library's "Reset" button deletes every row; the page has never offered that.
		add_filter( $this->settings->get_plugin_slug() . '/can_reset', '__return_false' );
	}

	/**
	 * The page's template could be replaced with this filter until 3.0.0.
	 */
	const REMOVED_TEMPLATE_FILTER = 'bh_wp_autologin_urls_admin_settings_page_template';

	/**
	 * When the settings page is opened, tell the site's developer if they are still using the filter
	 * which replaced the page's template: it no longer does anything.
	 *
	 * @hooked load-settings_page_bh-wp-autologin-urls
	 * @see \BrianHenryIE\WP_Autologin_URLs\BH_WP_Autologin_URLs::define_admin_ui_hooks()
	 */
	public function warn_of_removed_template_filter(): void {

		if ( ! has_filter( self::REMOVED_TEMPLATE_FILTER ) ) {
			return;
		}

		$message = __( 'The settings page is no longer printed with a template, so it cannot be replaced.', 'bh-wp-autologin-urls' );

		$this->logger->warning(
			'The {filter} filter is deprecated since {version} and no longer used. {message}',
			array(
				'filter'  => self::REMOVED_TEMPLATE_FILTER,
				'version' => '3.0.0',
				'message' => $message,
			)
		);

		_deprecated_hook( esc_html( self::REMOVED_TEMPLATE_FILTER ), '3.0.0', '', esc_html( $message ) );
	}

	/**
	 * The filters the plugin applies, for the "Actions and Filters" section. It fires no actions of its own.
	 *
	 * Keep in step with the plugin's `apply_filters()` calls.
	 *
	 * @return array<string,string> Description, keyed by filter name.
	 */
	protected function get_filters(): array {
		return array(
			'bh_wp_autologin_urls_for_users'             => __( 'Whether to add autologin codes to the URLs in an email to a user. Administrators are excluded unless enabled above. Passed the user and the wp_mail() arguments.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_disallowed_subject_regexes' => __( 'The regular expressions matching the subjects of emails which should not have autologin codes added. Passed the user and the wp_mail() arguments.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_get_wp_user'           => __( 'Find the user for an id, username or email address, e.g. from another plugin\'s records.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_should_delete_code_after_use' => __( 'Return false to allow an autologin code to be used more than once, until it expires. Passed the user id.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_send_magic_link_email' => __( 'Return false to stop a magic link email being sent. Passed the autologin URL, the user and the number of seconds until it expires.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_magic_link_email_template' => __( 'The path of the template for the magic link email.', 'bh-wp-autologin-urls' ),
			'bh_wp_autologin_urls_admin_user_edit_template' => __( 'The path of the template which shows a user\'s autologin URL on their profile page.', 'bh-wp-autologin-urls' ),
		);
	}

	/**
	 * The "Actions and Filters" section.
	 */
	protected function get_hooks_html(): string {

		$html = '<p>' . sprintf(
			/* translators: %s is the name of a filter. */
			esc_html__( 'To exclude emails with particular subjects from having autologin codes added, add regular expressions matching the subjects with the %s filter. e.g. a password reset email does not need an autologin code added to its URLs.', 'bh-wp-autologin-urls' ),
			'<code>bh_wp_autologin_urls_disallowed_subject_regexes</code>'
		) . '</p>';

		$html .= '<ul>';
		foreach ( $this->get_filters() as $filter_name => $description ) {
			$html .= sprintf( '<li><code>%s</code> – %s</li>', esc_html( $filter_name ), esc_html( $description ) );
		}
		$html .= '</ul>';

		return $html;
	}

	/**
	 * The WP-CLI commands the plugin registers, for the "WP CLI" section.
	 *
	 * Keep in step with {@see \BrianHenryIE\WP_Autologin_URLs\BH_WP_Autologin_URLs::define_cli_hooks()}.
	 *
	 * @return array<string,string> Description, keyed by the command and its arguments.
	 */
	protected function get_cli_commands(): array {
		return array(
			'wp autologin-urls get-url <user> [<url>] [<expires_in>]'         => __( 'Print a URL with an autologin code for the user. The URL defaults to the site\'s home page, and the code expires in one week unless a number of seconds is given.', 'bh-wp-autologin-urls' ),
			'wp autologin-urls send-magic-link <user> [<url>] [<expires_in>]' => __( 'Email the user a magic login link. The code expires in 15 minutes unless a number of seconds is given.', 'bh-wp-autologin-urls' ),
		);
	}

	/**
	 * The "WP CLI" section.
	 */
	protected function get_cli_commands_html(): string {

		$html = '<p>' . esc_html__( 'The user is a user id, a username, or an email address.', 'bh-wp-autologin-urls' ) . '</p>';

		$html .= '<ul>';
		foreach ( $this->get_cli_commands() as $command => $description ) {
			$html .= sprintf( '<li><code>%s</code> – %s</li>', esc_html( $command ), esc_html( $description ) );
		}
		$html .= '</ul>';

		return $html;
	}

	/**
	 * A URL (non-working) which looks like how the real ones will appear.
	 */
	protected function get_example_url(): string {
		return site_url() . '/?autologin=' . get_current_user_id() . '~Yxu1UQG8IwJO';
	}

	/**
	 * Do not create a row only to hold a setting's default value.
	 *
	 * The page sends every field when it is saved, and the library would save each one.
	 *
	 * @hooked wp-wireframe/save/payload
	 * @see Settings_Page::register_page()
	 * @see Settings_Page::NOT_SAVED_WHILE_DEFAULT
	 *
	 * @param array<string,mixed> $values The sanitized values about to be saved, keyed by field id.
	 *
	 * @return array<string,mixed>
	 */
	public function remove_unsaved_defaults( array $values ): array {

		foreach ( self::NOT_SAVED_WHILE_DEFAULT as $option_name => $default_value ) {

			if ( ! array_key_exists( $option_name, $values ) || $values[ $option_name ] !== $default_value ) {
				continue;
			}

			// `false` is never a saved value of these options, so it shows there is no row.
			if ( false === get_option( $option_name, false ) ) {
				unset( $values[ $option_name ] );
			}
		}

		return $values;
	}

	/**
	 * The paths of the screens the magic link button is added to, e.g. `wp-login.php, my-account/`.
	 */
	protected function get_login_screens(): string {

		$site_url = trailingslashit( site_url() );

		$login_screens = array( str_replace( $site_url, '', wp_login_url() ) );

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$login_screens[] = str_replace( $site_url, '', wc_get_page_permalink( 'myaccount' ) );

			// If "Allow customers to log into an existing account during checkout" is checked.
			if ( 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) {
				$login_screens[] = str_replace( $site_url, '', wc_get_page_permalink( 'checkout' ) );
			}
		}

		return implode( ', ', $login_screens );
	}

	/**
	 * The expiry age may be entered as a product, e.g. `60*60*24`. Save the number of seconds.
	 *
	 * The filter is shared by every plugin using WP Wireframe; the field's id – the option name –
	 * is what identifies this plugin's settings.
	 *
	 * @hooked wp-wireframe/save/payload
	 * @see Settings_Page::register_page()
	 *
	 * @param array<string,mixed> $values The sanitized values about to be saved, keyed by field id.
	 *
	 * @return array<string,mixed>
	 */
	public function calculate_expiry_age( array $values ): array {

		if ( ! isset( $values[ Settings::SECONDS_UNTIL_EXPIRY ] ) || ! is_scalar( $values[ Settings::SECONDS_UNTIL_EXPIRY ] ) ) {
			return $values;
		}

		// Remove anything that is not a digit or "*".
		$expiry_age = (string) preg_replace( '/[^0-9*]/', '', (string) $values[ Settings::SECONDS_UNTIL_EXPIRY ] );

		$values[ Settings::SECONDS_UNTIL_EXPIRY ] = (int) abs(
			array_product( array_map( 'intval', explode( '*', $expiry_age ) ) )
		);

		return $values;
	}

	/**
	 * The page: its text, and a field for each setting.
	 *
	 * With `individual_options`, each field is saved to the `wp_options` row named by its `id`.
	 *
	 * The on/off settings are radio buttons rather than toggles because a toggle is saved as `'1'` or
	 * `'0'`, and these options have always held the strings below.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_config(): array {

		$example_url = $this->get_example_url();

		$enabled  = __( 'Enabled', 'bh-wp-autologin-urls' );
		$disabled = __( 'Disabled', 'bh-wp-autologin-urls' );

		return array(
			'title'              => 'Autologin URLs',
			'subtitle'           => __( 'Adds single-use passwords to URLs in WordPress emails.', 'bh-wp-autologin-urls' ),
			'individual_options' => true,
			'header_actions'     => array(
				array(
					'id'    => 'view-logs',
					'label' => __( 'View Logs', 'bh-wp-autologin-urls' ),
					'href'  => admin_url( 'admin.php?page=bh-wp-autologin-urls-logs' ),
				),
			),
			'sections'           => array(
				array(
					'id'     => 'about',
					'title'  => '',
					'fields' => array(
						array(
							'id'   => 'about',
							'type' => 'html',
							'args' => array(
								'content' => '<p>' . sprintf(
									/* translators: %s is an example URL with an autologin code. */
									esc_html__( 'With this plugin enabled, when emails are sent from WordPress (and its plugins) to users, a login code is added to each URL in the emails, which automatically logs users into the site when they visit. Modified URLs take the form %s, and will often be transparent to users, due to HTML formatted (rich text) emails.', 'bh-wp-autologin-urls' ),
									'<code>' . esc_url( $example_url ) . '</code>'
								) . '</p>',
							),
						),
					),
				),
				array(
					'id'     => 'settings',
					'title'  => __( 'Settings', 'bh-wp-autologin-urls' ),
					'fields' => array(
						array(
							'id'          => Settings::MAGIC_LINK_ENABLED,
							'type'        => 'radio',
							'label'       => __( 'Enable magic links on login screens?', 'bh-wp-autologin-urls' ),
							'description' => sprintf(
								/* translators: %s is a list of the login screens' paths, e.g. "wp-login.php, my-account/". */
								__( 'Add a button beside login buttons allowing users to send themselves an email with an instant login link. When enabling magic links, be sure to check the appearance of the button on your login screens (%s) and make appropriate CSS changes if necessary.', 'bh-wp-autologin-urls' ),
								$this->get_login_screens()
							),
							'default'     => 'magic_links_is_not_enabled',
							'args'        => array(
								'options' => array(
									'magic_links_is_enabled'     => $enabled,
									'magic_links_is_not_enabled' => $disabled,
								),
							),
						),
						array(
							'id'          => Settings::SECONDS_UNTIL_EXPIRY,
							'type'        => 'text',
							'label'       => __( 'Email autologin URLs expiry age', 'bh-wp-autologin-urls' ),
							'description' => __( 'Number of seconds until each code expires. Default: 604800 (one week).', 'bh-wp-autologin-urls' ),
							'default'     => '604800',
							'required'    => true,
							'validation'  => 'regex:/^[0-9* ]*[0-9][0-9* ]*$/',
						),
						array(
							'id'          => Settings::ADMIN_ENABLED,
							'type'        => 'radio',
							'label'       => __( 'Add autologin urls to admin emails?', 'bh-wp-autologin-urls' ),
							'description' => __( 'When enabled, emails to administrators will contain autologin URLs.', 'bh-wp-autologin-urls' ),
							'default'     => 'admin_is_not_enabled',
							'args'        => array(
								'options' => array(
									'admin_is_enabled'     => $enabled,
									'admin_is_not_enabled' => $disabled,
								),
							),
						),
					),
				),
				array(
					'id'     => 'integrations',
					'title'  => __( 'Integrations', 'bh-wp-autologin-urls' ),
					'fields' => array(
						array(
							'id'      => Settings::KLAVIYO_PRIVATE_KEY,
							'type'    => 'text',
							'label'   => __( 'Klaviyo Private Key', 'bh-wp-autologin-urls' ),
							'default' => '',
						),
						// A field's `description` is printed as plain text, so the link has a field of its own.
						array(
							'id'   => 'klaviyo_api_keys_link',
							'type' => 'html',
							'args' => array(
								'content' => '<p>' . sprintf(
									/* translators: %s is a link to the Klaviyo account API keys page. */
									esc_html__( 'Find your API keys at %s.', 'bh-wp-autologin-urls' ),
									'<a href="https://www.klaviyo.com/account#api-keys-tab" target="_blank" rel="noopener noreferrer">klaviyo.com/account#api-keys-tab</a>'
								) . '</p>',
							),
						),
					),
				),
				array(
					'id'     => 'troubleshooting',
					'title'  => __( 'Troubleshooting', 'bh-wp-autologin-urls' ),
					'fields' => array(
						array(
							'id'          => Settings::SHOULD_USE_WP_LOGIN,
							'type'        => 'radio',
							'label'       => __( 'Use wp-login.php?', 'bh-wp-autologin-urls' ),
							'description' => __( 'If users are not being logged in or if they need to refresh the page after landing, this will perform the login on wp-login.php before redirecting to the correct URL.', 'bh-wp-autologin-urls' ),
							'default'     => 'use_wp_login_is_not_enabled',
							'args'        => array(
								'options' => array(
									'use_wp_login_is_enabled' => $enabled,
									'use_wp_login_is_not_enabled' => $disabled,
								),
							),
						),
						array(
							'id'          => Settings::LOG_LEVEL,
							'type'        => 'select',
							'label'       => __( 'Log level', 'bh-wp-autologin-urls' ),
							'description' => __( 'Set to Debug to diagnose problems, Info to see times this plugin is logging users in. Warning: debug logs will contain autologin codes. Default: Notice.', 'bh-wp-autologin-urls' ),
							'default'     => Settings::DEFAULT_LOG_LEVEL,
							'args'        => array(
								'options' => array(
									'none'            => __( 'None', 'bh-wp-autologin-urls' ),
									LogLevel::ERROR   => __( 'Error', 'bh-wp-autologin-urls' ),
									LogLevel::WARNING => __( 'Warning', 'bh-wp-autologin-urls' ),
									LogLevel::NOTICE  => __( 'Notice', 'bh-wp-autologin-urls' ),
									LogLevel::INFO    => __( 'Info', 'bh-wp-autologin-urls' ),
									LogLevel::DEBUG   => __( 'Debug', 'bh-wp-autologin-urls' ),
								),
							),
						),
					),
				),
				array(
					'id'     => 'hooks',
					'title'  => __( 'Actions and Filters', 'bh-wp-autologin-urls' ),
					'fields' => array(
						array(
							'id'   => 'hooks',
							'type' => 'html',
							'args' => array(
								'content' => $this->get_hooks_html(),
							),
						),
					),
				),
				array(
					'id'     => 'wp-cli',
					'title'  => __( 'WP CLI', 'bh-wp-autologin-urls' ),
					'fields' => array(
						array(
							'id'   => 'wp-cli',
							'type' => 'html',
							'args' => array(
								'content' => $this->get_cli_commands_html(),
							),
						),
					),
				),
				array(
					'id'     => 'links',
					'title'  => '',
					'fields' => array(
						array(
							'id'   => 'links',
							'type' => 'html',
							'args' => array(
								'content' => '<p><a href="https://wordpress.org/support/plugin/bh-wp-autologin-urls">Support on WordPress.org</a> &#x2022; <a href="https://github.com/BrianHenryIE/bh-wp-autologin-urls">Code on GitHub</a> &#x2022; <a href="https://BrianHenry.ie">Plugin by BrianHenryIE</a></p>',
							),
						),
					),
				),
			),
		);
	}
}

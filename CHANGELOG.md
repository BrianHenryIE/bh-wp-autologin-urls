### 3.0.0 December 2026

* The settings page (Settings › Autologin URLs) is rebuilt with [WP Wireframe](https://github.com/tdrayson/wp-wireframe) and saves over REST. Every setting is saved to the same `wp_options` row, with the same values, as before
* The on/off settings are radio buttons; the logs link is a button in the page's header
* The settings page lists the plugin's filters and WP-CLI commands
* Deprecated: the `autologin_urls_for_users` and `autologin_urls_disallowed_subject_regexes` filters are renamed `bh_wp_autologin_urls_for_users` and `bh_wp_autologin_urls_disallowed_subject_regexes`. The old names still work, with a deprecation notice and a warning in the plugin's log
* Breaking: removed `templates/admin/settings-page.php` and the `bh_wp_autologin_urls_admin_settings_page_template` filter – the settings page can no longer be replaced with a template. A site still hooked to the filter gets a deprecation notice, and a warning in the plugin's log, when the settings page is opened
* Breaking: the settings are no longer registered with WordPress's Settings API (`register_setting()`), and the `Admin\Settings_Fields` classes are removed
* Dev: Playwright tests for the settings page, asserting over REST on the raw `wp_options` rows
* Dev: `development-plugin` REST endpoint to read and write the plugin's raw `wp_options` rows; fixed its fatal error when the log level is "none"
* Fix: the logs page did not display – bh-wp-logger 0.4.0 added `$plugin_slug` as the second argument of its `{$plugin_slug}_bh_wp_logger_column` filter, a fatal `TypeError` in `Klaviyo_Logs::link_to_klaviyo_profile_search()` whenever there was a log entry to print
* Fix: every hook is registered through `add_action()` / `add_filter()` wrappers (`src/wp-includes/functions-hooks.php`) which catch and log what the callback throws; a failing filter passes its value on unfiltered. Outside production the exception is rethrown after logging
* Fix: fatal error with bh-wp-logger 0.6.0, which requires `get_plugin_slug_underscored()` of its settings – added to `Settings`
* Update bh-wp-logger to 0.6.0
* Tested up to WordPress 7.2
* Dev: `development-plugin`, mounted by wp-env only, with REST endpoints to write to and empty the plugin's log when arranging E2E tests
* Dev: Playwright test for the logs page
* Dev: "Tested up to" is declared in `README.txt` only, as Plugin Check now requires
* Dev: E2E tests run on WordPress 7.2 (`7.2-branch`), and CI runs on PHP 8.6
* Dev: fix flaky newsletter E2E tests on WebKit – the "Send now" form submission could be cancelled by the next navigation, leaving the newsletter a draft

### 2.7.0 October 2026

* Add: browser, IP address and location (when WooCommerce geolocation is available) of the request in magic link emails, so recipients can tell if it wasn't them
* Add: `get_request_details()` to `API_Interface`
* Fix: The Newsletter Plugin 9.3.7+ compatibility – its tracking links are signed in a new format, so they were rejected and each click counted as a failed login attempt
* Update dependencies
* Tested up to WordPress 7.1
* Dev: E2E tests run against the built plugin zip across PHP 8.1–8.5, and log in using `@wordpress/e2e-test-utils-playwright`

### 2.6.0

* Security: rate limiting never actually blocked anything – failed autologin attempts are now counted and enforced
* Security: malformed autologin codes are recorded against the IP and user again, restoring brute-force protection lost when the failure transients were replaced by a rate limiter
* Fix: repeated use of a valid autologin link no longer exhausts the rate limit – only failures are counted
* Fix: don't show autologin URLs in the admin UI for administrator accounts
* Fix: MailPoet 5.34 compatibility – the removed `MailPoet\Models\Subscriber` legacy model replaced with its Doctrine equivalents
* Fix: usernames which are entirely numeric failed to resolve in `API::get_wp_user()`
* Fix: fatal error when an integration's constructor has an untyped or union-typed parameter
* Fix: fatal error prefilling the WooCommerce checkout when the session handler has no `set_customer_session_cookie()`
* Fix: `get_ip_address()` when `HTTP_X_FORWARDED_FOR` cannot be parsed
* Fix: REST API `expires_in` schema – `int` is not a valid type (WordPress `_doing_it_wrong` since 5.5), and it was wrongly marked `format: url`
* Fix: PHP 8.1 deprecations – `FILTER_SANITIZE_STRING` / `FILTER_SANITIZE_STRIPPED`
* Fix: PHP 8.4 deprecation – implicit nullable parameter
* Fix: a failure storing an autologin code no longer breaks the operation it was hooked into – notably `wp_mail()`, where an uncaught exception could break other plugins' emails
* Fix: catch throwables at every hook the plugin registers, so it can never fatal a site; failures are logged and shown as an admin notice
* Fix: `$wpdb` error messages were lost before the exception was created, so the error admin notice had no detail
* Fix: don't email a magic "Sign-in Link" when no autologin code could be created
* Add: `get_wp_user()` to `API_Interface`
* Tested up to WordPress 7.0
* Dev: dev environment modernized – wp-browser 4 / Codeception 5, PHPStan level 8 over `src` and `tests`, PHPCS clean, Rector, Playwright against WordPress 7.0, rebuilt GitHub Actions

### 2.5.0

* Add filter `bh_wp_autologin_urls_get_wp_user`
* Add filter `bh_wp_autologin_urls_send_magic_link_email`
* Better handle `wp_mail` using an array of recipients

### 2.4.2

* Fix: fatal error with User Switching plugin – firing `wp_login` too early

### 2.4.1

* Fix fatal error with WooCommerce HPOS meta boxes hook – strict typing issue

### 2.4.0

* Add: REST API
* Add/fix: prefill WooCommerce checkout with user details from The Newsletter Plugin, Klaviyo, Mailpoet
* Fix: fatal error on first request after WooCommerce is deleted from filesystem
* Fix: broken WooCommerce orders page
* Fix: strpos() null error when HTTP_USER_AGENT missing. Thanks @sisaacrussell
* Improve: logging
* Improve: don't add autologin codes to The Newsletter Plugin emails' URLs

### 2.3.0

* Add: "Send magic link email" button on users list table
* Fix: bug with bh-wp-logger – thanks @Amit-Biswas
* Add: screenshots to .org plugin page
* Add: CLI documentation
* Fix: minor wording
* Dev: add Playwright tests

### 2.2.0

* Add: configurable template for `user-edit.php` autologin URL
* Add: `user-edit.php` autologin URL click to copy to clipboard
* Fix: "Email Magic Link" on `wp-login.php` was disabled when Firefox autofilled the username
* Fix: JS for logs page were excluded from the plugin archive

### 2.1.1

* Fix: Default expiry time when omitted in CLI was parsing as 0
* Add: Warning that logs may contain autologin codes

### 2.1.0

* Add: CLI commands `wp autologin-urls get-url` and `wp autologin-urls send-magic-link`
* Fix: Links to `/wp-admin` were redirecting to wp-login screen because `$_COOKIE` was not yet set
* Performance: Return early when no querystring set
* Fix: `wp_safe_redirect()` `exit()` is now conditional

### 2.0.0

* Breaking: UI for regex subject filters removed (functionality still exists through filters)
* Fix: Use correct `determine_current_user` filter for login

* Update library: RateLimit library has bugfix to handle `false` returned from transients for expected `array`
* Update library: bh-wp-logger library has performance and feature improvements

### 1.10.0

* Add `bh_wp_autologin_urls_should_delete_code_after_use` filter
* Improved logging

### 1.9.0

* Add: checkbox to enable/disable magic links
* Add: magic link button on WooCommerce checkout
* Add: enable overriding the settings page template
* Improve: logging
* Dev: use Alley Interactive autoloader

### 1.8.0

* Add: ignore requests from bots (check HTTP_USER_AGENT for "bot")
* Fix: do not redirect_to wp-login.php, unwrap the inner redirect_to and use that
* Fix: unprefixed Klaviyo\ApiException.
    
### 1.7.1

* Fix: set content type on HTML emails
* Fix: do not generate autologin URLs when serving WC_Orders over REST API
* Improve: hyperlinks in log table

### 1.7.0

* Add: Magic-link emails on wp-login.php and WooCommerce login forms
* Add: Git Updater
* Improved PHPCS and logging

### 1.6.3

* Fix: Catch Klaviyo API errors
* Language: Include generated .pot file

### 1.6.2

* Dependency: updated logger library for performance

### 1.6.1

Fix: Fatal error when Klaviyo querystring was defined but empty
Fix: fatal error when `plugin_action_links_{}` filter called with null as parameter values (Jetpack)
Fix: (temp) Error when WooCommerce shuts down due to virtual WC_Customer
Fix: error when wp_mail's $to is an array

### 1.6.0

* Add: Settings and logs link on plugin install confirmation page
* Fix: Prefilling WooCommerce customer data when no WP_User available: missing function parameter, wc_get_orders called too soon 

### 1.5.0

* Add: Support for using Klaviyo tracking links as autologin links
* Change: Use library nikolaposa/rate-limit for rate limiting rather than internal code
* Add: interface for integrations
* Fix: Return early when user is already logged in
* Fix: Error when Guzzle not prefixed
* Dev: Project structure changed

### 1.4.0

* Add: On admin UI single order page, add the autologin code to the "Customer payment page" link
* Security: Exclude emails with multiple recipients

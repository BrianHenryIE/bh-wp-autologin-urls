// The settings page (wp-admin/options-general.php?page=bh-wp-autologin-urls) saves each setting to
// its own row in wp_options. Sites already have those rows, and `Settings` reads them, so however
// the page is built, the rows it writes – their names and their exact values – must not change.
//
// Each test arranges the rows over REST, changes one setting in the UI, and asserts over REST on
// the raw `option_value` of every one of the plugin's rows: the changed one has its new value, the
// others are untouched, and no new row has appeared.

import {Page} from '@playwright/test';
import {test, expect, RequestUtils} from '@wordpress/e2e-test-utils-playwright';

const SETTINGS_PAGE = '/wp-admin/options-general.php?page=bh-wp-autologin-urls';

// The development plugin's endpoint, see development-plugin/rest/class-options-rest-controller.php.
const OPTIONS_REST_PATH = '/bh-wp-autologin-urls-development/v1/options';

const MAGIC_LINK_ENABLED = 'bh_wp_autologin_urls_magic_link_enabled';
const SECONDS_UNTIL_EXPIRY = 'bh_wp_autologin_urls_seconds_until_expiry';
const IS_ADMIN_ENABLED = 'bh_wp_autologin_urls_is_admin_enabled';
const SHOULD_USE_WP_LOGIN = 'bh_wp_autologin_urls_should_use_wp_login';
const KLAVIYO_PRIVATE_KEY = 'bh_wp_autologin_urls_klaviyo_private_key';
const LOG_LEVEL = 'bh_wp_autologin_urls_log_level';

type RawOptions = Record<string, string>;

/**
 * Every setting saved, with its default value: what each test starts from.
 */
const SAVED_DEFAULTS: RawOptions = {
    [MAGIC_LINK_ENABLED]: 'magic_links_is_not_enabled',
    [SECONDS_UNTIL_EXPIRY]: '604800',
    [IS_ADMIN_ENABLED]: 'admin_is_not_enabled',
    [SHOULD_USE_WP_LOGIN]: 'use_wp_login_is_not_enabled',
    [KLAVIYO_PRIVATE_KEY]: '',
    [LOG_LEVEL]: 'notice',
};

/**
 * Rows which are not settings and change on their own, e.g. when the logs page is viewed.
 */
const VOLATILE_OPTIONS = ['bh_wp_autologin_urls_last_logs_view_time'];

/**
 * The raw `option_value` of every one of the plugin's rows in wp_options.
 */
async function getOptions(requestUtils: RequestUtils): Promise<RawOptions> {
    const options: RawOptions = await requestUtils.rest({path: OPTIONS_REST_PATH});
    for (const volatileOption of VOLATILE_OPTIONS) {
        delete options[volatileOption];
    }
    return options;
}

/**
 * Set rows to raw values; `null` deletes the row.
 */
async function setOptions(requestUtils: RequestUtils, options: Record<string, string | null>) {
    await requestUtils.rest({method: 'PUT', path: OPTIONS_REST_PATH, data: {options}});
}

// ---------------------------------------------------------------------------------------------
// The settings page's UI. Only these functions know how the page is built.
// ---------------------------------------------------------------------------------------------

/**
 * The radio buttons of the on/off settings are identified by the value they save.
 */
const ENABLED_VALUES: RawOptions = {
    [MAGIC_LINK_ENABLED]: 'magic_links_is_enabled',
    [IS_ADMIN_ENABLED]: 'admin_is_enabled',
    [SHOULD_USE_WP_LOGIN]: 'use_wp_login_is_enabled',
};

const DISABLED_VALUES: RawOptions = {
    [MAGIC_LINK_ENABLED]: 'magic_links_is_not_enabled',
    [IS_ADMIN_ENABLED]: 'admin_is_not_enabled',
    [SHOULD_USE_WP_LOGIN]: 'use_wp_login_is_not_enabled',
};

const TEXT_FIELD_LABELS: RawOptions = {
    [SECONDS_UNTIL_EXPIRY]: 'Email autologin URLs expiry age',
    [KLAVIYO_PRIVATE_KEY]: 'Klaviyo Private Key',
};

const radioButton = (page: Page, value: string) => page.locator(`input[type="radio"][value="${value}"]`);
const textField = (page: Page, optionName: string) => page.getByLabel(TEXT_FIELD_LABELS[optionName], {exact: true});
const logLevelSelect = (page: Page) => page.getByLabel('Log level', {exact: true});
const saveButton = (page: Page) => page.getByRole('button', {name: 'Save', exact: true});

async function openSettingsPage(page: Page) {
    await page.goto(SETTINGS_PAGE, {waitUntil: 'domcontentloaded'});
    await expect(logLevelSelect(page)).toBeVisible();
}

/**
 * Turn one of the on/off settings on or off.
 */
async function setEnabled(page: Page, optionName: string, enabled: boolean) {
    await radioButton(page, (enabled ? ENABLED_VALUES : DISABLED_VALUES)[optionName]).check();
}

async function fillText(page: Page, optionName: string, value: string) {
    await textField(page, optionName).fill(value);
}

async function chooseLogLevel(page: Page, logLevel: string) {
    await logLevelSelect(page).selectOption(logLevel);
}

/**
 * The page is saved over REST, by WP Wireframe's `bh-wp-autologin-urls/v1/settings/default` route.
 */
function waitForSaveResponse(page: Page) {
    return page.waitForResponse(response =>
        response.request().method() === 'POST'
        && decodeURIComponent(response.url()).includes('/bh-wp-autologin-urls/v1/settings/default')
    );
}

/**
 * Save, and wait until the server has handled it.
 */
async function saveSettings(page: Page) {
    const [response] = await Promise.all([
        waitForSaveResponse(page),
        saveButton(page).click(),
    ]);
    expect(response.status()).toBe(200);
}

/**
 * There is nothing to save until a setting is changed: the Save button is disabled.
 */
async function saveUnchangedSettings(page: Page) {
    await expect(saveButton(page)).toBeDisabled();
}

// ---------------------------------------------------------------------------------------------

test.describe('Settings page', () => {

    /** The rows as they were before this spec, to put back afterwards. */
    let optionsBeforeTests: RawOptions;

    test.beforeAll(async ({requestUtils}) => {
        optionsBeforeTests = await getOptions(requestUtils);
    });

    test.beforeEach(async ({requestUtils}) => {
        await setOptions(requestUtils, SAVED_DEFAULTS);
    });

    test.afterAll(async ({requestUtils}) => {
        const restoredOptions: Record<string, string | null> = {};
        for (const optionName of Object.keys(await getOptions(requestUtils))) {
            restoredOptions[optionName] = null;
        }
        await setOptions(requestUtils, {...restoredOptions, ...optionsBeforeTests});
    });

    /**
     * Assert on every row: the plugin's other rows as they were, plus `SAVED_DEFAULTS` with
     * `changedOptions` over them.
     */
    async function expectOptions(requestUtils: RequestUtils, changedOptions: RawOptions = {}) {
        const otherOptions = {...optionsBeforeTests};
        for (const optionName of Object.keys(SAVED_DEFAULTS)) {
            delete otherOptions[optionName];
        }

        expect(await getOptions(requestUtils)).toEqual({
            ...otherOptions,
            ...SAVED_DEFAULTS,
            ...changedOptions,
        });
    }

    test('shows the saved settings', async ({page, requestUtils}) => {
        await setOptions(requestUtils, {
            [MAGIC_LINK_ENABLED]: 'magic_links_is_enabled',
            [SECONDS_UNTIL_EXPIRY]: '3600',
            [IS_ADMIN_ENABLED]: 'admin_is_enabled',
            [SHOULD_USE_WP_LOGIN]: 'use_wp_login_is_enabled',
            [KLAVIYO_PRIVATE_KEY]: 'pk_e2e_shown',
            [LOG_LEVEL]: 'info',
        });

        await openSettingsPage(page);

        await expectSettingsShown(page, {
            magicLinks: true,
            secondsUntilExpiry: '3600',
            adminEnabled: true,
            useWpLogin: true,
            klaviyoPrivateKey: 'pk_e2e_shown',
            logLevel: 'info',
        });
    });

    test('saving without changing anything leaves every row as it was', async ({page, requestUtils}) => {
        await openSettingsPage(page);
        await saveUnchangedSettings(page);

        await expectOptions(requestUtils);
    });

    // These three have a default registered, and have never been given a row only to hold it.
    test('the first save on a site with no settings saved does not create rows for defaults', async ({page, requestUtils}) => {
        const noOptions: Record<string, null> = {};
        for (const optionName of Object.keys(SAVED_DEFAULTS)) {
            noOptions[optionName] = null;
        }
        await setOptions(requestUtils, noOptions);

        await openSettingsPage(page);
        await chooseLogLevel(page, 'info');
        await saveSettings(page);

        const options = await getOptions(requestUtils);

        expect(options).toMatchObject({
            [IS_ADMIN_ENABLED]: 'admin_is_not_enabled',
            [KLAVIYO_PRIVATE_KEY]: '',
            [LOG_LEVEL]: 'info',
        });
        expect(options).not.toHaveProperty(MAGIC_LINK_ENABLED);
        expect(options).not.toHaveProperty(SECONDS_UNTIL_EXPIRY);
        expect(options).not.toHaveProperty(SHOULD_USE_WP_LOGIN);
    });

    test('the first change to a setting with no row creates it', async ({page, requestUtils}) => {
        await setOptions(requestUtils, {[MAGIC_LINK_ENABLED]: null, [SECONDS_UNTIL_EXPIRY]: null});

        await openSettingsPage(page);
        await setEnabled(page, MAGIC_LINK_ENABLED, true);
        await saveSettings(page);

        const options = await getOptions(requestUtils);

        expect(options[MAGIC_LINK_ENABLED]).toBe('magic_links_is_enabled');
        expect(options).not.toHaveProperty(SECONDS_UNTIL_EXPIRY);
    });

    for (const [setting, optionName, enabledValue, disabledValue] of [
        ['magic links', MAGIC_LINK_ENABLED, 'magic_links_is_enabled', 'magic_links_is_not_enabled'],
        ['autologin URLs in emails to administrators', IS_ADMIN_ENABLED, 'admin_is_enabled', 'admin_is_not_enabled'],
        ['logging in on wp-login.php', SHOULD_USE_WP_LOGIN, 'use_wp_login_is_enabled', 'use_wp_login_is_not_enabled'],
    ]) {
        test(`enabling ${setting} saves "${enabledValue}"`, async ({page, requestUtils}) => {
            await openSettingsPage(page);
            await setEnabled(page, optionName, true);
            await saveSettings(page);

            await expectOptions(requestUtils, {[optionName]: enabledValue});
        });

        test(`disabling ${setting} saves "${disabledValue}"`, async ({page, requestUtils}) => {
            await setOptions(requestUtils, {[optionName]: enabledValue});

            await openSettingsPage(page);
            await setEnabled(page, optionName, false);
            await saveSettings(page);

            await expectOptions(requestUtils, {[optionName]: disabledValue});
        });
    }

    test('saves the expiry age as a number of seconds', async ({page, requestUtils}) => {
        await openSettingsPage(page);
        await fillText(page, SECONDS_UNTIL_EXPIRY, '3600');
        await saveSettings(page);

        await expectOptions(requestUtils, {[SECONDS_UNTIL_EXPIRY]: '3600'});
    });

    test('multiplies out an expiry age entered as a product', async ({page, requestUtils}) => {
        await openSettingsPage(page);
        await fillText(page, SECONDS_UNTIL_EXPIRY, '60*60*24');
        await saveSettings(page);

        await expectOptions(requestUtils, {[SECONDS_UNTIL_EXPIRY]: '86400'});
    });

    test('keeps the saved expiry age when it is emptied', async ({page, requestUtils}) => {
        await setOptions(requestUtils, {[SECONDS_UNTIL_EXPIRY]: '3600'});

        await openSettingsPage(page);
        await fillText(page, SECONDS_UNTIL_EXPIRY, '');
        await saveEmptyExpiryAge(page);

        await expectOptions(requestUtils, {[SECONDS_UNTIL_EXPIRY]: '3600'});
    });

    test('lists the plugin\'s filters', async ({page}) => {
        await openSettingsPage(page);

        await expect(page.getByRole('heading', {name: 'Actions and Filters'})).toBeVisible();

        for (const filterName of [
            'bh_wp_autologin_urls_for_users',
            'bh_wp_autologin_urls_disallowed_subject_regexes',
            'bh_wp_autologin_urls_get_wp_user',
            'bh_wp_autologin_urls_should_delete_code_after_use',
            'bh_wp_autologin_urls_send_magic_link_email',
            'bh_wp_autologin_urls_magic_link_email_template',
            'bh_wp_autologin_urls_admin_user_edit_template',
        ]) {
            await expect(page.locator('li code', {hasText: new RegExp(`^${filterName}$`)})).toBeVisible();
        }

        // The advice on excluding emails by subject names the filter to use.
        await expect(page.locator('p', {hasText: 'To exclude emails with particular subjects'}))
            .toContainText('bh_wp_autologin_urls_disallowed_subject_regexes');
    });

    test('lists the plugin\'s WP-CLI commands', async ({page}) => {
        await openSettingsPage(page);

        await expect(page.getByRole('heading', {name: 'WP CLI'})).toBeVisible();

        await expect(page.locator('li code', {hasText: 'wp autologin-urls get-url'})).toBeVisible();
        await expect(page.locator('li code', {hasText: 'wp autologin-urls send-magic-link'})).toBeVisible();
    });

    test('links to the Klaviyo API keys page in a new tab', async ({page}) => {
        await openSettingsPage(page);

        const klaviyoLink = page.getByRole('link', {name: 'klaviyo.com/account#api-keys-tab'});

        await expect(klaviyoLink).toBeVisible();
        await expect(klaviyoLink).toHaveAttribute('href', 'https://www.klaviyo.com/account#api-keys-tab');
        await expect(klaviyoLink).toHaveAttribute('target', '_blank');
    });

    test('saves the Klaviyo private key', async ({page, requestUtils}) => {
        await openSettingsPage(page);
        await fillText(page, KLAVIYO_PRIVATE_KEY, 'pk_e2e_0123456789abcdef');
        await saveSettings(page);

        await expectOptions(requestUtils, {[KLAVIYO_PRIVATE_KEY]: 'pk_e2e_0123456789abcdef'});
    });

    test('clears the Klaviyo private key', async ({page, requestUtils}) => {
        await setOptions(requestUtils, {[KLAVIYO_PRIVATE_KEY]: 'pk_e2e_0123456789abcdef'});

        await openSettingsPage(page);
        await fillText(page, KLAVIYO_PRIVATE_KEY, '');
        await saveSettings(page);

        await expectOptions(requestUtils, {[KLAVIYO_PRIVATE_KEY]: ''});
    });

    for (const logLevel of ['none', 'error', 'warning', 'info', 'debug']) {
        test(`saves the log level "${logLevel}"`, async ({page, requestUtils}) => {
            await openSettingsPage(page);
            await chooseLogLevel(page, logLevel);
            await saveSettings(page);

            await expectOptions(requestUtils, {[LOG_LEVEL]: logLevel});
        });
    }

    test('saves the log level "notice"', async ({page, requestUtils}) => {
        await setOptions(requestUtils, {[LOG_LEVEL]: 'debug'});

        await openSettingsPage(page);
        await chooseLogLevel(page, 'notice');
        await saveSettings(page);

        await expectOptions(requestUtils, {[LOG_LEVEL]: 'notice'});
    });
});

// ---------------------------------------------------------------------------------------------
// More of the settings page's UI.
// ---------------------------------------------------------------------------------------------

type SettingsShown = {
    magicLinks: boolean,
    secondsUntilExpiry: string,
    adminEnabled: boolean,
    useWpLogin: boolean,
    klaviyoPrivateKey: string,
    logLevel: string,
};

async function expectSettingsShown(page: Page, settings: SettingsShown) {
    const onOrOff = (optionName: string, enabled: boolean) =>
        radioButton(page, (enabled ? ENABLED_VALUES : DISABLED_VALUES)[optionName]);

    await expect(onOrOff(MAGIC_LINK_ENABLED, settings.magicLinks)).toBeChecked();
    await expect(textField(page, SECONDS_UNTIL_EXPIRY)).toHaveValue(settings.secondsUntilExpiry);
    await expect(onOrOff(IS_ADMIN_ENABLED, settings.adminEnabled)).toBeChecked();
    await expect(onOrOff(SHOULD_USE_WP_LOGIN, settings.useWpLogin)).toBeChecked();
    await expect(textField(page, KLAVIYO_PRIVATE_KEY)).toHaveValue(settings.klaviyoPrivateKey);
    await expect(logLevelSelect(page)).toHaveValue(settings.logLevel);
}

/**
 * Save with the expiry age emptied: the server refuses to save, and the field says why.
 */
async function saveEmptyExpiryAge(page: Page) {
    const [response] = await Promise.all([
        waitForSaveResponse(page),
        saveButton(page).click(),
    ]);
    expect(response.status()).toBe(400);
}

// The logs page (bh-wp-logger's, at wp-admin/admin.php?page=bh-wp-autologin-urls-logs) runs each
// cell through the `bh-wp-autologin-urls_bh_wp_logger_column` filter, which `Klaviyo_Logs` hooks
// to link `klaviyo:{wp_user_id} {klaviyo_id}` to a Klaviyo search for the user's email address.
//
// A fatal error in that filter means the table – and so the page – is not printed.

import {test, expect} from '@wordpress/e2e-test-utils-playwright';

const LOGS_PAGE = '/wp-admin/admin.php?page=bh-wp-autologin-urls-logs';

// The development plugin's endpoint, see development-plugin/rest/class-logs-rest-controller.php.
const LOGS_REST_PATH = '/bh-wp-autologin-urls-development/v1/logs';

test.describe( 'Logs page', () => {

    let user: { id: number, email: string };

    const klaviyoId = 'e2eKlaviyoId' + Date.now();
    const plainMessage = 'An ordinary log entry ' + Date.now();

    test.beforeAll(async ({ requestUtils }) => {
        // Start from an empty log so the entries below are on the first page of the table.
        await requestUtils.rest({ method: 'DELETE', path: LOGS_REST_PATH });

        const username = 'klaviyologs' + Date.now();
        user = await requestUtils.createUser({
            username,
            email: username + '@example.org',
            password: 'password' + Math.random(),
        });

        await requestUtils.rest({
            method: 'POST',
            path: LOGS_REST_PATH,
            data: { message: plainMessage },
        });
        await requestUtils.rest({
            method: 'POST',
            path: LOGS_REST_PATH,
            data: { message: `Found user klaviyo:${user.id} ${klaviyoId} from the querystring.` },
        });
    });

    test.afterAll(async ({ requestUtils }) => {
        await requestUtils.rest({ method: 'DELETE', path: LOGS_REST_PATH });
        await requestUtils.rest({
            method: 'DELETE',
            path: `/wp/v2/users/${user.id}`,
            params: { force: true, reassign: 1 },
        });
    });

    test('displays the log entries', async ({ page }) => {
        const response = await page.goto(LOGS_PAGE, {waitUntil: 'domcontentloaded'});

        expect(response.status()).toBe(200);

        const logsTable = page.locator('table.wp-list-table');

        await expect(logsTable).toBeVisible();
        await expect(logsTable.locator('td.column-message', { hasText: plainMessage })).toBeVisible();

        // The admin footer is only printed when the page was not cut short by a fatal error.
        await expect(page.locator('#wpfooter')).toBeAttached();
    });

    test('links a Klaviyo user to the Klaviyo search for their email address', async ({ page }) => {
        await page.goto(LOGS_PAGE, {waitUntil: 'domcontentloaded'});

        const klaviyoLink = page.locator('td.column-message')
            .getByRole('link', { name: `Klaviyo user ${klaviyoId}` });

        await expect(klaviyoLink).toBeVisible();
        await expect(klaviyoLink).toHaveAttribute('href', 'https://www.klaviyo.com/search?q=' + user.email);
    });
});

import { test, expect, Page } from '@playwright/test';
import { goToPluginPage, goToPluginSettings } from './helpers/auth';
import { getAuthFile } from './helpers/constants';

test.describe('Admin', () => {
  test.describe('Force Refresh button', () => {
    test('Clicking Force Refresh updates the site version', async ({ page }) => {
      await page.goto('/');
      await page.locator('html[force-refresh-version-site]').waitFor();
      const beforeVersion = await page.locator('html').getAttribute('force-refresh-version-site');

      await goToPluginPage(page);
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/site-version') && r.status() === 201),
        page.locator('[data-test="btn-force-refresh"]').click(),
      ]);

      await page.goto('/');
      await page.locator('html[force-refresh-version-site]').waitFor();
      const afterVersion = await page.locator('html').getAttribute('force-refresh-version-site');

      expect(afterVersion).not.toBe(beforeVersion);
    });

    test('The button keeps white text while the request is sent', async ({ page }) => {
      await goToPluginPage(page);
      // Never answered, so the button stays busy and nothing is refreshed.
      await page.route('**/wp-json/force-refresh/v1/site-version', () => {});
      const button = page.locator('[data-test="btn-force-refresh"]');
      await button.click();
      await expect(button).toHaveAttribute('aria-disabled', 'true');
      await expect(button).toHaveCSS('color', 'rgb(255, 255, 255)');
    });

    test.describe('Success confirmation', () => {
      test.describe.configure({ mode: 'serial' });
      let page: Page;

      test.beforeAll(async ({ browser, baseURL }) => {
        const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
        page = await context.newPage();
        await goToPluginPage(page);
        await page.locator('[data-test="btn-force-refresh"]').click();
      });

      test.afterAll(async () => {
        await page.close();
      });

      test('Clicking Force Refresh confirms the request inside the refresh card', async () => {
        await expect(page.locator('.refresh-hero__success')).toBeVisible();
      });

      test('A successful refresh explains when connected browsers reload', async () => {
        await expect(page.locator('[data-test="refresh-hero-description"]')).toContainText('Connected browsers will reload within');
      });

      test('A successful refresh shows the last refresh time', async () => {
        await expect(page.locator('.refresh-hero__status')).toBeVisible();
      });

      test('A successful refresh does not also show a page notice', async () => {
        await expect(page.locator('.notice-force-refresh.notice-success')).toHaveCount(0);
      });

      test('The last refresh time is still there after a reload', async () => {
        const status = await page.locator('.refresh-hero__status').innerText();
        await page.reload();
        await expect(page.locator('.refresh-hero__status')).toHaveText(status);
        await expect(page.locator('.refresh-hero__success')).toHaveCount(0);
      });
    });
  });

  test.describe('Admin bar option', () => {
    test('Setting the option to Show displays the admin bar button', async ({ page }) => {
      await goToPluginSettings(page);
      await page.selectOption('select[name="show-in-wp-admin-bar"]', { label: 'Show' });
      await page.locator('[data-test="btn-update-options"]').click();

      await expect(page.locator('[data-test="btn-admin-bar-refresh"]')).toBeVisible();
    });

    test('The saved notice does not come back when the page is reloaded', async ({ page }) => {
      await goToPluginSettings(page);
      const option = page.locator('select[name="show-in-wp-admin-bar"]');
      const current = await option.locator('option:checked').innerText();
      await option.selectOption({ label: current.trim() === 'Show' ? 'Hide' : 'Show' });
      await page.locator('[data-test="btn-update-options"]').click();
      // Saving this option reloads the page first.
      await expect(page.locator('.notice-force-refresh')).toBeVisible({ timeout: 15_000 });

      await page.reload();
      await expect(option).toBeVisible();
      await expect(page.locator('.notice-force-refresh')).toHaveCount(0);
    });

    test('Setting the option to Hide removes the admin bar button', async ({ page }) => {
      await goToPluginSettings(page);
      await page.selectOption('select[name="show-in-wp-admin-bar"]', { label: 'Hide' });
      await page.locator('[data-test="btn-update-options"]').click();

      await expect(page.locator('[data-test="btn-admin-bar-refresh"]')).not.toBeVisible();
    });
  });

  test.describe('Troubleshooting', () => {
    test('Clicking the Troubleshooting button navigates to the troubleshooting section', async ({ page }) => {
      await goToPluginSettings(page);
      await page.locator('[data-test="btn-troubleshooting"]').click();
      await expect(page.locator('.force-refresh-troubleshooting')).toBeVisible();
    });

    test.describe('Health section', () => {
      test.describe.configure({ mode: 'serial' });
      let page: Page;

      test.beforeAll(async ({ browser, baseURL }) => {
        const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
        page = await context.newPage();
        await goToPluginSettings(page);
        await page.locator('[data-test="btn-troubleshooting"]').click();
      });

      test.afterAll(async () => {
        await page.close();
      });

      test('The health section shows the PHP version', async () => {
        await expect(page.locator('.plugin-versions__label').filter({ hasText: /php/i })).toBeVisible();
      });

      test('The health section shows the WordPress version', async () => {
        await expect(page.locator('.plugin-versions__label').filter({ hasText: /wordpress/i })).toBeVisible();
      });

      test('The health section shows the Force Refresh version', async () => {
        await expect(page.locator('.plugin-versions__label').filter({ hasText: /force refresh/i })).toBeVisible();
      });
    });

    test.describe('Debug mode', () => {
      test.describe.configure({ mode: 'serial' });
      let page: Page;

      test.beforeAll(async ({ browser, baseURL }) => {
        const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
        page = await context.newPage();
        await goToPluginSettings(page);
        await page.locator('[data-test="btn-troubleshooting"]').click();
      });

      test.afterAll(async () => {
        await page.close();
      });

      test('No debug badge is shown when entering troubleshooting mode', async () => {
        await expect(page.locator('.header-row__badges .admin-header-badge--debug')).not.toBeVisible();
      });

      test('Enabling debug mode shows a debug badge', async () => {
        await page.locator('[data-test="toggle-debug-mode"] label').click();
        await expect(page.locator('.header-row__badges .admin-header-badge--debug')).toBeVisible();

        // Restore: turn debug mode back off so subsequent tests aren't affected
        await page.locator('[data-test="toggle-debug-mode"] label').click();
        await expect(page.locator('.header-row__badges .admin-header-badge--debug')).not.toBeVisible();
      });

      test('Hovering the debug badge shows the tooltip message', async () => {
        await page.locator('[data-test="toggle-debug-mode"] label').click();
        await expect(page.locator('.header-row__badges .admin-header-badge--debug')).toBeVisible();

        await page.locator('.header-row__badges .admin-header-badge--debug').hover();
        await expect(page.locator('.tooltip.tooltip--visible')).toBeVisible();

        // Restore: turn debug mode back off so subsequent tests aren't affected
        await page.locator('[data-test="toggle-debug-mode"] label').click();
        await expect(page.locator('.header-row__badges .admin-header-badge--debug')).not.toBeVisible();
      });
    });

    test.describe('Debug email', () => {
      test.describe.configure({ mode: 'serial' });
      let page: Page;

      test.beforeAll(async ({ browser, baseURL }) => {
        const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
        page = await context.newPage();
        await goToPluginSettings(page);
        await page.locator('[data-test="btn-troubleshooting"]').click();
        await page.locator('[data-test="toggle-debug-mode"] label').click();
      });

      test.afterAll(async () => {
        // Close the modal if it was left open by a failing test
        const modal = page.locator('.modal-window--open');
        if (await modal.isVisible()) {
          await page.locator('[data-test="btn-cancel-debug-email"]').click();
          await expect(modal).not.toBeVisible();
        }
        await page.locator('[data-test="toggle-debug-mode"] label').click();
        await page.close();
      });

      test('The support dialog has an accessible name', async () => {
        await page.locator('[data-test="btn-submit-debug-info"]').click();
        try {
          await expect(page.getByRole('dialog', { name: 'Submit Debug Report', exact: true })).toBeVisible();
        } finally {
          await page.locator('[data-test="btn-cancel-debug-email"]').click();
          await page.locator('.modal-window').waitFor({ state: 'hidden' });
        }
      });

      test('Clicking Submit Debug Info opens the debug email modal', async () => {
        await page.locator('[data-test="btn-submit-debug-info"]').click();
        await expect(page.locator('.modal-window--open')).toBeVisible();
      });

      test('The modal shows a loading state while fetching data', async () => {
        // Let the previous open's fetch finish so it can't land during this test.
        await expect(page.locator('.debug-modal__rows')).toBeVisible({ timeout: 15_000 });
        await page.locator('[data-test="btn-cancel-debug-email"]').click();
        await expect(page.locator('.modal-window')).not.toBeVisible();

        // Hold the fetch until the loading state is asserted so the response
        // can't land before the assertion sees it.
        let releaseRequest = () => {};
        const requestReleased = new Promise<void>((resolve) => { releaseRequest = resolve; });
        await page.route('**/wp-json/force-refresh/v1/debug-email', async (route, request) => {
          if (request.method() === 'GET') {
            await requestReleased;
          }

          await route.continue();
        }, { times: 1 });

        try {
          await page.locator('[data-test="btn-submit-debug-info"]').click();
          await expect(page.locator('.debug-modal__loading')).toBeVisible();
        } finally {
          releaseRequest();
        }
      });

      test('The modal shows debug data rows after loading', async () => {
        await expect(page.locator('.debug-modal__rows')).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('.debug-modal__row').first()).toBeVisible();
      });

      test('The scrolling area blends into the modal behind it', async () => {
        const { shading, surface } = await page.locator('.modal--open').evaluate((modal) => ({
          shading: getComputedStyle(modal.querySelector('.modal__inner')!).backgroundImage,
          surface: getComputedStyle(modal).backgroundColor,
        }));
        expect(shading.split(surface)).toHaveLength(3);
      });

      test('The send button is disabled when no URL is entered', async () => {
        await expect(page.locator('[data-test="btn-send-debug-email"]')).toBeDisabled();
      });

      test('Entering a valid support URL enables the send button', async () => {
        await page.locator('#debug-support-topic-url').fill('https://wordpress.org/support/topic/test-issue/');
        await expect(page.locator('[data-test="btn-send-debug-email"]')).not.toBeDisabled();
      });

      test('Submitting the form shows the success state', async () => {
        await page.locator('[data-test="btn-send-debug-email"]').click();
        await expect(page.locator('[data-test="debug-email-sent"]')).toBeVisible({ timeout: 15_000 });
      });

      test('Clicking Done on the success state closes the modal', async () => {
        await page.locator('[data-test="btn-debug-email-done"]').click();
        await expect(page.locator('.modal-window')).not.toBeVisible();
      });
    });

    test('Clicking Exit Troubleshooting returns to the main admin page', async ({ page }) => {
      await goToPluginSettings(page);
      await page.locator('[data-test="btn-troubleshooting"]').click();
      await page.locator('[data-test="btn-exit-troubleshooting"]').click();
      await expect(page.locator('#force-refresh-tab-refresh')).toBeVisible();
    });

    test('Settings remain available after exiting Troubleshooting', async ({ page }) => {
      await goToPluginSettings(page);
      await page.locator('[data-test="btn-troubleshooting"]').click();
      await page.locator('[data-test="btn-exit-troubleshooting"]').click();
      await page.locator('#force-refresh-tab-settings').click();
      await expect(page.locator('select[name="refresh-interval"]')).toBeVisible();
    });
  });

  test.describe('Release notes', () => {
    test.describe.configure({ mode: 'serial' });
    let page: Page;
    let firstToggle: any;
    let secondToggle: any;

    test.beforeAll(async ({ browser, baseURL }) => {
      const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
      page = await context.newPage();
      await goToPluginSettings(page);
      await page.locator('[data-test="btn-release-notes"]').click();
      await page.waitForLoadState('networkidle');
      firstToggle = page.locator('[data-test="toggle-release-note-group-0"]');
      secondToggle = page.locator('[data-test="toggle-release-note-group-1"]');
    });

    test.afterAll(async () => {
      await page.close();
    });

    test('Clicking View Release Notes shows the release notes modal', async () => {
      await expect(page.locator('.modal-window--open')).toBeVisible();
    });

    test('The release notes modal shows its content', async () => {
      await expect(page.locator('[data-test="release-notes-modal-content"]')).toBeVisible();
    });

    test('The release notes modal contains release notes', async () => {
      await expect(page.locator('.release-note').first()).toBeVisible({ timeout: 15_000 });
    });

    test('Clicking a release version opens the matching GitHub release tag', async () => {
      const releaseLink = page.locator('[data-test^="release-note-link-"]').first();
      const expectedUrl = await releaseLink.getAttribute('href');

      await expect(releaseLink).toHaveAttribute('target', '_blank');
      await expect(releaseLink).toHaveAttribute('rel', 'noopener noreferrer');

      const [popup] = await Promise.all([
        page.waitForEvent('popup'),
        releaseLink.click(),
      ]);

      await expect.poll(() => popup.url()).toBe(expectedUrl);
      await popup.close();
    });

    test('Each release group is announced by its version', async () => {
      await expect(firstToggle).toHaveAccessibleName(/^Version \d+\.\d+$/);
    });

    test('The newest minor version group is expanded by default', async () => {
      await expect(firstToggle).toHaveAttribute('aria-expanded', 'true');
      await expect(secondToggle).toHaveAttribute('aria-expanded', 'false');
      await expect(page.locator('[data-test="release-note-group-panel-0"]')).toHaveCount(1);
      await expect(page.locator('[data-test="release-note-group-panel-1"]')).toHaveCount(0);
    });

    test('Only one minor version group is expanded at a time', async () => {
      await secondToggle.click();

      await expect(secondToggle).toHaveAttribute('aria-expanded', 'true');
      await expect(firstToggle).toHaveAttribute('aria-expanded', 'false');
      await expect(page.locator('[data-test="release-note-group-panel-1"]')).toHaveCount(1);
      await expect(page.locator('[data-test="release-note-group-panel-0"]')).toHaveCount(0);

      await firstToggle.click();

      await expect(firstToggle).toHaveAttribute('aria-expanded', 'true');
      await expect(secondToggle).toHaveAttribute('aria-expanded', 'false');
      await expect(page.locator('[data-test="release-note-group-panel-0"]')).toHaveCount(1);
      await expect(page.locator('[data-test="release-note-group-panel-1"]')).toHaveCount(0);
    });

    test('Clicking an open minor version group collapses it', async () => {
      await firstToggle.click();

      await expect(firstToggle).toHaveAttribute('aria-expanded', 'false');
      await expect(page.locator('[data-test="release-note-group-panel-0"]')).toHaveCount(0);
    });
  });
});

import { test, expect } from '@playwright/test';
import { goToPluginSettings } from './helpers/auth';

test.describe('Visitor check', () => {
  test.beforeEach(async ({ page }) => {
    await goToPluginSettings(page);
    await page.locator('[data-test="btn-troubleshooting"]').click();
  });

  test('Says that visitors get the current version', async ({ page }) => {
    await page.locator('[data-test="btn-visitor-check"]').click();
    await expect(page.locator('[data-test="visitor-check-result"]')).toHaveText('Visitors get the current version');
    await expect(page.locator('[data-test="visitor-check-time"]')).toBeVisible();
    await expect(page.locator('[data-test="visitor-check-details"]')).toHaveCount(0);
  });

  test('Says that a cache is serving an old version', async ({ page }) => {
    // Answers for both update methods, since other tests change the setting.
    await page.route(/force-refresh\/(v1\/current-version|version\.json)/, (route) => route.fulfill({
      headers: { 'X-Cache': 'HIT' },
      json: { data: { currentVersionSite: 'old12345' }, site: 'old12345' },
    }));
    await page.locator('[data-test="btn-visitor-check"]').click();
    await expect(page.locator('[data-test="visitor-check-result"]')).toHaveText('A cache is serving an old version');
    await expect(page.locator('[data-test="visitor-check-causes"]')).toContainText('old12345');

    const cacheHeaders = page.getByText('X-Cache: HIT');
    await expect(cacheHeaders).toBeHidden();
    await page.getByText('Technical details').press('Enter');
    await expect(cacheHeaders).toBeVisible();
  });
});

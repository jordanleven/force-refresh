import { Page, test, expect } from '@playwright/test';
import { clickRefreshAndWaitForRequest } from './helpers/client';
import { getAuthFile } from './helpers/constants';

const POSTS_PAGE_ID = 2;

// Longer than the default interval, in case no other spec has shortened it.
const REFRESH_INTERVAL_MS = 150_000;

test.describe('Posts page', () => {
  test.use({ storageState: async ({ baseURL }, use) => use(getAuthFile(baseURL!)) });

  const setHomepage = async (page: Page, showOnFront: 'page' | 'posts') => {
    await page.goto('/wp-admin/options-reading.php');
    await page.locator(`input[name="show_on_front"][value="${showOnFront}"]`).check();
    if (showOnFront === 'page') {
      await page.locator('#page_for_posts').selectOption(String(POSTS_PAGE_ID));
    }
    await page.locator('#submit').click();
    await page.locator('#setting-error-settings_updated').waitFor();
  };

  test.beforeEach(({ page }) => setHomepage(page, 'page'));
  test.afterEach(({ page }) => setHomepage(page, 'posts'));

  test('The button in the editor reloads a visitor tab with the page open', async ({ browser, baseURL, page }) => {
    const visitorContext = await browser.newContext({ baseURL, storageState: undefined });
    const visitorPage = await visitorContext.newPage();
    await visitorPage.clock.install();
    await visitorPage.goto(`/?page_id=${POSTS_PAGE_ID}`);
    await expect(visitorPage.locator('body.blog')).toBeVisible();
    await visitorPage.locator('html[force-refresh-version-page]').waitFor();

    // The editor shows its welcome guide on a user's first visit, on top of the button.
    const welcomeGuide = page.locator('.components-guide');
    await page.addLocatorHandler(welcomeGuide, () => (
      welcomeGuide.locator('.components-modal__header button').click()
    ));
    await page.goto(`/wp-admin/post.php?post=${POSTS_PAGE_ID}&action=edit`);
    await clickRefreshAndWaitForRequest(page, '#force-refresh-meta-box button.button-primary');
    await Promise.all([
      visitorPage.waitForEvent('load', { timeout: 15_000 }),
      visitorPage.clock.fastForward(REFRESH_INTERVAL_MS),
    ]);

    await visitorContext.close();
  });
});

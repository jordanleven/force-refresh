import { Page } from '@playwright/test';

const REFRESH_INTERVAL_MS = 30_000;
const VISITOR_RELOAD_TIMEOUT = REFRESH_INTERVAL_MS + 15_000;

/** Clicks a refresh button and waits until the server has saved the new version. */
export async function clickRefreshAndWaitForRequest(
  adminPage: Page,
  refreshButtonSelector: string,
): Promise<void> {
  await Promise.all([
    adminPage.waitForResponse((r) => (
      r.url().includes('force-refresh/v1/') && r.request().method() === 'POST' && r.ok()
    )),
    adminPage.locator(refreshButtonSelector).click(),
  ]);
}

/**
 * Waits for the visitor's initial poll, triggers a refresh via the given
 * button, and waits for the visitor page to reload within the poll cycle.
 * With `skipInterval`, the visitor page's clock is moved to its next poll
 * instead of waiting for it, so `page.clock.install()` must have been called
 * before the page was opened.
 */
export async function triggerRefreshAndWaitForReload(
  adminPage: Page,
  visitorPage: Page,
  refreshButtonSelector: string,
  { skipInterval = false } = {},
): Promise<void> {
  await visitorPage.waitForTimeout(2000);

  const visitorReload = visitorPage.waitForEvent('load', { timeout: VISITOR_RELOAD_TIMEOUT });
  // Reported by the `await` below, even if the refresh request fails first.
  visitorReload.catch(() => {});

  await clickRefreshAndWaitForRequest(adminPage, refreshButtonSelector);
  if (skipInterval) await visitorPage.clock.fastForward(REFRESH_INTERVAL_MS);
  await visitorReload;
}

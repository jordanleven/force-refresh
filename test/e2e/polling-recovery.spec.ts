import {
  test,
  expect,
  Browser,
  Page,
  Route,
} from '@playwright/test';
import { goToPluginPage, goToPluginSettings } from './helpers/auth';
import { clickRefreshAndWaitForRequest } from './helpers/client';
import { getAuthFile } from './helpers/constants';

const REFRESH_INTERVAL_SELECTOR = 'select[name="refresh-interval"]';
const REFRESH_INTERVAL_SECONDS = 30;
const REFRESH_INTERVAL_MS = REFRESH_INTERVAL_SECONDS * 1000;
// The client gives up on a version check that has not been answered after this long.
const CHECK_TIMEOUT_MS = 30_000;
// Both version sources are blocked so the result does not depend on the update method.
const VERSION_REQUEST_PATTERN = /force-refresh\/v1\/current-version|force-refresh\/version\.json/;
// Every failed check ends with exactly one REST request, whether or not the static file was tried first.
const REST_REQUEST_PATTERN = /force-refresh\/v1\/current-version/;
// The visitor's page runs on a fake clock that the tests move forward, so every
// duration below is in page time. Requests still take real time.
const CLOCK_STEP_MS = 1000;
// A failed check must be observed within one polling interval, plus a buffer.
const FAILED_CHECK_TIMEOUT = REFRESH_INTERVAL_MS + 15_000;
// A network error is first retried within 5 seconds and then within 10.
const FAST_RETRY_TIMEOUT = 20_000;
// In real time: covers advancing the clock and a slow page load.
const RELOAD_TIMEOUT = 60_000;
// In real time: how long an event may take to arrive once the clock has moved.
const EVENT_TIMEOUT = 5_000;

type VersionCheckFailure = {
  name: string;
  // How the version request fails while the outage lasts.
  fail: (_route: Route) => Promise<void>;
  // How long after the outage ends the visitor must have checked again.
  // The client never stops retrying, so this is the longest gap it can leave.
  recoveryCheckTimeout: number;
};

const FAILURES: Record<string, VersionCheckFailure> = {
  // After a few failures the retry delay has grown to at most 40 seconds.
  networkError: {
    fail: (route) => route.abort('failed'),
    name: 'a network error',
    recoveryCheckTimeout: 60_000,
  },
  // A server error is retried at the polling interval.
  serverError: {
    fail: (route) => route.fulfill({
      body: '<h1>Internal Server Error</h1>',
      contentType: 'text/html',
      status: 500,
    }),
    name: 'an HTTP 500',
    recoveryCheckTimeout: REFRESH_INTERVAL_MS + 15_000,
  },
  // A JSON error is how the REST API reports a busy server, and used to stop
  // the visitor's page from ever checking again.
  busyServer: {
    fail: (route) => route.fulfill({
      body: JSON.stringify({ code: 'busy', data: { status: 503 }, message: 'Service Unavailable' }),
      contentType: 'application/json',
      status: 503,
    }),
    name: 'a JSON 503',
    recoveryCheckTimeout: REFRESH_INTERVAL_MS + 15_000,
  },
  // The request is given up on after the check timeout and then retried at
  // the polling interval.
  hungRequest: {
    fail: () => Promise.resolve(),
    name: 'a request that is never answered',
    recoveryCheckTimeout: CHECK_TIMEOUT_MS + REFRESH_INTERVAL_MS + 15_000,
  },
};

async function setRefreshInterval(adminPage: Page, value: string) {
  await goToPluginSettings(adminPage);
  await adminPage.selectOption(REFRESH_INTERVAL_SELECTOR, { value });
  await Promise.all([
    adminPage.waitForResponse((r) => r.url().includes('/options') && r.status() === 201),
    adminPage.locator('[data-test="btn-update-options"]').click(),
  ]);
}

test.describe('Polling recovery', () => {
  let originalRefreshInterval: string;

  test.beforeEach(async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
    const page = await context.newPage();
    await goToPluginSettings(page);
    originalRefreshInterval = await page.locator(REFRESH_INTERVAL_SELECTOR).inputValue();

    // Use a 30 second interval so the test doesn't wait the default 2 minutes
    // for the visitor's second version check.
    await setRefreshInterval(page, String(REFRESH_INTERVAL_SECONDS));
    await context.close();
  });

  test.afterEach(async ({ browser, baseURL }) => {
    // Always leave the refresh interval as it was found so other test suites are unaffected.
    const context = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL!) });
    const page = await context.newPage();
    await setRefreshInterval(page, originalRefreshInterval);
    await context.close();
  });

  /**
   * Moves the page's clock forward in small steps until the condition is met.
   * It stops as soon as a request is seen, so that the page's own time limits
   * do not run out while a real server is answering.
   */
  async function advanceClockUntil(page: Page, condition: () => boolean, timeoutMs: number, message: string) {
    for (let advancedMs = 0; advancedMs < timeoutMs && !condition(); advancedMs += CLOCK_STEP_MS) {
      // Each step has to finish before the next one starts.
      // eslint-disable-next-line no-await-in-loop
      await page.clock.runFor(CLOCK_STEP_MS);
    }

    await expect.poll(condition, { message, timeout: EVENT_TIMEOUT }).toBe(true);
  }

  /**
   * Opens a visitor page whose first version check succeeds, then makes its
   * version checks fail in the given way until `endOutage` is called.
   */
  async function openVisitorDuringOutage(visitorPage: Page, failure: VersionCheckFailure) {
    let isVersionCheckFailing = false;
    let recoveredCheckTime: number | null = null;
    const failedCheckTimes: number[] = [];

    await visitorPage.clock.install();
    // Notes the page time at which each version check is sent, which cannot be
    // measured from here because the clock may have moved on by the time the
    // route handler runs.
    await visitorPage.addInitScript((pattern) => {
      const originalFetch = window.fetch;
      window.fetch = (...args) => {
        if (new RegExp(pattern).test(String(args[0]))) {
          document.documentElement.dataset.versionRequestedAt = String(Date.now());
        }
        return originalFetch(...args);
      };
    }, VERSION_REQUEST_PATTERN.source);

    // Only read while the request is held, so the page cannot have reloaded.
    const getRequestTime = async () => Number(
      await visitorPage.evaluate(() => document.documentElement.dataset.versionRequestedAt),
    );

    await visitorPage.route(VERSION_REQUEST_PATTERN, async (route) => {
      if (isVersionCheckFailing) {
        if (REST_REQUEST_PATTERN.test(route.request().url())) failedCheckTimes.push(await getRequestTime());
        await failure.fail(route);
        return;
      }

      const isFirstCheckAfterOutage = failedCheckTimes.length > 0 && recoveredCheckTime === null;
      if (isFirstCheckAfterOutage) recoveredCheckTime = await getRequestTime();
      await route.continue();
    });

    // Let the first check succeed so the visitor has a stored version to compare against.
    await Promise.all([
      visitorPage.waitForResponse((r) => VERSION_REQUEST_PATTERN.test(r.url()) && r.ok()),
      visitorPage.goto('/'),
    ]);

    isVersionCheckFailing = true;
    await advanceClockUntil(
      visitorPage,
      () => failedCheckTimes.length > 0,
      FAILED_CHECK_TIMEOUT,
      `a version check should fail with ${failure.name}`,
    );

    return {
      endOutage: () => { isVersionCheckFailing = false; },
      failedCheckTimes,
      getRecoveredCheckTime: () => recoveredCheckTime,
    };
  }

  /**
   * Requests a refresh the visitor cannot see, ends the outage, and expects
   * the visitor to check again on its own and reload.
   * @return The page time at which the visitor checked again
   */
  async function expectReloadAfterOutage(
    adminPage: Page,
    visitorPage: Page,
    failure: VersionCheckFailure,
    { endOutage, getRecoveredCheckTime }: Awaited<ReturnType<typeof openVisitorDuringOutage>>,
  ): Promise<number> {
    await clickRefreshAndWaitForRequest(adminPage, '[data-test="btn-force-refresh"]');

    // Starts before the outage ends so that the reload is not missed.
    const visitorReload = visitorPage.waitForEvent('load', { timeout: RELOAD_TIMEOUT });
    // Reported by the `await` below; this only stops it surfacing as
    // unhandled when the version check assertion fails first.
    visitorReload.catch(() => {});

    endOutage();

    // The check is asserted on its own so that a slow reload is not mistaken
    // for a visitor that stopped checking.
    await advanceClockUntil(
      visitorPage,
      () => getRecoveredCheckTime() !== null,
      failure.recoveryCheckTimeout,
      `the visitor should check again after ${failure.name}`,
    );
    await visitorReload;

    return getRecoveredCheckTime()!;
  }

  async function openAdminAndVisitor(browser: Browser, baseURL: string) {
    const adminContext = await browser.newContext({ baseURL, storageState: getAuthFile(baseURL) });
    const adminPage = await adminContext.newPage();
    await goToPluginPage(adminPage);

    const visitorContext = await browser.newContext({ baseURL });
    const visitorPage = await visitorContext.newPage();

    const close = async () => {
      // The reloaded page may still be checking its version.
      await visitorPage.unrouteAll({ behavior: 'ignoreErrors' });
      await visitorContext.close();
      await adminContext.close();
    };

    return { adminPage, close, visitorPage };
  }

  test('visitor tab retries quickly and reloads after a network error', async ({ browser, baseURL }) => {
    const failure = FAILURES.networkError;
    const { adminPage, close, visitorPage } = await openAdminAndVisitor(browser, baseURL!);
    const outage = await openVisitorDuringOutage(visitorPage, failure);
    const { failedCheckTimes } = outage;

    // A request that never reached the server is retried well inside the polling interval.
    await advanceClockUntil(
      visitorPage,
      () => failedCheckTimes.length > 1,
      FAST_RETRY_TIMEOUT,
      'the visitor should retry before the next poll is due',
    );
    expect(failedCheckTimes[1] - failedCheckTimes[0]).toBeLessThan(REFRESH_INTERVAL_MS);

    await expectReloadAfterOutage(adminPage, visitorPage, failure, outage);
    await close();
  });

  [FAILURES.serverError, FAILURES.busyServer].forEach((failure) => {
    test(`visitor tab reloads after ${failure.name} without retrying sooner than the interval`, async ({
      browser,
      baseURL,
    }) => {
      const { adminPage, close, visitorPage } = await openAdminAndVisitor(browser, baseURL!);
      const outage = await openVisitorDuringOutage(visitorPage, failure);
      const { failedCheckTimes } = outage;

      const checkedAgainAt = await expectReloadAfterOutage(adminPage, visitorPage, failure, outage);

      // The server was failing, so it was asked again only when a poll was due.
      expect(failedCheckTimes).toHaveLength(1);
      expect(checkedAgainAt - failedCheckTimes[0]).toBeGreaterThanOrEqual(REFRESH_INTERVAL_MS);
      await close();
    });
  });

  test('visitor tab aborts a version check that is never answered and reloads', async ({
    browser,
    baseURL,
  }) => {
    const failure = FAILURES.hungRequest;
    const { adminPage, close, visitorPage } = await openAdminAndVisitor(browser, baseURL!);

    const abortedVersionRequests: string[] = [];
    visitorPage.on('requestfailed', (request) => {
      if (!REST_REQUEST_PATTERN.test(request.url())) return;
      if (request.failure()?.errorText.includes('ERR_ABORTED')) abortedVersionRequests.push(request.url());
    });

    const outage = await openVisitorDuringOutage(visitorPage, failure);
    const { failedCheckTimes } = outage;

    // The outage ends while the request is still open, so only the client
    // giving up on it and retrying can lead to the reload.
    const checkedAgainAt = await expectReloadAfterOutage(adminPage, visitorPage, failure, outage);

    expect(failedCheckTimes).toHaveLength(1);
    expect(abortedVersionRequests).toHaveLength(1);
    // The whole time limit passed, and then a whole interval.
    expect(checkedAgainAt - failedCheckTimes[0]).toBeGreaterThanOrEqual(CHECK_TIMEOUT_MS + REFRESH_INTERVAL_MS);
    await close();
  });
});

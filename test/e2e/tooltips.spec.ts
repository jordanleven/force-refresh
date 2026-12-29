import {
  test, expect, Locator, Page,
} from '@playwright/test';
import {
  goToPluginPage, goToPluginSettings, waitForDebugModeDisabled, waitForDebugModeEnabled,
} from './helpers/auth';

const VERSION_LABELS = ['WordPress', 'PHP', 'Force Refresh'];

const getOpenTooltip = (page: Page) => page.locator('.tooltip--visible');

const getVersionTrigger = (page: Page, label: string) => page
  .locator('.plugin-versions__label')
  .filter({ hasText: `${label} ` })
  .locator('.tooltip-wrapper');

async function openTroubleshooting(page: Page): Promise<void> {
  await goToPluginSettings(page);
  await page.locator('[data-test="btn-troubleshooting"]').click();
  await expect(page.locator('.admin-section__main')).toHaveCount(0);
}

/** Presses Tab until the element has the focus, the way someone without a mouse gets there. */
async function tabTo(page: Page, target: Locator): Promise<void> {
  const isFocused = () => target.evaluate((element) => element === document.activeElement);
  for (let i = 0; i < 100; i += 1) {
    // eslint-disable-next-line no-await-in-loop
    await page.keyboard.press('Tab');
    // eslint-disable-next-line no-await-in-loop
    if (await isFocused()) return;
  }
  throw new Error('The element never received the focus');
}

async function expectInsideViewport(page: Page): Promise<void> {
  const { height, width } = page.viewportSize()!;
  // Tabbing can scroll the page, and the tooltip follows a frame later, before it fades in.
  await expect(async () => {
    const box = (await getOpenTooltip(page).boundingBox())!;
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.y).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(width);
    expect(box.y + box.height).toBeLessThanOrEqual(height);
  }).toPass({ timeout: 5_000 });
  // The area around the tooltip must not add a horizontal scrollbar either.
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
}

test.describe('Tooltips', () => {
  test.describe('Version rows', () => {
    test('Every status is a button named after its explanation', async ({ page }) => {
      await openTroubleshooting(page);
      const health = page.locator('.troubleshooting__card').filter({ has: page.locator('.plugin-versions__label') });
      const buttons = health.getByRole('button', { name: /^(Your version of|The latest version of|You're) .+\.$/ });
      await expect(buttons).toHaveCount(VERSION_LABELS.length);
      await expect(getOpenTooltip(page)).toHaveCount(0);
    });

    VERSION_LABELS.forEach((label) => {
      test(`The keyboard opens and closes the ${label} explanation`, async ({ page }) => {
        await openTroubleshooting(page);
        const trigger = getVersionTrigger(page, label);
        await tabTo(page, trigger);
        await expect(getOpenTooltip(page)).toHaveCount(1);
        await expect(getOpenTooltip(page)).toContainText(`version of ${label}`);
        await expect(trigger).toHaveCSS('outline-style', 'solid');

        await page.keyboard.press('Escape');
        await expect(getOpenTooltip(page)).toHaveCount(0);
        await expect(trigger).toBeFocused();

        await page.keyboard.press('Enter');
        await expect(getOpenTooltip(page)).toContainText(`version of ${label}`);
        await page.keyboard.press('Shift+Tab');
        await expect(trigger).not.toBeFocused();
        await expect(getOpenTooltip(page).filter({ hasText: `version of ${label}` })).toHaveCount(0);
      });
    });

    test('The mouse can move onto the explanation, and Escape closes it', async ({ page }) => {
      await openTroubleshooting(page);
      const trigger = getVersionTrigger(page, 'PHP');
      await trigger.hover();
      await expect(getOpenTooltip(page)).toBeVisible();

      const start = (await trigger.boundingBox())!;
      const end = (await getOpenTooltip(page).boundingBox())!;
      await page.mouse.move(end.x + end.width / 2, start.y + start.height / 2, { steps: 30 });
      await expect(getOpenTooltip(page)).toContainText('version of PHP');

      await page.keyboard.press('Escape');
      await expect(getOpenTooltip(page)).toHaveCount(0);

      await trigger.hover();
      await expect(getOpenTooltip(page)).toBeVisible();
      await trigger.click();
      await page.mouse.move(0, 0);
      await expect(getOpenTooltip(page)).toHaveCount(0);
    });

    test('The mouse can move straight down from one status to the next', async ({ page }) => {
      await openTroubleshooting(page);
      const start = (await getVersionTrigger(page, 'PHP').boundingBox())!;
      const end = (await getVersionTrigger(page, 'Force Refresh').boundingBox())!;
      const x = start.x + start.width / 2;
      await page.mouse.move(x, start.y + start.height / 2);
      await expect(getOpenTooltip(page)).toContainText('version of PHP');
      await page.mouse.move(x, end.y + end.height / 2, { steps: 30 });
      await expect(getOpenTooltip(page)).toHaveCount(1);
      await expect(getOpenTooltip(page)).toContainText('version of Force Refresh');
    });

    // 640px is what a 1280px window leaves at 200% zoom.
    [{ height: 640, width: 320 }, { height: 400, width: 640 }].forEach((viewport) => {
      test(`The explanation fits a window of ${viewport.width}px`, async ({ page }) => {
        await page.setViewportSize(viewport);
        await openTroubleshooting(page);
        await tabTo(page, getVersionTrigger(page, 'PHP'));
        await expect(getOpenTooltip(page)).toContainText('version of PHP');
        await expectInsideViewport(page);
      });
    });

    test.describe('On a touch screen', () => {
      test.use({ hasTouch: true, isMobile: true, viewport: { height: 740, width: 360 } });

      test('A tap opens the explanation, and a tap elsewhere closes it', async ({ page }) => {
        await openTroubleshooting(page);
        await getVersionTrigger(page, 'PHP').tap();
        await expect(getOpenTooltip(page)).toContainText('version of PHP');
        await expectInsideViewport(page);

        // The open tooltip covers part of the rows next to it.
        await getVersionTrigger(page, 'WordPress').tap();
        await expect(getOpenTooltip(page)).toHaveCount(1);
        await expect(getOpenTooltip(page)).toContainText('version of WordPress');

        await page.locator('.header-row .header').tap();
        await expect(getOpenTooltip(page)).toHaveCount(0);
      });
    });
  });

  test('The update method keeps its own name next to its explanation', async ({ page }) => {
    await goToPluginSettings(page, true);
    await expect(page.getByRole('combobox', { exact: true, name: 'Update method' })).toBeVisible();
    await tabTo(page, page.getByRole('button', { name: /^(Controls how browsers|Static file polling is)/ }));
    await expect(getOpenTooltip(page)).toBeVisible();
  });

  test('The keyboard opens the explanation of the debug badge', async ({ page }) => {
    await openTroubleshooting(page);
    await page.locator('[data-test="toggle-debug-mode"] label').click();
    await waitForDebugModeEnabled(page);

    try {
      await goToPluginPage(page);
      const badge = page.getByRole('button', { exact: true, name: 'Debug mode active' });
      await expect(badge).toHaveAccessibleDescription(/^Debug mode is active\./);
      await tabTo(page, badge);
      await expect(getOpenTooltip(page)).toContainText('Debug mode is active.');
    } finally {
      await openTroubleshooting(page);
      await page.locator('[data-test="toggle-debug-mode"] label').click();
      await waitForDebugModeDisabled(page);
    }
  });
});

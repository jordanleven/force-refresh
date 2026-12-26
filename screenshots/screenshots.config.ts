/* eslint-disable max-len */
export type ScreenshotAction =
  | { type: 'navigate'; path: string }
  | { type: 'click'; selector: string }
  | { type: 'selectOption'; selector: string; label: string }
  | { type: 'addStyle'; css: string }
  | { type: 'ensureSidebarCollapsed' }
  | { type: 'hover'; selector: string }
  | { type: 'waitForSelector'; selector: string }
  | { type: 'waitForTimeout'; ms: number }
  | { type: 'waitForNetworkIdle' }
  | { type: 'scrollTo'; selector: string }
  | { type: 'pressKey'; key: string }
  | {
      type: 'highlightElement';
      selector: string;
      padding?: number;
      paddingX?: number;
      paddingY?: number;
      insetOutline?: boolean;
    };

export interface ScreenshotDefinition {
  caption: string;
  viewport?: { width: number; height: number };
  siteData?: Record<string, unknown>;
  actions: ScreenshotAction[];
}

export const SCREENSHOT_VIEWPORT = { width: 1280, height: 831 };

// Every capture happens at the same made-up moment, so retaking them only changes what the design changed.
export const SCREENSHOT_TIMEZONE = 'America/New_York';
export const SCREENSHOT_TIME = new Date('2027-01-12T10:00:00-05:00');

const toTimestamp = (date: string) => new Date(date).getTime() / 1000;

// Replaces what WordPress sends to the plugin page. Nothing here is saved to the site.
export const SITE_DATA: Record<string, unknown> = {
  detectedCdn: null,
  isDebugActive: false,
  lastCronRun: toTimestamp('2027-01-12T09:58:00-05:00'),
  lastSiteRefresh: toTimestamp('2027-01-12T08:15:00-05:00'),
  scheduledRefreshes: [
    { id: 'example-1', timestamp: toTimestamp('2027-01-15T09:30:00-05:00') },
    { id: 'example-2', timestamp: toTimestamp('2027-01-20T18:00:00-05:00') },
  ],
  siteName: 'My Great Site',
  siteTimezone: SCREENSHOT_TIMEZONE,
};

const CAPTIONS = {
  adminBar: 'Add Force Refresh to the WordPress admin bar to refresh your site from anywhere in the dashboard.',
  pluginPage: "Under Tools, open Force Refresh to refresh your site right away and see what's scheduled.",
  releaseNotes: 'Want to see what changed? Open "Release Notes" from the Settings tab to browse every version of Force Refresh.',
  scheduleRefresh: 'Use "Schedule" to pick a date and time for a refresh: no need to be at your desk when it goes out.',
  settings: "On the Settings tab, choose how often visitors' browsers check for a refresh. Pick a popular interval or set a custom one.",
  singlePage: 'To refresh a single page or post, find the "Force Refresh" section in its editor.',
  troubleshooting: 'If you\'re having trouble, open "Troubleshooting" from the Settings tab to check your site\'s details and turn on Debug Mode, which logs extra information to the browser console.',
} as const;

const HIDE_WORDPRESS_UPDATE_NOTICES: ScreenshotAction = {
  type: 'addStyle',
  css: '.update-nag, .update-plugins, #wp-admin-bar-updates, #footer-upgrade { display: none !important; }',
};

const OPEN_PLUGIN_PAGE: ScreenshotAction[] = [
  { type: 'navigate', path: '/wp-admin/tools.php?page=force_refresh' },
  { type: 'waitForSelector', selector: '#force-refresh-tab-refresh' },
  HIDE_WORDPRESS_UPDATE_NOTICES,
  { type: 'ensureSidebarCollapsed' },
];

const OPEN_SETTINGS: ScreenshotAction[] = [
  ...OPEN_PLUGIN_PAGE,
  { type: 'click', selector: '#force-refresh-tab-settings' },
  { type: 'waitForSelector', selector: 'select[name="refresh-interval"]' },
];

export const screenshots: ScreenshotDefinition[] = [
  {
    caption: CAPTIONS.pluginPage,
    actions: OPEN_PLUGIN_PAGE,
  },
  {
    caption: CAPTIONS.scheduleRefresh,
    actions: [
      ...OPEN_PLUGIN_PAGE,
      { type: 'click', selector: '[data-test="btn-schedule-refresh"]' },
      { type: 'click', selector: '.schedule-calendar button[aria-label="Friday, January 15, 2027"]' },
      { type: 'click', selector: '.schedule-time__column:nth-child(1) [role="option"]:text-is("09")' },
      { type: 'click', selector: '.schedule-time__column:nth-child(2) [role="option"]:text-is("30")' },
      { type: 'click', selector: '.schedule-time__period [role="option"]:text-is("AM")' },
      { type: 'waitForTimeout', ms: 800 },
    ],
  },
  {
    caption: CAPTIONS.adminBar,
    actions: [
      ...OPEN_PLUGIN_PAGE,
      {
        type: 'highlightElement',
        selector: '[data-test="btn-admin-bar-refresh"]',
        paddingX: 10,
        paddingY: 0,
        insetOutline: true,
      },
    ],
  },
  {
    caption: CAPTIONS.settings,
    actions: [
      ...OPEN_SETTINGS,
      { type: 'click', selector: '.advanced-options summary' },
      { type: 'waitForSelector', selector: 'select[name="use-static-file-polling"]' },
      { type: 'waitForTimeout', ms: 500 },
    ],
  },
  {
    caption: CAPTIONS.singlePage,
    actions: [
      // Assumes post ID 1 exists (the default "Hello world!" post in WordPress)
      { type: 'navigate', path: '/wp-admin/post.php?post=1&action=edit' },
      HIDE_WORDPRESS_UPDATE_NOTICES,
      // Dismiss the Gutenberg "Welcome to the editor" guide if present
      { type: 'pressKey', key: 'Escape' },
      { type: 'ensureSidebarCollapsed' },
      { type: 'waitForSelector', selector: '#force-refresh-meta-box' },
      // The editor sidebar keeps growing for a moment, which would move the box away from its highlight.
      { type: 'waitForTimeout', ms: 2000 },
      { type: 'scrollTo', selector: '#force-refresh-meta-box' },
      {
        type: 'highlightElement',
        selector: '#force-refresh-meta-box .force-refresh-admin-main',
        padding: 10,
        insetOutline: false,
      },
      { type: 'waitForTimeout', ms: 200 },
    ],
  },
  {
    caption: CAPTIONS.releaseNotes,
    actions: [
      ...OPEN_SETTINGS,
      { type: 'click', selector: '[data-test="btn-release-notes"]' },
      { type: 'waitForSelector', selector: '.release-note' },
      { type: 'waitForTimeout', ms: 1000 },
    ],
  },
  {
    caption: CAPTIONS.troubleshooting,
    siteData: { isDebugActive: true },
    actions: [
      ...OPEN_SETTINGS,
      { type: 'click', selector: '[data-test="btn-troubleshooting"]' },
      { type: 'waitForSelector', selector: '.force-refresh-troubleshooting' },
      { type: 'waitForTimeout', ms: 1500 },
    ],
  },
];

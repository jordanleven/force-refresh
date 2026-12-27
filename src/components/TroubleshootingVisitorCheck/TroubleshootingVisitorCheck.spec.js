import { flushPromises, mount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../../test/helpers/vue.js';
import { OUTCOMES, UPDATE_METHODS, checkAsVisitor } from '@/js/services/admin/visitorCheckService.js';
import en from '@/locale/en.json';
import TroubleshootingVisitorCheck from './TroubleshootingVisitorCheck.vue';

jest.mock('@/js/services/admin/visitorCheckService.js', () => ({
  ...jest.requireActual('@/js/services/admin/visitorCheckService.js'),
  checkAsVisitor: jest.fn(),
}));

jest.mock('@/js/services/admin/forceRefreshAdminService.js', () => ({
  getVisitorCheck: jest.fn(),
}));

const buildAnswer = (overrides = {}) => ({
  cacheHeaders: [],
  durationMs: 42,
  isServedByCache: false,
  outcome: OUTCOMES.CURRENT,
  status: 200,
  updateMethod: UPDATE_METHODS.WORDPRESS_API,
  version: 'new12345',
  ...overrides,
});

const buildResult = ({ homepage, version } = {}) => ({
  homepage: buildAnswer(homepage),
  refreshInterval: 120,
  storedVersion: 'new12345',
  version: buildAnswer(version),
});

const getWrapper = () => mount(TroubleshootingVisitorCheck, {
  attachTo: document.body,
  global: buildVueTestGlobals(),
});

const runCheck = async (result) => {
  checkAsVisitor.mockResolvedValue(result);
  const wrapper = getWrapper();
  await wrapper.find('[data-test="btn-visitor-check"]').trigger('click');
  await flushPromises();
  return wrapper;
};

const getRows = (wrapper, name) => Object.fromEntries(
  wrapper.findAll(`[data-test="visitor-check-${name}"] dl`)
    .map((row) => [row.find('dt').text().replace('VISITOR_CHECK.LABEL_', ''), row.find('dd').text()]),
);

const getResultText = (wrapper) => wrapper.find('[data-test="visitor-check-result"]').text();

const versionFailures = Object.values(OUTCOMES)
  .filter((outcome) => ![OUTCOMES.CURRENT, OUTCOMES.NO_SCRIPT, OUTCOMES.OTHER_ADDRESS].includes(outcome));
const homepageFailures = Object.values(OUTCOMES)
  .filter((outcome) => ![OUTCOMES.CURRENT, OUTCOMES.NOT_JSON].includes(outcome));

describe('TroubleshootingVisitorCheck', () => {
  beforeEach(() => checkAsVisitor.mockReset());

  it('does not check until asked', () => {
    const wrapper = getWrapper();
    expect(checkAsVisitor).not.toHaveBeenCalled();
    expect(wrapper.find('[data-test="visitor-check-details"]').exists()).toBe(false);
  });

  it('is good when the version and homepage are current', async () => {
    const wrapper = await runCheck(buildResult());
    expect(getResultText(wrapper)).toBe('VISITOR_CHECK.RESULT_CURRENT');
    expect(wrapper.find('.visitor-check__indicator--okay').exists()).toBe(true);
  });

  it.each([
    ...versionFailures.map((outcome) => [outcome, buildResult({ version: { outcome } })]),
    ...homepageFailures.map((outcome) => [`HOMEPAGE_${outcome}`, buildResult({ homepage: { outcome } })]),
    ['OLD_CACHED', buildResult({ version: { isServedByCache: true, outcome: OUTCOMES.OLD } })],
    ['FAILED', { hasFailed: true }],
    ['CHANGED', { hasChanged: true }],
    ['OTHER_SOURCE', { hasOtherSource: true }],
  ])('explains %s and never calls it good', async (key, result) => {
    const wrapper = await runCheck(result);
    expect(getResultText(wrapper)).toBe(`VISITOR_CHECK.RESULT_${key}`);
    expect(wrapper.find('.visitor-check__indicator--okay').exists()).toBe(false);
    expect(en.VISITOR_CHECK[`RESULT_${key}`]).toBeTruthy();
    expect(en.VISITOR_CHECK[`RESULT_${key}_DETAIL`]).toBeTruthy();
  });

  // Developers can turn the script off with the `force_refresh/enqueue_client_script` filter.
  it('names code on the site as a possible cause when the homepage has no script', () => {
    expect(en.VISITOR_CHECK.RESULT_HOMEPAGE_NO_SCRIPT_DETAIL).toContain(
      'A caching or optimization plugin, code on your site, or a login or maintenance page, could be the cause.',
    );
  });

  it('shows only the result and its time when it is good', async () => {
    const wrapper = await runCheck(buildResult());
    expect(wrapper.find('[data-test="visitor-check-time"]').text()).toContain('VISITOR_CHECK.CHECKED_ON|time=');
    expect(wrapper.find('dl').exists()).toBe(false);
    expect(wrapper.find('details').exists()).toBe(false);
  });

  it.each([
    ['OLD', { version: { outcome: OUTCOMES.OLD, version: 'old12345' } },
      { SITE_HAS: 'new12345', VISITORS_GET: 'old12345' }],
    ['OLD_CACHED', { version: { isServedByCache: true, outcome: OUTCOMES.OLD, version: 'old12345' } },
      { SITE_HAS: 'new12345', VISITORS_GET: 'old12345' }],
    ['HOMEPAGE_OLD', { homepage: { outcome: OUTCOMES.OLD, version: 'old12345' } },
      { SITE_HAS: 'new12345', VISITORS_GET: 'old12345' }],
    ['ERROR_STATUS', { version: { outcome: OUTCOMES.ERROR_STATUS, status: 500, version: null } }, { STATUS: '500' }],
    ['HOMEPAGE_ERROR_STATUS', { homepage: { outcome: OUTCOMES.ERROR_STATUS, status: 503, version: null } },
      { HOMEPAGE_STATUS: '503' }],
    ['LOGIN', { version: { outcome: OUTCOMES.LOGIN, status: 401, version: null } }, {}],
  ])('shows only what explains %s', async (key, answers, expected) => {
    const wrapper = await runCheck(buildResult(answers));
    expect(getResultText(wrapper)).toBe(`VISITOR_CHECK.RESULT_${key}`);
    expect(getRows(wrapper, 'causes')).toEqual(expected);
    expect(wrapper.find('[data-test="visitor-check-time"]').exists()).toBe(true);
  });

  it('keeps the rest in closed technical details, without repeating anything', async () => {
    const wrapper = await runCheck(buildResult({
      version: {
        cacheHeaders: [{ name: 'Age', value: '9' }, { name: 'X-Cache', value: 'HIT' }],
        outcome: OUTCOMES.OLD,
        version: 'old12345',
      },
    }));
    const details = wrapper.find('[data-test="visitor-check-details"]');
    expect(details.element.open).toBe(false);
    expect(details.find('summary').text()).toBe('VISITOR_CHECK.TECHNICAL_DETAILS');
    expect(getRows(wrapper, 'details')).toEqual({
      CACHE_HEADERS: 'Age: 9; X-Cache: HIT',
      DURATION: 'VISITOR_CHECK.VALUE_DURATION|milliseconds=42',
      HOMEPAGE_STATUS: '200',
      HOMEPAGE_VERSION: 'new12345',
      STATUS: '200',
      UPDATE_METHOD: 'ADMIN_SETTINGS.OPTION_UPDATE_METHOD_WORDPRESS_API',
    });
  });

  it('keeps the status of the homepage and of the version check apart', async () => {
    const wrapper = await runCheck(buildResult({
      homepage: { outcome: OUTCOMES.ERROR_STATUS, status: 503, version: null },
    }));
    expect(getRows(wrapper, 'causes')).toEqual({ HOMEPAGE_STATUS: '503' });
    expect(getRows(wrapper, 'details')).toMatchObject({ STATUS: '200' });
  });

  it('leaves out details that have no value', async () => {
    const noAnswer = { outcome: OUTCOMES.NO_ANSWER, status: null, version: null };
    const wrapper = await runCheck(buildResult({ homepage: noAnswer, version: noAnswer }));
    expect(Object.keys(getRows(wrapper, 'details'))).toEqual(['VERSION_STORED', 'UPDATE_METHOD', 'DURATION']);
  });

  it('has a text for every label', () => {
    const labels = ['VISITORS_GET', 'SITE_HAS', 'VERSION_RECEIVED', 'HOMEPAGE_VERSION', 'VERSION_STORED',
      'UPDATE_METHOD', 'STATUS', 'DURATION', 'CACHE_HEADERS', 'HOMEPAGE_STATUS', 'HOMEPAGE_CACHE_HEADERS'];
    const texts = Object.keys(en.VISITOR_CHECK).filter((key) => key.startsWith('LABEL_'));
    expect(texts.sort()).toEqual(labels.map((label) => `LABEL_${label}`).sort());
  });

  it('says when the static file could not be read', async () => {
    const wrapper = await runCheck(buildResult({ version: { isStaticFileUnreadable: true } }));
    expect(wrapper.text()).toContain('VISITOR_CHECK.STATIC_FILE_FAILED');
  });

  it.each([
    [true, OUTCOMES.OLD, UPDATE_METHODS.STATIC_FILE],
    [false, OUTCOMES.CURRENT, UPDATE_METHODS.STATIC_FILE],
    [false, OUTCOMES.OLD, UPDATE_METHODS.WORDPRESS_API],
  ])('says it can clear by itself: %s, for %s from %s', async (expected, outcome, updateMethod) => {
    const wrapper = await runCheck(buildResult({ version: { outcome, updateMethod } }));
    const note = wrapper.find('[data-test="visitor-check-static-file-old"]');
    expect(note.exists()).toBe(expected);
    if (expected) expect(note.text()).toBe('VISITOR_CHECK.STATIC_FILE_OLD|interval=2 minutes');
  });

  it.each([
    ['OLD_STATIC_FILE', UPDATE_METHODS.STATIC_FILE, true, false],
    ['OLD_STATIC_FILE', UPDATE_METHODS.STATIC_FILE, true, true],
    ['OLD_CACHED', UPDATE_METHODS.STATIC_FILE, false, true],
    ['OLD_CACHED', UPDATE_METHODS.WORDPRESS_API, true, true],
  ])('explains %s for %s, with an outdated file: %s, from a cache: %s', async (
    key,
    updateMethod,
    isStaticFileOutdated,
    isServedByCache,
  ) => {
    const wrapper = await runCheck({
      ...buildResult({ version: { isServedByCache, outcome: OUTCOMES.OLD, updateMethod } }),
      isStaticFileOutdated,
    });
    expect(getResultText(wrapper)).toBe(`VISITOR_CHECK.RESULT_${key}`);
    expect(wrapper.find('.visitor-check__indicator--error').exists()).toBe(true);
    expect(en.VISITOR_CHECK[`RESULT_${key}_DETAIL`]).toBeTruthy();
    expect(wrapper.find('[data-test="visitor-check-static-file-old"]').exists())
      .toBe(key === 'OLD_CACHED' && updateMethod === UPDATE_METHODS.STATIC_FILE);
  });

  it('shows both versions for an outdated static file and keeps the rest in technical details', async () => {
    const wrapper = await runCheck({
      ...buildResult({
        version: { outcome: OUTCOMES.OLD, updateMethod: UPDATE_METHODS.STATIC_FILE, version: 'old12345' },
      }),
      isStaticFileOutdated: true,
    });
    expect(getRows(wrapper, 'causes')).toEqual({ SITE_HAS: 'new12345', VISITORS_GET: 'old12345' });
    expect(wrapper.find('[data-test="visitor-check-details"]').element.open).toBe(false);
    expect(getRows(wrapper, 'details')).toEqual({
      DURATION: 'VISITOR_CHECK.VALUE_DURATION|milliseconds=42',
      HOMEPAGE_STATUS: '200',
      HOMEPAGE_VERSION: 'new12345',
      STATUS: '200',
      UPDATE_METHOD: 'ADMIN_SETTINGS.OPTION_UPDATE_METHOD_STATIC_FILE',
    });
  });

  it('does not say the version came from the WordPress API when that failed too', async () => {
    const wrapper = await runCheck(buildResult({
      version: { isStaticFileUnreadable: true, outcome: OUTCOMES.NO_ANSWER, version: null },
    }));
    expect(wrapper.text()).not.toContain('VISITOR_CHECK.STATIC_FILE_FAILED');
  });

  it('keeps focus on the button and ignores a second click while checking', async () => {
    let finish;
    checkAsVisitor.mockReturnValue(new Promise((resolve) => { finish = resolve; }));
    const wrapper = getWrapper();
    const button = wrapper.find('[data-test="btn-visitor-check"]');
    button.element.focus();
    await button.trigger('click');
    await button.trigger('click');

    expect(checkAsVisitor).toHaveBeenCalledTimes(1);
    expect(button.attributes('aria-disabled')).toBe('true');
    expect(wrapper.find('[role="status"]').text()).toBe('VISITOR_CHECK.CHECKING');

    finish(buildResult());
    await flushPromises();
    expect(document.activeElement).toBe(button.element);
    expect(wrapper.find('[role="status"]').text()).toContain('VISITOR_CHECK.RESULT_CURRENT');
  });

  it('explains a check that breaks unexpectedly', async () => {
    checkAsVisitor.mockRejectedValue(new Error('Broken'));
    const wrapper = getWrapper();
    await wrapper.find('[data-test="btn-visitor-check"]').trigger('click');
    await flushPromises();
    expect(getResultText(wrapper)).toBe('VISITOR_CHECK.RESULT_FAILED');
  });
});

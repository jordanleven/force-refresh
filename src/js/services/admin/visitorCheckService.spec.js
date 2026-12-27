import { getVisitorCheck } from '@/js/services/admin/forceRefreshAdminService.js';
import { OUTCOMES, UPDATE_METHODS, checkAsVisitor } from './visitorCheckService.js';

jest.mock('@/js/services/admin/forceRefreshAdminService.js', () => ({
  getVisitorCheck: jest.fn(),
}));

const HOME_URL = `${window.location.origin}/`;
const API_URL = 'https://example.com/wp-json/force-refresh/v1/current-version';
// What the plugin's own endpoint sends.
const NO_STORE = 'no-cache, must-revalidate, max-age=0, no-store, private';
const FILE_URL = 'https://example.com/uploads/version.json';

const stored = (overrides = {}) => ({
  code: 200,
  data: {
    api_endpoint: API_URL,
    home_url: HOME_URL,
    is_static_file_outdated: false,
    refresh_interval: 120,
    stored_version: 'new12345',
    use_static_file_polling: false,
    version_file_url: FILE_URL,
    ...overrides,
  },
});

const answer = (body, {
  headers = {}, redirected = false, status = 200, url = '',
} = {}) => ({
  headers: new Map(Object.entries(headers)),
  ok: status >= 200 && status < 300,
  redirected,
  status,
  text: async () => (typeof body === 'string' ? body : JSON.stringify(body)),
  url,
});

const homepage = (data = {}) => answer(
  `<html><script>var forceRefreshLocalizedData = ${JSON.stringify({
    apiEndpoint: API_URL,
    postId: '7',
    refreshInterval: '120',
    siteVersion: 'new12345',
    versionFileUrl: null,
    ...data,
  })};</script></html>`,
);
const minifiedHomepage = answer(
  `<script>var forceRefreshLocalizedData={apiEndpoint:'${API_URL}',siteVersion:"new12345",versionFileUrl:null}</script>`,
);
const api = (currentVersionSite, options) => answer({ data: { currentVersionSite } }, options);

// Each address answers with its own response, or fails when given an error.
const mockAnswers = ({ api: apiAnswer = api('new12345'), file, home = homepage() } = {}) => {
  global.fetch = jest.fn(async (url) => {
    let result = apiAnswer;
    if (url === HOME_URL) result = home;
    if (url.startsWith(FILE_URL)) result = file;
    if (result instanceof Error) throw result;
    return result;
  });
};

const getUrls = () => global.fetch.mock.calls.map(([url]) => url);

describe('checkAsVisitor', () => {
  beforeEach(() => {
    getVisitorCheck.mockReset().mockResolvedValue(stored());
    mockAnswers();
  });

  it('reports a current version and homepage', async () => {
    const result = await checkAsVisitor();
    expect(result.storedVersion).toBe('new12345');
    expect(result.version).toMatchObject({
      outcome: OUTCOMES.CURRENT, status: 200, updateMethod: UPDATE_METHODS.WORDPRESS_API, version: 'new12345',
    });
    expect(result.homepage).toMatchObject({ outcome: OUTCOMES.CURRENT, version: 'new12345' });
  });

  it('sends no cookies, nonce or other headers', async () => {
    await checkAsVisitor();
    expect(global.fetch).toHaveBeenCalledTimes(2);
    global.fetch.mock.calls.forEach(([, options]) => {
      expect(options.credentials).toBe('omit');
      expect(options.headers).toBeUndefined();
      expect(options.method).toBeUndefined();
    });
  });

  it('asks the address visitors ask, with the post ID from the homepage', async () => {
    await checkAsVisitor();
    expect(getUrls()).toEqual([HOME_URL, `${API_URL}?postId=7`]);
  });

  it('reports an old version, and whether a cache says it served it', async () => {
    mockAnswers({ api: api('old12345', { headers: { Age: '90' } }) });
    expect((await checkAsVisitor()).version).toMatchObject({
      isServedByCache: true, outcome: OUTCOMES.OLD, version: 'old12345',
    });

    mockAnswers({ api: api('old12345', { headers: { Age: '0', 'X-Cache': 'MISS' } }) });
    expect((await checkAsVisitor()).version).toMatchObject({ isServedByCache: false, outcome: OUTCOMES.OLD });
  });

  it.each([
    ['no answer', new TypeError('Failed to fetch'), OUTCOMES.NO_ANSWER],
    ['a login', answer({ code: 'rest_not_logged_in' }, { status: 401 }), OUTCOMES.LOGIN],
    ['a refusal', answer('Forbidden', { status: 403 }), OUTCOMES.LOGIN],
    ['a login page', answer('<html>', { redirected: true, url: 'https://example.com/wp-login.php?redirect_to=x' }), OUTCOMES.LOGIN],
    ['an error status', answer('Fatal error in /var/www', { status: 500 }), OUTCOMES.ERROR_STATUS],
    ['an error status with the current version', api('new12345', { status: 503 }), OUTCOMES.ERROR_STATUS],
    ['HTML instead of JSON', answer('<html>Maintenance</html>'), OUTCOMES.NOT_JSON],
    ['JSON without a version', answer({ message: 'hello' }), OUTCOMES.NO_VERSION],
    ['something else in place of the version', api('Error in /var/www/html/wp-config.php'), OUTCOMES.NO_VERSION],
  ])('reports %s', async (_, response, outcome) => {
    mockAnswers({ api: response });
    const { version } = await checkAsVisitor();
    expect(version.outcome).toBe(outcome);
  });

  it.each([
    ['an old copy', homepage({ siteVersion: 'old12345' }), OUTCOMES.OLD],
    ['no script', answer('<html>Hello</html>'), OUTCOMES.NO_SCRIPT],
    ['a copy from before the version was added', homepage({ siteVersion: undefined }), OUTCOMES.NO_VERSION],
    ['minified data', minifiedHomepage, OUTCOMES.CURRENT],
    ['a login page', answer('<html>', { redirected: true, url: 'https://example.com/wp-login.php' }), OUTCOMES.LOGIN],
    ['an error status', answer('', { status: 503 }), OUTCOMES.ERROR_STATUS],
    ['no answer', new TypeError('Failed to fetch'), OUTCOMES.NO_ANSWER],
  ])('reports a homepage with %s', async (_, home, outcome) => {
    mockAnswers({ home });
    const result = await checkAsVisitor();
    expect(result.homepage.outcome).toBe(outcome);
    expect(result.version.outcome).toBe(OUTCOMES.CURRENT);
  });

  it('explains a homepage the browser may not read because it has another address', async () => {
    getVisitorCheck.mockResolvedValue(stored({ home_url: 'https://www.example.com/' }));
    global.fetch = jest.fn(async (url) => {
      if (url === 'https://www.example.com/') throw new TypeError('Failed to fetch');
      return api('new12345');
    });
    expect((await checkAsVisitor()).homepage.outcome).toBe(OUTCOMES.OTHER_ADDRESS);
  });

  it.each([
    ['X-Cache', 'TCP_HIT from a1-2-3-4.example.net', 'TCP_HIT', true],
    ['X-Cache', 'TCP_MEM_HIT', 'TCP_MEM_HIT', true],
    ['X-Cache', 'RefreshHit from cloudfront', 'RefreshHit', true],
    ['X-Cache', 'TCP_MISS', 'TCP_MISS', false],
    ['Cache-Status', 'ExampleCDN; hit; ttl=30', 'hit', true],
    ['Cache-Status', 'ExampleCDN; fwd=stale; fwd-status=200', 'stale', false],
    ['Cache-Control', NO_STORE, NO_STORE, false],
  ])('reads %s: %s', async (name, header, value, isServedByCache) => {
    mockAnswers({ api: api('old12345', { headers: { [name]: header } }) });
    expect((await checkAsVisitor()).version).toMatchObject({ cacheHeaders: [{ name, value }], isServedByCache });
  });

  it('asks again when the answer came from the admin\'s own browser cache', async () => {
    performance.getEntriesByName = jest.fn(() => [{ encodedBodySize: 50, transferSize: 0 }]);
    global.fetch = jest.fn(async (url, { cache }) => {
      if (url === HOME_URL) return homepage();
      return api(cache === 'no-cache' ? 'new12345' : 'old12345');
    });
    expect((await checkAsVisitor()).version.outcome).toBe(OUTCOMES.CURRENT);
    delete performance.getEntriesByName;
  });

  it('gives up on a request that never finishes', async () => {
    jest.useFakeTimers();
    global.fetch = jest.fn((_, { signal }) => new Promise((resolve, reject) => {
      signal.addEventListener('abort', () => reject(new Error('Aborted')));
    }));
    const check = checkAsVisitor();
    await jest.advanceTimersByTimeAsync(60 * 1000);
    expect((await check).version.outcome).toBe(OUTCOMES.NO_ANSWER);
    jest.useRealTimers();
  });

  it('returns only known words and numbers from cache headers', async () => {
    mockAnswers({
      api: api('new12345', {
        headers: {
          Age: '12',
          'Cache-Control': 'public, max-age=600, secret="/var/www"',
          'Set-Cookie': 'session=1',
          'X-Cache': 'HIT from 10.0.0.1:3128',
          'X-Powered-By': 'PHP',
        },
      }),
    });
    expect((await checkAsVisitor()).version.cacheHeaders).toEqual([
      { name: 'Age', value: '12' },
      { name: 'Cache-Control', value: 'public, max-age=600' },
      { name: 'X-Cache', value: 'HIT' },
    ]);
  });

  it('keeps nothing else from the answers', async () => {
    mockAnswers({
      api: answer('Fatal error in /var/www', { status: 500 }),
      home: answer('<title>Private post</title>nonce=abc'),
    });
    expect(JSON.stringify(await checkAsVisitor())).not.toMatch(/var\/www|Private post|nonce/);
  });

  describe('with the static file', () => {
    const home = homepage({ versionFileUrl: FILE_URL });

    beforeEach(() => getVisitorCheck.mockResolvedValue(stored({ use_static_file_polling: true })));

    it('reads the version from the file', async () => {
      mockAnswers({ file: answer({ site: 'new12345' }), home });
      expect((await checkAsVisitor()).version).toMatchObject({
        outcome: OUTCOMES.CURRENT, updateMethod: UPDATE_METHODS.STATIC_FILE,
      });
      expect(getUrls()[1]).toMatch(/version\.json\?t=\d+$/);
      expect(getUrls()).toHaveLength(2);
    });

    it.each([
      ['is missing', answer('Not found', { status: 404 })],
      ['is HTML', answer('<html></html>')],
      ['does not answer', new TypeError('Failed to fetch')],
    ])('asks the WordPress API when the file %s, as the client does', async (_, file) => {
      mockAnswers({ file, home });
      expect((await checkAsVisitor()).version).toMatchObject({
        isStaticFileUnreadable: true, outcome: OUTCOMES.CURRENT, updateMethod: UPDATE_METHODS.WORDPRESS_API,
      });
    });

    it.each([
      ['the site', 'https://www.example.com', OUTCOMES.NO_ANSWER, UPDATE_METHODS.STATIC_FILE],
      ['another host, as it is for visitors', 'https://cdn.example.com', OUTCOMES.CURRENT, UPDATE_METHODS.WORDPRESS_API],
    ])('handles a file only the browser blocks on %s', async (_, origin, outcome, updateMethod) => {
      getVisitorCheck.mockResolvedValue(stored({
        home_url: 'https://www.example.com/', use_static_file_polling: true, version_file_url: `${origin}/version.json`,
      }));
      global.fetch = jest.fn(async (url) => {
        if (url === `${API_URL}`) return api('new12345');
        throw new TypeError('Failed to fetch');
      });
      expect((await checkAsVisitor()).version).toMatchObject({ outcome, updateMethod });
    });

    it('allows both requests together no longer than the client does', async () => {
      jest.useFakeTimers();
      global.fetch = jest.fn((url, { signal }) => (url === HOME_URL
        ? Promise.resolve(home)
        : new Promise((resolve, reject) => {
          signal.addEventListener('abort', () => reject(new Error('Aborted')));
        })));
      const check = checkAsVisitor();
      await jest.advanceTimersByTimeAsync(30 * 1000);
      expect((await check).version.outcome).toBe(OUTCOMES.NO_ANSWER);
      jest.useRealTimers();
    });
  });

  describe('with the addresses on the homepage', () => {
    const PLAIN_URL = 'https://example.com/index.php?rest_route=/force-refresh/v1/current-version';

    it.each([
      ['another endpoint', { apiEndpoint: 'https://api.example.com/version' }],
      ['another path on the same host', { apiEndpoint: 'https://example.com/cache/force-refresh/v1/current-version' }],
      ['another query string', { apiEndpoint: `${API_URL}?key=1` }],
      ['another file', { versionFileUrl: 'https://cdn.example.com/uploads/version.json' }],
      ['an address that is not valid', { apiEndpoint: 'https://' }],
      ['an address that is not text', { versionFileUrl: ['https://cdn.example.com'] }],
    ])('can not tell with %s, and does not ask the plugin\'s own address', async (_, data) => {
      mockAnswers({ home: homepage(data) });
      await expect(checkAsVisitor()).resolves.toEqual({ hasOtherSource: true });
      expect(getUrls()).toEqual([HOME_URL]);
    });

    it.each([
      ['http', API_URL, { apiEndpoint: API_URL.replace('https', 'http') }],
      ['a trailing slash', API_URL, { apiEndpoint: `${API_URL}/` }],
      ['plain permalinks', PLAIN_URL, { apiEndpoint: PLAIN_URL }],
      ['an encoded plain permalink', PLAIN_URL, { apiEndpoint: 'https://example.com/?rest_route=%2Fforce-refresh%2Fv1%2Fcurrent-version' }],
      ['plain permalinks from before they changed', API_URL, { apiEndpoint: PLAIN_URL }],
      ['pretty permalinks from before they changed', PLAIN_URL, { apiEndpoint: API_URL }],
      ['another interval', API_URL, { refreshInterval: '300' }],
      ['the previous update method', API_URL, { versionFileUrl: FILE_URL }],
    ])('accepts %s', async (_, ownEndpoint, data) => {
      getVisitorCheck.mockResolvedValue(stored({ api_endpoint: ownEndpoint }));
      mockAnswers({ file: answer({ site: 'new12345' }), home: homepage(data) });
      expect((await checkAsVisitor()).version.outcome).toBe(OUTCOMES.CURRENT);
    });

    it('accepts escaped slashes', async () => {
      const data = { apiEndpoint: API_URL, siteVersion: 'new12345', versionFileUrl: null };
      const escaped = JSON.stringify(data).replaceAll('/', '\\/');
      mockAnswers({ home: answer(`<script>var forceRefreshLocalizedData = ${escaped};</script>`) });
      expect((await checkAsVisitor()).version.outcome).toBe(OUTCOMES.CURRENT);
    });

    it('returns the interval that visitors get', async () => {
      mockAnswers({ home: homepage({ refreshInterval: '300' }) });
      expect((await checkAsVisitor()).refreshInterval).toBe(300);
      mockAnswers({ home: answer('<html></html>') });
      expect((await checkAsVisitor()).refreshInterval).toBe(120);
    });
  });

  it.each([
    ['the request fails', undefined],
    ['the request is refused', { code: 403, data: { status: 403 } }],
    ['there is no version', stored({ stored_version: undefined })],
  ])('fails when the stored version is unknown because %s', async (_, response) => {
    getVisitorCheck.mockResolvedValue(response);
    await expect(checkAsVisitor()).resolves.toEqual({ hasFailed: true });
  });

  it('fails when the stored version never arrives', async () => {
    jest.useFakeTimers();
    getVisitorCheck.mockReturnValue(new Promise(() => {}));
    const check = checkAsVisitor();
    await jest.advanceTimersByTimeAsync(30 * 1000);
    await expect(check).resolves.toEqual({ hasFailed: true });
    jest.useRealTimers();
  });

  it.each([
    [true, true, true],
    [false, true, false],
    [false, false, true],
  ])('calls the static file outdated: %s, when WordPress says %s and then %s', async (expected, first, second) => {
    getVisitorCheck
      .mockResolvedValueOnce(stored({ is_static_file_outdated: first }))
      .mockResolvedValueOnce(stored({ is_static_file_outdated: second }));
    expect((await checkAsVisitor()).isStaticFileOutdated).toBe(expected);
  });

  it('does not compare with a version that changed during the check', async () => {
    getVisitorCheck.mockResolvedValueOnce(stored()).mockResolvedValue(stored({ stored_version: 'newer123' }));
    await expect(checkAsVisitor()).resolves.toEqual({ hasChanged: true });
  });
});

import {
  STATIC_FILE_TIMEOUT_MS,
  getRestUrl,
  getStaticFileUrl,
  withTimeout,
} from '@/js/client/currentVersions.js';
import { CHECK_TIMEOUT_MS } from '@/js/client/pollingScheduler.js';
import { getVisitorCheck } from '@/js/services/admin/forceRefreshAdminService.js';

export const OUTCOMES = {
  CURRENT: 'CURRENT',
  ERROR_STATUS: 'ERROR_STATUS',
  LOGIN: 'LOGIN',
  NOT_JSON: 'NOT_JSON',
  NO_ANSWER: 'NO_ANSWER',
  NO_SCRIPT: 'NO_SCRIPT',
  NO_VERSION: 'NO_VERSION',
  OLD: 'OLD',
  OTHER_ADDRESS: 'OTHER_ADDRESS',
};

export const UPDATE_METHODS = {
  STATIC_FILE: 'STATIC_FILE',
  WORDPRESS_API: 'WORDPRESS_API',
};

const VERSION_PATTERN = /^[\w-]{1,64}$/;

// Only known words and numbers are kept from a header. Some caches add their
// host name or IP address to the value, which must never be shown.
// The optional start covers names such as `TCP_MEM_HIT` and `RefreshHit`.
const CACHE_STATUS_PATTERN = /\b(?:TCP_(?:[a-z]+_)?|Refresh)?(?:hit|miss|expired|stale|updating|revalidated|bypass|dynamic)\b/gi;
const CACHE_CONTROL_PATTERN = new RegExp([
  '\\b(?:(?:max-age|s-maxage|stale-while-revalidate|stale-if-error)=\\d+',
  'no-cache|no-store|no-transform|must-revalidate|proxy-revalidate|must-understand|immutable|private|public)\\b',
].join('|'), 'gi');

const CACHE_STATUS_HEADERS = [
  'Cache-Status',
  'CDN-Cache',
  'CF-Cache-Status',
  'X-Cache',
  'X-Cache-Status',
  'X-FastCGI-Cache',
  'X-Kinsta-Cache',
  'X-LiteSpeed-Cache',
  'X-Proxy-Cache',
  'X-Sucuri-Cache',
  'X-Varnish-Cache',
];

const CACHE_HEADER_PATTERNS = [
  ['Age', /^\d+$/g],
  ['Cache-Control', CACHE_CONTROL_PATTERN],
  ...CACHE_STATUS_HEADERS.map((name) => [name, CACHE_STATUS_PATTERN]),
];

const getCacheHeaders = (headers) => CACHE_HEADER_PATTERNS
  .map(([name, pattern]) => ({ name, value: (headers.get(name)?.match(pattern) ?? []).join(', ') }))
  .filter(({ value }) => value);

const isServedByCache = (cacheHeaders) => cacheHeaders.some(({ name, value }) => {
  if (name === 'Age') return Number(value) > 0;
  // Here "stale" is why the request went on to the server, not what was served.
  if (name === 'Cache-Status') return /hit/i.test(value);
  return CACHE_STATUS_HEADERS.includes(name) && /hit|stale|updating/i.test(value);
});

const toVersion = (value) => (VERSION_PATTERN.test(value ?? '') ? String(value) : null);

const isLogin = ({ redirected, status, url }) => (
  [401, 403].includes(status) || (redirected && /\/wp-login\.php/.test(url))
);

// A body that took no transfer came from this browser's own cache, which says nothing about other visitors.
const isFromBrowserCache = (url) => {
  const timing = performance.getEntriesByName?.(url, 'resource').at(-1);
  return timing?.transferSize === 0 && timing.encodedBodySize > 0;
};

// Browsers stop recording timings when the list is full, which a page left open for hours can reach.
const makeRoomForTimings = () => {
  const count = performance.getEntriesByType?.('resource').length ?? 0;
  performance.setResourceTimingBufferSize?.(Math.max(count + 10, 250));
};

const isOtherAddress = (url) => new URL(url).origin !== window.location.origin;

/**
 * Makes a request the way a logged-out visitor's browser would, without cookies
 * or a nonce. The body stays in this file: only what is read from it is returned.
 * @param     {string}    url
 * @param     {object}    options
 * @param     {string}    options.cache        The cache mode a visitor's browser would use
 * @param     {number}    options.timeoutMs    The time limit in milliseconds
 * @return    {Promise<object>}                 `failure` is one of OUTCOMES when there is no usable answer
 */
const requestAsVisitor = async (url, { cache = 'default', timeoutMs = CHECK_TIMEOUT_MS } = {}) => {
  const startedAt = performance.now();
  const getDuration = () => Math.round(performance.now() - startedAt);

  try {
    return await withTimeout(timeoutMs, undefined, async (signal) => {
      const response = await fetch(url, { cache, credentials: 'omit', signal });
      const body = await response.text();
      const answer = {
        body,
        cacheHeaders: getCacheHeaders(response.headers),
        durationMs: getDuration(),
        status: response.status,
      };

      if (isLogin(response)) return { ...answer, failure: OUTCOMES.LOGIN };
      if (!response.ok) return { ...answer, failure: OUTCOMES.ERROR_STATUS };
      return answer;
    });
  } catch {
    return {
      cacheHeaders: [], durationMs: getDuration(), failure: OUTCOMES.NO_ANSWER, status: null,
    };
  }
};

const parseJson = (body) => {
  try {
    return JSON.parse(body);
  } catch {
    return null;
  }
};

const requestVersion = async (updateMethod, url, readVersion, options) => {
  const firstAnswer = await requestAsVisitor(url, options);
  // Only then, since some server caches also step aside for a request that asks to skip the cache.
  const { body, failure, ...answer } = isFromBrowserCache(url)
    ? await requestAsVisitor(url, { ...options, cache: 'no-cache' })
    : firstAnswer;
  const json = failure ? null : parseJson(body);
  const version = json ? toVersion(readVersion(json)) : null;
  const notUsable = json ? OUTCOMES.NO_VERSION : OUTCOMES.NOT_JSON;

  return {
    ...answer,
    failure: failure ?? (version ? null : notUsable),
    isUnreadable: !json,
    updateMethod,
    version,
  };
};

// Follows `getCurrentVersion` in the client, which asks the REST API when the static file can't be read.
const checkVersion = async ({
  apiEndpoint, homeUrl, refreshInterval, versionFileUrl,
}, postId) => {
  let timeoutMs = CHECK_TIMEOUT_MS;

  if (versionFileUrl) {
    const staticResult = await requestVersion(
      UPDATE_METHODS.STATIC_FILE,
      getStaticFileUrl(versionFileUrl, refreshInterval),
      ({ site }) => site,
      { timeoutMs: STATIC_FILE_TIMEOUT_MS },
    );
    if (!staticResult.isUnreadable) return staticResult;
    // Browsers may keep the file from this admin page only, so visitors on the site's own address
    // could still be reading it, and the API's answer wouldn't be theirs.
    const isOnlyBlockedHere = staticResult.failure === OUTCOMES.NO_ANSWER
      && isOtherAddress(versionFileUrl)
      && new URL(versionFileUrl).origin === new URL(homeUrl).origin;
    if (isOnlyBlockedHere) return staticResult;
    // Visitors have one time limit for both requests.
    timeoutMs -= staticResult.durationMs;
  }

  const result = await requestVersion(
    UPDATE_METHODS.WORDPRESS_API,
    getRestUrl(apiEndpoint, postId),
    ({ data }) => data?.currentVersionSite,
    { timeoutMs },
  );
  return { ...result, isStaticFileUnreadable: !!versionFileUrl };
};

/**
 * Reads an address the plugin prints for its script.
 * @param     {string}    script
 * @param     {string}    name
 * @return    {string|null|undefined}    Null when there is none, undefined when it can't be read
 */
const readAddress = (script, name) => {
  const pattern = new RegExp(`\\b${name}["']?\\s*:\\s*(null|"(?:\\\\.|[^"\\\\])*"|'(?:\\\\.|[^'\\\\])*')`);
  const value = script.match(pattern)?.[1];
  if (value === 'null') return null;

  try {
    // Decodes escaped slashes and characters.
    return JSON.parse(`"${value.slice(1, -1)}"`) || null;
  } catch {
    return undefined;
  }
};

/**
 * Puts an address in one form, so that only a different place counts as different.
 * The same endpoint can be `/wp-json/…` or `?rest_route=/…`, depending on the permalinks.
 * @param     {string}    address
 * @param     {string}    homeUrl
 * @return    {string}
 */
const normalizeAddress = (address, homeUrl) => {
  const { host, pathname, searchParams } = new URL(address, homeUrl);
  const route = searchParams.get('rest_route');
  searchParams.delete('rest_route');
  searchParams.sort();

  const base = pathname.replace(/\/index\.php(?=\/|$)/, '').replace(/\/+$/, '');
  const path = route ? `${base}/wp-json${route}` : base;
  return `${host}${path.replace(/\/+$/, '')}?${searchParams}`;
};

const isSameAddress = (address, ownAddress, homeUrl) => {
  try {
    return normalizeAddress(address, homeUrl) === normalizeAddress(ownAddress, homeUrl);
  } catch {
    return false;
  }
};

/**
 * Whether the homepage sends visitors somewhere other than the plugin's own
 * addresses, which developers can do with the `force_refresh/client_data` filter.
 * @param     {object}    homepage
 * @param     {object}    stored
 * @return    {boolean}
 */
const hasOtherSource = ({ apiEndpoint, failure, versionFileUrl }, stored) => {
  // A page made by an older version of the plugin may not have both.
  if (!failure && (!apiEndpoint || versionFileUrl === undefined)) return true;

  return (!!apiEndpoint && !isSameAddress(apiEndpoint, stored.apiEndpoint, stored.homeUrl))
    || (!!versionFileUrl && !isSameAddress(versionFileUrl, stored.versionFileUrl, stored.homeUrl));
};

/**
 * Reads the data the plugin prints for its script. Minifiers can remove the
 * quotes around the names, so this isn't parsed as JSON.
 * @param     {string}    html
 * @return    {object}
 */
const readHomepage = (html) => {
  const [, data] = html.split(/forceRefreshLocalizedData\s*=/);
  if (data === undefined) return { failure: OUTCOMES.NO_SCRIPT, version: null };

  const [script] = data.split('</script');
  const version = toVersion(script.match(/\bsiteVersion["']?\s*:\s*["']([^"']*)["']/)?.[1]);
  const postId = script.match(/\bpostId["']?\s*:\s*["']?(\d+)/)?.[1] ?? null;
  const refreshInterval = Number(script.match(/\brefreshInterval["']?\s*:\s*["']?(\d+)/)?.[1]);

  return {
    apiEndpoint: readAddress(script, 'apiEndpoint'),
    failure: version ? null : OUTCOMES.NO_VERSION,
    postId,
    refreshInterval,
    version,
    versionFileUrl: readAddress(script, 'versionFileUrl'),
  };
};

const checkHomepage = async (homeUrl) => {
  // The client reloads the page to refresh it, and a reload asks the server instead of the browser's cache.
  const { body, failure, ...answer } = await requestAsVisitor(homeUrl, { cache: 'no-cache' });
  // Browsers don't let a page read one from another address, however well it works for visitors.
  if (failure === OUTCOMES.NO_ANSWER && isOtherAddress(homeUrl)) {
    return { ...answer, failure: OUTCOMES.OTHER_ADDRESS, version: null };
  }
  return { ...answer, ...(failure ? { failure, version: null } : readHomepage(body)) };
};

const getStored = async () => {
  const response = await Promise.race([
    getVisitorCheck(),
    new Promise((resolve) => { setTimeout(resolve, CHECK_TIMEOUT_MS); }),
  ]);
  const { data } = response ?? {};
  if (response?.code !== 200 || !data?.stored_version) return null;

  return {
    apiEndpoint: data.api_endpoint,
    homeUrl: data.home_url,
    isStaticFileOutdated: data.is_static_file_outdated,
    refreshInterval: data.refresh_interval,
    usesStaticFile: data.use_static_file_polling,
    version: data.stored_version,
    versionFileUrl: data.version_file_url,
  };
};

const toResult = ({ failure, ...answer }, storedVersion) => ({
  ...answer,
  isServedByCache: isServedByCache(answer.cacheHeaders),
  outcome: failure ?? (answer.version === storedVersion ? OUTCOMES.CURRENT : OUTCOMES.OLD),
});

/**
 * Finds out which version a logged-out visitor gets. Nothing is changed or stored.
 * @return    {Promise<object>}    `{ hasFailed }`, `{ hasChanged }` or `{ hasOtherSource }` when there is
 *                                 nothing to compare, otherwise the results for the version and the homepage
 */
export const checkAsVisitor = async () => {
  makeRoomForTimings();

  const stored = await getStored();
  if (!stored) return { hasFailed: true };

  // The homepage comes first, since visitors include its post ID in their
  // request and a cache keeps a separate answer for each address.
  const homepage = await checkHomepage(stored.homeUrl);
  if (hasOtherSource(homepage, stored)) return { hasOtherSource: true };

  // An old copy of the homepage can still have the previous update method or interval, and visitors follow it.
  const usesStaticFile = homepage.versionFileUrl === undefined ? stored.usesStaticFile : !!homepage.versionFileUrl;
  const refreshInterval = homepage.refreshInterval || stored.refreshInterval;
  const version = await checkVersion({
    ...stored,
    refreshInterval,
    versionFileUrl: usesStaticFile ? stored.versionFileUrl : null,
  }, homepage.postId);

  const storedAfter = await getStored();
  if (!storedAfter) return { hasFailed: true };
  if (storedAfter.version !== stored.version) return { hasChanged: true };

  return {
    homepage: toResult(homepage, stored.version),
    // A refresh saves the version just before the file, so once isn't enough to call the file outdated.
    isStaticFileOutdated: stored.isStaticFileOutdated && storedAfter.isStaticFileOutdated,
    refreshInterval,
    storedVersion: stored.version,
    version: toResult(version, stored.version),
  };
};

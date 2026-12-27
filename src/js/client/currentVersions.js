import { FAILURE_KINDS, checkFailed } from '@/js/client/checkResult.js';
import { debug } from '@/js/services/loggingService.js';

// Shorter than the time a whole check is given, so that a version file that
// never arrives still leaves time to ask the REST API.
export const STATIC_FILE_TIMEOUT_MS = 10 * 1000;

const getCacheBustParam = (refreshInterval) => Math.floor(Date.now() / (refreshInterval * 1000));

export const getStaticFileUrl = (versionFileUrl, refreshInterval) => (
  `${versionFileUrl}?t=${getCacheBustParam(refreshInterval)}`
);

export const getRestUrl = (apiEndpoint, postId) => {
  if (!postId) return apiEndpoint;

  // With plain permalinks the endpoint is itself a query string (`?rest_route=`).
  const separator = apiEndpoint.includes('?') ? '&' : '?';
  return `${apiEndpoint}${separator}${new URLSearchParams({ postId })}`;
};

const toVersionShape = (site, pages, postId) => ({
  currentVersionSite: site ?? '0',
  ...(postId && { currentVersionPage: pages?.[postId] ?? '0' }),
});

/**
 * Reads a `Retry-After` header, which is either a number of seconds or a date.
 * @param     {Response}       response    The response to read
 * @return    {number|null}                The milliseconds to wait, or null when not given
 */
export const getRetryAfterMs = (response) => {
  const retryAfter = response.headers?.get('Retry-After');
  if (!retryAfter) return null;

  const seconds = Number(retryAfter);
  if (Number.isFinite(seconds)) return Math.max(seconds, 0) * 1000;

  const date = Date.parse(retryAfter);
  return Number.isNaN(date) ? null : Math.max(date - Date.now(), 0);
};

/**
 * Requests JSON without throwing, so the caller can tell a request that never
 * reached the server from a server that answered with something unusable.
 * @param     {string}    url             The URL to request
 * @param     {object}    fetchOptions    The options to pass to `fetch`
 * @return    {Promise<object>}           `{ body }` on success, otherwise a failed check result
 */
const requestJson = async (url, fetchOptions) => {
  let response;

  try {
    response = await fetch(url, fetchOptions);
  } catch {
    return checkFailed(FAILURE_KINDS.NETWORK);
  }

  if (!response.ok) return checkFailed(FAILURE_KINDS.SERVER, getRetryAfterMs(response));

  try {
    const body = await response.json();
    return body ? { body } : checkFailed(FAILURE_KINDS.SERVER);
  } catch {
    return checkFailed(FAILURE_KINDS.SERVER);
  }
};

/**
 * Makes a request that is aborted after a time limit, or when the given signal aborts.
 * @param     {number}         timeoutMs    The time limit in milliseconds
 * @param     {AbortSignal}    signal       Aborts the request before the time limit, if given
 * @param     {Function}       request      Called with the combined `AbortSignal`
 * @return    {Promise<any>}                What the request resolves to
 */
export const withTimeout = async (timeoutMs, signal, request) => {
  const abortController = new AbortController();
  const abort = () => abortController.abort();
  const timeout = setTimeout(abort, timeoutMs);
  signal?.addEventListener('abort', abort);

  try {
    return await request(abortController.signal);
  } finally {
    clearTimeout(timeout);
    signal?.removeEventListener('abort', abort);
  }
};

const fetchStaticVersion = async (versionFileUrl, refreshInterval, postId, fetchOptions) => {
  const url = getStaticFileUrl(versionFileUrl, refreshInterval);
  const { body } = await withTimeout(
    STATIC_FILE_TIMEOUT_MS,
    fetchOptions.signal,
    (signal) => requestJson(url, { ...fetchOptions, signal }),
  );

  if (!body) return null;

  const { site, pages } = body;
  return { succeeded: true, versions: toVersionShape(site, pages, postId) };
};

const fetchRestVersion = async (apiEndpoint, postId, fetchOptions) => {
  const message = postId ? ` and post ${postId}` : '';
  debug(`Requesting refresh data for site${message}.`);

  const { body, ...failure } = await requestJson(getRestUrl(apiEndpoint, postId), fetchOptions);

  if (!body) return failure;
  if (!body.data) return checkFailed(FAILURE_KINDS.SERVER);

  return { succeeded: true, versions: body.data };
};

/**
 * Retrieves the current versions from the static version file when the site
 * uses one, and from the REST API otherwise or when the file is unavailable.
 * @param     {object}         options
 * @param     {boolean}        options.bypassCache    Whether the browser must not answer from its
 *                                                    cache. The static file URL only changes once
 *                                                    per interval, so a check made between polls
 *                                                    could otherwise be given the previous answer
 * @param     {AbortSignal}    options.signal         Aborts the request when the check is given up on
 * @return    {Promise<object>}                       `{ succeeded: true, versions }`, or a failed
 *                                                    check result saying why they were not retrieved
 */
export const getCurrentVersion = async ({ bypassCache = false, signal } = {}) => {
  const {
    apiEndpoint,
    postId,
    refreshInterval,
    versionFileUrl,
  // eslint-disable-next-line no-undef
  } = forceRefreshLocalizedData;

  const fetchOptions = { signal, ...(bypassCache && { cache: 'no-cache' }) };

  if (!versionFileUrl) return fetchRestVersion(apiEndpoint, postId, fetchOptions);

  const staticResult = await fetchStaticVersion(versionFileUrl, refreshInterval, postId, fetchOptions);
  return staticResult ?? fetchRestVersion(apiEndpoint, postId, fetchOptions);
};

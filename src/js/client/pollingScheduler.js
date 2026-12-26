import { FAILURE_KINDS, checkFailed } from '@/js/client/checkResult.js';
import { debug, info, warn } from '@/js/services/loggingService.js';

export const RETRY_BASE_DELAY_MS = 5 * 1000;
export const RETRY_MAX_DELAY_MS = 5 * 60 * 1000;
// A server can ask for longer than this, but a tab should not go quiet for a day.
export const RETRY_AFTER_MAX_MS = 60 * 60 * 1000;
export const CHECK_TIMEOUT_MS = 30 * 1000;
export const TRIGGER_MIN_GAP_MS = 5 * 1000;
// Tabs told to come back at the same moment are spread over this long.
export const RETRY_AFTER_SPREAD_MS = 60 * 1000;

/**
 * The delay before retrying after consecutive failed checks. Doubles with
 * each failure and is capped so an outage never leaves a tab waiting much
 * longer than usual, while the jitter keeps every open tab from retrying
 * against a recovering server at the same moment.
 * @param     {number}      failures      The number of consecutive failed checks
 * @param     {number}      intervalMs    The normal polling interval
 * @param     {Function}    random        Returns a number between 0 and 1
 * @return    {number}                    The delay in milliseconds
 */
export const getRetryDelay = (failures, intervalMs, random = Math.random) => {
  const baseDelay = Math.min(RETRY_BASE_DELAY_MS, intervalMs);
  const maxDelay = Math.max(RETRY_MAX_DELAY_MS, intervalMs);
  const delay = Math.min(baseDelay * 2 ** (failures - 1), maxDelay);
  return Math.round((delay / 2) * (1 + random()));
};

/**
 * The delay before the next check after a failed one. Only a request that
 * never reached the server is retried quickly. A server that answered with an
 * error, or did not answer in time, is already struggling, so it is never
 * asked again sooner than the normal interval or than it asked to be. It may
 * ask every tab to wait until the same time, so that wait is spread out.
 * @param     {object}         options
 * @param     {number}         options.failures        The number of consecutive failed checks
 * @param     {string}         options.failureKind     One of FAILURE_KINDS
 * @param     {number|null}    options.retryAfterMs    The wait the server asked for, if any
 * @param     {number}         options.intervalMs      The normal polling interval
 * @param     {Function}       options.random          Returns a number between 0 and 1
 * @return    {number}                                 The delay in milliseconds
 */
export const getDelayAfterFailure = ({
  failures,
  failureKind,
  retryAfterMs,
  intervalMs,
  random = Math.random,
}) => {
  const retryDelay = getRetryDelay(failures, intervalMs, random);
  if (failureKind === FAILURE_KINDS.NETWORK) return retryDelay;

  const requestedDelay = Math.min(retryAfterMs ?? 0, Math.max(RETRY_AFTER_MAX_MS, intervalMs));
  const minimumDelay = Math.max(retryDelay, intervalMs);
  if (requestedDelay <= minimumDelay) return minimumDelay;

  return requestedDelay + Math.round(random() * Math.min(RETRY_AFTER_SPREAD_MS, intervalMs));
};

// Anything that is not a check result (a thrown error, for example) is treated
// as the request not having reached the server.
const toCheckResult = (result) => (
  typeof result?.succeeded === 'boolean' ? result : checkFailed(FAILURE_KINDS.NETWORK)
);

// A check that never settles would otherwise block every later check. Its
// request is aborted when it is given up on, so that a server too busy to
// answer is not left holding one more connection for every retry.
const runCheckWithTimeout = (check, isTriggered) => new Promise((resolve) => {
  const abortController = new AbortController();
  const timeout = setTimeout(() => {
    abortController.abort();
    resolve(checkFailed(FAILURE_KINDS.TIMEOUT));
  }, CHECK_TIMEOUT_MS);

  Promise.resolve()
    .then(() => check({ isTriggered, signal: abortController.signal }))
    .then(
      (result) => resolve(toCheckResult(result)),
      () => resolve(checkFailed(FAILURE_KINDS.NETWORK)),
    )
    .finally(() => clearTimeout(timeout));
});

/**
 * Decides when to run the version check: on a fixed interval, sooner after a
 * network failure, and as soon as the page resumes having missed a check.
 * It knows nothing about versions; `check` owns the decision to reload.
 * @param     {object}      options
 * @param     {Function}    options.check         Called with `{ isTriggered, signal }`. `isTriggered`
 *                                                is false for a routine poll and true when
 *                                                something prompted the check, such as a retry
 *                                                or a resumed page, so it must not be answered
 *                                                from a cache. `signal` is an `AbortSignal` that
 *                                                aborts when the check is given up on. Resolves
 *                                                to a check result (see `checkResult.js`)
 * @param     {number}      options.intervalMs    The normal polling interval
 * @param     {Function}    options.random        Returns a number between 0 and 1
 * @return    {object}                            The scheduler
 */
export const createPollingScheduler = ({ check, intervalMs, random = Math.random }) => {
  // How far the retry delay has grown. Unlike `consecutiveFailures`, it starts
  // over when the browser reconnects.
  let backoffFailures = 0;
  let consecutiveFailures = 0;
  let checkInFlight = null;
  let hasReconnectedDuringCheck = false;
  let isStarted = false;
  let lastCheckEndedAt = null;
  let lastFailureKind = null;
  let nextCheckAt = null;
  let nextCheckTimeout = null;

  const clearNextCheck = () => {
    clearTimeout(nextCheckTimeout);
    nextCheckTimeout = null;
    nextCheckAt = null;
  };

  const scheduleNextCheck = (delay, runCheck) => {
    clearNextCheck();
    if (!isStarted) return;

    nextCheckAt = Date.now() + delay;
    nextCheckTimeout = setTimeout(runCheck, delay);
  };

  const getDelayAfterCheck = ({ failureKind, retryAfterMs, succeeded }) => {
    lastCheckEndedAt = Date.now();
    lastFailureKind = succeeded ? null : failureKind;

    if (succeeded) {
      if (consecutiveFailures > 0) info('Checking for a refresh is working again.');
      backoffFailures = 0;
      consecutiveFailures = 0;
      return intervalMs;
    }

    backoffFailures += 1;
    consecutiveFailures += 1;
    // A check that hung because the connection dropped says nothing about the
    // server, so it is retried quickly once the connection is back.
    const isLostConnection = hasReconnectedDuringCheck && failureKind === FAILURE_KINDS.TIMEOUT;
    const retryDelay = getDelayAfterFailure({
      failureKind: isLostConnection ? FAILURE_KINDS.NETWORK : failureKind,
      failures: backoffFailures,
      intervalMs,
      random,
      retryAfterMs,
    });
    // An outage is reported to visitors once; the retries that follow are
    // only of interest to someone debugging.
    const log = consecutiveFailures === 1 ? warn : debug;
    log(`Unable to check for a refresh. Retrying in ${Math.round(retryDelay / 1000)} seconds.`);
    return retryDelay;
  };

  const runCheck = (isTriggered) => {
    if (checkInFlight) return checkInFlight;

    clearNextCheck();
    hasReconnectedDuringCheck = false;
    checkInFlight = runCheckWithTimeout(check, isTriggered).then((result) => {
      checkInFlight = null;
      // A retry is prompted by the failure before it; only a poll is routine.
      scheduleNextCheck(getDelayAfterCheck(result), () => runCheck(!result.succeeded));
      return result;
    });

    return checkInFlight;
  };

  /**
   * Runs a check immediately unless one is already running, in which case the
   * running check is returned. The next scheduled check is always timed from
   * the end of this one.
   * @return    {Promise<object>}    The check result
   */
  const checkNow = () => runCheck(true);

  // A frozen, sleeping or cached page does not run its timers, so the check
  // it had scheduled can be long past due by the time the page resumes.
  const isCheckOverdue = () => nextCheckAt !== null && Date.now() >= nextCheckAt;

  const isRetryingNetworkFailure = () => consecutiveFailures > 0
    && lastFailureKind === FAILURE_KINDS.NETWORK;

  const hasJustChecked = () => lastCheckEndedAt !== null
    && Date.now() - lastCheckEndedAt < TRIGGER_MIN_GAP_MS;

  // Resuming is a reason to check only when a check was missed or the network
  // may be back. Anything else would let switching tabs request more often
  // than the interval the site owner chose. Several of these events fire
  // together (a restored page also becomes visible), so retries are spaced.
  const shouldCheckOnResume = () => {
    if (checkInFlight) return false;
    if (isCheckOverdue()) return true;

    return isRetryingNetworkFailure() && !hasJustChecked();
  };

  const checkOnResume = (reason) => {
    if (!shouldCheckOnResume()) return;

    debug(`Checking now because ${reason}.`);
    checkNow();
  };

  const onVisibilityChange = () => {
    if (document.visibilityState === 'visible') checkOnResume('the page became visible');
  };

  // Reconnecting is the best sign that the next check will work, so the wait
  // built up while offline is dropped. A check that is running, or only just
  // failed, may have been too early to benefit, so it is followed by another.
  // None of this applies to a server that answered with an error.
  const onOnline = () => {
    if (lastFailureKind !== FAILURE_KINDS.SERVER) backoffFailures = 0;

    if (checkInFlight) {
      hasReconnectedDuringCheck = true;
      return;
    }

    const isRetryingLostConnection = [FAILURE_KINDS.NETWORK, FAILURE_KINDS.TIMEOUT].includes(lastFailureKind);

    if (isRetryingLostConnection && !isCheckOverdue()) {
      const msUntilGapEnds = Math.max(lastCheckEndedAt + TRIGGER_MIN_GAP_MS - Date.now(), 0);
      const delay = Math.min(msUntilGapEnds, nextCheckAt - Date.now());
      debug('Checking again because the browser is back online.');
      scheduleNextCheck(delay, () => runCheck(true));
      return;
    }

    checkOnResume('the browser is back online');
  };

  const onPageShow = ({ persisted }) => {
    if (persisted) checkOnResume('the page was restored from the back/forward cache');
  };

  const start = () => {
    if (isStarted) return;
    isStarted = true;

    document.addEventListener('visibilitychange', onVisibilityChange);
    window.addEventListener('online', onOnline);
    window.addEventListener('pageshow', onPageShow);

    runCheck(false);
  };

  const stop = () => {
    isStarted = false;
    clearNextCheck();

    document.removeEventListener('visibilitychange', onVisibilityChange);
    window.removeEventListener('online', onOnline);
    window.removeEventListener('pageshow', onPageShow);
  };

  const getMsUntilNextCheck = () => (nextCheckAt === null ? null : Math.max(nextCheckAt - Date.now(), 0));

  return {
    checkNow,
    getMsUntilNextCheck,
    start,
    stop,
  };
};

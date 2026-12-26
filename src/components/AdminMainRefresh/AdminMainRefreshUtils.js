export function formatScheduledRefreshDateLabel(timestamp) {
  const timestampDate = new Date(0);
  timestampDate.setUTCSeconds(timestamp);

  return timestampDate.toLocaleDateString('en-US', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
}

export function formatScheduledRefreshTimeLabel(timestamp) {
  const timestampDate = new Date(0);
  timestampDate.setUTCSeconds(timestamp);

  return timestampDate.toLocaleTimeString('en-US', {
    hour: 'numeric',
    minute: '2-digit',
  });
}

export function formatScheduledRefreshBaseLabel(timestamp) {
  const date = formatScheduledRefreshDateLabel(timestamp);
  const time = formatScheduledRefreshTimeLabel(timestamp);

  return `${date} at ${time}`;
}

export function getScheduledRefreshDateKey(timestamp) {
  const timestampDate = new Date(0);
  timestampDate.setUTCSeconds(timestamp);

  const year = timestampDate.getFullYear();
  const month = `${timestampDate.getMonth() + 1}`.padStart(2, '0');
  const day = `${timestampDate.getDate()}`.padStart(2, '0');

  return `${year}-${month}-${day}`;
}

export function getSecondsUntilScheduledRefresh(timestamp, currentTimestamp = Math.floor(Date.now() / 1000)) {
  return Math.max(timestamp - currentTimestamp, 0);
}

export function isScheduledRefreshImminent(timestamp, currentTimestamp = Math.floor(Date.now() / 1000)) {
  return getSecondsUntilScheduledRefresh(timestamp, currentTimestamp) === 0;
}

export function getScheduledRefreshCountdownLabel(timestamp, currentTimestamp = Math.floor(Date.now() / 1000)) {
  const secondsUntilRefresh = getSecondsUntilScheduledRefresh(timestamp, currentTimestamp);

  if (secondsUntilRefresh === 0) {
    return {
      type: 'imminent',
    };
  }

  if (secondsUntilRefresh < 60) {
    return {
      secondsUntilRefresh,
      type: 'countdown',
    };
  }

  return null;
}

export function formatScheduledRefreshLabel(timestamp, currentTimestamp = Math.floor(Date.now() / 1000)) {
  const baseLabel = formatScheduledRefreshBaseLabel(timestamp);
  const countdown = getScheduledRefreshCountdownLabel(timestamp, currentTimestamp);

  if (countdown?.type === 'imminent') {
    return `${baseLabel} (imminent)`;
  }

  if (countdown?.type === 'countdown') {
    const unitLabel = countdown.secondsUntilRefresh === 1 ? 'second' : 'seconds';
    return `${baseLabel} (${countdown.secondsUntilRefresh} ${unitLabel})`;
  }

  return baseLabel;
}

// WordPress reports either a named zone or, for a manual setting, an offset that older browsers can't format.
function getSiteTimezone(siteTimezone) {
  const [, sign, hours, minutes] = /^([+-])(\d{2}):(\d{2})$/.exec(siteTimezone ?? '') ?? [];
  if (sign) {
    const offset = (Number(hours) * 60 + Number(minutes)) * (sign === '-' ? -1 : 1);
    const offsetName = `${sign}${Number(hours)}${minutes === '00' ? '' : `:${minutes}`}`;
    return { name: offset ? `UTC${offsetName}` : 'UTC', offset, timeZone: 'UTC' };
  }

  try {
    const [{ value: name }] = Intl.DateTimeFormat('en-US', { timeZone: siteTimezone || 'UTC', timeZoneName: 'longGeneric' })
      .formatToParts()
      .filter(({ type }) => type === 'timeZoneName');
    return { name: /^GMT(\+00:00)?$/.test(name) ? 'UTC' : name, offset: 0, timeZone: siteTimezone || 'UTC' };
  } catch {
    // The browser doesn't know this zone.
    return { name: 'UTC', offset: 0, timeZone: 'UTC' };
  }
}

export function getLastSiteRefreshLabel(timestamp, siteTimezone, now = Date.now()) {
  const { name, offset, timeZone } = getSiteTimezone(siteTimezone);
  const formatDate = (time) => new Date(time + offset * 60000).toLocaleDateString('en-US', {
    day: 'numeric', month: 'long', timeZone, year: 'numeric',
  });
  const refreshedAt = timestamp * 1000;
  const date = formatDate(refreshedAt);

  return {
    date,
    isToday: date === formatDate(now),
    time: new Date(refreshedAt + offset * 60000).toLocaleTimeString('en-US', {
      hour: 'numeric', minute: '2-digit', timeZone,
    }),
    timezone: name,
  };
}

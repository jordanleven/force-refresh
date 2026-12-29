/* eslint-disable no-param-reassign */
export default {
  ADD_SCHEDULED_REFRESH: (state, refreshData) => {
    state.site.scheduledRefreshes.push(refreshData);
  },
  DELETE_SCHEDULED_REFRESH: (state, idToDelete) => {
    const { scheduledRefreshes } = state.site;
    state.site.scheduledRefreshes = scheduledRefreshes.filter(({ id }) => id !== idToDelete);
  },
  SET_DEBUG_MODE: (state, updatedDebugMode) => {
    state.settings.isDebugActive = updatedDebugMode;
  },
  SET_FAILED_SCHEDULED_REFRESH: (state, failedScheduledRefresh) => {
    state.site.failedScheduledRefresh = failedScheduledRefresh;
  },
  SET_LAST_CRON_RUN: (state, lastCronRun) => {
    state.site.lastCronRun = lastCronRun;
  },
  SET_LAST_SITE_REFRESH: (state, lastSiteRefresh) => {
    state.site.lastSiteRefresh = lastSiteRefresh;
  },
  SET_REFRESH_INTERVAL: (state, updatedRefreshInterval) => {
    state.settings.refreshInterval = updatedRefreshInterval;
  },
  SET_SCHEDULED_REFRESHES: (state, scheduledRefreshes) => {
    state.site.scheduledRefreshes = scheduledRefreshes;
  },
  SET_SHOW_REFRESH_IN_MENU_BAR: (state, updatedShowRefreshInMenuBar) => {
    state.settings.refreshFromAdminBar = updatedShowRefreshInMenuBar;
  },
  SET_USE_STATIC_FILE_POLLING: (state, updatedUseStaticFilePolling) => {
    state.settings.useStaticFilePolling = updatedUseStaticFilePolling;
  },
};

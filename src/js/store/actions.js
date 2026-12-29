import {
  deleteScheduledRefresh,
  dismissFailedScheduledRefresh,
  getCronStatus,
  getScheduledRefreshes,
  markWhatsNewSeen,
  requestPostRefreshByPostID,
  requestSiteRefresh,
  scheduleRequestSiteRefresh,
  updateForceRefreshDebugMode,
  updateForceRefreshOptions,
} from '@/js/services/admin/forceRefreshAdminService.js';
import { isSuccess } from '@/js/utilities/apiResponse.js';

export default {
  requestCronStatus: async ({ commit }) => {
    const response = await getCronStatus();
    if (isSuccess(response)) {
      commit('SET_LAST_CRON_RUN', response.data.last_cron_run ?? null);
    }
  },
  requestDeleteScheduledRefresh: async ({ commit }, id) => {
    const response = await deleteScheduledRefresh(id);
    const success = isSuccess(response);

    if (success) {
      commit('DELETE_SCHEDULED_REFRESH', response.data.id);
    }

    return success;
  },
  requestDismissFailedScheduledRefresh: async ({ commit }, timestamp) => {
    const response = await dismissFailedScheduledRefresh(timestamp);
    const success = isSuccess(response);

    if (success) {
      commit('SET_FAILED_SCHEDULED_REFRESH', response.data?.failed_scheduled_refresh ?? null);
    }

    return success;
  },
  requestMarkWhatsNewSeen: async () => isSuccess(await markWhatsNewSeen()),
  requestRefreshPost: (_, postId) => requestPostRefreshByPostID(postId),
  requestRefreshSite: async ({ commit }) => {
    const response = await requestSiteRefresh();

    if (isSuccess(response)) {
      commit('SET_LAST_SITE_REFRESH', response.data?.last_site_refresh ?? null);
      // Visitors have this refresh now, so the one that failed no longer matters.
      commit('SET_FAILED_SCHEDULED_REFRESH', null);
    }

    return response;
  },
  requestScheduledRefresh: async ({ commit }, scheduledRefresh) => {
    const response = await scheduleRequestSiteRefresh(scheduledRefresh);
    const success = isSuccess(response);

    if (success) {
      commit('ADD_SCHEDULED_REFRESH', {
        id: response.data.id,
        timestamp: response.data.scheduled_refresh_time,
      });
    }

    return success;
  },
  requestScheduledRefreshes: async ({ commit }) => {
    const response = await getScheduledRefreshes();
    const success = isSuccess(response);

    if (success) {
      commit('SET_SCHEDULED_REFRESHES', response.data.scheduled_refreshes ?? []);
      // The list is reloaded while a scheduled refresh runs, so this picks up its time too.
      commit('SET_LAST_SITE_REFRESH', response.data.last_site_refresh ?? null);
      commit('SET_FAILED_SCHEDULED_REFRESH', response.data.failed_scheduled_refresh ?? null);
    }

    return success;
  },
  updateForceRefreshDebugMode: async ({ commit }, updatedDebugMode) => {
    const response = await updateForceRefreshDebugMode({
      isDebugActive: updatedDebugMode,
    });

    const success = isSuccess(response);

    if (success) {
      commit('SET_DEBUG_MODE', updatedDebugMode);
    }

    return success;
  },
  updateForceRefreshSettings: async ({ commit }, updatedOptions) => {
    const response = await updateForceRefreshOptions({
      refreshInterval: updatedOptions?.refreshInterval,
      showRefreshInMenuBar: updatedOptions?.showRefreshInMenuBar,
      useStaticFilePolling: updatedOptions?.useStaticFilePolling,
    });

    if (isSuccess(response)) {
      commit('SET_REFRESH_INTERVAL', updatedOptions?.refreshInterval);
      commit('SET_SHOW_REFRESH_IN_MENU_BAR', updatedOptions?.showRefreshInMenuBar);
      commit('SET_USE_STATIC_FILE_POLLING', updatedOptions?.useStaticFilePolling);
    }

    return response;
  },
};

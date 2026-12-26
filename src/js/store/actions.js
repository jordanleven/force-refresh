import {
  deleteScheduledRefresh,
  getCronStatus,
  getScheduledRefreshes,
  markWhatsNewSeen,
  requestPostRefreshByPostID,
  requestSiteRefresh,
  scheduleRequestSiteRefresh,
  updateForceRefreshDebugMode,
  updateForceRefreshOptions,
} from '@/js/services/admin/forceRefreshAdminService.js';

/**
 * Function to check if the returned response code is a success.
 *
 * @var {int} The response.
 *
 * @return {bool} True if the returned response is a success.
 */
const isSuccess = (response) => [200, 201, 202].includes(response?.code);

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
  requestMarkWhatsNewSeen: async () => isSuccess(await markWhatsNewSeen()),
  requestRefreshPost: (_, postId) => requestPostRefreshByPostID(postId),
  requestRefreshSite: async ({ commit }) => {
    const response = await requestSiteRefresh();
    const success = isSuccess(response);

    if (success) {
      commit('SET_LAST_SITE_REFRESH', response.data?.last_site_refresh ?? null);
    }

    return success;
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

    const success = isSuccess(response);

    if (success) {
      commit('SET_REFRESH_INTERVAL', updatedOptions?.refreshInterval);
      commit('SET_SHOW_REFRESH_IN_MENU_BAR', updatedOptions?.showRefreshInMenuBar);
      commit('SET_USE_STATIC_FILE_POLLING', updatedOptions?.useStaticFilePolling);
    }

    return success;
  },
};

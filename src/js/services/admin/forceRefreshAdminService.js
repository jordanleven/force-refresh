import apiService from '../apiService.js';
import { debug } from '../loggingService.js';

// The localized data is globally declared.
// eslint-disable-next-line no-undef
const { adminEndpoints, nonce } = forceRefreshMain.localData;

const apiClient = apiService({ nonce });

export const updateForceRefreshOptions = async (data) => {
  const payload = {
    refresh_interval: data?.refreshInterval,
    show_refresh_in_admin_bar: data?.showRefreshInMenuBar,
    use_static_file_polling: data?.useStaticFilePolling,
  };

  debug('Requesting admin options update');

  return apiClient.put(adminEndpoints.options, payload);
};

export const updateForceRefreshDebugMode = async (data) => {
  debug('Requesting admin debug mode update');
  return apiClient.put(adminEndpoints.debugging, { debug: data.isDebugActive });
};

export const deleteScheduledRefresh = async (uuid) => {
  debug('Requesting delete scheduled refresh');
  return apiClient.delete(`${adminEndpoints.scheduleRefreshSite}/${uuid}`);
};

export const dismissFailedScheduledRefresh = async (timestamp) => {
  debug('Requesting to dismiss the failed scheduled refresh');
  return apiClient.delete(`${adminEndpoints.failedScheduledRefresh}/${timestamp}`);
};

export const getCronStatus = async () => apiClient.get(adminEndpoints.cronStatus);

export const getScheduledRefreshes = async () => apiClient.get(adminEndpoints.scheduleRefreshSite);

export const requestSiteRefresh = async () => {
  debug('Requesting refresh for site');
  return apiClient.post(adminEndpoints.refreshSite);
};

export const scheduleRequestSiteRefresh = async (date) => {
  debug(`Requesting scheduled refresh for site for ${date}`);
  return apiClient.post(adminEndpoints.scheduleRefreshSite, { schedule_refresh_timestamp: date });
};

export const requestPostRefreshByPostID = async (postId) => {
  debug(`Requesting refresh for post ${postId}`);
  return apiClient.post(adminEndpoints.refreshPage, { postId });
};

export const getDebugEmailData = async () => {
  debug('Fetching debug email data');
  return apiClient.get(adminEndpoints.debugEmail);
};

export const markWhatsNewSeen = async () => {
  debug('Marking What\'s New as seen');
  return apiClient.post(adminEndpoints.whatsNew);
};

export const getVisitorCheck = async () => {
  debug('Requesting the stored version for the visitor check');
  return apiClient.post(adminEndpoints.visitorCheck);
};

export const sendDebugEmail = async (data) => {
  debug('Sending debug email report');
  return apiClient.post(adminEndpoints.debugEmail, { supportTopicUrl: data?.supportTopicUrl });
};

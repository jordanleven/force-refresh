export default {
  detectedCdn: ({ network }) => network.detectedCdn,
  featureFlags: ({ featureFlags }) => featureFlags,
  isDebugActive: ({ settings }) => settings.isDebugActive,
  isFeatureEnabled: ({ featureFlags }) => (flag) => Boolean(featureFlags?.[flag]),
  lastSiteRefresh: ({ site }) => site.lastSiteRefresh,
  refreshFromAdminBar: ({ settings }) => settings.refreshFromAdminBar,
  refreshInterval: ({ settings }) => settings.refreshInterval,
  refreshOptions: ({ settings }, getters) => ({
    customRefreshIntervalMaximumInMinutes: settings.customRefreshIntervalMaximumInMinutes,
    customRefreshIntervalMinimumInMinutes: settings.customRefreshIntervalMinimumInMinutes,
    refreshInterval: getters.refreshInterval,
    showRefreshInMenuBar: getters.refreshFromAdminBar,
    useStaticFilePolling: getters.useStaticFilePolling,
  }),
  scheduledRefreshes: ({ site }) => site.scheduledRefreshes,
  siteName: ({ site }) => site.siteName,
  siteTimezone: ({ site }) => site.siteTimezone,
  troubleshootingInformation: (_, getters) => ({
    ...getters.troubleshootingInformationSettings,
    ...getters.troubleshootingInformationVersions,
  }),
  troubleshootingInformationSettings: ({ site, network, settings }) => ({
    currentSiteId: site.siteId,
    detectedCdn: network.detectedCdn,
    isMultiSite: site.isMultiSite,
    lastCronRun: site.lastCronRun,
    scheduledRefreshesCount: site.scheduledRefreshes.length,
    siteName: site.siteName,
    siteUrl: site.siteUrl,
    useStaticFilePolling: settings.useStaticFilePolling,
  }),
  troubleshootingInformationVersions: ({ site }) => ({
    versions: {
      forceRefresh: {
        required: site.versionForceRefreshRequired,
        version: site.versionForceRefreshInstalled,
      },
      php: {
        eolDate: site.versionPhpEolDate,
        required: site.versionPhpRequired,
        version: site.versionPhpInstalled,
      },
      wordPress: {
        eolDate: site.versionWordPressEolDate,
        required: site.versionWordPressRequired,
        version: site.versionWordPressInstalled,
      },
    },
  }),
  useStaticFilePolling: ({ settings }) => settings.useStaticFilePolling,
  whatsNewLastSeenVersion: ({ site }) => site.whatsNewLastSeenVersion,
  wordPressNonce: ({ nonce }) => nonce,
};

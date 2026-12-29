import { mount, shallowMount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../test/helpers/vue.js';
import createStore from '../js/store/index.js';
import LayoutAdminMain from './LayoutAdminMain.vue';

jest.mock('../js/services/admin/forceRefreshAdminService.js', () => ({
  markWhatsNewSeen: jest.fn().mockResolvedValue({
    code: 201,
  }),
  requestSiteRefresh: jest.fn(),
}));
describe('keeps the scheduler open after a failed save and shows the error inside it', () => {
  let context;
  beforeEach(async () => {
    context = {
      $t: (key) => key,
      notificationMessageSetError: jest.fn(),
      notificationMessageSetSuccess: jest.fn(),
      requestScheduledRefresh: jest.fn().mockResolvedValue(false),
      requestScheduledRefreshes: jest.fn(),
      scheduleRefreshError: null,
      scheduleRefreshPageActive: true,
      scheduleRefreshSubmitting: false,
    };
    await LayoutAdminMain.methods.refreshWasScheduled.call(context, new Date('2026-12-20T15:30:00Z'));
  });

  it('keeps the scheduler open', async () => {
    expect(context.scheduleRefreshPageActive).toBe(true);
  });

  it('shows the save error inside the scheduler', async () => {
    expect(context.scheduleRefreshError).toBe('ADMIN_NOTIFICATIONS.SCHEDULED_REFRESH_FAILURE');
  });

  it('clears the submitting state', async () => {
    expect(context.scheduleRefreshSubmitting).toBe(false);
  });

  it('avoids an external error notification', async () => {
    expect(context.notificationMessageSetError).not.toHaveBeenCalled();
  });
});
describe('when the scheduler is closed while a refresh is saving', () => {
  const save = async (requestScheduledRefresh, whileSaving, overrides = {}) => {
    const context = {
      $t: (key) => key,
      notificationMessageSetError: jest.fn(),
      notificationMessageSetSuccess: jest.fn(),
      requestScheduledRefresh,
      requestScheduledRefreshes: () => Promise.resolve(true),
      scheduleRefreshError: null,
      scheduleRefreshPageActive: true,
      scheduleRefreshSubmitting: false,
      scheduleRefreshVisit: 1,
      ...overrides,
    };
    const saving = LayoutAdminMain.methods.refreshWasScheduled.call(context, new Date('2026-12-20T15:30:00Z'));
    whileSaving(context);
    await saving;
    return context;
  };
  const close = (context) => Object.assign(context, { scheduleRefreshPageActive: false });
  const reopen = (context) => { close(context); LayoutAdminMain.methods.scheduleRefresh.call(context); };

  it.each([
    ['is rejected', () => Promise.resolve(false)],
    ['throws', () => Promise.reject(new Error('offline'))],
  ])('reports a save that %s on the page', async (_, requestScheduledRefresh) => {
    const context = await save(requestScheduledRefresh, close);
    expect(context.notificationMessageSetError).toHaveBeenCalledWith('ADMIN_NOTIFICATIONS.SCHEDULED_REFRESH_FAILURE');
  });

  it('keeps an earlier failure out of a reopened scheduler', async () => {
    const context = await save(() => Promise.resolve(false), reopen);
    expect(context.scheduleRefreshError).toBeNull();
    expect(context.notificationMessageSetError).toHaveBeenCalledTimes(1);
  });

  it('leaves a reopened scheduler open when the earlier save succeeds', async () => {
    const context = await save(() => Promise.resolve(true), reopen);
    expect(context.scheduleRefreshPageActive).toBe(true);
    expect(context.notificationMessageSetSuccess).toHaveBeenCalledTimes(1);
  });

  it('still reports success when only reloading the list fails', async () => {
    const context = await save(() => Promise.resolve(true), () => {}, {
      requestScheduledRefreshes: () => Promise.reject(new Error('bad answer')),
    });
    expect(context.notificationMessageSetError).not.toHaveBeenCalled();
    expect(context.scheduleRefreshPageActive).toBe(false);
  });
});
it('ignores a second schedule submission while the first is saving', async () => {
  const context = {
    requestScheduledRefresh: jest.fn(),
    scheduleRefreshSubmitting: true,
  };
  await LayoutAdminMain.methods.refreshWasScheduled.call(context, new Date('2026-12-20T15:30:00Z'));
  expect(context.requestScheduledRefresh).not.toHaveBeenCalled();
});
describe('opens full history from Release Notes', () => {
  let store;
  let wrapper;
  beforeEach(() => {
    store = createStore({
      featureFlags: {},
      refreshOptions: {},
      scheduledRefreshes: [],
      versions: {
        forceRefresh: {
          version: '3.2.1',
        },
        php: {},
        wordPress: {},
      },
      whatsNewLastSeenVersion: '3.2.1',
    });
    wrapper = shallowMount(LayoutAdminMain, {
      global: buildVueTestGlobals({
        plugins: [store],
      }),
      props: {
        releaseNotes: {},
      },
    });
  });
  afterEach(() => {
    wrapper.unmount();
    window.history.replaceState({}, '', window.location.pathname);
  });

  it('starts with history closed', async () => {
    expect(wrapper.findComponent({
      name: 'AdminReleaseNotes',
    }).attributes('is-open')).toBe('false');
  });

  it('opens history after the Release Notes event', async () => {
    wrapper.findComponent({
      name: 'AdminMain',
    }).vm.$emit('release-notes-page-clicked');
    await wrapper.vm.$nextTick();
    const modal = wrapper.findComponent({
      name: 'AdminReleaseNotes',
    });
    expect(modal.attributes('is-open')).toBe('true');
  });

  it('shows the full history after the Release Notes event', async () => {
    wrapper.findComponent({
      name: 'AdminMain',
    }).vm.$emit('release-notes-page-clicked');
    await wrapper.vm.$nextTick();
    const modal = wrapper.findComponent({
      name: 'AdminReleaseNotes',
    });
    expect(modal.props('historyOnly')).toBe(true);
  });
});
describe('What’s New', () => {
  const originalNodeEnv = process.env.NODE_ENV;
  afterEach(() => {
    process.env.NODE_ENV = originalNodeEnv;
  });
  const releaseNotes = {
    '3.2.0': {
      notes: [{
        sectionHeader: 'New Features',
        sectionNotes: ['Scheduling. Plan refreshes ahead.'],
      }],
    },
    '3.3.0': {
      notes: [{
        sectionHeader: 'New Features',
        sectionNotes: ['Redesigned admin. A cleaner page.'],
      }],
    },
  };
  const mountLayout = (whatsNewLastSeenVersion, version = '3.3.0', layoutReleaseNotes = releaseNotes) => {
    const store = createStore({
      featureFlags: {},
      refreshOptions: {},
      scheduledRefreshes: [],
      versions: {
        forceRefresh: {
          version,
        },
        php: {},
        wordPress: {},
      },
      whatsNewLastSeenVersion,
    });
    jest.spyOn(store, 'dispatch');
    const wrapper = shallowMount(LayoutAdminMain, {
      global: buildVueTestGlobals({
        plugins: [store],
      }),
      props: {
        releaseNotes: layoutReleaseNotes,
      },
    });
    return {
      store,
      wrapper,
    };
  };
  describe('opens once after a minor update and marks it seen for the user', () => {
    let store;
    let wrapper;
    let modal;
    beforeEach(async () => {
      ({
        store,
        wrapper,
      } = mountLayout('3.1.4'));
      await wrapper.vm.$nextTick();
      modal = wrapper.findComponent({
        name: 'AdminReleaseNotes',
      });
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('opens the announcement', async () => {
      expect(modal.attributes('is-open')).toBe('true');
    });

    it('shows highlights rather than full history', async () => {
      expect(modal.props('historyOnly')).toBe(false);
    });

    it('includes features from unseen minor versions', async () => {
      expect(modal.props('whatsNewFeatures').map(({
        versionNumber,
      }) => versionNumber)).toEqual(['3.3.0', '3.2.0']);
    });

    it('marks the announcement seen', async () => {
      expect(store.dispatch).toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    });
  });
  describe('stays closed when the user has already seen this minor version', () => {
    let store;
    let wrapper;
    beforeEach(() => {
      ({
        store,
        wrapper,
      } = mountLayout('3.3.0', '3.3.2'));
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('keeps the announcement closed', () => {
      expect(wrapper.findComponent({
        name: 'AdminReleaseNotes',
      }).attributes('is-open')).toBe('false');
    });

    it('does not mark an already seen minor version again', () => {
      expect(store.dispatch).not.toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    });
  });
  describe('waits for another visit when release notes are unavailable', () => {
    let store;
    let wrapper;
    beforeEach(() => {
      ({
        store,
        wrapper,
      } = mountLayout('3.1.4', '3.3.0', null));
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('keeps the announcement closed', () => {
      expect(wrapper.findComponent({
        name: 'AdminReleaseNotes',
      }).attributes('is-open')).toBe('false');
    });

    it('does not mark the announcement seen', () => {
      expect(store.dispatch).not.toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    });
  });
  describe('quietly marks a release without new features as seen', () => {
    let store;
    let wrapper;
    beforeEach(() => {
      ({
        store,
        wrapper,
      } = mountLayout('3.1.4', '3.3.0', {}));
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('keeps the announcement closed', () => {
      expect(wrapper.findComponent({
        name: 'AdminReleaseNotes',
      }).attributes('is-open')).toBe('false');
    });

    it('marks the announcement seen', () => {
      expect(store.dispatch).toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    });
  });
  describe('reopens the latest What’s New from Settings', () => {
    let store;
    let wrapper;
    let modal;
    beforeEach(async () => {
      ({
        store,
        wrapper,
      } = mountLayout('3.3.0'));
      wrapper.findComponent({
        name: 'AdminMain',
      }).vm.$emit('whats-new-page-clicked');
      await wrapper.vm.$nextTick();
      modal = wrapper.findComponent({
        name: 'AdminReleaseNotes',
      });
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('opens the dialog', () => {
      expect(modal.attributes('is-open')).toBe('true');
    });

    it('shows highlights rather than full history', () => {
      expect(modal.props('historyOnly')).toBe(false);
    });

    it('shows only the installed minor version’s features', () => {
      expect(modal.props('whatsNewFeatures').map(({
        versionNumber,
      }) => versionNumber)).toEqual(['3.3.0']);
    });

    it('leaves the seen state unchanged', () => {
      expect(store.dispatch).not.toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    });
  });
  it.each(['development', 'production'])('marks the announcement seen in %s builds', (environment) => {
    process.env.NODE_ENV = environment;
    const { store, wrapper } = mountLayout('3.2.0');
    expect(store.dispatch).toHaveBeenCalledWith('requestMarkWhatsNewSeen');
    wrapper.unmount();
  });
  describe('previews the upcoming release from Settings in development builds', () => {
    let wrapper;
    beforeEach(async () => {
      process.env.NODE_ENV = 'development';
      ({
        wrapper,
      } = mountLayout('3.3.0', '3.2.1'));
      wrapper.findComponent({
        name: 'AdminMain',
      }).vm.$emit('whats-new-page-clicked');
      await wrapper.vm.$nextTick();
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('shows the newest version in the release notes', () => {
      expect(wrapper.findComponent({
        name: 'AdminReleaseNotes',
      }).props('whatsNewFeatures').map(({
        versionNumber,
      }) => versionNumber)).toEqual(['3.3.0']);
    });
  });
  it('shows the installed minor version from Settings in production builds', async () => {
    process.env.NODE_ENV = 'production';
    const { wrapper } = mountLayout('3.3.0', '3.2.1');
    wrapper.findComponent({
      name: 'AdminMain',
    }).vm.$emit('whats-new-page-clicked');
    await wrapper.vm.$nextTick();
    expect(wrapper.findComponent({
      name: 'AdminReleaseNotes',
    }).props('whatsNewFeatures').map(({
      versionNumber,
    }) => versionNumber)).toEqual(['3.2.0']);
    wrapper.unmount();
  });
  it('offers What’s New in Settings when a release has features', () => {
    const { wrapper } = mountLayout('3.3.0');
    expect(wrapper.findComponent({
      name: 'AdminMain',
    }).props('hasWhatsNew')).toBe(true);
    wrapper.unmount();
  });
  it('hides What’s New in Settings when no release has features', () => {
    const { wrapper } = mountLayout('3.3.0', '3.3.0', {});
    expect(wrapper.findComponent({
      name: 'AdminMain',
    }).props('hasWhatsNew')).toBe(false);
    wrapper.unmount();
  });
  describe('switches to the full history from the What’s New link', () => {
    let wrapper;
    let modal;
    beforeEach(async () => {
      ({
        wrapper,
      } = mountLayout('3.2.0'));
      modal = wrapper.findComponent({
        name: 'AdminReleaseNotes',
      });
      modal.vm.$emit('view-release-history');
      await wrapper.vm.$nextTick();
    });
    afterEach(() => {
      wrapper.unmount();
    });

    it('shows full history', async () => {
      expect(modal.props('historyOnly')).toBe(true);
    });

    it('keeps the dialog open', async () => {
      expect(modal.attributes('is-open')).toBe('true');
    });
  });
});
describe('returns to the selected Settings tab after exiting Troubleshooting', () => {
  let store;
  let wrapper;
  beforeEach(async () => {
    store = createStore({
      featureFlags: {},
      refreshOptions: {},
      scheduledRefreshes: [],
      versions: {
        forceRefresh: {
          version: '3.2.1',
        },
        php: {},
        wordPress: {},
      },
    });
    wrapper = mount(LayoutAdminMain, {
      global: buildVueTestGlobals({
        plugins: [store],
        stubs: {
          AdminHeaderBadge: true,
          AdminMainOptions: {
            emits: ['troubleshooting-page-clicked'],
            template: '<button data-test="enter-troubleshooting" @click="$emit(\'troubleshooting-page-clicked\')">Troubleshooting</button>',
          },
          AdminMainRefresh: true,
          AdminTroubleshooting: {
            emits: ['exit-troubleshooting'],
            template: '<button data-test="exit-troubleshooting" @click="$emit(\'exit-troubleshooting\')">Back</button>',
          },
        },
      }),
      props: {
        releaseNotes: {},
      },
    });
    await wrapper.find('#force-refresh-tab-settings').trigger('click');
    await wrapper.find('[data-test="enter-troubleshooting"]').trigger('click');
  });
  afterEach(() => {
    wrapper.unmount();
    window.history.replaceState({}, '', window.location.pathname);
  });

  it('hides tabs while troubleshooting is active', async () => {
    expect(wrapper.find('#force-refresh-tab-settings').exists()).toBe(false);
  });

  it('selects Settings when troubleshooting closes', async () => {
    await wrapper.find('[data-test="exit-troubleshooting"]').trigger('click');
    expect(wrapper.find('#force-refresh-tab-settings').attributes('aria-selected')).toBe('true');
  });

  it('leaves Refresh unselected when troubleshooting closes', async () => {
    await wrapper.find('[data-test="exit-troubleshooting"]').trigger('click');
    expect(wrapper.find('#force-refresh-tab-refresh').attributes('aria-selected')).toBe('false');
  });
});
describe('restores Settings after reload and keeps successful settings saves on that tab', () => {
  let store;
  let wrapper;
  beforeEach(() => {
    store = createStore({
      featureFlags: {},
      refreshOptions: {
        showRefreshInMenuBar: true,
      },
      scheduledRefreshes: [],
      versions: {
        forceRefresh: {
          version: '3.2.1',
        },
        php: {},
        wordPress: {},
      },
    });
    window.history.replaceState({}, '', '#settings');
    wrapper = shallowMount(LayoutAdminMain, {
      global: buildVueTestGlobals({
        plugins: [store],
      }),
      props: {
        releaseNotes: {},
      },
    });
  });
  afterEach(() => {
    wrapper.unmount();
    window.history.replaceState({}, '', window.location.pathname);
  });

  it('restores Settings after reload', async () => {
    expect(wrapper.findComponent({
      name: 'AdminMain',
    }).props('initialTab')).toBe('settings');
  });

  it('keeps Settings selected after saving', async () => {
    jest.spyOn(wrapper.vm, 'updateForceRefreshSettings').mockResolvedValue({ code: 201 });
    await wrapper.vm.updateOptions({
      showRefreshInMenuBar: true,
    });
    expect(wrapper.vm.mainActiveTab).toBe('settings');
  });

  it('keeps the Settings URL after saving', async () => {
    jest.spyOn(wrapper.vm, 'updateForceRefreshSettings').mockResolvedValue({ code: 201 });
    await wrapper.vm.updateOptions({
      showRefreshInMenuBar: true,
    });
    expect(window.location.hash).toBe('#settings');
  });

  it('leaves the URL of a tab opened while saving alone', async () => {
    jest.spyOn(wrapper.vm, 'updateForceRefreshSettings').mockResolvedValue({ code: 201 });
    const saving = wrapper.vm.updateOptions({ showRefreshInMenuBar: true });
    wrapper.vm.mainTabWasChanged('refresh');
    await saving;
    expect(window.location.hash).toBe('');
  });
});

describe('the error when WordPress cannot update the static file', () => {
  const call = async (method, response, options = {}) => {
    const context = {
      $t: (key) => key,
      isMenuBarOutdated: false,
      isRefreshing: false,
      notificationMessageClear: jest.fn(),
      notificationMessageSet: jest.fn(),
      notificationMessageSetError: jest.fn(),
      notificationMessageSetSuccess: jest.fn(),
      requestRefreshSite: jest.fn().mockResolvedValue(response),
      requestedRefreshCount: 0,
      updateForceRefreshSettings: jest.fn().mockResolvedValue(response),
    };
    await LayoutAdminMain.methods[method].call(context, options);
    return context;
  };
  const staticFileError = { code: 500, data: { code: 'static_file_not_updated' } };

  it.each([
    ['refreshSite', staticFileError, 'REFRESH_STATIC_FILE_FAILURE'],
    ['refreshSite', { code: 500 }, 'SITE_REFRESHED_FAILURE'],
    ['refreshSite', undefined, 'SITE_REFRESHED_FAILURE'],
    ['updateOptions', staticFileError, 'SITE_SETTINGS_STATIC_FILE_FAILURE'],
    ['updateOptions', { code: 500 }, 'SITE_SETTINGS_UPDATED_FAILURE'],
  ])('%s with the response %j shows %s', async (method, response, message) => {
    const context = await call(method, response);
    expect(context.notificationMessageSetError.mock.calls).toEqual([[`ADMIN_NOTIFICATIONS.${message}`]]);
    expect(context.requestedRefreshCount).toBe(0);
  });

  it('is a warning when the settings were saved', async () => {
    const context = await call('updateOptions', { ...staticFileError, code: 201 });
    expect(context.notificationMessageSet.mock.calls).toEqual([
      ['ADMIN_NOTIFICATIONS.SITE_SETTINGS_STATIC_FILE_WARNING', 'warning'],
    ]);
    expect(context.notificationMessageSetSuccess).not.toHaveBeenCalled();
  });

  it('is a warning when the old static file stays behind', async () => {
    const context = await call('updateOptions', { code: 201, data: { code: 'static_file_not_removed' } });
    expect(context.notificationMessageSet.mock.calls).toEqual([
      ['ADMIN_NOTIFICATIONS.SITE_SETTINGS_STATIC_FILE_NOT_REMOVED', 'warning'],
    ]);
    expect(context.notificationMessageSetSuccess).not.toHaveBeenCalled();
  });

  it('keeps a changed menu bar option for the next save, since the warning skips the reload', async () => {
    const context = await call('updateOptions', { ...staticFileError, code: 201 }, { showRefreshInMenuBar: true });
    expect(context.isMenuBarOutdated).toBe(true);
  });

  it('is not shown after a refresh that worked', async () => {
    const context = await call('refreshSite', { code: 201 });
    expect(context.notificationMessageSetError).not.toHaveBeenCalled();
    expect(context.requestedRefreshCount).toBe(1);
  });
});

describe('a scheduled refresh that failed', () => {
  const mountWith = (failedScheduledRefresh) => shallowMount(LayoutAdminMain, {
    global: buildVueTestGlobals({
      mocks: { $t: (key, values) => (values ? `${key} ${Object.values(values).join(' ')}` : key) },
      plugins: [createStore({
        failedScheduledRefresh,
        featureFlags: {},
        refreshOptions: {},
        scheduledRefreshes: [],
        siteTimezone: 'America/New_York',
        versions: { forceRefresh: { version: '3.2.1' }, php: {}, wordPress: {} },
      })],
    }),
    props: { releaseNotes: {} },
  });
  const timestamp = Date.parse('2026-12-28T20:00:00Z') / 1000;
  const findNotice = (wrapper) => wrapper.find('[data-test="failed-scheduled-refresh"]');

  it.each([
    ['refresh_not_saved', 'SCHEDULED_REFRESH_NOT_SAVED'],
    ['static_file_not_updated', 'SCHEDULED_REFRESH_STATIC_FILE_FAILURE'],
  ])('with the code %s shows %s and when, in the site\'s time zone', (code, message) => {
    const wrapper = mountWith({ code, timestamp });
    expect(findNotice(wrapper).attributes()).toMatchObject({
      message: `ADMIN_NOTIFICATIONS.${message} December 28, 2026 3:00 PM Eastern Time`,
      type: 'error',
    });
    wrapper.unmount();
  });

  it('shows nothing when none failed', () => {
    const wrapper = mountWith(null);
    expect(findNotice(wrapper).exists()).toBe(false);
    wrapper.unmount();
  });

  it.each([[true, 0], [false, 1]])('dismissing it with the result %s shows %i errors', async (success, errors) => {
    const context = {
      $t: (key) => key,
      failedScheduledRefresh: { timestamp },
      notificationMessageSetError: jest.fn(),
      requestDismissFailedScheduledRefresh: jest.fn().mockResolvedValue(success),
    };
    await LayoutAdminMain.methods.dismissFailedScheduledRefresh.call(context);
    expect(context.requestDismissFailedScheduledRefresh).toHaveBeenCalledWith(timestamp);
    expect(context.notificationMessageSetError).toHaveBeenCalledTimes(errors);
  });

  it('is asked for again after saving settings, which can solve it', async () => {
    const wrapper = mountWith({ code: 'static_file_not_updated', timestamp });
    jest.spyOn(wrapper.vm, 'updateForceRefreshSettings').mockResolvedValue({ code: 201 });
    const request = jest.spyOn(wrapper.vm, 'requestScheduledRefreshes').mockResolvedValue(true);
    await wrapper.vm.updateOptions({});
    expect(request).toHaveBeenCalledTimes(1);
    wrapper.unmount();
  });
});

describe('after a save that reloads the page', () => {
  const mountAt = (url) => {
    window.history.replaceState({}, '', url);
    return shallowMount(LayoutAdminMain, {
      global: buildVueTestGlobals({
        plugins: [createStore({
          featureFlags: {},
          refreshOptions: {},
          scheduledRefreshes: [],
          versions: { forceRefresh: { version: '3.2.1' }, php: {}, wordPress: {} },
        })],
      }),
      props: { releaseNotes: {} },
    });
  };
  const savedUrl = '/wp-admin/tools.php?page=force_refresh&optionsUpdated#settings';
  let wrapper;
  afterEach(() => {
    wrapper.unmount();
    window.history.replaceState({}, '', '/');
  });

  it('confirms the save', () => {
    wrapper = mountAt(savedUrl);
    expect(wrapper.vm.notificationMessage.message).toBe('ADMIN_NOTIFICATIONS.SITE_SETTINGS_UPDATED_SUCCESS');
  });

  it('removes only its own marker from the URL', () => {
    wrapper = mountAt(savedUrl);
    const { hash, pathname, search } = window.location;
    expect(pathname + search + hash).toBe('/wp-admin/tools.php?page=force_refresh#settings');
  });

  it('stays quiet on the next reload', () => {
    mountAt(savedUrl).unmount();
    wrapper = mountAt(window.location.href);
    expect(wrapper.vm.isAdminNotificationSet).toBe(false);
  });
});

describe('when a scheduled refresh leaves the list', () => {
  const ranAt = 1777862400;
  const sync = async ({ lastSiteRefresh, listed = [], now = ranAt }) => {
    jest.useFakeTimers({ now: now * 1000 });
    const context = {
      lastSiteRefresh: null,
      requestScheduledRefreshes: jest.fn(async () => {
        Object.assign(context, { lastSiteRefresh, scheduledRefreshes: listed });
      }),
      scheduledRefreshes: [{ id: 'first', timestamp: ranAt }],
    };
    await LayoutAdminMain.methods.syncScheduledRefreshes.call(context);
    jest.runAllTimers();
    return context.requestScheduledRefreshes;
  };
  afterEach(() => jest.useRealTimers());

  it.each([null, ranAt - 60])('asks once more when its time is not recorded yet (%s)', async (lastSiteRefresh) => {
    expect(await sync({ lastSiteRefresh })).toHaveBeenCalledTimes(2);
  });

  it.each([
    ['its time has arrived', { lastSiteRefresh: ranAt }],
    ['it is still listed', { lastSiteRefresh: null, listed: [{ id: 'first', timestamp: ranAt }] }],
    ['it was removed before it was due', { lastSiteRefresh: null, now: ranAt - 60 }],
  ])('does not ask again when %s', async (_, options) => {
    expect(await sync(options)).toHaveBeenCalledTimes(1);
  });
});

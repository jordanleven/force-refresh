import { flushPromises, shallowMount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../test/helpers/vue.js';
import AdminFooterNotification from '../components/AdminFooterNotification/AdminFooterNotification.vue';
import { requestSiteRefresh } from '../js/services/admin/forceRefreshAdminService.js';
import createStore from '../js/store/index.js';
import LayoutAdminBar from './LayoutAdminBar.vue';

jest.mock('../js/services/admin/forceRefreshAdminService.js', () => ({
  requestSiteRefresh: jest.fn(),
}));

describe('the notice after a refresh from the admin bar', () => {
  it.each([
    [{ code: 201 }, 'ADMIN_NOTIFICATIONS.SITE_REFRESHED_SUCCESS'],
    [{ code: 500 }, 'ADMIN_NOTIFICATIONS.SITE_REFRESHED_FAILURE'],
    [{ code: 500, data: { code: 'static_file_not_updated' } }, 'ADMIN_NOTIFICATIONS.REFRESH_STATIC_FILE_FAILURE'],
    [undefined, 'ADMIN_NOTIFICATIONS.SITE_REFRESHED_FAILURE'],
  ])('for the response %j says %s', async (response, message) => {
    requestSiteRefresh.mockResolvedValue(response);
    const wrapper = shallowMount(LayoutAdminBar, {
      global: buildVueTestGlobals({
        mocks: { $t: (key) => key },
        plugins: [createStore({
          refreshOptions: { refreshInterval: 120, showRefreshInMenuBar: true },
          versions: { forceRefresh: {}, php: {}, wordPress: {} },
        })],
        stubs: { Teleport: true },
      }),
      props: { targetNotificationContainer: '#notices' },
    });

    await wrapper.find('[data-test="btn-admin-bar-refresh"]').trigger('click');
    await flushPromises();

    expect(wrapper.findComponent(AdminFooterNotification).props('message')).toBe(message);
  });
});

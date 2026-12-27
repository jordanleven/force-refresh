import { flushPromises, shallowMount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../test/helpers/vue.js';
import AdminNotification from '../components/AdminNotification/AdminNotification.vue';
import { requestPostRefreshByPostID } from '../js/services/admin/forceRefreshAdminService.js';
import createStore from '../js/store/index.js';
import LayoutAdminMetaBox from './LayoutAdminMetaBox.vue';

jest.mock('../js/services/admin/forceRefreshAdminService.js', () => ({
  requestPostRefreshByPostID: jest.fn(),
}));

describe('the notice after a page refresh', () => {
  it.each([
    [{ code: 201 }, 'success', 'ADMIN_NOTIFICATIONS.PAGE_REFRESHED_SUCCESS'],
    [{ code: 500 }, 'error', 'ADMIN_NOTIFICATIONS.PAGE_REFRESHED_FAILURE'],
    [{ code: 500, data: { code: 'static_file_not_updated' } }, 'error', 'ADMIN_NOTIFICATIONS.REFRESH_STATIC_FILE_FAILURE'],
    [undefined, 'error', 'ADMIN_NOTIFICATIONS.PAGE_REFRESHED_FAILURE'],
  ])('for the response %j is of type %s', async (response, type, message) => {
    requestPostRefreshByPostID.mockResolvedValue(response);
    const wrapper = shallowMount(LayoutAdminMetaBox, {
      global: buildVueTestGlobals({
        mocks: { $t: (key) => key },
        plugins: [createStore({
          refreshOptions: { refreshInterval: 120 },
          versions: { forceRefresh: {}, php: {}, wordPress: {} },
        })],
      }),
      props: { postId: 42, postName: 'Example', postType: 'page' },
    });

    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(wrapper.findComponent(AdminNotification).props()).toMatchObject({ message, type });
  });
});

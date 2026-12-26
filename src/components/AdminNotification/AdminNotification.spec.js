import { mount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../../test/helpers/vue.js';
import AdminNotification from './AdminNotification.vue';

it.each([
  ['error', 'alert'],
  ['success', 'status'],
])('announces an %s notice as %s', async (type, role) => {
  const wrapper = mount(AdminNotification, { global: buildVueTestGlobals(), props: { message: 'Message', type } });
  await wrapper.setData({ notificationIsActive: true });
  expect(wrapper.find('.notice').attributes('role')).toBe(role);
});

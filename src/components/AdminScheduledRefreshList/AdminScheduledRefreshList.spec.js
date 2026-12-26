import { enableAutoUnmount, mount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../../test/helpers/vue.js';
import AdminScheduledRefreshList from './AdminScheduledRefreshList.vue';

enableAutoUnmount(afterEach);

// Same-day times, which are grouped by date once there are at least five.
const createRefreshes = (ids) => {
  const tomorrowAtNoon = new Date();
  tomorrowAtNoon.setDate(tomorrowAtNoon.getDate() + 1);
  tomorrowAtNoon.setHours(12, 0, 0, 0);
  return ids.map((id, index) => ({ id, timestamp: tomorrowAtNoon.getTime() / 1000 + index * 300 }));
};

const mountList = (scheduledRefreshes) => mount(AdminScheduledRefreshList, {
  attachTo: document.body,
  global: buildVueTestGlobals(),
  props: { scheduledRefreshes },
});

const focusDelete = (wrapper, id) => wrapper.find(`[data-test="btn-delete-scheduled-refresh-${id}"]`).element.focus();

const removeRefresh = async (wrapper, idToRemove) => {
  await wrapper.setProps({ scheduledRefreshes: wrapper.props('scheduledRefreshes').filter(({ id }) => id !== idToRemove) });
  await wrapper.vm.$nextTick();
};

describe.each([
  ['flat list', ['a', 'b', 'c'], false, false],
  ['grouped list', ['a', 'b', 'c', 'd', 'e', 'f'], true, true],
  ['grouped list that becomes flat', ['a', 'b', 'c', 'd', 'e'], true, false],
])('focus after deleting from a %s', (_, ids, isGroupedBefore, isGroupedAfter) => {
  const isGrouped = (wrapper) => wrapper.find('.scheduled-refreshes__group').exists();
  const getButtonIds = (wrapper) => wrapper.findAll('.button-link-delete')
    .map(({ element }) => element.dataset.test);

  it('moves to the next refresh', async () => {
    const wrapper = mountList(createRefreshes(ids));
    expect(isGrouped(wrapper)).toBe(isGroupedBefore);
    const [first, second] = getButtonIds(wrapper);
    const firstId = first.replace('btn-delete-scheduled-refresh-', '');
    focusDelete(wrapper, firstId);
    await removeRefresh(wrapper, firstId);
    expect(isGrouped(wrapper)).toBe(isGroupedAfter);
    expect(document.activeElement.dataset.test).toBe(second);
  });

  it('moves to the previous refresh when the last one is deleted', async () => {
    const wrapper = mountList(createRefreshes(ids));
    const [previous, last] = getButtonIds(wrapper).slice(-2);
    const lastId = last.replace('btn-delete-scheduled-refresh-', '');
    focusDelete(wrapper, lastId);
    await removeRefresh(wrapper, lastId);
    expect(document.activeElement.dataset.test).toBe(previous);
  });
});

it('reports when the only refresh is removed while focused', async () => {
  const wrapper = mountList(createRefreshes(['a']));
  focusDelete(wrapper, 'a');
  await removeRefresh(wrapper, 'a');
  expect(wrapper.emitted('focused-refresh-removed')).toHaveLength(1);
});

it.each([
  ['a flat list', ['a', 'b', 'c']],
  ['a grouped list that becomes flat', ['a', 'b', 'c', 'd', 'e']],
])('stays on the same refresh when another is removed from %s', async (_, ids) => {
  const wrapper = mountList(createRefreshes(ids));
  focusDelete(wrapper, 'c');
  await removeRefresh(wrapper, 'a');
  expect(document.activeElement.dataset.test).toBe('btn-delete-scheduled-refresh-c');
});

it('does not take focus when it is outside the list', async () => {
  const wrapper = mountList(createRefreshes(['a']));
  await removeRefresh(wrapper, 'a');
  expect(document.activeElement).toBe(document.body);
  expect(wrapper.emitted('focused-refresh-removed')).toBeUndefined();
});

import { enableAutoUnmount, mount, shallowMount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../../test/helpers/vue.js';
import AdminMainRefresh from './AdminMainRefresh.vue';

enableAutoUnmount(afterEach);

it('marks refresh as disabled while a request is in flight', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { isRefreshing: true, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const button = wrapper.find('[data-test="btn-force-refresh"]');
  expect(button.attributes('aria-disabled')).toBe('true');
});

it('keeps focus on the refresh button during and after a request', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    attachTo: document.body,
    global: buildVueTestGlobals(),
    props: { scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const { element } = wrapper.find('[data-test="btn-force-refresh"]');
  element.focus();
  await wrapper.setProps({ isRefreshing: true });
  // jsdom keeps focus on a disabled button but browsers drop it, so check both.
  expect(element.disabled).toBe(false);
  expect(document.activeElement).toBe(element);
  await wrapper.setProps({ isRefreshing: false });
  expect(document.activeElement).toBe(element);
});

it.each([
  ['the schedule button', true, 'btn-schedule-refresh'],
  ['the refresh button when scheduling is off', false, 'btn-force-refresh'],
])('moves focus to %s after the last scheduled refresh is deleted', async (_, isScheduledRefreshEnabled, target) => {
  const wrapper = mount(AdminMainRefresh, {
    attachTo: document.body,
    global: buildVueTestGlobals({ stubs: { Icon: true } }),
    props: {
      isScheduledRefreshEnabled,
      scheduledRefreshes: [{ id: 'only', timestamp: Math.floor(Date.now() / 1000) + 86400 }],
      siteName: 'Test Site',
    },
  });
  wrapper.find('[data-test="btn-delete-scheduled-refresh-only"]').element.focus();
  await wrapper.setProps({ scheduledRefreshes: [] });
  await wrapper.vm.$nextTick();
  expect(document.activeElement.dataset.test).toBe(target);
});

it('marks the refresh button busy during a request', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { isRefreshing: true, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const button = wrapper.find('[data-test="btn-force-refresh"]');
  expect(button.attributes('aria-busy')).toBe('true');
});

it('ignores duplicate refresh requests', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { isRefreshing: true, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  wrapper.vm.refreshButtonClicked();
  expect(wrapper.emitted('refresh-requested')).toBeUndefined();
});

it('allows refreshing after a request finishes', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { isRefreshing: true, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const button = wrapper.find('[data-test="btn-force-refresh"]');
  wrapper.vm.refreshButtonClicked();
  await wrapper.setProps({ isRefreshing: false });
  await button.trigger('click');
  expect(wrapper.emitted('refresh-requested')).toHaveLength(1);
});

it('hides success for a previously recorded refresh', async () => {
  jest.useFakeTimers();
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { lastSiteRefresh: 1792317600, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  try {
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(false);
  } finally {
    wrapper.unmount();
    jest.useRealTimers();
  }
});

it('hides success while refreshing', async () => {
  jest.useFakeTimers();
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { lastSiteRefresh: 1792317600, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  try {
    await wrapper.setProps({ isRefreshing: true });
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(false);
  } finally {
    wrapper.unmount();
    jest.useRealTimers();
  }
});

it('hides success when a request finishes without an accepted refresh', async () => {
  jest.useFakeTimers();
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { lastSiteRefresh: 1792317600, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  try {
    await wrapper.setProps({ isRefreshing: true });
    await wrapper.setProps({ isRefreshing: false });
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(false);
  } finally {
    wrapper.unmount();
    jest.useRealTimers();
  }
});

it('shows success when a refresh is accepted', async () => {
  jest.useFakeTimers();
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { lastSiteRefresh: 1792317600, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  try {
    await wrapper.setProps({ isRefreshing: true });
    await wrapper.setProps({ isRefreshing: false });
    await wrapper.setProps({ requestedRefreshCount: 1 });
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(true);
  } finally {
    wrapper.unmount();
    jest.useRealTimers();
  }
});

it('clears the success message after its timeout', async () => {
  jest.useFakeTimers();
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { lastSiteRefresh: 1792317600, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  try {
    await wrapper.setProps({ isRefreshing: true });
    await wrapper.setProps({ isRefreshing: false });
    await wrapper.setProps({ requestedRefreshCount: 1 });
    jest.advanceTimersByTime(3200);
    await wrapper.vm.$nextTick();
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(false);
  } finally {
    wrapper.unmount();
    jest.useRealTimers();
  }
});

describe('when another refresh starts while the success message is still showing', () => {
  let wrapper;
  const isSuccessShown = () => wrapper.find('.refresh-hero__success').exists();
  beforeEach(async () => {
    jest.useFakeTimers();
    wrapper = shallowMount(AdminMainRefresh, {
      global: buildVueTestGlobals(),
      props: { refreshInterval: 30, scheduledRefreshes: [], siteName: 'Test Site' },
    });
    await wrapper.setProps({ requestedRefreshCount: 1 });
    jest.advanceTimersByTime(2000);
    await wrapper.setProps({ isRefreshing: true });
  });
  afterEach(() => {
    wrapper.unmount();
    jest.useRealTimers();
  });

  it('leaves no success message when that refresh fails', async () => {
    await wrapper.setProps({ isRefreshing: false });
    expect(isSuccessShown()).toBe(false);
    expect(wrapper.find('[data-test="refresh-hero-description"]').text()).toBe('REDESIGN.REFRESH_DESCRIPTION');
  });

  it('shows the message for its full time when that refresh succeeds', async () => {
    await wrapper.setProps({ isRefreshing: false, requestedRefreshCount: 2 });
    jest.advanceTimersByTime(3000);
    await wrapper.vm.$nextTick();
    expect(isSuccessShown()).toBe(true);
  });
});

it('shows no idle refresh status before the first request', () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(), props: { scheduledRefreshes: [], siteName: 'Test Site' },
  });
  expect(wrapper.find('.refresh-hero__status').exists()).toBe(false);
});

it('explains refreshing before a request', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { refreshInterval: 30, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const description = () => wrapper.find('[data-test="refresh-hero-description"]').text();
  expect(description()).toBe('REDESIGN.REFRESH_DESCRIPTION');
  wrapper.unmount();
});

it('explains the visitor reload interval after success', async () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(),
    props: { refreshInterval: 30, scheduledRefreshes: [], siteName: 'Test Site' },
  });
  const description = () => wrapper.find('[data-test="refresh-hero-description"]').text();
  await wrapper.setProps({ requestedRefreshCount: 1 });
  expect(description()).toBe('REDESIGN.REFRESH_SENT_DESCRIPTION|refreshIntervalUnit=seconds,refreshIntervalValue=30');
  wrapper.unmount();
});

it('announces the refresh description', () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(), props: { scheduledRefreshes: [], siteName: 'Test Site' },
  });
  expect(wrapper.find('[role="status"]').attributes('data-test')).toBe('refresh-hero-description');
});

it('keeps the heading out of the live region', () => {
  const wrapper = shallowMount(AdminMainRefresh, {
    global: buildVueTestGlobals(), props: { scheduledRefreshes: [], siteName: 'Test Site' },
  });
  expect(wrapper.find('[aria-live] h2').exists()).toBe(false);
});

describe('last site refresh', () => {
  const lastSiteRefresh = Date.parse('2026-12-26T19:41:00Z') / 1000;
  const mountAt = (now, props = {}) => {
    jest.useFakeTimers({ now: new Date(now) });
    return shallowMount(AdminMainRefresh, {
      global: buildVueTestGlobals(),
      props: {
        lastSiteRefresh, scheduledRefreshes: [], siteName: 'Test Site', siteTimezone: 'America/New_York', ...props,
      },
    });
  };
  const status = (wrapper) => wrapper.find('.refresh-hero__status').text();
  let wrapper;
  afterEach(() => {
    wrapper.unmount();
    jest.useRealTimers();
  });

  it('shows only the time on the same day', () => {
    wrapper = mountAt('2026-12-26T20:00:00Z');
    expect(status(wrapper)).toBe('REDESIGN.LAST_REFRESH|date=December 26, 2026,time=2:41 PM,timezone=Eastern Time');
  });

  it('adds the date when midnight passes on the site with the page open', async () => {
    wrapper = mountAt('2026-12-27T04:59:30Z');
    expect(status(wrapper)).toMatch(/^REDESIGN\.LAST_REFRESH\|/);
    await jest.advanceTimersByTimeAsync(60000);
    expect(status(wrapper)).toMatch(/^REDESIGN\.LAST_REFRESH_DATE\|date=December 26, 2026,/);
  });

  it('follows a scheduled refresh without claiming this admin sent it', async () => {
    wrapper = mountAt('2026-12-26T20:00:00Z');
    await wrapper.setProps({ lastSiteRefresh: lastSiteRefresh + 600 });
    expect(status(wrapper)).toContain('time=2:51 PM');
    expect(wrapper.find('.refresh-hero__success').exists()).toBe(false);
  });
});

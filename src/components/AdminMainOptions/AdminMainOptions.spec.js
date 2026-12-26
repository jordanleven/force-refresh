import { enableAutoUnmount, shallowMount } from '@vue/test-utils';
import { buildVueTestGlobals } from '../../../test/helpers/vue.js';
import AdminMainOptions from './AdminMainOptions.vue';

enableAutoUnmount(afterEach);

const props = {
  customRefreshIntervalMaximumInMinutes: 240,
  customRefreshIntervalMinimumInMinutes: 0.5,
  refreshInterval: 60,
  showRefreshInMenuBar: true,
  useStaticFilePolling: false,
};
it('submits changed settings exactly once through the form', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  await wrapper.find('#refresh-interval').setValue('120');
  await wrapper.find('form').trigger('submit');
  expect(wrapper.emitted('options-were-updated')).toEqual([[{
    refreshInterval: 120, showRefreshInMenuBar: true, useStaticFilePolling: false,
  }]]);
});

describe('update method behind a CDN', () => {
  const mountBehindCdn = (detectedCdn = 'Cloudflare') => shallowMount(AdminMainOptions, {
    global: buildVueTestGlobals(), props: { detectedCdn, refreshOptions: { ...props, useStaticFilePolling: true } },
  });
  const getSelect = (wrapper) => wrapper.find('[data-test="select-static-file-polling"]');
  const getDisabledOptions = (wrapper) => getSelect(wrapper).findAll('option').map(({ element }) => element.disabled);

  it('disables only the static file option', () => {
    const wrapper = mountBehindCdn();
    expect(getSelect(wrapper).element.disabled).toBe(false);
    expect(getDisabledOptions(wrapper)).toEqual([true, false]);
  });

  it('enables both options without a CDN', () => {
    expect(getDisabledOptions(mountBehindCdn(null))).toEqual([false, false]);
  });

  it('keeps a saved static file choice selected', () => {
    expect(getSelect(mountBehindCdn()).element.selectedIndex).toBe(0);
  });

  it('saves a switch from static file to the WordPress API', async () => {
    const wrapper = mountBehindCdn();
    await getSelect(wrapper).findAll('option')[1].setSelected();
    await wrapper.find('form').trigger('submit');
    expect(wrapper.emitted('options-were-updated')[0][0].useStaticFilePolling).toBe(false);
  });
});

it('rejects settings with an out-of-bounds custom interval', async () => {
  const wrapper = shallowMount(AdminMainOptions, {
    global: buildVueTestGlobals(), props: { detectedCdn: 'Cloudflare', refreshOptions: props },
  });
  await wrapper.find('#refresh-interval').setValue('custom');
  await wrapper.find('#custom-refresh-interval').setValue('300');
  await wrapper.find('form').trigger('submit');
  expect(wrapper.emitted('options-were-updated')).toBeUndefined();
});

it('leaves the custom interval check to the plugin rather than the browser', () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  expect(wrapper.find('form').element.noValidate).toBe(true);
});

it('reports an out-of-bounds custom interval', async () => {
  const wrapper = shallowMount(AdminMainOptions, {
    global: buildVueTestGlobals(), props: { detectedCdn: 'Cloudflare', refreshOptions: props },
  });
  await wrapper.find('#refresh-interval').setValue('custom');
  await wrapper.find('#custom-refresh-interval').setValue('300');
  await wrapper.find('form').trigger('submit');
  expect(wrapper.emitted('notify-user-of-error')).toHaveLength(1);
});

it('asks for a number when the custom interval is empty', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  await wrapper.find('#refresh-interval').setValue('custom');
  await wrapper.find('#custom-refresh-interval').setValue('');
  await wrapper.find('form').trigger('submit');
  expect(wrapper.emitted('notify-user-of-error')[0][0]).toContain('CUSTOM_INTERVAL_MISSING');
});

it('keeps release history out of Advanced settings', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  expect(wrapper.find('details.advanced-options button').exists()).toBe(false);
});

it('renders a single release history control', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  expect(wrapper.findAll('[data-test="btn-release-notes"]')).toHaveLength(1);
});

it('places release history and troubleshooting in the settings footer', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  const utilities = wrapper.find('.force-refresh-admin__options-utilities');
  expect(utilities.findAll('button').map((button) => button.attributes('data-test'))).toEqual([
    'btn-release-notes', 'btn-troubleshooting',
  ]);
});

it('opens release history from the footer', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  const utilities = wrapper.find('.force-refresh-admin__options-utilities');
  await utilities.find('[data-test="btn-release-notes"]').trigger('click');
  expect(wrapper.emitted('release-notes-page-clicked')).toHaveLength(1);
});

it('hides the What’s New link when there is nothing to show', async () => {
  const wrapper = shallowMount(AdminMainOptions, { global: buildVueTestGlobals(), props: { refreshOptions: props } });
  expect(wrapper.find('[data-test="btn-whats-new"]').exists()).toBe(false);
});

it('places the What’s New link next to release history', async () => {
  const wrapper = shallowMount(AdminMainOptions, {
    global: buildVueTestGlobals(), props: { hasWhatsNew: true, refreshOptions: props },
  });
  const utilities = wrapper.find('.force-refresh-admin__options-utilities');
  expect(utilities.findAll('button').map((button) => button.attributes('data-test'))).toEqual([
    'btn-release-notes', 'btn-whats-new', 'btn-troubleshooting',
  ]);
});

it('opens What’s New from the footer', async () => {
  const wrapper = shallowMount(AdminMainOptions, {
    global: buildVueTestGlobals(), props: { hasWhatsNew: true, refreshOptions: props },
  });
  await wrapper.find('[data-test="btn-whats-new"]').trigger('click');
  expect(wrapper.emitted('whats-new-page-clicked')).toHaveLength(1);
});

import { enableAutoUnmount, shallowMount } from '@vue/test-utils';
import { nextTick } from 'vue';
import Tooltip from './BaseTooltip.vue';

jest.mock('@floating-ui/vue', () => ({
  autoUpdate: jest.fn(),
  flip: jest.fn(),
  offset: jest.fn(),
  shift: jest.fn(),
  useFloating: () => ({ floatingStyles: { left: '0', position: 'absolute', top: '0' } }),
}));

enableAutoUnmount(afterEach);

const getWrapper = (props = {}, slot = '<span class="icon">Trigger</span>') => shallowMount(Tooltip, {
  attachTo: document.body,
  global: {
    stubs: {
      Teleport: { template: '<div><slot /></div>' },
    },
  },
  props,
  slots: {
    default: slot,
  },
});

describe('Tooltip', () => {
  describe('Slot', () => {
    it('renders the default slot content', () => {
      const wrapper = getWrapper();

      expect(wrapper.find('.icon').text()).toBe('Trigger');
    });
  });

  describe('Tooltip content', () => {
    it('does not render the tooltip element when no content is provided', () => {
      const wrapper = getWrapper();

      expect(wrapper.find('.tooltip').exists()).toBe(false);
    });

    it('renders the tooltip with the provided content', () => {
      const wrapper = getWrapper({ content: 'Debug mode is active' });

      expect(wrapper.find('.tooltip').text()).toBe('Debug mode is active');
    });
  });

  describe('Visibility', () => {
    it('is hidden by default', () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });

      expect(wrapper.find('.tooltip').classes()).not.toContain('tooltip--visible');
    });

    it('becomes visible on mouseenter', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });

      await wrapper.find('.tooltip-wrapper').trigger('mouseenter');

      expect(wrapper.find('.tooltip').classes()).toContain('tooltip--visible');
    });

    it('becomes hidden again on mouseleave', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });

      await wrapper.find('.tooltip-wrapper').trigger('mouseenter');
      await wrapper.find('.tooltip-wrapper').trigger('mouseleave');

      expect(wrapper.find('.tooltip').classes()).not.toContain('tooltip--visible');
    });
  });

  describe('Trigger', () => {
    const LINK = '<template #default="{ describedBy }"><a href="#" :aria-describedby="describedBy">Trigger</a></template>';

    it('is a button that the tooltip describes', () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      const button = wrapper.find('button[type="button"]');

      expect(wrapper.find('.tooltip').attributes('role')).toBe('tooltip');
      expect(button.attributes('aria-describedby')).toBe(wrapper.find('.tooltip').attributes('id'));
      expect(button.attributes('aria-labelledby')).toBeUndefined();
    });

    it('takes its name from the tooltip when it is an icon', () => {
      const wrapper = getWrapper({ content: 'Some tooltip', isTriggerIcon: true });
      const button = wrapper.find('button');

      expect(button.attributes('aria-labelledby')).toBe(wrapper.find('.tooltip').attributes('id'));
      expect(button.attributes('aria-describedby')).toBeUndefined();
    });

    it('adds no button without content', () => {
      expect(getWrapper().find('button').exists()).toBe(false);
    });

    it('adds no button around a link, and describes the link instead', () => {
      const wrapper = getWrapper({ content: 'Some tooltip', isTriggerInteractive: true }, LINK);

      expect(wrapper.find('button').exists()).toBe(false);
      expect(wrapper.find('a').attributes('aria-describedby')).toBe(wrapper.find('.tooltip').attributes('id'));
    });
  });

  describe('Without a mouse', () => {
    const isOpen = (wrapper) => wrapper.find('.tooltip').classes().includes('tooltip--visible');
    const pressEscape = async () => {
      document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
      await nextTick();
    };
    const pointerUp = async (element) => {
      element.dispatchEvent(new Event('pointerup', { bubbles: true }));
      await nextTick();
    };

    it('opens on keyboard focus and closes when the focus leaves', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      wrapper.find('button').element.focus();
      await nextTick();
      expect(isOpen(wrapper)).toBe(true);

      wrapper.find('button').element.blur();
      await nextTick();
      expect(isOpen(wrapper)).toBe(false);
    });

    it('stays open on keyboard focus when the mouse passes over it', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      wrapper.find('button').element.focus();
      await wrapper.find('button').trigger('mouseenter');
      await wrapper.find('button').trigger('mouseleave');
      expect(isOpen(wrapper)).toBe(true);
    });

    it('closes with Escape, and opens again with a click', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      wrapper.find('button').element.focus();
      await nextTick();
      await pressEscape();
      expect(isOpen(wrapper)).toBe(false);

      await wrapper.find('button').trigger('click');
      expect(isOpen(wrapper)).toBe(true);
    });

    it('takes the focus when a screen reader clicks it, so it closes when the focus leaves', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      await wrapper.find('button').trigger('click');
      expect(document.activeElement).toBe(wrapper.find('button').element);
      expect(isOpen(wrapper)).toBe(true);

      wrapper.find('button').element.blur();
      await nextTick();
      expect(isOpen(wrapper)).toBe(false);
    });

    it('closes with Escape while the mouse is over it', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      await wrapper.find('button').trigger('mouseenter');
      await pressEscape();
      expect(isOpen(wrapper)).toBe(false);
    });

    it('stays open while the mouse is over the tooltip', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      await wrapper.find('button').trigger('mouseenter');
      await wrapper.find('button').trigger('mouseleave');
      await wrapper.find('.tooltip').trigger('mouseenter');
      expect(isOpen(wrapper)).toBe(true);

      await wrapper.find('.tooltip').trigger('mouseleave');
      expect(isOpen(wrapper)).toBe(false);
    });

    it('opens with a tap, and closes with a tap elsewhere', async () => {
      const wrapper = getWrapper({ content: 'Some tooltip' });
      await pointerUp(wrapper.find('button').element);
      await wrapper.find('button').trigger('click', { detail: 1 });
      expect(isOpen(wrapper)).toBe(true);

      await pointerUp(wrapper.find('.tooltip').element);
      expect(isOpen(wrapper)).toBe(true);

      await pointerUp(document.body);
      expect(isOpen(wrapper)).toBe(false);
    });
  });
});

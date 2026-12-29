<template>
  <component
    :is="isTriggerButton ? 'button' : 'div'"
    ref="reference"
    class="tooltip-wrapper"
    v-bind="triggerAttributes"
    @click="open"
    @focusin="openOnKeyboardFocus"
    @focusout="isFocused = false"
    @mouseenter="isHovered = true"
    @mouseleave="isHovered = false"
  >
    <slot :described-by="content && isTriggerInteractive ? tooltipId : undefined" />
    <Teleport to="body">
      <div
        v-if="content"
        :id="tooltipId"
        ref="floating"
        class="tooltip"
        :class="{ 'tooltip--visible': isVisible }"
        role="tooltip"
        :style="floatingStyles"
        @mouseenter="isHovered = true"
        @mouseleave="isHovered = false"
      >
        {{ content }}
      </div>
    </Teleport>
  </component>
</template>

<script>
import {
  useFloating,
  autoUpdate,
  offset,
  flip,
  shift,
} from '@floating-ui/vue';
import {
  computed,
  ref,
  useId,
  watch,
} from 'vue';
import VueTypes from 'vue-types';

export default {
  name: 'BaseTooltip',
  props: {
    content: VueTypes.string,
    // The slot is an icon without text, so screen readers use the tooltip as its name.
    isTriggerIcon: VueTypes.bool.def(false),
    // The slot is already a link or button. It must use the `describedBy` slot prop.
    isTriggerInteractive: VueTypes.bool.def(false),
    placement: VueTypes.oneOf(['bottom', 'right']).def('bottom'),
  },
  setup(props) {
    const reference = ref(null);
    const floating = ref(null);
    const isFocused = ref(false);
    const isHovered = ref(false);
    const tooltipId = `force-refresh-tooltip-${useId()}`;

    const isVisible = computed(() => isFocused.value || isHovered.value);
    const isTriggerButton = computed(() => !!props.content && !props.isTriggerInteractive);
    const triggerAttributes = computed(() => {
      if (!isTriggerButton.value) return {};
      return {
        [props.isTriggerIcon ? 'aria-labelledby' : 'aria-describedby']: tooltipId,
        type: 'button',
      };
    });

    const { floatingStyles } = useFloating(reference, floating, {
      middleware: [offset(8), flip({ fallbackPlacements: ['bottom', 'top'], padding: 9 }), shift({ padding: 9 })],
      placement: props.placement,
      whileElementsMounted: autoUpdate,
    });

    const close = () => {
      isFocused.value = false;
      isHovered.value = false;
    };

    // A mouse click also focuses the trigger, but the tooltip should still close when the mouse leaves.
    const openOnKeyboardFocus = ({ target }) => {
      if (target.matches(':focus-visible')) isFocused.value = true;
    };

    // Reopens a dismissed tooltip, and opens it for taps that don't send mouse events.
    const open = ({ detail }) => {
      if (detail > 0) {
        isHovered.value = true;
        return;
      }
      // Screen readers can click without moving the focus, and the tooltip closes when the focus leaves.
      reference.value.focus();
      isFocused.value = true;
    };

    const closeOnEscape = ({ key }) => {
      if (key === 'Escape') close();
    };

    // Touch screens don't always send a mouseleave when you tap elsewhere. Scrolling sends no pointerup.
    const closeOnOutsidePointer = ({ target }) => {
      const isInside = [reference, floating].some(({ value }) => value?.contains(target));
      if (!isInside) close();
    };

    watch(isVisible, (visible, _, onCleanup) => {
      if (!visible) return;
      document.addEventListener('keydown', closeOnEscape);
      document.addEventListener('pointerup', closeOnOutsidePointer);
      onCleanup(() => {
        document.removeEventListener('keydown', closeOnEscape);
        document.removeEventListener('pointerup', closeOnOutsidePointer);
      });
    });

    return {
      floating,
      floatingStyles,
      isFocused,
      isHovered,
      isTriggerButton,
      isVisible,
      open,
      openOnKeyboardFocus,
      reference,
      tooltipId,
      triggerAttributes,
    };
  },
};
</script>

<style lang="scss">
@use "@/scss/variables" as var;

.tooltip-wrapper {
  position: relative;
  display: inline-flex;
  align-items: center;
  border-radius: var.$border-radius;
  cursor: help;
}

button.tooltip-wrapper {
  margin: 0;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: inherit;
  appearance: none;

  // The icons are too small to tap, so the area around them opens the tooltip too.
  @media (pointer: coarse) {
    &::after {
      content: "";
      position: absolute;
      top: 50%;
      left: 50%;
      width: max(100%, 2.75rem);
      height: max(100%, 2.5rem);
      transform: translate(-50%, -50%);
    }
  }
}

.tooltip {
  position: absolute;
  box-sizing: border-box;
  max-width: min(20rem, calc(100vw - 18px));
  padding: var.$space-small var.$space-medium;
  border-radius: calc(var.$border-radius / 2);
  background-color: rgba(var.$black, 0.85);
  color: var.$white;
  font-size: 0.75rem;
  font-weight: 400;
  line-height: 1.4;
  text-align: left;
  pointer-events: none;
  opacity: 0;
  visibility: hidden;
  transition:
    opacity var.$transition-short,
    visibility var.$transition-short;
  z-index: var.$z-index-tooltip;

  &.tooltip--visible {
    opacity: 1;
    visibility: visible;

    // Taps go through, so the tooltip doesn't block the next row's icon under it.
    @media (hover: hover) {
      pointer-events: auto;
    }
  }

  // Covers the gap to the trigger, so the tooltip stays open while the mouse moves onto it.
  &::before {
    content: "";
    position: absolute;
    inset: -9px;
    z-index: -1;
  }
}
</style>

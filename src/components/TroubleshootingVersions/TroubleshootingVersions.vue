<template>
  <BaseDescriptiveList>
    <template #term>
      <div class="plugin-versions__label">
        <!-- Below the icon, the tooltip would block the next row's icon. -->
        <BaseTooltip
          class="plugin-versions__status"
          :content="versionTooltipContent"
          is-trigger-icon
          placement="right"
        >
          <span class="status-indicator" :class="statusClass">
            <Icon :name="statusIcon" />
          </span>
        </BaseTooltip>
        {{ label }} {{ $t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_LABEL_VERSION') }}
      </div>
    </template>
    <template #definition>
      <span class="plugin-versions__version">{{ version }}</span>
    </template>
  </BaseDescriptiveList>
</template>

<script>

import VueTypes from 'vue-types';
import BaseDescriptiveList from '@/components/BaseDescriptiveList/BaseDescriptiveList.vue';
import BaseTooltip from '@/components/BaseTooltip/BaseTooltip.vue';
import Icon from '@/components/Icon/Icon.vue';
import { versionSatisfies, isDevelopmentVersion, getSanitizedVersion } from '@/js/admin/compare-versions.js';

export default {
  name: 'TroubleshootingVersions',
  components: { BaseDescriptiveList, BaseTooltip, Icon },
  props: {
    eolDate: VueTypes.oneOfType([String, null]).def(null),
    label: VueTypes.string.isRequired,
    version: VueTypes.string.isRequired,
    versionRequired: VueTypes.oneOfType([String, null]),
  },
  computed: {
    eolDateFormatted() {
      const eolDate = this.getEolDate();

      if (!eolDate) return null;

      return eolDate.toLocaleDateString('en-US', { day: 'numeric', month: 'long', year: 'numeric' });
    },
    statusClass() {
      if (this.versionIsOutdated) return 'status-indicator--error';
      if (this.versionIsDevelopmentVersion || this.versionIsEol) return 'status-indicator--warning';
      if (this.versionIsUnknown) return 'status-indicator--unknown';
      return 'status-indicator--okay';
    },
    statusIcon() {
      if (this.versionIsOutdated) return 'exclamation';
      if (this.versionIsDevelopmentVersion) return 'info';
      if (this.versionIsEol) return 'triangle-exclamation';
      if (this.versionIsUnknown) return 'question';
      return 'check';
    },
    versionIsDevelopmentVersion() {
      return isDevelopmentVersion(this.version);
    },
    versionIsEol() {
      const eolDate = this.getEolDate();

      if (!eolDate) return false;

      const today = new Date();
      const todayAtMidnight = new Date(today.getFullYear(), today.getMonth(), today.getDate());

      return eolDate < todayAtMidnight;
    },
    versionIsOutdated() {
      if (this.versionIsUnknown) return false;
      const versionSanitized = getSanitizedVersion(this.version);
      return !versionSatisfies(this.versionRequired, versionSanitized);
    },
    versionIsUnknown() {
      // The latest plugin version is missing when WordPress.org can't be reached.
      return !this.versionRequired;
    },
    versionTooltipContent() {
      switch (true) {
        case this.versionIsOutdated:
          return this.$t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_VERSION_IS_UNSUPPORTED', {
            label: this.label,
            versionRequired: this.versionRequired,
          });
        case this.versionIsDevelopmentVersion:
          return this.$t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_VERSION_IS_DEVELOPMENT_VERSION', { label: this.label });
        case this.versionIsEol:
          return this.$t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_VERSION_IS_EOL', {
            eolDate: this.eolDateFormatted,
            label: this.label,
          });
        case this.versionIsUnknown:
          return this.$t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_VERSION_IS_UNKNOWN', { label: this.label });
        default:
          return this.$t('ADMIN_TROUBLESHOOTING.TROUBLESHOOTING_VERSION_IS_UP_TO_DATE', { label: this.label });
      }
    },
  },
  methods: {
    getEolDate() {
      if (!this.eolDate) return null;

      const [year, month, day] = this.eolDate.split('-').map(Number);

      if (!year || !month || !day) return null;

      return new Date(year, month - 1, day);
    },
  },
};
</script>

<style lang="scss" scoped>
@use "@/scss/utilities" as utils;
@use "@/scss/variables" as var;

.plugin-versions__label {
  display: flex;
  align-items: center;
  gap: var.$space-small;
  color: var.$text-primary;
}

.plugin-versions__status {
  margin-right: 0.25rem;
}

.plugin-versions__version {
  color: var.$text-secondary;
}

.status-indicator {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 0.875rem;
  height: 0.875rem;
  border-radius: 50%;
  color: #fff;
  font-size: 0.5rem;
  background: var.$dark-grey;

  &--okay {
    background: var.$green;
    box-shadow: 0 0 0 2.5px rgba(var.$green, 0.2);
  }

  &--unknown {
    box-shadow: 0 0 0 2.5px rgba(var.$dark-grey, 0.2);
  }

  &--error {
    background: var.$red;
    box-shadow: 0 0 0 0 rgba(var.$red, 0.4);

    @include utils.animation('sonar-error', 1.6s, ease-out infinite);

    @include utils.generate-animation('sonar-error') {
      0%   { box-shadow: 0 0 0 0 rgba(var.$red, 0.45); }
      70%  { box-shadow: 0 0 0 0.375rem rgba(var.$red, 0); }
      100% { box-shadow: 0 0 0 0 rgba(var.$red, 0); }
    }
  }

  &--warning {
    background: var.$orange;
    box-shadow: 0 0 0 0 rgba(var.$orange, 0.4);

    @include utils.animation('sonar-warning', 1.6s, ease-out infinite);

    @include utils.generate-animation('sonar-warning') {
      0%   { box-shadow: 0 0 0 0 rgba(var.$orange, 0.45); }
      70%  { box-shadow: 0 0 0 0.375rem rgba(var.$orange, 0); }
      100% { box-shadow: 0 0 0 0 rgba(var.$orange, 0); }
    }
  }
}
</style>

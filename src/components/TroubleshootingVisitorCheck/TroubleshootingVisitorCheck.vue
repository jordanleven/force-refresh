<template>
  <section class="visitor-check" aria-labelledby="visitor-check-title">
    <div class="visitor-check__intro">
      <div class="visitor-check__copy">
        <h2 id="visitor-check-title" class="visitor-check__title">
          {{ $t('VISITOR_CHECK.HEADER') }}
        </h2>
        <p class="visitor-check__text">
          {{ $t('VISITOR_CHECK.DESCRIPTION') }}
        </p>
        <p class="visitor-check__text">
          {{ $t('VISITOR_CHECK.LIMITS') }}
        </p>
      </div>
      <button
        type="button"
        class="button visitor-check__button"
        data-test="btn-visitor-check"
        :aria-disabled="isChecking"
        :aria-busy="isChecking"
        @click="check"
      >
        <Icon v-if="isChecking" name="spinner" class="visitor-check__spinner" :size="13" />
        {{ isChecking ? $t('VISITOR_CHECK.CHECKING') : $t('VISITOR_CHECK.BUTTON_CHECK') }}
      </button>
    </div>

    <div role="status" data-test="visitor-check-status">
      <span v-if="isChecking" class="screen-reader-text">{{ $t('VISITOR_CHECK.CHECKING') }}</span>
      <div v-if="result" class="visitor-check__result">
        <span class="visitor-check__indicator" :class="`visitor-check__indicator--${tone}`">
          <Icon :name="toneIcon" />
        </span>
        <div>
          <p class="visitor-check__result-title" data-test="visitor-check-result">
            {{ $t(`VISITOR_CHECK.RESULT_${resultKey}`) }}
          </p>
          <p class="visitor-check__text">
            {{ $t(`VISITOR_CHECK.RESULT_${resultKey}_DETAIL`) }}
          </p>
          <p v-if="result.version?.isStaticFileUnreadable && result.version.version" class="visitor-check__text">
            {{ $t('VISITOR_CHECK.STATIC_FILE_FAILED') }}
          </p>
          <p v-if="canClearByItself" class="visitor-check__text" data-test="visitor-check-static-file-old">
            {{ $t('VISITOR_CHECK.STATIC_FILE_OLD', { interval }) }}
          </p>
          <p class="visitor-check__text" data-test="visitor-check-time">
            {{ $t('VISITOR_CHECK.CHECKED_ON', { time: formatTime(checkedAt) }) }}
          </p>
        </div>
      </div>
      <TroubleshootingSettings
        v-if="causes.length"
        class="visitor-check__rows"
        data-test="visitor-check-causes"
        :settings="causes"
      />
    </div>

    <details v-if="details.length" class="visitor-check__details" data-test="visitor-check-details">
      <summary class="visitor-check__summary">
        <Icon class="visitor-check__chevron" name="chevron-right" /> {{ $t('VISITOR_CHECK.TECHNICAL_DETAILS') }}
      </summary>
      <TroubleshootingSettings class="visitor-check__rows" :settings="details" />
    </details>
  </section>
</template>

<script>
import Icon from '@/components/Icon/Icon.vue';
import TroubleshootingSettings from '@/components/TroubleshootingSettings/TroubleshootingSettings.vue';
import { OUTCOMES, UPDATE_METHODS, checkAsVisitor } from '@/js/services/admin/visitorCheckService.js';
import { getRefreshIntervalUnitAndValue } from '@/js/utilities/getRefreshIntervalUnitAndValue.js';

const TONE_ICONS = {
  error: 'exclamation',
  okay: 'check',
  warning: 'exclamation',
};

const ERROR_RESULTS = ['OLD', 'OLD_CACHED', 'OLD_STATIC_FILE', 'ERROR_STATUS'];

const OLD_VERSION_CAUSES = { VERSION_RECEIVED: 'VISITORS_GET', VERSION_STORED: 'SITE_HAS' };

// The rows that explain a result, with the label each one gets there. The others are technical details.
const CAUSES = {
  ERROR_STATUS: { STATUS: 'STATUS' },
  HOMEPAGE_ERROR_STATUS: { HOMEPAGE_STATUS: 'HOMEPAGE_STATUS' },
  HOMEPAGE_OLD: { HOMEPAGE_VERSION: 'VISITORS_GET', VERSION_STORED: 'SITE_HAS' },
  OLD: OLD_VERSION_CAUSES,
  OLD_CACHED: OLD_VERSION_CAUSES,
  OLD_STATIC_FILE: OLD_VERSION_CAUSES,
};

export default {
  name: 'TroubleshootingVisitorCheck',
  components: { Icon, TroubleshootingSettings },
  data() {
    return {
      checkedAt: null,
      isChecking: false,
      // Kept only while the page is open.
      result: null,
    };
  },
  computed: {
    // Browsers ask for the file at a new address in each interval, so a cached copy can stop being used.
    canClearByItself() {
      return this.isStaticFileOld && !this.result.isStaticFileOutdated;
    },
    causeLabels() {
      return CAUSES[this.resultKey] ?? {};
    },
    causes() {
      return this.rows
        .filter(([name]) => this.causeLabels[name])
        .map(([name, value]) => this.toSetting(this.causeLabels[name], value));
    },
    details() {
      return this.rows
        .filter(([name]) => !this.causeLabels[name])
        .map(([name, value]) => this.toSetting(name, value));
    },
    interval() {
      return getRefreshIntervalUnitAndValue(this.result.refreshInterval).join(' ');
    },
    isStaticFileOld() {
      const { outcome, updateMethod } = this.result?.version ?? {};
      return outcome === OUTCOMES.OLD && updateMethod === UPDATE_METHODS.STATIC_FILE;
    },
    // The result is only good when both the version and the homepage are known to be current.
    resultKey() {
      const {
        hasChanged, hasFailed, hasOtherSource, homepage, version,
      } = this.result;
      if (hasFailed) return 'FAILED';
      if (hasChanged) return 'CHANGED';
      if (hasOtherSource) return 'OTHER_SOURCE';
      // Clearing a cache doesn't help when the file on the server is outdated too.
      if (this.isStaticFileOld && this.result.isStaticFileOutdated) return 'OLD_STATIC_FILE';
      if (version.outcome === OUTCOMES.OLD && version.isServedByCache) return 'OLD_CACHED';
      if (version.outcome !== OUTCOMES.CURRENT) return version.outcome;
      return homepage.outcome === OUTCOMES.CURRENT ? 'CURRENT' : `HOMEPAGE_${homepage.outcome}`;
    },
    // Nothing needs explaining when the result is good, and there is nothing to show without a comparison.
    rows() {
      if (!this.result?.version || this.resultKey === 'CURRENT') return [];

      const { homepage, storedVersion, version } = this.result;
      return [
        ['VERSION_RECEIVED', version.version],
        ['HOMEPAGE_VERSION', homepage.version],
        ['VERSION_STORED', storedVersion],
        ['UPDATE_METHOD', version.updateMethod === UPDATE_METHODS.STATIC_FILE
          ? this.$t('ADMIN_SETTINGS.OPTION_UPDATE_METHOD_STATIC_FILE')
          : this.$t('ADMIN_SETTINGS.OPTION_UPDATE_METHOD_WORDPRESS_API')],
        ['STATUS', version.status],
        ['DURATION', this.$t('VISITOR_CHECK.VALUE_DURATION', { milliseconds: version.durationMs })],
        ['CACHE_HEADERS', this.formatCacheHeaders(version)],
        ['HOMEPAGE_STATUS', homepage.status],
        ['HOMEPAGE_CACHE_HEADERS', this.formatCacheHeaders(homepage)],
      ].filter(([, value]) => value);
    },
    tone() {
      if (this.resultKey === 'CURRENT') return 'okay';
      return ERROR_RESULTS.includes(this.resultKey) ? 'error' : 'warning';
    },
    toneIcon() {
      return TONE_ICONS[this.tone];
    },
  },
  methods: {
    async check() {
      // The button is only marked disabled, since really disabling it would drop keyboard focus.
      if (this.isChecking) return;
      this.isChecking = true;
      this.result = null;
      this.checkedAt = new Date();
      this.result = await checkAsVisitor().catch(() => ({ hasFailed: true }));
      this.isChecking = false;
    },
    formatCacheHeaders({ cacheHeaders }) {
      return cacheHeaders.map(({ name, value }) => `${name}: ${value}`).join('; ');
    },
    formatTime(date) {
      return new Intl.DateTimeFormat('en-US', {
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        month: 'long',
        second: '2-digit',
        year: 'numeric',
      }).format(date);
    },
    toSetting(labelName, value) {
      return { label: this.$t(`VISITOR_CHECK.LABEL_${labelName}`), value };
    },
  },
};
</script>

<style lang="scss" scoped>
@use "@/scss/utilities" as utils;
@use "@/scss/variables" as var;

.visitor-check {
  @include utils.card-surface;

  margin-bottom: var.$space-medium;

  &__intro {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: var.$space-medium;
    padding: var.$space-medium 1.125rem;

    @include utils.small {
      flex-direction: row;
      align-items: center;
      justify-content: space-between;
    }
  }

  &__copy {
    min-width: 0;
  }

  &__title,
  &__result-title {
    margin: 0;
    font-size: 0.9375rem;
    font-weight: 600;
    color: var.$text-primary;
  }

  &__text {
    margin: 0.125rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.45;
    color: var.$text-secondary;
  }

  &__button.button {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 6px;

    &[aria-disabled="true"] { cursor: default; }
  }

  &__spinner {
    animation: visitor-check-turn 0.9s linear infinite;
  }

  &__result {
    display: flex;
    align-items: flex-start;
    gap: 0.625rem;
    padding: var.$space-medium 1.125rem;
    border-top: 1px solid var.$border-subtle-strong;
  }

  &__indicator {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 1.125rem;
    height: 1.125rem;
    margin-top: 0.125rem;
    border-radius: 50%;
    color: var.$white;
    font-size: 0.625rem;

    &--okay { background: var.$green; }
    &--warning { background: var.$orange; }
    &--error { background: var.$red; }
  }

  &__rows,
  &__details {
    border-top: 1px solid var.$border-subtle-strong;
  }

  &__summary {
    padding: 0.625rem 1.125rem;
    font-size: 0.8125rem;
    color: var.$text-secondary;
    list-style: none;
    cursor: pointer;

    &::-webkit-details-marker { display: none; }
  }

  // The card would cut off an outline around the whole row. This has to win over the plugin's own focus style.
  & &__summary:focus-visible { outline-offset: -2px; }

  &__chevron {
    width: 0.625rem;
    margin-right: 0.25rem;
    transition: transform 0.2s ease;
  }

  &__details[open] &__chevron { transform: rotate(90deg); }

  &__rows {
    // Keeps long cache headers away from their label.
    :deep(dt) { flex-shrink: 0; }
    :deep(dd) { margin-left: var.$space-medium; overflow-wrap: anywhere; }
  }
}

@keyframes visitor-check-turn {
  to { transform: rotate(360deg); }
}
</style>

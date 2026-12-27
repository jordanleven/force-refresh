<template>
  <span
    v-if="refreshFromAdminBar"
    class="force-refresh__admin-bar"
    data-test="btn-admin-bar-refresh"
    @click="refreshSite"
  >
    <span class="force-refresh__admin-bar-inner">
      <Icon
        class="force-refresh-logo"
        :class="logoClass"
        :name="forceRefreshIcon"
      />
      {{ $t('FORM_BUTTONS_GENERIC.FORCE_REFRESH_SITE_NOW') }}
    </span>
  </span>
  <Teleport :to="targetNotificationContainer">
    <AdminFooterNotification
      v-if="isNotificationActive"
      :message="notificationMessage"
      @notification-closed="closeNotification"
    />
  </Teleport>
</template>

<script>

import VueTypes from 'vue-types';
import { mapActions, mapGetters } from 'vuex';
import AdminFooterNotification from '@/components/AdminFooterNotification/AdminFooterNotification.vue';
import Icon from '@/components/Icon/Icon.vue';
import { isStaticFileError, isSuccess } from '@/js/utilities/apiResponse.js';
import { getRefreshIntervalUnitAndValue } from '@/js/utilities/getRefreshIntervalUnitAndValue.js';

export default {
  name: 'LayoutAdminBar',
  components: { AdminFooterNotification, Icon },
  props: {
    targetNotificationContainer: VueTypes.string.isRequired,
  },
  data() {
    return {
      forceRefreshIcon: 'refresh',
      isNotificationActive: false,
      notificationMessage: null,
      refreshTriggered: false,
    };
  },
  computed: {
    logoClass() {
      return {
        'force-refresh-logo--active': this.refreshTriggered,
      };
    },
    ...mapGetters(['refreshInterval', 'refreshFromAdminBar']),
  },
  methods: {
    animateLogo() {
      this.refreshTriggered = true;
      setTimeout(() => {
        this.refreshTriggered = false;
      }, 2000);
    },
    closeNotification() {
      this.isNotificationActive = false;
    },
    async refreshSite() {
      this.animateLogo();
      const response = await this.requestRefreshSite();

      if (isSuccess(response)) {
        const [refreshIntervalValue, refreshIntervalUnit] = getRefreshIntervalUnitAndValue(this.refreshInterval);
        this.notificationMessage = this.$t('ADMIN_NOTIFICATIONS.SITE_REFRESHED_SUCCESS', {
          refreshIntervalUnit,
          refreshIntervalValue,
        });
      } else if (isStaticFileError(response)) {
        this.notificationMessage = this.$t('ADMIN_NOTIFICATIONS.REFRESH_STATIC_FILE_FAILURE');
      } else {
        this.notificationMessage = this.$t('ADMIN_NOTIFICATIONS.SITE_REFRESHED_FAILURE');
      }

      this.showNotification();
    },
    showNotification() {
      this.isNotificationActive = true;
    },
    ...mapActions(['requestRefreshSite']),
  },
};
</script>

<style lang="scss">
@use "@/scss/utilities" as utils;

@include utils.generate-animation("admin-bar-refresh--active") {
  0% {
    transform: rotate(0deg);
  }

  100% {
    transform: rotate(180deg);
  }
}

</style>

<style lang="scss" scoped>
@use "@/scss/variables" as var;
@use "@/scss/utilities" as utils;

#wpadminbar {
  .force-refresh__admin-bar {
    position: relative;
    cursor: pointer;
    display: inline;
  }

  .force-refresh__admin-bar-inner {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
  }

  .force-refresh-logo__container {
    position: relative;
    background-color: red;
    height: 100%;
    display: inline;
    width: 100%;
  }

  .force-refresh-logo {
    display: inline-block;
    height: 1em;
    margin-right: var.$space-small;

    &.force-refresh-logo--active {
      @include utils.animation("admin-bar-refresh--active", 1000ms, ease);
    }
  }
}
</style>

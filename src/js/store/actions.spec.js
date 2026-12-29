import {
  deleteScheduledRefresh,
  dismissFailedScheduledRefresh,
  getScheduledRefreshes,
  markWhatsNewSeen,
  requestSiteRefresh,
  scheduleRequestSiteRefresh,
  updateForceRefreshOptions,
} from '../services/admin/forceRefreshAdminService.js';
import actions from './actions.js';

// Mock the service module
jest.mock('../services/admin/forceRefreshAdminService.js', () => ({
  deleteScheduledRefresh: jest.fn(),
  dismissFailedScheduledRefresh: jest.fn(),
  getScheduledRefreshes: jest.fn(),
  markWhatsNewSeen: jest.fn(),
  requestPostRefreshByPostID: jest.fn(),
  requestSiteRefresh: jest.fn(),
  scheduleRequestSiteRefresh: jest.fn(),
  updateForceRefreshDebugMode: jest.fn(),
  updateForceRefreshOptions: jest.fn(),
}));

describe('Store Actions', () => {
  beforeEach(() => {
    jest.clearAllMocks();
  });

  describe('requestMarkWhatsNewSeen', () => {
    it('returns true when the server records the version', async () => {
      markWhatsNewSeen.mockResolvedValue({ code: 201 });
      await expect(actions.requestMarkWhatsNewSeen()).resolves.toBe(true);
    });

    it('returns false when the request fails', async () => {
      markWhatsNewSeen.mockResolvedValue({ code: 500 });
      await expect(actions.requestMarkWhatsNewSeen()).resolves.toBe(false);
    });
  });

  describe('requestRefreshSite', () => {
    it.each([
      [2, 'accepts', { code: 201 }],
      [0, 'rejects', { code: 403, message: 'Cookie check failed' }],
      [0, 'does not answer', undefined],
    ])('returns the response and commits %i times when the server %s the request', async (commits, _, response) => {
      requestSiteRefresh.mockResolvedValue(response);
      const commit = jest.fn();
      await expect(actions.requestRefreshSite({ commit })).resolves.toBe(response);
      expect(commit).toHaveBeenCalledTimes(commits);
    });

    it('keeps the time the server recorded', async () => {
      const commit = jest.fn();
      requestSiteRefresh.mockResolvedValue({ code: 201, data: { last_site_refresh: 1777862400 } });
      await actions.requestRefreshSite({ commit });
      expect(commit).toHaveBeenCalledWith('SET_LAST_SITE_REFRESH', 1777862400);
    });
  });

  describe('the scheduled refresh that failed', () => {
    const failure = { code: 'refresh_not_saved', timestamp: 1777862400 };

    it('is forgotten after a refresh that worked', async () => {
      const commit = jest.fn();
      requestSiteRefresh.mockResolvedValue({ code: 201 });
      await actions.requestRefreshSite({ commit });
      expect(commit).toHaveBeenCalledWith('SET_FAILED_SCHEDULED_REFRESH', null);
    });

    it('is updated with the list of scheduled refreshes', async () => {
      const commit = jest.fn();
      getScheduledRefreshes.mockResolvedValue({ code: 200, data: { failed_scheduled_refresh: failure } });
      await actions.requestScheduledRefreshes({ commit });
      expect(commit).toHaveBeenCalledWith('SET_FAILED_SCHEDULED_REFRESH', failure);
    });

    it.each([
      [true, 1, { code: 202 }],
      [false, 0, { code: 500 }],
      [false, 0, undefined],
    ])('dismissing it returns %s with %i commits for the response %j', async (success, commits, response) => {
      const commit = jest.fn();
      dismissFailedScheduledRefresh.mockResolvedValue(response);
      await expect(actions.requestDismissFailedScheduledRefresh({ commit }, 1777862400)).resolves.toBe(success);
      expect(dismissFailedScheduledRefresh).toHaveBeenCalledWith(1777862400);
      expect(commit).toHaveBeenCalledTimes(commits);
    });

    it('shows a later one after dismissing it', async () => {
      const commit = jest.fn();
      dismissFailedScheduledRefresh.mockResolvedValue({ code: 202, data: { failed_scheduled_refresh: failure } });
      await actions.requestDismissFailedScheduledRefresh({ commit }, 1777860000);
      expect(commit).toHaveBeenCalledWith('SET_FAILED_SCHEDULED_REFRESH', failure);
    });
  });

  describe('updateForceRefreshSettings', () => {
    it.each([
      [3, { code: 201 }],
      [0, { code: 500, data: { code: 'static_file_not_updated' } }],
    ])('makes %i commits for the response %j', async (commits, response) => {
      updateForceRefreshOptions.mockResolvedValue(response);
      const commit = jest.fn();
      await expect(actions.updateForceRefreshSettings({ commit }, {})).resolves.toBe(response);
      expect(commit).toHaveBeenCalledTimes(commits);
    });
  });

  describe('requestDeleteScheduledRefresh', () => {
    it('commits DELETE_SCHEDULED_REFRESH on successful deletion', async () => {
      const commit = jest.fn();
      const id = 'test-id-12345';
      const response = {
        code: 202,
        data: { id },
      };

      deleteScheduledRefresh.mockResolvedValue(response);

      const result = await actions.requestDeleteScheduledRefresh({ commit }, id);

      expect(deleteScheduledRefresh).toHaveBeenCalledWith(id);
      expect(commit).toHaveBeenCalledWith('DELETE_SCHEDULED_REFRESH', id);
      expect(result).toBe(true);
    });

    it('does not commit on 404 error', async () => {
      const commit = jest.fn();
      const id = 'non-existent';
      const response = {
        code: 404,
        data: {},
      };

      deleteScheduledRefresh.mockResolvedValue(response);

      const result = await actions.requestDeleteScheduledRefresh({ commit }, id);

      expect(commit).not.toHaveBeenCalled();
      expect(result).toBe(false);
    });

    it('does not commit on 500 server error', async () => {
      const commit = jest.fn();
      const id = 'test-id';
      const response = {
        code: 500,
        data: {},
      };

      deleteScheduledRefresh.mockResolvedValue(response);

      const result = await actions.requestDeleteScheduledRefresh({ commit }, id);

      expect(commit).not.toHaveBeenCalled();
      expect(result).toBe(false);
    });
  });

  describe('requestScheduledRefresh', () => {
    it('commits ADD_SCHEDULED_REFRESH on successful schedule', async () => {
      const commit = jest.fn();
      const scheduledRefresh = '2026-04-01T14:00:00Z';
      const timestamp = 1777862400;
      const id = 'new-id-12345';
      const response = {
        code: 201,
        data: {
          id,
          scheduled_refresh_time: timestamp,
        },
      };

      scheduleRequestSiteRefresh.mockResolvedValue(response);

      const result = await actions.requestScheduledRefresh({ commit }, scheduledRefresh);

      expect(scheduleRequestSiteRefresh).toHaveBeenCalledWith(scheduledRefresh);
      expect(commit).toHaveBeenCalledWith('ADD_SCHEDULED_REFRESH', {
        id,
        timestamp,
      });
      expect(result).toBe(true);
    });

    it('does not commit on bad request (400)', async () => {
      const commit = jest.fn();
      const scheduledRefresh = 'invalid-time';
      const response = {
        code: 400,
        data: {},
      };

      scheduleRequestSiteRefresh.mockResolvedValue(response);

      const result = await actions.requestScheduledRefresh({ commit }, scheduledRefresh);

      expect(commit).not.toHaveBeenCalled();
      expect(result).toBe(false);
    });

    it('does not commit on server error (500)', async () => {
      const commit = jest.fn();
      const scheduledRefresh = '2026-04-01T14:00:00Z';
      const response = {
        code: 500,
        data: {},
      };

      scheduleRequestSiteRefresh.mockResolvedValue(response);

      const result = await actions.requestScheduledRefresh({ commit }, scheduledRefresh);

      expect(commit).not.toHaveBeenCalled();
      expect(result).toBe(false);
    });
  });

  describe('requestScheduledRefreshes', () => {
    it('commits SET_SCHEDULED_REFRESHES on successful fetch', async () => {
      const commit = jest.fn();
      const scheduledRefreshes = [
        { id: 'first', timestamp: 1777862400 },
        { id: 'second', timestamp: 1777862460 },
      ];
      const response = {
        code: 200,
        data: {
          last_site_refresh: 1777862340,
          scheduled_refreshes: scheduledRefreshes,
        },
      };

      getScheduledRefreshes.mockResolvedValue(response);

      const result = await actions.requestScheduledRefreshes({ commit });

      expect(getScheduledRefreshes).toHaveBeenCalled();
      expect(commit).toHaveBeenCalledWith('SET_SCHEDULED_REFRESHES', scheduledRefreshes);
      expect(commit).toHaveBeenCalledWith('SET_LAST_SITE_REFRESH', 1777862340);
      expect(result).toBe(true);
    });

    it('does not commit on an unsuccessful fetch', async () => {
      const commit = jest.fn();
      getScheduledRefreshes.mockResolvedValue({
        code: 500,
        data: {},
      });

      const result = await actions.requestScheduledRefreshes({ commit });

      expect(commit).not.toHaveBeenCalled();
      expect(result).toBe(false);
    });
  });
});

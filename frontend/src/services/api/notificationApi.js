/** Connects notification operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const notificationApi = {
  /**
   * Retrieves data through GET /notifications. Returns the records and pagination information
   * from the response. Receives params.
   */
  async list(params = {}) {
    const response = await api.get('/notifications', { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },
  /**
   * Updates data through PATCH /notifications/{id}/read. Returns the data inside the server
   * response. Receives id.
   */
  async markRead(id) {
    const response = await api.patch(`/notifications/${id}/read`);
    return unwrap(response);
  },
};

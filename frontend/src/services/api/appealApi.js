/** Connects appeal operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const appealApi = {
  /**
   * Sends data through POST /appeals. Returns the data inside the server response. Receives
   * payload.
   */
  async submit(payload) { const response = await api.post('/appeals', payload); return unwrap(response); },
  /**
   * Sends data through POST /appeals/status. Returns the data inside the server response.
   * Receives credentials.
   */
  async status(credentials) { const response = await api.post('/appeals/status', credentials); return unwrap(response); },
  /**
   * Retrieves data through GET /admin/appeals. Returns the records and pagination information
   * from the response. Receives params.
   */
  async list(params = {}) { const response = await api.get('/admin/appeals', { params }); return { items: unwrap(response), meta: unwrapMeta(response) }; },
  /**
   * Updates data through PATCH /admin/appeals/{id}. Returns the data inside the server
   * response. Receives id, payload.
   */
  async decide(id, payload) { const response = await api.patch(`/admin/appeals/${id}`, payload); return unwrap(response); },
};

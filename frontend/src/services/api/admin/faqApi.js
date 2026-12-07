/** Connects faq operations to Laravel through the shared API client and response helpers. */

import { api, unwrap } from '@/services/api/client';

export const faqApi = {
  /**
   * Retrieves data through GET /admin/faqs. Returns the data inside the server response.
   */
  async list() {
    const response = await api.get('/admin/faqs');
    return unwrap(response) ?? [];
  },

  /**
   * Sends data through POST /admin/faqs. Returns the data inside the server response. Receives
   * payload.
   */
  async create(payload) {
    const response = await api.post('/admin/faqs', payload);
    return unwrap(response);
  },

  /**
   * Updates data through PATCH /admin/faqs/{id}. Returns the data inside the server response.
   * Receives id, payload.
   */
  async update(id, payload) {
    const response = await api.patch(`/admin/faqs/${id}`, payload);
    return unwrap(response);
  },

  /**
   * Requests removal through data through DELETE /admin/faqs/{id}. Receives id.
   */
  async remove(id) {
    await api.delete(`/admin/faqs/${id}`);
  },
};

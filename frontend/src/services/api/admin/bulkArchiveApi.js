/** Connects bulk archive operations to Laravel through the shared API client and response helpers. */

import { api, unwrap } from '@/services/api/client';

export const bulkArchiveApi = {
  /**
   * Sends data through POST /admin/records/{resource}/bulk-archive. Returns the data inside the
   * server response. Receives resource, ids, reason.
   */
  async archive(resource, ids, reason) {
    const response = await api.post(`/admin/records/${resource}/bulk-archive`, {
      ids,
      ...(typeof reason === 'string' ? (reason ? { reason } : {}) : reason),
    });
    return unwrap(response);
  },
};

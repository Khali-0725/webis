/** Connects audit log operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const auditLogApi = {
  /** GET /api/provider/audit-logs */
  async list(params = {}) {
    const response = await api.get('/provider/audit-logs', { params });
    return { items: unwrap(response) ?? [], meta: unwrapMeta(response) };
  },
  /**
   * Downloads the signed-in provider's audit log as CSV.
   */
  async export(params) {
    const path = '/provider/audit-logs/export';
    const response = await api.get(path, { params, responseType: 'blob' });
    return response.data;
  },
};

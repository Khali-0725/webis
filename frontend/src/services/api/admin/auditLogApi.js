/** Connects audit log operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const auditLogApi = {
  /** GET /api/admin/audit-logs */
  async list(params = {}, provider = false) {
    const response = await api.get(provider ? '/provider/audit-logs' : '/admin/audit-logs', { params });
    return { items: unwrap(response) ?? [], meta: unwrapMeta(response) };
  },
  /**
   * Handles export for audit log. Receives params, provider.
   */
  async export(params, provider = false) {
    const path = provider ? '/provider/audit-logs/export' : '/admin/audit-logs/export';
    const response = await api.get(path, { params, responseType: 'blob' });
    return response.data;
  },
};

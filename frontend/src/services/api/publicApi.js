/** Connects public operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const publicApi = {
  /**
   * Retrieves data through GET /announcement. Returns the data inside the server response.
   */
  async announcement() {
    const response = await api.get('/announcement');
    return unwrap(response);
  },
  /**
   * Retrieves data through GET /faqs. Returns the data inside the server response.
   */
  async faqs() {
    const response = await api.get('/faqs');
    return unwrap(response) ?? [];
  },
  /** GET /api/barangays */
  async listBarangays() {
    const response = await api.get('/barangays');
    return unwrap(response);
  },

  /** GET /api/service-categories */
  async listCategories() {
    const response = await api.get('/service-categories');
    return unwrap(response);
  },

  /** GET /api/services */
  async searchServices(params = {}) {
    const response = await api.get('/services', { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },

  /** GET /api/services/{id} */
  async getService(id) {
    const response = await api.get(`/services/${id}`);
    return unwrap(response);
  },

  /** GET /api/providers/{id} */
  async getProvider(id) {
    const response = await api.get(`/providers/${id}`);
    return unwrap(response);
  },

  /** GET /api/providers */
  async listProviders(params = {}) {
    const response = await api.get('/providers', { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },
  /**
   * Retrieves data through GET /providers-map. Returns the data inside the server response.
   * Receives params.
   */
  async providerMap(params = {}) {
    const response = await api.get('/providers-map', { params });
    return unwrap(response) ?? [];
  },
};

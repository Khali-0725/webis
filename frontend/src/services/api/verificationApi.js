/** Connects verification operations to Laravel through the shared API client and response helpers. */

import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const verificationApi = {
  /** POST /api/provider/verification/documents */
  async uploadDocument(formData) {
    const response = await api.post('/provider/verification/documents', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return unwrap(response);
  },

  /**
   * Retrieves data through GET /provider/verification. Returns the data inside the server
   * response.
   */
  async deleteDocument(id) {
    return unwrap(await api.delete('/provider/verification/documents/' + id));
  },

  async myStatus() {
    const response = await api.get('/provider/verification');
    return unwrap(response);
  },

  /**
   * Retrieves data through GET /files/verification-document/{documentId}. Returns the response
   * body. Receives documentId.
   */
  async previewDocument(documentId) {
    const response = await api.get(`/files/verification-document/${documentId}`, { responseType: 'blob' });
    return response.data;
  },

  /** GET /api/admin/verification/documents?status= */
  async listDocuments(params = {}) {
    const response = await api.get('/admin/verification/documents', { params });
    return { items: unwrap(response) ?? [], meta: unwrapMeta(response) };
  },

  /** PATCH /api/admin/verification/documents/{document}/approve */
  async approveDocument(documentId) {
    const response = await api.patch(`/admin/verification/documents/${documentId}/approve`);
    return unwrap(response);
  },

  /** PATCH /api/admin/verification/documents/{document}/reject */
  async rejectDocument(documentId, reason) {
    const response = await api.patch(`/admin/verification/documents/${documentId}/reject`, typeof reason === 'string' ? { reason } : reason);
    return unwrap(response);
  },

  /**
   * Updates data through PATCH /admin/verification/documents/{documentId}/request-replacement.
   * Returns the data inside the server response. Receives documentId.
   */
  async requestReplacement(documentId) {
    const response = await api.patch(`/admin/verification/documents/${documentId}/request-replacement`);
    return unwrap(response);
  },

  /**
   * Retrieves data through GET /admin/verification/providers. Returns the records and
   * pagination information from the response. Receives params.
   */
  async listProviders(params = {}) {
    const response = await api.get('/admin/verification/providers', { params });
    return { items: unwrap(response) ?? [], meta: unwrapMeta(response) };
  },

  /**
   * Updates data through PATCH /admin/verification/providers/{providerId}/approve. Returns the
   * data inside the server response. Receives providerId.
   */
  async approveProvider(providerId) {
    const response = await api.patch(`/admin/verification/providers/${providerId}/approve`);
    return unwrap(response);
  },

  /**
   * Sends data through POST /admin/verification/documents/bulk. Returns the data inside the
   * server response. Receives documentIds, action, reason.
   */
  async bulk(documentIds, action, reason) {
    const response = await api.post('/admin/verification/documents/bulk', {
      document_ids: documentIds,
      action,
      ...(typeof reason === 'string' ? { reason } : reason),
    });
    return unwrap(response);
  },
};

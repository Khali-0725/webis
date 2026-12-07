import { api, unwrap, unwrapMeta } from '@/services/api/client';

export const reviewApi = {
  async adminList(params = {}) { const response = await api.get('/admin/reviews', { params }); return { items: unwrap(response), meta: unwrapMeta(response) }; },
  async adminVisibility(id, isVisible, reason) { const response = await api.patch(`/admin/reviews/${id}/visibility`, { is_visible: isVisible, ...(typeof reason === 'string' ? { reason } : reason) }); return unwrap(response); },
  async adminArchive(id, reason) { const response = await api.delete(`/admin/reviews/${id}`, { data: typeof reason === 'string' ? { reason } : reason }); return unwrap(response); },
  async adminRestore(id) { const response = await api.post(`/admin/reviews/${id}/restore`); return unwrap(response); },
  /** GET /api/bookings/{id}/review */
  async forBooking(bookingId) {
    const response = await api.get(`/bookings/${bookingId}/review`);
    return unwrap(response);
  },

  /** POST /api/bookings/{id}/review */
  async submit(bookingId, { rating, comment }) {
    const response = await api.post(`/bookings/${bookingId}/review`, { rating, comment });
    return unwrap(response);
  },

  /** GET /api/me/reviews */
  async myReviews(params = {}) {
    const response = await api.get('/me/reviews', { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },

  /** GET /api/provider/reviews */
  async providerReviews(params = {}) {
    const response = await api.get('/provider/reviews', { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },

  /** GET /api/providers/{id}/reviews */
  async forProvider(providerProfileId, params = {}) {
    const response = await api.get(`/providers/${providerProfileId}/reviews`, { params });
    return { items: unwrap(response), meta: unwrapMeta(response) };
  },

};

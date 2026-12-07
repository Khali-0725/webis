/** Connects availability operations to Laravel through the shared API client and response helpers. */

import { api, unwrap } from '@/services/api/client';

export const availabilityApi = {
  /**
   * Retrieves data through GET /provider/holidays. Returns the data inside the server response.
   * Receives year.
   */
  async holidays(year) {
    const response = await api.get('/provider/holidays', { params: { year } });
    return unwrap(response);
  },
  /**
   * Updates data through PATCH /provider/holidays. Returns the data inside the server response.
   * Receives excludeAllHolidays, confirmExistingBookings.
   */
  async updateHolidays(excludeAllHolidays, confirmExistingBookings = false) {
    const response = await api.patch('/provider/holidays', {
      exclude_all_holidays: excludeAllHolidays,
      confirm_existing_bookings: confirmExistingBookings,
    });
    return unwrap(response);
  },
  /** GET /api/provider/availability/rules */
  async getRules() {
    const response = await api.get('/provider/availability/rules');
    return unwrap(response);
  },

  /** PUT /api/provider/availability/rules */
  async updateRules(rules) {
    const response = await api.put('/provider/availability/rules', { rules });
    return unwrap(response);
  },

  /** GET /api/provider/availability/exceptions */
  async listExceptions() {
    const response = await api.get('/provider/availability/exceptions');
    return unwrap(response);
  },

  /** POST /api/provider/availability/exceptions */
  async createException(payload) {
    const response = await api.post('/provider/availability/exceptions', payload);
    return unwrap(response);
  },

  /** DELETE /api/provider/availability/exceptions/{id} */
  async deleteException(id) {
    const response = await api.delete(`/provider/availability/exceptions/${id}`);
    return unwrap(response);
  },

  /** PATCH /api/provider/availability/exceptions/{id} */
  async updateException(id, payload) {
    const response = await api.patch(`/provider/availability/exceptions/${id}`, payload);
    return unwrap(response);
  },
};

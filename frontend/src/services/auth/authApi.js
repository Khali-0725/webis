/** Integrates auth with the frontend application. */

import { api, unwrap, resetCsrfCookie } from '@/services/api/client';

function registrationPayload({ certificates, resume, ...fields }) {
  if (!certificates?.length && !resume) return fields;

  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) {
    if (value != null) form.append(key, typeof value === 'boolean' ? Number(value) : value);
  }
  certificates?.forEach(({ type, file }, index) => {
    form.append('certificates[' + index + '][type]', type);
    form.append('certificates[' + index + '][file]', file);
  });
  if (resume) form.append('resume', resume);
  return form;
}

export const authApi = {
  /** POST /api/auth/register */
  async register(payload) {
    const response = await api.post('/auth/register', registrationPayload(payload));

    return unwrap(response);
  },

  /** POST /api/auth/login */
  async login({ email, password, remember = false }) {
    const response = await api.post('/auth/login', { email, password, remember });

    return unwrap(response);
  },

  /**
   * POST /api/auth/google
   *
   * `role` is only meaningful the first time this Google identity signs in -
   * it decides the role of the account *if one has to be created*. Omit it
   * (LoginPage) to only ever sign in to an existing account.
   */
  async google(payload) {
    const response = await api.post('/auth/google', registrationPayload(payload));

    return unwrap(response);
  },

  /** POST /api/auth/logout */
  async logout() {
    await api.post('/auth/logout');
    resetCsrfCookie();
  },

  /**
   * Sends data through POST /me/password. Returns the data inside the server response. Receives
   * payload.
   */
  async setPassword(payload) {
    const response = await api.post('/me/password', payload);
    return unwrap(response);
  },

  /** POST /api/auth/forgot-password */
  async forgotPassword({ email }) {
    const response = await api.post('/auth/forgot-password', { email });

    return unwrap(response);
  },

  /** POST /api/auth/verify-reset-code */
  async verifyResetCode({ email, code }) {
    const response = await api.post('/auth/verify-reset-code', { email, code });

    return unwrap(response);
  },

  /** POST /api/auth/reset-password */
  async resetPassword(payload) {
    const response = await api.post('/auth/reset-password', payload);

    return unwrap(response);
  },

  /**
   * GET /api/auth/me
   *
   * Called once on boot. A 401 here is the normal "not signed in" answer, not
   * an error, so it resolves to null rather than throwing.
   */
  async me() {
    try {
      const response = await api.get('/auth/me');

      return unwrap(response);
    } catch (error) {
      if (error?.status === 401 && !error?.errors?.session) return null;

      throw error;
    }
  },
};

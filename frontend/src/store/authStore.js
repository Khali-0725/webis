/** Maintains the application state shared between components and hooks. */

import { create } from 'zustand';

/**
 * Session state.
 *
 * Holds only what the current user is - never a token, never a permission
 * list the server has not confirmed. The server remains the authority; this
 * store exists so the UI can render the right shell without a round trip.
 */
export const useAuthStore = create((set) => ({
  user: null,
  sessionEndedMessage: null,
  /** 'idle' | 'loading' | 'ready' - `ready` means the boot check has finished. */
  status: 'idle',

  /**
   * Sets the user. Receives user.
   */
  setUser: (user) => set({ user, status: 'ready', sessionEndedMessage: null }),
  /**
   * Clears the user.
   */
  clearUser: () => set({ user: null, status: 'ready', sessionEndedMessage: null }),
  /**
   * Sets the session ended message. Receives message.
   */
  setSessionEndedMessage: (message) => set({ sessionEndedMessage: message }),
  /**
   * Sets the status. Receives status.
   */
  setStatus: (status) => set({ status }),
}));

/**
 * Selects the is authenticated. Receives state.
 */
export const selectIsAuthenticated = (state) => state.user !== null;
/**
 * Selects the role. Receives state.
 */
export const selectRole = (state) => state.user?.role ?? null;

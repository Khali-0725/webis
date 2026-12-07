/** Connects query client operations to Laravel through the shared API client and response helpers. */

import { QueryClient } from '@tanstack/react-query';

/**
 * Shared query client.
 *
 * A 401 is never retried: it means the session is gone, and hammering the API
 * only produces more 401s. Same for 403/404/422 - those are decisions, not
 * transient failures.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      /**
       * Handles retry for query client. Receives failureCount, error.
       */
      retry: (failureCount, error) => {
        const status = error?.status ?? 0;

        if ([401, 403, 404, 422].includes(status)) return false;

        return failureCount < 2;
      },
      staleTime: 30_000,
      refetchOnWindowFocus: false,
    },
    mutations: {
      retry: false,
    },
  },
});

/** Query keys live in one place so invalidation can never drift. */
export const queryKeys = {
  auth: {
    me: ['auth', 'me'],
  },
  health: ['health'],
  admin: {
    /**
     * Handles users for query client. Receives params.
     */
    users: (params) => ['admin', 'users', params],
    /**
     * Handles user for query client. Receives id.
     */
    user: (id) => ['admin', 'users', id],
    /**
     * Handles verification documents for query client. Receives status.
     */
    verificationDocuments: (status) => ['admin', 'verification-documents', status],
    categories: ['admin', 'categories'],
    /**
     * Handles providers for query client. Receives params.
     */
    providers: (params) => ['admin', 'providers', params],
    /**
     * Handles provider for query client. Receives id.
     */
    provider: (id) => ['admin', 'providers', id],
    /**
     * Handles services for query client. Receives params.
     */
    services: (params) => ['admin', 'services', params],
    barangays: ['admin', 'barangays'],
    /**
     * Handles violations for query client. Receives params.
     */
    violations: (params) => ['admin', 'violations', params],
    /**
     * Handles violation for query client. Receives id.
     */
    violation: (id) => ['admin', 'violations', id],
    /**
     * Handles reports for query client. Receives params.
     */
    reports: (params) => ['admin', 'reports', params],
    /**
     * Handles audit logs for query client. Receives params.
     */
    auditLogs: (params) => ['admin', 'audit-logs', params],
    settings: ['admin', 'settings'],
    analyticsSummary: ['admin', 'analytics', 'summary'],
    analyticsBookingsOverTime: ['admin', 'analytics', 'bookings-over-time'],
    analyticsEarningsOverTime: ['admin', 'analytics', 'earnings-over-time'],
    analyticsBookingsByCategory: ['admin', 'analytics', 'bookings-by-category'],
    analyticsTopProviders: ['admin', 'analytics', 'top-providers'],
    analyticsPaymentSummary: ['admin', 'analytics', 'payment-summary'],
  },
  public: {
    barangays: ['barangays'],
    categories: ['categories'],
    /**
     * Handles services for query client. Receives params.
     */
    services: (params) => ['services', params],
    /**
     * Handles service for query client. Receives id.
     */
    service: (id) => ['services', id],
    /**
     * Handles providers for query client. Receives params.
     */
    providers: (params) => ['providers', params],
    /**
     * Handles provider for query client. Receives id.
     */
    provider: (id) => ['providers', id],
    /**
     * Handles provider reviews for query client. Receives id, params.
     */
    providerReviews: (id, params) => ['providers', id, 'reviews', params],
  },
  provider: {
    profile: ['provider', 'profile'],
    workExperiences: ['provider', 'work-experiences'],
    services: ['provider', 'services'],
    availabilityRules: ['provider', 'availability', 'rules'],
    availabilityExceptions: ['provider', 'availability', 'exceptions'],
    paymentMethods: ['provider', 'payment-methods'],
    /**
     * Handles reviews for query client. Receives params.
     */
    reviews: (params) => ['provider', 'reviews', params],
    earningsSummary: ['provider', 'earnings', 'summary'],
    earningsOverTime: ['provider', 'earnings', 'over-time'],
  },
  bookings: {
    /**
     * Handles list for query client. Receives params.
     */
    list: (params) => ['bookings', params],
    /**
     * Handles detail for query client. Receives id.
     */
    detail: (id) => ['bookings', id],
    /**
     * Handles availability for query client. Receives providerId, date.
     */
    availability: (providerId, date) => ['bookings', 'availability', providerId, date],
  },
  conversations: {
    list: ['conversations'],
    /**
     * Handles messages for query client. Receives id.
     */
    messages: (id) => ['conversations', id, 'messages'],
    unreadCount: ['conversations', 'unread-count'],
  },
  payments: {
    /**
     * Handles for booking for query client. Receives bookingId.
     */
    forBooking: (bookingId) => ['payments', 'booking', bookingId],
    /**
     * Handles list for query client. Receives params.
     */
    list: (params) => ['payments', params],
  },
  reviews: {
    /**
     * Handles mine for query client. Receives params.
     */
    mine: (params) => ['reviews', 'mine', params],
    /**
     * Handles for booking for query client. Receives bookingId.
     */
    forBooking: (bookingId) => ['reviews', 'booking', bookingId],
  },
};

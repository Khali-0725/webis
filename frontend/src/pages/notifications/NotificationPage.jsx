/** Implements the notification screen and connects its controls to the relevant data and actions. */

import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { notificationApi } from '@/services/api/notificationApi';
import { useAuth } from '@/hooks/useAuth';
import { ROLES } from '@/constants';

/**
 * Renders the notification screen. It calls notificationApi.list and notificationApi.markRead,
 * reads cached query results and their loading or error state, tracks requests that change
 * data.
 */
export default function NotificationPage() {
  const [page, setPage] = useState(1);
  const queryClient = useQueryClient();
  const { role, user } = useAuth();
  const isSuperAdmin = role === ROLES.SUPER_ADMIN;
  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: ['notifications', user?.id, page],
    /**
     * Loads the data associated with this query key. It calls notificationApi.list.
     */
    queryFn: () => notificationApi.list({ page }),
    refetchInterval: 30000,
  });
  const readMutation = useMutation({
    mutationFn: notificationApi.markRead,
    /**
     * Updates the interface after the request succeeds. It marks related queries for refresh.
     */
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['notifications', user?.id] });
    },
  });

  return (
    <Card title="Notifications">
      {!isSuperAdmin && role !== ROLES.ADMIN && <Link to={`/${role}/messages`} className="mb-4 inline-block text-sm font-medium text-brand hover:underline">View messages</Link>}
      {isPending && <LoadingState label="Loading notifications…" />}
      {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}
      {!isPending && !isError && data.items.length === 0 && <EmptyState title="No notifications yet" description={isSuperAdmin ? 'Admin account and password changes will appear here.' : 'Booking and payment updates will appear here.'} />}
      {!isPending && !isError && data.items.length > 0 && (
        <ul className="divide-y divide-line">
          {data.items.map((item) => (
            <li key={item.id} className={`py-4 ${item.read_at ? '' : 'font-semibold'}`}>
              {isSuperAdmin ? (
                <details onToggle={(event) => {
                  if (event.currentTarget.open && !item.read_at) readMutation.mutate(item.id);
                }}>
                  <summary className="cursor-pointer text-ink hover:text-brand">{item.data?.message}</summary>
                  <p className="mt-1 text-xs font-normal text-ink-muted">
                    {new Date(item.created_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila', timeZoneName: 'short' })}
                  </p>
                </details>
              ) : (
                <>
                  <Link to={item.data?.url || '#'} onClick={() => !item.read_at && readMutation.mutate(item.id)} className="text-ink hover:text-brand">
                    {item.data?.message || 'Account update'}
                  </Link>
                  <p className="mt-1 text-xs font-normal text-ink-muted">{new Date(item.created_at).toLocaleString()}</p>
                </>
              )}
            </li>
          ))}
        </ul>
      )}
      <Pagination meta={data?.meta} onChange={setPage} />
    </Card>
  );
}

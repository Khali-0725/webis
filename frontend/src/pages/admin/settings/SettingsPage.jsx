/** Implements the settings screen and connects its controls to the relevant data and actions. */

import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Alert } from '@/components/ui/Alert';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { settingsApi } from '@/services/api/admin/settingsApi';
import { fieldError } from '@/services/api/client';
import { queryKeys } from '@/services/api/queryClient';
import CmsPage from '@/pages/admin/cms/CmsPage';

const KNOWN_KEYS = [
  { key: 'platform.name', label: 'Platform name', defaultValue: 'SERBISYOLINK' },
  { key: 'booking.min_lead_hours', label: 'Minimum booking lead time (hours)', defaultValue: '0' },
  { key: 'booking.max_advance_days', label: 'Maximum booking advance (days)', defaultValue: '30' },
];

/**
 * Renders the settings screen. It calls settingsApi.list and settingsApi.update, reads cached
 * query results and their loading or error state, tracks requests that change data.
 */
export default function SettingsPage() {
  const queryClient = useQueryClient();
  const [notice, setNotice] = useState(null);
  const [values, setValues] = useState(null);
  const [syncedAt, setSyncedAt] = useState(0);

  const { data: rows, dataUpdatedAt, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.settings,
    queryFn: settingsApi.list,
  });

  if (rows && dataUpdatedAt !== syncedAt) {
    const map = Object.fromEntries(rows.map((r) => [r.key, r.value]));
    setValues(Object.fromEntries(KNOWN_KEYS.map(({ key, defaultValue }) => [key, map[key] ?? defaultValue])));
    setSyncedAt(dataUpdatedAt);
  }

  const updateMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls settingsApi.update. Receives
     * settings.
     */
    mutationFn: (settings) => settingsApi.update(settings),
    /**
     * Updates the interface after the request succeeds. It marks related queries for refresh.
     */
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: queryKeys.admin.settings });
      setNotice({ tone: 'success', message: 'Settings updated.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => {
      if (!err?.errors) setNotice({ tone: 'error', message: err?.message ?? 'Failed to update settings.' });
    },
  });

  /**
   * Handles the submit. Receives event.
   */
  const handleSubmit = (event) => {
    event.preventDefault();
    setNotice(null);
    updateMutation.mutate(KNOWN_KEYS.map(({ key }) => ({ key, value: values[key] })));
  };

  if (isPending || !values) return <LoadingState label="Loading settings…" />;
  if (isError) return <ErrorState description={error?.message} onRetry={() => refetch()} />;

  return (
    <div className="space-y-6">
      <Card title="Platform Settings">
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      <form onSubmit={handleSubmit} className="space-y-4">
        {KNOWN_KEYS.map(({ key, label }, index) => (
          <Input
            key={key}
            label={label}
            value={values[key] ?? ''}
            error={fieldError(updateMutation.error, `settings.${index}.value`)}
            onChange={(e) => setValues({ ...values, [key]: e.target.value })}
          />
        ))}
        <Button type="submit" loading={updateMutation.isPending}>
          Save settings
        </Button>
      </form>
      </Card>
      <section aria-labelledby="content-management-heading">
        <div className="mb-3">
          <h2 id="content-management-heading" className="text-lg font-semibold text-navy-800">Content management &amp; backups</h2>
          <p className="mt-1 text-sm text-ink-muted">Edit public content and download a backup of platform configuration data.</p>
        </div>
        <CmsPage />
      </section>
    </div>
  );
}

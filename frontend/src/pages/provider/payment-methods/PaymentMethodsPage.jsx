/** Implements the payment methods screen and connects its controls to the relevant data and actions. */

import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Alert } from '@/components/ui/Alert';
import { Textarea } from '@/components/ui/Select';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { fieldError } from '@/services/api/client';
import { paymentMethodApi } from '@/services/api/paymentMethodApi';
import { useAuth } from '@/hooks/useAuth';
import { queryKeys } from '@/services/api/queryClient';

/**
 * Fetches and displays the signed-in provider’s saved payment information.
 * Uses an account-specific query key and updates that cache after a successful save.
 */
export default function PaymentMethodsPage() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const key = [...queryKeys.provider.paymentMethods, 'information', user?.id];
  const information = useQuery({ queryKey: key, queryFn: paymentMethodApi.information });

  return (
    <Card title="Payment Information">
      {information.isPending && <LoadingState label="Loading payment information…" />}
      {information.isError && <ErrorState description={information.error?.message} onRetry={information.refetch} />}
      {information.isSuccess && <PaymentInformationForm information={information.data} onSaved={(data) => queryClient.setQueryData(key, data)} />}
    </Card>
  );
}

/**
 * Shows the saved account holder, account number, instructions, and optional QR preview.
 * Submits the edited fields through paymentMethodApi and displays validation feedback.
 */
function PaymentInformationForm({ information, onSaved }) {
  const [name, setName] = useState(information?.account_name ?? '');
  const [number, setNumber] = useState(information?.account_number ?? '');
  const [instructions, setInstructions] = useState(information?.instructions ?? '');
  const [online, setOnline] = useState(information?.accepts_online_payments ?? false);
  const mutation = useMutation({ mutationFn: paymentMethodApi.saveInformation, onSuccess: onSaved });

  /**
   * Handles submit for payment methods. Receives event.
   */
  function submit(event) {
    event.preventDefault();
    const fileInput = event.currentTarget.elements.qr_image;
    mutation.mutate({
      account_name: name.trim(), account_number: number.trim(),
      instructions: instructions.trim(), qr_image: fileInput.files?.[0],
      ...(information?.qr_image_url ? { accepts_online_payments: online } : {}),
    }, { onSuccess: (saved) => { fileInput.value = ''; setOnline(Boolean(saved?.accepts_online_payments)); } });
  }

  return (
    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
      {mutation.isSuccess && <Alert className="sm:col-span-2" tone="success">Payment information saved.</Alert>}
      {mutation.isError && <Alert className="sm:col-span-2" tone="error">{mutation.error?.message}</Alert>}
      <Input label="Account Holder Name" value={name} onChange={(event) => setName(event.target.value)}
        required maxLength={150} error={fieldError(mutation.error, 'account_name')} />
      <Input label="Account Number" value={number} onChange={(event) => setNumber(event.target.value)}
        required inputMode="numeric" autoComplete="off" pattern="[0-9]{4,34}" maxLength={34}
        hint={information?.account_ref_masked ? 'Saved reference: ' + information.account_ref_masked : 'Only the last four digits are shown to clients.'}
        error={fieldError(mutation.error, 'account_number')} />
      <Textarea label="Payment Account Details" className="sm:col-span-2" rows={3} value={instructions}
        onChange={(event) => setInstructions(event.target.value)} maxLength={1000}
        hint="Instructions for clients with an eligible online booking. Keep private account numbers out of this field."
        error={fieldError(mutation.error, 'instructions')} />
      {information?.qr_image_url && <img src={information.qr_image_url} alt="Saved payment QR code"
        className="h-24 w-24 rounded-lg border border-line object-contain" crossOrigin="use-credentials" />}
      <Input name="qr_image" label="Payment QR Code" type="file" accept="image/jpeg,image/png,image/webp"
        hint="Add a QR code to accept new online payments. Leave blank to keep your saved QR."
        error={fieldError(mutation.error, 'qr_image')} />
      {information?.qr_image_url && <div className="sm:col-span-2">
        <Button variant="outline" aria-pressed={online} onClick={() => setOnline(!online)}>
          {online ? "Pause online payments" : "Enable online payments"}
        </Button>
        <p className="mt-1 text-xs text-ink-muted">Save payment information to apply this setting to new bookings.</p>
      </div>}
      <div className="sm:col-span-2"><Button type="submit" loading={mutation.isPending}>Save payment information</Button></div>
    </form>
  );
}

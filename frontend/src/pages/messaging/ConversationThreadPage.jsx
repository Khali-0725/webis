/** Implements the conversation thread screen and connects its controls to the relevant data and actions. */

import { useEffect, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Alert } from '@/components/ui/Alert';
import { Avatar } from '@/components/ui/Avatar';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Modal } from '@/components/ui/Modal';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { conversationApi } from '@/services/api/conversationApi';
import { queryKeys } from '@/services/api/queryClient';
import { POLL_FAST } from '@/services/realtime/echo';
import { useAuth } from '@/hooks/useAuth';
import { cn } from '@/utils/cn';
import { ROLES } from '@/constants';
import { formatPresence } from '@/utils/presence';

const QUICK_REPLIES = {
  [ROLES.CLIENT]: [
    'What time will you arrive?',
    'Is the schedule still available?',
    'Can we reschedule this booking?',
    'How much will this cost in total?',
    "I'm running a few minutes late.",
    'Thank you, see you then!',
  ],
  [ROLES.PROVIDER]: [
    "I'm on my way, arriving in about 15 minutes.",
    "I've arrived at the location.",
    'Could you confirm the exact address or a nearby landmark?',
    'Sorry, I need to reschedule. Are you free another day?',
    'The service is complete. Thank you for booking!',
    'Please check the QR code for payment details.',
  ],
};

/**
 * Renders the conversation thread screen. It calls conversationApi.list and
 * conversationApi.listMessages, reads cached query results and their loading or error state,
 * tracks requests that change data.
 */
export default function ConversationThreadPage() {
  const { id } = useParams();
  const queryClient = useQueryClient();
  const { role } = useAuth();
  const [body, setBody] = useState('');
  const [confirmPrompt, setConfirmPrompt] = useState(null);
  const [formError, setFormError] = useState(null);
  const [prohibitedError, setProhibitedError] = useState(null);
  const bottomRef = useRef(null);
  const conversationQuery = useQuery({
    queryKey: queryKeys.conversations.list,
    queryFn: conversationApi.list,
    refetchInterval: 30_000,
  });

  const messagesQuery = useQuery({
    queryKey: queryKeys.conversations.messages(id),
    /**
     * Loads the data associated with this query key. It calls conversationApi.listMessages.
     */
    queryFn: () => conversationApi.listMessages(id),
    refetchInterval: POLL_FAST,
  });

  // Always jump to the newest message - on first load, after sending, and
  // on every poll tick that brings in a new one. A plain top-to-bottom list
  // is far less fragile than the flex-col-reverse "anchor to bottom" trick,
  // which only works when nothing else in the DOM order fights it.
  useEffect(() => {
    bottomRef.current?.scrollIntoView({ block: 'end' });
  }, [messagesQuery.data]);

  useEffect(() => {
    conversationApi.markRead(id).then(() => {
      queryClient.invalidateQueries({ queryKey: queryKeys.conversations.list });
      queryClient.invalidateQueries({ queryKey: queryKeys.conversations.unreadCount });
      queryClient.invalidateQueries({ queryKey: queryKeys.conversations.messages(id) });
    });
  }, [id, queryClient]);

  // The composer doubles as the editor: `editing` holds the message being
  // edited, and Send becomes Save until it is cleared.
  const [editing, setEditing] = useState(null);
  const [pendingUnsend, setPendingUnsend] = useState(null);

  /**
   * Handles refresh thread for conversation thread. It marks related queries for refresh.
   */
  const refreshThread = () => {
    queryClient.invalidateQueries({ queryKey: queryKeys.conversations.messages(id) });
    queryClient.invalidateQueries({ queryKey: queryKeys.conversations.list });
  };

  const sendMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls conversationApi.updateMessage
     * and conversationApi.sendMessage. Receives text, confirmOverride.
     */
    mutationFn: ({ text, confirmOverride }) =>
      editing
        ? conversationApi.updateMessage(id, editing.id, { body: text, confirm_override: confirmOverride })
        : conversationApi.sendMessage(id, { body: text, confirm_override: confirmOverride }),
    /**
     * Updates the interface after the request succeeds. Receives result.
     */
    onSuccess: (result) => {
      if (result?.requires_confirmation) {
        setConfirmPrompt(body);
        return;
      }

      setBody('');
      setEditing(null);
      setConfirmPrompt(null);
      refreshThread();
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => {
      if (error?.status === 422 && error.message?.includes('inappropriate language')) {
        setProhibitedError(error.message);
      } else {
        setFormError(error?.message ?? 'Failed to send the message.');
      }
    },
  });

  const unsendMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls conversationApi.deleteMessage.
     * Receives messageId.
     */
    mutationFn: (messageId) => conversationApi.deleteMessage(id, messageId),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      setPendingUnsend(null);
      refreshThread();
    },
  });

  /**
   * Handles start editing for conversation thread. Receives message.
   */
  const startEditing = (message) => {
    setEditing(message);
    setBody(message.body);
    setConfirmPrompt(null);
    setFormError(null);
  };

  /**
   * Handles cancel editing for conversation thread.
   */
  const cancelEditing = () => {
    setEditing(null);
    setBody('');
    setConfirmPrompt(null);
  };

  /**
   * Handles the submit. Receives event.
   */
  const handleSubmit = (event) => {
    event.preventDefault();
    setFormError(null);
    if (!body.trim()) return;

    sendMutation.mutate({ text: body, confirmOverride: false });
  };

  /**
   * Handles the send anyway.
   */
  const handleSendAnyway = () => {
    setFormError(null);
    sendMutation.mutate({ text: confirmPrompt, confirmOverride: true });
  };

  if (messagesQuery.isPending) {
    return <LoadingState label="Loading conversation…" className="mt-10" />;
  }

  if (messagesQuery.isError) {
    return (
      <ErrorState
        description={messagesQuery.error?.message}
        onRetry={() => messagesQuery.refetch()}
        className="mt-10"
      />
    );
  }

  // One single chronological timeline, oldest first - never grouped by
  // sender. Sorted explicitly by created_at rather than relying on the
  // page's id order, so this is correct regardless of how the API orders
  // or paginates its response.
  const messages = [...messagesQuery.data.items].sort(
    (a, b) => new Date(a.created_at).getTime() - new Date(b.created_at).getTime(),
  );
  const conversation = conversationQuery.data?.find((item) => item.id === Number(id) || item.id === id);
  const otherParticipant = conversation?.other_participant ?? messages.find((message) => !message.is_mine)?.sender;

  return (
    <Card
      title={<span>Conversation <span className="ml-2 text-xs font-normal text-ink-muted">{formatPresence(otherParticipant)}</span></span>}
      className="flex h-[calc(100dvh-12rem)] min-h-80 flex-col overflow-hidden"
      bodyClassName="flex min-h-0 flex-1 flex-col"
    >
      <div className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto rounded-lg border border-line bg-slate-50 p-4">
        {messages.length === 0 && (
          <p className="text-center text-sm text-ink-muted">No messages yet. Say hello!</p>
        )}
        {messages.map((message) => (
          <div
            key={message.id}
            className={cn('flex w-full items-end gap-2', message.is_mine ? 'justify-end' : 'justify-start')}
          >
            {!message.is_mine && (
              <Avatar
                src={message.sender?.avatar_url}
                initials={message.sender?.initials}
                name={message.sender?.full_name}
                size="sm"
              />
            )}
            <div className={cn('flex max-w-[75%] flex-col', message.is_mine ? 'items-end' : 'items-start')}>
              <p className="mb-0.5 px-1 text-[11px] font-medium text-ink-muted">
                {message.sender?.full_name ?? 'Unknown user'}
              </p>
              <div
                className={cn(
                  'rounded-lg px-3 py-2 text-sm',
                  message.is_mine ? 'bg-navy-700 text-white' : 'bg-white text-ink shadow-sm',
                  message.is_flagged && 'opacity-70',
                )}
              >
                {message.body}
                {message.is_automated && <p className="mt-1 text-[11px] italic opacity-75">Automatic reply</p>}
                {message.is_flagged && (
                  <p className="mt-1 text-[11px] italic opacity-80">Flagged for review</p>
                )}
              </div>
              <div className="mt-0.5 flex items-center gap-2 px-1 text-[11px] text-ink-muted">
                {message.edited_at && <span>edited</span>}
                {message.is_mine && !message.is_automated && (
                  <span className={message.read_at ? 'font-medium text-emerald-600' : ''}>
                    {message.read_at ? 'Read' : 'Sent'}
                  </span>
                )}
                {message.is_mine && !message.is_automated && (
                  <>
                    <button type="button" className="hover:text-ink hover:underline" onClick={() => startEditing(message)}>
                      Edit
                    </button>
                    <button type="button" className="hover:text-navy-700 hover:underline" onClick={() => setPendingUnsend(message)}>
                      Unsend
                    </button>
                  </>
                )}
              </div>
            </div>
            {message.is_mine && (
              <Avatar
                src={message.sender?.avatar_url}
                initials={message.sender?.initials}
                name={message.sender?.full_name}
                size="sm"
              />
            )}
          </div>
        ))}
        <div ref={bottomRef} />
      </div>

      {formError && (
        <Alert tone="error" className="mt-3">
          {formError}
        </Alert>
      )}

      {editing && (
        <Alert tone="info" className="mt-3">
          <div className="flex items-center justify-between gap-3">
            <p>Editing your message.</p>
            <Button size="sm" variant="outline" onClick={cancelEditing}>
              Cancel edit
            </Button>
          </div>
        </Alert>
      )}

      {confirmPrompt && (
        <Alert tone="warning" className="mt-3">
          <p>This looks like it may contain contact information — edit or {editing ? 'save' : 'send'} anyway?</p>
          <div className="mt-2 flex gap-2">
            <Button size="sm" variant="danger" onClick={handleSendAnyway} loading={sendMutation.isPending}>
              {editing ? 'Save anyway' : 'Send anyway'}
            </Button>
            <Button size="sm" variant="outline" onClick={() => setConfirmPrompt(null)}>
              Edit message
            </Button>
          </div>
        </Alert>
      )}

      {QUICK_REPLIES[role]?.length > 0 && (
        <div className="mt-3 flex shrink-0 gap-2 overflow-x-auto pb-1">
          {QUICK_REPLIES[role].map((reply) => (
            <button
              key={reply}
              type="button"
              onClick={() => {
                setBody(reply);
                setConfirmPrompt(null);
              }}
              className="shrink-0 rounded-full border border-line bg-white px-3 py-1.5 text-xs text-ink-muted transition-colors hover:border-navy-300 hover:text-ink"
            >
              {reply}
            </button>
          ))}
        </div>
      )}

      <form onSubmit={handleSubmit} className="mt-3 flex shrink-0 gap-2">
        <input
          type="text"
          value={body}
          onChange={(event) => {
            setBody(event.target.value);
            setConfirmPrompt(null);
          }}
          placeholder="Type a message…"
          maxLength={2000}
          className="h-11 flex-1 rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none"
        />
        <Button type="submit" loading={sendMutation.isPending && !confirmPrompt}>
          {editing ? 'Save' : 'Send'}
        </Button>
      </form>

      <ConfirmDialog
        open={Boolean(pendingUnsend)}
        onClose={() => {
          setPendingUnsend(null);
          unsendMutation.reset();
        }}
        onConfirm={() => unsendMutation.mutate(pendingUnsend.id)}
        title="Unsend this message?"
        confirmLabel="Unsend"
        tone="danger"
        loading={unsendMutation.isPending}
        error={unsendMutation.error?.message}
      >
        <p className="rounded-lg bg-slate-50 p-2 text-sm text-ink">{pendingUnsend?.body}</p>
        <p className="mt-2 text-sm text-ink-muted">It disappears from the conversation for both of you.</p>
      </ConfirmDialog>

      <Modal
        open={Boolean(prohibitedError)}
        onClose={() => setProhibitedError(null)}
        title="This message is prohibited"
        size="sm"
        footer={<Button onClick={() => setProhibitedError(null)}>Edit message</Button>}
      >
        <p className="text-sm text-ink">{prohibitedError}</p>
      </Modal>

    </Card>
  );
}

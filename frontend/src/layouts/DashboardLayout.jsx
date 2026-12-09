import { PasswordChecklist } from '@/components/ui/PasswordChecklist';
/** Provides the shared dashboard layout around the active React Router page. */

import { passwordHint, strongPassword } from '@/utils/passwordPolicy';
import { useCallback, useEffect, useState } from 'react';
import { Link, Outlet, useLocation } from 'react-router-dom';
import { Sidebar } from '@/components/layout/Sidebar';
import { Icon } from '@/components/ui/Icon';
import { useAuth } from '@/hooks/useAuth';
import { useQuery } from '@tanstack/react-query';
import { notificationApi } from '@/services/api/notificationApi';
import { useUnreadCount } from '@/hooks/useUnreadCount';
import { ROLES } from '@/constants';
import { dashboardBackLink } from '@/utils/dashboardBackLink';
import { Modal } from '@/components/ui/Modal';
import { Input } from '@/components/ui/Input';
import { Button } from '@/components/ui/Button';
import { Alert } from '@/components/ui/Alert';
import { authApi } from '@/services/auth/authApi';
import { usePresenceHeartbeat } from '@/hooks/usePresenceHeartbeat';
import { ProviderBookingAlert } from '@/components/layout/ProviderBookingAlert';
import { AuthWelcomeScreen } from '@/components/layout/AuthWelcomeScreen';

/**
 * The shell used by all three portals: fixed navy sidebar on desktop, a
 * slide-over drawer below the lg breakpoint, and a white topbar carrying the
 * page title, notification bell and the signed-in user's name.
 */
export function DashboardLayout({ title }) {
  const { user, role, refreshUser } = useAuth();
  usePresenceHeartbeat();
  const unreadCount = useUnreadCount();
  const canMessage = role === ROLES.CLIENT || role === ROLES.PROVIDER;
  const { data: notifications } = useQuery({
    queryKey: ['notifications', user?.id, 'header'],
    /**
     * Loads the data associated with this query key. It calls notificationApi.list.
     */
    queryFn: () => notificationApi.list({ per_page: 1 }),
    refetchInterval: 30000,
  });
  const notificationCount = notifications?.meta?.unread_count ?? 0;
  const [drawerOpen, setDrawerOpen] = useState(false);
  const location = useLocation();
  const [lastPath, setLastPath] = useState(location.pathname);
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [passwordError, setPasswordError] = useState(null);
  const [savingPassword, setSavingPassword] = useState(false);
  const [authWelcome, setAuthWelcome] = useState(() => sessionStorage.getItem('serbisyolink:auth-welcome') === '1');
  const finishAuthWelcome = useCallback(() => {
    sessionStorage.removeItem('serbisyolink:auth-welcome');
    setAuthWelcome(false);
  }, []);
  const backLink = role === ROLES.PROVIDER && user?.provider_verification_status !== 'approved'
    ? null
    : dashboardBackLink(location.pathname, user?.home_path);

  // Close the drawer whenever the route changes - including on browser
  // back/forward, which no click handler would catch.
  //
  // This is React's "adjust state during render" pattern rather than an effect:
  // an effect would run after paint, briefly showing the drawer over the new
  // page, and calling setState directly inside one is a lint error for that
  // reason. Adjusting here re-renders before anything reaches the screen.
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setDrawerOpen(false);
  }

  /**
   * Saves the password. It calls authApi.setPassword. Receives event.
   */
  const savePassword = async (event) => {
    event.preventDefault();
    setPasswordError(null);
    if (!strongPassword.safeParse(password).success) {
      setPasswordError(strongPassword.safeParse(password).error?.issues[0]?.message ?? passwordHint);
      return;
    }
    if (password !== passwordConfirmation) {
      setPasswordError('Passwords do not match.');
      return;
    }
    setSavingPassword(true);
    try {
      await authApi.setPassword({ password, password_confirmation: passwordConfirmation });
      await refreshUser();
      setPassword('');
      setPasswordConfirmation('');
    } catch (error) {
      setPasswordError(error?.message ?? 'Could not save password.');
    } finally {
      setSavingPassword(false);
    }
  };

  // Close on Escape.
  useEffect(() => {
    if (!drawerOpen) return undefined;

    /**
     * Responds to the key. Receives event.
     */
    const onKey = (event) => event.key === 'Escape' && setDrawerOpen(false);
    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, [drawerOpen]);

  return (
    <div className="min-h-screen bg-canvas">
      {authWelcome && (
        <AuthWelcomeScreen
          user={user}
          onDone={finishAuthWelcome}
        />
      )}
      <a
        href="#main"
        className="sr-only-focusable fixed left-4 top-4 z-50 rounded-lg bg-navy-800 px-4 py-2 text-sm font-semibold text-white"
      >
        Skip to main content
      </a>

      {/* Desktop sidebar */}
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-60 shadow-sidebar lg:block print:hidden">
        <Sidebar />
      </aside>

      {/* Mobile drawer */}
      {drawerOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <button
            type="button"
            aria-label="Close navigation"
            className="absolute inset-0 bg-navy-950/50"
            onClick={() => setDrawerOpen(false)}
          />
          <div className="absolute inset-y-0 left-0 w-64 animate-fade-in shadow-xl">
            <Sidebar onNavigate={() => setDrawerOpen(false)} />
          </div>
        </div>
      )}

      <div className="min-w-0 lg:pl-60 print:pl-0">
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-line bg-white px-4 sm:px-6 print:hidden">
          <div className="flex min-w-0 items-center gap-3">
            <button
              type="button"
              onClick={() => setDrawerOpen(true)}
              className="rounded-lg p-2 text-navy-700 hover:bg-canvas lg:hidden"
              aria-label="Open navigation"
              aria-expanded={drawerOpen}
            >
              <Icon name="menu" />
            </button>
            <h1 className="min-w-0 truncate font-display text-lg font-semibold text-navy-800">{title}</h1>
          </div>

          <div className="flex items-center gap-3">
            {role ? (
              <Link
                to={role === ROLES.SUPER_ADMIN ? '/admin/notifications' : `/${role}/notifications`}
                className="relative rounded-lg p-2 text-navy-700 hover:bg-canvas"
                aria-label={
                  notificationCount + (canMessage ? unreadCount : 0) > 0
                    ? `Notifications, ${notificationCount} updates and ${canMessage ? unreadCount : 0} unread messages`
                    : 'Notifications'
                }
              >
                <Icon name="bell" />
                {notificationCount + (canMessage ? unreadCount : 0) > 0 && (
                  <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-semibold text-white">
                    {notificationCount + (canMessage ? unreadCount : 0) > 99 ? '99+' : notificationCount + (canMessage ? unreadCount : 0)}
                  </span>
                )}
              </Link>
            ) : (
              <button
                type="button"
                disabled
                className="rounded-lg p-2 text-navy-300"
                aria-label="No notifications"
                title="No notifications"
              >
                <Icon name="bell" />
              </button>
            )}
          </div>
        </header>

        <main id="main" className="mx-auto min-w-0 max-w-7xl px-4 py-6 sm:px-6 print:max-w-none print:p-0">
          {backLink && (
            <Link to={backLink.to} className="mb-4 inline-flex min-h-10 items-center text-sm font-medium text-navy-700 hover:underline print:hidden">
              ← {backLink.label}
            </Link>
          )}
          {[ROLES.ADMIN, ROLES.SUPER_ADMIN].includes(role) ? (
            <div className="min-w-0 space-y-5"><Outlet /></div>
          ) : <Outlet />}
        </main>
      </div>
      <Modal
        open={!authWelcome && Boolean(user?.password_setup_required)}
        onClose={() => {}}
        title="Create your SERBISYOLINK password"
        description="Set a password before exploring your dashboard. You can use it to sign in without Google."
      >
        {passwordError && <Alert tone="error" className="mb-4">{passwordError}</Alert>}
        <form onSubmit={savePassword} className="space-y-4">
          <Input label="New password" type="password" autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} hint={passwordHint} required />
          <PasswordChecklist password={password} />
          <Input label="Confirm new password" type="password" autoComplete="new-password" value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} required />
          <Button type="submit" fullWidth loading={savingPassword} disabled={!strongPassword.safeParse(password).success}>Save password</Button>
        </form>
      </Modal>
      <ProviderBookingAlert />
    </div>
  );
}

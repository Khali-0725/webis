/** Implements the login screen and connects its controls to the relevant data and actions. */

import { useCallback, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Alert } from '@/components/ui/Alert';
import { Icon } from '@/components/ui/Icon';
import { Divider } from '@/components/ui/Divider';
import { GoogleButton } from '@/components/ui/GoogleButton';
import { Logo } from '@/components/ui/Logo';
import { useLogin, useGoogleAuth } from '@/hooks/useAuth';
import { useAuthStore } from '@/store/authStore';
import { googleSignInEnabled } from '@/services/auth/googleIdentity';
import { ROLE_HOME } from '@/constants';

const schema = z.object({
  email: z.string().min(1, 'Email address is required.').email('Enter a valid email address.'),
  password: z.string().min(1, 'Password is required.'),
});

/**
 * Renders the login screen. It uses React Router to change screens, uses browser storage.
 */
export default function LoginPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const login = useLogin();
  const googleAuth = useGoogleAuth();
  const [formError, setFormError] = useState(null);
  const [appealEligible, setAppealEligible] = useState(false);
  const resetNotice = Boolean(location.state?.resetSuccess);
  const sessionEndedMessage = useAuthStore((state) => state.sessionEndedMessage);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(schema),
    defaultValues: { email: '', password: '' },
  });

  /**
   * Responds to the submit. It uses React Router to change screens, uses browser storage.
   * Receives values.
   */
  const onSubmit = async (values) => {
    setFormError(null);
    setAppealEligible(false);

    try {
      const user = await login.mutateAsync(values);
      const intended = location.state?.from;

      sessionStorage.setItem('serbisyolink:auth-welcome', '1');
      navigate(intended || ROLE_HOME[user.role] || '/', { replace: true });
    } catch (error) {
      setAppealEligible(error?.status === 403 && /has been suspended/i.test(error?.message ?? ''));
      // Field-level messages from the server win over the generic banner.
      const serverErrors = error?.errors ?? {};
      let attached = false;

      Object.entries(serverErrors).forEach(([field, messages]) => {
        if (['email', 'password'].includes(field)) {
          setError(field, { type: 'server', message: messages[0] });
          attached = true;
        }
      });

      if (!attached) setFormError(error?.message ?? 'Unable to sign in right now.');
    }
  };

  const handleGoogleCredential = useCallback(
    async (credential) => {
      setFormError(null);
      setAppealEligible(false);

      try {
        const user = await googleAuth.mutateAsync({ credential });
        const intended = location.state?.from;

        sessionStorage.setItem('serbisyolink:auth-welcome', '1');
        navigate(intended || ROLE_HOME[user.role] || '/', { replace: true });
      } catch (error) {
        setAppealEligible(error?.status === 403 && /has been suspended/i.test(error?.message ?? ''));
        setFormError(error?.message ?? 'Unable to continue with Google right now.');
      }
    },
    [googleAuth, location.state, navigate],
  );

  return (
    <>
      <div className="mb-6 text-center">
        <Logo className="mb-3 justify-center" />
        <h1 className="font-display text-2xl font-bold text-navy-800">Welcome</h1>
        <p className="mt-1 text-sm text-ink-muted">Sign in to your SERBISYOLINK account</p>
      </div>

      {resetNotice && (
        <Alert tone="success" className="mb-4">
          Your password has been reset. Sign in with your new password.
        </Alert>
      )}

      {(location.state?.sessionExpired || sessionEndedMessage) && (
        <Alert tone="error" className="mb-4">{location.state?.sessionExpired || sessionEndedMessage}</Alert>
      )}

      {formError && (
        <Alert tone="error" className="mb-4">
          {formError}
        </Alert>
      )}

      <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
        <Input
          label="Email Address"
          type="email"
          autoComplete="email"
          placeholder="you@email.com"
          icon={<Icon name="user" className="h-4 w-4" />}
          error={errors.email?.message}
          required
          {...register('email', { onChange: () => setAppealEligible(false) })}
        />

        <Input
          label="Password"
          type="password"
          autoComplete="current-password"
          placeholder="Enter password"
          icon={<Icon name="shield" className="h-4 w-4" />}
          error={errors.password?.message}
          required
          {...register('password')}
        />

        <div className="flex items-center justify-end">
          <Link to="/forgot-password" className="text-sm font-medium text-brand hover:text-brand-600">
            Forgot password?
          </Link>
        </div>
        {appealEligible && <Link to="/appeal" className="block text-sm font-medium text-brand hover:underline">Appeal account</Link>}

        <Button type="submit" fullWidth loading={isSubmitting || login.isPending}>
          Login
        </Button>

        {googleSignInEnabled && (
          <>
            <Divider>Or</Divider>
            <GoogleButton onCredential={handleGoogleCredential} disabled={googleAuth.isPending || isSubmitting} />
          </>
        )}
      </form>

      <p className="mt-6 text-center text-sm text-ink-muted">
        Don&apos;t have an account?{' '}
        <Link to="/register" className="font-semibold text-brand hover:text-brand-600">
          Register
        </Link>
      </p>
    </>
  );
}

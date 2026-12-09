import { PasswordChecklist } from '@/components/ui/PasswordChecklist';
/** Implements the register screen and connects its controls to the relevant data and actions. */

import { passwordHint, strongPassword } from '@/utils/passwordPolicy';
import { useCallback, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useForm, useWatch } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Alert } from '@/components/ui/Alert';
import { Divider } from '@/components/ui/Divider';
import { GoogleButton } from '@/components/ui/GoogleButton';
import { cn } from '@/utils/cn';
import { useRegister, useGoogleAuth } from '@/hooks/useAuth';
import { googleSignInEnabled } from '@/services/auth/googleIdentity';
import { ROLES, ROLE_HOME } from '@/constants';

const schema = z
  .object({
    first_name: z.string().trim().min(2, 'Enter your first name.').max(100),
    last_name: z.string().trim().min(2, 'Enter your last name.').max(100),
    email: z.string().min(1, 'Email address is required.').email('Enter a valid email address.'),
    phone: z
      .string()
      .trim()
      .regex(/^09\d{9}$/, 'Enter 11 digits starting with 09 (e.g. 09171234567).')
      .or(z.literal('')),
    role: z.enum([ROLES.CLIENT, ROLES.PROVIDER]),
    password: strongPassword,
    accepted_provider_agreement: z.boolean().optional(),
    password_confirmation: z.string(),
    accepted_terms: z.literal(true, {
      /**
       * Handles error map for register.
       */
      errorMap: () => ({ message: 'You must accept the terms of use.' }),
    }),
  })
  .refine((data) => data.role !== ROLES.PROVIDER || data.accepted_provider_agreement, {
    path: ['accepted_provider_agreement'],
    message: 'Accept the Provider Agreement to continue.',
  })
  .superRefine((data, context) => {
    if (data.role !== ROLES.CLIENT) return;
    const confirmation = strongPassword.safeParse(data.password_confirmation);
    if (!confirmation.success) {
      for (const issue of confirmation.error.issues) {
        context.addIssue({ ...issue, path: ['password_confirmation'] });
      }
    }
  })
  .refine((data) => data.password === data.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Passwords do not match.',
  });

const ROLE_OPTIONS = [
  { value: ROLES.CLIENT, title: 'I need a service', caption: 'Book verified providers near you' },
  { value: ROLES.PROVIDER, title: 'I offer a service', caption: 'List your skills and get booked' },
];

/**
 * Renders email/password and Google registration. React Hook Form and Zod check the email
 * registration fields, including provider agreement acceptance when the provider role is selected.
 * The auth hooks send the payload to Laravel, store the returned session user, and open their portal.
 */
export default function RegisterPage() {
  const navigate = useNavigate();
  const registerMutation = useRegister();
  const googleAuth = useGoogleAuth();
  const [formError, setFormError] = useState(null);

  const {
    register,
    handleSubmit,
    control,
    setValue,
    setError,
    getValues,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(schema),
    defaultValues: {
      first_name: '',
      last_name: '',
      email: '',
      phone: '',
      role: ROLES.CLIENT,
      password: '',
      password_confirmation: '',
      accepted_terms: false,
      accepted_provider_agreement: false,
    },
  });

  // useWatch, not watch(): watch() returns a fresh function on every render,
  // which the React Compiler cannot memoize safely. useWatch subscribes to the
  // single field and re-renders only when it changes.
  const selectedRole = useWatch({ control, name: 'role' });
  const newPassword = useWatch({ control, name: 'password' });
  const confirmationPassword = useWatch({ control, name: 'password_confirmation' });
  const isClient = selectedRole === ROLES.CLIENT;
  const passwordValid = strongPassword.safeParse(newPassword).success;
  const passwordsMatch = newPassword === confirmationPassword;
  const clientPasswordsValid = passwordValid && passwordsMatch && strongPassword.safeParse(confirmationPassword).success;
  const canSubmitPassword = isClient ? clientPasswordsValid : passwordValid;
  const googlePasswordInvalid = isClient
    ? Boolean(newPassword || confirmationPassword) && !clientPasswordsValid
    : Boolean(newPassword) && !passwordValid;
  const acceptedAgreement = useWatch({ control, name: 'accepted_provider_agreement' });

  /**
   * Sends the validated registration form, attaches backend errors to the affected fields,
   * and routes a successful registration to the new account’s home page.
   */
  const onSubmit = async (values) => {
    setFormError(null);

    try {
      const user = await registerMutation.mutateAsync({
        ...values,
        phone: values.phone || null,
      });

      sessionStorage.setItem('serbisyolink:auth-welcome', '1');
      navigate(ROLE_HOME[user.role] ?? '/', { replace: true });
    } catch (error) {
      const serverErrors = error?.errors ?? {};
      let attached = false;

      Object.entries(serverErrors).forEach(([field, messages]) => {
        setError(field, { type: 'server', message: messages[0] });
        attached = true;
      });

      if (!attached) setFormError(error?.message ?? 'Unable to create your account right now.');
    }
  };

  const handleGoogleCredential = useCallback(
    async (credential) => {
      setFormError(null);

      try {
        const user = await googleAuth.mutateAsync({
          credential,
          role: getValues('role'),
          accepted_provider_agreement: getValues('accepted_provider_agreement'),
          ...(getValues('password') ? {
            password: getValues('password'),
            password_confirmation: getValues('password_confirmation'),
          } : {}),
        });

        sessionStorage.setItem('serbisyolink:auth-welcome', '1');
        navigate(ROLE_HOME[user.role] ?? '/', { replace: true });
      } catch (error) {
        setFormError(error?.errors?.password?.[0] ?? error?.errors?.accepted_provider_agreement?.[0] ?? Object.values(error?.errors ?? {})[0]?.[0] ?? error?.message ?? 'Unable to continue with Google right now.');
      }
    },
    [getValues, googleAuth, navigate],
  );

  return (
    <>
      <div className="mb-6 text-center">
        <h1 className="font-display text-2xl font-bold text-navy-800">Create your account</h1>
        <p className="mt-1 text-sm text-ink-muted">Join SERBISYOLINK in under a minute</p>
      </div>

      {formError && (
        <Alert tone="error" className="mb-4">
          {formError}
        </Alert>
      )}

      <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
        <fieldset>
          <legend className="mb-2 text-sm font-medium text-ink">I am signing up as</legend>
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {ROLE_OPTIONS.map((option) => {
              const active = selectedRole === option.value;

              return (
                <button
                  key={option.value}
                  type="button"
                  aria-pressed={active}
                  onClick={() => setValue('role', option.value, { shouldValidate: true })}
                  className={cn(
                    'rounded-lg border p-3 text-left transition-colors',
                    active
                      ? 'border-navy-600 bg-navy-50 ring-1 ring-navy-600'
                      : 'border-line hover:border-navy-300',
                  )}
                >
                  <span className="block text-sm font-semibold text-navy-800">{option.title}</span>
                  <span className="mt-0.5 block text-xs text-ink-muted">{option.caption}</span>
                </button>
              );
            })}
          </div>
          {errors.role && (
            <p role="alert" className="mt-1 text-xs font-medium text-red-600">
              {errors.role.message}
            </p>
          )}
        </fieldset>

        {selectedRole === ROLES.PROVIDER && (
          <section className="mb-4 space-y-2 rounded-lg border border-line p-4 text-sm">
            <h2 className="font-semibold">Provider Agreement</h2>
            <p>Keep your identity, qualifications, prices, and availability accurate. Honor accepted bookings or communicate changes promptly. Handle client information only as needed to deliver the service, and use the platform respectfully.</p>
            <label className="flex items-start gap-2">
              <input type="checkbox" {...register('accepted_provider_agreement')} />
              I have read and accept the Provider Agreement.
            </label>
            {errors.accepted_provider_agreement && <p role="alert" className="text-red-600">{errors.accepted_provider_agreement.message}</p>}
          </section>
        )}
        {googleSignInEnabled && (
          <>
            <GoogleButton onCredential={handleGoogleCredential} disabled={googleAuth.isPending || isSubmitting || (selectedRole === ROLES.PROVIDER && !acceptedAgreement) || googlePasswordInvalid} />
            <Divider>Or create with email</Divider>
          </>
        )}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Input
            label="First Name"
            autoComplete="given-name"
            error={errors.first_name?.message}
            required
            {...register('first_name')}
          />
          <Input
            label="Last Name"
            autoComplete="family-name"
            error={errors.last_name?.message}
            required
            {...register('last_name')}
          />
        </div>

        <Input
          label="Email Address"
          type="email"
          autoComplete="email"
          placeholder="you@email.com"
          error={errors.email?.message}
          required
          {...register('email')}
        />

        <Input
          label="Mobile Number"
          inputMode="numeric"
          maxLength={11}
          pattern="09[0-9]{9}"
          type="tel"
          autoComplete="tel"
          placeholder="09171234567"
          hint="Optional. Used only for booking coordination."
          error={errors.phone?.message}
          {...register('phone')}
        />

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div className={isClient ? 'min-w-0 space-y-2' : 'contents'}>
            <Input
              label="Password"
              type="password"
              autoComplete="new-password"
              hint={isClient ? undefined : passwordHint}
              error={errors.password?.message}
              required
              {...register('password')}
            />
            <PasswordChecklist password={newPassword} />
          </div>
          <div className={isClient ? 'min-w-0 space-y-2' : 'contents'}>
            <Input
              label="Confirm Password"
              type="password"
              autoComplete="new-password"
              error={errors.password_confirmation?.message}
              required
              {...register('password_confirmation')}
            />
            {isClient && (
              <>
                <PasswordChecklist password={confirmationPassword} label="Confirm Password requirements" />
                <p className={`text-xs ${passwordsMatch ? 'text-emerald-700' : 'text-red-700'}`} role="status">
                  {confirmationPassword && (
                    <>
                      <span aria-hidden="true">{passwordsMatch ? '✓' : '⚠'} </span>
                      {passwordsMatch ? 'Passwords match.' : 'Passwords do not match.'}
                    </>
                  )}
                </p>
              </>
            )}
          </div>
        </div>

        <div>
          <label className="flex cursor-pointer items-start gap-2 text-sm text-ink-muted">
            <input
              type="checkbox"
              className="mt-0.5 h-4 w-4 rounded border-line text-navy-700 focus:ring-brand"
              {...register('accepted_terms')}
            />
            <span>
              I agree to the SERBISYOLINK terms of use and{' '}
              <Link to="/privacy" target="_blank" className="font-medium text-brand hover:text-brand-600">
                privacy notice
              </Link>
              .
            </span>
          </label>
          {errors.accepted_terms && (
            <p role="alert" className="mt-1 text-xs font-medium text-red-600">
              {errors.accepted_terms.message}
            </p>
          )}
        </div>

        <Button type="submit" fullWidth loading={isSubmitting || registerMutation.isPending} disabled={!canSubmitPassword}>
          Create account
        </Button>
      </form>

      <p className="mt-6 text-center text-sm text-ink-muted">
        Already have an account?{' '}
        <Link to="/login" className="font-semibold text-brand hover:text-brand-600">
          Sign in
        </Link>
      </p>
    </>
  );
}

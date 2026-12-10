import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useLocation, useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { loginSchema, type LoginInput, type OtpChallenge } from '@paydesk/shared';
import { useDemoInfo, useLogin, useResendOtp, useVerifyOtp } from '@/api/auth';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { errorMessage } from '@/lib/errors';
import { homePath, useAuth } from './authContext';
import { OtpCodeForm } from './OtpCodeForm';
import { pendingChallenge } from './pendingChallenge';

/**
 * Login + OTP: two steps on one page (spec 6.2). Step 1 checks the password
 * and emails a code; step 2 exchanges the code for a token. An unverified
 * account is sent to the email-verification page instead.
 *
 * On a demo server (GET /demo) the page also offers the shared demo accounts
 * as one-click logins, and shows their code (challenge.demo_code) on screen.
 */
export default function LoginPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const location = useLocation();
  const { signIn } = useAuth();
  const prefill = (location.state as { email?: string } | null)?.email ?? '';
  const from = (location.state as { from?: string } | null)?.from;

  const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
  const [email, setEmail] = useState('');
  const login = useLogin();
  const verify = useVerifyOtp();
  const resend = useResendOtp();
  const demo = useDemoInfo();

  const form = useForm<LoginInput>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: prefill, password: '' },
  });

  async function startLogin(values: LoginInput) {
    const { challenge: next } = await login.mutateAsync(values);
    if (next.purpose === 'email_verify') {
      pendingChallenge.save({ challenge: next, email: values.email });
      navigate('/verify-email', { state: { challenge: next, email: values.email } });
      return;
    }
    setEmail(values.email);
    setChallenge(next);
  }

  const onPassword = form.handleSubmit(startLogin);

  async function onCode(code: string) {
    if (!challenge) return;
    const result = await verify.mutateAsync({ challenge_id: challenge.challenge_id, code });
    signIn(result.token, { user: result.user, merchant: result.merchant });
    navigate(from ?? homePath(result.user, result.merchant), { replace: true });
  }

  return (
    <Card className="mx-auto w-full max-w-md">
      <CardHeader>
        <CardTitle role="heading" aria-level={1} className="text-xl">
          {challenge ? t('auth.otp.title') : t('auth.login.title')}
        </CardTitle>
        <CardDescription>
          {challenge
            ? challenge.demo_code
              ? null
              : t('auth.otp.sentTo', { email })
            : t('auth.login.subtitle')}
        </CardDescription>
      </CardHeader>
      <CardContent>
        {!challenge ? (
          <form onSubmit={(e) => void onPassword(e).catch(() => undefined)} noValidate>
            <FieldGroup>
              {login.error && (
                <Alert variant="destructive">
                  <AlertDescription>{errorMessage(login.error, t)}</AlertDescription>
                </Alert>
              )}
              <Field data-invalid={form.formState.errors.email ? true : undefined}>
                <FieldLabel htmlFor="email">{t('auth.email')}</FieldLabel>
                <Input
                  aria-invalid={form.formState.errors.email ? true : undefined}
                  id="email"
                  type="email"
                  autoComplete="email"
                  autoFocus
                  {...form.register('email')}
                />
                <FieldError errors={[form.formState.errors.email]} />
              </Field>
              <Field data-invalid={form.formState.errors.password ? true : undefined}>
                <FieldLabel htmlFor="password">{t('auth.password')}</FieldLabel>
                <Input
                  aria-invalid={form.formState.errors.password ? true : undefined}
                  id="password"
                  type="password"
                  autoComplete="current-password"
                  {...form.register('password')}
                />
                <FieldError errors={[form.formState.errors.password]} />
              </Field>
              <Button type="submit" disabled={login.isPending}>
                {login.isPending ? t('auth.login.submitting') : t('auth.login.submit')}
              </Button>
              <p className="text-center text-sm text-muted-foreground">
                {t('auth.login.noAccount')}{' '}
                <Link
                  to="/"
                  className="font-medium text-primary underline-offset-4 hover:underline"
                >
                  {t('auth.login.register')}
                </Link>
              </p>
            </FieldGroup>
            {demo.data?.enabled && demo.data.accounts && demo.data.accounts.length > 0 && (
              <section
                aria-labelledby="demo-accounts"
                className="mt-6 flex flex-col gap-2 border-t pt-4"
              >
                <h2 id="demo-accounts" className="text-sm font-medium">
                  {t('auth.demo.title')}
                </h2>
                <p className="text-sm text-muted-foreground">{t('auth.demo.subtitle')}</p>
                {demo.data.accounts.map((account) => (
                  <Button
                    key={account.email}
                    type="button"
                    variant="outline"
                    className="h-auto flex-col items-start py-2 text-left"
                    disabled={login.isPending}
                    onClick={() =>
                      void startLogin({
                        email: account.email,
                        password: demo.data.password ?? '',
                      }).catch(() => undefined)
                    }
                  >
                    <span>
                      {t('auth.demo.useAccount', {
                        role: t(`roles.${account.role}`),
                        name: account.name,
                      })}
                    </span>
                    <span className="text-xs text-muted-foreground">{account.email}</span>
                  </Button>
                ))}
                <p className="text-xs text-muted-foreground">
                  {t('auth.demo.password', { password: demo.data.password })}
                </p>
              </section>
            )}
          </form>
        ) : (
          <div className="flex flex-col gap-3">
            {challenge.demo_code && (
              <Alert>
                <AlertDescription>
                  {t('auth.demo.codeIs', { code: challenge.demo_code })}
                </AlertDescription>
              </Alert>
            )}
            <OtpCodeForm
              onSubmit={(code) => void onCode(code).catch(() => undefined)}
              onResend={() =>
                resend.mutate(challenge.challenge_id, {
                  onSuccess: (r) => setChallenge(r.challenge),
                })
              }
              pending={verify.isPending}
              resending={resend.isPending}
              error={
                verify.error
                  ? errorMessage(verify.error, t)
                  : resend.error
                    ? errorMessage(resend.error, t)
                    : undefined
              }
            />
            <Button
              variant="link"
              onClick={() => {
                setChallenge(null);
                verify.reset();
              }}
            >
              {t('auth.otp.useDifferentAccount')}
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  );
}

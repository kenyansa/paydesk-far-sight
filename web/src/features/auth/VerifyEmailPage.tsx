import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { useResendOtp, useVerifyEmail } from '@/api/auth';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { errorMessage } from '@/lib/errors';
import { OtpCodeForm } from './OtpCodeForm';
import { pendingChallenge, type PendingChallenge } from './pendingChallenge';

/** Verify email: 6-digit code with resend timer (spec 6.2). Then on to login. */
export default function VerifyEmailPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const location = useLocation();
  const [pending, setPending] = useState<PendingChallenge | null>(
    () => (location.state as PendingChallenge | null) ?? pendingChallenge.load(),
  );
  const verify = useVerifyEmail();
  const resend = useResendOtp();

  if (!pending) {
    return (
      <Card className="mx-auto w-full max-w-md">
        <CardHeader>
          <CardTitle role="heading" aria-level={1} className="text-xl">
            {t('auth.verifyEmail.title')}
          </CardTitle>
          <CardDescription>{t('auth.verifyEmail.missing')}</CardDescription>
        </CardHeader>
        <CardContent>
          <Button asChild className="w-full">
            <Link to="/login">{t('auth.verifyEmail.goToLogin')}</Link>
          </Button>
        </CardContent>
      </Card>
    );
  }

  async function onCode(code: string) {
    if (!pending) return;
    await verify.mutateAsync({ challenge_id: pending.challenge.challenge_id, code });
    pendingChallenge.clear();
    toast.success(t('auth.verifyEmail.success'));
    navigate('/login', { replace: true, state: { email: pending.email } });
  }

  function onResend() {
    if (!pending) return;
    resend.mutate(pending.challenge.challenge_id, {
      onSuccess: ({ challenge }) => {
        const next = { ...pending, challenge };
        pendingChallenge.save(next);
        setPending(next);
        toast.success(t('auth.otp.resent'));
      },
    });
  }

  return (
    <Card className="mx-auto w-full max-w-md">
      <CardHeader>
        <CardTitle role="heading" aria-level={1} className="text-xl">
          {t('auth.verifyEmail.title')}
        </CardTitle>
        <CardDescription>
          {pending.email
            ? t('auth.verifyEmail.subtitle', { email: pending.email })
            : t('auth.verifyEmail.subtitleNoEmail')}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <OtpCodeForm
          onSubmit={(code) => void onCode(code).catch(() => undefined)}
          onResend={onResend}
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
      </CardContent>
    </Card>
  );
}

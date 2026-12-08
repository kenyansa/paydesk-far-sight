import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';

/** Seconds before "Resend code" becomes available again. */
const RESEND_COOLDOWN = 30;

/**
 * 6-digit code entry with a resend timer (spec 6.2). Submits on its own once
 * six digits are typed or pasted.
 */
export function OtpCodeForm({
  onSubmit,
  onResend,
  pending,
  resending,
  error,
}: {
  onSubmit: (code: string) => void;
  onResend: () => void;
  pending: boolean;
  resending: boolean;
  error?: string;
}) {
  const { t } = useTranslation();
  const [code, setCode] = useState('');
  const [cooldown, setCooldown] = useState(RESEND_COOLDOWN);

  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = window.setTimeout(() => setCooldown((s) => s - 1), 1000);
    return () => window.clearTimeout(timer);
  }, [cooldown]);

  // A failed attempt clears the boxes so the next code can be typed straight
  // away (adjusting state during render, not in an effect).
  const [shownError, setShownError] = useState(error);
  if (error !== shownError) {
    setShownError(error);
    if (error) setCode('');
  }

  function resend() {
    setCode('');
    setCooldown(RESEND_COOLDOWN);
    onResend();
  }

  return (
    <form
      className="flex flex-col gap-5"
      onSubmit={(e) => {
        e.preventDefault();
        if (code.length === 6) onSubmit(code);
      }}
    >
      <Field data-invalid={error ? true : undefined}>
        <FieldLabel htmlFor="otp">{t('auth.otp.label')}</FieldLabel>
        <InputOTP
          id="otp"
          maxLength={6}
          inputMode="numeric"
          pattern="^\d*$"
          autoComplete="one-time-code"
          autoFocus
          value={code}
          onChange={setCode}
          onComplete={(value: string) => onSubmit(value)}
          disabled={pending}
          aria-invalid={error ? true : undefined}
        >
          <InputOTPGroup>
            {[0, 1, 2, 3, 4, 5].map((i) => (
              <InputOTPSlot key={i} index={i} className="size-11 text-lg" />
            ))}
          </InputOTPGroup>
        </InputOTP>
        <FieldError>{error}</FieldError>
      </Field>

      <Button type="submit" disabled={pending || code.length !== 6}>
        {pending ? t('auth.otp.submitting') : t('auth.otp.submit')}
      </Button>
      <Button type="button" variant="ghost" onClick={resend} disabled={cooldown > 0 || resending}>
        {cooldown > 0 ? t('auth.otp.resendIn', { seconds: cooldown }) : t('auth.otp.resend')}
      </Button>
    </form>
  );
}

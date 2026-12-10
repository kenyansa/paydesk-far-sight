/**
 * Login + OTP on one screen (spec 6.3), like the web portal: email and
 * password first, then the 6-digit code from the email. An account whose
 * email is not verified yet gets an `email_verify` challenge instead; the
 * code then verifies the email and the payer logs in again.
 *
 * On a demo server (GET /demo) it also offers the shared demo payer as a
 * one-tap login, and fills in that account's code, which the API returns
 * instead of emailing (challenge.demo_code).
 */
import { useEffect, useRef, useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { TextInputInstance } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useTranslation } from 'react-i18next';
import { loginSchema, otpSchema, type LoginInput, type OtpChallenge } from '@paydesk/shared';
import { useDemoInfo, useLogin, useResendOtp, useVerifyOtp } from '@/api/auth';
import { api } from '@/api/client';
import { useAuth } from '@/auth/AuthProvider';
import { Button } from '@/components/Button';
import { LanguageToggle } from '@/components/LanguageToggle';
import { Notice, useErrorMessage } from '@/components/States';
import { TextField } from '@/components/TextField';
import { translateMessage } from '@/i18n';
import { colors, space, type } from '@/theme';

/** Seconds before "Resend code" becomes available again (same as web). */
const RESEND_COOLDOWN = 30;

type FieldErrors = Partial<Record<'email' | 'password' | 'code', string>>;

export default function LoginScreen() {
  const { t } = useTranslation();
  const { signIn, reason } = useAuth();
  const errorMessage = useErrorMessage();

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [verifyingEmail, setVerifyingEmail] = useState(false);
  const [cooldown, setCooldown] = useState(0);
  const codeRef = useRef<TextInputInstance>(null);

  const login = useLogin();
  const verify = useVerifyOtp();
  const resend = useResendOtp();
  const demo = useDemoInfo();
  const demoPayers = demo.data?.enabled
    ? (demo.data.accounts ?? []).filter((account) => account.role === 'payer')
    : [];

  // Resend countdown.
  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = setTimeout(() => setCooldown((s) => s - 1), 1000);
    return () => clearTimeout(timer);
  }, [cooldown]);

  const reasonNotice =
    reason === 'expired'
      ? t('auth.sessionExpired')
      : reason === 'notPayer'
        ? t('mobile.login.notPayer')
        : reason === 'signedOut'
          ? t('auth.signedOut')
          : null;

  function startChallenge(next: OtpChallenge) {
    setChallenge(next);
    setCode(next.demo_code ?? '');
    setCooldown(RESEND_COOLDOWN);
    setTimeout(() => codeRef.current?.focus(), 100);
  }

  async function onPassword() {
    setNotice(null);
    const parsed = loginSchema.safeParse({ email, password });
    if (!parsed.success) {
      const errs: FieldErrors = {};
      for (const issue of parsed.error.issues) {
        const field = issue.path[0] as keyof FieldErrors;
        errs[field] ??= translateMessage(issue.message);
      }
      return setFieldErrors(errs);
    }
    setFieldErrors({});
    await submitLogin(parsed.data);
  }

  async function submitLogin(values: LoginInput) {
    try {
      const { challenge: next } = await login.mutateAsync(values);
      setVerifyingEmail(next.purpose === 'email_verify');
      startChallenge(next);
    } catch {
      // shown from login.error
    }
  }

  function onDemoAccount(demoEmail: string) {
    const demoPassword = demo.data?.password ?? '';
    setNotice(null);
    setFieldErrors({});
    setEmail(demoEmail);
    setPassword(demoPassword);
    void submitLogin({ email: demoEmail, password: demoPassword });
  }

  async function onCode() {
    if (!challenge) return;
    const parsed = otpSchema.safeParse({ challenge_id: challenge.challenge_id, code });
    if (!parsed.success)
      return setFieldErrors({ code: translateMessage(parsed.error.issues[0]?.message) });
    setFieldErrors({});
    try {
      if (verifyingEmail) {
        // Email confirmed: log in again for the login OTP.
        await api('/auth/verify-email', { method: 'POST', body: parsed.data });
        setChallenge(null);
        setVerifyingEmail(false);
        setNotice(t('auth.verifyEmail.success'));
        return;
      }
      const result = await verify.mutateAsync(parsed.data);
      await signIn(result); // the root guard swaps to the tabs, or back here for non-payers
    } catch (error) {
      setFieldErrors({ code: errorMessage(error) });
    }
  }

  function onResend() {
    if (!challenge) return;
    resend.mutate(challenge.challenge_id, {
      onSuccess: (r) => {
        startChallenge(r.challenge);
        setNotice(t('auth.otp.resent'));
      },
    });
  }

  function switchAccount() {
    setChallenge(null);
    setCode('');
    setFieldErrors({});
    setNotice(null);
    verify.reset();
    login.reset();
  }

  const topError =
    !challenge && login.error
      ? errorMessage(login.error)
      : resend.error
        ? errorMessage(resend.error)
        : null;

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={styles.flex}
      >
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <View style={styles.brandRow}>
            <Text style={styles.brand} accessibilityRole="header">
              {t('app.name')}
            </Text>
            <LanguageToggle />
          </View>
          <Text style={type.small}>{t('app.tagline')}</Text>

          <View style={styles.card}>
            <Text style={type.h2} accessibilityRole="header">
              {challenge
                ? verifyingEmail
                  ? t('auth.verifyEmail.title')
                  : t('auth.otp.title')
                : t('mobile.login.title')}
            </Text>
            <Text style={type.small}>
              {challenge
                ? verifyingEmail
                  ? t('auth.verifyEmail.subtitle', { email })
                  : challenge.demo_code
                    ? t('auth.demo.codeIs', { code: challenge.demo_code })
                    : t('auth.otp.sentTo', { email })
                : t('mobile.login.subtitle')}
            </Text>

            {reasonNotice && !challenge && !notice && <Notice text={reasonNotice} />}
            {notice && <Notice text={notice} />}
            {topError && <Notice text={topError} tone="error" />}

            {!challenge ? (
              <>
                <TextField
                  label={t('auth.email')}
                  value={email}
                  onChangeText={setEmail}
                  error={fieldErrors.email}
                  keyboardType="email-address"
                  autoCapitalize="none"
                  autoComplete="email"
                  textContentType="username"
                  returnKeyType="next"
                  testID="email"
                />
                <TextField
                  label={t('auth.password')}
                  value={password}
                  onChangeText={setPassword}
                  error={fieldErrors.password}
                  secureTextEntry
                  autoComplete="current-password"
                  textContentType="password"
                  returnKeyType="go"
                  onSubmitEditing={() => void onPassword()}
                  testID="password"
                />
                <Button
                  label={login.isPending ? t('auth.login.submitting') : t('auth.login.submit')}
                  busy={login.isPending}
                  onPress={() => void onPassword()}
                  testID="login-submit"
                />
                {demoPayers.length > 0 && (
                  <View style={styles.demo}>
                    <Text style={type.label} accessibilityRole="header">
                      {t('auth.demo.title')}
                    </Text>
                    <Text style={type.small}>{t('auth.demo.subtitle')}</Text>
                    {demoPayers.map((account) => (
                      <Button
                        key={account.email}
                        variant="secondary"
                        label={t('auth.demo.useAccount', {
                          role: t('roles.payer'),
                          name: account.name,
                        })}
                        disabled={login.isPending}
                        onPress={() => onDemoAccount(account.email)}
                        testID="demo-login"
                      />
                    ))}
                    <Text style={type.small}>
                      {t('auth.demo.password', { password: demo.data?.password })}
                    </Text>
                  </View>
                )}
              </>
            ) : (
              <>
                <TextField
                  ref={codeRef}
                  label={t('auth.otp.label')}
                  value={code}
                  onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 6))}
                  error={fieldErrors.code}
                  keyboardType="number-pad"
                  maxLength={6}
                  autoComplete="one-time-code"
                  textContentType="oneTimeCode"
                  style={styles.code}
                  onSubmitEditing={() => void onCode()}
                  testID="otp"
                />
                <Button
                  label={verify.isPending ? t('auth.otp.submitting') : t('auth.otp.submit')}
                  busy={verify.isPending}
                  disabled={code.length !== 6}
                  onPress={() => void onCode()}
                  testID="otp-submit"
                />
                <Button
                  variant="ghost"
                  label={
                    cooldown > 0
                      ? t('auth.otp.resendIn', { seconds: cooldown })
                      : t('auth.otp.resend')
                  }
                  disabled={cooldown > 0}
                  busy={resend.isPending}
                  onPress={onResend}
                />
                <Button
                  variant="ghost"
                  label={t('auth.otp.useDifferentAccount')}
                  onPress={switchAccount}
                />
              </>
            )}
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { padding: space(5), gap: space(2), flexGrow: 1, justifyContent: 'center' },
  demo: {
    gap: space(2),
    marginTop: space(2),
    paddingTop: space(3),
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: colors.border,
  },
  brandRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  brand: { ...type.h1, color: colors.primaryDark },
  card: {
    marginTop: space(4),
    padding: space(5),
    gap: space(4),
    backgroundColor: colors.surface,
    borderRadius: 8,
    borderWidth: 1,
    borderColor: colors.border,
  },
  code: { fontSize: 24, letterSpacing: 8, textAlign: 'center', fontVariant: ['tabular-nums'] },
});

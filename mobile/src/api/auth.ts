/** Auth endpoints used by the payer app: login → OTP → token, /me, locale, logout. */
import { useMutation } from '@tanstack/react-query';
import type {
  ChallengeResponse,
  Locale,
  LoginInput,
  OtpInput,
  Profile,
  VerifyOtpResponse,
} from '@paydesk/shared';
import { api, tokenStore } from './client';
import { queryClient, queryKeys } from './queryClient';

export function useLogin() {
  return useMutation({
    mutationFn: (input: LoginInput) =>
      api<ChallengeResponse>('/auth/login', { method: 'POST', body: input }),
  });
}

export function useVerifyOtp() {
  return useMutation({
    mutationFn: (input: OtpInput) =>
      api<VerifyOtpResponse>('/auth/verify-otp', { method: 'POST', body: input }),
  });
}

export function useResendOtp() {
  return useMutation({
    mutationFn: (challengeId: string) =>
      api<ChallengeResponse>('/auth/resend-otp', {
        method: 'POST',
        body: { challenge_id: challengeId },
      }),
  });
}

export function fetchMe(): Promise<Profile> {
  return api<Profile>('/me');
}

/** Revoke the token server-side; callers clear local state either way. */
export async function logout(): Promise<void> {
  if (!tokenStore.get()) return;
  await api<void>('/auth/logout', { method: 'POST' }).catch(() => undefined);
}

export function useUpdateLocale() {
  return useMutation({
    mutationFn: (locale: Locale) =>
      api<Profile>('/me/locale', { method: 'PATCH', body: { locale } }),
    onSuccess: (profile) => queryClient.setQueryData(queryKeys.me, profile),
  });
}

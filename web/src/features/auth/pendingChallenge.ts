import type { OtpChallenge } from '@paydesk/shared';

/**
 * The email-verification challenge survives a page refresh in sessionStorage
 * (it is only a random id; the code itself is never stored).
 */
const KEY = 'paydesk.pendingChallenge';

export interface PendingChallenge {
  challenge: OtpChallenge;
  email?: string;
}

export const pendingChallenge = {
  save(value: PendingChallenge): void {
    sessionStorage.setItem(KEY, JSON.stringify(value));
  },
  load(): PendingChallenge | null {
    try {
      const raw = sessionStorage.getItem(KEY);
      return raw ? (JSON.parse(raw) as PendingChallenge) : null;
    } catch {
      return null;
    }
  },
  clear(): void {
    sessionStorage.removeItem(KEY);
  },
};

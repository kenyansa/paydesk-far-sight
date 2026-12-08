/**
 * Translates Zod's built-in validation issues into the user's language.
 * Custom schema messages are already i18n keys (`validation.*`); this covers
 * the rest: required, too short/long, too small/large, email, number, enums.
 *
 * Wire it once per app with Zod's global error map:
 *   z.config({ customError: (issue) => zodIssueMessage(issue, i18n.t) });
 * It runs whenever an issue is created, so it follows language changes.
 */
import type { z } from 'zod';

type Translate = (key: string, params?: Record<string, unknown>) => string;

const grouped = (n: unknown) =>
  typeof n === 'number' || typeof n === 'bigint' ? n.toLocaleString('en-KE') : String(n);

export function zodIssueMessage(issue: z.core.$ZodRawIssue, t: Translate): string {
  switch (issue.code) {
    case 'too_small':
      if (issue.origin === 'string') {
        return Number(issue.minimum) <= 1
          ? t('validation.required')
          : t('validation.tooShort', { minimum: grouped(issue.minimum) });
      }
      if (issue.origin === 'number' || issue.origin === 'int') {
        return t('validation.numberMin', { minimum: grouped(issue.minimum) });
      }
      return t('validation.required');
    case 'too_big':
      if (issue.origin === 'string')
        return t('validation.tooLong', { maximum: grouped(issue.maximum) });
      return t('validation.numberMax', { maximum: grouped(issue.maximum) });
    case 'invalid_format':
      return issue.format === 'email' ? t('validation.email') : t('validation.invalid');
    case 'invalid_type':
      if (issue.input === undefined || issue.input === null || issue.input === '')
        return t('validation.required');
      return issue.expected === 'number' || issue.expected === 'int'
        ? t('validation.number')
        : t('validation.invalid');
    case 'invalid_value':
      return t('validation.choose');
    default:
      return t('validation.invalid');
  }
}

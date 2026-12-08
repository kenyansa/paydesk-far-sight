/**
 * i18next setup (EN/SW) using the same strings as the web portal
 * (packages/shared/src/i18n). App-only strings live under `mobile.*`.
 *
 * The language follows the signed-in payer's `locale` (AuthProvider calls
 * setLocale after /me); switching it in the app saves it with PATCH /me/locale
 * so emails and API messages follow too.
 */
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { z } from 'zod';
import { zodIssueMessage, type Locale } from '@paydesk/shared';
import en from '@paydesk/shared/i18n/en.json';
import sw from '@paydesk/shared/i18n/sw.json';

export const LOCALES: readonly Locale[] = ['en', 'sw'];

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en }, sw: { translation: sw } },
  lng: 'en',
  fallbackLng: 'en',
  interpolation: { escapeValue: false }, // React Native renders text, never HTML
  returnNull: false,
});

// Zod's built-in messages ("too short", "not a number") in the current language.
// Custom schema messages are i18n keys, translated where they are shown.
z.config({
  customError: (issue) => zodIssueMessage(issue, (key, params) => i18n.t(key, params ?? {})),
});

export function setLocale(locale: Locale): void {
  if (i18n.language !== locale) void i18n.changeLanguage(locale);
}

/** A validation message may be an i18n key (`validation.*`) or plain text from the API. */
export function translateMessage(message: string | undefined): string | undefined {
  if (!message) return undefined;
  return i18n.exists(message) ? i18n.t(message) : message;
}

export default i18n;

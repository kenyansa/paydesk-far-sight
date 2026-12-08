/**
 * i18next setup (EN/SW). Strings live in packages/shared so web and mobile
 * share them; a Jest test keeps sw.json in step with en.json. The language
 * follows the signed-in user's `locale`; before sign-in the last choice is
 * kept in localStorage. The API answers in the same language (the client
 * sends Accept-Language from <html lang>).
 */
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { z } from 'zod';
import { zodIssueMessage, type Locale } from '@paydesk/shared';
import en from '@paydesk/shared/i18n/en.json';
import sw from '@paydesk/shared/i18n/sw.json';

const STORAGE_KEY = 'paydesk.locale';

export const LOCALES: readonly Locale[] = ['en', 'sw'];

function initialLocale(): Locale {
  const stored = typeof localStorage === 'undefined' ? null : localStorage.getItem(STORAGE_KEY);
  return stored === 'sw' ? 'sw' : 'en';
}

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en }, sw: { translation: sw } },
  lng: initialLocale(),
  fallbackLng: 'en',
  interpolation: { escapeValue: false }, // React already escapes
  returnNull: false,
});

if (typeof document !== 'undefined') document.documentElement.lang = i18n.language;

// Zod's built-in messages ("too short", "not an email") in the current language.
// Custom schema messages are i18n keys, translated where they are shown (FieldError).
z.config({
  customError: (issue) => zodIssueMessage(issue, (key, params) => i18n.t(key, params ?? {})),
});

/** Switch language and remember it for the next visit. */
export function setLocale(locale: Locale): void {
  localStorage.setItem(STORAGE_KEY, locale);
  document.documentElement.lang = locale;
  void i18n.changeLanguage(locale);
}

export default i18n;

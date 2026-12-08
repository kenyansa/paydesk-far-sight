/**
 * i18next setup (EN/SW). Strings live in packages/shared so web and mobile
 * share them. Missing Kiswahili keys fall back to English (Phase 7 fills
 * sw.json). The language follows the signed-in user's `locale`; before
 * sign-in the last choice is kept in localStorage.
 */
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import type { Locale } from '@paydesk/shared';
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

/** Switch language and remember it for the next visit. */
export function setLocale(locale: Locale): void {
  localStorage.setItem(STORAGE_KEY, locale);
  document.documentElement.lang = locale;
  void i18n.changeLanguage(locale);
}

export default i18n;

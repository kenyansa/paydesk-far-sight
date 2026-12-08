/**
 * EN / SW switch. Signed in, the choice is saved with PATCH /me/locale so
 * receipts and API messages follow it; on the login screen it is local only.
 */
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import type { Locale } from '@paydesk/shared';
import { useUpdateLocale } from '@/api/auth';
import { useAuth } from '@/auth/AuthProvider';
import { LOCALES, setLocale } from '@/i18n';
import { colors, fonts, space } from '@/theme';

export function LanguageToggle() {
  const { t, i18n } = useTranslation();
  const { status, setProfile } = useAuth();
  const update = useUpdateLocale();

  const choose = (locale: Locale) => {
    setLocale(locale);
    if (status === 'signedIn') update.mutate(locale, { onSuccess: setProfile });
  };

  return (
    <View style={styles.row} accessibilityRole="radiogroup" accessibilityLabel={t('nav.language')}>
      {LOCALES.map((locale) => {
        const selected = i18n.language === locale;
        return (
          <Pressable
            key={locale}
            onPress={() => choose(locale)}
            accessibilityRole="radio"
            accessibilityState={{ selected }}
            accessibilityLabel={t(`languages.${locale}`)}
            hitSlop={8}
            style={[styles.option, selected && styles.selected]}
          >
            <Text style={[styles.text, selected && styles.selectedText]}>
              {locale.toUpperCase()}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 999,
    overflow: 'hidden',
  },
  option: {
    paddingHorizontal: space(3),
    paddingVertical: space(1),
    minWidth: 44,
    alignItems: 'center',
  },
  selected: { backgroundColor: colors.navy },
  text: { fontFamily: fonts.semibold, fontSize: 13, color: colors.navy },
  selectedText: { color: colors.white },
});

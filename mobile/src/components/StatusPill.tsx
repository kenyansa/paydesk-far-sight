/**
 * Payment status pill: tone colour + icon + translated label, so status is
 * never shown by colour alone (spec 6.1). Tones come from @paydesk/shared.
 */
import Ionicons from '@expo/vector-icons/Ionicons';
import { StyleSheet, Text, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import {
  PAYMENT_STATUS_TONE,
  statusLabelKey,
  type PaymentStatus,
  type StatusTone,
} from '@paydesk/shared';
import { fonts, space, toneColors } from '@/theme';

const TONE_ICON: Record<StatusTone, keyof typeof Ionicons.glyphMap> = {
  success: 'checkmark-circle',
  pending: 'time',
  danger: 'close-circle',
  info: 'information-circle',
  neutral: 'remove-circle',
};

export function StatusPill({ status }: { status: PaymentStatus }) {
  const { t } = useTranslation();
  const tone = PAYMENT_STATUS_TONE[status];
  const { fg, bg } = toneColors[tone];
  return (
    <View style={[styles.pill, { backgroundColor: bg }]} testID={`status-${status}`}>
      <Ionicons name={TONE_ICON[tone]} size={14} color={fg} accessibilityElementsHidden />
      <Text style={[styles.text, { color: fg }]}>{t(statusLabelKey('payment', status))}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  pill: {
    flexDirection: 'row',
    alignItems: 'center',
    alignSelf: 'flex-start',
    gap: space(1),
    paddingHorizontal: space(2),
    paddingVertical: 2,
    borderRadius: 999,
  },
  text: { fontFamily: fonts.medium, fontSize: 13, lineHeight: 18 },
});

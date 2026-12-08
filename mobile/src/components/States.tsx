/**
 * Empty, loading and error states (spec 6.4): every list has a skeleton, an
 * empty message with a next action, and an error with Try again.
 */
import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect } from 'react';
import { Animated, StyleSheet, Text, View, useAnimatedValue } from 'react-native';
import { useTranslation } from 'react-i18next';
import { ApiError } from '@/api/client';
import { colors, radius, space, type } from '@/theme';
import { Button } from './Button';

/** Message for an error from the API (or the network). */
export function useErrorMessage() {
  const { t } = useTranslation();
  return (error: unknown): string => {
    if (error instanceof ApiError) {
      if (error.isNetworkError) return t('errors.network');
      if (error.status === 429) return t('errors.tooManyRequests');
      return error.message;
    }
    return t('errors.generic');
  };
}

export function ErrorState({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const { t } = useTranslation();
  const message = useErrorMessage()(error);
  return (
    <View style={styles.center} accessibilityRole="alert">
      <Ionicons name="cloud-offline-outline" size={40} color={colors.muted} />
      <Text style={[type.body, styles.centerText]}>{message}</Text>
      <Button label={t('common.retry')} variant="secondary" onPress={onRetry} />
    </View>
  );
}

export function EmptyState({
  message,
  actionLabel,
  onAction,
}: {
  message: string;
  actionLabel?: string;
  onAction?: () => void;
}) {
  return (
    <View style={styles.center}>
      <Ionicons name="receipt-outline" size={40} color={colors.muted} />
      <Text style={[type.body, styles.centerText]}>{message}</Text>
      {actionLabel && onAction && <Button label={actionLabel} onPress={onAction} />}
    </View>
  );
}

/** Pulsing placeholder rows while a list loads. */
export function SkeletonList({ rows = 5 }: { rows?: number }) {
  const { t } = useTranslation();
  const opacity = useAnimatedValue(0.4);
  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, { toValue: 1, duration: 700, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.4, duration: 700, useNativeDriver: true }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [opacity]);

  return (
    <View accessibilityLabel={t('app.loading')} accessibilityRole="progressbar" style={styles.list}>
      {Array.from({ length: rows }, (_, i) => (
        <Animated.View key={i} style={[styles.skeleton, { opacity }]} />
      ))}
    </View>
  );
}

/** Inline notice (info or error) above a form. */
export function Notice({ text, tone = 'info' }: { text: string; tone?: 'info' | 'error' }) {
  const error = tone === 'error';
  return (
    <View
      style={[styles.notice, error ? styles.noticeError : styles.noticeInfo]}
      accessibilityRole={error ? 'alert' : undefined}
      accessibilityLiveRegion="polite"
    >
      <Ionicons
        name={error ? 'alert-circle' : 'information-circle'}
        size={18}
        color={error ? '#B91C1C' : '#1E40AF'}
      />
      <Text style={[type.small, styles.noticeText, { color: error ? '#B91C1C' : '#1E40AF' }]}>
        {text}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  center: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: space(4),
    padding: space(6),
  },
  centerText: { textAlign: 'center' },
  list: { padding: space(4), gap: space(3) },
  skeleton: { height: 64, borderRadius: radius, backgroundColor: '#E5E7EB' },
  notice: {
    flexDirection: 'row',
    gap: space(2),
    padding: space(3),
    borderRadius: radius,
    alignItems: 'flex-start',
  },
  noticeInfo: { backgroundColor: '#E1EFFE' },
  noticeError: { backgroundColor: '#FDE8E8' },
  noticeText: { flex: 1 },
});

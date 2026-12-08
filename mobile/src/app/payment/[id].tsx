/**
 * Payment status and receipt (spec 6.3 / 6.4).
 *
 * Open payment: an animated "check your phone" state with the STK expiry
 * countdown, polled every 3 s, plus a Check status button. It never leaves the
 * payer guessing: after the prompt expires it says the final status is being
 * confirmed (the API's sweeper asks M-Pesa).
 * Success: the M-Pesa receipt number, details and Share receipt.
 * Failure / cancelled / timeout: the reason and Try again, which sends a new
 * STK Push for the same merchant and amount (new Idempotency-Key).
 */
import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Animated,
  Easing,
  ScrollView,
  Share,
  StyleSheet,
  Text,
  View,
  useAnimatedValue,
} from 'react-native';
import { useTranslation } from 'react-i18next';
import type { Payment } from '@paydesk/shared';
import { newIdempotencyKey } from '@/api/client';
import { usePay, usePayPayment } from '@/api/pay';
import { Button } from '@/components/Button';
import { ErrorState, Notice, useErrorMessage } from '@/components/States';
import { StatusPill } from '@/components/StatusPill';
import { formatCountdown, formatDateTime, formatKes, receiptText, secondsLeft } from '@/lib/format';
import { colors, fonts, radius, space, toneColors, type } from '@/theme';

export default function PaymentScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const payment = usePayPayment(Number(id));

  if (payment.isLoading) {
    return <ActivityIndicator color={colors.primaryDark} style={styles.loading} />;
  }
  if (payment.error || !payment.data) {
    return <ErrorState error={payment.error} onRetry={() => void payment.refetch()} />;
  }
  return (
    <PaymentView
      payment={payment.data}
      checking={payment.isFetching}
      onCheck={() => void payment.refetch()}
    />
  );
}

function PaymentView({
  payment,
  checking,
  onCheck,
}: {
  payment: Payment;
  checking: boolean;
  onCheck: () => void;
}) {
  const { t, i18n } = useTranslation();
  const success = payment.status === 'success';
  const reversed = payment.status === 'reversed';
  const open = !payment.is_terminal;

  return (
    <ScrollView contentContainerStyle={styles.content}>
      <View style={styles.summary}>
        <Text style={type.small}>
          {t('mobile.payment.to', { merchant: payment.merchant?.business_name ?? '—' })}
        </Text>
        <Text style={styles.amount} accessibilityLabel={`KES ${formatKes(payment.amount)}`}>
          KES {formatKes(payment.amount)}
        </Text>
        <StatusPill status={payment.status} />
      </View>

      {open ? (
        <PendingPanel payment={payment} checking={checking} onCheck={onCheck} />
      ) : success || reversed ? (
        <SuccessPanel payment={payment} />
      ) : (
        <FailurePanel payment={payment} />
      )}

      <View style={styles.details}>
        <Detail label={t('mobile.receipt.reference')} value={payment.reference} />
        <Detail label={t('mobile.receipt.phone')} value={payment.payer_phone} />
        <Detail
          label={t('mobile.receipt.date')}
          value={formatDateTime(payment.created_at, i18n.language)}
        />
        {payment.paid_at && (
          <Detail
            label={t('payments.detail.paidAt')}
            value={formatDateTime(payment.paid_at, i18n.language)}
          />
        )}
      </View>
    </ScrollView>
  );
}

/** Pulsing phone + countdown while the payer approves the prompt. */
function PendingPanel({
  payment,
  checking,
  onCheck,
}: {
  payment: Payment;
  checking: boolean;
  onCheck: () => void;
}) {
  const { t } = useTranslation();
  const pulse = useAnimatedValue(0);
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const loop = Animated.loop(
      Animated.timing(pulse, {
        toValue: 1,
        duration: 1400,
        easing: Easing.out(Easing.ease),
        useNativeDriver: true,
      }),
    );
    loop.start();
    return () => loop.stop();
  }, [pulse]);

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);

  const left = secondsLeft(payment.expires_at, now);
  const expired = left === 0;
  const message =
    payment.status === 'initiated'
      ? t('payments.sendingPush')
      : expired
        ? t('mobile.payment.expired')
        : t('mobile.payment.waiting');

  return (
    <View style={styles.panel}>
      <View
        style={styles.pulseBox}
        accessibilityElementsHidden
        importantForAccessibility="no-hide-descendants"
      >
        <Animated.View
          style={[
            styles.ring,
            {
              opacity: pulse.interpolate({ inputRange: [0, 1], outputRange: [0.6, 0] }),
              transform: [
                { scale: pulse.interpolate({ inputRange: [0, 1], outputRange: [1, 1.8] }) },
              ],
            },
          ]}
        />
        <View style={[styles.iconCircle, { backgroundColor: toneColors.pending.bg }]}>
          <Ionicons name="phone-portrait-outline" size={36} color={toneColors.pending.fg} />
        </View>
      </View>
      <Text style={[type.body, styles.centerText, styles.strong]} accessibilityLiveRegion="polite">
        {message}
      </Text>
      {left !== null && !expired && (
        <Text
          style={[type.small, styles.centerText, styles.countdown]}
          accessibilityLiveRegion="none"
        >
          {t('payments.expiresIn', { time: formatCountdown(left) })}
        </Text>
      )}
      <Button
        variant="secondary"
        label={t('mobile.payment.checkNow')}
        busy={checking}
        onPress={onCheck}
        testID="check-status"
      />
    </View>
  );
}

function SuccessPanel({ payment }: { payment: Payment }) {
  const { t, i18n } = useTranslation();
  const pop = useAnimatedValue(0.6);
  const reversed = payment.status === 'reversed';

  useEffect(() => {
    Animated.spring(pop, { toValue: 1, friction: 4, useNativeDriver: true }).start();
  }, [pop]);

  const share = () =>
    void Share.share({ message: receiptText(payment, t, i18n.language) }).catch(() => undefined);

  return (
    <View style={styles.panel}>
      <Animated.View
        style={[
          styles.iconCircle,
          { backgroundColor: toneColors.success.bg, transform: [{ scale: pop }] },
        ]}
      >
        <Ionicons name="checkmark" size={40} color={toneColors.success.fg} />
      </Animated.View>
      <Text
        style={[type.h2, styles.centerText]}
        accessibilityRole="header"
        accessibilityLiveRegion="polite"
      >
        {t('mobile.payment.success')}
      </Text>
      {payment.mpesa_receipt && (
        <View style={styles.receiptBox}>
          <Text style={type.small}>{t('mobile.receipt.mpesaReceipt')}</Text>
          <Text style={styles.receipt} selectable testID="mpesa-receipt">
            {payment.mpesa_receipt}
          </Text>
        </View>
      )}
      {reversed && <Notice text={t('mobile.payment.reversedNote')} />}
      <View style={styles.actions}>
        {!reversed && (
          <Button label={t('mobile.receipt.share')} onPress={share} testID="share-receipt" />
        )}
        <Button
          variant="secondary"
          label={t('mobile.payment.done')}
          onPress={() => router.navigate('/history')}
        />
      </View>
    </View>
  );
}

function FailurePanel({ payment }: { payment: Payment }) {
  const { t } = useTranslation();
  const errorMessage = useErrorMessage();
  const pay = usePay();
  const keyRef = useRef<string | null>(null);

  const retry = () => {
    keyRef.current ??= newIdempotencyKey(); // same key if this retry itself is retried
    pay.mutate(
      {
        input: {
          merchant_id: payment.merchant_id,
          amount: payment.amount,
          reference: payment.reference,
          description: payment.description ?? undefined,
        },
        idempotencyKey: keyRef.current,
      },
      {
        onSuccess: ({ data }) =>
          router.replace({ pathname: '/payment/[id]', params: { id: String(data.id) } }),
      },
    );
  };

  return (
    <View style={styles.panel}>
      <View style={[styles.iconCircle, { backgroundColor: toneColors.danger.bg }]}>
        <Ionicons name="close" size={40} color={toneColors.danger.fg} />
      </View>
      <Text
        style={[type.h2, styles.centerText]}
        accessibilityRole="header"
        accessibilityLiveRegion="polite"
      >
        {t('payments.failedTitle')}
      </Text>
      <Text style={[type.body, styles.centerText]}>
        {payment.failure_reason ?? t(`mobile.payment.reason.${payment.status}`)}
      </Text>
      {pay.error && <Notice text={errorMessage(pay.error)} tone="error" />}
      <View style={styles.actions}>
        <Button label={t('common.retry')} busy={pay.isPending} onPress={retry} testID="retry" />
        <Button
          variant="secondary"
          label={t('mobile.payment.done')}
          onPress={() => router.navigate('/history')}
        />
      </View>
    </View>
  );
}

function Detail({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.detail}>
      <Text style={type.small}>{label}</Text>
      <Text style={[type.body, styles.detailValue]} selectable>
        {value}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  loading: { flex: 1 },
  content: { padding: space(4), gap: space(4), paddingBottom: space(10) },
  summary: { alignItems: 'center', gap: space(2), paddingVertical: space(2) },
  amount: { ...type.h1, ...type.amount },
  panel: {
    alignItems: 'center',
    gap: space(3),
    padding: space(5),
    borderRadius: radius,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  pulseBox: { width: 120, height: 120, alignItems: 'center', justifyContent: 'center' },
  ring: {
    position: 'absolute',
    width: 80,
    height: 80,
    borderRadius: 40,
    backgroundColor: '#F59E0B',
  },
  iconCircle: {
    width: 80,
    height: 80,
    borderRadius: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  centerText: { textAlign: 'center' },
  strong: { fontFamily: fonts.semibold },
  countdown: { fontVariant: ['tabular-nums'] },
  receiptBox: { alignItems: 'center', gap: space(1) },
  receipt: { fontFamily: fonts.bold, fontSize: 22, letterSpacing: 1, color: colors.navy },
  actions: { alignSelf: 'stretch', gap: space(2), marginTop: space(2) },
  details: {
    padding: space(4),
    gap: space(3),
    borderRadius: radius,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  detail: { flexDirection: 'row', justifyContent: 'space-between', gap: space(4) },
  detailValue: { flexShrink: 1, textAlign: 'right' },
});

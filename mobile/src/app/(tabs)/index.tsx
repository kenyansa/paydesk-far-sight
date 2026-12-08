/**
 * Pay a merchant (spec 6.3): search an active merchant, enter the amount,
 * confirm your own M-Pesa number (from the account; the API always uses it),
 * then Pay. POST /pay sends the STK Push and the payment screen takes over.
 *
 * One Idempotency-Key per attempt: tapping Pay again after a network error
 * re-sends the same key, so the payer is never prompted twice for one
 * payment. Changing any field starts a new attempt with a new key.
 */
import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useTranslation } from 'react-i18next';
import { payMerchantSchema, type PublicMerchant } from '@paydesk/shared';
import { ApiError, newIdempotencyKey } from '@/api/client';
import { useMerchantSearch, usePay } from '@/api/pay';
import { useAuth } from '@/auth/AuthProvider';
import { Button } from '@/components/Button';
import { ErrorState, Notice, useErrorMessage } from '@/components/States';
import { TextField } from '@/components/TextField';
import { translateMessage } from '@/i18n';
import { formatKes } from '@/lib/format';
import { colors, fonts, radius, space, type } from '@/theme';

type Field = 'merchant_id' | 'amount' | 'reference';

/** Wait for typing to pause before searching (low bandwidth). */
function useDebounced<T>(value: T, ms = 300): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), ms);
    return () => clearTimeout(timer);
  }, [value, ms]);
  return debounced;
}

export default function PayScreen() {
  const { t } = useTranslation();
  const { profile } = useAuth();
  const errorMessage = useErrorMessage();

  const [search, setSearch] = useState('');
  const [merchant, setMerchant] = useState<PublicMerchant | null>(null);
  const [amount, setAmount] = useState('');
  const [reference, setReference] = useState('');
  const [errors, setErrors] = useState<Partial<Record<Field, string>>>({});
  const keyRef = useRef<string | null>(null);

  const query = useDebounced(search.trim());
  const merchants = useMerchantSearch(query);
  const pay = usePay();

  /** Any edit is a new attempt: forget the old key and the old error. */
  const edited = () => {
    keyRef.current = null;
    if (pay.error) pay.reset();
  };

  async function onPay() {
    const parsed = payMerchantSchema.safeParse({
      merchant_id: merchant?.id,
      amount: amount.trim(),
      reference: reference.trim() || undefined,
    });
    if (!parsed.success) {
      const next: Partial<Record<Field, string>> = {};
      for (const issue of parsed.error.issues) {
        const field = issue.path[0] as Field;
        next[field] ??=
          field === 'merchant_id'
            ? t('mobile.pay.chooseMerchant')
            : translateMessage(issue.message);
      }
      if (!amount.trim()) next.amount = t('validation.required'); // not "at least 1"
      return setErrors(next);
    }
    setErrors({});
    keyRef.current ??= newIdempotencyKey();
    try {
      const { data } = await pay.mutateAsync({
        input: parsed.data,
        idempotencyKey: keyRef.current,
      });
      keyRef.current = null;
      setAmount('');
      setReference('');
      router.push({ pathname: '/payment/[id]', params: { id: String(data.id) } });
    } catch (error) {
      if (error instanceof ApiError && error.status === 422) {
        setErrors({
          merchant_id: error.fieldError('merchant_id'),
          amount: error.fieldError('amount'),
          reference: error.fieldError('reference'),
        });
      }
      // A network error keeps the key: tapping Pay again is the same request.
    }
  }

  const parsedAmount = Number(amount);
  const payLabel =
    Number.isInteger(parsedAmount) && parsedAmount > 0
      ? t('mobile.pay.submitAmount', { amount: formatKes(parsedAmount) })
      : t('mobile.pay.submit');
  const showFormError = pay.error && !(pay.error instanceof ApiError && pay.error.status === 422);

  return (
    <KeyboardAvoidingView
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      style={styles.flex}
    >
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {/* 1. Merchant */}
        {merchant ? (
          <View style={styles.chosen} testID="chosen-merchant">
            <Ionicons name="storefront-outline" size={24} color={colors.primaryDark} />
            <View style={styles.flex}>
              <Text style={type.label}>{merchant.business_name}</Text>
              <Text style={type.small}>{t(`merchantType.${merchant.type}`)}</Text>
            </View>
            <Button
              variant="ghost"
              label={t('mobile.pay.change')}
              onPress={() => {
                setMerchant(null);
                edited();
              }}
            />
          </View>
        ) : (
          <View style={styles.section}>
            <TextField
              label={t('mobile.pay.searchLabel')}
              placeholder={t('mobile.pay.searchPlaceholder')}
              value={search}
              onChangeText={setSearch}
              error={errors.merchant_id}
              autoCorrect={false}
              returnKeyType="search"
              testID="merchant-search"
            />
            <MerchantResults
              loading={merchants.isLoading}
              error={merchants.error}
              onRetry={() => void merchants.refetch()}
              merchants={merchants.data}
              query={query}
              onPick={(m) => {
                setMerchant(m);
                setErrors((e) => ({ ...e, merchant_id: undefined }));
                edited();
              }}
            />
          </View>
        )}

        {/* 2. Amount, phone, reference */}
        <TextField
          label={t('payments.amount')}
          value={amount}
          onChangeText={(v) => {
            setAmount(v.replace(/[^\d]/g, ''));
            edited();
          }}
          error={errors.amount}
          keyboardType="number-pad"
          maxLength={6}
          style={type.amount}
          testID="amount"
        />
        <TextField
          label={t('mobile.pay.yourPhone')}
          value={profile?.user.phone ?? ''}
          editable={false}
          hint={t('mobile.pay.phoneHint')}
          testID="phone"
        />
        <TextField
          label={t('mobile.pay.referenceOptional')}
          value={reference}
          onChangeText={(v) => {
            setReference(v);
            edited();
          }}
          error={errors.reference}
          maxLength={64}
          autoCapitalize="characters"
          hint={t('mobile.pay.referenceHint')}
        />

        {showFormError && <Notice text={errorMessage(pay.error)} tone="error" />}

        <Button
          label={payLabel}
          busy={pay.isPending}
          onPress={() => void onPay()}
          testID="pay-submit"
        />
        <Text style={[type.small, styles.center]}>{t('mobile.pay.howItWorks')}</Text>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

function MerchantResults({
  loading,
  error,
  onRetry,
  merchants,
  query,
  onPick,
}: {
  loading: boolean;
  error: unknown;
  onRetry: () => void;
  merchants: PublicMerchant[] | undefined;
  query: string;
  onPick: (m: PublicMerchant) => void;
}) {
  const { t } = useTranslation();
  if (loading)
    return <ActivityIndicator color={colors.primaryDark} style={{ padding: space(4) }} />;
  if (error) return <ErrorState error={error} onRetry={onRetry} />;
  if (!merchants?.length) {
    return (
      <Text style={[type.small, styles.center]}>
        {query ? t('mobile.pay.noMerchants', { q: query }) : t('mobile.pay.noMerchantsYet')}
      </Text>
    );
  }
  return (
    <View style={styles.results} accessibilityRole="list">
      {merchants.map((m) => (
        <Pressable
          key={m.id}
          onPress={() => onPick(m)}
          accessibilityRole="button"
          accessibilityLabel={t('mobile.pay.payMerchant', { merchant: m.business_name })}
          style={({ pressed }) => [
            styles.result,
            pressed && { backgroundColor: colors.primarySoft },
          ]}
          testID={`merchant-${m.id}`}
        >
          <Ionicons
            name={m.type === 'government' ? 'business-outline' : 'storefront-outline'}
            size={20}
            color={colors.muted}
          />
          <View style={styles.flex}>
            <Text style={styles.resultName}>{m.business_name}</Text>
            <Text style={type.small}>{t(`merchantType.${m.type}`)}</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={colors.muted} />
        </Pressable>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { padding: space(4), gap: space(4), paddingBottom: space(10) },
  section: { gap: space(2) },
  center: { textAlign: 'center' },
  chosen: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: space(3),
    padding: space(3),
    borderRadius: radius,
    borderWidth: 1,
    borderColor: colors.primary,
    backgroundColor: colors.primarySoft,
  },
  results: {
    borderRadius: radius,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    overflow: 'hidden',
  },
  result: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: space(3),
    paddingHorizontal: space(3),
    minHeight: 56,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: colors.border,
  },
  resultName: { fontFamily: fonts.medium, fontSize: 16, color: colors.text },
});

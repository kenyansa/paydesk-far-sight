/**
 * History (spec 6.3): the payer's own payments (by account phone, enforced by
 * the API), newest first, with status pills, pull-to-refresh and paging.
 * Tapping a row opens the payment screen (receipt / live status).
 */
import Ionicons from '@expo/vector-icons/Ionicons';
import { router } from 'expo-router';
import { useMemo } from 'react';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useTranslation } from 'react-i18next';
import type { Payment } from '@paydesk/shared';
import { usePayHistory } from '@/api/pay';
import { EmptyState, ErrorState, SkeletonList } from '@/components/States';
import { StatusPill } from '@/components/StatusPill';
import { formatDateTime, formatKes } from '@/lib/format';
import { colors, fonts, radius, space, type } from '@/theme';

export default function HistoryScreen() {
  const { t } = useTranslation();
  const history = usePayHistory();
  const payments = useMemo(() => history.data?.pages.flatMap((p) => p.data) ?? [], [history.data]);

  if (history.isLoading) return <SkeletonList />;
  if (history.error && !history.data) {
    return <ErrorState error={history.error} onRetry={() => void history.refetch()} />;
  }

  return (
    <FlatList
      data={payments}
      keyExtractor={(p) => String(p.id)}
      renderItem={({ item }) => <HistoryRow payment={item} />}
      contentContainerStyle={payments.length ? styles.list : styles.emptyList}
      ItemSeparatorComponent={() => <View style={{ height: space(2) }} />}
      refreshControl={
        <RefreshControl
          refreshing={history.isRefetching && !history.isFetchingNextPage}
          onRefresh={() => void history.refetch()}
          colors={[colors.primaryDark]}
          tintColor={colors.primaryDark}
        />
      }
      onEndReached={() => {
        if (history.hasNextPage && !history.isFetchingNextPage) void history.fetchNextPage();
      }}
      onEndReachedThreshold={0.4}
      ListFooterComponent={
        history.isFetchingNextPage ? (
          <ActivityIndicator color={colors.primaryDark} style={{ padding: space(4) }} />
        ) : undefined
      }
      ListEmptyComponent={
        <EmptyState
          message={t('mobile.history.empty')}
          actionLabel={t('mobile.history.emptyAction')}
          onAction={() => router.navigate('/')}
        />
      }
    />
  );
}

function HistoryRow({ payment }: { payment: Payment }) {
  const { t, i18n } = useTranslation();
  const merchant = payment.merchant?.business_name ?? '—';
  return (
    <Pressable
      onPress={() => router.push({ pathname: '/payment/[id]', params: { id: String(payment.id) } })}
      accessibilityRole="button"
      accessibilityLabel={t('mobile.history.rowLabel', {
        merchant,
        amount: formatKes(payment.amount),
        status: t(`status.payment.${payment.status}`),
      })}
      style={({ pressed }) => [styles.row, pressed && { backgroundColor: colors.primarySoft }]}
      testID={`history-${payment.id}`}
    >
      <View style={styles.rowMain}>
        <Text style={styles.merchant} numberOfLines={1}>
          {merchant}
        </Text>
        <Text style={type.small}>{formatDateTime(payment.created_at, i18n.language)}</Text>
        <StatusPill status={payment.status} />
      </View>
      <View style={styles.rowSide}>
        <Text style={styles.amount}>KES {formatKes(payment.amount)}</Text>
        <Ionicons name="chevron-forward" size={18} color={colors.muted} />
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  list: { padding: space(4) },
  emptyList: { flexGrow: 1 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: space(3),
    padding: space(4),
    borderRadius: radius,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  rowMain: { flex: 1, gap: space(1) },
  rowSide: { flexDirection: 'row', alignItems: 'center', gap: space(1) },
  merchant: { fontFamily: fonts.semibold, fontSize: 16, color: colors.text },
  amount: { ...type.amount, fontSize: 16, color: colors.navy },
});

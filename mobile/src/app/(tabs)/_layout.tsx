/** Signed-in tabs: Pay and History. The header holds the language switch and Sign out. */
import Ionicons from '@expo/vector-icons/Ionicons';
import { Tabs } from 'expo-router';
import { Pressable, StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useAuth } from '@/auth/AuthProvider';
import { LanguageToggle } from '@/components/LanguageToggle';
import { colors, fonts, space } from '@/theme';

function HeaderActions() {
  const { t } = useTranslation();
  const { signOut } = useAuth();
  return (
    <View style={styles.actions}>
      <LanguageToggle />
      <Pressable
        onPress={() => void signOut()}
        accessibilityRole="button"
        accessibilityLabel={t('nav.signOut')}
        hitSlop={8}
        style={styles.signOut}
      >
        <Ionicons name="log-out-outline" size={24} color={colors.navy} />
      </Pressable>
    </View>
  );
}

export default function TabLayout() {
  const { t } = useTranslation();
  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: colors.primaryDark,
        tabBarInactiveTintColor: colors.muted,
        tabBarLabelStyle: { fontFamily: fonts.medium },
        headerTitleStyle: { fontFamily: fonts.semibold, color: colors.navy },
        headerRight: () => <HeaderActions />,
        sceneStyle: { backgroundColor: colors.background },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: t('mobile.pay.title'),
          tabBarLabel: t('mobile.tabs.pay'),
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="wallet-outline" size={size} color={color as string} />
          ),
        }}
      />
      <Tabs.Screen
        name="history"
        options={{
          title: t('mobile.history.title'),
          tabBarLabel: t('mobile.tabs.history'),
          tabBarIcon: ({ color, size }) => (
            <Ionicons name="time-outline" size={size} color={color as string} />
          ),
        }}
      />
    </Tabs>
  );
}

const styles = StyleSheet.create({
  actions: { flexDirection: 'row', alignItems: 'center', gap: space(3), marginRight: space(4) },
  signOut: { padding: space(1) },
});

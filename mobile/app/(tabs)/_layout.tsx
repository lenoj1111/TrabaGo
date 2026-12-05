import React, { useState, useEffect } from 'react';
import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { Platform, View, StyleSheet, ColorValue } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { COLORS, SHADOWS, BORDER_RADIUS } from '../../src/constants/theme';
import { useAuth } from '../../src/context/AuthContext';
import { notificationService } from '../../src/services/notificationService';
import { getEcho } from '../../src/services/echoService';

export default function TabLayout() {
  const { user, isAuthenticated } = useAuth();
  const insets = useSafeAreaInsets();
  const userId = user?.id || user?.user_id;
  const [unreadCount, setUnreadCount] = useState<number>(0);

  useEffect(() => {
    if (!isAuthenticated || !userId) {
      setUnreadCount(0);
      return;
    }

    notificationService.getNotifications().then((notifs) => {
      const count = notifs.filter((n) => !n.is_read).length;
      setUnreadCount(count);
    }).catch(() => {});

    let channelSubscription: any;
    getEcho().then((echo) => {
      if (!echo || typeof echo.private !== 'function') return;
      channelSubscription = echo.private(`App.Models.User.${userId}`);
      if (channelSubscription && typeof channelSubscription.listen === 'function') {
        channelSubscription.listen('.notification.created', () => {
          setUnreadCount((prev) => prev + 1);
        });
      }
    }).catch(() => {});

    return () => {
      if (channelSubscription?.stopListening) {
        channelSubscription.stopListening('.notification.created');
      }
    };
  }, [isAuthenticated, userId]);

  const bottomInset = Math.max(insets.bottom, Platform.OS === 'ios' ? 20 : 10);

  const renderTabIcon = (
    name: React.ComponentProps<typeof Ionicons>['name'],
    color: ColorValue,
    focused: boolean
  ) => (
    <View style={[styles.iconWrap, focused && styles.iconWrapActive]}>
      <Ionicons
        name={name}
        size={22}
        color={typeof color === 'number' || color == null ? COLORS.slate400 : color}
      />
    </View>
  );

  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: COLORS.navy,
        tabBarInactiveTintColor: COLORS.slate400,
        tabBarStyle: {
          backgroundColor: COLORS.white,
          borderTopColor: COLORS.borderLight,
          borderTopWidth: 1,
          height: 62 + bottomInset,
          paddingBottom: bottomInset,
          paddingTop: 8,
          elevation: 0,
          shadowOpacity: 0,
        },
        tabBarIconStyle: {
          width: 48,
          height: 28,
        },
        tabBarLabelStyle: {
          fontSize: 10.5,
          fontWeight: '600',
          letterSpacing: 0.1,
          marginTop: 2,
        },
        headerStyle: {
          backgroundColor: COLORS.white,
          elevation: 0,
          shadowOpacity: 0,
          borderBottomWidth: 1,
          borderBottomColor: COLORS.borderLight,
        },
        headerTintColor: COLORS.navy,
        headerTitleStyle: {
          fontWeight: '700',
          fontSize: 17,
          letterSpacing: -0.3,
          color: COLORS.navy,
        },
      }}>
      <Tabs.Screen
        name="index"
        options={{
          title: 'Explore',
          headerTitle: 'TrabaGo Cebu',
          tabBarIcon: ({ color, focused }) =>
            renderTabIcon(focused ? 'briefcase' : 'briefcase-outline', color, focused),
        }}
      />
      <Tabs.Screen
        name="applications"
        options={{
          title: 'Applications',
          headerTitle: 'My Applications',
          tabBarIcon: ({ color, focused }) =>
            renderTabIcon(focused ? 'document-text' : 'document-text-outline', color, focused),
        }}
      />
      <Tabs.Screen
        name="training"
        options={{
          title: 'Training',
          headerTitle: 'DMDP Skills & Courses',
          tabBarIcon: ({ color, focused }) =>
            renderTabIcon(focused ? 'school' : 'school-outline', color, focused),
        }}
      />
      <Tabs.Screen
        name="notifications"
        options={{
          title: 'Alerts',
          headerTitle: 'Notifications',
          tabBarBadge: unreadCount > 0 ? (unreadCount > 99 ? '99+' : unreadCount) : undefined,
          tabBarBadgeStyle: {
            backgroundColor: COLORS.danger,
            color: COLORS.white,
            fontSize: 10,
            fontWeight: 'bold',
          },
          tabBarIcon: ({ color, focused }) =>
            renderTabIcon(focused ? 'notifications' : 'notifications-outline', color, focused),
        }}
        listeners={{
          tabPress: () => {
            setUnreadCount(0);
          },
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: 'Profile',
          headerTitle: 'My Profile',
          tabBarIcon: ({ color, focused }) =>
            renderTabIcon(focused ? 'person' : 'person-outline', color, focused),
        }}
      />
    </Tabs>
  );
}

const styles = StyleSheet.create({
  iconWrap: {
    width: 44,
    height: 28,
    borderRadius: BORDER_RADIUS.full,
    alignItems: 'center',
    justifyContent: 'center',
  },
  iconWrapActive: {
    backgroundColor: COLORS.emerald50,
  },
});

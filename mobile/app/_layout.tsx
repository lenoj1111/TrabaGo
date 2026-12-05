import { useFonts } from 'expo-font';
import { Ionicons } from '@expo/vector-icons';
import { Stack } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { useEffect } from 'react';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import 'react-native-reanimated';

import { AuthProvider } from '../src/context/AuthContext';
import { COLORS } from '../src/constants/theme';

export {
  ErrorBoundary,
} from 'expo-router';

export const unstable_settings = {
  anchor: '(tabs)',
};

SplashScreen.preventAutoHideAsync();

export default function RootLayout() {
  const [loaded, error] = useFonts({
    SpaceMono: require('../assets/fonts/SpaceMono-Regular.ttf'),
    ...Ionicons.font,
  });

  useEffect(() => {
    if (error) throw error;
  }, [error]);

  useEffect(() => {
    if (loaded) {
      SplashScreen.hideAsync();
    }
  }, [loaded]);

  if (!loaded) {
    return null;
  }

  return (
    <SafeAreaProvider>
      <AuthProvider>
        <StatusBar style="dark" />
        <Stack
          screenOptions={{
            headerStyle: {
              backgroundColor: COLORS.white,
            },
            headerTintColor: COLORS.navy,
            headerShadowVisible: false,
            headerTitleStyle: {
              fontWeight: '600',
              fontSize: 16,
              color: COLORS.navy,
            },
            contentStyle: {
              backgroundColor: COLORS.background,
            },
          }}>
          <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
          <Stack.Screen
            name="auth/login"
            options={{
              headerShown: false,
              animation: 'fade',
            }}
          />
          <Stack.Screen
            name="auth/register"
            options={{
              title: 'Jobseeker Registration',
              headerBackTitle: 'Back',
            }}
          />
          <Stack.Screen
            name="auth/forgot-password"
            options={{
              title: 'Reset Password',
              headerBackTitle: 'Sign In',
            }}
          />
          <Stack.Screen
            name="jobs/[id]"
            options={{
              title: 'Job Details',
              headerBackTitle: 'Jobs',
            }}
          />
          <Stack.Screen
            name="jobs/apply"
            options={{
              title: 'Apply for Position',
              presentation: 'modal',
            }}
          />
          <Stack.Screen
            name="training/[id]"
            options={{
              title: 'DMDP Course Assessment',
            }}
          />
          <Stack.Screen
            name="profile/vault"
            options={{
              title: 'Credentials Vault',
            }}
          />
          <Stack.Screen
            name="profile/edit"
            options={{
              title: 'Edit Profile',
            }}
          />
        </Stack>
      </AuthProvider>
    </SafeAreaProvider>
  );
}

import { Platform } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';

// Local Machine IP on Ethernet/Wi-Fi for physical device testing
export const DEFAULT_LAN_IP = '192.168.100.9';
export const DEFAULT_PORT = '8000';

const STORAGE_KEY_BASE_URL = 'TRABAGO_API_BASE_URL';

const isLoopbackUrl = (url: string): boolean => {
  return /^https?:\/\/(localhost|127\.0\.0\.1)(:|\/|$)/i.test(url.trim());
};

/**
 * Dynamically extract host IP from Expo Metro connection if running in Expo Go
 */
const getHostFromExpo = (): string | null => {
  try {
    const hostUri =
      Constants.expoConfig?.hostUri ||
      (Constants as any).manifest?.debuggerHost ||
      (Constants as any).manifest2?.extra?.expoClient?.hostUri;
    if (hostUri) {
      const host = hostUri.split(':')[0];
      if (host) {
        return host;
      }
    }
  } catch {
    // Ignore error
  }
  return null;
};

/**
 * Determine default API base URL depending on platform & active packager host
 */
export const getDefaultApiUrl = (): string => {
  const envUrl = process.env.EXPO_PUBLIC_API_URL?.trim();

  if (Platform.OS === 'web') {
    return envUrl || `http://127.0.0.1:${DEFAULT_PORT}/api`;
  }

  // On native (Expo Go / Android / iOS), never use localhost/127.0.0.1 because that points to the phone itself
  if (envUrl && !isLoopbackUrl(envUrl)) {
    return envUrl.replace(/\/+$/, '');
  }

  // Detect host from active Expo packager if available
  const expoHost = getHostFromExpo();
  if (expoHost) {
    if (expoHost === 'localhost' || expoHost === '127.0.0.1') {
      // Android Emulator talking to Metro via adb reverse
      if (Platform.OS === 'android') {
        return `http://10.0.2.2:${DEFAULT_PORT}/api`;
      }
    } else {
      return `http://${expoHost}:${DEFAULT_PORT}/api`;
    }
  }

  // Physical device fallback to host machine LAN IP
  return `http://${DEFAULT_LAN_IP}:${DEFAULT_PORT}/api`;
};

let currentApiUrl = getDefaultApiUrl();

export const getApiBaseUrl = async (): Promise<string> => {
  const defaultUrl = getDefaultApiUrl();
  try {
    const saved = await AsyncStorage.getItem(STORAGE_KEY_BASE_URL);
    if (saved) {
      // Auto-heal stale loopback or old default LAN IP saved on native devices
      if (Platform.OS !== 'web' && (isLoopbackUrl(saved) || saved.includes('192.168.1.6'))) {
        await AsyncStorage.removeItem(STORAGE_KEY_BASE_URL);
        currentApiUrl = defaultUrl;
        return defaultUrl;
      }
      currentApiUrl = saved;
      return saved;
    }
  } catch {
    // fallback
  }
  currentApiUrl = defaultUrl;
  return currentApiUrl;
};

export const setApiBaseUrl = async (url: string): Promise<void> => {
  currentApiUrl = url.replace(/\/+$/, '');
  await AsyncStorage.setItem(STORAGE_KEY_BASE_URL, currentApiUrl);
};

export const getCurrentApiUrlSync = (): string => currentApiUrl;

import AsyncStorage from '@react-native-async-storage/async-storage';

export const OFFLINE_ORDERS_KEY = 'offline.orders';

export async function initializeLocalDatabase(): Promise<void> {}

export async function readLocalData<T>(key: string): Promise<T | null> {
  const value = await AsyncStorage.getItem(`@luxor:${key}`);
  return value ? (JSON.parse(value) as T) : null;
}

export async function writeLocalData(key: string, value: unknown): Promise<void> {
  await AsyncStorage.setItem(`@luxor:${key}`, JSON.stringify(value));
}

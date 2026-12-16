import * as SQLite from 'expo-sqlite';

export const OFFLINE_ORDERS_KEY = 'offline.orders';

const dbPromise = SQLite.openDatabaseAsync('luxor-offline.db');

export async function initializeLocalDatabase(): Promise<void> {
  const db = await dbPromise;
  await db.execAsync(`
    PRAGMA journal_mode = WAL;
    CREATE TABLE IF NOT EXISTS local_data (
      key TEXT PRIMARY KEY NOT NULL,
      value TEXT NOT NULL,
      updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
  `);
}

export async function readLocalData<T>(key: string): Promise<T | null> {
  await initializeLocalDatabase();
  const db = await dbPromise;
  const row = await db.getFirstAsync<{ value: string }>(
    'SELECT value FROM local_data WHERE key = ?',
    key,
  );
  return row ? (JSON.parse(row.value) as T) : null;
}

export async function writeLocalData(key: string, value: unknown): Promise<void> {
  await initializeLocalDatabase();
  const db = await dbPromise;
  await db.runAsync(
    `INSERT INTO local_data (key, value, updated_at)
     VALUES (?, ?, CURRENT_TIMESTAMP)
     ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = CURRENT_TIMESTAMP`,
    key,
    JSON.stringify(value),
  );
}

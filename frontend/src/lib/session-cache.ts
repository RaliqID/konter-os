/**
 * Cache baca sesi (DECISION_LOG D-003 / SPEC §6.15 butir 2): baca boleh di-cache
 * di memori tab saja. Tidak ada cache persisten untuk data keuangan; cache ini
 * dibersihkan saat logout melalui `purgeClientState`.
 */

export interface CacheEntry<T> {
  value: T;
  storedAt: string;
}

const store = new Map<string, CacheEntry<unknown>>();

export function readCache<T>(key: string): CacheEntry<T> | undefined {
  const entry = store.get(key);
  if (entry === undefined) return undefined;
  return { value: entry.value as T, storedAt: entry.storedAt };
}

export function writeCache<T>(key: string, value: T): void {
  store.set(key, { value, storedAt: new Date().toISOString() });
}

export function clearSessionCache(): number {
  const size = store.size;
  store.clear();
  return size;
}

export function sessionCacheSize(): number {
  return store.size;
}

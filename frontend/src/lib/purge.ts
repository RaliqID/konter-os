/**
 * Purge state klien pada logout (DECISION_LOG D-003, SPEC §6.15 butir 3, L-07):
 * cache memori sesi, Cache Storage (service worker), IndexedDB, dan web storage.
 * Data keuangan tidak boleh tertinggal untuk kasir berikutnya di PC bergantian.
 */

import { clearSessionCache } from "./session-cache";

const SESSION_STORAGE_PREFIX = "konter:";
const FALLBACK_DATABASES = ["konter-os"];

export interface PurgeReport {
  cacheNames: string[];
  databases: string[];
  storageKeys: string[];
}

interface IdbFactoryWithDatabases extends IDBFactory {
  databases: () => Promise<Array<{ name?: string }>>;
}

function hasDatabasesMethod(factory: IDBFactory): factory is IdbFactoryWithDatabases {
  return "databases" in factory && typeof factory.databases === "function";
}

function deleteDatabase(name: string): Promise<void> {
  return new Promise((resolve) => {
    const request = indexedDB.deleteDatabase(name);
    request.onsuccess = () => resolve();
    request.onerror = () => resolve();
    request.onblocked = () => resolve();
  });
}

async function listDatabases(): Promise<string[]> {
  if (!hasDatabasesMethod(indexedDB)) return FALLBACK_DATABASES;
  try {
    const entries = await indexedDB.databases();
    const names = entries.map((entry) => entry.name).filter((name): name is string => typeof name === "string");
    return names.length > 0 ? names : FALLBACK_DATABASES;
  } catch {
    return FALLBACK_DATABASES;
  }
}

function purgeWebStorage(): string[] {
  const removed: string[] = [];
  for (const storage of [window.localStorage, window.sessionStorage]) {
    const keys: string[] = [];
    for (let index = 0; index < storage.length; index += 1) {
      const key = storage.key(index);
      if (key !== null && key.startsWith(SESSION_STORAGE_PREFIX)) keys.push(key);
    }
    for (const key of keys) {
      storage.removeItem(key);
      removed.push(key);
    }
  }
  return removed;
}

function notifyServiceWorkerPurge(): void {
  if (typeof navigator === "undefined" || !("serviceWorker" in navigator)) return;
  try {
    navigator.serviceWorker.controller?.postMessage({ type: "PURGE_CACHES" });
  } catch {
    // Best-effort notification; CacheStorage tetap dihapus langsung di bawah.
  }
}

export async function purgeClientState(): Promise<PurgeReport> {
  const report: PurgeReport = { cacheNames: [], databases: [], storageKeys: [] };
  clearSessionCache();
  if (typeof window === "undefined") return report;

  report.storageKeys = purgeWebStorage();
  notifyServiceWorkerPurge();

  if (typeof caches !== "undefined") {
    const names = await caches.keys();
    await Promise.all(names.map((name) => caches.delete(name)));
    report.cacheNames = names;
  }

  if (typeof indexedDB !== "undefined") {
    const names = await listDatabases();
    for (const name of names) {
      await deleteDatabase(name);
    }
    report.databases = names;
  }

  return report;
}

/** Alias eksplisit sesuai kontrak purge CacheStorage + IndexedDB + storage sesi saat logout (L-07). */
export const purgeClientCaches = purgeClientState;

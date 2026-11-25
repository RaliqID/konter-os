import { MoneyError, parseDecimal } from "./money";

export type JsonRecord = Record<string, unknown>;

export function asRecord(value: unknown): JsonRecord | null {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  return value as JsonRecord;
}

export function readString(record: JsonRecord, key: string): string | null {
  const value = record[key];
  if (typeof value !== "string") return null;
  const trimmed = value.trim();
  return trimmed.length > 0 ? trimmed : null;
}

/** Uang dari API wajib string desimal (D-006). Nilai lain diabaikan. */
export function readDecimal(record: JsonRecord, key: string): string | null {
  const value = readString(record, key);
  if (value === null) return null;
  try {
    parseDecimal(value);
    return value;
  } catch (error) {
    if (error instanceof MoneyError) return null;
    throw error;
  }
}

export function readCount(record: JsonRecord, key: string): number | null {
  const value = record[key];
  if (typeof value !== "number" || !Number.isInteger(value) || value < 0) return null;
  return value;
}

export function readBoolean(record: JsonRecord, key: string): boolean | null {
  const value = record[key];
  return typeof value === "boolean" ? value : null;
}

/** Menerima `[...]` maupun `{ data: [...] }` tanpa menyentuh tipe `any`. */
export function extractRecords(value: unknown): JsonRecord[] {
  const direct = Array.isArray(value) ? value : asRecord(value)?.data;
  if (!Array.isArray(direct)) return [];
  return direct.map(asRecord).filter((record): record is JsonRecord => record !== null);
}

export function readMeta(value: unknown): JsonRecord | null {
  const record = asRecord(value);
  return record === null ? null : asRecord(record.meta);
}

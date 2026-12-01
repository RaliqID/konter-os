import { MoneyError, multiplyMoney, parseDecimal, subtractMoney, sumMoney } from "./money";
import { asRecord, extractRecords, readBoolean, readCount, readDecimal, readMeta, readString, type JsonRecord } from "./response";
import type {
  ImportResult,
  ImportRowError,
  OpeningBalanceItemDraft,
  OpeningBalancePreview,
  OpeningBalanceResult,
  ProductItem,
  ProductKind,
  ProductsListResult,
} from "./products-types";

function parseProductKind(value: string | null): ProductKind {
  if (value === "digital" || value === "service") return value;
  return "goods";
}

function readDecimalOrNumericString(record: JsonRecord, key: string): string | null {
  const fromString = readDecimal(record, key);
  if (fromString !== null) return fromString;
  const raw = record[key];
  if (typeof raw === "number" && Number.isFinite(raw)) {
    return raw.toString();
  }
  return null;
}

function parseProductRecord(record: JsonRecord): ProductItem | null {
  const id = readString(record, "id");
  const sku = readString(record, "sku");
  const name = readString(record, "name");
  const sellPrice = readDecimal(record, "sell_price");
  if (id === null || sku === null || name === null || sellPrice === null) {
    return null;
  }

  return {
    id,
    sku,
    barcode: readString(record, "barcode"),
    name,
    categoryId: readString(record, "category_id"),
    categoryName: readString(record, "category_name"),
    kind: parseProductKind(readString(record, "kind")),
    trackSerial: readBoolean(record, "track_serial") ?? false,
    sellPrice,
    costPrice: readDecimal(record, "cost_price"),
    qtyOnHand: readDecimalOrNumericString(record, "qty_on_hand") ?? "0",
    avgCost: readDecimal(record, "avg_cost"),
    isActive: readBoolean(record, "is_active") ?? true,
  };
}

export function parseProductsListResponse(raw: unknown): ProductsListResult {
  const records = extractRecords(raw);
  const items = records
    .map(parseProductRecord)
    .filter((item): item is ProductItem => item !== null);
  const meta = readMeta(raw);
  const count = meta !== null ? (readCount(meta, "count") ?? items.length) : items.length;
  const canViewCost = meta !== null ? (readBoolean(meta, "can_view_cost") ?? false) : false;

  return {
    items,
    count,
    canViewCost,
  };
}

function parseImportRowError(raw: unknown): ImportRowError | null {
  const record = asRecord(raw);
  if (record === null) return null;
  const row = readCount(record, "row");
  const reason = readString(record, "reason");
  if (row === null || reason === null) return null;
  return {
    row,
    sku: readString(record, "sku") ?? "-",
    reason,
  };
}

export function parseImportResponse(raw: unknown): ImportResult | null {
  const root = asRecord(raw);
  if (root === null) return null;
  const data = asRecord(root.data) ?? root;
  const summaryRecord = asRecord(data.summary);
  if (summaryRecord === null) return null;

  const total = readCount(summaryRecord, "total");
  const inserted = readCount(summaryRecord, "inserted");
  const updated = readCount(summaryRecord, "updated");
  const failed = readCount(summaryRecord, "failed");
  const durationMs = readCount(summaryRecord, "duration_ms") ?? 0;

  if (total === null || inserted === null || updated === null || failed === null) {
    return null;
  }

  const rawErrors = Array.isArray(data.errors) ? data.errors : [];
  const errors = rawErrors
    .map(parseImportRowError)
    .filter((item): item is ImportRowError => item !== null);

  return {
    summary: {
      total,
      inserted,
      updated,
      failed,
      durationMs,
    },
    errors,
  };
}

export function parseOpeningBalanceResponse(raw: unknown): OpeningBalanceResult | null {
  const root = asRecord(raw);
  if (root === null) return null;
  const data = asRecord(root.data) ?? root;

  const journalEntryId = readString(data, "journal_entry_id");
  const rawEntryNo = data.journal_entry_no;
  const journalEntryNo =
    typeof rawEntryNo === "string"
      ? rawEntryNo
      : typeof rawEntryNo === "number" && Number.isFinite(rawEntryNo)
        ? String(rawEntryNo)
        : null;
  const stockItemsCount = readCount(data, "stock_items_count") ?? readCount(data, "items_count");
  const stockTotalValue = readDecimal(data, "stock_total_value");
  const cashAmount = readDecimal(data, "cash_amount");
  const receivablesAmount = readDecimal(data, "receivables_amount");
  const ownerEquityAmount = readDecimal(data, "owner_equity_amount");
  const openingVariance = readDecimal(data, "opening_variance") ?? readDecimal(data, "variance_amount");

  if (
    journalEntryId === null ||
    journalEntryNo === null ||
    stockItemsCount === null ||
    stockTotalValue === null ||
    cashAmount === null ||
    receivablesAmount === null ||
    ownerEquityAmount === null ||
    openingVariance === null
  ) {
    return null;
  }

  return {
    journalEntryId,
    journalEntryNo,
    stockItemsCount,
    stockTotalValue,
    cashAmount,
    receivablesAmount,
    ownerEquityAmount,
    openingVariance,
  };
}

/**
 * Sanitasi input angka desimal non-negatif untuk form uang/kuantitas tanpa `Number()`.
 */
export function sanitizeDecimalText(raw: string, maxDecimals: number): string {
  const cleaned = raw.replace(/[^\d.]/g, "");
  const dotIndex = cleaned.indexOf(".");
  if (dotIndex === -1) {
    return cleaned;
  }
  const integerPart = cleaned.slice(0, dotIndex);
  const fractionPart = cleaned.slice(dotIndex + 1).replace(/\./g, "").slice(0, maxDecimals);
  return `${integerPart}.${fractionPart}`;
}

/** Mengubah input desimal aman menjadi string valid (kosong/titik tunggal => "0"). */
export function normalizeDecimalOrZero(raw: string): string {
  const trimmed = raw.trim();
  if (trimmed.length === 0 || trimmed === ".") return "0";
  const normalized = trimmed.startsWith(".") ? `0${trimmed}` : trimmed.endsWith(".") ? trimmed.slice(0, -1) : trimmed;
  try {
    parseDecimal(normalized);
    return normalized;
  } catch (error) {
    if (error instanceof MoneyError) return "0";
    throw error;
  }
}

export function isValidPositiveDecimal(raw: string): boolean {
  const trimmed = raw.trim();
  if (trimmed.length === 0 || trimmed === ".") return false;
  const candidate = trimmed.startsWith(".") ? `0${trimmed}` : trimmed.endsWith(".") ? trimmed.slice(0, -1) : trimmed;
  try {
    const parsed = parseDecimal(candidate);
    return !parsed.negative && parsed.digits > BigInt(0);
  } catch {
    return false;
  }
}

export function isValidNonNegativeDecimal(raw: string): boolean {
  const trimmed = raw.trim();
  if (trimmed.length === 0) return true;
  if (trimmed === ".") return false;
  const candidate = trimmed.startsWith(".") ? `0${trimmed}` : trimmed.endsWith(".") ? trimmed.slice(0, -1) : trimmed;
  try {
    const parsed = parseDecimal(candidate);
    return !parsed.negative;
  } catch {
    return false;
  }
}

export function computeOpeningBalancePreview(
  cashRaw: string,
  receivablesRaw: string,
  ownerEquityRaw: string,
  items: readonly OpeningBalanceItemDraft[],
): OpeningBalancePreview {
  const lineTotals = items.map((item) => {
    const qty = normalizeDecimalOrZero(item.qty);
    const unitCost = normalizeDecimalOrZero(item.unitCost);
    return multiplyMoney(unitCost, qty);
  });

  const stockTotalValue = lineTotals.length === 0 ? "0" : sumMoney(lineTotals);
  const cashAmount = normalizeDecimalOrZero(cashRaw);
  const receivablesAmount = normalizeDecimalOrZero(receivablesRaw);
  const ownerEquity = normalizeDecimalOrZero(ownerEquityRaw);
  const totalAssets = sumMoney([cashAmount, receivablesAmount, stockTotalValue]);
  const openingVariance = subtractMoney(totalAssets, ownerEquity);

  return {
    stockTotalValue,
    totalAssets,
    ownerEquity,
    openingVariance,
  };
}

export function createIdempotencyKey(): string {
  if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
    return crypto.randomUUID();
  }
  return `ob-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

export function formatQuantity(raw: string): string {
  try {
    const parsed = parseDecimal(raw);
    if (parsed.scale === 0) return parsed.digits.toString();
    const text = raw.trim();
    const trimmedDecimals = text.replace(/(\.\d*?[1-9])0+$/, "$1").replace(/\.0+$/, "");
    return trimmedDecimals;
  } catch {
    return raw;
  }
}

import { compareMoney, sumMoney } from "./money.ts";
import { toMoneyScale } from "./pos-math.ts";
import type { PosCustomer, PosProduct, PosSaleResult, PosShiftInfo, ProductKind } from "./pos-types.ts";
import { asRecord, extractRecords, readBoolean, readDecimal, readString } from "./response";

function readProductKind(value: string | null): ProductKind {
  if (value === "service" || value === "digital") return value;
  return "goods";
}

/**
 * Mem-parsing respons katalog dari API.
 * Sengaja TIDAK membaca `cost_price`, `avg_cost`, `margin`, atau `profit`
 * agar data sensitif tidak pernah memasuki state klien maupun DOM kasir.
 */
export function parseCatalogResponse(raw: unknown): PosProduct[] {
  const records = extractRecords(raw);
  const products: PosProduct[] = [];

  for (const record of records) {
    const id = readString(record, "id");
    const name = readString(record, "name");
    const sellPrice = readDecimal(record, "sell_price") ?? readDecimal(record, "sellPrice");
    if (id === null || name === null || sellPrice === null) continue;

    const sku = readString(record, "sku") ?? id.slice(0, 8).toUpperCase();
    const barcode = readString(record, "barcode");
    const categoryName = readString(record, "category_name") ?? readString(record, "category");
    const kind = readProductKind(readString(record, "kind"));
    const unit = readString(record, "unit") ?? "pcs";
    const stockQty =
      readDecimal(record, "qty_on_hand") ??
      readDecimal(record, "stock_qty") ??
      readDecimal(record, "stock");
    const isActive = readBoolean(record, "is_active") ?? true;
    if (!isActive) continue;

    products.push({
      id,
      sku,
      barcode,
      name,
      categoryName,
      kind,
      unit,
      sellPrice: toMoneyScale(sellPrice),
      stockQty,
      isActive,
    });
  }

  return products;
}

export function parseCustomersWithReceivables(customersRaw: unknown, receivablesRaw: unknown): PosCustomer[] {
  const byId = new Map<string, PosCustomer>();

  for (const record of extractRecords(customersRaw)) {
    const id = readString(record, "id");
    const name = readString(record, "name");
    if (id === null || name === null) continue;
    byId.set(id, {
      id,
      name,
      phone: readString(record, "phone"),
      openReceivableTotal: "0.00",
      openReceivableCount: 0,
      maxOverdueDays: 0,
      oldestDueDate: null,
    });
  }

  for (const rec of extractRecords(receivablesRaw)) {
    const customerId = readString(rec, "customer_id");
    if (customerId === null) continue;

    const status = readString(rec, "status");
    if (status === "paid" || status === "written_off") continue;

    const outstanding = readDecimal(rec, "outstanding") ?? readDecimal(rec, "amount");
    if (outstanding === null || compareMoney(outstanding, "0") <= 0) continue;

    const overdueRaw = rec.overdue_days;
    const overdueDays =
      typeof overdueRaw === "number" && Number.isFinite(overdueRaw) ? Math.max(0, Math.trunc(overdueRaw)) : 0;
    const dueDate = readString(rec, "due_date");

    const existing = byId.get(customerId);
    const customerName = readString(rec, "customer_name") ?? existing?.name ?? "Pelanggan";
    const nextTotal = toMoneyScale(sumMoney([existing?.openReceivableTotal ?? "0.00", outstanding]));
    const nextCount = (existing?.openReceivableCount ?? 0) + 1;
    const nextMaxOverdue = Math.max(existing?.maxOverdueDays ?? 0, overdueDays);
    const nextOldestDue =
      existing?.oldestDueDate !== null && existing?.oldestDueDate !== undefined
        ? dueDate !== null && dueDate < existing.oldestDueDate
          ? dueDate
          : existing.oldestDueDate
        : dueDate;

    byId.set(customerId, {
      id: customerId,
      name: customerName,
      phone: existing?.phone ?? null,
      openReceivableTotal: nextTotal,
      openReceivableCount: nextCount,
      maxOverdueDays: nextMaxOverdue,
      oldestDueDate: nextOldestDue,
    });
  }

  return Array.from(byId.values()).sort((left, right) => left.name.localeCompare(right.name, "id"));
}

export function parseShiftResponse(raw: unknown): PosShiftInfo | null {
  const outer = asRecord(raw);
  if (outer === null) return null;
  const data = outer.data === undefined ? outer : asRecord(outer.data);
  if (data === null) return null;

  const id = readString(data, "id");
  const branchId = readString(data, "branch_id");
  const cashAccountId = readString(data, "cash_account_id");
  const openingFloat = readDecimal(data, "opening_float");
  const businessDate = readString(data, "business_date");
  const status = readString(data, "status");
  if (
    id === null ||
    branchId === null ||
    cashAccountId === null ||
    openingFloat === null ||
    businessDate === null ||
    status === null
  ) {
    return null;
  }

  const openedByRaw = asRecord(data.opened_by);
  const openedByName = openedByRaw !== null ? readString(openedByRaw, "name") : null;
  const openedById = openedByRaw !== null ? readString(openedByRaw, "id") : null;
  const openedBy = openedByName !== null ? { id: openedById ?? "", name: openedByName } : null;

  return {
    id,
    branchId,
    cashAccountId,
    openingFloat: toMoneyScale(openingFloat),
    businessDate,
    status,
    expectedCash: readDecimal(data, "expected_cash"),
    openedBy,
    // Bila backend tidak mengirim `is_mine`, anggap milik sendiri agar tidak
    // salah memblokir kasir pada laci yang sah (kontrak baru selalu mengirimnya).
    isMine: readBoolean(data, "is_mine") ?? true,
  };
}

export function parseSaleResponse(raw: unknown): PosSaleResult | null {
  const outer = asRecord(raw);
  if (outer === null) return null;
  const data = outer.data === undefined ? outer : asRecord(outer.data);
  if (data === null) return null;

  const id = readString(data, "id");
  const docNo = readString(data, "doc_no");
  const businessDate = readString(data, "business_date");
  const lifecycle = readString(data, "lifecycle");
  const paymentStatusRaw = readString(data, "payment_status");
  const subtotal = readDecimal(data, "subtotal");
  const discountTotal = readDecimal(data, "discount_total");
  const roundingAdjustment = readDecimal(data, "rounding_adjustment");
  const total = readDecimal(data, "total");
  const amountPaid = readDecimal(data, "amount_paid");
  const outstanding = readDecimal(data, "outstanding");
  const idempotencyKey = readString(data, "idempotency_key");

  if (
    id === null ||
    docNo === null ||
    businessDate === null ||
    lifecycle === null ||
    subtotal === null ||
    discountTotal === null ||
    roundingAdjustment === null ||
    total === null ||
    amountPaid === null ||
    outstanding === null ||
    idempotencyKey === null
  ) {
    return null;
  }

  const paymentStatus =
    paymentStatusRaw === "partial" || paymentStatusRaw === "unpaid" ? paymentStatusRaw : "paid";

  return {
    id,
    docNo,
    businessDate,
    lifecycle,
    paymentStatus,
    subtotal,
    discountTotal,
    roundingAdjustment,
    total,
    amountPaid,
    outstanding,
    change: readDecimal(data, "change"),
    journalEntryNo: readString(data, "journal_entry_no"),
    idempotencyKey,
    idempotentReplay: readBoolean(data, "idempotent_replay") ?? false,
  };
}

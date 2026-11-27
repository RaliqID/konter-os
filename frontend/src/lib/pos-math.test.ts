import test from "node:test";
import assert from "node:assert/strict";

import {
  addDaysToBusinessDate,
  buildPlainTextReceipt,
  computeCartTotals,
  computeCashSettlement,
  computeReceivableAgingTone,
  sanitizeNumericDigits,
} from "./pos-math.ts";
import type { PosCartItem, PosProduct, PosReceiptData } from "./pos-types.ts";

function makeProduct(overrides: Partial<PosProduct> = {}): PosProduct {
  return {
    id: "01900000-0000-7000-8000-000000000001",
    sku: "CASE-01",
    barcode: "8991234567890",
    name: "Softcase Bening Samsung A55",
    categoryName: "Aksesoris",
    kind: "goods",
    unit: "pcs",
    sellPrice: "25000.00",
    stockQty: "10.000",
    isActive: true,
    ...overrides,
  };
}

test("sanitizeNumericDigits membersihkan karakter non-digit tanpa Number()", () => {
  assert.equal(sanitizeNumericDigits("Rp 50.000"), "50000");
  assert.equal(sanitizeNumericDigits("0002500"), "2500");
  assert.equal(sanitizeNumericDigits(""), "0");
  assert.equal(sanitizeNumericDigits("000"), "0");
});

test("computeCartTotals menghitung subtotal, diskon, dan pembulatan Rp100 half-up dengan BigInt", () => {
  const items: PosCartItem[] = [
    {
      product: makeProduct({ sellPrice: "23675.00" }),
      qty: "2",
      lineDiscount: "0.00",
    },
  ];

  const totals = computeCartTotals(items);
  assert.equal(totals.subtotal, "47350.00");
  assert.equal(totals.total, "47350.00");
  assert.equal(totals.roundedTotal, "47400.00");
  assert.equal(totals.roundingAdjustment, "50.00");
  assert.equal(totals.totalQty, "2");
});

test("computeCashSettlement tunai penuh menghitung kembalian setelah pembulatan Rp100 half-up", () => {
  const settlement = computeCashSettlement({
    total: "47340.00",
    roundedTotal: "47300.00",
    roundingAdjustment: "-40.00",
    method: "cash",
    mode: "full",
    cashReceivedInput: "50000",
  });

  assert.equal(settlement.isValid, true);
  assert.equal(settlement.amountPaid, "47300.00");
  assert.equal(settlement.change, "2700.00");
  assert.equal(settlement.outstanding, "0.00");
  assert.equal(settlement.effectiveRounding, "-40.00");
});

test("computeCashSettlement menolak tunai kurang pada mode penuh", () => {
  const settlement = computeCashSettlement({
    total: "25000.00",
    roundedTotal: "25000.00",
    roundingAdjustment: "0.00",
    method: "cash",
    mode: "full",
    cashReceivedInput: "20000",
  });

  assert.equal(settlement.isValid, false);
  assert.ok(settlement.errorMessage?.includes("kurang"));
});

test("computeCashSettlement mode sebagian menghitung sisa piutang tanpa pembulatan", () => {
  const settlement = computeCashSettlement({
    total: "200000.00",
    roundedTotal: "200000.00",
    roundingAdjustment: "0.00",
    method: "cash",
    mode: "partial",
    cashReceivedInput: "50000",
  });

  assert.equal(settlement.isValid, true);
  assert.equal(settlement.amountPaid, "50000.00");
  assert.equal(settlement.outstanding, "150000.00");
  assert.equal(settlement.change, "0.00");
  assert.equal(settlement.effectiveRounding, "0.00");
});

test("computeReceivableAgingTone mengelompokkan umur piutang ke info, warning, danger", () => {
  assert.equal(computeReceivableAgingTone(10), "info");
  assert.equal(computeReceivableAgingTone(35), "warning");
  assert.equal(computeReceivableAgingTone(75), "danger");
});

test("buildPlainTextReceipt menghormati lebar maksimum 32 kolom untuk 58mm dan memuat blok piutang", () => {
  const receipt: PosReceiptData = {
    storeName: "KONTER UTAMA",
    storeAddress: "Jl. Merdeka No. 10",
    storePhone: "0812-0000-1111",
    docNo: "INV-20261126-0001",
    issuedAtIso: "2026-11-26T09:00:00+07:00",
    cashierLabel: "Andi (Kasir)",
    shiftCode: "SHIFT-01",
    customerName: "Siti Aminah",
    customerPreviousDebt: "100000.00",
    lines: [
      {
        name: "Kabel Data Type-C Fast Charging 1M",
        qty: "2",
        unitPrice: "25000.00",
        lineDiscount: "0.00",
        lineTotal: "50000.00",
      },
    ],
    subtotal: "50000.00",
    discountTotal: "0.00",
    roundingAdjustment: "0.00",
    total: "50000.00",
    method: "cash",
    amountTendered: "20000.00",
    amountPaid: "20000.00",
    change: "0.00",
    outstanding: "30000.00",
    dueDate: addDaysToBusinessDate("2026-11-26", 14),
    isPreview: false,
    copyNumber: 1,
    isVoided: false,
  };

  const text58 = buildPlainTextReceipt(receipt, "58mm");
  for (const line of text58.split("\n")) {
    assert.ok(line.length <= 32, `Baris melebihi 32 karakter: "${line}" (${line.length})`);
  }
  assert.ok(text58.includes("Sisa Piutang"));
  assert.ok(text58.includes("2026-12-10"));
});

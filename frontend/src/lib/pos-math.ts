import {
  MoneyError,
  compareMoney,
  formatRupiah,
  multiplyMoney,
  parseDecimal,
  roundMoney,
  subtractMoney,
  sumMoney,
  type Decimal,
} from "./money.ts";
import type {
  PaymentMethod,
  PaymentMode,
  PosCartItem,
  PosReceiptData,
  ProductKind,
  ReceiptPaperWidth,
} from "./pos-types.ts";

export interface LineAmounts {
  readonly gross: Decimal;
  readonly discount: Decimal;
  readonly lineTotal: Decimal;
  readonly valid: boolean;
}

export interface CartTotals {
  readonly itemCount: number;
  readonly totalQty: Decimal;
  readonly subtotal: Decimal;
  readonly discountTotal: Decimal;
  readonly total: Decimal;
  readonly roundedTotal: Decimal;
  readonly roundingAdjustment: Decimal;
}

export interface CashSettlement {
  readonly isValid: boolean;
  readonly amountPaid: Decimal;
  readonly change: Decimal;
  readonly outstanding: Decimal;
  readonly effectiveRounding: Decimal;
  readonly errorMessage: string | null;
}

export type DebtBannerTone = "info" | "warning" | "danger";

/** Memastikan input numerik hanya memuat digit bulat rupiah tanpa `Number()`. */
export function sanitizeNumericDigits(raw: string): string {
  const digitsOnly = raw.replace(/\D+/g, "");
  if (digitsOnly.length === 0) return "0";
  const trimmed = digitsOnly.replace(/^0+(?=\d)/, "");
  return trimmed.length === 0 ? "0" : trimmed;
}

/** Memformat string desimal menjadi 2 angka di belakang koma (numeric(19,2)). */
export function toMoneyScale(value: Decimal): Decimal {
  const parsed = parseDecimal(value);
  const negative = parsed.negative && parsed.digits !== BigInt(0);
  if (parsed.scale === 2) {
    const integerPart = (parsed.digits / BigInt(100)).toString();
    const fracPart = (parsed.digits % BigInt(100)).toString().padStart(2, "0");
    return `${negative ? "-" : ""}${integerPart}.${fracPart}`;
  }
  if (parsed.scale < 2) {
    const scaled = parsed.digits * BigInt(10) ** BigInt(2 - parsed.scale);
    const integerPart = (scaled / BigInt(100)).toString();
    const fracPart = (scaled % BigInt(100)).toString().padStart(2, "0");
    return `${negative ? "-" : ""}${integerPart}.${fracPart}`;
  }
  const rounded = roundMoney(value, "1");
  const roundedParsed = parseDecimal(rounded);
  const base = (roundedParsed.digits / BigInt(10) ** BigInt(roundedParsed.scale)).toString();
  return `${negative ? "-" : ""}${base}.00`;
}

/** Memformat angka kuantitas tanpa desimal berlebih untuk tampilan ringkas (mis. `2.000` -> `2`). */
export function formatQtyDisplay(qty: Decimal): string {
  const parsed = parseDecimal(qty);
  if (parsed.scale === 0) return `${parsed.negative ? "-" : ""}${parsed.digits.toString()}`;
  const divisor = BigInt(10) ** BigInt(parsed.scale);
  const whole = parsed.digits / divisor;
  const remainder = parsed.digits % divisor;
  if (remainder === BigInt(0)) {
    return `${parsed.negative ? "-" : ""}${whole.toString()}`;
  }
  const frac = remainder.toString().padStart(parsed.scale, "0").replace(/0+$/, "");
  return `${parsed.negative ? "-" : ""}${whole.toString()}.${frac}`;
}

export function computeLineAmounts(unitPrice: Decimal, qty: Decimal, lineDiscount: Decimal): LineAmounts {
  const gross = toMoneyScale(multiplyMoney(unitPrice, qty));
  const discount = toMoneyScale(lineDiscount);
  const lineTotal = toMoneyScale(subtractMoney(gross, discount));
  const valid =
    compareMoney(qty, "0") > 0 &&
    compareMoney(discount, "0") >= 0 &&
    compareMoney(lineTotal, "0") >= 0;

  return {
    gross,
    discount,
    lineTotal,
    valid,
  };
}

export function computeCartTotals(items: readonly PosCartItem[]): CartTotals {
  if (items.length === 0) {
    return {
      itemCount: 0,
      totalQty: "0",
      subtotal: "0.00",
      discountTotal: "0.00",
      total: "0.00",
      roundedTotal: "0.00",
      roundingAdjustment: "0.00",
    };
  }

  const lineTotals: Decimal[] = [];
  const discounts: Decimal[] = [];
  const qtys: Decimal[] = [];

  for (const item of items) {
    const line = computeLineAmounts(item.product.sellPrice, item.qty, item.lineDiscount);
    lineTotals.push(line.lineTotal);
    discounts.push(line.discount);
    qtys.push(item.qty);
  }

  const subtotal = toMoneyScale(sumMoney(lineTotals));
  const discountTotal = toMoneyScale(sumMoney(discounts));
  const total = subtotal;
  const roundedTotal = toMoneyScale(roundMoney(total, "100"));
  const roundingAdjustment = toMoneyScale(subtractMoney(roundedTotal, total));
  const totalQty = sumMoney(qtys);

  return {
    itemCount: items.length,
    totalQty,
    subtotal,
    discountTotal,
    total,
    roundedTotal,
    roundingAdjustment,
  };
}

/**
 * Menghitung penyelesaian pembayaran sesuai logika `SalesService.php`:
 * - Mode penuh + tunai: menggunakan pembulatan Rp100 half-up (D-011), kembalian = diterima - dibulatkan.
 * - Mode penuh + non-tunai: bayar pas sesuai `total`, tanpa pembulatan tunai.
 * - Mode sebagian: `0 <= dibayar < total`, pembulatan tidak berlaku, sisa masuk piutang.
 */
export function computeCashSettlement(params: {
  readonly total: Decimal;
  readonly roundedTotal: Decimal;
  readonly roundingAdjustment: Decimal;
  readonly method: PaymentMethod;
  readonly mode: PaymentMode;
  readonly cashReceivedInput: Decimal;
}): CashSettlement {
  const { total, roundedTotal, roundingAdjustment, method, mode, cashReceivedInput } = params;

  if (compareMoney(total, "0") <= 0) {
    return {
      isValid: false,
      amountPaid: "0.00",
      change: "0.00",
      outstanding: "0.00",
      effectiveRounding: "0.00",
      errorMessage: "Total transaksi harus lebih dari Rp0.",
    };
  }

  if (mode === "partial") {
    let paid = "0.00";
    try {
      paid = toMoneyScale(cashReceivedInput);
    } catch (error) {
      if (error instanceof MoneyError) {
        return {
          isValid: false,
          amountPaid: "0.00",
          change: "0.00",
          outstanding: total,
          effectiveRounding: "0.00",
          errorMessage: "Nominal pembayaran sebagian tidak sah.",
        };
      }
      throw error;
    }

    if (compareMoney(paid, "0") < 0) {
      return {
        isValid: false,
        amountPaid: "0.00",
        change: "0.00",
        outstanding: total,
        effectiveRounding: "0.00",
        errorMessage: "Nominal dibayar tidak boleh kurang dari Rp0.",
      };
    }

    if (compareMoney(paid, total) >= 0) {
      return {
        isValid: false,
        amountPaid: paid,
        change: "0.00",
        outstanding: "0.00",
        effectiveRounding: "0.00",
        errorMessage: "Pembayaran sebagian harus kurang dari total belanja. Gunakan mode Bayar Penuh jika lunas.",
      };
    }

    const outstanding = toMoneyScale(subtractMoney(total, paid));
    return {
      isValid: true,
      amountPaid: paid,
      change: "0.00",
      outstanding,
      effectiveRounding: "0.00",
      errorMessage: null,
    };
  }

  if (method !== "cash") {
    return {
      isValid: true,
      amountPaid: total,
      change: "0.00",
      outstanding: "0.00",
      effectiveRounding: "0.00",
      errorMessage: null,
    };
  }

  let tendered = "0.00";
  try {
    tendered = toMoneyScale(cashReceivedInput);
  } catch (error) {
    if (error instanceof MoneyError) {
      return {
        isValid: false,
        amountPaid: "0.00",
        change: "0.00",
        outstanding: "0.00",
        effectiveRounding: roundingAdjustment,
        errorMessage: "Nominal tunai diterima tidak sah.",
      };
    }
    throw error;
  }

  if (compareMoney(tendered, roundedTotal) < 0) {
    return {
      isValid: false,
      amountPaid: tendered,
      change: "0.00",
      outstanding: "0.00",
      effectiveRounding: roundingAdjustment,
      errorMessage: `Tunai kurang ${formatRupiah(subtractMoney(roundedTotal, tendered))}. Gunakan mode Sebagian / Piutang jika pelanggan mencicil.`,
    };
  }

  const change = toMoneyScale(subtractMoney(tendered, roundedTotal));
  return {
    isValid: true,
    amountPaid: roundedTotal,
    change,
    outstanding: "0.00",
    effectiveRounding: roundingAdjustment,
    errorMessage: null,
  };
}

export function computeReceivableAgingTone(maxOverdueDays: number): DebtBannerTone {
  if (maxOverdueDays > 60) return "danger";
  if (maxOverdueDays > 30) return "warning";
  return "info";
}

export function addDaysToBusinessDate(businessDate: string, days: number): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(businessDate.trim());
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]) - 1;
  const day = Number(match[3]);
  const utc = new Date(Date.UTC(year, month, day + days));
  if (Number.isNaN(utc.getTime())) return null;
  const y = utc.getUTCFullYear().toString().padStart(4, "0");
  const m = (utc.getUTCMonth() + 1).toString().padStart(2, "0");
  const d = utc.getUTCDate().toString().padStart(2, "0");
  return `${y}-${m}-${d}`;
}

export function paymentMethodLabel(method: PaymentMethod): string {
  switch (method) {
    case "cash":
      return "Tunai";
    case "qris":
      return "QRIS";
    case "transfer":
      return "Transfer";
    case "ewallet":
      return "E-Wallet";
  }
}

export function productKindLabel(kind: ProductKind): string {
  switch (kind) {
    case "goods":
      return "Barang";
    case "service":
      return "Jasa";
    case "digital":
      return "Digital";
  }
}

function padPair(left: string, right: string, width: number): string {
  const gap = Math.max(1, width - left.length - right.length);
  return `${left}${" ".repeat(gap)}${right}`;
}

function centerText(text: string, width: number): string {
  if (text.length >= width) return text.slice(0, width);
  const leftPad = Math.floor((width - text.length) / 2);
  return `${" ".repeat(leftPad)}${text}`;
}

function truncateText(text: string, maxLen: number): string {
  if (text.length <= maxLen) return text;
  if (maxLen <= 1) return text.slice(0, maxLen);
  return `${text.slice(0, maxLen - 1)}…`;
}

/**
 * Menghasilkan teks struk siap salin (32 kolom untuk 58mm, 42 kolom untuk 80mm)
 * sesuai `06-uiux-critique.md` §11.1-§11.2.
 */
export function buildPlainTextReceipt(receipt: PosReceiptData, width: ReceiptPaperWidth): string {
  const cols = width === "58mm" ? 32 : 42;
  const divider = "-".repeat(cols);
  const lines: string[] = [];

  lines.push(centerText(receipt.storeName, cols));
  if (receipt.storeAddress.length > 0) {
    lines.push(centerText(truncateText(receipt.storeAddress, cols), cols));
  }
  if (receipt.storePhone.length > 0) {
    lines.push(centerText(receipt.storePhone, cols));
  }
  lines.push(divider);
  lines.push(centerText(receipt.isVoided ? "NOTA DIBATALKAN" : "NOTA PENJUALAN", cols));
  if (receipt.copyNumber > 1) {
    lines.push(centerText(`SALINAN CETAKAN KE-${receipt.copyNumber}`, cols));
  } else if (receipt.isPreview) {
    lines.push(centerText("PRATINJAU (BELUM DISIMPAN)", cols));
  }
  lines.push(divider);
  lines.push(padPair("No. Nota", receipt.docNo, cols));
  lines.push(padPair("Tanggal", receipt.issuedAtIso.slice(0, 16).replace("T", " "), cols));
  lines.push(padPair("Kasir", truncateText(receipt.cashierLabel, cols - 7), cols));
  if (receipt.shiftCode !== null) {
    lines.push(padPair("Shift", truncateText(receipt.shiftCode, cols - 7), cols));
  }
  if (receipt.customerName !== null) {
    lines.push(padPair("Pelanggan", truncateText(receipt.customerName, cols - 11), cols));
  }
  lines.push(divider);

  const nameLimit = width === "58mm" ? 18 : 28;
  for (const item of receipt.lines) {
    lines.push(truncateText(item.name, width === "58mm" ? cols : nameLimit + 10));
    const qtyDetail = `${formatQtyDisplay(item.qty)} x ${formatRupiah(item.unitPrice)}`;
    lines.push(padPair(qtyDetail, formatRupiah(item.lineTotal), cols));
    if (compareMoney(item.lineDiscount, "0") > 0) {
      lines.push(padPair("  Diskon", `-${formatRupiah(item.lineDiscount)}`, cols));
    }
  }

  lines.push(divider);
  lines.push(padPair("Subtotal", formatRupiah(receipt.subtotal), cols));
  if (compareMoney(receipt.discountTotal, "0") > 0) {
    lines.push(padPair("Diskon", `-${formatRupiah(receipt.discountTotal)}`, cols));
  }
  if (compareMoney(receipt.roundingAdjustment, "0") !== 0) {
    lines.push(padPair("Pembulatan", formatRupiah(receipt.roundingAdjustment), cols));
  }
  lines.push(padPair("TOTAL", formatRupiah(receipt.total), cols));
  lines.push(padPair("Metode", paymentMethodLabel(receipt.method), cols));
  lines.push(padPair("Dibayar", formatRupiah(receipt.amountTendered), cols));
  if (receipt.method === "cash") {
    lines.push(padPair("Kembalian", formatRupiah(receipt.change), cols));
  }

  if (compareMoney(receipt.outstanding, "0") > 0) {
    lines.push(divider);
    lines.push(padPair("Sisa Piutang", formatRupiah(receipt.outstanding), cols));
    if (receipt.dueDate !== null) {
      lines.push(padPair("Jatuh Tempo", receipt.dueDate, cols));
    }
    if (receipt.customerPreviousDebt !== null && compareMoney(receipt.customerPreviousDebt, "0") > 0) {
      lines.push(padPair("Utang Lama", formatRupiah(receipt.customerPreviousDebt), cols));
    }
  }

  lines.push(divider);
  lines.push(centerText("Terima kasih telah berbelanja", cols));
  lines.push(centerText("Simpan nota sebagai bukti sah", cols));

  return lines.join("\n");
}

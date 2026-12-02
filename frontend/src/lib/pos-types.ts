import type { Decimal } from "./money";

export type ProductKind = "goods" | "service" | "digital";

/**
 * Representasi produk aman-klien untuk layar Kasir.
 * Sengaja TIDAK menyimpan `cost_price`, `margin`, atau `profit` (SPEC §2.2, D-009).
 */
export interface PosProduct {
  readonly id: string;
  readonly sku: string;
  readonly barcode: string | null;
  readonly name: string;
  readonly categoryName: string | null;
  readonly kind: ProductKind;
  readonly unit: string;
  readonly sellPrice: Decimal;
  readonly stockQty: Decimal | null;
  readonly isActive: boolean;
}

export interface PosCustomer {
  readonly id: string;
  readonly name: string;
  readonly phone: string | null;
  readonly openReceivableTotal: Decimal;
  readonly openReceivableCount: number;
  readonly maxOverdueDays: number;
  readonly oldestDueDate: string | null;
}

export interface PosCartItem {
  readonly product: PosProduct;
  readonly qty: Decimal;
  readonly lineDiscount: Decimal;
}

export type PaymentMethod = "cash" | "qris" | "transfer" | "ewallet";

export type PaymentMode = "full" | "partial";

export interface PosParkedCart {
  readonly id: string;
  readonly parkedAt: string;
  readonly items: readonly PosCartItem[];
  readonly customer: PosCustomer | null;
}

export interface PosShiftOpenedBy {
  readonly id: string;
  readonly name: string;
}

export interface PosShiftInfo {
  readonly id: string;
  readonly branchId: string;
  readonly cashAccountId: string;
  readonly openingFloat: Decimal;
  readonly businessDate: string;
  readonly status: string;
  readonly expectedCash: Decimal | null;
  /** Petugas yang membuka shift pada laci ini (bisa bukan pengguna yang login). */
  readonly openedBy: PosShiftOpenedBy | null;
  /** true bila shift laci ini milik pengguna yang sedang login. */
  readonly isMine: boolean;
}

export interface PosSaleRequestItem {
  readonly product_id: string;
  readonly qty: Decimal;
  readonly line_discount: Decimal;
}

export interface PosSaleRequestPayload {
  readonly items: readonly PosSaleRequestItem[];
  readonly payment: {
    readonly method: PaymentMethod;
    readonly cash_received: Decimal | null;
    readonly reference: string | null;
  };
  readonly customer_id: string | null;
}

/**
 * Respons `POST /api/v1/sales` (201). Field `cogs_total` tidak disimpan di
 * state POS agar tidak pernah masuk DOM pada terminal kasir (D-009).
 */
export interface PosSaleResult {
  readonly id: string;
  readonly docNo: string;
  readonly businessDate: string;
  readonly lifecycle: string;
  readonly paymentStatus: "paid" | "partial" | "unpaid";
  readonly subtotal: Decimal;
  readonly discountTotal: Decimal;
  readonly roundingAdjustment: Decimal;
  readonly total: Decimal;
  readonly amountPaid: Decimal;
  readonly outstanding: Decimal;
  readonly change: Decimal | null;
  readonly journalEntryNo: string | null;
  readonly idempotencyKey: string;
  readonly idempotentReplay: boolean;
}

export type ReceiptPaperWidth = "58mm" | "80mm";

export interface PosReceiptLine {
  readonly name: string;
  readonly qty: Decimal;
  readonly unitPrice: Decimal;
  readonly lineDiscount: Decimal;
  readonly lineTotal: Decimal;
}

export interface PosReceiptData {
  readonly storeName: string;
  readonly storeAddress: string;
  readonly storePhone: string;
  readonly docNo: string;
  readonly issuedAtIso: string;
  readonly cashierLabel: string;
  readonly shiftCode: string | null;
  readonly customerName: string | null;
  readonly customerPreviousDebt: Decimal | null;
  readonly lines: readonly PosReceiptLine[];
  readonly subtotal: Decimal;
  readonly discountTotal: Decimal;
  readonly roundingAdjustment: Decimal;
  readonly total: Decimal;
  readonly method: PaymentMethod;
  readonly amountTendered: Decimal;
  readonly amountPaid: Decimal;
  readonly change: Decimal;
  readonly outstanding: Decimal;
  readonly dueDate: string | null;
  readonly isPreview: boolean;
  readonly copyNumber: number;
  readonly isVoided: boolean;
}

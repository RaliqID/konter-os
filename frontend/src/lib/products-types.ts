export type ProductKind = "goods" | "digital" | "service";

export type ProductKindFilter = "all" | ProductKind;

export interface ProductItem {
  readonly id: string;
  readonly sku: string;
  readonly barcode: string | null;
  readonly name: string;
  readonly categoryId: string | null;
  readonly categoryName: string | null;
  readonly kind: ProductKind;
  readonly trackSerial: boolean;
  readonly sellPrice: string;
  readonly costPrice: string | null;
  readonly qtyOnHand: string;
  readonly avgCost: string | null;
  readonly isActive: boolean;
}

export interface ProductsListResult {
  readonly items: readonly ProductItem[];
  readonly count: number;
  readonly canViewCost: boolean;
}

export type ImportMode = "upsert" | "cost_only";

export interface ImportRowError {
  readonly row: number;
  readonly sku: string;
  readonly reason: string;
}

export interface ImportSummary {
  readonly total: number;
  readonly inserted: number;
  readonly updated: number;
  readonly failed: number;
  readonly durationMs: number;
}

export interface ImportResult {
  readonly summary: ImportSummary;
  readonly errors: readonly ImportRowError[];
}

export interface OpeningBalanceItemDraft {
  readonly key: string;
  readonly productId: string;
  readonly qty: string;
  readonly unitCost: string;
}

export interface OpeningBalancePayloadItem {
  readonly product_id: string;
  readonly qty: string;
  readonly unit_cost: string;
}

export interface OpeningBalancePayload {
  readonly business_date: string;
  readonly cash_amount: string;
  readonly receivables_amount: string;
  readonly owner_equity_amount: string;
  readonly items: readonly OpeningBalancePayloadItem[];
  readonly note: string;
}

export interface OpeningBalancePreview {
  readonly stockTotalValue: string;
  readonly totalAssets: string;
  readonly ownerEquity: string;
  readonly openingVariance: string;
}

export interface OpeningBalanceResult {
  readonly journalEntryId: string;
  readonly journalEntryNo: string;
  readonly stockItemsCount: number;
  readonly stockTotalValue: string;
  readonly cashAmount: string;
  readonly receivablesAmount: string;
  readonly ownerEquityAmount: string;
  readonly openingVariance: string;
}

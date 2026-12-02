"use client";

import {
  Ban,
  CheckCircle2,
  Clock,
  Receipt,
  RefreshCw,
  Search,
  Smartphone,
  X,
} from "lucide-react";
import { useEffect, useId, useMemo, useRef, useState } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { PageHeader } from "@/components/shell/page-header";
import { useRole } from "@/components/shell/role-provider";
import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet, apiPost, ensureCsrfCookie } from "@/lib/api";
import { formatBusinessDate, formatDateTime } from "@/lib/format";
import {
  asRecord,
  extractRecords,
  readBoolean,
  readDecimal,
  readString,
  type JsonRecord,
} from "@/lib/response";
import { useResource } from "@/lib/use-resource";

const SALES_ENDPOINT = "/api/v1/sales";
const DIGITAL_PRODUCTS_ENDPOINT = "/api/v1/digital/products";
const DIGITAL_PURCHASE_ENDPOINT = "/api/v1/digital/purchase";

type WorkspaceTab = "sales" | "digital";
type LifecycleFilter = "all" | "posted" | "voided" | "pending" | "failed";
type PaymentMethod = "cash" | "qris" | "transfer" | "ewallet";
type SettleStatus = "success" | "failed";

interface SaleRow {
  readonly id: string;
  readonly docNo: string;
  readonly businessDate: string | null;
  readonly lifecycle: string;
  readonly paymentStatus: string | null;
  readonly reversalStatus: string | null;
  readonly voidReason: string | null;
  readonly total: string | null;
  readonly createdAt: string | null;
}

interface DigitalProductRow {
  readonly id: string;
  readonly providerId: string;
  readonly providerCode: string;
  readonly providerName: string;
  readonly denomination: string | null;
  readonly label: string;
  readonly sellPrice: string | null;
  readonly providerCost: string | null;
  readonly isActive: boolean;
}

interface DigitalPurchaseResult {
  readonly id: string;
  readonly transactionId: string | null;
  readonly docNo: string | null;
  readonly status: string;
  readonly destination: string | null;
  readonly sellPrice: string | null;
}

const LIFECYCLE_OPTIONS: ReadonlyArray<{ value: LifecycleFilter; label: string }> = [
  { value: "all", label: "Semua status" },
  { value: "posted", label: "Posted" },
  { value: "voided", label: "Voided" },
  { value: "pending", label: "Pending" },
  { value: "failed", label: "Failed" },
];

const PAYMENT_METHOD_OPTIONS: ReadonlyArray<{ value: PaymentMethod; label: string }> = [
  { value: "cash", label: "Tunai (Cash)" },
  { value: "qris", label: "QRIS" },
  { value: "transfer", label: "Transfer Bank" },
  { value: "ewallet", label: "E-Wallet" },
];

function createIdempotencyKey(prefix: string): string {
  if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
    return `${prefix}-${crypto.randomUUID()}`;
  }
  return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function parseSaleRow(record: JsonRecord): SaleRow | null {
  const id = readString(record, "id");
  if (id === null) return null;
  return {
    id,
    docNo: readString(record, "doc_no") ?? id,
    businessDate: readString(record, "business_date"),
    lifecycle: readString(record, "lifecycle") ?? "posted",
    paymentStatus: readString(record, "payment_status"),
    reversalStatus: readString(record, "reversal_status"),
    voidReason: readString(record, "void_reason"),
    total: readDecimal(record, "total"),
    createdAt: readString(record, "created_at"),
  };
}

function parseSalesResponse(payload: unknown): SaleRow[] {
  return extractRecords(payload)
    .map(parseSaleRow)
    .filter((item): item is SaleRow => item !== null);
}

function parseDigitalProduct(record: JsonRecord): DigitalProductRow | null {
  const id = readString(record, "id");
  const label = readString(record, "label");
  if (id === null || label === null) return null;
  return {
    id,
    providerId: readString(record, "provider_id") ?? "",
    providerCode: readString(record, "provider_code") ?? "-",
    providerName: readString(record, "provider_name") ?? "Provider",
    denomination: readDecimal(record, "denomination"),
    label,
    sellPrice: readDecimal(record, "sell_price"),
    providerCost: readDecimal(record, "provider_cost"),
    isActive: readBoolean(record, "is_active") ?? true,
  };
}

function parseDigitalProductsResponse(payload: unknown): DigitalProductRow[] {
  return extractRecords(payload)
    .map(parseDigitalProduct)
    .filter((item): item is DigitalProductRow => item !== null);
}

function parseDigitalPurchaseResponse(payload: unknown): DigitalPurchaseResult | null {
  const root = asRecord(payload);
  const data = asRecord(root?.data) ?? root;
  if (data === null) return null;
  const id =
    readString(data, "digital_transaction_id") ??
    readString(data, "id") ??
    readString(data, "transaction_id");
  if (id === null) return null;
  return {
    id,
    transactionId: readString(data, "transaction_id"),
    docNo: readString(data, "doc_no"),
    status: readString(data, "status") ?? "pending",
    destination: readString(data, "destination"),
    sellPrice: readDecimal(data, "sell_price"),
  };
}

function lifecycleChipClass(lifecycle: string): string {
  const normalized = lifecycle.toLowerCase();
  if (normalized === "voided" || normalized === "failed") {
    return "border-red-700/30 bg-danger-bg text-danger-fg";
  }
  if (normalized === "pending") {
    return "border-amber-700/30 bg-warning-bg text-warning-fg";
  }
  return "border-green-700/30 bg-success-bg text-success-fg";
}

interface VoidModalProps {
  sale: SaleRow | null;
  onClose: () => void;
  onSuccess: (docNo: string) => void;
}

function VoidSaleModal({ sale, onClose, onSuccess }: VoidModalProps) {
  const titleId = useId();
  const reasonId = useId();
  const inputRef = useRef<HTMLTextAreaElement>(null);
  const [reason, setReason] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  useEffect(() => {
    if (sale === null) return;
    inputRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && !submitting) {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [sale, submitting, onClose]);

  if (sale === null) return null;

  const handleSubmit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const trimmed = reason.trim();
    if (trimmed.length < 3) {
      setErrorMsg("Alasan void wajib diisi minimal 3 karakter.");
      return;
    }

    setSubmitting(true);
    setErrorMsg(null);
    try {
      await ensureCsrfCookie();
      await apiPost<unknown>(
        `${SALES_ENDPOINT}/${encodeURIComponent(sale.id)}/void`,
        { reason: trimmed },
        {
          headers: {
            "Idempotency-Key": createIdempotencyKey("void"),
          },
        },
      );
      setReason("");
      onSuccess(sale.docNo);
    } catch (error) {
      setErrorMsg(apiErrorMessage(error));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[90dvh] w-full max-w-md flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-3 border-b border-line-subtle px-4 py-3">
          <div className="flex items-center gap-2">
            <Ban aria-hidden="true" size={18} strokeWidth={1.75} className="text-danger-fg" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Void / Reversal Transaksi
            </h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            disabled={submitting}
            aria-label="Tutup modal void"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="flex flex-col gap-4 p-4">
          <div className="rounded-sm border border-line-subtle bg-surface-2 p-3 text-sm">
            <p className="font-medium text-primary">No. Struk: {sale.docNo}</p>
            <p className="mt-1 text-muted-foreground">
              Total: <MoneyText value={sale.total} />
            </p>
          </div>

          {errorMsg !== null ? (
            <Banner tone="danger" title="Gagal memproses void">
              {errorMsg}
            </Banner>
          ) : null}

          <div>
            <label htmlFor={reasonId} className="mb-1.5 block text-sm font-medium text-primary">
              Alasan Void / Reversal
            </label>
            <textarea
              ref={inputRef}
              id={reasonId}
              rows={3}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              placeholder="Contoh: Salah input nominal atau pelanggan batal membeli"
              className="field-input py-2"
              required
              minLength={3}
              disabled={submitting}
            />
          </div>

          <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" onClick={onClose} disabled={submitting} className="btn-secondary">
              Batal
            </button>
            <button type="submit" disabled={submitting} className="btn-danger">
              <Ban aria-hidden="true" size={16} strokeWidth={1.75} />
              {submitting ? "Memproses..." : "Konfirmasi Void"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}

export function TransactionsWorkspace() {
  const { role } = useRole();
  const isOwner = role === "owner";
  const canViewCost = role !== "kasir";

  const [activeTab, setActiveTab] = useState<WorkspaceTab>("sales");

  // Tab 1: Riwayat Penjualan state
  const [searchInput, setSearchInput] = useState("");
  const [debouncedQuery, setDebouncedQuery] = useState("");
  const [lifecycleFilter, setLifecycleFilter] = useState<LifecycleFilter>("all");
  const [voidTarget, setVoidTarget] = useState<SaleRow | null>(null);
  const [salesFeedback, setSalesFeedback] = useState<string | null>(null);

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedQuery(searchInput.trim());
    }, 250);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const salesUrl = useMemo(() => {
    const params = new URLSearchParams();
    if (debouncedQuery.length > 0) params.set("q", debouncedQuery);
    if (lifecycleFilter !== "all") params.set("lifecycle", lifecycleFilter);
    const qs = params.toString();
    return qs.length > 0 ? `${SALES_ENDPOINT}?${qs}` : SALES_ENDPOINT;
  }, [debouncedQuery, lifecycleFilter]);

  const salesResource = useResource<SaleRow[]>(salesUrl, async (signal) => {
    const raw = await apiGet<unknown>(salesUrl, { signal });
    return parseSalesResponse(raw);
  });

  const filteredSales = useMemo(() => {
    const rows = salesResource.data ?? [];
    if (lifecycleFilter === "all") return rows;
    return rows.filter((item) => item.lifecycle.toLowerCase() === lifecycleFilter);
  }, [salesResource.data, lifecycleFilter]);

  const isSalesOfflineStale = salesResource.stale && salesResource.error?.status === 0;
  const hasSalesFilter = debouncedQuery.length > 0 || lifecycleFilter !== "all";

  // Tab 2: Produk Digital state
  const digitalResource = useResource<DigitalProductRow[]>(
    DIGITAL_PRODUCTS_ENDPOINT,
    async (signal) => {
      const raw = await apiGet<unknown>(DIGITAL_PRODUCTS_ENDPOINT, { signal });
      return parseDigitalProductsResponse(raw);
    },
    { enabled: activeTab === "digital" },
  );

  const [selectedProductId, setSelectedProductId] = useState("");
  const [destination, setDestination] = useState("");
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>("cash");
  const [purchaseSubmitting, setPurchaseSubmitting] = useState(false);
  const [purchaseError, setPurchaseError] = useState<string | null>(null);
  const [lastPurchase, setLastPurchase] = useState<DigitalPurchaseResult | null>(null);

  // Manual settle form (owner only)
  const [settleTxId, setSettleTxId] = useState("");
  const [settleStatus, setSettleStatus] = useState<SettleStatus>("success");
  const [settleReason, setSettleReason] = useState("");
  const [settleProviderRef, setSettleProviderRef] = useState("");
  const [settleSubmitting, setSettleSubmitting] = useState(false);
  const [settleError, setSettleError] = useState<string | null>(null);
  const [settleSuccess, setSettleSuccess] = useState<string | null>(null);

  const isDigitalOfflineStale = digitalResource.stale && digitalResource.error?.status === 0;
  const digitalProducts = digitalResource.data ?? [];
  const showProviderCostColumn =
    canViewCost && digitalProducts.some((item) => item.providerCost !== null);

  const handleSelectProduct = (productId: string) => {
    setSelectedProductId(productId);
    setPurchaseError(null);
  };

  const handlePurchaseSubmit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (selectedProductId.length === 0) {
      setPurchaseError("Pilih produk digital terlebih dahulu.");
      return;
    }
    if (destination.trim().length < 6) {
      setPurchaseError("Nomor tujuan minimal 6 karakter.");
      return;
    }

    setPurchaseSubmitting(true);
    setPurchaseError(null);
    try {
      await ensureCsrfCookie();
      const raw = await apiPost<unknown>(
        DIGITAL_PURCHASE_ENDPOINT,
        {
          digital_product_id: selectedProductId,
          destination: destination.trim(),
          payment_method: paymentMethod,
        },
        {
          headers: {
            "Idempotency-Key": createIdempotencyKey("dig"),
          },
        },
      );
      const parsed = parseDigitalPurchaseResponse(raw);
      if (parsed !== null) {
        setLastPurchase(parsed);
        setSettleTxId(parsed.id);
      }
      setDestination("");
    } catch (error) {
      setPurchaseError(apiErrorMessage(error));
    } finally {
      setPurchaseSubmitting(false);
    }
  };

  const handleSettleSubmit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const txId = settleTxId.trim();
    const reason = settleReason.trim();
    if (txId.length === 0) {
      setSettleError("ID transaksi digital wajib diisi.");
      return;
    }
    if (reason.length < 3) {
      setSettleError("Alasan penyelesaian wajib minimal 3 karakter.");
      return;
    }

    setSettleSubmitting(true);
    setSettleError(null);
    setSettleSuccess(null);
    try {
      await ensureCsrfCookie();
      await apiPost<unknown>(`/api/v1/digital/transactions/${encodeURIComponent(txId)}/settle`, {
        status: settleStatus,
        reason,
        ...(settleProviderRef.trim().length > 0 ? { provider_ref: settleProviderRef.trim() } : {}),
      });
      setSettleSuccess(`Transaksi digital ${txId} berhasil di-settle sebagai ${settleStatus}.`);
      setSettleReason("");
      setSettleProviderRef("");
    } catch (error) {
      setSettleError(apiErrorMessage(error));
    } finally {
      setSettleSubmitting(false);
    }
  };

  return (
    <div className="min-w-0">
      <PageHeader
        title="Transaksi"
        description="Riwayat penjualan fisik, void/reversal berjejak audit, dan pembelian produk digital."
      />

      <div role="tablist" aria-label="Kategori transaksi" className="mb-4 flex flex-wrap gap-2">
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "sales"}
          onClick={() => setActiveTab("sales")}
          className={activeTab === "sales" ? "btn-primary" : "btn-secondary"}
        >
          <Receipt aria-hidden="true" size={16} strokeWidth={1.75} />
          Riwayat Penjualan
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "digital"}
          onClick={() => setActiveTab("digital")}
          className={activeTab === "digital" ? "btn-primary" : "btn-secondary"}
        >
          <Smartphone aria-hidden="true" size={16} strokeWidth={1.75} />
          Produk Digital
        </button>
      </div>

      {activeTab === "sales" ? (
        <section aria-label="Riwayat Penjualan" className="flex flex-col gap-4">
          {salesFeedback !== null ? (
            <Banner
              tone="success"
              title={salesFeedback}
              action={
                <button type="button" onClick={() => setSalesFeedback(null)} className="btn-secondary">
                  Tutup
                </button>
              }
            />
          ) : null}

          <div className="card flex flex-col gap-3 p-3 sm:p-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
              <div className="relative flex flex-1 items-center">
                <Search
                  aria-hidden="true"
                  size={16}
                  strokeWidth={1.75}
                  className="pointer-events-none absolute left-3 text-muted-foreground"
                />
                <input
                  type="search"
                  value={searchInput}
                  onChange={(event) => setSearchInput(event.target.value)}
                  placeholder="Cari nomor struk atau catatan..."
                  aria-label="Cari riwayat penjualan"
                  className="field-input pl-9"
                />
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <select
                  aria-label="Filter status lifecycle"
                  value={lifecycleFilter}
                  onChange={(event) => setLifecycleFilter(event.target.value as LifecycleFilter)}
                  className="field-input w-full sm:w-44"
                >
                  {LIFECYCLE_OPTIONS.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
                <button
                  type="button"
                  onClick={salesResource.reload}
                  className="btn-secondary"
                  aria-label="Muat ulang riwayat penjualan"
                >
                  <RefreshCw aria-hidden="true" size={16} strokeWidth={1.75} />
                  Muat Ulang
                </button>
              </div>
            </div>
          </div>

          {salesResource.phase === "loading" && salesResource.data === null ? (
            <Loading variant="table" label="Memuat riwayat penjualan" />
          ) : null}

          {salesResource.phase === "error" && salesResource.error !== null ? (
            <ErrorState
              title="Tidak bisa memuat riwayat penjualan"
              message={apiErrorMessage(salesResource.error)}
              onRetry={salesResource.reload}
              offline={salesResource.error.status === 0}
            />
          ) : null}

          {salesResource.data !== null ? (
            <>
              {salesResource.stale && salesResource.error !== null ? (
                <StaleBanner
                  syncedAt={salesResource.syncedAt}
                  offline={salesResource.error.status === 0}
                  blockedAction="Void / reversal transaksi"
                />
              ) : null}

              {filteredSales.length === 0 ? (
                <Empty
                  variant={hasSalesFilter ? "no-results" : "first-use"}
                  title={hasSalesFilter ? "Tidak ada transaksi yang cocok" : "Belum ada penjualan tercatat"}
                  description={
                    hasSalesFilter
                      ? "Coba ubah kata kunci pencarian atau pilih status lifecycle lain."
                      : "Transaksi yang dibuat di Kasir akan muncul di daftar ini."
                  }
                  action={
                    hasSalesFilter ? (
                      <button
                        type="button"
                        onClick={() => {
                          setSearchInput("");
                          setDebouncedQuery("");
                          setLifecycleFilter("all");
                        }}
                        className="btn-secondary"
                      >
                        Reset Filter
                      </button>
                    ) : undefined
                  }
                />
              ) : (
                <>
                  {/* Mobile cards (375px safe) */}
                  <div className="flex flex-col gap-3 md:hidden">
                    {filteredSales.map((sale) => {
                      const alreadyVoided = sale.lifecycle.toLowerCase() === "voided";
                      return (
                        <article key={sale.id} className="card flex flex-col gap-3 p-4">
                          <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                              <p className="truncate font-mono text-sm font-semibold text-primary">
                                {sale.docNo}
                              </p>
                              <p className="text-xs text-muted-foreground">
                                {formatBusinessDate(sale.businessDate) ??
                                  formatDateTime(sale.createdAt) ??
                                  "—"}
                              </p>
                            </div>
                            <span className={`chip ${lifecycleChipClass(sale.lifecycle)}`}>
                              {sale.lifecycle}
                            </span>
                          </div>
                          <div className="flex items-center justify-between gap-2 border-t border-line-subtle pt-3">
                            <div>
                              <p className="text-xs text-muted-foreground">Total</p>
                              <MoneyText value={sale.total} size="lg" />
                            </div>
                            <button
                              type="button"
                              onClick={() => setVoidTarget(sale)}
                              disabled={alreadyVoided || isSalesOfflineStale}
                              className="btn-secondary"
                            >
                              <Ban aria-hidden="true" size={16} strokeWidth={1.75} />
                              {alreadyVoided ? "Sudah Void" : "Void"}
                            </button>
                          </div>
                        </article>
                      );
                    })}
                  </div>

                  {/* Desktop table */}
                  <div className="card hidden overflow-x-auto md:block">
                    <table className="w-full border-collapse text-left text-sm">
                      <thead>
                        <tr className="border-b border-line-subtle bg-surface-2 text-xs font-medium text-secondary">
                          <th className="px-4 py-3">No. Struk</th>
                          <th className="px-4 py-3">Tanggal</th>
                          <th className="px-4 py-3">Status Lifecycle</th>
                          <th className="px-4 py-3">Pembayaran</th>
                          <th className="px-4 py-3 text-right">Total</th>
                          <th className="px-4 py-3 text-right">Aksi</th>
                        </tr>
                      </thead>
                      <tbody>
                        {filteredSales.map((sale) => {
                          const alreadyVoided = sale.lifecycle.toLowerCase() === "voided";
                          return (
                            <tr key={sale.id} className="border-b border-line-subtle last:border-b-0">
                              <td className="px-4 py-3 font-mono font-medium text-primary">{sale.docNo}</td>
                              <td className="px-4 py-3 text-secondary">
                                {formatBusinessDate(sale.businessDate) ??
                                  formatDateTime(sale.createdAt) ??
                                  "—"}
                              </td>
                              <td className="px-4 py-3">
                                <span className={`chip ${lifecycleChipClass(sale.lifecycle)}`}>
                                  {sale.lifecycle}
                                </span>
                              </td>
                              <td className="px-4 py-3 text-secondary">{sale.paymentStatus ?? "—"}</td>
                              <td className="px-4 py-3 text-right">
                                <MoneyText value={sale.total} />
                              </td>
                              <td className="px-4 py-3 text-right">
                                <button
                                  type="button"
                                  onClick={() => setVoidTarget(sale)}
                                  disabled={alreadyVoided || isSalesOfflineStale}
                                  className="btn-secondary"
                                >
                                  <Ban aria-hidden="true" size={15} strokeWidth={1.75} />
                                  {alreadyVoided ? "Sudah Void" : "Void / Reversal"}
                                </button>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </>
              )}
            </>
          ) : null}
        </section>
      ) : (
        <section aria-label="Produk Digital" className="flex flex-col gap-6">
          {lastPurchase !== null ? (
            <Banner tone="info" title={`Transaksi digital berstatus ${lastPurchase.status.toUpperCase()}`}>
              <p>
                ID Transaksi Digital: <span className="font-mono font-semibold">{lastPurchase.id}</span>
                {lastPurchase.docNo !== null ? ` · Struk: ${lastPurchase.docNo}` : ""}
                {lastPurchase.destination !== null ? ` · Tujuan: ${lastPurchase.destination}` : ""}
              </p>
            </Banner>
          ) : null}

          <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div className="flex min-w-0 flex-col gap-4">
              <div className="flex items-center justify-between gap-2">
                <h2 className="text-lg font-semibold text-primary">Katalog Produk Digital</h2>
                <button
                  type="button"
                  onClick={digitalResource.reload}
                  className="btn-secondary"
                  aria-label="Muat ulang produk digital"
                >
                  <RefreshCw aria-hidden="true" size={16} strokeWidth={1.75} />
                  Muat Ulang
                </button>
              </div>

              {digitalResource.phase === "loading" && digitalResource.data === null ? (
                <Loading variant="table" label="Memuat produk digital" />
              ) : null}

              {digitalResource.phase === "error" && digitalResource.error !== null ? (
                <ErrorState
                  title="Tidak bisa memuat produk digital"
                  message={apiErrorMessage(digitalResource.error)}
                  onRetry={digitalResource.reload}
                  offline={digitalResource.error.status === 0}
                />
              ) : null}

              {digitalResource.data !== null ? (
                <>
                  {digitalResource.stale && digitalResource.error !== null ? (
                    <StaleBanner
                      syncedAt={digitalResource.syncedAt}
                      offline={digitalResource.error.status === 0}
                      blockedAction="Pembelian produk digital"
                    />
                  ) : null}

                  {digitalProducts.length === 0 ? (
                    <Empty
                      variant="first-use"
                      title="Belum ada produk digital aktif"
                      description="Tambahkan master produk digital dan provider aktif untuk mulai berjualan pulsa atau paket data."
                    />
                  ) : (
                    <>
                      {/* Mobile cards */}
                      <div className="flex flex-col gap-3 md:hidden">
                        {digitalProducts.map((product) => (
                          <article key={product.id} className="card flex flex-col gap-3 p-4">
                            <div className="flex items-start justify-between gap-2">
                              <div>
                                <p className="text-xs font-medium text-muted-foreground">{product.providerName}</p>
                                <h3 className="text-base font-semibold text-primary">{product.label}</h3>
                              </div>
                              <MoneyText value={product.sellPrice} size="lg" />
                            </div>
                            {showProviderCostColumn && product.providerCost !== null ? (
                              <p className="text-xs text-muted-foreground">
                                Modal Provider: <MoneyText value={product.providerCost} />
                              </p>
                            ) : null}
                            <button
                              type="button"
                              onClick={() => handleSelectProduct(product.id)}
                              className={selectedProductId === product.id ? "btn-primary" : "btn-secondary"}
                            >
                              {selectedProductId === product.id ? "Terpilih" : "Pilih Produk"}
                            </button>
                          </article>
                        ))}
                      </div>

                      {/* Desktop table */}
                      <div className="card hidden overflow-x-auto md:block">
                        <table className="w-full border-collapse text-left text-sm">
                          <thead>
                            <tr className="border-b border-line-subtle bg-surface-2 text-xs font-medium text-secondary">
                              <th className="px-4 py-3">Provider</th>
                              <th className="px-4 py-3">Produk</th>
                              {showProviderCostColumn ? (
                                <th className="px-4 py-3 text-right">Harga Modal</th>
                              ) : null}
                              <th className="px-4 py-3 text-right">Harga Jual</th>
                              <th className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                          </thead>
                          <tbody>
                            {digitalProducts.map((product) => (
                              <tr key={product.id} className="border-b border-line-subtle last:border-b-0">
                                <td className="px-4 py-3 text-secondary">{product.providerName}</td>
                                <td className="px-4 py-3 font-medium text-primary">{product.label}</td>
                                {showProviderCostColumn ? (
                                  <td className="px-4 py-3 text-right">
                                    <MoneyText value={product.providerCost} />
                                  </td>
                                ) : null}
                                <td className="px-4 py-3 text-right">
                                  <MoneyText value={product.sellPrice} />
                                </td>
                                <td className="px-4 py-3 text-right">
                                  <button
                                    type="button"
                                    onClick={() => handleSelectProduct(product.id)}
                                    className={
                                      selectedProductId === product.id ? "btn-primary" : "btn-secondary"
                                    }
                                  >
                                    {selectedProductId === product.id ? "Terpilih" : "Pilih"}
                                  </button>
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    </>
                  )}
                </>
              ) : null}
            </div>

            <div className="flex flex-col gap-4">
              <form onSubmit={handlePurchaseSubmit} className="card flex flex-col gap-4 p-4">
                <div className="flex items-center gap-2">
                  <Clock aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
                  <h2 className="text-lg font-semibold text-primary">Pembelian Cepat</h2>
                </div>

                {purchaseError !== null ? (
                  <Banner tone="danger" title="Pembelian gagal">
                    {purchaseError}
                  </Banner>
                ) : null}

                <div>
                  <label htmlFor="digital-product-select" className="mb-1.5 block text-sm font-medium text-primary">
                    Produk Digital
                  </label>
                  <select
                    id="digital-product-select"
                    value={selectedProductId}
                    onChange={(event) => setSelectedProductId(event.target.value)}
                    className="field-input"
                    required
                    disabled={purchaseSubmitting || isDigitalOfflineStale}
                  >
                    <option value="">-- Pilih produk --</option>
                    {digitalProducts.map((product) => (
                      <option key={product.id} value={product.id}>
                        {product.providerCode} · {product.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label htmlFor="digital-destination" className="mb-1.5 block text-sm font-medium text-primary">
                    Nomor Tujuan / ID Pelanggan
                  </label>
                  <input
                    id="digital-destination"
                    type="text"
                    value={destination}
                    onChange={(event) => setDestination(event.target.value)}
                    placeholder="0812xxxxxxxx"
                    minLength={6}
                    maxLength={30}
                    required
                    disabled={purchaseSubmitting || isDigitalOfflineStale}
                    className="field-input"
                  />
                </div>

                <div>
                  <label htmlFor="digital-payment-method" className="mb-1.5 block text-sm font-medium text-primary">
                    Metode Pembayaran
                  </label>
                  <select
                    id="digital-payment-method"
                    value={paymentMethod}
                    onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)}
                    className="field-input"
                    disabled={purchaseSubmitting || isDigitalOfflineStale}
                  >
                    {PAYMENT_METHOD_OPTIONS.map((opt) => (
                      <option key={opt.value} value={opt.value}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </div>

                <button
                  type="submit"
                  disabled={purchaseSubmitting || isDigitalOfflineStale}
                  className="btn-primary w-full"
                >
                  <Smartphone aria-hidden="true" size={16} strokeWidth={1.75} />
                  {purchaseSubmitting ? "Memproses..." : "Buat Transaksi Pending"}
                </button>
              </form>

              {isOwner ? (
                <form onSubmit={handleSettleSubmit} className="card flex flex-col gap-4 p-4">
                  <div className="flex items-center gap-2">
                    <CheckCircle2 aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
                    <h2 className="text-lg font-semibold text-primary">Manual Settle (Owner)</h2>
                  </div>

                  {settleError !== null ? (
                    <Banner tone="danger" title="Settle gagal">
                      {settleError}
                    </Banner>
                  ) : null}

                  {settleSuccess !== null ? (
                    <Banner tone="success" title={settleSuccess} />
                  ) : null}

                  <div>
                    <label htmlFor="settle-tx-id" className="mb-1.5 block text-sm font-medium text-primary">
                      ID Transaksi Digital
                    </label>
                    <input
                      id="settle-tx-id"
                      type="text"
                      value={settleTxId}
                      onChange={(event) => setSettleTxId(event.target.value)}
                      placeholder="UUID transaksi digital"
                      required
                      disabled={settleSubmitting}
                      className="field-input font-mono text-sm"
                    />
                  </div>

                  <div>
                    <label htmlFor="settle-status" className="mb-1.5 block text-sm font-medium text-primary">
                      Status Akhir
                    </label>
                    <select
                      id="settle-status"
                      value={settleStatus}
                      onChange={(event) => setSettleStatus(event.target.value as SettleStatus)}
                      className="field-input"
                      disabled={settleSubmitting}
                    >
                      <option value="success">Sukses (Success)</option>
                      <option value="failed">Gagal (Failed)</option>
                    </select>
                  </div>

                  <div>
                    <label htmlFor="settle-reason" className="mb-1.5 block text-sm font-medium text-primary">
                      Alasan Manual Settle
                    </label>
                    <input
                      id="settle-reason"
                      type="text"
                      value={settleReason}
                      onChange={(event) => setSettleReason(event.target.value)}
                      placeholder="Contoh: Konfirmasi mutasi provider masuk"
                      minLength={3}
                      required
                      disabled={settleSubmitting}
                      className="field-input"
                    />
                  </div>

                  <div>
                    <label htmlFor="settle-ref" className="mb-1.5 block text-sm font-medium text-primary">
                      Referensi Provider (Opsional)
                    </label>
                    <input
                      id="settle-ref"
                      type="text"
                      value={settleProviderRef}
                      onChange={(event) => setSettleProviderRef(event.target.value)}
                      placeholder="SN / Ref provider"
                      disabled={settleSubmitting}
                      className="field-input"
                    />
                  </div>

                  <button type="submit" disabled={settleSubmitting} className="btn-secondary w-full">
                    {settleSubmitting ? "Menyimpan..." : "Simpan Manual Settle"}
                  </button>
                </form>
              ) : null}
            </div>
          </div>
        </section>
      )}

      <VoidSaleModal
        sale={voidTarget}
        onClose={() => setVoidTarget(null)}
        onSuccess={(docNo) => {
          setVoidTarget(null);
          setSalesFeedback(`Transaksi ${docNo} berhasil di-void.`);
          salesResource.reload();
        }}
      />
    </div>
  );
}

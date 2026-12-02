"use client";

import {
  Ban,
  CreditCard,
  Plus,
  RefreshCw,
  Search,
  Users,
  Wallet,
  X,
} from "lucide-react";
import { useEffect, useId, useMemo, useState } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { PageHeader } from "@/components/shell/page-header";
import { useRole } from "@/components/shell/role-provider";
import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet, apiPost, ensureCsrfCookie } from "@/lib/api";
import { formatDateTime } from "@/lib/format";
import {
  extractRecords,
  readDecimal,
  readString,
  type JsonRecord,
} from "@/lib/response";
import { useResource } from "@/lib/use-resource";

const CUSTOMERS_ENDPOINT = "/api/v1/customers";
const RECEIVABLES_ENDPOINT = "/api/v1/receivables";

type WorkspaceTab = "customers" | "receivables";
type PaymentMethod = "cash" | "qris" | "transfer" | "ewallet";

interface CustomerRow {
  readonly id: string;
  readonly name: string;
  readonly phone: string | null;
  readonly note: string | null;
  readonly createdAt: string | null;
}

interface ReceivableRow {
  readonly id: string;
  readonly customerId: string | null;
  readonly customerName: string;
  readonly docNo: string | null;
  readonly status: string;
  readonly amountTotal: string | null;
  readonly amountPaid: string | null;
  readonly amountRemaining: string | null;
  readonly dueDate: string | null;
  readonly createdAt: string | null;
}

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

function parseCustomerRow(record: JsonRecord): CustomerRow | null {
  const id = readString(record, "id");
  const name = readString(record, "name");
  if (id === null || name === null) return null;
  return {
    id,
    name,
    phone: readString(record, "phone"),
    note: readString(record, "note"),
    createdAt: readString(record, "created_at"),
  };
}

function parseCustomersResponse(payload: unknown): CustomerRow[] {
  return extractRecords(payload)
    .map(parseCustomerRow)
    .filter((item): item is CustomerRow => item !== null);
}

function parseReceivableRow(record: JsonRecord): ReceivableRow | null {
  const id = readString(record, "id");
  if (id === null) return null;
  const customerName =
    readString(record, "customer_name") ??
    readString(record, "customer") ??
    "Pelanggan";
  return {
    id,
    customerId: readString(record, "customer_id"),
    customerName,
    docNo: readString(record, "doc_no"),
    status: readString(record, "status") ?? "open",
    amountTotal: readDecimal(record, "amount_total") ?? readDecimal(record, "total"),
    amountPaid: readDecimal(record, "amount_paid") ?? readDecimal(record, "paid"),
    amountRemaining:
      readDecimal(record, "amount_remaining") ??
      readDecimal(record, "remaining") ??
      readDecimal(record, "balance"),
    dueDate: readString(record, "due_date"),
    createdAt: readString(record, "created_at"),
  };
}

function parseReceivablesResponse(payload: unknown): ReceivableRow[] {
  return extractRecords(payload)
    .map(parseReceivableRow)
    .filter((item): item is ReceivableRow => item !== null);
}

function receivableStatusBadge(status: string): string {
  switch (status.toLowerCase()) {
    case "paid":
    case "settled":
      return "bg-emerald-500/15 text-emerald-700 dark:text-emerald-300";
    case "written_off":
    case "write_off":
      return "bg-zinc-500/15 text-zinc-700 dark:text-zinc-300";
    case "partial":
      return "bg-amber-500/15 text-amber-700 dark:text-amber-300";
    default:
      return "bg-rose-500/15 text-rose-700 dark:text-rose-300";
  }
}

export function CustomersWorkspace() {
  const { role } = useRole();
  const isOwner = role === "owner";

  const [activeTab, setActiveTab] = useState<WorkspaceTab>("customers");
  const [searchQuery, setSearchQuery] = useState("");
  const [debouncedQuery, setDebouncedQuery] = useState("");
  const [feedback, setFeedback] = useState<{
    tone: "success" | "error";
    message: string;
  } | null>(null);

  // Add Customer Modal
  const [showAddModal, setShowAddModal] = useState(false);
  const [customerName, setCustomerName] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [customerNote, setCustomerNote] = useState("");
  const [submittingCustomer, setSubmittingCustomer] = useState(false);

  // Pay Receivable Modal
  const [payingReceivable, setPayingReceivable] = useState<ReceivableRow | null>(null);
  const [payAmount, setPayAmount] = useState("");
  const [payMethod, setPayMethod] = useState<PaymentMethod>("cash");
  const [submittingPay, setSubmittingPay] = useState(false);

  // Write-Off Modal (owner only)
  const [writeOffReceivable, setWriteOffReceivable] = useState<ReceivableRow | null>(null);
  const [writeOffReason, setWriteOffReason] = useState("");
  const [submittingWriteOff, setSubmittingWriteOff] = useState(false);

  const searchInputId = useId();
  const addNameId = useId();
  const addPhoneId = useId();
  const addNoteId = useId();
  const payAmountId = useId();
  const payMethodId = useId();
  const writeOffReasonId = useId();

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedQuery(searchQuery.trim());
    }, 250);
    return () => clearTimeout(timer);
  }, [searchQuery]);

  const customersUrl = useMemo(() => {
    if (!debouncedQuery) return CUSTOMERS_ENDPOINT;
    const params = new URLSearchParams({ q: debouncedQuery });
    return `${CUSTOMERS_ENDPOINT}?${params.toString()}`;
  }, [debouncedQuery]);

  const customersResource = useResource<CustomerRow[]>(
    customersUrl,
    (signal) => apiGet<unknown>(customersUrl, { signal }).then(parseCustomersResponse),
    { enabled: activeTab === "customers" },
  );

  const receivablesResource = useResource<ReceivableRow[]>(
    RECEIVABLES_ENDPOINT,
    (signal) =>
      apiGet<unknown>(RECEIVABLES_ENDPOINT, { signal }).then(parseReceivablesResponse),
    { enabled: activeTab === "receivables" },
  );

  async function handleCreateCustomer(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!customerName.trim()) {
      setFeedback({ tone: "error", message: "Nama pelanggan wajib diisi." });
      return;
    }

    setSubmittingCustomer(true);
    setFeedback(null);
    try {
      await ensureCsrfCookie();
      await apiPost(CUSTOMERS_ENDPOINT, {
        name: customerName.trim(),
        phone: customerPhone.trim() || null,
        note: customerNote.trim() || null,
      });
      setShowAddModal(false);
      setCustomerName("");
      setCustomerPhone("");
      setCustomerNote("");
      setFeedback({ tone: "success", message: "Pelanggan berhasil ditambahkan." });
      await customersResource.reload();
    } catch (err: unknown) {
      setFeedback({ tone: "error", message: apiErrorMessage(err) });
    } finally {
      setSubmittingCustomer(false);
    }
  }

  function openPayModal(row: ReceivableRow) {
    setPayingReceivable(row);
    setPayAmount(row.amountRemaining ?? "");
    setPayMethod("cash");
  }

  async function handlePayReceivable(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!payingReceivable) return;
    const cleanedAmount = payAmount.trim();
    if (!cleanedAmount) {
      setFeedback({ tone: "error", message: "Nominal pembayaran wajib diisi." });
      return;
    }

    setSubmittingPay(true);
    setFeedback(null);
    try {
      await ensureCsrfCookie();
      await apiPost(
        `${RECEIVABLES_ENDPOINT}/${encodeURIComponent(payingReceivable.id)}/pay`,
        {
          amount: cleanedAmount,
          method: payMethod,
        },
        {
          headers: {
            "Idempotency-Key": createIdempotencyKey("rec-pay"),
          },
        },
      );
      setPayingReceivable(null);
      setPayAmount("");
      setFeedback({ tone: "success", message: "Pembayaran piutang berhasil dicatat." });
      await receivablesResource.reload();
    } catch (err: unknown) {
      setFeedback({ tone: "error", message: apiErrorMessage(err) });
    } finally {
      setSubmittingPay(false);
    }
  }

  function openWriteOffModal(row: ReceivableRow) {
    if (!isOwner) return;
    setWriteOffReceivable(row);
    setWriteOffReason("");
  }

  async function handleWriteOffReceivable(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!writeOffReceivable || !isOwner) return;
    const cleanedReason = writeOffReason.trim();
    if (!cleanedReason) {
      setFeedback({ tone: "error", message: "Alasan write-off wajib diisi." });
      return;
    }

    setSubmittingWriteOff(true);
    setFeedback(null);
    try {
      await ensureCsrfCookie();
      await apiPost(
        `${RECEIVABLES_ENDPOINT}/${encodeURIComponent(writeOffReceivable.id)}/write-off`,
        { reason: cleanedReason },
      );
      setWriteOffReceivable(null);
      setWriteOffReason("");
      setFeedback({ tone: "success", message: "Piutang berhasil di-write-off." });
      await receivablesResource.reload();
    } catch (err: unknown) {
      setFeedback({ tone: "error", message: apiErrorMessage(err) });
    } finally {
      setSubmittingWriteOff(false);
    }
  }

  return (
    <div className="space-y-4">
      <PageHeader
        title="Pelanggan & Piutang"
        description="Kelola data pelanggan konter serta pencatatan pembayaran dan write-off piutang."
        actions={
          activeTab === "customers" ? (
            <button
              type="button"
              onClick={() => setShowAddModal(true)}
              className="inline-flex items-center gap-2 rounded-lg bg-primary px-3.5 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90"
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Tambah Pelanggan</span>
            </button>
          ) : (
            <button
              type="button"
              onClick={() => void receivablesResource.reload()}
              className="inline-flex items-center gap-2 rounded-lg border border-border bg-background px-3 py-2 text-sm font-medium text-foreground transition hover:bg-muted"
            >
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              <span>Muat Ulang</span>
            </button>
          )
        }
      />

      {feedback && (
        <Banner
          tone={feedback.tone === "success" ? "success" : "danger"}
          title={feedback.tone === "success" ? "Berhasil" : "Gagal"}
        >
          {feedback.message}
        </Banner>
      )}

      {/* Tabs */}
      <div
        role="tablist"
        aria-label="Menu pelanggan dan piutang"
        className="flex gap-2 border-b border-border"
      >
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "customers"}
          onClick={() => setActiveTab("customers")}
          className={`inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition ${
            activeTab === "customers"
              ? "border-primary text-foreground"
              : "border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Users className="h-4 w-4" aria-hidden="true" />
          <span>Pelanggan</span>
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "receivables"}
          onClick={() => setActiveTab("receivables")}
          className={`inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition ${
            activeTab === "receivables"
              ? "border-primary text-foreground"
              : "border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Wallet className="h-4 w-4" aria-hidden="true" />
          <span>Piutang</span>
        </button>
      </div>

      {/* Tab 1: Pelanggan */}
      {activeTab === "customers" && (
        <section className="space-y-4">
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div className="relative w-full sm:max-w-sm">
              <Search
                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
              />
              <label htmlFor={searchInputId} className="sr-only">
                Cari pelanggan
              </label>
              <input
                id={searchInputId}
                type="search"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari nama atau nomor HP..."
                className="w-full rounded-lg border border-border bg-background py-2 pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
              />
            </div>
          </div>

          {customersResource.phase === "loading" && customersResource.data === null && (
            <Loading variant="table" label="Memuat daftar pelanggan..." />
          )}

          {customersResource.phase === "error" && customersResource.error !== null && (
            <ErrorState
              title="Tidak bisa memuat pelanggan"
              message={apiErrorMessage(customersResource.error)}
              onRetry={customersResource.reload}
              offline={customersResource.error.status === 0}
            />
          )}

          {customersResource.data !== null && (
            <>
              {customersResource.stale && customersResource.error !== null && (
                <StaleBanner
                  syncedAt={customersResource.syncedAt}
                  offline={customersResource.error.status === 0}
                />
              )}

              {customersResource.data.length === 0 ? (
                <Empty
                  variant={debouncedQuery ? "no-results" : "first-use"}
                  title="Belum ada pelanggan"
                  description={
                    debouncedQuery
                      ? `Tidak ditemukan pelanggan dengan kata kunci "${debouncedQuery}".`
                      : "Tambahkan pelanggan pertama untuk mulai mencatat transaksi dan piutang."
                  }
                />
              ) : (
                <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                  {customersResource.data.map((customer) => (
                    <article
                      key={customer.id}
                      className="rounded-xl border border-border bg-card p-4 shadow-sm"
                    >
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <h3 className="truncate text-sm font-semibold text-foreground">
                            {customer.name}
                          </h3>
                          <p className="mt-0.5 text-xs text-muted-foreground">
                            {customer.phone ?? "Tanpa nomor HP"}
                          </p>
                        </div>
                      </div>
                      {customer.note && (
                        <p className="mt-2 line-clamp-2 text-xs text-muted-foreground">
                          {customer.note}
                        </p>
                      )}
                      {customer.createdAt && (
                        <p className="mt-3 text-[11px] text-muted-foreground">
                          Terdaftar: {formatDateTime(customer.createdAt)}
                        </p>
                      )}
                    </article>
                  ))}
                </div>
              )}
            </>
          )}
        </section>
      )}

      {/* Tab 2: Piutang */}
      {activeTab === "receivables" && (
        <section className="space-y-4">
          {receivablesResource.phase === "loading" && receivablesResource.data === null && (
            <Loading variant="table" label="Memuat daftar piutang..." />
          )}

          {receivablesResource.phase === "error" && receivablesResource.error !== null && (
            <ErrorState
              title="Tidak bisa memuat piutang"
              message={apiErrorMessage(receivablesResource.error)}
              onRetry={receivablesResource.reload}
              offline={receivablesResource.error.status === 0}
            />
          )}

          {receivablesResource.data !== null && (
            <>
              {receivablesResource.stale && receivablesResource.error !== null && (
                <StaleBanner
                  syncedAt={receivablesResource.syncedAt}
                  offline={receivablesResource.error.status === 0}
                />
              )}

              {receivablesResource.data.length === 0 ? (
                <Empty
                  variant="first-use"
                  title="Tidak ada piutang"
                  description="Semua tagihan pelanggan sudah lunas atau belum ada piutang tercatat."
                />
              ) : (
                <div className="space-y-3">
                  {receivablesResource.data.map((row) => {
                    const isClosed =
                      row.status.toLowerCase() === "paid" ||
                      row.status.toLowerCase() === "settled" ||
                      row.status.toLowerCase() === "written_off" ||
                      row.status.toLowerCase() === "write_off";

                    return (
                      <article
                        key={row.id}
                        className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"
                      >
                        <div className="min-w-0 space-y-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <h3 className="truncate text-sm font-semibold text-foreground">
                              {row.customerName}
                            </h3>
                            <span
                              className={`inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ${receivableStatusBadge(
                                row.status,
                              )}`}
                            >
                              {row.status}
                            </span>
                          </div>
                          <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            {row.docNo && <span>Dok: {row.docNo}</span>}
                            <span>
                              Sisa:{" "}
                              <MoneyText
                                value={row.amountRemaining}
                                className="font-semibold text-foreground"
                              />
                            </span>
                            {row.amountTotal && (
                              <span>
                                Total: <MoneyText value={row.amountTotal} />
                              </span>
                            )}
                          </div>
                        </div>

                        {!isClosed && (
                          <div className="flex flex-wrap items-center gap-2">
                            <button
                              type="button"
                              onClick={() => openPayModal(row)}
                              className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground transition hover:opacity-90"
                            >
                              <CreditCard className="h-3.5 w-3.5" aria-hidden="true" />
                              <span>Bayar</span>
                            </button>
                            {isOwner && (
                              <button
                                type="button"
                                onClick={() => openWriteOffModal(row)}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-destructive/40 px-3 py-1.5 text-xs font-medium text-destructive transition hover:bg-destructive/10"
                              >
                                <Ban className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Write-Off</span>
                              </button>
                            )}
                          </div>
                        )}
                      </article>
                    );
                  })}
                </div>
              )}
            </>
          )}
        </section>
      )}

      {/* Modal Tambah Pelanggan */}
      {showAddModal && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby={addNameId}
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-xl border border-border bg-background p-5 shadow-lg">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-semibold text-foreground">
                Tambah Pelanggan
              </h2>
              <button
                type="button"
                onClick={() => setShowAddModal(false)}
                aria-label="Tutup modal"
                className="rounded-md p-1 text-muted-foreground hover:bg-muted"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleCreateCustomer} className="mt-4 space-y-3">
              <div>
                <label
                  htmlFor={addNameId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Nama Pelanggan
                </label>
                <input
                  id={addNameId}
                  type="text"
                  required
                  value={customerName}
                  onChange={(e) => setCustomerName(e.target.value)}
                  placeholder="Contoh: Budi Santoso"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                />
              </div>

              <div>
                <label
                  htmlFor={addPhoneId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Nomor HP
                </label>
                <input
                  id={addPhoneId}
                  type="tel"
                  value={customerPhone}
                  onChange={(e) => setCustomerPhone(e.target.value)}
                  placeholder="0812xxxxxxxx"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                />
              </div>

              <div>
                <label
                  htmlFor={addNoteId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Catatan
                </label>
                <textarea
                  id={addNoteId}
                  rows={2}
                  value={customerNote}
                  onChange={(e) => setCustomerNote(e.target.value)}
                  placeholder="Catatan opsional"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowAddModal(false)}
                  className="rounded-lg border border-border px-3.5 py-2 text-xs font-medium text-foreground hover:bg-muted"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submittingCustomer}
                  className="rounded-lg bg-primary px-3.5 py-2 text-xs font-medium text-primary-foreground disabled:opacity-50"
                >
                  {submittingCustomer ? "Menyimpan..." : "Simpan"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Bayar Piutang */}
      {payingReceivable && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby={payAmountId}
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-xl border border-border bg-background p-5 shadow-lg">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-semibold text-foreground">
                Bayar Piutang
              </h2>
              <button
                type="button"
                onClick={() => setPayingReceivable(null)}
                aria-label="Tutup modal"
                className="rounded-md p-1 text-muted-foreground hover:bg-muted"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <p className="mt-1 text-xs text-muted-foreground">
              Pelanggan: {payingReceivable.customerName}
            </p>

            <form onSubmit={handlePayReceivable} className="mt-4 space-y-3">
              <div>
                <label
                  htmlFor={payAmountId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Nominal Pembayaran
                </label>
                <input
                  id={payAmountId}
                  type="text"
                  inputMode="decimal"
                  required
                  value={payAmount}
                  onChange={(e) => setPayAmount(e.target.value)}
                  placeholder="50000"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                />
              </div>

              <div>
                <label
                  htmlFor={payMethodId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Metode Pembayaran
                </label>
                <select
                  id={payMethodId}
                  value={payMethod}
                  onChange={(e) => setPayMethod(e.target.value as PaymentMethod)}
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                >
                  {PAYMENT_METHOD_OPTIONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setPayingReceivable(null)}
                  className="rounded-lg border border-border px-3.5 py-2 text-xs font-medium text-foreground hover:bg-muted"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submittingPay}
                  className="rounded-lg bg-primary px-3.5 py-2 text-xs font-medium text-primary-foreground disabled:opacity-50"
                >
                  {submittingPay ? "Memproses..." : "Catat Pembayaran"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Write-Off Piutang (Owner Only) */}
      {writeOffReceivable && isOwner && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby={writeOffReasonId}
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
          <div className="w-full max-w-md rounded-xl border border-border bg-background p-5 shadow-lg">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-semibold text-foreground">
                Write-Off Piutang
              </h2>
              <button
                type="button"
                onClick={() => setWriteOffReceivable(null)}
                aria-label="Tutup modal"
                className="rounded-md p-1 text-muted-foreground hover:bg-muted"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <p className="mt-1 text-xs text-muted-foreground">
              Pelanggan: {writeOffReceivable.customerName}
            </p>

            <form onSubmit={handleWriteOffReceivable} className="mt-4 space-y-3">
              <div>
                <label
                  htmlFor={writeOffReasonId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Alasan Write-Off
                </label>
                <textarea
                  id={writeOffReasonId}
                  rows={3}
                  required
                  value={writeOffReason}
                  onChange={(e) => setWriteOffReason(e.target.value)}
                  placeholder="Jelaskan alasan penghapusan piutang..."
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setWriteOffReceivable(null)}
                  className="rounded-lg border border-border px-3.5 py-2 text-xs font-medium text-foreground hover:bg-muted"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submittingWriteOff}
                  className="rounded-lg bg-destructive px-3.5 py-2 text-xs font-medium text-destructive-foreground disabled:opacity-50"
                >
                  {submittingWriteOff ? "Memproses..." : "Konfirmasi Write-Off"}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}

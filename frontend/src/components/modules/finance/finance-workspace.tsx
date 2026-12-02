"use client";

import {
  BookOpen,
  Plus,
  RefreshCw,
  Wallet,
  X,
} from "lucide-react";
import { useId, useState } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { PageHeader } from "@/components/shell/page-header";
import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet, apiPost, ensureCsrfCookie } from "@/lib/api";
import { formatDateTime } from "@/lib/format";
import {
  asRecord,
  extractRecords,
  readDecimal,
  readString,
  type JsonRecord,
} from "@/lib/response";
import { useResource } from "@/lib/use-resource";

const ACCOUNTS_ENDPOINT = "/api/v1/finance/accounts";
const JOURNALS_ENDPOINT = "/api/v1/finance/journals";
const EXPENSES_ENDPOINT = "/api/v1/finance/expenses";

type FinanceTab = "accounts" | "journals";

interface CoaRow {
  readonly id: string;
  readonly code: string;
  readonly name: string;
  readonly type: string;
  /** Saldo sesuai sisi normal akun (pendapatan tampil positif, bukan minus). */
  readonly normalBalance: string | null;
  /** "debit" | "credit" — sisi normal akun menurut tipe. */
  readonly normalSide: string;
}

interface CashAccountRow {
  readonly id: string;
  readonly name: string;
  readonly type: string;
  readonly accountCode: string | null;
  readonly balance: string | null;
}

interface AccountsData {
  readonly coa: CoaRow[];
  readonly cashAccounts: CashAccountRow[];
}

interface JournalLineRow {
  readonly id: string;
  readonly accountCode: string;
  readonly accountName: string;
  readonly debit: string | null;
  readonly credit: string | null;
}

interface JournalEntryRow {
  readonly id: string;
  readonly docNo: string | null;
  readonly entryDate: string | null;
  readonly description: string;
  readonly status: string;
  readonly lines: JournalLineRow[];
}

function createIdempotencyKey(prefix: string): string {
  if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
    return `${prefix}-${crypto.randomUUID()}`;
  }
  return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function parseCoaRow(record: JsonRecord): CoaRow | null {
  const code = readString(record, "code");
  const name = readString(record, "name");
  if (code === null || name === null) return null;
  const type = readString(record, "type") ?? "other";
  const normalSide =
    readString(record, "normal_side") ??
    (["liability", "equity", "revenue"].includes(type) ? "credit" : "debit");
  return {
    id: readString(record, "id") ?? code,
    code,
    name,
    type,
    normalBalance: readDecimal(record, "normal_balance") ?? readDecimal(record, "balance"),
    normalSide,
  };
}

function parseCashAccountRow(record: JsonRecord): CashAccountRow | null {
  const id = readString(record, "id");
  const name = readString(record, "name");
  if (id === null || name === null) return null;
  return {
    id,
    name,
    type: readString(record, "kind") ?? readString(record, "type") ?? "cash",
    accountCode: readString(record, "account_code"),
    balance: readDecimal(record, "balance") ?? readDecimal(record, "current_balance"),
  };
}

function parseAccountsResponse(payload: unknown): AccountsData {
  const outer = asRecord(payload);
  const root = outer ? (asRecord(outer.data) ?? outer) : null;
  if (!root) {
    return { coa: [], cashAccounts: [] };
  }
  const rawCoa = Array.isArray(root.coa) ? root.coa : [];
  const rawCash = Array.isArray(root.cash_accounts) ? root.cash_accounts : [];

  const coa: CoaRow[] = [];
  for (const item of rawCoa) {
    const rec = asRecord(item);
    if (rec) {
      const parsed = parseCoaRow(rec);
      if (parsed) coa.push(parsed);
    }
  }

  const cashAccounts: CashAccountRow[] = [];
  for (const item of rawCash) {
    const rec = asRecord(item);
    if (rec) {
      const parsed = parseCashAccountRow(rec);
      if (parsed) cashAccounts.push(parsed);
    }
  }

  return { coa, cashAccounts };
}

function parseJournalLine(record: JsonRecord, index: number): JournalLineRow {
  const code = readString(record, "account_code") ?? "-";
  return {
    id: readString(record, "id") ?? `${code}-${index}`,
    accountCode: code,
    accountName: readString(record, "account_name") ?? code,
    debit: readDecimal(record, "debit"),
    credit: readDecimal(record, "credit"),
  };
}

function parseJournalEntry(record: JsonRecord): JournalEntryRow | null {
  const id = readString(record, "id");
  if (id === null) return null;
  const rawLines = Array.isArray(record.lines) ? record.lines : [];
  const lines: JournalLineRow[] = [];
  rawLines.forEach((item, index) => {
    const rec = asRecord(item);
    if (rec) lines.push(parseJournalLine(rec, index));
  });
  const entryNo =
    typeof record.entry_no === "number" && Number.isFinite(record.entry_no)
      ? `JE-${record.entry_no}`
      : readString(record, "entry_no");
  return {
    id,
    docNo: readString(record, "doc_no") ?? entryNo ?? readString(record, "reference_no"),
    entryDate: readString(record, "entry_date") ?? readString(record, "created_at"),
    description: readString(record, "description") ?? readString(record, "note") ?? "Jurnal",
    status: readString(record, "status") ?? "posted",
    lines,
  };
}

function parseJournalsResponse(payload: unknown): JournalEntryRow[] {
  return extractRecords(payload)
    .map(parseJournalEntry)
    .filter((item): item is JournalEntryRow => item !== null);
}

export function FinanceWorkspace() {
  const [activeTab, setActiveTab] = useState<FinanceTab>("accounts");

  // Daftar COA bisa 27+ baris dan jurnal bisa 50 entri. Menampilkan semuanya
  // sekaligus membuat halaman terasa panjang dan sulit dipindai, jadi tampilkan
  // ringkas dulu dengan tombol "tampilkan semua".
  const [showAllCoa, setShowAllCoa] = useState(false);
  const [showAllJournals, setShowAllJournals] = useState(false);
  const coaPreviewCount = 8;
  const journalPreviewCount = 6;
  const [feedback, setFeedback] = useState<{
    tone: "success" | "danger";
    message: string;
  } | null>(null);

  const [isExpenseOpen, setIsExpenseOpen] = useState(false);
  const [category, setCategory] = useState("operasional");
  const [expenseAccountCode, setExpenseAccountCode] = useState("");
  const [cashAccountId, setCashAccountId] = useState("");
  const [amount, setAmount] = useState("");
  const [note, setNote] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  const categoryId = useId();
  const expenseAccountId = useId();
  const cashSelectId = useId();
  const amountId = useId();
  const noteId = useId();

  const accountsResource = useResource<AccountsData>(
    ACCOUNTS_ENDPOINT,
    (signal) => apiGet<unknown>(ACCOUNTS_ENDPOINT, { signal }).then(parseAccountsResponse)
  );

  const journalsResource = useResource<JournalEntryRow[]>(
    JOURNALS_ENDPOINT,
    (signal) => apiGet<unknown>(JOURNALS_ENDPOINT, { signal }).then(parseJournalsResponse),
    { enabled: activeTab === "journals" }
  );

  const coaList = accountsResource.data?.coa ?? [];
  const cashAccounts = accountsResource.data?.cashAccounts ?? [];
  const expenseAccounts = coaList.filter((item) => ["6100", "6200", "6300"].includes(item.code));
  const selectableExpenseAccounts = expenseAccounts.length > 0 ? expenseAccounts : coaList;

  const visibleCoa = showAllCoa ? coaList : coaList.slice(0, coaPreviewCount);
  const journalEntries = journalsResource.data ?? [];
  const visibleJournals = showAllJournals
    ? journalEntries
    : journalEntries.slice(0, journalPreviewCount);

  function openExpenseModal() {
    setFormError(null);
    setCategory("operasional");
    setExpenseAccountCode(selectableExpenseAccounts[0]?.code ?? "6100");
    setCashAccountId(cashAccounts[0]?.id ?? "");
    setAmount("");
    setNote("");
    setIsExpenseOpen(true);
  }

  async function handleExpenseSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setFormError(null);

    if (!expenseAccountCode || !cashAccountId || !amount.trim()) {
      setFormError("Akun beban, akun kas, dan nominal wajib diisi.");
      return;
    }

    setIsSubmitting(true);
    try {
      await ensureCsrfCookie();
      await apiPost<unknown>(
        EXPENSES_ENDPOINT,
        {
          category: category.trim() || "operasional",
          expense_account_code: expenseAccountCode,
          cash_account_id: cashAccountId,
          amount: amount.trim(),
          note: note.trim() || null,
        },
        {
          headers: {
            "Idempotency-Key": createIdempotencyKey("expense"),
          },
        }
      );
      setIsExpenseOpen(false);
      setFeedback({ tone: "success", message: "Pengeluaran berhasil dicatat ke jurnal." });
      await Promise.all([accountsResource.reload(), journalsResource.reload()]);
    } catch (error: unknown) {
      setFormError(apiErrorMessage(error));
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Keuangan & Jurnal"
        description="Pantau saldo akun kas, daftar akun (COA), dan catat pengeluaran operasional."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => {
                void Promise.all([accountsResource.reload(), journalsResource.reload()]);
              }}
              className="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-medium text-foreground hover:bg-muted"
            >
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              Muat Ulang
            </button>
            <button
              type="button"
              onClick={openExpenseModal}
              className="inline-flex items-center gap-2 rounded-lg bg-primary px-3.5 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Catat Pengeluaran
            </button>
          </div>
        }
      />

      {feedback !== null ? (
        <Banner tone={feedback.tone} title={feedback.tone === "success" ? "Berhasil" : "Gagal"}>
          {feedback.message}
        </Banner>
      ) : null}

      <div className="flex flex-wrap gap-2 border-b border-border pb-2" role="tablist">
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "accounts"}
          onClick={() => setActiveTab("accounts")}
          className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${
            activeTab === "accounts"
              ? "bg-primary text-primary-foreground"
              : "text-muted-foreground hover:bg-muted hover:text-foreground"
          }`}
        >
          <Wallet className="h-4 w-4" aria-hidden="true" />
          Akun & Kas
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={activeTab === "journals"}
          onClick={() => setActiveTab("journals")}
          className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${
            activeTab === "journals"
              ? "bg-primary text-primary-foreground"
              : "text-muted-foreground hover:bg-muted hover:text-foreground"
          }`}
        >
          <BookOpen className="h-4 w-4" aria-hidden="true" />
          Jurnal Umum
        </button>
      </div>

      {activeTab === "accounts" ? (
        <section className="space-y-6" aria-label="Daftar Akun dan Kas">
          {accountsResource.phase === "loading" ? (
            <Loading variant="kpi-grid" label="Memuat akun keuangan" />
          ) : accountsResource.phase === "error" && accountsResource.error !== null ? (
            <ErrorState
              title="Gagal memuat akun keuangan"
              message={apiErrorMessage(accountsResource.error)}
              onRetry={() => void accountsResource.reload()}
              offline={accountsResource.error.status === 0}
            />
          ) : (
            <>
              {accountsResource.stale ? (
                <StaleBanner
                  syncedAt={accountsResource.syncedAt}
                  offline={accountsResource.error?.status === 0}
                />
              ) : null}

              {cashAccounts.length === 0 && coaList.length === 0 ? (
                <Empty
                  variant="first-use"
                  title="Belum ada akun keuangan"
                  description="Data akun kas dan bagan akun (COA) belum tersedia."
                />
              ) : (
                <>
                  <div className="space-y-3">
                    <h2 className="text-base font-semibold text-foreground">Akun Kas & Bank</h2>
                    {cashAccounts.length === 0 ? (
                      <Empty
                        variant="first-use"
                        title="Belum ada akun kas"
                        description="Tambahkan akun kas untuk mencatat transaksi pengeluaran."
                      />
                    ) : (
                      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {cashAccounts.map((account) => (
                          <div
                            key={account.id}
                            className="rounded-xl border border-border bg-card p-4 shadow-xs"
                          >
                            <div className="flex items-start justify-between gap-2">
                              <div className="min-w-0">
                                <p className="truncate text-sm font-semibold text-foreground">
                                  {account.name}
                                </p>
                                {account.accountCode !== null ? (
                                  <p className="mt-0.5 font-mono text-2xs text-muted-foreground">
                                    COA {account.accountCode}
                                  </p>
                                ) : null}
                              </div>
                              <span className="shrink-0 rounded-md bg-muted px-2 py-0.5 text-2xs font-semibold uppercase tracking-wide text-muted-foreground">
                                {account.type}
                              </span>
                            </div>
                            <p className="mt-3 text-xl font-bold tabular text-foreground">
                              <MoneyText value={account.balance} />
                            </p>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>

                  <div className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                      <div>
                        <h2 className="text-base font-semibold text-foreground">Bagan Akun (COA)</h2>
                        <p className="text-xs text-muted-foreground">
                          {coaList.length} akun · saldo dibaca sesuai sisi normal akun
                        </p>
                      </div>
                      {coaList.length > coaPreviewCount ? (
                        <button
                          type="button"
                          onClick={() => setShowAllCoa((prev) => !prev)}
                          aria-expanded={showAllCoa}
                          className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                        >
                          {showAllCoa
                            ? "Ringkas daftar"
                            : `Tampilkan semua (${coaList.length} akun)`}
                        </button>
                      ) : null}
                    </div>

                    {coaList.length === 0 ? (
                      <Empty
                        variant="first-use"
                        title="COA kosong"
                        description="Belum ada daftar akun akuntansi."
                      />
                    ) : (
                      <div className="overflow-hidden rounded-xl border border-border bg-card">
                        <div className="max-h-[30rem] overflow-y-auto">
                          <table className="w-full min-w-[520px] text-left text-sm">
                            <thead className="sticky top-0 z-10 border-b border-border bg-surface-2 text-2xs uppercase tracking-wide text-muted-foreground">
                              <tr>
                                <th className="px-4 py-2.5 font-semibold">Kode</th>
                                <th className="px-4 py-2.5 font-semibold">Nama Akun</th>
                                <th className="px-4 py-2.5 font-semibold">Tipe</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Saldo</th>
                              </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                              {visibleCoa.map((item) => (
                                <tr key={item.id} className="hover:bg-muted/40">
                                  <td className="px-4 py-2.5 font-mono text-xs font-semibold text-foreground">
                                    {item.code}
                                  </td>
                                  <td className="px-4 py-2.5 font-medium text-foreground">
                                    {item.name}
                                  </td>
                                  <td className="px-4 py-2.5">
                                    <span className="rounded-md bg-muted px-2 py-0.5 text-2xs font-semibold uppercase text-muted-foreground">
                                      {item.type}
                                    </span>
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-medium tabular text-foreground">
                                    <MoneyText value={item.normalBalance} />
                                    <span className="ml-1 text-2xs font-normal uppercase text-muted-foreground">
                                      {item.normalSide === "credit" ? "Kr" : "Db"}
                                    </span>
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>

                        {coaList.length > coaPreviewCount && !showAllCoa ? (
                          <div className="border-t border-border bg-surface-2 px-4 py-2 text-center text-xs text-muted-foreground">
                            Menampilkan {visibleCoa.length} dari {coaList.length} akun
                          </div>
                        ) : null}
                      </div>
                    )}
                  </div>
                </>
              )}
            </>
          )}
        </section>
      ) : (
        <section className="space-y-4" aria-label="Jurnal Umum">
          {journalsResource.phase === "loading" ? (
            <Loading variant="table" label="Memuat jurnal keuangan" />
          ) : journalsResource.phase === "error" && journalsResource.error !== null ? (
            <ErrorState
              title="Gagal memuat jurnal keuangan"
              message={apiErrorMessage(journalsResource.error)}
              onRetry={() => void journalsResource.reload()}
              offline={journalsResource.error.status === 0}
            />
          ) : (
            <>
              {journalsResource.stale ? (
                <StaleBanner
                  syncedAt={journalsResource.syncedAt}
                  offline={journalsResource.error?.status === 0}
                />
              ) : null}

              {(journalsResource.data ?? []).length === 0 ? (
                <Empty
                  variant="first-use"
                  title="Belum ada entri jurnal"
                  description="Jurnal akan terbentuk otomatis dari transaksi POS dan pengeluaran."
                />
              ) : (
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-xs text-muted-foreground">
                      Menampilkan {visibleJournals.length} dari {journalEntries.length} entri terbaru
                    </p>
                    {journalEntries.length > journalPreviewCount ? (
                      <button
                        type="button"
                        onClick={() => setShowAllJournals((prev) => !prev)}
                        aria-expanded={showAllJournals}
                        className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                      >
                        {showAllJournals ? "Ringkas jurnal" : `Tampilkan semua (${journalEntries.length})`}
                      </button>
                    ) : null}
                  </div>

                  {visibleJournals.map((entry) => (
                    <article
                      key={entry.id}
                      className="rounded-xl border border-border bg-card p-4 shadow-xs"
                    >
                      <div className="flex flex-wrap items-start justify-between gap-2">
                        <div>
                          <p className="text-sm font-semibold text-foreground">
                            {entry.description}
                          </p>
                          <p className="text-xs text-muted-foreground">
                            {entry.docNo ?? entry.id} ·{" "}
                            {entry.entryDate ? formatDateTime(entry.entryDate) : "-"}
                          </p>
                        </div>
                        <span className="rounded-md bg-success-bg px-2 py-0.5 text-2xs font-semibold uppercase text-success-fg">
                          {entry.status}
                        </span>
                      </div>

                      {entry.lines.length > 0 ? (
                        <div className="mt-3 overflow-x-auto">
                          <table className="w-full min-w-[420px] text-left text-xs">
                            <thead className="border-b border-border text-muted-foreground">
                              <tr>
                                <th className="py-1.5 pr-3 font-medium">Akun</th>
                                <th className="py-1.5 px-3 text-right font-medium">Debit</th>
                                <th className="py-1.5 pl-3 text-right font-medium">Kredit</th>
                              </tr>
                            </thead>
                            <tbody className="divide-y divide-border/60">
                              {entry.lines.map((line) => (
                                <tr key={line.id}>
                                  <td className="py-1.5 pr-3 text-foreground">
                                    <span className="font-mono text-muted-foreground">
                                      {line.accountCode}
                                    </span>{" "}
                                    {line.accountName}
                                  </td>
                                  <td className="py-1.5 px-3 text-right font-medium">
                                    <MoneyText value={line.debit} />
                                  </td>
                                  <td className="py-1.5 pl-3 text-right font-medium">
                                    <MoneyText value={line.credit} />
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      ) : null}
                    </article>
                  ))}
                </div>
              )}
            </>
          )}
        </section>
      )}

      {isExpenseOpen ? (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          role="dialog"
          aria-modal="true"
          aria-labelledby="expense-modal-title"
        >
          <div className="w-full max-w-md rounded-xl border border-border bg-card p-5 shadow-lg">
            <div className="flex items-center justify-between gap-2 border-b border-border pb-3">
              <h2 id="expense-modal-title" className="text-base font-semibold text-foreground">
                Catat Pengeluaran
              </h2>
              <button
                type="button"
                onClick={() => setIsExpenseOpen(false)}
                className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label="Tutup modal"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleExpenseSubmit} className="mt-4 space-y-4">
              {formError !== null ? (
                <Banner tone="danger" title="Gagal">
                  {formError}
                </Banner>
              ) : null}

              <div>
                <label htmlFor={categoryId} className="mb-1 block text-xs font-medium text-foreground">
                  Kategori
                </label>
                <input
                  id={categoryId}
                  type="text"
                  value={category}
                  onChange={(e) => setCategory(e.target.value)}
                  placeholder="Contoh: operasional, listrik, gaji"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                />
              </div>

              <div>
                <label
                  htmlFor={expenseAccountId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Akun Beban
                </label>
                <select
                  id={expenseAccountId}
                  value={expenseAccountCode}
                  onChange={(e) => setExpenseAccountCode(e.target.value)}
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                >
                  {selectableExpenseAccounts.map((acc) => (
                    <option key={acc.id} value={acc.code}>
                      {acc.code} - {acc.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label
                  htmlFor={cashSelectId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Sumber Kas
                </label>
                <select
                  id={cashSelectId}
                  value={cashAccountId}
                  onChange={(e) => setCashAccountId(e.target.value)}
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                >
                  {cashAccounts.map((cash) => (
                    <option key={cash.id} value={cash.id}>
                      {cash.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label htmlFor={amountId} className="mb-1 block text-xs font-medium text-foreground">
                  Nominal (Rp)
                </label>
                <input
                  id={amountId}
                  type="text"
                  inputMode="decimal"
                  value={amount}
                  onChange={(e) => setAmount(e.target.value)}
                  placeholder="50000"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                />
              </div>

              <div>
                <label htmlFor={noteId} className="mb-1 block text-xs font-medium text-foreground">
                  Catatan
                </label>
                <textarea
                  id={noteId}
                  rows={2}
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  placeholder="Keterangan pengeluaran (opsional)"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                />
              </div>

              <div className="flex items-center justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setIsExpenseOpen(false)}
                  className="rounded-lg border border-border px-3.5 py-2 text-sm font-medium text-foreground hover:bg-muted"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                >
                  {isSubmitting ? "Menyimpan..." : "Simpan Pengeluaran"}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  );
}

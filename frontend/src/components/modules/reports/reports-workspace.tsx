"use client";

import {
  Calendar,
  CheckCircle2,
  CreditCard,
  PackageCheck,
  RefreshCw,
  Scale,
  XCircle,
} from "lucide-react";
import { useId, useState } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { PageHeader } from "@/components/shell/page-header";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet } from "@/lib/api";
import { asRecord, readDecimal, readString, type JsonRecord } from "@/lib/response";
import { useResource } from "@/lib/use-resource";

const DAILY_REPORT_ENDPOINT = "/api/v1/reports/daily";

interface BreakdownItem {
  readonly label: string;
  readonly count: string | null;
  readonly amount: string | null;
}

interface TrialBalanceData {
  readonly isBalanced: boolean;
  readonly totalDebit: string | null;
  readonly totalCredit: string | null;
}

interface DailyReportData {
  readonly date: string | null;
  readonly salesTotal: string | null;
  readonly voidTotal: string | null;
  readonly voidCount: string | null;
  readonly expenseTotal: string | null;
  readonly profitTotal: string | null;
  readonly paymentMethods: BreakdownItem[];
  readonly fulfillmentSummary: BreakdownItem[];
  readonly trialBalance: TrialBalanceData | null;
}

function readBoolean(record: JsonRecord, key: string): boolean | null {
  const value = record[key];
  return typeof value === "boolean" ? value : null;
}

function readCountString(record: JsonRecord, key: string): string | null {
  const value = record[key];
  if (typeof value === "number" && Number.isFinite(value)) {
    return String(value);
  }
  if (typeof value === "string" && value.trim().length > 0) {
    return value.trim();
  }
  return null;
}

function parseBreakdownList(raw: unknown): BreakdownItem[] {
  if (Array.isArray(raw)) {
    const items: BreakdownItem[] = [];
    raw.forEach((entry, index) => {
      const item = asRecord(entry);
      if (item) {
        items.push({
          label:
            readString(item, "method") ??
            readString(item, "status") ??
            readString(item, "fulfillment") ??
            readString(item, "label") ??
            readString(item, "name") ??
            `Item ${index + 1}`,
          count: readCountString(item, "count") ?? readCountString(item, "transactions"),
          amount: readDecimal(item, "total") ?? readDecimal(item, "amount"),
        });
      }
    });
    return items;
  }
  const obj = asRecord(raw);
  if (obj) {
    return Object.entries(obj).map(([key, val]) => {
      const rec = asRecord(val);
      if (rec) {
        return {
          label: key,
          count: readCountString(rec, "count") ?? readCountString(rec, "transactions"),
          amount: readDecimal(rec, "total") ?? readDecimal(rec, "amount"),
        };
      }
      return {
        label: key,
        count: typeof val === "number" ? String(val) : null,
        amount: typeof val === "string" ? val : null,
      };
    });
  }
  return [];
}

function parseDailyReportResponse(payload: unknown): DailyReportData | null {
  const outer = asRecord(payload);
  const root = outer ? (asRecord(outer.data) ?? outer) : null;
  if (!root) return null;

  const salesRecord = asRecord(root.sales);
  const voidRecord = asRecord(root.voids);
  const expenseRecord = asRecord(root.expenses);
  const profitRecord = asRecord(root.profit);
  const trialRecord = asRecord(root.trial_balance);

  const salesTotal =
    readDecimal(root, "sales_total") ??
    readDecimal(root, "total_sales") ??
    (salesRecord ? readDecimal(salesRecord, "total") : null);

  const voidTotal =
    readDecimal(root, "void_total") ??
    readDecimal(root, "total_void") ??
    (voidRecord ? readDecimal(voidRecord, "total") : null);

  const voidCount =
    readCountString(root, "void_count") ??
    (voidRecord ? readCountString(voidRecord, "count") : null);

  const expenseTotal =
    readDecimal(root, "expenses_total") ??
    readDecimal(root, "expense_total") ??
    readDecimal(root, "total_expenses") ??
    (expenseRecord ? readDecimal(expenseRecord, "total") : null);

  const profitTotal =
    readDecimal(root, "profit_total") ??
    readDecimal(root, "net_profit") ??
    readDecimal(root, "profit") ??
    (profitRecord ? (readDecimal(profitRecord, "net") ?? readDecimal(profitRecord, "total")) : null);

  const trialBalance: TrialBalanceData | null = trialRecord
    ? {
        isBalanced: readBoolean(trialRecord, "is_balanced") ?? false,
        totalDebit: readDecimal(trialRecord, "total_debit"),
        totalCredit: readDecimal(trialRecord, "total_credit"),
      }
    : null;

  return {
    date: readString(root, "business_date") ?? readString(root, "date"),
    salesTotal,
    voidTotal,
    voidCount,
    expenseTotal,
    profitTotal,
    paymentMethods: parseBreakdownList(
      root.by_payment_method ?? root.payment_methods ?? root.payments
    ),
    fulfillmentSummary: parseBreakdownList(
      root.by_fulfillment ?? root.fulfillment ?? root.fulfillment_status
    ),
    trialBalance,
  };
}

export function ReportsWorkspace() {
  const [selectedDate, setSelectedDate] = useState("");
  const dateInputId = useId();

  const endpoint = selectedDate
    ? `${DAILY_REPORT_ENDPOINT}?date=${encodeURIComponent(selectedDate)}`
    : DAILY_REPORT_ENDPOINT;

  const reportResource = useResource<DailyReportData | null>(
    endpoint,
    (signal) => apiGet<unknown>(endpoint, { signal }).then(parseDailyReportResponse)
  );

  const report = reportResource.data ?? null;
  const inputDateValue = selectedDate || report?.date || "";

  return (
    <div className="space-y-6">
      <PageHeader
        title="Laporan Harian"
        description="Ringkasan penjualan, void, pengeluaran, metode bayar, dan keseimbangan neraca."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <div className="flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-1.5">
              <Calendar className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
              <label htmlFor={dateInputId} className="sr-only">
                Pilih tanggal laporan
              </label>
              <input
                id={dateInputId}
                type="date"
                value={inputDateValue}
                onChange={(e) => setSelectedDate(e.target.value)}
                className="bg-transparent text-sm text-foreground focus:outline-none"
              />
            </div>
            <button
              type="button"
              onClick={() => void reportResource.reload()}
              className="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-medium text-foreground hover:bg-muted"
            >
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              Muat Ulang
            </button>
          </div>
        }
      />

      {reportResource.phase === "loading" ? (
        <Loading variant="kpi-grid" label="Memuat laporan harian" />
      ) : reportResource.phase === "error" && reportResource.error !== null ? (
        <ErrorState
          title="Gagal memuat laporan harian"
          message={apiErrorMessage(reportResource.error)}
          onRetry={() => void reportResource.reload()}
          offline={reportResource.error.status === 0}
        />
      ) : (
        <>
          {reportResource.stale ? (
            <StaleBanner
              syncedAt={reportResource.syncedAt}
              offline={reportResource.error?.status === 0}
            />
          ) : null}

          {report === null ? (
            <Empty
              variant="first-use"
              title="Belum ada data laporan"
              description="Tidak ditemukan data transaksi untuk tanggal yang dipilih."
            />
          ) : (
            <div className="space-y-6">
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                  <p className="text-xs font-medium text-muted-foreground">Total Penjualan</p>
                  <p className="mt-2 text-xl font-bold text-foreground">
                    <MoneyText value={report.salesTotal} />
                  </p>
                </div>
                <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                  <p className="text-xs font-medium text-muted-foreground">Total Void</p>
                  <p className="mt-2 text-xl font-bold text-rose-600 dark:text-rose-400">
                    {report.voidTotal !== null ? (
                      <MoneyText value={report.voidTotal} />
                    ) : report.voidCount !== null ? (
                      `${report.voidCount} transaksi`
                    ) : (
                      <MoneyText value={null} />
                    )}
                  </p>
                </div>
                <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                  <p className="text-xs font-medium text-muted-foreground">Total Biaya</p>
                  <p className="mt-2 text-xl font-bold text-amber-600 dark:text-amber-400">
                    <MoneyText value={report.expenseTotal} />
                  </p>
                </div>
                {report.profitTotal !== null ? (
                  <div className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <p className="text-xs font-medium text-muted-foreground">Estimasi Profit</p>
                    <p className="mt-2 text-xl font-bold text-emerald-600 dark:text-emerald-400">
                      <MoneyText value={report.profitTotal} />
                    </p>
                  </div>
                ) : null}
              </div>

              {report.trialBalance !== null ? (
                <section
                  aria-label="Status Neraca"
                  className="rounded-xl border border-border bg-card p-4 shadow-xs"
                >
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2.5">
                      <Scale className="h-5 w-5 text-muted-foreground" aria-hidden="true" />
                      <div>
                        <h2 className="text-sm font-semibold text-foreground">
                          Neraca Saldo Harian
                        </h2>
                        <p className="text-xs text-muted-foreground">
                          Total Debit <MoneyText value={report.trialBalance.totalDebit} /> · Total
                          Kredit <MoneyText value={report.trialBalance.totalCredit} />
                        </p>
                      </div>
                    </div>
                    {report.trialBalance.isBalanced ? (
                      <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                        <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                        Neraca Seimbang
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1.5 rounded-full bg-rose-500/15 px-3 py-1 text-xs font-semibold text-rose-700 dark:text-rose-300">
                        <XCircle className="h-3.5 w-3.5" aria-hidden="true" />
                        Tidak Seimbang
                      </span>
                    )}
                  </div>
                </section>
              ) : null}

              <div className="grid gap-4 lg:grid-cols-2">
                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                  <div className="mb-3 flex items-center gap-2">
                    <CreditCard className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <h2 className="text-sm font-semibold text-foreground">Metode Pembayaran</h2>
                  </div>
                  {report.paymentMethods.length === 0 ? (
                    <p className="text-xs text-muted-foreground">Belum ada transaksi pembayaran.</p>
                  ) : (
                    <ul className="divide-y divide-border text-sm">
                      {report.paymentMethods.map((item) => (
                        <li key={item.label} className="flex items-center justify-between py-2.5">
                          <div>
                            <span className="font-medium uppercase text-foreground">
                              {item.label}
                            </span>
                            {item.count !== null ? (
                              <span className="ml-2 text-xs text-muted-foreground">
                                ({item.count} trx)
                              </span>
                            ) : null}
                          </div>
                          <span className="font-semibold text-foreground">
                            <MoneyText value={item.amount} />
                          </span>
                        </li>
                      ))}
                    </ul>
                  )}
                </section>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                  <div className="mb-3 flex items-center gap-2">
                    <PackageCheck className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <h2 className="text-sm font-semibold text-foreground">Status Fulfillment</h2>
                  </div>
                  {report.fulfillmentSummary.length === 0 ? (
                    <p className="text-xs text-muted-foreground">Belum ada data fulfillment.</p>
                  ) : (
                    <ul className="divide-y divide-border text-sm">
                      {report.fulfillmentSummary.map((item) => (
                        <li key={item.label} className="flex items-center justify-between py-2.5">
                          <span className="font-medium capitalize text-foreground">
                            {item.label}
                          </span>
                          <div className="text-right">
                            {item.count !== null ? (
                              <span className="text-xs text-muted-foreground">
                                {item.count} order
                              </span>
                            ) : null}
                            {item.amount !== null ? (
                              <span className="ml-2 font-semibold text-foreground">
                                <MoneyText value={item.amount} />
                              </span>
                            ) : null}
                          </div>
                        </li>
                      ))}
                    </ul>
                  )}
                </section>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  );
}

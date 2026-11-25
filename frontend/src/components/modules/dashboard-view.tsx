"use client";

import { ChartNoAxesColumn, Inbox, Package, Receipt } from "lucide-react";
import Link from "next/link";

import { apiErrorMessage, apiGet } from "@/lib/api";
import { formatBusinessDate } from "@/lib/format";
import { asRecord, readCount, readDecimal, readString, type JsonRecord } from "@/lib/response";
import { useResource } from "@/lib/use-resource";

import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { MetricCard } from "@/components/modules/metric-card";
import { MoneyText } from "@/components/modules/money-text";
import { PageHeader } from "@/components/shell/page-header";

export const DASHBOARD_ENDPOINT = "/api/dashboard/summary";

interface DashboardSummary {
  businessDate: string | null;
  revenue: string | null;
  profit: string | null;
  transactionCount: number | null;
  cashBalance: string | null;
  receivablesDue: string | null;
  lowStockCount: number | null;
}

function parseSummary(value: unknown): DashboardSummary {
  const record: JsonRecord = asRecord(value) ?? {};
  return {
    businessDate: readString(record, "business_date"),
    revenue: readDecimal(record, "revenue"),
    profit: readDecimal(record, "profit"),
    transactionCount: readCount(record, "transaction_count"),
    cashBalance: readDecimal(record, "cash_balance"),
    receivablesDue: readDecimal(record, "receivables_due"),
    lowStockCount: readCount(record, "low_stock_count"),
  };
}

function hasAnyValue(summary: DashboardSummary): boolean {
  return Object.values(summary).some((field) => field !== null);
}

export function DashboardView() {
  const resource = useResource<DashboardSummary>(DASHBOARD_ENDPOINT, async (signal) => {
    const payload = await apiGet<unknown>(DASHBOARD_ENDPOINT, { signal });
    return parseSummary(payload);
  });
  const summary = resource.data;

  return (
    <div>
      <PageHeader title="Ringkasan" description="KPI hari ini, kas, stok menipis, dan piutang jatuh tempo." />

      {resource.phase === "loading" && summary === null ? (
        <div className="flex flex-col gap-4">
          <Loading variant="kpi-grid" label="Memuat ringkasan" />
          <Loading variant="chart" label="Memuat grafik penjualan" />
        </div>
      ) : null}

      {resource.phase === "error" && resource.error !== null ? (
        <ErrorState
          title="Tidak bisa memuat ringkasan"
          message={apiErrorMessage(resource.error)}
          onRetry={resource.reload}
          offline={resource.error.status === 0}
        />
      ) : null}

      {summary !== null ? (
        <div className="flex flex-col gap-6">
          {resource.stale && resource.error !== null ? (
            <StaleBanner syncedAt={resource.syncedAt} offline={resource.error.status === 0} blockedAction="Aksi tulis" />
          ) : null}

          {!hasAnyValue(summary) ? (
            <Empty
              variant="first-use"
              icon={Inbox}
              title="Belum ada penjualan hari ini"
              description="Ringkasan akan terisi setelah transaksi pertama tersimpan. Mulai dari layar Kasir."
              action={
                <Link href="/pos" className="btn-primary">
                  <Receipt aria-hidden="true" size={18} strokeWidth={1.75} />
                  Buka Kasir
                </Link>
              }
              secondaryAction={
                <Link href="/reports" className="btn-secondary">
                  <ChartNoAxesColumn aria-hidden="true" size={18} strokeWidth={1.75} />
                  Lihat Laporan
                </Link>
              }
            />
          ) : (
            <>
              <section aria-labelledby="kpi-hari-ini">
                <h2 id="kpi-hari-ini" className="mb-3 text-xl font-semibold text-primary">
                  Hari ini
                  {formatBusinessDate(summary.businessDate) !== null ? (
                    <span className="ml-2 text-sm font-normal text-muted">{formatBusinessDate(summary.businessDate)}</span>
                  ) : null}
                </h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                  <MetricCard label="Omzet" value={<MoneyText value={summary.revenue} size="xl" />} />
                  <MetricCard label="Profit" value={<MoneyText value={summary.profit} size="xl" />} hint="Profit dihitung dari harga pokok saat transaksi" />
                  <MetricCard
                    label="Jumlah transaksi"
                    value={<span className="tabular">{summary.transactionCount ?? "—"}</span>}
                  />
                  <MetricCard label="Saldo kas" value={<MoneyText value={summary.cashBalance} size="xl" />} />
                  <MetricCard
                    label="Piutang jatuh tempo"
                    value={<MoneyText value={summary.receivablesDue} size="xl" />}
                    tone={summary.receivablesDue === null ? "default" : "warning"}
                  />
                  <MetricCard
                    label="Stok menipis"
                    value={
                      <span className="flex items-center gap-2">
                        <Package aria-hidden="true" size={20} strokeWidth={1.75} className="text-secondary" />
                        <span className="tabular">{summary.lowStockCount ?? "—"}</span>
                      </span>
                    }
                    tone={summary.lowStockCount === null ? "default" : "warning"}
                  />
                </div>
              </section>

              <section aria-labelledby="grafik-penjualan">
                <h2 id="grafik-penjualan" className="mb-3 text-xl font-semibold text-primary">
                  Grafik penjualan
                </h2>
                <div className="card p-4">
                  <p className="text-sm text-muted">
                    Grafik menunggu endpoint deret waktu. Angka KPI di atas berasal dari {DASHBOARD_ENDPOINT}.
                  </p>
                </div>
              </section>
            </>
          )}
        </div>
      ) : null}
    </div>
  );
}

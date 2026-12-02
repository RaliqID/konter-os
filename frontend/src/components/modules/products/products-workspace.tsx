"use client";

import {
  FileSpreadsheet,
  Package,
  RefreshCw,
  Scale,
  Search,
  X,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { ImportProductsDialog } from "@/components/modules/products/import-products-dialog";
import { OpeningBalanceDialog } from "@/components/modules/products/opening-balance-dialog";
import { PageHeader } from "@/components/shell/page-header";
import { useRole } from "@/components/shell/role-provider";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet } from "@/lib/api";
import { formatQuantity, parseProductsListResponse } from "@/lib/products-parsers";
import type { ProductKind, ProductKindFilter, ProductsListResult } from "@/lib/products-types";
import { useResource } from "@/lib/use-resource";

const PRODUCTS_ENDPOINT = "/api/v1/products";

const KIND_LABELS: Record<ProductKind, string> = {
  goods: "Barang",
  digital: "Digital",
  service: "Jasa",
};

const KIND_FILTER_OPTIONS: ReadonlyArray<{ value: ProductKindFilter; label: string }> = [
  { value: "all", label: "Semua jenis" },
  { value: "goods", label: "Barang" },
  { value: "digital", label: "Digital" },
  { value: "service", label: "Jasa" },
];

export function ProductsWorkspace() {
  const { role } = useRole();
  const canManage = role === "owner" || role === "manager";

  const [searchInput, setSearchInput] = useState("");
  const [debouncedQuery, setDebouncedQuery] = useState("");
  const [kindFilter, setKindFilter] = useState<ProductKindFilter>("all");
  const [importOpen, setImportOpen] = useState(false);
  const [openingBalanceOpen, setOpeningBalanceOpen] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedQuery(searchInput.trim());
    }, 250);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const requestUrl = useMemo(() => {
    if (debouncedQuery.length === 0) return PRODUCTS_ENDPOINT;
    return `${PRODUCTS_ENDPOINT}?q=${encodeURIComponent(debouncedQuery)}`;
  }, [debouncedQuery]);

  const resource = useResource<ProductsListResult>(requestUrl, async (signal) => {
    const raw = await apiGet<unknown>(requestUrl, { signal });
    return parseProductsListResponse(raw);
  });

  const isOfflineStale = resource.stale && resource.error?.status === 0;
  const showCostColumns =
    role !== "kasir" && resource.data !== null && resource.data.canViewCost === true;

  const filteredItems = useMemo(() => {
    if (resource.data === null) return [];
    if (kindFilter === "all") return resource.data.items;
    return resource.data.items.filter((item) => item.kind === kindFilter);
  }, [resource.data, kindFilter]);

  const hasActiveFilter = debouncedQuery.length > 0 || kindFilter !== "all";

  const handleResetFilters = () => {
    setSearchInput("");
    setDebouncedQuery("");
    setKindFilter("all");
  };

  return (
    <div className="min-w-0">
      <PageHeader
        title="Produk & Stok"
        description="Katalog aksesoris, perangkat ber-IMEI, paket digital, dan jasa servis."
        actions={
          canManage ? (
            <>
              <button
                type="button"
                onClick={() => setImportOpen(true)}
                disabled={isOfflineStale}
                className="btn-secondary"
              >
                <FileSpreadsheet aria-hidden="true" size={16} strokeWidth={1.75} />
                Import CSV/XLSX
              </button>
              <button
                type="button"
                onClick={() => setOpeningBalanceOpen(true)}
                disabled={isOfflineStale}
                className="btn-primary"
              >
                <Scale aria-hidden="true" size={16} strokeWidth={1.75} />
                Saldo Awal
              </button>
            </>
          ) : undefined
        }
      />

      <section
        aria-label="Pencarian dan filter produk"
        className="card mb-4 flex flex-col gap-3 p-3 sm:p-4"
      >
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <div className="relative min-w-0 flex-1">
            <Search
              aria-hidden="true"
              size={16}
              strokeWidth={1.75}
              className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground"
            />
            <input
              type="search"
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Cari SKU, nama produk, atau barcode..."
              aria-label="Cari SKU, nama produk, atau barcode"
              className="field-input pr-10 pl-9 text-sm"
            />
            {searchInput.length > 0 ? (
              <button
                type="button"
                onClick={() => {
                  setSearchInput("");
                  setDebouncedQuery("");
                }}
                aria-label="Bersihkan kata kunci pencarian"
                className="absolute top-1/2 right-2 flex size-8 -translate-y-1/2 items-center justify-center rounded-xs text-muted-foreground hover:bg-surface-2 hover:text-primary"
              >
                <X aria-hidden="true" size={15} strokeWidth={1.75} />
              </button>
            ) : null}
          </div>

          <button
            type="button"
            onClick={resource.reload}
            disabled={resource.phase === "loading"}
            className="btn-secondary shrink-0"
          >
            <RefreshCw
              aria-hidden="true"
              size={16}
              strokeWidth={1.75}
              className={resource.phase === "loading" ? "animate-spin" : ""}
            />
            Muat ulang
          </button>
        </div>

        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Filter jenis produk">
          {KIND_FILTER_OPTIONS.map((option) => {
            const active = kindFilter === option.value;
            return (
              <button
                key={option.value}
                type="button"
                aria-pressed={active}
                onClick={() => setKindFilter(option.value)}
                className={`min-h-9 rounded-sm border px-3 text-xs font-medium transition-colors ${
                  active
                    ? "border-brand bg-surface-selected text-primary"
                    : "border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
                }`}
              >
                {option.label}
              </button>
            );
          })}
          {resource.data !== null ? (
            <span className="tabular ml-auto text-xs text-muted-foreground">
              Menampilkan {filteredItems.length} dari {resource.data.count} produk
            </span>
          ) : null}
        </div>
      </section>

      {resource.phase === "loading" && resource.data === null ? (
        <Loading variant="table" rows={6} label="Memuat daftar produk" />
      ) : null}

      {resource.phase === "error" && resource.error !== null ? (
        <ErrorState
          title="Tidak bisa memuat daftar produk"
          message={apiErrorMessage(resource.error)}
          onRetry={resource.reload}
          offline={resource.error.status === 0}
        />
      ) : null}

      {resource.data !== null ? (
        <div className="flex flex-col gap-4">
          {resource.stale && resource.error !== null ? (
            <StaleBanner
              syncedAt={resource.syncedAt}
              offline={resource.error.status === 0}
              blockedAction="Import produk dan saldo awal"
            />
          ) : null}

          {filteredItems.length === 0 ? (
            hasActiveFilter ? (
              <Empty
                variant="no-results"
                icon={Search}
                title="Produk tidak ditemukan"
                description="Tidak ada produk yang cocok dengan kata kunci atau filter jenis yang dipilih."
                action={
                  <button type="button" onClick={handleResetFilters} className="btn-secondary">
                    Reset pencarian & filter
                  </button>
                }
              />
            ) : (
              <Empty
                variant="first-use"
                icon={Package}
                title="Belum ada produk di katalog"
                description="Impor daftar produk dari Excel/CSV atau input saldo awal untuk mulai mencatat stok dan penjualan."
                action={
                  canManage ? (
                    <button
                      type="button"
                      onClick={() => setImportOpen(true)}
                      disabled={isOfflineStale}
                      className="btn-primary"
                    >
                      <FileSpreadsheet aria-hidden="true" size={16} strokeWidth={1.75} />
                      Import CSV/XLSX
                    </button>
                  ) : undefined
                }
              />
            )
          ) : (
            <>
              {/* Tampilan kartu mobile (375px - <768px) tanpa overflow horizontal */}
              <ul className="flex flex-col gap-3 md:hidden" aria-label="Daftar produk">
                {filteredItems.map((item) => (
                  <li key={item.id} className="card flex flex-col gap-3 p-4">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <p className="break-words text-base font-semibold text-primary">
                          {item.name}
                        </p>
                        <p className="mt-0.5 break-all font-mono text-xs text-muted-foreground">
                          {item.sku}
                          {item.barcode !== null ? ` · ${item.barcode}` : ""}
                        </p>
                      </div>
                      <span className="chip shrink-0">{KIND_LABELS[item.kind]}</span>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5">
                      {item.categoryName !== null ? (
                        <span className="chip">{item.categoryName}</span>
                      ) : null}
                      {item.trackSerial ? <span className="chip">IMEI / Serial</span> : null}
                      {!item.isActive ? (
                        <span className="chip border-red-700/30 bg-danger-bg text-danger-fg">
                          Nonaktif
                        </span>
                      ) : null}
                    </div>

                    <div className="grid grid-cols-2 gap-3 border-t border-line-subtle pt-3 text-sm">
                      <div>
                        <span className="block text-xs text-muted-foreground">Harga Jual</span>
                        <MoneyText value={item.sellPrice} size="md" className="font-semibold" />
                      </div>
                      <div className="text-right">
                        <span className="block text-xs text-muted-foreground">Stok Tersedia</span>
                        <span className="tabular font-semibold text-primary">
                          {formatQuantity(item.qtyOnHand)}
                        </span>
                      </div>

                      {showCostColumns ? (
                        <>
                          <div>
                            <span className="block text-xs text-muted-foreground">Harga Modal</span>
                            <MoneyText value={item.costPrice} size="md" />
                          </div>
                          <div className="text-right">
                            <span className="block text-xs text-muted-foreground">Modal Rata-rata</span>
                            <MoneyText value={item.avgCost} size="md" />
                          </div>
                        </>
                      ) : null}
                    </div>
                  </li>
                ))}
              </ul>

              {/* Tampilan tabel desktop (>=768px) */}
              <div className="card hidden overflow-x-auto md:block">
                <table className="w-full border-collapse text-left text-sm">
                  <thead className="border-b border-line-subtle bg-surface-2 text-xs text-muted-foreground">
                    <tr>
                      <th className="px-4 py-3 font-medium">SKU / Barcode</th>
                      <th className="px-4 py-3 font-medium">Nama Produk</th>
                      <th className="px-4 py-3 font-medium">Kategori</th>
                      <th className="px-4 py-3 font-medium">Jenis</th>
                      <th className="px-4 py-3 text-right font-medium">Stok</th>
                      <th className="px-4 py-3 text-right font-medium">Harga Jual</th>
                      {showCostColumns ? (
                        <>
                          <th className="px-4 py-3 text-right font-medium">Harga Modal</th>
                          <th className="px-4 py-3 text-right font-medium">Modal Rata-rata</th>
                        </>
                      ) : null}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-line-subtle">
                    {filteredItems.map((item) => (
                      <tr key={item.id} className="hover:bg-surface-2/60">
                        <td className="px-4 py-3 align-top">
                          <span className="block font-mono text-xs font-medium text-primary">
                            {item.sku}
                          </span>
                          {item.barcode !== null ? (
                            <span className="block font-mono text-2xs text-muted-foreground">
                              {item.barcode}
                            </span>
                          ) : null}
                        </td>
                        <td className="px-4 py-3 align-top">
                          <span className="font-medium text-primary">{item.name}</span>
                          <div className="mt-1 flex flex-wrap gap-1">
                            {item.trackSerial ? <span className="chip">IMEI / Serial</span> : null}
                            {!item.isActive ? (
                              <span className="chip border-red-700/30 bg-danger-bg text-danger-fg">
                                Nonaktif
                              </span>
                            ) : null}
                          </div>
                        </td>
                        <td className="px-4 py-3 align-top text-secondary">
                          {item.categoryName ?? "—"}
                        </td>
                        <td className="px-4 py-3 align-top">
                          <span className="chip">{KIND_LABELS[item.kind]}</span>
                        </td>
                        <td className="tabular px-4 py-3 text-right align-top font-medium text-primary">
                          {formatQuantity(item.qtyOnHand)}
                        </td>
                        <td className="px-4 py-3 text-right align-top font-medium">
                          <MoneyText value={item.sellPrice} size="md" />
                        </td>
                        {showCostColumns ? (
                          <>
                            <td className="px-4 py-3 text-right align-top">
                              <MoneyText value={item.costPrice} size="md" />
                            </td>
                            <td className="px-4 py-3 text-right align-top">
                              <MoneyText value={item.avgCost} size="md" />
                            </td>
                          </>
                        ) : null}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </div>
      ) : null}

      {canManage ? (
        <>
          {importOpen ? (
            <ImportProductsDialog
              open={importOpen}
              onClose={() => setImportOpen(false)}
              onImported={resource.reload}
            />
          ) : null}
          {openingBalanceOpen ? (
            <OpeningBalanceDialog
              open={openingBalanceOpen}
              products={resource.data?.items ?? []}
              onClose={() => setOpeningBalanceOpen(false)}
              onSubmitted={resource.reload}
            />
          ) : null}
        </>
      ) : null}
    </div>
  );
}

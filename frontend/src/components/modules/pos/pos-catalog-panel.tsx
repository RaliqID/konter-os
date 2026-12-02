"use client";

import { Package, Plus, ScanBarcode, Search, X } from "lucide-react";
import { useId, type KeyboardEvent, type RefObject } from "react";

import { compareMoney, formatRupiah } from "@/lib/money";
import { formatQtyDisplay, productKindLabel } from "@/lib/pos-math";
import type { PosProduct } from "@/lib/pos-types";
import type { ResourcePhase } from "@/lib/use-resource";

import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Skeleton } from "@/components/states/skeleton";
import { StaleBanner } from "@/components/states/stale-banner";

export interface PosCatalogPanelProps {
  searchQuery: string;
  onSearchChange: (value: string) => void;
  onSearchKeyDown: (event: KeyboardEvent<HTMLInputElement>) => void;
  searchInputRef: RefObject<HTMLInputElement | null>;
  selectedCategory: string;
  onCategoryChange: (category: string) => void;
  categories: readonly string[];
  products: readonly PosProduct[];
  totalCatalogCount: number;
  highlightedIndex: number;
  onSelectProduct: (product: PosProduct) => void;
  phase: ResourcePhase;
  errorMessage: string | null;
  isOfflineError: boolean;
  stale: boolean;
  syncedAt: string | null;
  onRetry: () => void;
  canSell: boolean;
}

export function PosCatalogPanel({
  searchQuery,
  onSearchChange,
  onSearchKeyDown,
  searchInputRef,
  selectedCategory,
  onCategoryChange,
  categories,
  products,
  totalCatalogCount,
  highlightedIndex,
  onSelectProduct,
  phase,
  errorMessage,
  isOfflineError,
  stale,
  syncedAt,
  onRetry,
  canSell,
}: PosCatalogPanelProps) {
  const searchInputId = useId();
  const hasFilterOrQuery = searchQuery.trim().length > 0 || selectedCategory !== "ALL";

  return (
    <section aria-labelledby="pos-katalog-heading" className="flex min-w-0 flex-col gap-3">
      <div className="card p-3 sm:p-4">
        <div className="mb-2 flex items-center justify-between gap-2">
          <label htmlFor={searchInputId} className="flex items-center gap-2 text-sm font-medium text-primary">
            <ScanBarcode aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <span>Scan barcode atau cari produk</span>
          </label>
          <span className="hidden items-center gap-1 rounded-xs border border-line-subtle bg-surface-2 px-2 py-0.5 font-mono text-2xs text-muted-foreground sm:inline-flex">
            F2 atau /
          </span>
        </div>

        <div className="relative flex items-center">
          <Search
            aria-hidden="true"
            size={18}
            strokeWidth={1.75}
            className="pointer-events-none absolute left-3 text-muted-foreground"
          />
          <input
            ref={searchInputRef}
            id={searchInputId}
            type="text"
            autoFocus
            autoComplete="off"
            value={searchQuery}
            onChange={(event) => onSearchChange(event.target.value)}
            onKeyDown={onSearchKeyDown}
            placeholder="Scan barcode, ketik SKU, atau nama barang... (Enter tambah)"
            aria-describedby="pos-search-hint"
            className="field-input pl-10 pr-11"
          />
          {searchQuery.length > 0 ? (
            <button
              type="button"
              onClick={() => {
                onSearchChange("");
                searchInputRef.current?.focus();
              }}
              aria-label="Bersihkan pencarian"
              className="absolute right-1 flex size-9 items-center justify-center rounded-sm text-muted-foreground hover:bg-surface-2 hover:text-primary"
            >
              <X aria-hidden="true" size={16} strokeWidth={1.75} />
            </button>
          ) : null}
        </div>
        <p id="pos-search-hint" className="mt-1.5 text-2xs text-muted-foreground">
          Tekan <span className="font-mono font-medium text-secondary">Enter</span> untuk menambah item teratas,{" "}
          <span className="font-mono font-medium text-secondary">↑/↓</span> untuk memilih hasil.
        </p>

        {categories.length > 1 ? (
          <div className="mt-3 flex flex-wrap gap-1.5" role="group" aria-label="Filter kategori produk">
            {categories.map((category) => {
              const active = selectedCategory === category;
              const label = category === "ALL" ? "Semua" : category;
              return (
                <button
                  key={category}
                  type="button"
                  aria-pressed={active}
                  onClick={() => {
                    onCategoryChange(category);
                    searchInputRef.current?.focus();
                  }}
                  className={`min-h-9 rounded-sm border px-3 py-1 text-xs font-medium transition-colors duration-150 ${
                    active
                      ? "border-brand bg-surface-selected text-primary"
                      : "border-line-subtle bg-surface-1 text-secondary hover:bg-surface-2"
                  }`}
                >
                  {label}
                </button>
              );
            })}
          </div>
        ) : null}
      </div>

      <div aria-live="polite" className="sr-only">
        {phase === "success" ? `${products.length} produk ditampilkan.` : ""}
      </div>

      {stale && errorMessage !== null ? (
        <StaleBanner syncedAt={syncedAt} offline={isOfflineError} blockedAction="Penjualan baru" />
      ) : null}

      {phase === "loading" && totalCatalogCount === 0 ? (
        <div className="card divide-y divide-line-subtle" role="status" aria-label="Memuat katalog kasir">
          {Array.from({ length: 5 }, (_, index) => (
            <div key={index} className="flex items-center justify-between gap-3 p-3">
              <div className="min-w-0 flex-1 space-y-2">
                <Skeleton variant="text" width="58%" />
                <Skeleton variant="text" width="32%" />
              </div>
              <Skeleton variant="number" width="88px" className="h-6 shrink-0" />
            </div>
          ))}
        </div>
      ) : null}

      {phase === "error" && errorMessage !== null && totalCatalogCount === 0 ? (
        <ErrorState
          title="Tidak bisa memuat katalog kasir"
          message={errorMessage}
          onRetry={onRetry}
          offline={isOfflineError}
        />
      ) : null}

      {phase === "success" && totalCatalogCount === 0 ? (
        <Empty
          variant="first-use"
          icon={Package}
          title="Katalog kasir belum memiliki produk"
          description="Tambahkan produk barang, jasa servis, atau paket digital di menu Produk & Stok agar dapat dijual dari kasir."
        />
      ) : null}

      {totalCatalogCount > 0 && products.length === 0 ? (
        <Empty
          variant="no-results"
          icon={Search}
          title={`Tidak ada produk untuk "${searchQuery.trim() || selectedCategory}"`}
          description="Periksa ejaan nama barang, kode SKU, atau cari di semua kategori."
          action={
            hasFilterOrQuery ? (
              <button
                type="button"
                className="btn-secondary"
                onClick={() => {
                  onSearchChange("");
                  onCategoryChange("ALL");
                  searchInputRef.current?.focus();
                }}
              >
                Cari di semua kategori
              </button>
            ) : undefined
          }
        />
      ) : null}

      {products.length > 0 ? (
        <div className="card overflow-hidden">
          <div className="flex items-center justify-between border-b border-line-subtle bg-surface-2 px-3 py-2">
            <h2 id="pos-katalog-heading" className="text-sm font-semibold text-primary">
              Daftar Produk
            </h2>
            <span className="tabular text-xs text-muted-foreground">{products.length} item</span>
          </div>
          <ul className="divide-y divide-line-subtle" role="listbox" aria-label="Hasil pencarian produk">
            {products.map((product, index) => {
              const highlighted = index === highlightedIndex;
              const outOfStock =
                product.kind === "goods" &&
                product.stockQty !== null &&
                compareMoney(product.stockQty, "0") <= 0;
              const disabled = !canSell || outOfStock;

              return (
                <li key={product.id}>
                  <button
                    type="button"
                    role="option"
                    aria-selected={highlighted}
                    disabled={disabled}
                    onClick={() => onSelectProduct(product)}
                    className={`flex min-h-14 w-full items-center justify-between gap-3 px-3 py-2.5 text-left transition-colors duration-100 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-55 ${
                      highlighted ? "bg-surface-selected" : "bg-surface-1 hover:bg-surface-2"
                    }`}
                  >
                    <div className="min-w-0 flex-1">
                      <p className="break-words text-sm font-medium text-primary">{product.name}</p>
                      <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-2xs text-muted-foreground">
                        <span className="font-mono">{product.sku}</span>
                        {product.barcode !== null ? (
                          <span className="font-mono">· {product.barcode}</span>
                        ) : null}
                        <span className="chip min-h-5 px-1.5 text-2xs">{productKindLabel(product.kind)}</span>
                        {product.kind === "goods" && product.stockQty !== null ? (
                          <span
                            className={`tabular font-medium ${
                              outOfStock ? "text-danger-fg" : "text-secondary"
                            }`}
                          >
                            Stok: {formatQtyDisplay(product.stockQty)} {product.unit}
                          </span>
                        ) : null}
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                      <span className="tabular text-right text-sm font-semibold text-primary">
                        {formatRupiah(product.sellPrice)}
                      </span>
                      <span
                        aria-hidden="true"
                        className="flex size-8 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-brand"
                      >
                        <Plus size={16} strokeWidth={2} />
                      </span>
                    </div>
                  </button>
                </li>
              );
            })}
          </ul>
        </div>
      ) : null}
    </section>
  );
}

"use client";

import {
  Banknote,
  Minus,
  PauseCircle,
  PlayCircle,
  Plus,
  Receipt,
  Tag,
  Trash2,
  UserCheck,
  UserPlus,
  X,
} from "lucide-react";
import { useState } from "react";

import { compareMoney, formatRupiah } from "@/lib/money";
import {
  computeLineAmounts,
  computeReceivableAgingTone,
  formatQtyDisplay,
  sanitizeNumericDigits,
  type CartTotals,
} from "@/lib/pos-math";
import type { PaymentMode, PosCartItem, PosCustomer, PosProduct } from "@/lib/pos-types";

import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";

export interface PosCartPanelProps {
  items: readonly PosCartItem[];
  activeRowIndex: number;
  onActiveRowChange: (index: number) => void;
  totals: CartTotals;
  selectedCustomer: PosCustomer | null;
  onOpenCustomerPicker: () => void;
  onClearCustomer: () => void;
  onAdjustQty: (productId: string, delta: number) => void;
  onChangeLineDiscount: (productId: string, discount: string) => void;
  onRemoveItem: (productId: string) => void;
  onParkCart: () => void;
  onOpenParked: () => void;
  parkedCount: number;
  onRequestClearCart: () => void;
  onOpenPayment: (preferredMode?: PaymentMode) => void;
  quickProducts: readonly PosProduct[];
  onQuickAdd: (product: PosProduct) => void;
  canSell: boolean;
  shiftMissing: boolean;
  /** Alasan penonaktifan tombol bayar (mis. laci dipakai shift petugas lain). */
  sellBlockedReason?: string | null;
}

export function PosCartPanel({
  items,
  activeRowIndex,
  onActiveRowChange,
  totals,
  selectedCustomer,
  onOpenCustomerPicker,
  onClearCustomer,
  onAdjustQty,
  onChangeLineDiscount,
  onRemoveItem,
  onParkCart,
  onOpenParked,
  parkedCount,
  onRequestClearCart,
  onOpenPayment,
  quickProducts,
  onQuickAdd,
  canSell,
  shiftMissing,
  sellBlockedReason = null,
}: PosCartPanelProps) {
  const [editingDiscountId, setEditingDiscountId] = useState<string | null>(null);
  const hasOpenDebt =
    selectedCustomer !== null && compareMoney(selectedCustomer.openReceivableTotal, "0") > 0;
  const debtTone =
    selectedCustomer !== null ? computeReceivableAgingTone(selectedCustomer.maxOverdueDays) : "info";

  return (
    <section
      id="pos-keranjang"
      aria-labelledby="pos-cart-heading"
      className="flex min-w-0 flex-col gap-3"
    >
      {/* Pelanggan tertempel + Peringatan Piutang (§5.1-§5.2) */}
      <div className="card p-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex min-w-0 items-center gap-2">
            {selectedCustomer !== null ? (
              <UserCheck aria-hidden="true" size={18} strokeWidth={1.75} className="shrink-0 text-brand" />
            ) : (
              <UserPlus aria-hidden="true" size={18} strokeWidth={1.75} className="shrink-0 text-muted-foreground" />
            )}
            <div className="min-w-0">
              <p className="text-2xs uppercase tracking-[0.04em] text-muted-foreground">Pelanggan</p>
              <p className="truncate text-sm font-medium text-primary">
                {selectedCustomer !== null ? selectedCustomer.name : "Umum (tanpa pelanggan)"}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-1.5">
            {selectedCustomer !== null ? (
              <button
                type="button"
                onClick={onClearCustomer}
                aria-label="Lepas pelanggan"
                className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-muted-foreground hover:bg-surface-2 hover:text-primary"
              >
                <X aria-hidden="true" size={16} strokeWidth={1.75} />
              </button>
            ) : null}
            <button
              type="button"
              onClick={onOpenCustomerPicker}
              className="btn-secondary px-3 text-xs"
            >
              {selectedCustomer !== null ? "Ganti (F3)" : "Tempel (F3)"}
            </button>
          </div>
        </div>

        {hasOpenDebt && selectedCustomer !== null ? (
          <div className="mt-3">
            <Banner
              tone={debtTone}
              title={`Piutang terbuka: ${formatRupiah(selectedCustomer.openReceivableTotal)} (${selectedCustomer.openReceivableCount} nota)`}
            >
              <p>
                {selectedCustomer.maxOverdueDays > 0
                  ? `Keterlambatan maksimal ${selectedCustomer.maxOverdueDays} hari.`
                  : "Belum melewati jatuh tempo."}{" "}
                Ingatkan pelanggan sebelum menutup transaksi baru.
              </p>
            </Banner>
          </div>
        ) : null}
      </div>

      {/* Daftar item keranjang */}
      <div className="card flex flex-col overflow-hidden">
        <div className="flex items-center justify-between gap-2 border-b border-line-subtle bg-surface-2 px-3 py-2.5">
          <h2 id="pos-cart-heading" className="text-sm font-semibold text-primary">
            Keranjang Belanja
          </h2>
          <div className="flex items-center gap-2">
            <span aria-live="polite" className="tabular text-xs font-medium text-secondary">
              {totals.itemCount} baris · {formatQtyDisplay(totals.totalQty)} qty
            </span>
          </div>
        </div>

        {items.length === 0 ? (
          <div className="p-3">
            <Empty
              variant="first-use"
              icon={Receipt}
              title="Keranjang kosong"
              description="Scan barcode atau ketik nama produk di sebelah kiri untuk menambahkan barang."
              action={
                parkedCount > 0 ? (
                  <button type="button" onClick={onOpenParked} className="btn-secondary">
                    <PlayCircle aria-hidden="true" size={16} strokeWidth={1.75} />
                    Pulihkan diparkir ({parkedCount})
                  </button>
                ) : undefined
              }
            />

            {quickProducts.length > 0 && canSell ? (
              <div className="mt-3">
                <p className="mb-2 text-2xs font-medium uppercase tracking-[0.04em] text-muted-foreground">
                  Tambah cepat
                </p>
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  {quickProducts.slice(0, 4).map((product) => (
                    <button
                      key={product.id}
                      type="button"
                      onClick={() => onQuickAdd(product)}
                      className="flex min-h-11 items-center justify-between gap-2 rounded-sm border border-line-subtle bg-surface-1 px-3 py-2 text-left text-xs hover:bg-surface-2 active:scale-[0.98]"
                    >
                      <span className="min-w-0 flex-1 truncate font-medium text-primary">
                        {product.name}
                      </span>
                      <span className="tabular shrink-0 font-semibold text-brand">
                        {formatRupiah(product.sellPrice)}
                      </span>
                    </button>
                  ))}
                </div>
              </div>
            ) : null}
          </div>
        ) : (
          <ul className="divide-y divide-line-subtle" aria-label="Daftar barang di keranjang">
            {items.map((item, index) => {
              const line = computeLineAmounts(item.product.sellPrice, item.qty, item.lineDiscount);
              const isSelected = index === activeRowIndex;
              const isEditingDiscount = editingDiscountId === item.product.id;
              const hasDiscount = compareMoney(item.lineDiscount, "0") > 0;

              return (
                <li
                  key={item.product.id}
                  onClick={() => onActiveRowChange(index)}
                  className={`flex flex-col gap-2 p-3 ${
                    isSelected ? "bg-surface-selected/60" : "bg-surface-1"
                  }`}
                >
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex-1">
                      <p className="break-words text-sm font-medium text-primary">
                        {item.product.name}
                      </p>
                      <p className="tabular text-xs text-muted-foreground">
                        {formatRupiah(item.product.sellPrice)} / {item.product.unit}
                      </p>
                    </div>
                    <p className="tabular shrink-0 text-right text-sm font-semibold text-primary">
                      {formatRupiah(line.lineTotal)}
                    </p>
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-1">
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          onAdjustQty(item.product.id, -1);
                        }}
                        aria-label={`Kurangi jumlah ${item.product.name}`}
                        className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-primary hover:bg-surface-2 active:scale-[0.97]"
                      >
                        <Minus aria-hidden="true" size={16} strokeWidth={1.75} />
                      </button>
                      <span
                        aria-label={`Jumlah ${item.product.name}`}
                        className="tabular min-w-10 text-center text-sm font-semibold text-primary"
                      >
                        {formatQtyDisplay(item.qty)}
                      </span>
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          onAdjustQty(item.product.id, 1);
                        }}
                        aria-label={`Tambah jumlah ${item.product.name}`}
                        className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-primary hover:bg-surface-2 active:scale-[0.97]"
                      >
                        <Plus aria-hidden="true" size={16} strokeWidth={1.75} />
                      </button>
                    </div>

                    <div className="flex items-center gap-1.5">
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          setEditingDiscountId(isEditingDiscount ? null : item.product.id);
                        }}
                        aria-expanded={isEditingDiscount}
                        className={`flex min-h-11 items-center gap-1 rounded-sm border px-2.5 text-xs ${
                          hasDiscount
                            ? "border-amber-700/40 bg-warning-bg text-warning-fg"
                            : "border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
                        }`}
                      >
                        <Tag aria-hidden="true" size={14} strokeWidth={1.75} />
                        <span className="tabular">
                          {hasDiscount ? `-${formatRupiah(item.lineDiscount)}` : "Diskon"}
                        </span>
                      </button>

                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          onRemoveItem(item.product.id);
                        }}
                        aria-label={`Hapus ${item.product.name} dari keranjang`}
                        className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-danger-fg hover:bg-danger-bg active:scale-[0.97]"
                      >
                        <Trash2 aria-hidden="true" size={16} strokeWidth={1.75} />
                      </button>
                    </div>
                  </div>

                  {isEditingDiscount ? (
                    <div
                      onClick={(event) => event.stopPropagation()}
                      className="flex items-center gap-2 rounded-sm border border-line-subtle bg-surface-2 p-2"
                    >
                      <label
                        htmlFor={`diskon-${item.product.id}`}
                        className="shrink-0 text-xs font-medium text-secondary"
                      >
                        Diskon Rp
                      </label>
                      <input
                        id={`diskon-${item.product.id}`}
                        type="text"
                        inputMode="numeric"
                        value={sanitizeNumericDigits(item.lineDiscount.split(".")[0] ?? "0")}
                        onChange={(event) =>
                          onChangeLineDiscount(
                            item.product.id,
                            sanitizeNumericDigits(event.target.value),
                          )
                        }
                        className="field-input min-h-10 flex-1 text-right font-mono text-sm"
                      />
                      <button
                        type="button"
                        onClick={() => setEditingDiscountId(null)}
                        className="btn-secondary min-h-10 px-3 text-xs"
                      >
                        Selesai
                      </button>
                    </div>
                  ) : null}
                </li>
              );
            })}
          </ul>
        )}

        {/* Ringkasan total & aksi bayar */}
        <div className="border-t border-line-subtle bg-surface-2 p-3 sm:p-4">
          <dl className="flex flex-col gap-1.5 text-sm">
            <div className="flex items-center justify-between gap-2">
              <dt className="text-secondary">Subtotal</dt>
              <dd className="tabular font-medium text-primary">{formatRupiah(totals.subtotal)}</dd>
            </div>
            {compareMoney(totals.discountTotal, "0") > 0 ? (
              <div className="flex items-center justify-between gap-2">
                <dt className="text-secondary">Total diskon baris</dt>
                <dd className="tabular font-medium text-negative">
                  -{formatRupiah(totals.discountTotal)}
                </dd>
              </div>
            ) : null}
            {compareMoney(totals.roundingAdjustment, "0") !== 0 ? (
              <div className="flex items-center justify-between gap-2 text-xs">
                <dt className="text-muted-foreground">Estimasi pembulatan tunai (Rp100)</dt>
                <dd className="tabular text-secondary">
                  {formatRupiah(totals.roundingAdjustment)}
                </dd>
              </div>
            ) : null}
            <div className="mt-1 flex items-baseline justify-between gap-2 border-t border-line-default pt-2">
              <dt className="font-condensed text-lg font-semibold text-primary">Total Tagihan</dt>
              <dd className="tabular font-condensed text-2xl font-bold text-primary">
                {formatRupiah(totals.total)}
              </dd>
            </div>
          </dl>

          <div className="mt-3 grid grid-cols-3 gap-2">
            <button
              type="button"
              disabled={items.length === 0}
              onClick={onParkCart}
              className="btn-secondary min-h-11 px-2 text-xs"
            >
              <PauseCircle aria-hidden="true" size={15} strokeWidth={1.75} />
              <span>Parkir (F5)</span>
            </button>
            <button
              type="button"
              disabled={parkedCount === 0}
              onClick={onOpenParked}
              className="btn-secondary min-h-11 px-2 text-xs"
            >
              <PlayCircle aria-hidden="true" size={15} strokeWidth={1.75} />
              <span>Diparkir ({parkedCount})</span>
            </button>
            <button
              type="button"
              disabled={items.length === 0}
              onClick={onRequestClearCart}
              className="btn-secondary min-h-11 px-2 text-xs text-danger-fg"
            >
              <Trash2 aria-hidden="true" size={15} strokeWidth={1.75} />
              <span>Batal (F7)</span>
            </button>
          </div>

          <div className="mt-2.5 flex flex-col gap-2 sm:flex-row">
            <button
              type="button"
              disabled={items.length === 0 || !canSell || shiftMissing}
              title={shiftMissing ? sellBlockedReason ?? undefined : undefined}
              onClick={() => onOpenPayment("full")}
              className="btn-primary min-h-12 flex-1 text-base font-semibold active:scale-[0.98]"
            >
              <Banknote aria-hidden="true" size={18} strokeWidth={1.75} />
              <span>Bayar (F8/F9)</span>
            </button>
            <button
              type="button"
              disabled={items.length === 0 || !canSell || shiftMissing}
              title={shiftMissing ? sellBlockedReason ?? undefined : undefined}
              onClick={() => onOpenPayment("partial")}
              className="btn-secondary min-h-12 px-3 text-xs font-medium active:scale-[0.98]"
            >
              Sebagian / Piutang
            </button>
          </div>
        </div>
      </div>
    </section>
  );
}

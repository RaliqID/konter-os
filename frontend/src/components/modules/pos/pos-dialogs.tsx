"use client";

import { Keyboard, PauseCircle, PlayCircle, Trash2, TriangleAlert, Wallet, X } from "lucide-react";
import { useEffect, useId, useRef, useState, type FormEvent } from "react";

import { formatDateTime } from "@/lib/format";
import { formatRupiah } from "@/lib/money";
import { computeCartTotals, sanitizeNumericDigits } from "@/lib/pos-math";
import type { PosParkedCart } from "@/lib/pos-types";

import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";

const SHORTCUTS: ReadonlyArray<{ keyLabel: string; description: string }> = [
  { keyLabel: "F2 / /", description: "Fokus ke kolom scan barcode & cari produk" },
  { keyLabel: "Enter", description: "Tambah produk teratas atau konfirmasi pembayaran" },
  { keyLabel: "↑ / ↓", description: "Pilih produk hasil pencarian atau baris keranjang" },
  { keyLabel: "+ / -", description: "Tambah atau kurangi jumlah baris keranjang aktif" },
  { keyLabel: "F3", description: "Tempel atau ganti pelanggan" },
  { keyLabel: "F5", description: "Parkir keranjang aktif sementara" },
  { keyLabel: "F6", description: "Lihat dan pulihkan keranjang yang diparkir" },
  { keyLabel: "F7", description: "Kosongkan keranjang berjalan (dengan konfirmasi)" },
  { keyLabel: "F8 / F9", description: "Buka panel pembayaran (F9 fokus langsung ke nominal)" },
  { keyLabel: "Ctrl+Enter", description: "Bayar & simpan cepat dari panel pembayaran" },
  { keyLabel: "F10", description: "Buka pratinjau / cetak struk 58mm / 80mm" },
  { keyLabel: "Esc", description: "Tutup panel aktif atau bersihkan pencarian" },
];

export function ShortcutHelpDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const titleId = useId();
  const closeRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) return;
    closeRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[88dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-2 border-b border-line-subtle px-4 py-3">
          <div className="flex items-center gap-2">
            <Keyboard aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Pintasan Keyboard Kasir
            </h2>
          </div>
          <button
            ref={closeRef}
            type="button"
            onClick={onClose}
            aria-label="Tutup panduan pintasan"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <ul className="divide-y divide-line-subtle overflow-y-auto px-4 py-2">
          {SHORTCUTS.map((item) => (
            <li key={item.keyLabel} className="flex items-center justify-between gap-3 py-2.5 text-sm">
              <span className="text-secondary">{item.description}</span>
              <kbd className="shrink-0 rounded-xs border border-line-default bg-surface-2 px-2 py-1 font-mono text-xs font-semibold text-primary">
                {item.keyLabel}
              </kbd>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}

export function ParkedCartsDialog({
  open,
  parkedCarts,
  onRestore,
  onDelete,
  onClose,
}: {
  open: boolean;
  parkedCarts: readonly PosParkedCart[];
  onRestore: (parkedId: string) => void;
  onDelete: (parkedId: string) => void;
  onClose: () => void;
}) {
  const titleId = useId();
  const closeRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) return;
    closeRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[88dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-2 border-b border-line-subtle px-4 py-3">
          <div className="flex items-center gap-2">
            <PauseCircle aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Transaksi Diparkir
            </h2>
          </div>
          <button
            ref={closeRef}
            type="button"
            onClick={onClose}
            aria-label="Tutup daftar transaksi diparkir"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-4">
          {parkedCarts.length === 0 ? (
            <Empty
              variant="first-use"
              icon={PauseCircle}
              title="Belum ada transaksi diparkir"
              description="Tekan F5 saat keranjang berisi barang untuk menyimpan transaksi sementara ketika pelanggan menunggu."
            />
          ) : (
            <ul className="flex flex-col gap-3">
              {parkedCarts.map((parked) => {
                const totals = computeCartTotals(parked.items);
                return (
                  <li key={parked.id} className="rounded-md border border-line-subtle bg-surface-1 p-3 shadow-e1">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <p className="text-sm font-semibold text-primary">
                          {parked.customer !== null ? parked.customer.name : "Pelanggan Umum"}
                        </p>
                        <p className="text-xs text-muted-foreground">
                          {totals.itemCount} item · Diparkir {formatDateTime(parked.parkedAt) ?? parked.parkedAt}
                        </p>
                      </div>
                      <span className="tabular font-semibold text-primary">
                        {formatRupiah(totals.total)}
                      </span>
                    </div>
                    <div className="mt-3 flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => onRestore(parked.id)}
                        className="btn-primary min-h-10 flex-1 text-xs"
                      >
                        <PlayCircle aria-hidden="true" size={15} strokeWidth={1.75} />
                        <span>Pulihkan ke keranjang</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => onDelete(parked.id)}
                        aria-label="Hapus transaksi diparkir"
                        className="btn-secondary min-h-10 px-3 text-xs text-danger-fg"
                      >
                        <Trash2 aria-hidden="true" size={15} strokeWidth={1.75} />
                      </button>
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      </div>
    </div>
  );
}

/** Konfirmasi pengosongan keranjang dengan fokus awal di tombol aman ("Batal") per §7.7. */
export function ConfirmClearCartDialog({
  open,
  itemCount,
  totalLabel,
  onConfirm,
  onCancel,
}: {
  open: boolean;
  itemCount: number;
  totalLabel: string;
  onConfirm: () => void;
  onCancel: () => void;
}) {
  const titleId = useId();
  const descId = useId();
  const safeCancelRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) return;
    safeCancelRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onCancel();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, onCancel]);

  if (!open) return null;

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="alertdialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={descId}
        className="w-full max-w-md rounded-t-lg border border-line-subtle bg-surface-1 p-4 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-danger-bg text-danger-fg">
            <TriangleAlert aria-hidden="true" size={20} strokeWidth={1.75} />
          </span>
          <div className="min-w-0">
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Batalkan keranjang berjalan?
            </h2>
            <p id={descId} className="mt-1 text-sm text-secondary">
              Keranjang berisi <span className="tabular font-semibold">{itemCount}</span> baris dengan total{" "}
              <span className="tabular font-semibold">{totalLabel}</span> akan dikosongkan. Nota yang sudah tersimpan tidak terpengaruh.
            </p>
          </div>
        </div>

        <div className="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button ref={safeCancelRef} type="button" onClick={onCancel} className="btn-secondary min-h-11">
            Batal (Pertahankan)
          </button>
          <button type="button" onClick={onConfirm} className="btn-danger min-h-11">
            Kosongkan Keranjang
          </button>
        </div>
      </div>
    </div>
  );
}

export function OpenShiftDialog({
  open,
  submitting,
  errorMessage,
  onSubmit,
  onClose,
}: {
  open: boolean;
  submitting: boolean;
  errorMessage: string | null;
  onSubmit: (openingFloatDigits: string) => void;
  onClose: () => void;
}) {
  const titleId = useId();
  const inputId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const [floatDigits, setFloatDigits] = useState("200000");

  useEffect(() => {
    if (!open) return;
    inputRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && !submitting) {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, submitting, onClose]);

  if (!open) return null;

  const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (submitting) return;
    onSubmit(floatDigits);
  };

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="w-full max-w-md rounded-t-lg border border-line-subtle bg-surface-1 p-4 shadow-e3 sm:rounded-lg"
      >
        <div className="mb-3 flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Wallet aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Buka Shift Kasir
            </h2>
          </div>
          <button
            type="button"
            disabled={submitting}
            onClick={onClose}
            aria-label="Tutup dialog buka shift"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="flex flex-col gap-3" noValidate>
          <p className="text-sm text-secondary">
            Masukkan modal awal laci kas sebelum mencatat transaksi penjualan.
          </p>
          <div>
            <div className="mb-1 flex items-center justify-between">
              <label htmlFor={inputId} className="text-sm font-medium text-primary">
                Modal awal laci (Rp)
              </label>
              <span className="tabular font-mono text-xs text-muted-foreground">{formatRupiah(floatDigits)}</span>
            </div>
            <input
              ref={inputRef}
              id={inputId}
              type="text"
              inputMode="numeric"
              value={floatDigits}
              onChange={(event) => setFloatDigits(sanitizeNumericDigits(event.target.value))}
              className="field-input tabular text-right font-mono text-lg font-semibold"
            />
          </div>

          {errorMessage !== null ? (
            <Banner tone="danger" title="Gagal membuka shift">
              <p>{errorMessage}</p>
            </Banner>
          ) : null}

          <div className="mt-1 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" disabled={submitting} onClick={onClose} className="btn-secondary min-h-11">
              Batal
            </button>
            <button type="submit" disabled={submitting} aria-busy={submitting} className="btn-primary min-h-11">
              {submitting ? "Membuka shift..." : "Buka Shift"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}

"use client";

import { Search, UserCheck, Users, X } from "lucide-react";
import { useEffect, useId, useMemo, useRef, useState } from "react";

import { compareMoney, formatRupiah } from "@/lib/money";
import { computeReceivableAgingTone } from "@/lib/pos-math";
import type { PosCustomer } from "@/lib/pos-types";
import type { ResourcePhase } from "@/lib/use-resource";

import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Skeleton } from "@/components/states/skeleton";

export interface PosCustomerDialogProps {
  open: boolean;
  customers: readonly PosCustomer[];
  selectedCustomerId: string | null;
  phase: ResourcePhase;
  errorMessage: string | null;
  isOfflineError: boolean;
  onRetry: () => void;
  onSelect: (customer: PosCustomer | null) => void;
  onClose: () => void;
}

const TONE_CHIP_CLASSES = {
  info: "border-blue-700/30 bg-info-bg text-info-fg",
  warning: "border-amber-700/30 bg-warning-bg text-warning-fg",
  danger: "border-red-700/30 bg-danger-bg text-danger-fg",
} as const;

export function PosCustomerDialog({
  open,
  customers,
  selectedCustomerId,
  phase,
  errorMessage,
  isOfflineError,
  onRetry,
  onSelect,
  onClose,
}: PosCustomerDialogProps) {
  const titleId = useId();
  const searchId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const [query, setQuery] = useState("");

  useEffect(() => {
    if (!open) return;
    inputRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, onClose]);

  const filtered = useMemo(() => {
    const trimmed = query.trim().toLowerCase();
    if (trimmed.length === 0) return customers;
    return customers.filter(
      (customer) =>
        customer.name.toLowerCase().includes(trimmed) ||
        (customer.phone !== null && customer.phone.toLowerCase().includes(trimmed)),
    );
  }, [customers, query]);

  if (!open) return null;

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[88dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-3 border-b border-line-subtle px-4 py-3">
          <div className="flex items-center gap-2">
            <Users aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Pilih Pelanggan
            </h2>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup pemilih pelanggan"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <div className="border-b border-line-subtle p-4">
          <label htmlFor={searchId} className="mb-1.5 block text-xs font-medium text-secondary">
            Cari nama atau nomor telepon pelanggan
          </label>
          <div className="relative flex items-center">
            <Search
              aria-hidden="true"
              size={16}
              strokeWidth={1.75}
              className="pointer-events-none absolute left-3 text-muted-foreground"
            />
            <input
              ref={inputRef}
              id={searchId}
              type="text"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              placeholder="Ketik nama pelanggan..."
              className="field-input pl-9"
            />
          </div>
          {selectedCustomerId !== null ? (
            <button
              type="button"
              onClick={() => {
                onSelect(null);
                onClose();
              }}
              className="btn-secondary mt-2.5 w-full text-xs"
            >
              Lepas pelanggan (kembali ke Umum)
            </button>
          ) : null}
        </div>

        <div className="flex-1 overflow-y-auto p-4">
          {phase === "loading" && customers.length === 0 ? (
            <div className="flex flex-col gap-2" role="status" aria-label="Memuat daftar pelanggan">
              {Array.from({ length: 4 }, (_, index) => (
                <Skeleton key={index} variant="block" className="h-14" />
              ))}
            </div>
          ) : null}

          {phase === "error" && errorMessage !== null && customers.length === 0 ? (
            <ErrorState
              title="Tidak bisa memuat pelanggan"
              message={errorMessage}
              onRetry={onRetry}
              offline={isOfflineError}
            />
          ) : null}

          {phase === "success" && customers.length === 0 ? (
            <Empty
              variant="first-use"
              icon={Users}
              title="Belum ada pelanggan terdaftar"
              description="Pelanggan baru dapat ditambahkan melalui menu Pelanggan. Untuk pembayaran penuh, transaksi tetap dapat dilanjutkan sebagai Umum."
            />
          ) : null}

          {customers.length > 0 && filtered.length === 0 ? (
            <Empty
              variant="no-results"
              icon={Search}
              title={`Tidak ada pelanggan "${query.trim()}"`}
              description="Coba periksa ejaan nama atau nomor HP."
              action={
                <button type="button" className="btn-secondary" onClick={() => setQuery("")}>
                  Bersihkan pencarian
                </button>
              }
            />
          ) : null}

          {filtered.length > 0 ? (
            <ul className="divide-y divide-line-subtle rounded-md border border-line-subtle">
              {filtered.map((customer) => {
                const isSelected = customer.id === selectedCustomerId;
                const hasDebt = compareMoney(customer.openReceivableTotal, "0") > 0;
                const tone = computeReceivableAgingTone(customer.maxOverdueDays);
                return (
                  <li key={customer.id}>
                    <button
                      type="button"
                      onClick={() => {
                        onSelect(customer);
                        onClose();
                      }}
                      className={`flex min-h-14 w-full items-center justify-between gap-3 px-3 py-2.5 text-left transition-colors duration-100 ${
                        isSelected ? "bg-surface-selected" : "bg-surface-1 hover:bg-surface-2"
                      }`}
                    >
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5">
                          {isSelected ? (
                            <UserCheck aria-hidden="true" size={16} strokeWidth={1.75} className="shrink-0 text-brand" />
                          ) : null}
                          <p className="truncate text-sm font-medium text-primary">{customer.name}</p>
                        </div>
                        {customer.phone !== null ? (
                          <p className="font-mono text-xs text-muted-foreground">{customer.phone}</p>
                        ) : null}
                      </div>

                      {hasDebt ? (
                        <span className={`chip tabular shrink-0 border ${TONE_CHIP_CLASSES[tone]}`}>
                          Piutang {formatRupiah(customer.openReceivableTotal)}
                        </span>
                      ) : (
                        <span className="text-xs text-muted-foreground">Tanpa utang</span>
                      )}
                    </button>
                  </li>
                );
              })}
            </ul>
          ) : null}
        </div>
      </div>
    </div>
  );
}

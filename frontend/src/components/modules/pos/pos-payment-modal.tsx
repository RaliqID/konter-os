"use client";

import {
  Banknote,
  CalendarDays,
  CreditCard,
  Smartphone,
  TriangleAlert,
  UserPlus,
  Wallet,
  X,
} from "lucide-react";
import { useEffect, useId, useRef, type FormEvent } from "react";

import { compareMoney, formatRupiah } from "@/lib/money";
import {
  addDaysToBusinessDate,
  computeCashSettlement,
  sanitizeNumericDigits,
  type CartTotals,
} from "@/lib/pos-math";
import type { PaymentMethod, PaymentMode, PosCustomer } from "@/lib/pos-types";

import { Banner } from "@/components/states/banner";

const CASH_PRESETS = ["10000", "20000", "50000", "100000"] as const;

const PAYMENT_METHODS: ReadonlyArray<{
  id: PaymentMethod;
  label: string;
  icon: typeof Banknote;
}> = [
  { id: "cash", label: "Tunai", icon: Banknote },
  { id: "qris", label: "QRIS", icon: Smartphone },
  { id: "transfer", label: "Transfer", icon: CreditCard },
  { id: "ewallet", label: "E-Wallet", icon: Wallet },
];

export interface PosPaymentModalProps {
  open: boolean;
  totals: CartTotals;
  mode: PaymentMode;
  onModeChange: (mode: PaymentMode) => void;
  method: PaymentMethod;
  onMethodChange: (method: PaymentMethod) => void;
  cashReceivedDigits: string;
  onCashReceivedChange: (digits: string) => void;
  reference: string;
  onReferenceChange: (value: string) => void;
  selectedCustomer: PosCustomer | null;
  onRequestCustomer: () => void;
  businessDate: string;
  submitting: boolean;
  submitError: string | null;
  onSubmit: () => void;
  onClose: () => void;
}

export function PosPaymentModal({
  open,
  totals,
  mode,
  onModeChange,
  method,
  onMethodChange,
  cashReceivedDigits,
  onCashReceivedChange,
  reference,
  onReferenceChange,
  selectedCustomer,
  onRequestCustomer,
  businessDate,
  submitting,
  submitError,
  onSubmit,
  onClose,
}: PosPaymentModalProps) {
  const titleId = useId();
  const cashInputId = useId();
  const refInputId = useId();
  const cashInputRef = useRef<HTMLInputElement>(null);
  const submitButtonRef = useRef<HTMLButtonElement>(null);

  const effectiveMethod: PaymentMethod = mode === "partial" ? "cash" : method;
  const settlement = computeCashSettlement({
    total: totals.total,
    roundedTotal: totals.roundedTotal,
    roundingAdjustment: totals.roundingAdjustment,
    method: effectiveMethod,
    mode,
    cashReceivedInput: cashReceivedDigits,
  });

  const missingCustomerForPartial = mode === "partial" && selectedCustomer === null;
  const canSubmit = !submitting && !missingCustomerForPartial && settlement.isValid;
  const roundedWholeDigits = sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0");
  const dueDate = addDaysToBusinessDate(businessDate, 14);
  const previousDebt = selectedCustomer?.openReceivableTotal ?? "0.00";
  const hasPreviousDebt = compareMoney(previousDebt, "0") > 0;

  useEffect(() => {
    if (!open) return;
    if (effectiveMethod === "cash") {
      cashInputRef.current?.focus();
      cashInputRef.current?.select();
    } else {
      submitButtonRef.current?.focus();
    }
  }, [open, effectiveMethod, mode]);

  useEffect(() => {
    if (!open) return;
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        if (!submitting) onClose();
        return;
      }
      if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        if (canSubmit) onSubmit();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, submitting, canSubmit, onClose, onSubmit]);

  if (!open) return null;

  const handleFormSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!canSubmit) return;
    onSubmit();
  };

  return (
    <div className="pos-no-print fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-3 border-b border-line-subtle px-4 py-3">
          <div className="flex items-center gap-2">
            <Banknote aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Pembayaran Transaksi
            </h2>
          </div>
          <button
            type="button"
            disabled={submitting}
            onClick={onClose}
            aria-label="Tutup panel pembayaran"
            className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2 disabled:opacity-50"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <form onSubmit={handleFormSubmit} className="flex flex-1 flex-col gap-4 overflow-y-auto p-4" noValidate>
          {/* Mode bayar penuh vs sebagian */}
          <div role="group" aria-label="Mode pembayaran" className="grid grid-cols-2 gap-2 rounded-md bg-surface-2 p-1">
            <button
              type="button"
              aria-pressed={mode === "full"}
              onClick={() => onModeChange("full")}
              className={`min-h-11 rounded-sm px-3 text-sm font-medium transition-colors duration-100 ${
                mode === "full"
                  ? "bg-surface-1 text-primary shadow-e1"
                  : "text-secondary hover:text-primary"
              }`}
            >
              Bayar Penuh
            </button>
            <button
              type="button"
              aria-pressed={mode === "partial"}
              onClick={() => onModeChange("partial")}
              className={`min-h-11 rounded-sm px-3 text-sm font-medium transition-colors duration-100 ${
                mode === "partial"
                  ? "bg-surface-1 text-primary shadow-e1"
                  : "text-secondary hover:text-primary"
              }`}
            >
              Sebagian / Piutang
            </button>
          </div>

          {missingCustomerForPartial ? (
            <Banner
              tone="danger"
              title="Pembayaran sebagian butuh pelanggan. Tempel pelanggan sekarang (F3)."
              action={
                <button
                  type="button"
                  onClick={onRequestCustomer}
                  className="btn-secondary min-h-10 px-3 text-xs"
                >
                  <UserPlus aria-hidden="true" size={14} strokeWidth={1.75} />
                  Pilih Pelanggan
                </button>
              }
            />
          ) : null}

          {/* Metode pembayaran (saat bayar penuh) */}
          {mode === "full" ? (
            <div>
              <p className="mb-1.5 text-xs font-medium text-secondary">Metode pembayaran</p>
              <div role="group" aria-label="Metode pembayaran" className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {PAYMENT_METHODS.map((item) => {
                  const Icon = item.icon;
                  const active = method === item.id;
                  return (
                    <button
                      key={item.id}
                      type="button"
                      aria-pressed={active}
                      onClick={() => onMethodChange(item.id)}
                      className={`flex min-h-11 items-center justify-center gap-1.5 rounded-sm border px-2 text-xs font-medium transition-colors duration-100 ${
                        active
                          ? "border-brand bg-surface-selected text-primary"
                          : "border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
                      }`}
                    >
                      <Icon aria-hidden="true" size={16} strokeWidth={1.75} />
                      <span>{item.label}</span>
                    </button>
                  );
                })}
              </div>
            </div>
          ) : null}

          {/* Input nominal tunai / dibayar sekarang */}
          {effectiveMethod === "cash" ? (
            <div className="flex flex-col gap-2">
              <div className="flex items-center justify-between gap-2">
                <label htmlFor={cashInputId} className="text-sm font-medium text-primary">
                  {mode === "partial" ? "Dibayar sekarang (Rp)" : "Uang tunai diterima (Rp)"}
                </label>
                <span className="tabular font-mono text-xs text-muted-foreground">
                  {formatRupiah(cashReceivedDigits)}
                </span>
              </div>

              <input
                ref={cashInputRef}
                id={cashInputId}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                value={cashReceivedDigits}
                onChange={(event) => onCashReceivedChange(sanitizeNumericDigits(event.target.value))}
                onKeyDown={(event) => {
                  if (event.key === "Enter" && !event.ctrlKey && !event.metaKey) {
                    event.preventDefault();
                    if (canSubmit) {
                      submitButtonRef.current?.focus();
                    }
                  }
                }}
                aria-invalid={!settlement.isValid}
                aria-describedby={!settlement.isValid ? "pos-payment-validation" : undefined}
                className="field-input tabular text-right font-mono text-xl font-semibold"
              />

              {mode === "full" ? (
                <div className="flex flex-wrap gap-1.5" aria-label="Pilihan nominal cepat">
                  <button
                    type="button"
                    onClick={() => onCashReceivedChange(roundedWholeDigits)}
                    className="btn-secondary min-h-10 px-3 text-xs"
                  >
                    Uang Pas
                  </button>
                  {CASH_PRESETS.map((preset) => (
                    <button
                      key={preset}
                      type="button"
                      onClick={() => onCashReceivedChange(preset)}
                      className="btn-secondary tabular min-h-10 px-3 text-xs"
                    >
                      {formatRupiah(preset)}
                    </button>
                  ))}
                </div>
              ) : (
                <div className="flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    onClick={() => onCashReceivedChange("0")}
                    className="btn-secondary min-h-10 px-3 text-xs"
                  >
                    Rp0 (Semua piutang)
                  </button>
                </div>
              )}

              {!settlement.isValid && settlement.errorMessage !== null ? (
                <p id="pos-payment-validation" role="alert" className="flex items-center gap-1.5 text-xs font-medium text-danger-fg">
                  <TriangleAlert aria-hidden="true" size={14} strokeWidth={1.75} className="shrink-0" />
                  <span>{settlement.errorMessage}</span>
                </p>
              ) : null}
            </div>
          ) : (
            <div className="flex flex-col gap-1.5">
              <label htmlFor={refInputId} className="text-sm font-medium text-primary">
                Nomor referensi {method.toUpperCase()} (opsional)
              </label>
              <input
                id={refInputId}
                type="text"
                maxLength={100}
                value={reference}
                onChange={(event) => onReferenceChange(event.target.value)}
                placeholder="Contoh: REF-QRIS-8821"
                className="field-input font-mono text-sm"
              />
            </div>
          )}

          {/* Ringkasan hitung pembayaran */}
          <div className="rounded-md border border-line-subtle bg-surface-2 p-3">
            <dl className="flex flex-col gap-1.5 text-sm">
              <div className="flex items-center justify-between gap-2">
                <dt className="text-secondary">Total belanja</dt>
                <dd className="tabular font-semibold text-primary">{formatRupiah(totals.total)}</dd>
              </div>

              {hasPreviousDebt && selectedCustomer !== null ? (
                <div className="flex items-center justify-between gap-2">
                  <dt className="text-danger-fg">Utang lama ({selectedCustomer.name})</dt>
                  <dd className="tabular font-semibold text-danger-fg">
                    {formatRupiah(previousDebt)}
                  </dd>
                </div>
              ) : null}

              {compareMoney(settlement.effectiveRounding, "0") !== 0 ? (
                <div className="flex items-center justify-between gap-2">
                  <dt className="text-muted-foreground">Pembulatan kembalian (Rp100)</dt>
                  <dd className="tabular text-secondary">
                    {formatRupiah(settlement.effectiveRounding)}
                  </dd>
                </div>
              ) : null}

              <div className="flex items-center justify-between gap-2">
                <dt className="text-secondary">Dibayar sekarang</dt>
                <dd className="tabular font-medium text-primary">
                  {effectiveMethod === "cash"
                    ? formatRupiah(cashReceivedDigits)
                    : formatRupiah(settlement.amountPaid)}
                </dd>
              </div>

              {mode === "full" && effectiveMethod === "cash" ? (
                <div className="mt-1 flex items-baseline justify-between gap-2 border-t border-line-default pt-2">
                  <dt className="font-condensed text-base font-semibold text-primary">Kembalian</dt>
                  <dd className="tabular font-condensed text-2xl font-bold text-brand">
                    {formatRupiah(settlement.change)}
                  </dd>
                </div>
              ) : null}

              {mode === "partial" ? (
                <>
                  <div className="mt-1 flex items-baseline justify-between gap-2 border-t border-line-default pt-2">
                    <dt className="font-condensed text-base font-semibold text-danger-fg">
                      Sisa jadi piutang
                    </dt>
                    <dd className="tabular font-condensed text-2xl font-bold text-danger-fg">
                      {formatRupiah(settlement.outstanding)}
                    </dd>
                  </div>
                  {dueDate !== null ? (
                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                      <dt className="flex items-center gap-1">
                        <CalendarDays aria-hidden="true" size={14} strokeWidth={1.75} />
                        <span>Jatuh tempo sisa (+14 hari)</span>
                      </dt>
                      <dd className="tabular font-mono text-secondary">{dueDate}</dd>
                    </div>
                  ) : null}
                </>
              ) : null}
            </dl>
          </div>

          {submitError !== null ? (
            <Banner
              tone="danger"
              title="Transaksi belum tersimpan"
              action={
                canSubmit ? (
                  <button type="button" onClick={onSubmit} className="btn-secondary min-h-10 px-3 text-xs">
                    Coba lagi
                  </button>
                ) : undefined
              }
            >
              <p>{submitError}</p>
            </Banner>
          ) : null}

          <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row">
            <button
              type="button"
              disabled={submitting}
              onClick={onClose}
              className="btn-secondary min-h-12 sm:w-32"
            >
              Batal (Esc)
            </button>
            <button
              ref={submitButtonRef}
              type="submit"
              aria-busy={submitting}
              disabled={!canSubmit}
              className="btn-primary min-h-12 flex-1 text-base font-semibold active:scale-[0.98]"
            >
              {submitting ? "Menyimpan transaksi..." : "Bayar & Simpan (Enter)"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}

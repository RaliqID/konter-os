"use client";

import {
  CheckCircle2,
  Loader2,
  Plus,
  Scale,
  Trash2,
  X,
} from "lucide-react";
import { useEffect, useId, useMemo, useRef, useState, type FormEvent } from "react";

import { MoneyText } from "@/components/modules/money-text";
import { Banner } from "@/components/states/banner";
import { apiErrorMessage, apiPost } from "@/lib/api";
import { compareMoney, multiplyMoney } from "@/lib/money";
import {
  computeOpeningBalancePreview,
  createIdempotencyKey,
  isValidNonNegativeDecimal,
  isValidPositiveDecimal,
  normalizeDecimalOrZero,
  parseOpeningBalanceResponse,
  sanitizeDecimalText,
} from "@/lib/products-parsers";
import type {
  OpeningBalanceItemDraft,
  OpeningBalancePayload,
  OpeningBalanceResult,
  ProductItem,
} from "@/lib/products-types";

export interface OpeningBalanceDialogProps {
  open: boolean;
  products: readonly ProductItem[];
  onClose: () => void;
  onSubmitted: () => void;
}

const OPENING_BALANCE_ENDPOINT = "/api/v1/products/opening-balance";

function todayLocalIsoDate(): string {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, "0");
  const day = String(now.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

export function OpeningBalanceDialog({
  open,
  products,
  onClose,
  onSubmitted,
}: OpeningBalanceDialogProps) {
  const titleId = useId();
  const dateInputId = useId();
  const cashInputId = useId();
  const receivablesInputId = useId();
  const equityInputId = useId();
  const noteInputId = useId();
  const closeButtonRef = useRef<HTMLButtonElement>(null);

  const [businessDate, setBusinessDate] = useState<string>(() => todayLocalIsoDate());
  const [cashAmount, setCashAmount] = useState<string>("0");
  const [receivablesAmount, setReceivablesAmount] = useState<string>("0");
  const [ownerEquityAmount, setOwnerEquityAmount] = useState<string>("0");
  const [note, setNote] = useState<string>("");
  const [items, setItems] = useState<OpeningBalanceItemDraft[]>([]);
  const [idempotencyKey, setIdempotencyKey] = useState<string>(() => createIdempotencyKey());
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [result, setResult] = useState<OpeningBalanceResult | null>(null);

  const rowSeqRef = useRef(1);

  useEffect(() => {
    if (!open) return;
    closeButtonRef.current?.focus();
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && !submitting) {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [open, submitting, onClose]);

  const activeProducts = useMemo(
    () => products.filter((product) => product.isActive),
    [products],
  );

  const preview = useMemo(
    () => computeOpeningBalancePreview(cashAmount, receivablesAmount, ownerEquityAmount, items),
    [cashAmount, receivablesAmount, ownerEquityAmount, items],
  );

  if (!open) return null;

  const varianceComparison = compareMoney(preview.openingVariance, "0");

  const handleClose = () => {
    if (submitting) return;
    onClose();
  };

  const handleAddItem = () => {
    const defaultProduct = activeProducts[0];
    const nextKey = `ob-item-${rowSeqRef.current}`;
    rowSeqRef.current += 1;
    setItems((prev) => [
      ...prev,
      {
        key: nextKey,
        productId: defaultProduct?.id ?? "",
        qty: "1",
        unitCost: defaultProduct?.costPrice ?? defaultProduct?.avgCost ?? "0",
      },
    ]);
    setErrorMessage(null);
  };

  const handleRemoveItem = (key: string) => {
    setItems((prev) => prev.filter((item) => item.key !== key));
  };

  const handleChangeProduct = (key: string, productId: string) => {
    const matched = activeProducts.find((product) => product.id === productId);
    setItems((prev) =>
      prev.map((item) =>
        item.key === key
          ? {
              ...item,
              productId,
              unitCost: matched?.costPrice ?? matched?.avgCost ?? item.unitCost,
            }
          : item,
      ),
    );
  };

  const handleChangeQty = (key: string, raw: string) => {
    const sanitized = sanitizeDecimalText(raw, 3);
    setItems((prev) => prev.map((item) => (item.key === key ? { ...item, qty: sanitized } : item)));
  };

  const handleChangeUnitCost = (key: string, raw: string) => {
    const sanitized = sanitizeDecimalText(raw, 4);
    setItems((prev) =>
      prev.map((item) => (item.key === key ? { ...item, unitCost: sanitized } : item)),
    );
  };

  const validateForm = (): string | null => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(businessDate)) {
      return "Tanggal saldo awal wajib diisi dengan format YYYY-MM-DD.";
    }
    if (!isValidNonNegativeDecimal(cashAmount)) {
      return "Kas awal harus berupa angka desimal tidak negatif.";
    }
    if (!isValidNonNegativeDecimal(receivablesAmount)) {
      return "Piutang awal harus berupa angka desimal tidak negatif.";
    }
    if (!isValidNonNegativeDecimal(ownerEquityAmount)) {
      return "Modal owner harus berupa angka desimal tidak negatif.";
    }

    const seenProducts = new Set<string>();
    for (let index = 0; index < items.length; index += 1) {
      const row = items[index];
      const rowNumber = index + 1;
      if (row.productId.trim().length === 0) {
        return `Baris stok #${rowNumber}: pilih produk terlebih dahulu.`;
      }
      if (seenProducts.has(row.productId)) {
        return `Baris stok #${rowNumber}: produk yang sama tidak boleh dipilih dua kali.`;
      }
      seenProducts.add(row.productId);
      if (!isValidPositiveDecimal(row.qty)) {
        return `Baris stok #${rowNumber}: kuantitas harus lebih besar dari nol.`;
      }
      if (!isValidNonNegativeDecimal(row.unitCost)) {
        return `Baris stok #${rowNumber}: harga modal satuan tidak boleh negatif.`;
      }
    }

    return null;
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const validationError = validateForm();
    if (validationError !== null) {
      setErrorMessage(validationError);
      return;
    }

    const payload: OpeningBalancePayload = {
      business_date: businessDate,
      cash_amount: normalizeDecimalOrZero(cashAmount),
      receivables_amount: normalizeDecimalOrZero(receivablesAmount),
      owner_equity_amount: normalizeDecimalOrZero(ownerEquityAmount),
      items: items.map((item) => ({
        product_id: item.productId,
        qty: normalizeDecimalOrZero(item.qty),
        unit_cost: normalizeDecimalOrZero(item.unitCost),
      })),
      note: note.trim(),
    };

    const activeKey = idempotencyKey.length > 0 ? idempotencyKey : createIdempotencyKey();
    if (idempotencyKey.length === 0) {
      setIdempotencyKey(activeKey);
    }

    setSubmitting(true);
    setErrorMessage(null);

    try {
      const raw = await apiPost<unknown>(OPENING_BALANCE_ENDPOINT, payload, {
        headers: {
          "Idempotency-Key": activeKey,
        },
      });
      const parsed = parseOpeningBalanceResponse(raw);
      if (parsed === null) {
        setErrorMessage("Respons server saldo awal tidak lengkap.");
        return;
      }

      setResult(parsed);
      setIdempotencyKey(createIdempotencyKey());
      onSubmitted();
    } catch (error) {
      setErrorMessage(apiErrorMessage(error));
    } finally {
      setSubmitting(false);
    }
  };

  const handleStartNew = () => {
    setResult(null);
    setErrorMessage(null);
    setIdempotencyKey(createIdempotencyKey());
  };

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[92dvh] w-full max-w-3xl flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-3 border-b border-line-subtle px-4 py-3 sm:px-6">
          <div className="flex min-w-0 items-center gap-2.5">
            <Scale aria-hidden="true" size={20} strokeWidth={1.75} className="shrink-0 text-brand" />
            <h2 id={titleId} className="truncate text-lg font-semibold text-primary">
              Input Saldo Awal Konter
            </h2>
          </div>
          <button
            ref={closeButtonRef}
            type="button"
            onClick={handleClose}
            disabled={submitting}
            aria-label="Tutup dialog saldo awal"
            className="flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2 disabled:opacity-55"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        {result !== null ? (
          <div className="flex flex-col gap-5 overflow-y-auto p-4 sm:p-6">
            <div className="flex items-start gap-3 rounded-md border border-green-700/30 bg-success-bg p-4">
              <CheckCircle2 aria-hidden="true" size={20} className="mt-0.5 shrink-0 text-success-fg" />
              <div className="min-w-0">
                <p className="text-sm font-semibold text-primary">Saldo awal berhasil diposting</p>
                <p className="mt-1 text-sm text-secondary">
                  Nomor Jurnal:{" "}
                  <span className="font-mono font-semibold text-primary">{result.journalEntryNo}</span>
                </p>
              </div>
            </div>

            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div className="rounded-md border border-line-subtle bg-surface-2 p-3">
                <span className="block text-xs text-muted-foreground">Kas Awal</span>
                <MoneyText value={result.cashAmount} size="lg" className="mt-1 block font-semibold" />
              </div>
              <div className="rounded-md border border-line-subtle bg-surface-2 p-3">
                <span className="block text-xs text-muted-foreground">Piutang Awal</span>
                <MoneyText value={result.receivablesAmount} size="lg" className="mt-1 block font-semibold" />
              </div>
              <div className="rounded-md border border-line-subtle bg-surface-2 p-3">
                <span className="block text-xs text-muted-foreground">
                  Nilai Stok ({result.stockItemsCount} item)
                </span>
                <MoneyText value={result.stockTotalValue} size="lg" className="mt-1 block font-semibold" />
              </div>
              <div className="rounded-md border border-line-subtle bg-surface-2 p-3">
                <span className="block text-xs text-muted-foreground">Modal Owner</span>
                <MoneyText value={result.ownerEquityAmount} size="lg" className="mt-1 block font-semibold" />
              </div>
            </div>

            <div className="flex items-center justify-between gap-4 rounded-md border border-line-subtle bg-surface-1 p-4">
              <span className="text-sm font-medium text-secondary">Selisih Saldo Awal</span>
              <MoneyText value={result.openingVariance} size="lg" className="font-semibold" />
            </div>

            <div className="flex flex-col-reverse gap-2 border-t border-line-subtle pt-4 sm:flex-row sm:justify-end">
              <button type="button" onClick={handleStartNew} className="btn-secondary">
                Input Lagi
              </button>
              <button type="button" onClick={handleClose} className="btn-primary">
                Selesai
              </button>
            </div>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto p-4 sm:p-6">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div className="flex flex-col gap-1.5">
                <label htmlFor={dateInputId} className="text-sm font-medium text-primary">
                  Tanggal Pembukuan
                </label>
                <input
                  id={dateInputId}
                  type="date"
                  value={businessDate}
                  onChange={(event) => setBusinessDate(event.target.value)}
                  disabled={submitting}
                  className="field-input"
                  required
                />
              </div>

              <div className="flex flex-col gap-1.5">
                <label htmlFor={cashInputId} className="text-sm font-medium text-primary">
                  Kas Awal (Rp)
                </label>
                <input
                  id={cashInputId}
                  type="text"
                  inputMode="decimal"
                  value={cashAmount}
                  onChange={(event) => setCashAmount(sanitizeDecimalText(event.target.value, 2))}
                  disabled={submitting}
                  placeholder="0"
                  className="field-input tabular text-right"
                />
              </div>

              <div className="flex flex-col gap-1.5">
                <label htmlFor={receivablesInputId} className="text-sm font-medium text-primary">
                  Piutang Awal (Rp)
                </label>
                <input
                  id={receivablesInputId}
                  type="text"
                  inputMode="decimal"
                  value={receivablesAmount}
                  onChange={(event) =>
                    setReceivablesAmount(sanitizeDecimalText(event.target.value, 2))
                  }
                  disabled={submitting}
                  placeholder="0"
                  className="field-input tabular text-right"
                />
              </div>

              <div className="flex flex-col gap-1.5">
                <label htmlFor={equityInputId} className="text-sm font-medium text-primary">
                  Modal Owner (Rp)
                </label>
                <input
                  id={equityInputId}
                  type="text"
                  inputMode="decimal"
                  value={ownerEquityAmount}
                  onChange={(event) =>
                    setOwnerEquityAmount(sanitizeDecimalText(event.target.value, 2))
                  }
                  disabled={submitting}
                  placeholder="0"
                  className="field-input tabular text-right"
                />
              </div>
            </div>

            <div className="flex flex-col gap-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold text-primary">Daftar Item Stok Awal</h3>
                  <p className="text-xs text-muted-foreground">
                    Opsional jika belum ada stok fisik, atau tambahkan stok barang yang sudah tersedia.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={handleAddItem}
                  disabled={submitting || activeProducts.length === 0}
                  className="btn-secondary"
                >
                  <Plus aria-hidden="true" size={16} strokeWidth={1.75} />
                  Tambah Item Stok
                </button>
              </div>

              {activeProducts.length === 0 ? (
                <p className="rounded-sm border border-line-subtle bg-surface-2 p-3 text-xs text-muted-foreground">
                  Belum ada produk aktif di katalog. Impor atau tambahkan produk terlebih dahulu untuk mengisi stok awal.
                </p>
              ) : items.length === 0 ? (
                <p className="rounded-sm border border-dashed border-line-default bg-surface-2 p-3 text-xs text-muted-foreground">
                  Belum ada item stok awal ditambahkan.
                </p>
              ) : (
                <div className="flex flex-col gap-3">
                  {items.map((item, idx) => {
                    const lineSubtotal = multiplyMoney(
                      normalizeDecimalOrZero(item.unitCost),
                      normalizeDecimalOrZero(item.qty),
                    );
                    return (
                      <div
                        key={item.key}
                        className="flex flex-col gap-3 rounded-md border border-line-subtle bg-surface-2 p-3"
                      >
                        <div className="flex items-center justify-between gap-2">
                          <span className="text-xs font-medium text-muted-foreground">Item #{idx + 1}</span>
                          <button
                            type="button"
                            onClick={() => handleRemoveItem(item.key)}
                            disabled={submitting}
                            aria-label={`Hapus item stok nomor ${idx + 1}`}
                            className="inline-flex min-h-9 items-center gap-1 rounded-xs px-2 text-xs font-medium text-danger-fg hover:bg-danger-bg"
                          >
                            <Trash2 aria-hidden="true" size={14} strokeWidth={1.75} />
                            Hapus
                          </button>
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                          <div className="flex flex-col gap-1">
                            <label
                              htmlFor={`${item.key}-product`}
                              className="text-xs font-medium text-secondary"
                            >
                              Produk
                            </label>
                            <select
                              id={`${item.key}-product`}
                              value={item.productId}
                              onChange={(event) => handleChangeProduct(item.key, event.target.value)}
                              disabled={submitting}
                              className="field-input text-sm"
                            >
                              <option value="">Pilih produk...</option>
                              {activeProducts.map((product) => (
                                <option key={product.id} value={product.id}>
                                  {product.sku} — {product.name}
                                </option>
                              ))}
                            </select>
                          </div>

                          <div className="flex flex-col gap-1">
                            <label
                              htmlFor={`${item.key}-qty`}
                              className="text-xs font-medium text-secondary"
                            >
                              Qty
                            </label>
                            <input
                              id={`${item.key}-qty`}
                              type="text"
                              inputMode="decimal"
                              value={item.qty}
                              onChange={(event) => handleChangeQty(item.key, event.target.value)}
                              disabled={submitting}
                              className="field-input tabular text-right text-sm"
                            />
                          </div>

                          <div className="flex flex-col gap-1">
                            <label
                              htmlFor={`${item.key}-cost`}
                              className="text-xs font-medium text-secondary"
                            >
                              Harga Modal (Rp)
                            </label>
                            <input
                              id={`${item.key}-cost`}
                              type="text"
                              inputMode="decimal"
                              value={item.unitCost}
                              onChange={(event) =>
                                handleChangeUnitCost(item.key, event.target.value)
                              }
                              disabled={submitting}
                              className="field-input tabular text-right text-sm"
                            />
                          </div>
                        </div>

                        <div className="flex items-center justify-between border-t border-line-subtle pt-2 text-xs">
                          <span className="text-muted-foreground">Subtotal Nilai Stok</span>
                          <MoneyText value={lineSubtotal} size="md" className="font-medium" />
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            <div className="flex flex-col gap-1.5">
              <label htmlFor={noteInputId} className="text-sm font-medium text-primary">
                Catatan (opsional)
              </label>
              <input
                id={noteInputId}
                type="text"
                value={note}
                onChange={(event) => setNote(event.target.value)}
                disabled={submitting}
                placeholder="Misal: Saldo awal pembukaan konter"
                className="field-input"
              />
            </div>

            <div className="flex flex-col gap-2 rounded-md border border-line-subtle bg-surface-2 p-4">
              <p className="text-sm font-semibold text-primary">Pratinjau Neraca Saldo Awal</p>
              <div className="flex items-center justify-between gap-2 text-sm">
                <span className="text-secondary">Total Nilai Stok Awal</span>
                <MoneyText value={preview.stockTotalValue} size="md" />
              </div>
              <div className="flex items-center justify-between gap-2 text-sm">
                <span className="text-secondary">Total Aset (Kas + Piutang + Stok)</span>
                <MoneyText value={preview.totalAssets} size="md" className="font-semibold" />
              </div>
              <div className="flex items-center justify-between gap-2 text-sm">
                <span className="text-secondary">Modal Owner</span>
                <MoneyText value={preview.ownerEquity} size="md" className="font-semibold" />
              </div>
              <div className="mt-1 flex items-center justify-between gap-2 border-t border-line-default pt-2 text-sm">
                <span className="font-medium text-primary">Selisih Saldo Awal (Aset − Modal)</span>
                <MoneyText
                  value={preview.openingVariance}
                  size="lg"
                  className={`font-semibold ${varianceComparison === 0 ? "text-success-fg" : ""}`}
                />
              </div>
              {varianceComparison !== 0 ? (
                <p className="text-xs text-muted-foreground">
                  Selisih selain Rp0 akan dicatat ke akun penyeimbang saldo awal pada jurnal pembukuan.
                </p>
              ) : null}
            </div>

            {errorMessage !== null ? (
              <Banner tone="danger" title="Gagal menyimpan saldo awal">
                <p>{errorMessage}</p>
              </Banner>
            ) : null}

            <div className="flex flex-col-reverse gap-2 border-t border-line-subtle pt-4 sm:flex-row sm:justify-end">
              <button
                type="button"
                onClick={handleClose}
                disabled={submitting}
                className="btn-secondary"
              >
                Batal
              </button>
              <button type="submit" disabled={submitting} className="btn-primary">
                {submitting ? <Loader2 aria-hidden="true" size={16} className="animate-spin" /> : null}
                {submitting ? "Menyimpan..." : "Simpan & Posting Jurnal"}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}

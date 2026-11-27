"use client";

import { Check, Copy, Printer, Receipt, X } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";

import { formatDateTime } from "@/lib/format";
import { compareMoney, formatRupiah } from "@/lib/money";
import { buildPlainTextReceipt, formatQtyDisplay, paymentMethodLabel } from "@/lib/pos-math";
import type { PosReceiptData, ReceiptPaperWidth } from "@/lib/pos-types";

export interface PosReceiptPreviewProps {
  open: boolean;
  receipt: PosReceiptData | null;
  paperWidth: ReceiptPaperWidth;
  onPaperWidthChange: (width: ReceiptPaperWidth) => void;
  onClose: () => void;
  onNewSale?: () => void;
}

export function PosReceiptPreview({
  open,
  receipt,
  paperWidth,
  onPaperWidthChange,
  onClose,
  onNewSale,
}: PosReceiptPreviewProps) {
  const titleId = useId();
  const printBtnRef = useRef<HTMLButtonElement>(null);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (!open) return;
    printBtnRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open, onClose]);

  if (!open || receipt === null) return null;

  const formattedDate = formatDateTime(receipt.issuedAtIso) ?? receipt.issuedAtIso;
  const hasDiscount = compareMoney(receipt.discountTotal, "0") > 0;
  const hasRounding = compareMoney(receipt.roundingAdjustment, "0") !== 0;
  const hasOutstanding = compareMoney(receipt.outstanding, "0") > 0;

  const handleCopy = async () => {
    const plain = buildPlainTextReceipt(receipt, paperWidth);
    try {
      await navigator.clipboard.writeText(plain);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      setCopied(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4 print:static print:block print:bg-transparent print:p-0">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-0 shadow-e3 sm:rounded-lg print:max-h-none print:max-w-none print:overflow-visible print:rounded-none print:border-none print:bg-transparent print:shadow-none"
      >
        {/* Header kontrol (tidak dicetak) */}
        <div className="pos-no-print flex items-center justify-between gap-2 border-b border-line-subtle bg-surface-1 px-4 py-3">
          <div className="flex items-center gap-2">
            <Receipt aria-hidden="true" size={18} strokeWidth={1.75} className="text-brand" />
            <h2 id={titleId} className="text-lg font-semibold text-primary">
              Struk Thermal ({paperWidth})
            </h2>
          </div>

          <div className="flex items-center gap-2">
            <div role="group" aria-label="Pilih lebar kertas struk" className="flex rounded-sm border border-line-default bg-surface-2 p-0.5">
              {(["58mm", "80mm"] as const).map((widthOption) => (
                <button
                  key={widthOption}
                  type="button"
                  aria-pressed={paperWidth === widthOption}
                  onClick={() => onPaperWidthChange(widthOption)}
                  className={`min-h-9 rounded-xs px-2.5 font-mono text-xs font-medium ${
                    paperWidth === widthOption
                      ? "bg-surface-1 text-primary shadow-e1"
                      : "text-secondary hover:text-primary"
                  }`}
                >
                  {widthOption}
                </button>
              ))}
            </div>

            <button
              type="button"
              onClick={onClose}
              aria-label="Tutup pratinjau struk"
              className="flex min-h-11 min-w-11 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2"
            >
              <X aria-hidden="true" size={18} strokeWidth={1.75} />
            </button>
          </div>
        </div>

        {/* Area kertas struk yang ikut dicetak */}
        <div className="flex-1 overflow-y-auto p-4 print:overflow-visible print:p-0">
          <article
            data-paper-width={paperWidth}
            className={`pos-receipt-print-area mx-auto border border-line-default bg-surface-1 p-3 font-mono text-primary shadow-e1 ${
              paperWidth === "58mm"
                ? "w-full max-w-[58mm] text-[11px] leading-[1.35]"
                : "w-full max-w-[80mm] text-xs leading-[1.4]"
            }`}
          >
            {/* 1. Header toko */}
            <div className="border-b border-dashed border-line-strong pb-2 text-center">
              <p className="font-bold uppercase tracking-wide">{receipt.storeName}</p>
              {receipt.storeAddress.length > 0 ? <p>{receipt.storeAddress}</p> : null}
              {receipt.storePhone.length > 0 ? <p>{receipt.storePhone}</p> : null}
            </div>

            {/* 2. Judul + 10/11. Penanda status */}
            <div className="border-b border-dashed border-line-strong py-1.5 text-center">
              <p className="font-bold">{receipt.isVoided ? "DIBATALKAN" : "NOTA PENJUALAN"}</p>
              {receipt.copyNumber > 1 ? (
                <p className="text-[10px] font-semibold">SALINAN cetakan ke-{receipt.copyNumber}</p>
              ) : null}
              {receipt.isPreview ? (
                <p className="text-[10px]">PRATINJAU SEBELUM SIMPAN</p>
              ) : null}
            </div>

            {/* 3, 4, 5, 6. Metadata nota */}
            <dl className="flex flex-col gap-0.5 border-b border-dashed border-line-strong py-1.5">
              <div className="flex justify-between gap-2">
                <dt>Nota</dt>
                <dd className="tabular font-semibold">{receipt.docNo}</dd>
              </div>
              <div className="flex justify-between gap-2">
                <dt>Waktu</dt>
                <dd className="tabular text-right">{formattedDate}</dd>
              </div>
              <div className="flex justify-between gap-2">
                <dt>Kasir</dt>
                <dd className="truncate text-right">{receipt.cashierLabel}</dd>
              </div>
              {receipt.shiftCode !== null ? (
                <div className="flex justify-between gap-2">
                  <dt>Shift</dt>
                  <dd className="tabular truncate text-right">{receipt.shiftCode}</dd>
                </div>
              ) : null}
              {receipt.customerName !== null ? (
                <div className="flex justify-between gap-2">
                  <dt>Plg</dt>
                  <dd className="truncate text-right">{receipt.customerName}</dd>
                </div>
              ) : null}
            </dl>

            {/* 7. Baris barang (pola 2 baris untuk 58mm per §11.1) */}
            <ul className="flex flex-col gap-1.5 border-b border-dashed border-line-strong py-2">
              {receipt.lines.map((line, index) => (
                <li key={`${line.name}-${index}`} className="flex flex-col">
                  <span className={paperWidth === "58mm" ? "truncate font-medium" : "break-words font-medium"}>
                    {line.name}
                  </span>
                  <div className="tabular flex justify-between gap-2">
                    <span>
                      {formatQtyDisplay(line.qty)} x {formatRupiah(line.unitPrice)}
                    </span>
                    <span className="font-semibold">{formatRupiah(line.lineTotal)}</span>
                  </div>
                  {compareMoney(line.lineDiscount, "0") > 0 ? (
                    <div className="tabular flex justify-between gap-2 text-[10px]">
                      <span>Diskon item</span>
                      <span>-{formatRupiah(line.lineDiscount)}</span>
                    </div>
                  ) : null}
                </li>
              ))}
            </ul>

            {/* 8. Ringkasan pembayaran */}
            <dl className="flex flex-col gap-0.5 border-b border-dashed border-line-strong py-2">
              <div className="tabular flex justify-between gap-2">
                <dt>Subtotal</dt>
                <dd>{formatRupiah(receipt.subtotal)}</dd>
              </div>
              {hasDiscount ? (
                <div className="tabular flex justify-between gap-2">
                  <dt>Diskon</dt>
                  <dd>-{formatRupiah(receipt.discountTotal)}</dd>
                </div>
              ) : null}
              {hasRounding ? (
                <div className="tabular flex justify-between gap-2">
                  <dt>Pembulatan</dt>
                  <dd>{formatRupiah(receipt.roundingAdjustment)}</dd>
                </div>
              ) : null}
              <div className="tabular mt-0.5 flex justify-between gap-2 border-t border-dotted border-line-strong pt-1 font-bold">
                <dt>TOTAL</dt>
                <dd>{formatRupiah(receipt.total)}</dd>
              </div>
              <div className="tabular flex justify-between gap-2">
                <dt>Metode</dt>
                <dd>{paymentMethodLabel(receipt.method)}</dd>
              </div>
              <div className="tabular flex justify-between gap-2">
                <dt>Dibayar</dt>
                <dd>{formatRupiah(receipt.amountTendered)}</dd>
              </div>
              {receipt.method === "cash" ? (
                <div className="tabular flex justify-between gap-2 font-semibold">
                  <dt>Kembalian</dt>
                  <dd>{formatRupiah(receipt.change)}</dd>
                </div>
              ) : null}
            </dl>

            {/* 9. Blok piutang (wajib bila pembayaran sebagian) */}
            {hasOutstanding ? (
              <dl className="flex flex-col gap-0.5 border-b border-dashed border-line-strong py-2">
                <div className="tabular flex justify-between gap-2 font-bold">
                  <dt>Sisa Piutang</dt>
                  <dd>{formatRupiah(receipt.outstanding)}</dd>
                </div>
                {receipt.dueDate !== null ? (
                  <div className="tabular flex justify-between gap-2">
                    <dt>Jatuh Tempo</dt>
                    <dd>{receipt.dueDate}</dd>
                  </div>
                ) : null}
                {receipt.customerPreviousDebt !== null &&
                compareMoney(receipt.customerPreviousDebt, "0") > 0 ? (
                  <div className="tabular flex justify-between gap-2">
                    <dt>Utang Lama</dt>
                    <dd>{formatRupiah(receipt.customerPreviousDebt)}</dd>
                  </div>
                ) : null}
              </dl>
            ) : null}

            {/* 12. Footer */}
            <div className="pt-2 text-center text-[10px]">
              <p>Terima kasih telah berbelanja</p>
              <p>Simpan nota ini sebagai bukti sah</p>
            </div>
          </article>
        </div>

        {/* Footer aksi (tidak dicetak) */}
        <div className="pos-no-print flex flex-col gap-2 border-t border-line-subtle bg-surface-1 p-4 sm:flex-row">
          <button
            ref={printBtnRef}
            type="button"
            onClick={() => window.print()}
            className="btn-primary min-h-11 flex-1"
          >
            <Printer aria-hidden="true" size={16} strokeWidth={1.75} />
            <span>Cetak Struk</span>
          </button>

          <button type="button" onClick={handleCopy} className="btn-secondary min-h-11 flex-1">
            {copied ? (
              <>
                <Check aria-hidden="true" size={16} strokeWidth={1.75} className="text-success-fg" />
                <span>Tersalin</span>
              </>
            ) : (
              <>
                <Copy aria-hidden="true" size={16} strokeWidth={1.75} />
                <span>Salin Ringkasan</span>
              </>
            )}
          </button>

          {onNewSale !== undefined ? (
            <button type="button" onClick={onNewSale} className="btn-secondary min-h-11">
              Transaksi Baru
            </button>
          ) : null}
        </div>
      </div>
    </div>
  );
}

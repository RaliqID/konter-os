"use client";

import {
  CheckCircle2,
  Download,
  FileSpreadsheet,
  Loader2,
  TriangleAlert,
  Upload,
  X,
} from "lucide-react";
import { useEffect, useId, useRef, useState, type ChangeEvent, type FormEvent } from "react";

import { Banner } from "@/components/states/banner";
import { ensureCsrfCookie, readXsrfToken } from "@/lib/api";
import { parseImportResponse } from "@/lib/products-parsers";
import type { ImportMode, ImportResult } from "@/lib/products-types";

export interface ImportProductsDialogProps {
  open: boolean;
  onClose: () => void;
  onImported: () => void;
}

const IMPORT_ENDPOINT = "/api/v1/products/import";
const TEMPLATE_ENDPOINT = "/api/v1/products/import/template?format=csv";

function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  const kb = Math.round(bytes / 1024);
  if (kb < 1024) return `${kb} KB`;
  const mb = (bytes / (1024 * 1024)).toFixed(1);
  return `${mb} MB`;
}

async function readErrorMessageFromResponse(response: Response): Promise<string> {
  try {
    const text = await response.text();
    if (text.length === 0) return `Permintaan gagal dengan status ${response.status}.`;
    const parsed = JSON.parse(text) as { message?: unknown };
    if (typeof parsed.message === "string" && parsed.message.trim().length > 0) {
      return parsed.message;
    }
  } catch {
    // Abaikan error parsing dan gunakan fallback status
  }
  return `Permintaan gagal dengan status ${response.status}.`;
}

export function ImportProductsDialog({ open, onClose, onImported }: ImportProductsDialogProps) {
  const titleId = useId();
  const fileInputId = useId();
  const closeButtonRef = useRef<HTMLButtonElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const [mode, setMode] = useState<ImportMode>("upsert");
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [downloadingTemplate, setDownloadingTemplate] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [result, setResult] = useState<ImportResult | null>(null);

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

  if (!open) return null;

  const handleClose = () => {
    if (submitting) return;
    onClose();
  };

  const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0] ?? null;
    setSelectedFile(file);
    setErrorMessage(null);
    setResult(null);
  };

  const handleDownloadTemplate = async () => {
    setDownloadingTemplate(true);
    setErrorMessage(null);
    try {
      const response = await fetch(TEMPLATE_ENDPOINT, {
        method: "GET",
        credentials: "include",
      });
      if (!response.ok) {
        const message = await readErrorMessageFromResponse(response);
        setErrorMessage(message);
        return;
      }
      const blob = await response.blob();
      const objectUrl = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = objectUrl;
      anchor.download = "template-produk-konter-os.csv";
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(objectUrl);
    } catch {
      setErrorMessage("Gagal mengunduh template CSV. Periksa koneksi Anda.");
    } finally {
      setDownloadingTemplate(false);
    }
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (selectedFile === null) {
      setErrorMessage("Pilih berkas .csv atau .xlsx terlebih dahulu.");
      return;
    }

    const formData = new FormData();
    formData.append("file", selectedFile);
    formData.append("mode", mode);

    setSubmitting(true);
    setErrorMessage(null);
    setResult(null);

    try {
      await ensureCsrfCookie();
      const xsrfToken = readXsrfToken();
      const headers: Record<string, string> = { Accept: "application/json" };
      if (xsrfToken !== null) {
        headers["X-XSRF-TOKEN"] = xsrfToken;
      }

      const response = await fetch(IMPORT_ENDPOINT, {
        method: "POST",
        body: formData,
        headers,
        credentials: "include",
      });

      if (!response.ok) {
        const message = await readErrorMessageFromResponse(response);
        setErrorMessage(message);
        return;
      }

      const raw: unknown = await response.json();
      const parsed = parseImportResponse(raw);
      if (parsed === null) {
        setErrorMessage("Respons server import tidak valid.");
        return;
      }

      setResult(parsed);
      onImported();
    } catch {
      setErrorMessage("Tidak dapat mengirim berkas ke server. Periksa koneksi.");
    } finally {
      setSubmitting(false);
    }
  };

  const handleReset = () => {
    setSelectedFile(null);
    setResult(null);
    setErrorMessage(null);
    if (fileInputRef.current !== null) {
      fileInputRef.current.value = "";
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/45 p-0 sm:items-center sm:p-4">
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex max-h-[92dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-lg border border-line-subtle bg-surface-1 shadow-e3 sm:rounded-lg"
      >
        <div className="flex items-center justify-between gap-3 border-b border-line-subtle px-4 py-3 sm:px-6">
          <div className="flex min-w-0 items-center gap-2.5">
            <FileSpreadsheet aria-hidden="true" size={20} strokeWidth={1.75} className="shrink-0 text-brand" />
            <h2 id={titleId} className="truncate text-lg font-semibold text-primary">
              Import Produk (CSV / XLSX)
            </h2>
          </div>
          <button
            ref={closeButtonRef}
            type="button"
            onClick={handleClose}
            disabled={submitting}
            aria-label="Tutup dialog import produk"
            className="flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-sm border border-line-default bg-surface-1 text-secondary hover:bg-surface-2 disabled:opacity-55"
          >
            <X aria-hidden="true" size={18} strokeWidth={1.75} />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto p-4 sm:p-6">
          <div className="flex flex-col gap-3 rounded-md border border-line-subtle bg-surface-2 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0">
              <p className="text-sm font-medium text-primary">Template CSV UTF-8</p>
              <p className="mt-0.5 text-xs text-muted-foreground">
                Gunakan kolom standar (SKU, barcode, nama, kategori, jenis, harga jual, harga modal) agar impor berjalan mulus.
              </p>
            </div>
            <button
              type="button"
              onClick={handleDownloadTemplate}
              disabled={downloadingTemplate || submitting}
              className="btn-secondary shrink-0"
            >
              {downloadingTemplate ? (
                <Loader2 aria-hidden="true" size={16} className="animate-spin" />
              ) : (
                <Download aria-hidden="true" size={16} strokeWidth={1.75} />
              )}
              Unduh Template CSV
            </button>
          </div>

          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 text-sm font-medium text-primary">Mode Import</legend>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label
                className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 transition-colors ${
                  mode === "upsert"
                    ? "border-brand bg-surface-selected"
                    : "border-line-default bg-surface-1 hover:bg-surface-2"
                }`}
              >
                <input
                  type="radio"
                  name="import-mode"
                  value="upsert"
                  checked={mode === "upsert"}
                  onChange={() => setMode("upsert")}
                  disabled={submitting}
                  className="mt-1 accent-teal-700"
                />
                <span className="min-w-0">
                  <span className="block text-sm font-medium text-primary">Upsert Produk</span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">
                    Tambah produk baru dan perbarui data produk yang SKU-nya sudah ada.
                  </span>
                </span>
              </label>

              <label
                className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 transition-colors ${
                  mode === "cost_only"
                    ? "border-brand bg-surface-selected"
                    : "border-line-default bg-surface-1 hover:bg-surface-2"
                }`}
              >
                <input
                  type="radio"
                  name="import-mode"
                  value="cost_only"
                  checked={mode === "cost_only"}
                  onChange={() => setMode("cost_only")}
                  disabled={submitting}
                  className="mt-1 accent-teal-700"
                />
                <span className="min-w-0">
                  <span className="block text-sm font-medium text-primary">Update Harga Modal Saja</span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">
                    Hanya memperbarui harga modal untuk SKU yang sudah terdaftar.
                  </span>
                </span>
              </label>
            </div>
          </fieldset>

          <div className="flex flex-col gap-2">
            <label htmlFor={fileInputId} className="text-sm font-medium text-primary">
              Berkas Excel / CSV (.csv, .xlsx)
            </label>
            <input
              ref={fileInputRef}
              id={fileInputId}
              type="file"
              accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
              onChange={handleFileChange}
              disabled={submitting}
              className="block w-full cursor-pointer rounded-sm border border-line-default bg-surface-1 p-2 text-sm text-secondary file:mr-3 file:min-h-9 file:cursor-pointer file:rounded-xs file:border-0 file:bg-surface-2 file:px-3 file:text-sm file:font-medium file:text-primary hover:file:bg-surface-3"
            />
            {selectedFile !== null ? (
              <p className="text-xs text-muted-foreground">
                Dipilih: <span className="font-medium text-primary">{selectedFile.name}</span> (
                {formatFileSize(selectedFile.size)})
              </p>
            ) : null}
          </div>

          {errorMessage !== null ? (
            <Banner tone="danger" title="Import gagal">
              <p>{errorMessage}</p>
            </Banner>
          ) : null}

          {result !== null ? (
            <div className="flex flex-col gap-4 rounded-md border border-line-subtle bg-surface-2 p-4">
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2 text-sm font-semibold text-primary">
                  {result.summary.failed === 0 ? (
                    <CheckCircle2 aria-hidden="true" size={18} className="text-success-fg" />
                  ) : (
                    <TriangleAlert aria-hidden="true" size={18} className="text-warning-fg" />
                  )}
                  <span>Ringkasan Import</span>
                </div>
                <span className="tabular text-xs text-muted-foreground">{result.summary.durationMs} ms</span>
              </div>

              <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div className="rounded-sm border border-line-subtle bg-surface-1 p-3">
                  <span className="block text-xs text-muted-foreground">Total Baris</span>
                  <span className="tabular mt-1 block text-lg font-semibold text-primary">
                    {result.summary.total}
                  </span>
                </div>
                <div className="rounded-sm border border-line-subtle bg-surface-1 p-3">
                  <span className="block text-xs text-muted-foreground">Ditambahkan</span>
                  <span className="tabular mt-1 block text-lg font-semibold text-success-fg">
                    {result.summary.inserted}
                  </span>
                </div>
                <div className="rounded-sm border border-line-subtle bg-surface-1 p-3">
                  <span className="block text-xs text-muted-foreground">Diperbarui</span>
                  <span className="tabular mt-1 block text-lg font-semibold text-brand">
                    {result.summary.updated}
                  </span>
                </div>
                <div className="rounded-sm border border-line-subtle bg-surface-1 p-3">
                  <span className="block text-xs text-muted-foreground">Gagal</span>
                  <span
                    className={`tabular mt-1 block text-lg font-semibold ${
                      result.summary.failed > 0 ? "text-danger-fg" : "text-primary"
                    }`}
                  >
                    {result.summary.failed}
                  </span>
                </div>
              </div>

              {result.errors.length > 0 ? (
                <div className="flex flex-col gap-2">
                  <p className="text-sm font-medium text-danger-fg">
                    Detail Baris Bermasalah ({result.errors.length})
                  </p>
                  <div className="max-h-56 overflow-x-auto overflow-y-auto rounded-sm border border-line-subtle bg-surface-1">
                    <table className="w-full border-collapse text-left text-xs">
                      <thead className="border-b border-line-subtle bg-surface-2 text-muted-foreground">
                        <tr>
                          <th className="px-3 py-2 font-medium">Baris</th>
                          <th className="px-3 py-2 font-medium">SKU</th>
                          <th className="px-3 py-2 font-medium">Alasan</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-line-subtle">
                        {result.errors.map((err, idx) => (
                          <tr key={`${err.row}-${err.sku}-${idx}`}>
                            <td className="tabular px-3 py-2 font-medium text-primary">{err.row}</td>
                            <td className="px-3 py-2 font-mono text-secondary">{err.sku}</td>
                            <td className="px-3 py-2 text-danger-fg">{err.reason}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              ) : null}
            </div>
          ) : null}

          <div className="flex flex-col-reverse gap-2 border-t border-line-subtle pt-4 sm:flex-row sm:items-center sm:justify-between">
            <button
              type="button"
              onClick={handleReset}
              disabled={submitting}
              className="btn-secondary"
            >
              Bersihkan
            </button>
            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
              <button
                type="button"
                onClick={handleClose}
                disabled={submitting}
                className="btn-secondary"
              >
                Tutup
              </button>
              <button
                type="submit"
                disabled={submitting || selectedFile === null}
                className="btn-primary"
              >
                {submitting ? (
                  <Loader2 aria-hidden="true" size={16} className="animate-spin" />
                ) : (
                  <Upload aria-hidden="true" size={16} strokeWidth={1.75} />
                )}
                {submitting ? "Mengimpor..." : "Mulai Import"}
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  );
}

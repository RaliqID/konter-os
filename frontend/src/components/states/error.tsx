import { TriangleAlert } from "lucide-react";

export interface ErrorStateProps {
  title: string;
  message: string;
  onRetry?: () => void;
  retryLabel?: string;
  offline?: boolean;
}

/** Error selalu menampilkan ikon + teks + tombol coba lagi (§7, §9.3). */
export function Error({ title, message, onRetry, retryLabel = "Coba lagi", offline = false }: ErrorStateProps) {
  return (
    <div
      role="alert"
      className="flex flex-col items-start gap-3 rounded-md border border-red-700/30 bg-danger-bg p-6 text-left"
    >
      <span className="flex items-center gap-2 text-danger-fg">
        <TriangleAlert aria-hidden="true" size={20} strokeWidth={1.75} />
        <span className="text-lg font-medium">{title}</span>
      </span>
      <p className="max-w-prose text-sm text-secondary">{message}</p>
      {offline ? (
        <p className="text-sm text-muted-foreground">
          Aksi tulis dinonaktifkan selama koneksi putus. Setelah koneksi pulih, ulangi aksi secara manual.
        </p>
      ) : null}
      {onRetry !== undefined ? (
        <button type="button" onClick={onRetry} className="btn-secondary">
          <TriangleAlert aria-hidden="true" size={16} strokeWidth={1.75} />
          {retryLabel}
        </button>
      ) : null}
    </div>
  );
}

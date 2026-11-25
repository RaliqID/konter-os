import { formatDateTime } from "@/lib/format";
import { Banner } from "./banner";

export interface StaleBannerProps {
  syncedAt: string | null;
  offline: boolean;
  /** Alasan tertulis kenapa aksi tulis diblokir (SPEC §6.15 butir 4). */
  blockedAction?: string;
}

/**
 * State partial/stale (D-003): baca = cache, tulis tetap diblokir bila data basi.
 */
export function StaleBanner({ syncedAt, offline, blockedAction }: StaleBannerProps) {
  const label = formatDateTime(syncedAt);
  return (
    <Banner
      tone={offline ? "danger" : "warning"}
      title={offline ? "Koneksi terputus" : "Data mungkin belum terbaru"}
    >
      <p>
        {label === null
          ? "Waktu sinkron terakhir tidak diketahui."
          : `Data terakhir disinkron ${label}. Sebagian angka mungkin belum terbaru.`}
      </p>
      {blockedAction !== undefined ? (
        <p className="mt-1 font-medium">
          {blockedAction} dinonaktifkan sampai koneksi pulih. Setelah pulih, ulangi aksi manual.
        </p>
      ) : null}
    </Banner>
  );
}

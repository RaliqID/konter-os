import { formatRupiah } from "@/lib/money";

export interface MoneyTextProps {
  /** Nominal string dari API (D-006). `null` = nilai tidak tersedia. */
  value: string | null;
  size?: "md" | "lg" | "xl";
  className?: string;
}

const SIZE_CLASSES = {
  md: "text-base",
  lg: "text-lg",
  xl: "text-3xl",
} as const;

/**
 * Kolom uang rata kanan, tabular-nums, tanpa desimal (§10.6). Nilai yang tidak
 * ada tampil sebagai tanda pisah dengan `aria-label` eksplisit.
 */
export function MoneyText({ value, size = "md", className = "" }: MoneyTextProps) {
  if (value === null) {
    return (
      <span aria-label="tidak ada nilai" className={`tabular text-muted-foreground ${SIZE_CLASSES[size]} ${className}`}>
        —
      </span>
    );
  }

  const negative = value.trim().startsWith("-");
  return (
    <span className={`tabular ${negative ? "text-negative" : "text-primary"} ${SIZE_CLASSES[size]} ${className}`}>
      {formatRupiah(value)}
    </span>
  );
}

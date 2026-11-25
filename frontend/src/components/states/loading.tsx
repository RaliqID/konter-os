import { Skeleton, SkeletonCard } from "./skeleton";

export type LoadingVariant = "kpi-grid" | "table" | "list" | "pos" | "chart";

export interface LoadingProps {
  variant?: LoadingVariant;
  label: string;
  rows?: number;
}

/** Loading = skeleton berbentuk konten, bukan spinner berputar (§7.1, §6.4). */
export function Loading({ variant = "list", label, rows = 5 }: LoadingProps) {
  if (variant === "kpi-grid") {
    return (
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" role="status" aria-label={label}>
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className="rounded-md border border-line-subtle bg-surface-1 p-4 shadow-e1">
            <Skeleton variant="text" width="50%" className="mb-3" />
            <Skeleton variant="number" />
          </div>
        ))}
      </div>
    );
  }

  if (variant === "chart") {
    return (
      <div className="rounded-md border border-line-subtle bg-surface-1 p-4 shadow-e1" role="status" aria-label={label}>
        <Skeleton variant="heading" className="mb-4" />
        <Skeleton variant="block" className="h-48" />
      </div>
    );
  }

  if (variant === "table") {
    return (
      <div className="overflow-hidden rounded-md border border-line-subtle bg-surface-1 shadow-e1" role="status" aria-label={label}>
        <div className="flex items-center gap-4 border-b border-line-subtle bg-surface-2 px-4 py-3">
          <Skeleton variant="text" width="24%" />
          <Skeleton variant="text" width="18%" />
          <Skeleton variant="text" width="14%" />
        </div>
        {Array.from({ length: rows }, (_, index) => (
          <div key={index} className="flex items-center gap-4 border-b border-line-subtle px-4 py-3 last:border-b-0">
            <Skeleton variant="text" width="24%" />
            <Skeleton variant="text" width="18%" />
            <Skeleton variant="text" width="14%" />
          </div>
        ))}
      </div>
    );
  }

  if (variant === "pos") {
    return (
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_384px]" role="status" aria-label={label}>
        <SkeletonCard lines={5} label={label} />
        <SkeletonCard lines={4} label={label} />
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-3" role="status" aria-label={label}>
      {Array.from({ length: rows }, (_, index) => (
        <div key={index} className="rounded-md border border-line-subtle bg-surface-1 p-4 shadow-e1">
          <Skeleton variant="text" width="40%" className="mb-2" />
          <Skeleton variant="text" width="72%" />
        </div>
      ))}
    </div>
  );
}

import type { HTMLAttributes } from "react";

export type SkeletonVariant = "text" | "heading" | "number" | "block";

const VARIANT_CLASSES: Record<SkeletonVariant, string> = {
  text: "h-4 w-full",
  heading: "h-6 w-40",
  number: "h-8 w-28",
  block: "h-24 w-full",
};

export interface SkeletonProps extends HTMLAttributes<HTMLDivElement> {
  variant?: SkeletonVariant;
  width?: string;
}

/**
 * Skeleton mempertahankan tinggi tata letak supaya CLS nol dan tidak memakai
 * spinner tengah halaman (§7.1).
 */
export function Skeleton({ variant = "text", width, className = "", ...rest }: SkeletonProps) {
  return (
    <div
      aria-hidden="true"
      data-skeleton={variant}
      style={width === undefined ? undefined : { width }}
      className={`animate-pulse rounded-xs bg-surface-3 ${VARIANT_CLASSES[variant]} ${className}`}
      {...rest}
    />
  );
}

export interface SkeletonCardProps {
  lines?: number;
  label: string;
}

export function SkeletonCard({ lines = 3, label }: SkeletonCardProps) {
  return (
    <div className="rounded-md border border-line-subtle bg-surface-1 p-4 shadow-e1" role="status" aria-label={label}>
      <Skeleton variant="heading" className="mb-4" />
      <div className="flex flex-col gap-3">
        {Array.from({ length: lines }, (_, index) => (
          <Skeleton key={index} variant="text" width={index % 3 === 2 ? "60%" : "100%"} />
        ))}
      </div>
    </div>
  );
}

import { CircleCheck, TriangleAlert } from "lucide-react";
import type { ReactNode } from "react";

export type BannerTone = "info" | "warning" | "danger" | "success" | "neutral";

const TONE_CLASSES: Record<BannerTone, string> = {
  info: "border-blue-700/30 bg-info-bg text-info-fg",
  warning: "border-amber-700/30 bg-warning-bg text-warning-fg",
  danger: "border-red-700/30 bg-danger-bg text-danger-fg",
  success: "border-green-700/30 bg-success-bg text-success-fg",
  neutral: "border-line-subtle bg-surface-2 text-secondary",
};

const TONE_ICONS: Record<BannerTone, typeof CircleCheck> = {
  info: TriangleAlert,
  warning: TriangleAlert,
  danger: TriangleAlert,
  success: CircleCheck,
  neutral: TriangleAlert,
};

export interface BannerProps {
  tone: BannerTone;
  title: ReactNode;
  children?: ReactNode;
  action?: ReactNode;
}

/** Warna tidak pernah menjadi satu-satunya pembawa arti (§5.2, §10.3). */
export function Banner({ tone, title, children, action }: BannerProps) {
  const Icon = TONE_ICONS[tone];
  return (
    <div className={`flex flex-col gap-2 rounded-md border p-3 sm:flex-row sm:items-start sm:gap-3 ${TONE_CLASSES[tone]}`}>
      <Icon aria-hidden="true" size={18} strokeWidth={1.75} className="mt-0.5 shrink-0" />
      <div className="min-w-0 flex-1">
        <p className="text-sm font-medium">{title}</p>
        {children !== undefined ? <div className="mt-1 text-sm">{children}</div> : null}
      </div>
      {action !== undefined ? <div className="shrink-0">{action}</div> : null}
    </div>
  );
}

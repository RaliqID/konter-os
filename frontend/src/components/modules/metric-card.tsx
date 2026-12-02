import type { ReactNode } from "react";

export interface MetricCardProps {
  label: string;
  value: ReactNode;
  hint?: string;
  tone?: "default" | "warning" | "danger" | "success";
}

const HINT_TONES = {
  default: "text-muted-foreground",
  warning: "text-warning-fg",
  danger: "text-danger-fg",
  success: "text-success-fg",
} as const;

export function MetricCard({ label, value, hint, tone = "default" }: MetricCardProps) {
  return (
    <div className="card flex flex-col gap-2 p-4">
      <p className="text-2xs font-medium uppercase tracking-[0.06em] text-muted-foreground">{label}</p>
      <div className="text-3xl font-semibold text-primary">{value}</div>
      {hint !== undefined ? <p className={`text-2xs ${HINT_TONES[tone]}`}>{hint}</p> : null}
    </div>
  );
}

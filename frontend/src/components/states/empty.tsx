import { CircleCheck, Inbox, type LucideIcon } from "lucide-react";
import type { ReactNode } from "react";

/** Tiga state kosong yang wajib dibedakan (§6.4, temuan 10). */
export type EmptyVariant = "first-use" | "no-results" | "cleared";

export interface EmptyProps {
  variant: EmptyVariant;
  title: string;
  description: string;
  action?: ReactNode;
  secondaryAction?: ReactNode;
  icon?: LucideIcon;
}

const DEFAULT_ICONS: Record<EmptyVariant, LucideIcon> = {
  "first-use": Inbox,
  "no-results": Inbox,
  cleared: CircleCheck,
};

export function Empty({ variant, title, description, action, secondaryAction, icon }: EmptyProps) {
  const Icon = icon ?? DEFAULT_ICONS[variant];
  return (
    <div
      data-empty-variant={variant}
      className="flex flex-col items-start gap-3 rounded-md border border-line-subtle bg-surface-1 p-6 text-left shadow-e1"
    >
      <span className="flex size-10 items-center justify-center rounded-full bg-surface-2 text-secondary">
        <Icon aria-hidden="true" size={20} strokeWidth={1.75} />
      </span>
      <h3 className="text-lg font-medium text-primary">{title}</h3>
      <p className="max-w-prose text-sm text-muted-foreground">{description}</p>
      {action !== undefined || secondaryAction !== undefined ? (
        <div className="flex flex-wrap items-center gap-3 pt-1">
          {action}
          {secondaryAction}
        </div>
      ) : null}
    </div>
  );
}

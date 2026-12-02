"use client";

import { Loader2, PanelLeft, ShieldCheck, Store, X } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useRef, useState, type ReactNode } from "react";

import {
  MOBILE_PRIMARY_LIMIT,
  SETTINGS_ITEM,
  canAccess,
  findNavItem,
  isActiveRoute,
  navForRole,
  navGroupsForRole,
  type Role,
} from "@/lib/navigation";

import { LogoutButton } from "./logout-button";
import { useRole } from "./role-provider";

const DASHBOARD_HREF = "/dashboard";
const PUBLIC_ROUTES = new Set(["/", "/login", "/register"]);

const ROLE_LABELS: Record<Role, string> = {
  owner: "Owner",
  manager: "Manajer",
  kasir: "Kasir",
  staff: "Staf",
};

function NavLink({
  href,
  label,
  icon: Icon,
  onNavigate,
}: {
  href: string;
  label: string;
  icon: typeof ShieldCheck;
  onNavigate?: () => void;
}) {
  const pathname = usePathname();
  const active = isActiveRoute(pathname, href);
  return (
    <Link
      href={href}
      aria-current={active ? "page" : undefined}
      onClick={onNavigate}
      className="nav-link relative"
    >
      {active ? (
        <span aria-hidden="true" className="absolute inset-y-2 left-0 w-[3px] rounded-full bg-brand" />
      ) : null}
      <Icon aria-hidden="true" size={20} strokeWidth={1.75} />
      <span className="truncate">{label}</span>
    </Link>
  );
}

function AccountBadge() {
  const { user, tenantName, role } = useRole();
  const displayName = user?.name ?? "Pengguna";
  const displayEmail = user?.email ?? "";
  const displayTenant = tenantName ?? "KONTER OS";
  const roleLabel = ROLE_LABELS[role];

  return (
    <div className="rounded-md border border-line-subtle bg-surface-0 p-3">
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-medium text-primary">{displayName}</p>
          {displayEmail.length > 0 ? (
            <p className="truncate text-2xs text-muted-foreground">{displayEmail}</p>
          ) : null}
        </div>
        <span className="shrink-0 rounded-xs border border-line-subtle bg-surface-selected px-2 py-0.5 text-2xs font-medium text-brand">
          {roleLabel}
        </span>
      </div>
      <div className="mt-2 flex items-center gap-1.5 border-t border-line-subtle pt-2 text-2xs text-secondary">
        <Store aria-hidden="true" size={14} strokeWidth={1.75} className="shrink-0 text-muted-foreground" />
        <span className="truncate">{displayTenant}</span>
      </div>
    </div>
  );
}

function Sidebar() {
  const { role, tenantName } = useRole();
  const groups = navGroupsForRole(role);
  const summary = navForRole(role).find((item) => item.group === "utama");
  const settingsVisible = canAccess(SETTINGS_ITEM, role);

  return (
    <aside className="hidden w-60 shrink-0 border-r border-line-subtle bg-surface-1 lg:flex lg:flex-col">
      <div className="flex items-center gap-2 border-b border-line-subtle px-4 py-4">
        <ShieldCheck aria-hidden="true" size={20} strokeWidth={1.75} className="shrink-0 text-brand" />
        <div className="min-w-0 flex-1">
          <span className="block font-condensed text-md font-semibold tracking-[-0.01em] text-primary">
            KONTER OS
          </span>
          {tenantName !== null && tenantName.length > 0 ? (
            <span className="block truncate text-2xs text-muted-foreground">{tenantName}</span>
          ) : null}
        </div>
      </div>

      <nav aria-label="Navigasi utama" className="flex-1 overflow-y-auto px-3 py-4">
        {summary !== undefined ? (
          <ul className="mb-4 flex flex-col gap-1">
            <li>
              <NavLink href={summary.href} label={summary.label} icon={summary.icon} />
            </li>
          </ul>
        ) : null}
        {groups.map((group) => (
          <div key={group.id} className="mb-4 last:mb-0">
            <p className="px-3 pb-1 text-2xs font-medium uppercase tracking-[0.06em] text-muted-foreground">{group.label}</p>
            <ul className="flex flex-col gap-1">
              {group.items.map((item) => (
                <li key={item.href}>
                  <NavLink href={item.href} label={item.label} icon={item.icon} />
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>

      <div aria-label="Area akun" className="flex shrink-0 flex-col gap-3 border-t border-line-subtle px-3 py-4">
        {settingsVisible ? <NavLink href={SETTINGS_ITEM.href} label={SETTINGS_ITEM.label} icon={SETTINGS_ITEM.icon} /> : null}
        <AccountBadge />
        <LogoutButton />
      </div>
    </aside>
  );
}

function MobileNav() {
  const { role } = useRole();
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const visibleItems = navForRole(role);
  const primary = visibleItems.slice(0, Math.max(1, MOBILE_PRIMARY_LIMIT - 1));
  const settingsVisible = canAccess(SETTINGS_ITEM, role);

  useEffect(() => {
    if (!open) return;
    panelRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setOpen(false);
        triggerRef.current?.focus();
      }
    };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open]);

  const closeAndRestore = () => {
    setOpen(false);
    triggerRef.current?.focus();
  };

  return (
    <>
      {open ? (
        <div className="fixed inset-0 z-50 lg:hidden">
          <div className="absolute inset-0 bg-ink-900/40" onClick={closeAndRestore} aria-hidden="true" />
          <div
            ref={panelRef}
            role="dialog"
            aria-modal="true"
            aria-label="Semua menu"
            tabIndex={-1}
            className="absolute inset-x-0 bottom-0 max-h-[85dvh] overflow-y-auto rounded-t-lg border-t border-line-subtle bg-surface-1 p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-e3"
          >
            <div className="mb-3 flex items-center justify-between">
              <p className="font-condensed text-lg font-semibold text-primary">Semua menu</p>
              <button type="button" onClick={closeAndRestore} className="btn-secondary" aria-label="Tutup menu">
                <X aria-hidden="true" size={18} strokeWidth={1.75} />
              </button>
            </div>
            <nav aria-label="Navigasi lengkap" className="flex flex-col gap-1">
              {visibleItems.map((item) => (
                <NavLink key={item.href} href={item.href} label={item.label} icon={item.icon} onNavigate={closeAndRestore} />
              ))}
              {settingsVisible ? (
                <NavLink href={SETTINGS_ITEM.href} label={SETTINGS_ITEM.label} icon={SETTINGS_ITEM.icon} onNavigate={closeAndRestore} />
              ) : null}
            </nav>
            <div className="mt-4 border-t border-line-subtle pt-4">
              <AccountBadge />
            </div>
            <div className="mt-4 border-t border-line-subtle pt-4">
              <LogoutButton />
            </div>
          </div>
        </div>
      ) : null}

      <nav
        aria-label="Navigasi bawah"
        className="fixed inset-x-0 bottom-0 z-40 border-t border-line-subtle bg-surface-1 pb-[env(safe-area-inset-bottom)] lg:hidden"
      >
        <ul className="flex items-stretch">
          {primary.map((item) => {
            const Icon = item.icon;
            const active = isActiveRoute(pathname, item.href);
            return (
              <li key={item.href} className="min-w-0 flex-1">
                <Link
                  href={item.href}
                  aria-current={active ? "page" : undefined}
                  className={`flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-2 text-2xs ${
                    active ? "text-brand" : "text-secondary"
                  }`}
                >
                  <Icon aria-hidden="true" size={20} strokeWidth={1.75} />
                  <span className="w-full truncate text-center">{item.label}</span>
                </Link>
              </li>
            );
          })}
          <li className="min-w-0 flex-1">
            <button
              ref={triggerRef}
              type="button"
              onClick={() => setOpen(true)}
              aria-expanded={open}
              aria-haspopup="dialog"
              className="flex min-h-14 w-full flex-col items-center justify-center gap-1 px-1 py-2 text-2xs text-secondary"
            >
              <PanelLeft aria-hidden="true" size={20} strokeWidth={1.75} />
              <span>Menu</span>
            </button>
          </li>
        </ul>
      </nav>
    </>
  );
}

function TopBar() {
  const pathname = usePathname();
  const { tenantName } = useRole();
  const item = findNavItem(pathname);
  const title = item?.label ?? "KONTER OS";

  return (
    <header className="sticky top-0 z-30 flex min-h-14 items-center justify-between gap-3 border-b border-line-subtle bg-surface-1 px-4 lg:px-6">
      <Link href={DASHBOARD_HREF} className="flex min-w-0 items-center gap-2 lg:hidden">
        <ShieldCheck aria-hidden="true" size={20} strokeWidth={1.75} className="shrink-0 text-brand" />
        <span className="truncate font-condensed text-base font-semibold text-primary">{title}</span>
      </Link>
      <p className="hidden text-sm text-muted-foreground lg:block">Kasir, stok, dan kas dalam satu tempat</p>
      {tenantName !== null && tenantName.length > 0 ? (
        <div className="flex min-w-0 items-center gap-1.5 rounded-xs border border-line-subtle bg-surface-0 px-2.5 py-1 text-xs font-medium text-secondary">
          <Store aria-hidden="true" size={14} strokeWidth={1.75} className="shrink-0 text-brand" />
          <span className="max-w-40 truncate sm:max-w-64">{tenantName}</span>
        </div>
      ) : null}
    </header>
  );
}

function ProtectedShell({ children }: { children: ReactNode }) {
  const router = useRouter();
  const { authStatus } = useRole();

  useEffect(() => {
    if (authStatus === "unauthenticated") {
      router.replace("/login");
    }
  }, [authStatus, router]);

  if (authStatus === "loading") {
    return (
      <div className="flex min-h-dvh items-center justify-center bg-surface-0 px-4">
        <div className="card flex items-center gap-3 px-5 py-4">
          <Loader2 aria-hidden="true" size={18} strokeWidth={1.75} className="animate-spin text-brand" />
          <span className="text-sm font-medium text-secondary">Memverifikasi sesi...</span>
        </div>
      </div>
    );
  }

  if (authStatus === "unauthenticated") {
    return (
      <div className="flex min-h-dvh items-center justify-center bg-surface-0 px-4">
        <div className="card flex items-center gap-3 px-5 py-4">
          <Loader2 aria-hidden="true" size={18} strokeWidth={1.75} className="animate-spin text-brand" />
          <span className="text-sm font-medium text-secondary">Mengalihkan ke halaman masuk...</span>
        </div>
      </div>
    );
  }

  return (
    <>
      <a href="#konten" className="skip-link">
        Lompat ke konten
      </a>
      <div className="flex min-h-dvh bg-surface-0">
        <Sidebar />
        <div className="flex min-w-0 flex-1 flex-col">
          <TopBar />
          <main id="konten" className="mx-auto w-full max-w-[1320px] flex-1 px-4 pt-6 pb-24 lg:px-6 lg:pb-10">
            {children}
          </main>
        </div>
      </div>
      <MobileNav />
    </>
  );
}

export function AppShell({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const isPublicRoute = PUBLIC_ROUTES.has(pathname);

  if (isPublicRoute) {
    return <>{children}</>;
  }

  return <ProtectedShell>{children}</ProtectedShell>;
}

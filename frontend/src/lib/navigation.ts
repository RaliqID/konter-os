import {
  ChartNoAxesColumn,
  FileChartColumn,
  Package,
  Receipt,
  ScanBarcode,
  Settings,
  Users,
  Wallet,
  type LucideIcon,
} from "lucide-react";

export type Role = "owner" | "manager" | "kasir" | "staff";

export const ROLES: readonly Role[] = ["owner", "manager", "kasir", "staff"];

export function isRole(value: string): value is Role {
  return (ROLES as readonly string[]).includes(value);
}

export type NavGroupId = "utama" | "operasional" | "katalog" | "bisnis";

export interface NavItem {
  href: string;
  /** Label ini wajib sama persis dengan `<h1>` halaman yang dibukanya (§3.3). */
  label: string;
  icon: LucideIcon;
  group: NavGroupId;
  roles: readonly Role[];
}

const ALL_ROLES: readonly Role[] = ["owner", "manager", "kasir", "staff"];
const MANAGEMENT: readonly Role[] = ["owner", "manager"];

/**
 * IA final D-014 (7 item utama). Sidebar kasir hanya menampilkan 4 item teratas;
 * menu lain tidak dirender, bukan disabled (§3.2 aturan mengikat).
 */
export const NAV_ITEMS: readonly NavItem[] = [
  { href: "/dashboard", label: "Ringkasan", icon: ChartNoAxesColumn, group: "utama", roles: ["owner", "manager", "kasir", "staff"] },
  { href: "/pos", label: "Kasir", icon: ScanBarcode, group: "operasional", roles: ["owner", "manager", "kasir"] },
  { href: "/transactions", label: "Transaksi", icon: Receipt, group: "operasional", roles: ["owner", "manager", "kasir", "staff"] },
  { href: "/products", label: "Produk & Stok", icon: Package, group: "katalog", roles: ALL_ROLES },
  { href: "/customers", label: "Pelanggan", icon: Users, group: "katalog", roles: MANAGEMENT },
  { href: "/finance", label: "Keuangan", icon: Wallet, group: "bisnis", roles: MANAGEMENT },
  { href: "/reports", label: "Laporan", icon: FileChartColumn, group: "bisnis", roles: MANAGEMENT },
];

/** Pengaturan = utility di area akun, bukan item navigasi utama (§3.2). */
export const SETTINGS_ITEM: NavItem = {
  href: "/settings",
  label: "Pengaturan",
  icon: Settings,
  group: "utama",
  roles: MANAGEMENT,
};

export interface NavGroup {
  id: NavGroupId;
  label: string;
  items: NavItem[];
}

export const NAV_GROUP_LABELS: Record<NavGroupId, string> = {
  utama: "Ringkasan",
  operasional: "Operasional",
  katalog: "Katalog",
  bisnis: "Bisnis",
};

/** Batas item pada bottom nav mobile (§8.1: bottom nav 5 item). */
export const MOBILE_PRIMARY_LIMIT = 5;

export function canAccess(item: NavItem, role: Role): boolean {
  return item.roles.includes(role);
}

export function navForRole(role: Role): NavItem[] {
  return NAV_ITEMS.filter((item) => canAccess(item, role));
}

export function navGroupsForRole(role: Role): NavGroup[] {
  const visible = navForRole(role);
  const order: NavGroupId[] = ["operasional", "katalog", "bisnis"];
  return order
    .map((id) => ({ id, label: NAV_GROUP_LABELS[id], items: visible.filter((item) => item.group === id) }))
    .filter((group) => group.items.length > 0);
}

export function primaryNavForRole(role: Role): NavItem[] {
  return navForRole(role).slice(0, MOBILE_PRIMARY_LIMIT);
}

export function isActiveRoute(pathname: string, href: string): boolean {
  return pathname === href || pathname.startsWith(`${href}/`);
}

export function findNavItem(href: string): NavItem | undefined {
  if (href === SETTINGS_ITEM.href) return SETTINGS_ITEM;
  return NAV_ITEMS.find((item) => item.href === href);
}

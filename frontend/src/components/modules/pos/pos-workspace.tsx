"use client";

import {
  Banknote,
  Keyboard,
  Printer,
  RefreshCw,
  RotateCcw,
  ShieldAlert,
  Wallet,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent as ReactKeyboardEvent } from "react";

import { apiErrorMessage, apiGet, apiPost, isApiError } from "@/lib/api";
import { compareMoney, formatRupiah, subtractMoney, sumMoney } from "@/lib/money";
import {
  addDaysToBusinessDate,
  computeCartTotals,
  computeCashSettlement,
  computeLineAmounts,
  sanitizeNumericDigits,
  toMoneyScale,
} from "@/lib/pos-math";
import {
  parseCatalogResponse,
  parseCustomersWithReceivables,
  parseSaleResponse,
  parseShiftResponse,
} from "@/lib/pos-parsers";
import type {
  PaymentMethod,
  PaymentMode,
  PosCartItem,
  PosCustomer,
  PosParkedCart,
  PosProduct,
  PosReceiptData,
  PosSaleRequestPayload,
  PosSaleResult,
  PosShiftInfo,
  ReceiptPaperWidth,
} from "@/lib/pos-types";
import { useResource } from "@/lib/use-resource";

import { useRole } from "@/components/shell/role-provider";
import { Banner } from "@/components/states/banner";

import { PosCartPanel } from "./pos-cart-panel";
import { PosCatalogPanel } from "./pos-catalog-panel";
import { PosCustomerDialog } from "./pos-customer-dialog";
import {
  ConfirmClearCartDialog,
  OpenShiftDialog,
  ParkedCartsDialog,
  ShortcutHelpDialog,
} from "./pos-dialogs";
import { PosPaymentModal } from "./pos-payment-modal";
import { PosReceiptPreview } from "./pos-receipt-preview";

const CATALOG_ENDPOINT = "/api/v1/products";
const CUSTOMERS_ENDPOINT = "/api/v1/customers";
const RECEIVABLES_ENDPOINT = "/api/v1/receivables";
const SHIFT_CURRENT_ENDPOINT = "/api/v1/shifts/current";
const SHIFT_OPEN_ENDPOINT = "/api/v1/shifts";
const SALES_ENDPOINT = "/api/v1/sales";

const STORE_PROFILE = {
  name: "KONTER OS",
  address: "Operasional Konter HP",
  phone: "",
} as const;

function createIdempotencyKey(): string {
  if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
    return crypto.randomUUID();
  }
  const rand = Math.random().toString(36).slice(2, 12);
  return `pos-${Date.now().toString(36)}-${rand}`;
}

function isEditableElement(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false;
  const tag = target.tagName;
  return tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || target.isContentEditable;
}

function extractApiErrorDetail(error: unknown): string {
  if (isApiError(error) && error.details !== null && typeof error.details === "object") {
    const record = error.details as Record<string, unknown>;
    for (const value of Object.values(record)) {
      if (Array.isArray(value) && typeof value[0] === "string" && value[0].length > 0) {
        return value[0];
      }
    }
  }
  return apiErrorMessage(error);
}

/**
 * Pesan untuk kegagalan `POST /shifts`. Server mengirim `message` bahasa manusia
 * pada 409/422; status lain (mis. 500) bisa memuat SQL/stack mentah sehingga
 * WAJIB diganti pesan generik agar isi error tidak pernah bocor ke UI.
 */
function shiftOpenErrorMessage(error: unknown): string {
  if (isApiError(error) && (error.status === 409 || error.status === 422 || error.status === 403)) {
    const message = error.message.trim();
    if (message.length > 0) return message;
  }
  return "Gagal membuka shift. Coba lagi.";
}

interface UndoSnapshot {
  readonly item: PosCartItem;
  readonly index: number;
}

export function PosWorkspace() {
  const { role } = useRole();
  const canSell = role === "owner" || role === "manager" || role === "kasir";

  const searchInputRef = useRef<HTMLInputElement>(null);
  const focusHome = useCallback(() => {
    requestAnimationFrame(() => {
      searchInputRef.current?.focus();
    });
  }, []);

  // Data dari backend
  const catalogResource = useResource<PosProduct[]>(CATALOG_ENDPOINT, async (signal) => {
    const raw = await apiGet<unknown>(CATALOG_ENDPOINT, { signal });
    return parseCatalogResponse(raw);
  });

  const customerResource = useResource<PosCustomer[]>(
    `${CUSTOMERS_ENDPOINT}+${RECEIVABLES_ENDPOINT}`,
    async (signal) => {
      const [customersResult, receivablesResult] = await Promise.allSettled([
        apiGet<unknown>(CUSTOMERS_ENDPOINT, { signal }),
        apiGet<unknown>(RECEIVABLES_ENDPOINT, { signal }),
      ]);
      if (customersResult.status === "rejected" && receivablesResult.status === "rejected") {
        throw customersResult.reason;
      }
      const customersRaw = customersResult.status === "fulfilled" ? customersResult.value : [];
      const receivablesRaw = receivablesResult.status === "fulfilled" ? receivablesResult.value : [];
      return parseCustomersWithReceivables(customersRaw, receivablesRaw);
    },
  );

  const shiftResource = useResource<PosShiftInfo | null>(SHIFT_CURRENT_ENDPOINT, async (signal) => {
    const raw = await apiGet<unknown>(SHIFT_CURRENT_ENDPOINT, { signal });
    return parseShiftResponse(raw);
  });

  const catalog = useMemo(() => catalogResource.data ?? [], [catalogResource.data]);
  const customers = useMemo(() => customerResource.data ?? [], [customerResource.data]);
  const activeShift = shiftResource.data ?? null;
  const shiftKnownClosed = shiftResource.phase === "success" && activeShift === null;
  // Tiga keadaan laci (kontrak GET /shifts/current):
  //   null            -> belum ada shift terbuka (boleh dibuka)
  //   is_mine = true  -> shift milik pengguna (operasi normal)
  //   is_mine = false -> laci dipakai shift petugas lain (jual dinonaktifkan)
  const shiftForeign = activeShift !== null && !activeShift.isMine;
  const shiftForeignName = activeShift?.openedBy?.name ?? "petugas lain";
  const sellBlocked = shiftKnownClosed || shiftForeign;
  const sellBlockedReason = shiftForeign
    ? `Laci dipakai shift oleh ${shiftForeignName}.`
    : shiftKnownClosed
      ? "Shift kasir belum dibuka."
      : null;

  // State UI pencarian & keranjang
  const [searchQuery, setSearchQuery] = useState("");
  const [selectedCategory, setSelectedCategory] = useState("ALL");
  const [highlightedIndex, setHighlightedIndex] = useState(0);

  const [cartItems, setCartItems] = useState<PosCartItem[]>([]);
  const [activeCartRowIndex, setActiveCartRowIndex] = useState(0);
  const [selectedCustomer, setSelectedCustomer] = useState<PosCustomer | null>(null);
  const [parkedCarts, setParkedCarts] = useState<PosParkedCart[]>([]);
  const [undoSnapshot, setUndoSnapshot] = useState<UndoSnapshot | null>(null);
  const [announcement, setAnnouncement] = useState("");

  // State pembayaran & idempotency key per transaksi
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [paymentMode, setPaymentMode] = useState<PaymentMode>("full");
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>("cash");
  const [cashReceivedDigits, setCashReceivedDigits] = useState("0");
  const [paymentReference, setPaymentReference] = useState("");
  const [idempotencyKey, setIdempotencyKey] = useState<string>("");
  const [fallbackBusinessDate, setFallbackBusinessDate] = useState<string>("");
  const [submittingSale, setSubmittingSale] = useState(false);
  const [saleError, setSaleError] = useState<string | null>(null);

  // State dialog & struk
  const [customerDialogOpen, setCustomerDialogOpen] = useState(false);
  const [helpDialogOpen, setHelpDialogOpen] = useState(false);
  const [parkedDialogOpen, setParkedDialogOpen] = useState(false);
  const [clearDialogOpen, setClearDialogOpen] = useState(false);
  const [openShiftDialogOpen, setOpenShiftDialogOpen] = useState(false);
  const [openingShift, setOpeningShift] = useState(false);
  const [openShiftError, setOpenShiftError] = useState<string | null>(null);

  const [receiptOpen, setReceiptOpen] = useState(false);
  const [paperWidth, setPaperWidth] = useState<ReceiptPaperWidth>("58mm");
  const [lastCompletedSale, setLastCompletedSale] = useState<PosSaleResult | null>(null);
  const [lastCompletedReceipt, setLastCompletedReceipt] = useState<PosReceiptData | null>(null);

  const totals = useMemo(() => computeCartTotals(cartItems), [cartItems]);

  const categories = useMemo(() => {
    const set = new Set<string>(["ALL"]);
    for (const product of catalog) {
      if (product.categoryName !== null) {
        set.add(product.categoryName);
      }
    }
    return Array.from(set);
  }, [catalog]);

  const filteredProducts = useMemo(() => {
    const query = searchQuery.trim().toLowerCase();
    return catalog.filter((product) => {
      if (selectedCategory !== "ALL" && product.categoryName !== selectedCategory) {
        return false;
      }
      if (query.length === 0) return true;
      return (
        product.name.toLowerCase().includes(query) ||
        product.sku.toLowerCase().includes(query) ||
        (product.barcode !== null && product.barcode.toLowerCase().includes(query))
      );
    });
  }, [catalog, searchQuery, selectedCategory]);

  const safeHighlightedIndex =
    filteredProducts.length === 0
      ? 0
      : Math.min(highlightedIndex, filteredProducts.length - 1);

  const regenerateIdempotency = useCallback(() => {
    setIdempotencyKey(createIdempotencyKey());
    setSaleError(null);
  }, []);

  // Auto-hide undo banner setelah 10 detik (§7.7 T0)
  useEffect(() => {
    if (undoSnapshot === null) return;
    const timer = setTimeout(() => setUndoSnapshot(null), 10000);
    return () => clearTimeout(timer);
  }, [undoSnapshot]);

  const addProductToCart = useCallback(
    (product: PosProduct) => {
      if (!canSell) return;
      if (
        product.kind === "goods" &&
        product.stockQty !== null &&
        compareMoney(product.stockQty, "0") <= 0
      ) {
        setAnnouncement(`Stok ${product.name} habis.`);
        return;
      }

      setCartItems((prev) => {
        const existingIdx = prev.findIndex((entry) => entry.product.id === product.id);
        if (existingIdx >= 0) {
          const existing = prev[existingIdx];
          const nextQty = sumMoney([existing.qty, "1"]);
          if (
            product.kind === "goods" &&
            product.stockQty !== null &&
            compareMoney(nextQty, product.stockQty) > 0
          ) {
            setAnnouncement(`Stok ${product.name} tidak mencukupi.`);
            return prev;
          }
          const copy = [...prev];
          copy[existingIdx] = { ...existing, qty: nextQty };
          setActiveCartRowIndex(existingIdx);
          return copy;
        }
        setActiveCartRowIndex(prev.length);
        return [...prev, { product, qty: "1", lineDiscount: "0.00" }];
      });

      setLastCompletedSale(null);
      regenerateIdempotency();
      setAnnouncement(`Ditambahkan ke keranjang: ${product.name}.`);
      focusHome();
    },
    [canSell, focusHome, regenerateIdempotency],
  );

  const adjustQty = useCallback(
    (productId: string, delta: number) => {
      setCartItems((prev) => {
        const idx = prev.findIndex((entry) => entry.product.id === productId);
        if (idx < 0) return prev;
        const target = prev[idx];
        const nextQty = delta > 0 ? sumMoney([target.qty, "1"]) : subtractMoney(target.qty, "1");
        if (compareMoney(nextQty, "0") <= 0) {
          setUndoSnapshot({ item: target, index: idx });
          const next = prev.filter((entry) => entry.product.id !== productId);
          setActiveCartRowIndex(Math.max(0, Math.min(idx, next.length - 1)));
          return next;
        }
        if (
          delta > 0 &&
          target.product.kind === "goods" &&
          target.product.stockQty !== null &&
          compareMoney(nextQty, target.product.stockQty) > 0
        ) {
          setAnnouncement(`Maksimal stok ${target.product.name} tercapai.`);
          return prev;
        }
        const copy = [...prev];
        copy[idx] = { ...target, qty: nextQty };
        return copy;
      });
      regenerateIdempotency();
      focusHome();
    },
    [focusHome, regenerateIdempotency],
  );

  const changeLineDiscount = useCallback(
    (productId: string, digits: string) => {
      setCartItems((prev) =>
        prev.map((entry) => {
          if (entry.product.id !== productId) return entry;
          const nextDiscount = toMoneyScale(digits);
          const gross = computeLineAmounts(entry.product.sellPrice, entry.qty, "0.00").gross;
          const clamped =
            compareMoney(nextDiscount, gross) > 0 ? gross : nextDiscount;
          return { ...entry, lineDiscount: clamped };
        }),
      );
      regenerateIdempotency();
    },
    [regenerateIdempotency],
  );

  const removeItem = useCallback(
    (productId: string) => {
      setCartItems((prev) => {
        const idx = prev.findIndex((entry) => entry.product.id === productId);
        if (idx < 0) return prev;
        setUndoSnapshot({ item: prev[idx], index: idx });
        const next = prev.filter((entry) => entry.product.id !== productId);
        setActiveCartRowIndex(Math.max(0, Math.min(idx, next.length - 1)));
        setAnnouncement(`Dihapus: ${prev[idx].product.name}.`);
        return next;
      });
      regenerateIdempotency();
      focusHome();
    },
    [focusHome, regenerateIdempotency],
  );

  const handleUndoRemove = useCallback(() => {
    if (undoSnapshot === null) return;
    setCartItems((prev) => {
      const exists = prev.some((entry) => entry.product.id === undoSnapshot.item.product.id);
      if (exists) return prev;
      const copy = [...prev];
      const targetIndex = Math.min(undoSnapshot.index, copy.length);
      copy.splice(targetIndex, 0, undoSnapshot.item);
      return copy;
    });
    setUndoSnapshot(null);
    regenerateIdempotency();
    focusHome();
  }, [undoSnapshot, focusHome, regenerateIdempotency]);

  const handleSearchKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>) => {
    if (event.key === "ArrowDown") {
      event.preventDefault();
      if (filteredProducts.length > 0) {
        setHighlightedIndex((prev) => (prev + 1) % filteredProducts.length);
      }
      return;
    }
    if (event.key === "ArrowUp") {
      event.preventDefault();
      if (filteredProducts.length > 0) {
        setHighlightedIndex((prev) => (prev - 1 + filteredProducts.length) % filteredProducts.length);
      }
      return;
    }
    if (event.key === "Enter") {
      event.preventDefault();
      const trimmed = searchQuery.trim().toLowerCase();
      if (trimmed.length === 0) return;

      const exactMatch = catalog.find(
        (product) =>
          product.sku.toLowerCase() === trimmed ||
          (product.barcode !== null && product.barcode.toLowerCase() === trimmed),
      );
      const chosen = exactMatch ?? filteredProducts[safeHighlightedIndex] ?? filteredProducts[0];
      if (chosen !== undefined) {
        addProductToCart(chosen);
        setSearchQuery("");
        setHighlightedIndex(0);
      } else {
        setAnnouncement(`Produk "${searchQuery.trim()}" tidak ditemukan.`);
      }
      return;
    }
    if (event.key === "Escape" && searchQuery.length > 0) {
      event.preventDefault();
      setSearchQuery("");
      setHighlightedIndex(0);
    }
  };

  const openPaymentModal = useCallback(
    (preferredMode: PaymentMode = "full") => {
      if (cartItems.length === 0 || !canSell || sellBlocked) return;
      setPaymentMode(preferredMode);
      if (preferredMode === "partial") {
        setPaymentMethod("cash");
        setCashReceivedDigits("0");
      } else {
        const roundedWhole = sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0");
        setCashReceivedDigits(roundedWhole);
      }
      setFallbackBusinessDate(new Date().toISOString().slice(0, 10));
      if (idempotencyKey.length === 0) {
        regenerateIdempotency();
      }
      setSaleError(null);
      setPaymentOpen(true);
    },
    [cartItems.length, canSell, sellBlocked, totals.roundedTotal, idempotencyKey, regenerateIdempotency],
  );

  const handlePaymentModeChange = useCallback(
    (nextMode: PaymentMode) => {
      setPaymentMode(nextMode);
      if (nextMode === "partial") {
        setPaymentMethod("cash");
        setCashReceivedDigits("0");
      } else {
        const roundedWhole = sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0");
        setCashReceivedDigits(roundedWhole);
      }
      regenerateIdempotency();
    },
    [totals.roundedTotal, regenerateIdempotency],
  );

  const handlePaymentMethodChange = useCallback(
    (nextMethod: PaymentMethod) => {
      setPaymentMethod(nextMethod);
      if (nextMethod === "cash") {
        const roundedWhole = sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0");
        setCashReceivedDigits(roundedWhole);
      }
      regenerateIdempotency();
    },
    [totals.roundedTotal, regenerateIdempotency],
  );

  const buildPreviewReceipt = useCallback((): PosReceiptData | null => {
    if (cartItems.length === 0) return null;
    const effectiveMethod: PaymentMethod = paymentMode === "partial" ? "cash" : paymentMethod;
    const settlement = computeCashSettlement({
      total: totals.total,
      roundedTotal: totals.roundedTotal,
      roundingAdjustment: totals.roundingAdjustment,
      method: effectiveMethod,
      mode: paymentMode,
      cashReceivedInput:
        paymentOpen || paymentMode === "partial"
          ? cashReceivedDigits
          : sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0"),
    });
    const bDate = activeShift?.businessDate ?? new Date().toISOString().slice(0, 10);
    return {
      storeName: STORE_PROFILE.name,
      storeAddress: STORE_PROFILE.address,
      storePhone: STORE_PROFILE.phone,
      docNo: "PRATINJAU",
      issuedAtIso: new Date().toISOString(),
      cashierLabel: role.toUpperCase(),
      shiftCode: activeShift !== null ? activeShift.id.slice(0, 8).toUpperCase() : null,
      customerName: selectedCustomer?.name ?? null,
      customerPreviousDebt: selectedCustomer?.openReceivableTotal ?? null,
      lines: cartItems.map((item) => {
        const line = computeLineAmounts(item.product.sellPrice, item.qty, item.lineDiscount);
        return {
          name: item.product.name,
          qty: item.qty,
          unitPrice: item.product.sellPrice,
          lineDiscount: line.discount,
          lineTotal: line.lineTotal,
        };
      }),
      subtotal: totals.subtotal,
      discountTotal: totals.discountTotal,
      roundingAdjustment: settlement.effectiveRounding,
      total: totals.total,
      method: effectiveMethod,
      amountTendered:
        effectiveMethod === "cash"
          ? toMoneyScale(
              paymentOpen || paymentMode === "partial"
                ? cashReceivedDigits
                : sanitizeNumericDigits(totals.roundedTotal.split(".")[0] ?? "0"),
            )
          : totals.total,
      amountPaid: settlement.amountPaid,
      change: settlement.change,
      outstanding: settlement.outstanding,
      dueDate: compareMoney(settlement.outstanding, "0") > 0 ? addDaysToBusinessDate(bDate, 14) : null,
      isPreview: true,
      copyNumber: 1,
      isVoided: false,
    };
  }, [
    cartItems,
    paymentMode,
    paymentMethod,
    totals,
    paymentOpen,
    cashReceivedDigits,
    activeShift,
    role,
    selectedCustomer,
  ]);

  const handleSubmitSale = useCallback(async () => {
    if (submittingSale || cartItems.length === 0 || sellBlocked) return;

    const effectiveMethod: PaymentMethod = paymentMode === "partial" ? "cash" : paymentMethod;
    if (paymentMode === "partial" && selectedCustomer === null) {
      setSaleError("Pembayaran sebagian butuh pelanggan. Tempel pelanggan sekarang (F3).");
      return;
    }

    const settlement = computeCashSettlement({
      total: totals.total,
      roundedTotal: totals.roundedTotal,
      roundingAdjustment: totals.roundingAdjustment,
      method: effectiveMethod,
      mode: paymentMode,
      cashReceivedInput: cashReceivedDigits,
    });
    if (!settlement.isValid) {
      setSaleError(settlement.errorMessage ?? "Periksa kembali nominal pembayaran.");
      return;
    }

    const cashReceivedPayload =
      effectiveMethod === "cash" ? toMoneyScale(cashReceivedDigits) : null;

    const payload: PosSaleRequestPayload = {
      items: cartItems.map((entry) => ({
        product_id: entry.product.id,
        qty: entry.qty,
        line_discount: entry.lineDiscount,
      })),
      payment: {
        method: effectiveMethod,
        cash_received: cashReceivedPayload,
        reference: effectiveMethod === "cash" || paymentReference.trim().length === 0 ? null : paymentReference.trim(),
      },
      customer_id: selectedCustomer?.id ?? null,
    };

    const activeKey = idempotencyKey.length > 0 ? idempotencyKey : createIdempotencyKey();
    if (idempotencyKey.length === 0) {
      setIdempotencyKey(activeKey);
    }

    setSubmittingSale(true);
    setSaleError(null);

    try {
      const raw = await apiPost<unknown>(SALES_ENDPOINT, payload, {
        headers: {
          "Idempotency-Key": activeKey,
        },
      });
      const parsedSale = parseSaleResponse(raw);
      if (parsedSale === null) {
        setSaleError("Respons server transaksi tidak lengkap.");
        setSubmittingSale(false);
        return;
      }

      const receiptSnapshot: PosReceiptData = {
        storeName: STORE_PROFILE.name,
        storeAddress: STORE_PROFILE.address,
        storePhone: STORE_PROFILE.phone,
        docNo: parsedSale.docNo,
        issuedAtIso: new Date().toISOString(),
        cashierLabel: role.toUpperCase(),
        shiftCode: activeShift !== null ? activeShift.id.slice(0, 8).toUpperCase() : null,
        customerName: selectedCustomer?.name ?? null,
        customerPreviousDebt: selectedCustomer?.openReceivableTotal ?? null,
        lines: cartItems.map((item) => {
          const line = computeLineAmounts(item.product.sellPrice, item.qty, item.lineDiscount);
          return {
            name: item.product.name,
            qty: item.qty,
            unitPrice: item.product.sellPrice,
            lineDiscount: line.discount,
            lineTotal: line.lineTotal,
          };
        }),
        subtotal: parsedSale.subtotal,
        discountTotal: parsedSale.discountTotal,
        roundingAdjustment: parsedSale.roundingAdjustment,
        total: parsedSale.total,
        method: effectiveMethod,
        amountTendered: cashReceivedPayload ?? parsedSale.amountPaid,
        amountPaid: parsedSale.amountPaid,
        change: parsedSale.change ?? "0.00",
        outstanding: parsedSale.outstanding,
        dueDate:
          compareMoney(parsedSale.outstanding, "0") > 0
            ? addDaysToBusinessDate(parsedSale.businessDate, 14)
            : null,
        isPreview: false,
        copyNumber: 1,
        isVoided: false,
      };

      setLastCompletedSale(parsedSale);
      setLastCompletedReceipt(receiptSnapshot);
      setCartItems([]);
      setSelectedCustomer(null);
      setPaymentReference("");
      setPaymentOpen(false);
      setIdempotencyKey(createIdempotencyKey());
      setAnnouncement(`Transaksi ${parsedSale.docNo} tersimpan.`);

      // Refresh stok & saldo piutang secara diam-diam di latar belakang
      catalogResource.reload();
      customerResource.reload();
      shiftResource.reload();
      focusHome();
    } catch (error) {
      // Idempotency-Key dipertahankan agar tombol Coba Lagi aman dari transaksi ganda (D-008).
      setSaleError(extractApiErrorDetail(error));
    } finally {
      setSubmittingSale(false);
    }
  }, [
    submittingSale,
    cartItems,
    sellBlocked,
    paymentMode,
    paymentMethod,
    selectedCustomer,
    totals,
    cashReceivedDigits,
    paymentReference,
    idempotencyKey,
    role,
    activeShift,
    catalogResource,
    customerResource,
    shiftResource,
    focusHome,
  ]);

  const handleParkCart = useCallback(() => {
    if (cartItems.length === 0) return;
    const parked: PosParkedCart = {
      id: createIdempotencyKey(),
      parkedAt: new Date().toISOString(),
      items: cartItems,
      customer: selectedCustomer,
    };
    setParkedCarts((prev) => [parked, ...prev]);
    setCartItems([]);
    setSelectedCustomer(null);
    regenerateIdempotency();
    setAnnouncement("Transaksi diparkir sementara.");
    focusHome();
  }, [cartItems, selectedCustomer, regenerateIdempotency, focusHome]);

  const handleRestoreParked = useCallback(
    (parkedId: string) => {
      const target = parkedCarts.find((item) => item.id === parkedId);
      if (target === undefined) return;
      setCartItems([...target.items]);
      setSelectedCustomer(target.customer);
      setParkedCarts((prev) => prev.filter((item) => item.id !== parkedId));
      setParkedDialogOpen(false);
      regenerateIdempotency();
      setAnnouncement("Transaksi diparkir dipulihkan ke keranjang.");
      focusHome();
    },
    [parkedCarts, regenerateIdempotency, focusHome],
  );

  const handleClearCartConfirm = useCallback(() => {
    setCartItems([]);
    setSelectedCustomer(null);
    setClearDialogOpen(false);
    regenerateIdempotency();
    setAnnouncement("Keranjang dikosongkan.");
    focusHome();
  }, [regenerateIdempotency, focusHome]);

  const requestOpenShift = useCallback(() => {
    setOpenShiftError(null);
    setOpenShiftDialogOpen(true);
  }, []);

  const handleOpenShiftSubmit = useCallback(
    async (openingFloatDigits: string) => {
      setOpeningShift(true);
      setOpenShiftError(null);
      try {
        await apiPost<unknown>(SHIFT_OPEN_ENDPOINT, {
          opening_float: toMoneyScale(openingFloatDigits),
        });
        setOpenShiftDialogOpen(false);
        shiftResource.reload();
        focusHome();
      } catch (error) {
        setOpenShiftError(shiftOpenErrorMessage(error));
      } finally {
        setOpeningShift(false);
      }
    },
    [shiftResource, focusHome],
  );

  const activeReceipt = useMemo(() => {
    if (cartItems.length > 0) return buildPreviewReceipt();
    return lastCompletedReceipt;
  }, [cartItems.length, buildPreviewReceipt, lastCompletedReceipt]);

  // Shortcut keyboard global POS (06-uiux-critique.md §4.3)
  useEffect(() => {
    const anyModalOpen =
      paymentOpen ||
      customerDialogOpen ||
      helpDialogOpen ||
      parkedDialogOpen ||
      clearDialogOpen ||
      openShiftDialogOpen ||
      receiptOpen;

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "F1") {
        event.preventDefault();
        setHelpDialogOpen((prev) => !prev);
        return;
      }
      if (event.key === "F2") {
        event.preventDefault();
        setPaymentOpen(false);
        setCustomerDialogOpen(false);
        setHelpDialogOpen(false);
        setParkedDialogOpen(false);
        setClearDialogOpen(false);
        setReceiptOpen(false);
        focusHome();
        return;
      }
      if (event.key === "/" && !anyModalOpen && !isEditableElement(event.target)) {
        event.preventDefault();
        focusHome();
        return;
      }
      if (event.key === "F3") {
        event.preventDefault();
        setCustomerDialogOpen(true);
        return;
      }
      if (event.key === "F5" && !anyModalOpen) {
        event.preventDefault();
        handleParkCart();
        return;
      }
      if (event.key === "F6") {
        event.preventDefault();
        setParkedDialogOpen(true);
        return;
      }
      if (event.key === "F7" && !anyModalOpen && cartItems.length > 0) {
        event.preventDefault();
        setClearDialogOpen(true);
        return;
      }
      if (event.key === "F8" && !paymentOpen && cartItems.length > 0) {
        event.preventDefault();
        openPaymentModal("full");
        return;
      }
      if (event.key === "F9" && !paymentOpen && cartItems.length > 0) {
        event.preventDefault();
        setPaymentMethod("cash");
        openPaymentModal("full");
        return;
      }
      if (event.key === "F10") {
        event.preventDefault();
        if (activeReceipt !== null) {
          setReceiptOpen(true);
        }
        return;
      }
      if (!anyModalOpen && !isEditableElement(event.target) && cartItems.length > 0) {
        const targetItem = cartItems[activeCartRowIndex];
        if (targetItem === undefined) return;
        if (event.key === "+" || event.key === "=") {
          event.preventDefault();
          adjustQty(targetItem.product.id, 1);
        } else if (event.key === "-") {
          event.preventDefault();
          adjustQty(targetItem.product.id, -1);
        }
      }
    };

    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [
    paymentOpen,
    customerDialogOpen,
    helpDialogOpen,
    parkedDialogOpen,
    clearDialogOpen,
    openShiftDialogOpen,
    receiptOpen,
    cartItems,
    activeCartRowIndex,
    activeReceipt,
    focusHome,
    handleParkCart,
    openPaymentModal,
    adjustQty,
  ]);

  return (
    <div className="min-w-0">
      <a href="#pos-keranjang" className="skip-link pos-no-print">
        Lompat ke keranjang
      </a>

      {/* Header ringkas POS */}
      <header className="pos-no-print mb-4 flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-2xl font-semibold tracking-[-0.02em] text-primary">Kasir</h1>
          <p className="text-sm text-muted-foreground">
            Scan barcode, keranjang presisi, pembayaran tunai/piutang, dan struk 58/80mm.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {activeShift !== null && activeShift.isMine ? (
            <span className="chip border-green-700/30 bg-success-bg text-success-fg">
              <Wallet aria-hidden="true" size={14} strokeWidth={1.75} />
              <span className="tabular">Shift aktif ({activeShift.businessDate})</span>
            </span>
          ) : shiftForeign ? (
            <span className="chip border-amber-700/40 bg-warning-bg text-warning-fg">
              <ShieldAlert aria-hidden="true" size={14} strokeWidth={1.75} />
              <span className="max-w-48 truncate">Laci dipakai {shiftForeignName}</span>
            </span>
          ) : shiftKnownClosed ? (
            <button
              type="button"
              onClick={requestOpenShift}
              className="btn-secondary min-h-10 border-amber-700/40 bg-warning-bg text-xs text-warning-fg"
            >
              <Wallet aria-hidden="true" size={14} strokeWidth={1.75} />
              <span>Buka Shift</span>
            </button>
          ) : null}

          <button
            type="button"
            disabled={activeReceipt === null}
            onClick={() => setReceiptOpen(true)}
            className="btn-secondary min-h-10 px-3 text-xs"
          >
            <Printer aria-hidden="true" size={15} strokeWidth={1.75} />
            <span>Struk (F10)</span>
          </button>

          <button
            type="button"
            onClick={() => setHelpDialogOpen(true)}
            className="btn-secondary min-h-10 px-3 text-xs"
          >
            <Keyboard aria-hidden="true" size={15} strokeWidth={1.75} />
            <span>Pintasan (F1)</span>
          </button>

          <button
            type="button"
            onClick={() => {
              catalogResource.reload();
              customerResource.reload();
              shiftResource.reload();
            }}
            aria-label="Muat ulang data kasir"
            className="btn-secondary min-h-10 px-3 text-xs"
          >
            <RefreshCw aria-hidden="true" size={15} strokeWidth={1.75} />
          </button>
        </div>
      </header>

      {/* Live announcement untuk pembaca layar */}
      <div aria-live="polite" className="sr-only">
        {announcement}
      </div>

      {/* Banner status peran / shift / undo / sukses */}
      <div className="pos-no-print mb-4 flex flex-col gap-3">
        {!canSell ? (
          <Banner tone="warning" title="Mode baca saja untuk peran Staff">
            <p className="flex items-center gap-1.5">
              <ShieldAlert aria-hidden="true" size={15} strokeWidth={1.75} className="shrink-0" />
              <span>
                Peran Staff tidak diizinkan membuat penjualan di Kasir. Gunakan peran Kasir, Manager, atau Owner.
              </span>
            </p>
          </Banner>
        ) : null}

        {shiftKnownClosed && canSell ? (
          <Banner
            tone="warning"
            title="Shift kasir belum dibuka"
            action={
              <button
                type="button"
                onClick={requestOpenShift}
                className="btn-primary min-h-10 px-3 text-xs"
              >
                Buka Shift Sekarang
              </button>
            }
          >
            <p>Buka shift dan masukkan modal awal laci sebelum menyimpan transaksi penjualan.</p>
          </Banner>
        ) : null}

        {shiftForeign ? (
          <Banner tone="warning" title={`Laci kas sedang dipakai shift oleh ${shiftForeignName}`}>
            <p className="flex items-start gap-1.5">
              <ShieldAlert aria-hidden="true" size={15} strokeWidth={1.75} className="mt-0.5 shrink-0" />
              <span>
                Laci ini sedang dipakai shift oleh {shiftForeignName}
                {activeShift?.businessDate ? ` (sejak tanggal ${activeShift.businessDate})` : ""}. Minta dia menutup
                shift, atau masuk sebagai dia. Aksi jual dinonaktifkan sampai laci bebas.
              </span>
            </p>
          </Banner>
        ) : null}

        {undoSnapshot !== null ? (
          <Banner
            tone="neutral"
            title={`"${undoSnapshot.item.product.name}" dihapus dari keranjang`}
            action={
              <button
                type="button"
                onClick={handleUndoRemove}
                className="btn-secondary min-h-10 px-3 text-xs"
              >
                <RotateCcw aria-hidden="true" size={14} strokeWidth={1.75} />
                <span>Urungkan</span>
              </button>
            }
          />
        ) : null}

        {lastCompletedSale !== null ? (
          <Banner
            tone="success"
            title={`Nota ${lastCompletedSale.docNo} tersimpan`}
            action={
              <div className="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={() => setReceiptOpen(true)}
                  className="btn-primary min-h-10 px-3 text-xs"
                >
                  <Printer aria-hidden="true" size={14} strokeWidth={1.75} />
                  <span>Cetak Struk (F10)</span>
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setLastCompletedSale(null);
                    focusHome();
                  }}
                  className="btn-secondary min-h-10 px-3 text-xs"
                >
                  Tutup
                </button>
              </div>
            }
          >
            <p className="tabular">
              Total {formatRupiah(lastCompletedSale.total)} ·{" "}
              {lastCompletedSale.paymentStatus === "partial"
                ? `Dibayar ${formatRupiah(lastCompletedSale.amountPaid)}, Sisa Piutang ${formatRupiah(lastCompletedSale.outstanding)}`
                : `Kembalian ${formatRupiah(lastCompletedSale.change ?? "0.00")}`}
              {lastCompletedSale.idempotentReplay ? " (respons idempoten)" : ""}
            </p>
          </Banner>
        ) : null}
      </div>

      {/* Grid utama: desktop 2 kolom berdampingan, mobile 1 kolom tanpa overflow */}
      <div className="pos-no-print grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_400px] xl:grid-cols-[minmax(0,1fr)_420px]">
        <PosCatalogPanel
          searchQuery={searchQuery}
          onSearchChange={(value) => {
            setSearchQuery(value);
            setHighlightedIndex(0);
          }}
          onSearchKeyDown={handleSearchKeyDown}
          searchInputRef={searchInputRef}
          selectedCategory={selectedCategory}
          onCategoryChange={(cat) => {
            setSelectedCategory(cat);
            setHighlightedIndex(0);
          }}
          categories={categories}
          products={filteredProducts}
          totalCatalogCount={catalog.length}
          highlightedIndex={safeHighlightedIndex}
          onSelectProduct={addProductToCart}
          phase={catalogResource.phase}
          errorMessage={catalogResource.error !== null ? apiErrorMessage(catalogResource.error) : null}
          isOfflineError={catalogResource.error?.status === 0}
          stale={catalogResource.stale}
          syncedAt={catalogResource.syncedAt}
          onRetry={catalogResource.reload}
          canSell={canSell}
        />

        <PosCartPanel
          items={cartItems}
          activeRowIndex={activeCartRowIndex}
          onActiveRowChange={setActiveCartRowIndex}
          totals={totals}
          selectedCustomer={selectedCustomer}
          onOpenCustomerPicker={() => setCustomerDialogOpen(true)}
          onClearCustomer={() => {
            setSelectedCustomer(null);
            regenerateIdempotency();
            focusHome();
          }}
          onAdjustQty={adjustQty}
          onChangeLineDiscount={changeLineDiscount}
          onRemoveItem={removeItem}
          onParkCart={handleParkCart}
          onOpenParked={() => setParkedDialogOpen(true)}
          parkedCount={parkedCarts.length}
          onRequestClearCart={() => setClearDialogOpen(true)}
          onOpenPayment={openPaymentModal}
          quickProducts={catalog}
          onQuickAdd={addProductToCart}
          canSell={canSell}
          shiftMissing={sellBlocked}
          sellBlockedReason={sellBlockedReason}
        />
      </div>

      {/* Bar cepat mobile 375px saat keranjang tidak kosong */}
      {cartItems.length > 0 ? (
        <div className="pos-no-print sticky bottom-16 z-30 mt-4 rounded-md border border-line-default bg-surface-1 p-3 shadow-e2 lg:hidden">
          <div className="flex items-center justify-between gap-3">
            <div className="min-w-0">
              <p className="text-2xs text-muted-foreground">{totals.itemCount} item di keranjang</p>
              <p className="tabular font-condensed text-lg font-bold text-primary">
                {formatRupiah(totals.total)}
              </p>
            </div>
            <button
              type="button"
              disabled={!canSell || sellBlocked}
              title={sellBlocked ? sellBlockedReason ?? undefined : undefined}
              onClick={() => openPaymentModal("full")}
              className="btn-primary min-h-11 px-4 text-sm font-semibold"
            >
              <Banknote aria-hidden="true" size={16} strokeWidth={1.75} />
              <span>Bayar</span>
            </button>
          </div>
        </div>
      ) : null}

      {/* Dialogs & Modal */}
      <PosCustomerDialog
        open={customerDialogOpen}
        customers={customers}
        selectedCustomerId={selectedCustomer?.id ?? null}
        phase={customerResource.phase}
        errorMessage={customerResource.error !== null ? apiErrorMessage(customerResource.error) : null}
        isOfflineError={customerResource.error?.status === 0}
        onRetry={customerResource.reload}
        onSelect={(customer) => {
          setSelectedCustomer(customer);
          regenerateIdempotency();
        }}
        onClose={() => {
          setCustomerDialogOpen(false);
          if (!paymentOpen) focusHome();
        }}
      />

      <PosPaymentModal
        open={paymentOpen}
        totals={totals}
        mode={paymentMode}
        onModeChange={handlePaymentModeChange}
        method={paymentMethod}
        onMethodChange={handlePaymentMethodChange}
        cashReceivedDigits={cashReceivedDigits}
        onCashReceivedChange={(digits) => {
          setCashReceivedDigits(digits);
          regenerateIdempotency();
        }}
        reference={paymentReference}
        onReferenceChange={(value) => {
          setPaymentReference(value);
          regenerateIdempotency();
        }}
        selectedCustomer={selectedCustomer}
        onRequestCustomer={() => setCustomerDialogOpen(true)}
        businessDate={activeShift?.businessDate ?? fallbackBusinessDate}
        submitting={submittingSale}
        submitError={saleError}
        onSubmit={handleSubmitSale}
        onClose={() => {
          setPaymentOpen(false);
          focusHome();
        }}
      />

      <PosReceiptPreview
        open={receiptOpen}
        receipt={activeReceipt}
        paperWidth={paperWidth}
        onPaperWidthChange={setPaperWidth}
        onClose={() => {
          setReceiptOpen(false);
          focusHome();
        }}
        onNewSale={
          lastCompletedSale !== null && cartItems.length === 0
            ? () => {
                setReceiptOpen(false);
                setLastCompletedSale(null);
                focusHome();
              }
            : undefined
        }
      />

      <ShortcutHelpDialog
        open={helpDialogOpen}
        onClose={() => {
          setHelpDialogOpen(false);
          focusHome();
        }}
      />

      <ParkedCartsDialog
        open={parkedDialogOpen}
        parkedCarts={parkedCarts}
        onRestore={handleRestoreParked}
        onDelete={(parkedId) =>
          setParkedCarts((prev) => prev.filter((item) => item.id !== parkedId))
        }
        onClose={() => {
          setParkedDialogOpen(false);
          focusHome();
        }}
      />

      <ConfirmClearCartDialog
        open={clearDialogOpen}
        itemCount={totals.itemCount}
        totalLabel={formatRupiah(totals.total)}
        onConfirm={handleClearCartConfirm}
        onCancel={() => {
          setClearDialogOpen(false);
          focusHome();
        }}
      />

      <OpenShiftDialog
        open={openShiftDialogOpen}
        submitting={openingShift}
        errorMessage={openShiftError}
        onSubmit={handleOpenShiftSubmit}
        onClose={() => {
          setOpenShiftDialogOpen(false);
          focusHome();
        }}
      />
    </div>
  );
}

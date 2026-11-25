/**
 * Uang lintas API = string desimal (DECISION_LOG D-006). Modul ini tidak pernah
 * mengubah nilai uang menjadi `Number`: aritmetika dilakukan pada representasi
 * integer basis desimal (BigInt) dengan skala tetap, sesuai numeric(19,2)/(19,4).
 */

const DECIMAL_PATTERN = /^(-?)(\d+)(?:\.(\d+))?$/;
const ZERO = BigInt(0);
const TWO = BigInt(2);
const TEN = BigInt(10);

export type Decimal = string;

export interface ParsedDecimal {
  readonly negative: boolean;
  readonly digits: bigint;
  readonly scale: number;
}

export class MoneyError extends Error {
  constructor(message: string) {
    super(message);
    this.name = "MoneyError";
  }
}

export function parseDecimal(value: string): ParsedDecimal {
  const literal = value.trim();
  const match = DECIMAL_PATTERN.exec(literal);
  if (!match) {
    throw new MoneyError(`Bukan angka desimal yang sah: "${value}"`);
  }
  const fraction = match[3] ?? "";
  return {
    negative: match[1] === "-",
    digits: BigInt(match[2] + fraction),
    scale: fraction.length,
  };
}

function pow10(exponent: number): bigint {
  return TEN ** BigInt(exponent);
}

function align(left: ParsedDecimal, right: ParsedDecimal): { a: bigint; b: bigint; scale: number } {
  const scale = Math.max(left.scale, right.scale);
  const a = left.digits * pow10(scale - left.scale);
  const b = right.digits * pow10(scale - right.scale);
  return {
    a: left.negative ? -a : a,
    b: right.negative ? -b : b,
    scale,
  };
}

function stringify(signed: bigint, scale: number): string {
  const negative = signed < ZERO;
  const absolute = negative ? -signed : signed;
  if (scale === 0) {
    return `${negative ? "-" : ""}${absolute.toString()}`;
  }
  const padded = absolute.toString().padStart(scale + 1, "0");
  const cut = padded.length - scale;
  return `${negative ? "-" : ""}${padded.slice(0, cut)}.${padded.slice(cut)}`;
}

/** Menjumlahkan nominal tanpa menyentuh floating point. */
export function sumMoney(values: readonly string[]): string {
  let total = ZERO;
  let scale = 0;
  for (const value of values) {
    const parsed = parseDecimal(value);
    if (parsed.scale > scale) {
      total *= pow10(parsed.scale - scale);
      scale = parsed.scale;
    }
    const aligned = parsed.digits * pow10(scale - parsed.scale);
    total += parsed.negative ? -aligned : aligned;
  }
  return stringify(total, scale);
}

/** Mengurangi `right` dari `left`, hanya jika keduanya desimal sah. */
export function subtractMoney(left: string, right: string): string {
  const aligned = align(parseDecimal(left), parseDecimal(right));
  return stringify(aligned.a - aligned.b, aligned.scale);
}

export function multiplyMoney(value: string, quantity: string): string {
  const left = parseDecimal(value);
  const right = parseDecimal(quantity);
  const product = (left.negative ? -left.digits : left.digits) * (right.negative ? -right.digits : right.digits);
  return stringify(product, left.scale + right.scale);
}

export function compareMoney(left: string, right: string): -1 | 0 | 1 {
  const aligned = align(parseDecimal(left), parseDecimal(right));
  if (aligned.a === aligned.b) return 0;
  return aligned.a > aligned.b ? 1 : -1;
}

function groupThousands(digits: string): string {
  let grouped = "";
  for (let index = 0; index < digits.length; index += 1) {
    if (index > 0 && (digits.length - index) % 3 === 0) {
      grouped += ".";
    }
    grouped += digits[index];
  }
  return grouped;
}

/**
 * Format Rupiah `Rp1.234.567` (§10.6). Pengelompokan ribuan dikerjakan pada
 * string, bukan `Intl.NumberFormat` berbasis Number, karena nominal
 * numeric(19,2) melampaui rentang integer aman JavaScript.
 */
export function formatRupiah(value: string, options: { withDecimals?: boolean } = {}): string {
  const parsed = options.withDecimals ? parseDecimal(value) : parseDecimal(roundMoney(value, "1"));
  const divisor = pow10(parsed.scale);
  const whole = parsed.digits / divisor;
  const remainder = parsed.digits % divisor;
  const magnitude = groupThousands(whole.toString());
  let body = magnitude;
  if (options.withDecimals && parsed.scale > 0) {
    body += `,${remainder.toString().padStart(parsed.scale, "0")}`;
  }
  const sign = parsed.negative && parsed.digits !== ZERO ? "-" : "";
  return `${sign}Rp${body}`;
}

/** Pembulatan half-up ke langkah tertentu (default Rp100, D-011). */
export function roundMoney(value: string, step = "100"): string {
  const parsed = parseDecimal(value);
  const stepParsed = parseDecimal(step);
  if (stepParsed.digits <= ZERO) {
    throw new MoneyError("Langkah pembulatan harus lebih besar dari nol");
  }
  if (stepParsed.scale !== 0) {
    throw new MoneyError("Langkah pembulatan harus bilangan bulat");
  }
  const signed = parsed.negative ? -parsed.digits : parsed.digits;
  const divisor = stepParsed.digits * pow10(parsed.scale);
  const remainder = signed % divisor;
  const truncated = signed - remainder;
  const distance = remainder < ZERO ? -remainder : remainder;
  const bump = remainder < ZERO ? -divisor : divisor;
  const rounded = distance * TWO >= divisor ? truncated + bump : truncated;
  return stringify(rounded, parsed.scale);
}

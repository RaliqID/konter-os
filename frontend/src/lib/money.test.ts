import test from "node:test";
import assert from "node:assert/strict";

import {
  MoneyError,
  compareMoney,
  formatRupiah,
  multiplyMoney,
  parseDecimal,
  roundMoney,
  subtractMoney,
  sumMoney,
} from "./money.ts";

test("parseDecimal membaca tanda, pecahan, dan skala", () => {
  assert.deepEqual(parseDecimal("214285.7140"), { negative: false, digits: BigInt("2142857140"), scale: 4 });
  assert.deepEqual(parseDecimal("-49.50"), { negative: true, digits: BigInt(4950), scale: 2 });
  assert.deepEqual(parseDecimal("-75.25"), { negative: true, digits: BigInt(7525), scale: 2 });
  assert.deepEqual(parseDecimal("0"), { negative: false, digits: BigInt(0), scale: 0 });
});

test("parseDecimal menolak input bukan angka", () => {
  for (const bad of ["", "1,000", "Rp1.000", "1e5", "1.2.3", "-", " "]) {
    assert.throws(() => parseDecimal(bad), MoneyError, `harus menolak "${bad}"`);
  }
});

test("sumMoney menjumlahkan desimal tanpa floating point", () => {
  assert.equal(sumMoney(["1500.00", "2500.50"]), "4000.50");
  assert.equal(sumMoney(["0.10", "0.20"]), "0.30");
  assert.equal(sumMoney(["0.1", "0.2"]), "0.3");
  assert.equal(sumMoney([]), "0");
  assert.equal(sumMoney(["1999999999999999999.99", "0.01"]), "2000000000000000000.00");
});

test("sumMoney membawa carry berantai dan menghormati skala berbeda", () => {
  assert.equal(sumMoney(["9.99", "0.01"]), "10.00");
  assert.equal(sumMoney(["999.995", "0.005"]), "1000.000");
  assert.equal(sumMoney(["1.5", "2.25", "3.125"]), "6.875");
});

test("sumMoney menangani nilai negatif", () => {
  assert.equal(sumMoney(["100.00", "-40.25"]), "59.75");
  assert.equal(sumMoney(["-100.00", "-40.25"]), "-140.25");
  assert.equal(sumMoney(["50.00", "-50.00"]), "0.00");
});

test("subtractMoney dan multiplyMoney tetap desimal", () => {
  assert.equal(subtractMoney("300.00", "125.50"), "174.50");
  assert.equal(subtractMoney("1000", "2500"), "-1500");
  assert.equal(multiplyMoney("1500.50", "3"), "4501.50");
  assert.equal(multiplyMoney("0.3333", "3"), "0.9999");
});

test("compareMoney membandingkan sebagai angka, bukan string", () => {
  assert.equal(compareMoney("9.50", "10.00"), -1);
  assert.equal(compareMoney("10.00", "10.0"), 0);
  assert.equal(compareMoney("-1", "-2"), 1);
});

test("formatRupiah memakai titik ribuan dan tanpa desimal secara default", () => {
  assert.equal(formatRupiah("1234567"), "Rp1.234.567");
  assert.equal(formatRupiah("1234567.89"), "Rp1.234.568", "tampilan bulat half-up");
  assert.equal(formatRupiah("1234567.49"), "Rp1.234.567");
  assert.equal(formatRupiah("0"), "Rp0");
  assert.equal(formatRupiah("-50000"), "-Rp50.000");
  assert.equal(formatRupiah("214285.714", { withDecimals: true }), "Rp214.285,714");
  assert.equal(
    formatRupiah("9007199254740993"),
    "Rp9.007.199.254.740.993",
    "di luar jangkauan Number yang aman",
  );
});

test("roundMoney membulatkan half-up ke step Rp100 (D-011)", () => {
  assert.equal(roundMoney("12350", "100"), "12400");
  assert.equal(roundMoney("12349.99", "100"), "12300.00");
  assert.equal(roundMoney("1250", "100"), "1300");
  assert.equal(roundMoney("-12350", "100"), "-12400");
  assert.equal(roundMoney("1000", "100"), "1000");
});

test("roundMoney menolak step tidak sah", () => {
  assert.throws(() => roundMoney("1000", "0"), MoneyError);
  assert.throws(() => roundMoney("1000", "1.5"), MoneyError);
});

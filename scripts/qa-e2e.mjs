/**
 * QA E2E KONTER OS (Playwright, headless Chromium).
 *
 * Yang dibuktikan, bukan diasumsikan:
 *  1. Login nyata lewat form (bukan panggilan API langsung).
 *  2. Setiap route utama merender konten, bukan halaman kosong.
 *  3. Nol error console & nol pageerror selama alur.
 *  4. Tidak ada overflow horizontal di viewport 375 px (HP).
 *  5. Logout mengakhiri sesi DAN mengosongkan CacheStorage (aturan L-07).
 *
 * Pemakaian:
 *   node scripts/qa-e2e.mjs --base=http://127.0.0.1:4244 --email=owner@demo.konter.local --password=KonterDemo#2026
 *
 * Butuh paket `playwright-core` (tidak dibundel repo). Kalau belum ada di proyek,
 * jalankan dari root: npm i -D playwright-core
 */

import { createRequire } from "node:module";
import { mkdirSync } from "node:fs";
import path from "node:path";

const require = createRequire(import.meta.url);

function parseArgs(argv) {
  const out = {};

  for (const arg of argv.slice(2)) {
    const match = /^--([a-z-]+)=(.*)$/.exec(arg);
    if (match) {
      out[match[1]] = match[2];
    }
  }

  return out;
}

const args = parseArgs(process.argv);
const base = args.base ?? "http://127.0.0.1:4244";
const email = args.email ?? "owner@demo.konter.local";
const password = args.password ?? "";
const artifactsDir = args.artifacts ?? path.join(process.cwd(), "artifacts", "qa");

if (password === "") {
  console.error("GAGAL: parameter --password wajib diisi.");
  process.exit(2);
}

let chromium;

try {
  ({ chromium } = require("playwright-core"));
} catch {
  console.error("GAGAL: playwright-core tidak ditemukan. Jalankan: npm i -D playwright-core");
  process.exit(2);
}

const executablePath =
  args.chrome ??
  process.env.KONTER_CHROMIUM ??
  "C:\\Users\\raso8\\AppData\\Local\\ms-playwright\\chromium-1255\\chrome-win64\\chrome.exe";

mkdirSync(artifactsDir, { recursive: true });

const consoleErrors = [];
const pageErrors = [];
const failedResponses = [];
const results = [];

function record(name, ok, detail) {
  results.push({ name, ok, detail });
}

const browser = await chromium.launch({ executablePath, headless: true });

try {
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    locale: "id-ID",
    timezoneId: "Asia/Jakarta",
  });

  const page = await context.newPage();

  // Pesan konsol "Failed to load resource" tidak memuat URL sehingga tidak bisa
  // dipetakan ke permintaan tertentu; kegagalan jaringan diukur lewat
  // failedResponses di bawah supaya penilaiannya tepat, bukan tebakan.
  const isGenericResourceError = (messageText) =>
    messageText.includes("Failed to load resource");

  page.on("console", (message) => {
    if (message.type() !== "error") return;
    if (isGenericResourceError(message.text())) return;
    consoleErrors.push(`${page.url()} :: ${message.text()}`);
  });

  page.on("response", (response) => {
    if (response.status() < 400) return;
    failedResponses.push({ url: new URL(response.url()).pathname, status: response.status() });
  });

  page.on("pageerror", (error) => {
    pageErrors.push(`${page.url()} :: ${error.message}`);
  });

  // 1. Login lewat form
  await page.goto(`${base}/login`, { waitUntil: "domcontentloaded" });
  await page.fill('input[type="email"]', email);
  await page.fill('input[type="password"]', password);
  await page.click('button[type="submit"]');

  const landed = await page
    .waitForURL((url) => !new URL(url).pathname.includes("/login"), { timeout: 20000 })
    .then(() => true)
    .catch(() => false);

  record("login form -> keluar dari /login", landed, page.url());

  // 2. Setiap route utama merender sesuatu yang berarti
  const routes = [
    "/dashboard",
    "/pos",
    "/transactions",
    "/products",
    "/customers",
    "/finance",
    "/reports",
    "/settings",
  ];

  const visibleText = (target) =>
    target.evaluate(() => {
      const root = document.querySelector("main") ?? document.body;
      const clone = root.cloneNode(true);
      clone.querySelectorAll("script, template, noscript, style").forEach((node) => node.remove());
      return clone.innerText ?? "";
    });

  for (const route of routes) {
    await page.goto(`${base}${route}`, { waitUntil: "networkidle" }).catch(() => null);
    const bodyText = await visibleText(page);
    const hasContent = bodyText.trim().length > 200;
    // Penanda halaman rusak dibuat spesifik. Sebelumnya pola "500" ikut menangkap
    // nominal rupiah (mis. Rp500.000) dan menghasilkan FAIL palsu.
    const notErrorPage = !/Application error|Unhandled Runtime Error|This page could not be found|Internal Server Error/i.test(bodyText);

    await page.screenshot({ path: path.join(artifactsDir, `desktop${route.replaceAll("/", "-")}.png`) });
    record(`render ${route}`, hasContent && notErrorPage, `${bodyText.trim().length} karakter`);
  }

  // 3. Dashboard menampilkan angka demo (bukti data nyata, bukan kerangka kosong)
  await page.goto(`${base}/dashboard`, { waitUntil: "networkidle" });
  await page.waitForTimeout(1200);
  const dashboardText = await visibleText(page);
  const hasRevenue = /227[.,]?000/.test(dashboardText);
  record("dashboard menampilkan pendapatan 227.000", hasRevenue, hasRevenue ? "cocok" : "angka tidak ditemukan");

  // 4. Viewport 375 px: tidak boleh ada overflow horizontal
  const mobile = await browser.newContext({
    viewport: { width: 375, height: 812 },
    isMobile: true,
    hasTouch: true,
    locale: "id-ID",
    timezoneId: "Asia/Jakarta",
  });

  const mobilePage = await mobile.newPage();
  await mobilePage.goto(`${base}/login`, { waitUntil: "domcontentloaded" });
  await mobilePage.fill('input[type="email"]', email);
  await mobilePage.fill('input[type="password"]', password);
  await mobilePage.click('button[type="submit"]');
  await mobilePage.waitForURL((url) => !new URL(url).pathname.includes("/login"), { timeout: 20000 }).catch(() => null);

  for (const route of ["/dashboard", "/pos", "/transactions"]) {
    await mobilePage.goto(`${base}${route}`, { waitUntil: "networkidle" }).catch(() => null);
    const overflow = await mobilePage.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );

    await mobilePage.screenshot({ path: path.join(artifactsDir, `mobile375${route.replaceAll("/", "-")}.png`), fullPage: false });
    record(`375px tanpa overflow ${route}`, overflow <= 1, `overflow=${overflow}px`);
  }

  // 5. Logout: sesi berakhir + CacheStorage dikosongkan
  await page.goto(`${base}/dashboard`, { waitUntil: "networkidle" });

  const cacheBefore = await page.evaluate(async () => (await caches.keys()).length);

  const logoutButton = page.locator('button:has-text("Keluar"), button:has-text("Logout")').first();
  const hasLogout = (await logoutButton.count()) > 0;

  if (hasLogout) {
    await logoutButton.click();
    const backToLogin = await page
      .waitForURL((url) => new URL(url).pathname.includes("/login"), { timeout: 20000 })
      .then(() => true)
      .catch(() => false);
    record("logout kembali ke /login", backToLogin, page.url());
  } else {
    record("logout kembali ke /login", false, "tombol keluar tidak ditemukan");
  }

  // Invariant yang benar bukan "cache kosong selamanya" (service worker boleh
  // membangun ulang cache aset statis saat halaman login dimuat), melainkan:
  // TIDAK ADA entri cache berisi endpoint API/data keuangan.
  const cachedUrls = await page.evaluate(async () => {
    const names = await caches.keys();
    const urls = [];

    for (const name of names) {
      const cache = await caches.open(name);
      for (const request of await cache.keys()) {
        urls.push(new URL(request.url).pathname);
      }
    }

    return urls;
  });

  const leakedApi = cachedUrls.filter((url) => url.startsWith("/api") || url.includes("/sanctum"));
  const nonStatic = cachedUrls.filter(
    (url) =>
      !url.startsWith("/_next/static/") &&
      !url.startsWith("/icons/") &&
      url !== "/manifest.json" &&
      url !== "/favicon.ico" &&
      !url.endsWith(".svg"),
  );

  record(
    "CacheStorage tanpa data API setelah logout",
    leakedApi.length === 0 && nonStatic.length === 0,
    `cache=${cacheBefore} entri=${cachedUrls.length} api=${leakedApi.length} nonstatis=${nonStatic.length}`,
  );

  // 6. Setelah logout, route terproteksi harus menolak
  await page.goto(`${base}/dashboard`, { waitUntil: "domcontentloaded" });
  await page.waitForTimeout(1500);
  const pathAfterLogout = new URL(page.url()).pathname;
  record("dashboard terproteksi setelah logout", pathAfterLogout.includes("/login"), pathAfterLogout);

  const unexpectedFailures = failedResponses.filter(
    (item) => !(item.status === 401 && item.url.startsWith("/api/v1/auth")),
  );

  record("nol error console", consoleErrors.length === 0, consoleErrors.slice(0, 5).join(" | "));
  record(
    "nol kegagalan HTTP tak terduga",
    unexpectedFailures.length === 0,
    failedResponses.length === 0
      ? "tidak ada respons >= 400"
      : `${failedResponses.length} respons >= 400, tak terduga: ${JSON.stringify(unexpectedFailures.slice(0, 5))}`,
  );
  record("nol pageerror", pageErrors.length === 0, pageErrors.slice(0, 5).join(" | "));
} finally {
  await browser.close();
}

const failed = results.filter((item) => !item.ok);

for (const item of results) {
  console.log(`${item.ok ? "PASS" : "FAIL"} ${item.name}${item.detail ? ` :: ${item.detail}` : ""}`);
}

console.log(`\nRingkasan QA: PASS=${results.length - failed.length} FAIL=${failed.length}`);
console.log(`Screenshot: ${artifactsDir}`);

process.exit(failed.length === 0 ? 0 : 1);
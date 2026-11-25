"use client";

import { useEffect } from "react";

const SERVICE_WORKER_URL = "/sw.js";

/**
 * Registrasi Service Worker PWA non-blocking (D-003, L-07).
 * SW hanya meng-cache aset statis dan tidak pernah menyentuh /api/* atau HTML.
 */
export function ServiceWorkerRegistrar() {
  useEffect(() => {
    if (typeof window === "undefined" || !("serviceWorker" in navigator)) {
      return;
    }

    let cancelled = false;

    const register = () => {
      if (cancelled) return;
      navigator.serviceWorker
        .register(SERVICE_WORKER_URL, { scope: "/", updateViaCache: "none" })
        .catch(() => {
          // Graceful degradation pada konteks non-HTTPS atau browser yang memblokir SW.
          // Aplikasi tetap berfungsi penuh secara online-first (D-003).
          return null;
        });
    };

    if (document.readyState === "complete") {
      register();
    } else {
      window.addEventListener("load", register, { once: true });
    }

    return () => {
      cancelled = true;
      window.removeEventListener("load", register);
    };
  }, []);

  return null;
}

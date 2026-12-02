import path from "node:path";
import { fileURLToPath } from "node:url";

import type { NextConfig } from "next";

/**
 * Backend diakses lewat rewrite same-origin `/api/*` (AGENTS.md §3.3 butir 2:
 * frontend dilarang menyebut port backend di kode). Port hanya hidup di
 * environment variable, bukan literal di source.
 */
const backendOrigin = process.env.BACKEND_ORIGIN ?? "";
const projectRoot = path.dirname(fileURLToPath(import.meta.url));

const nextConfig: NextConfig = {
  cacheComponents: true,
  partialPrefetching: true,
  turbopack: {
    // Tanpa ini Turbopack memakai `C:\Users\raso8` sebagai root (ada package-lock.json
    // di home), sehingga cache & watcher menelusuri seluruh direktori home.
    root: projectRoot,
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  async rewrites() {
    if (backendOrigin.length === 0) {
      return [];
    }

    return [
      {
        source: "/api/:path*",
        destination: `${backendOrigin}/api/:path*`,
      },
      {
        source: "/sanctum/:path*",
        destination: `${backendOrigin}/sanctum/:path*`,
      },
    ];
  },
};

export default nextConfig;

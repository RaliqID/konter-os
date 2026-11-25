import type { Metadata, Viewport } from "next";
import { IBM_Plex_Mono, IBM_Plex_Sans, IBM_Plex_Sans_Condensed } from "next/font/google";
import type { ReactNode } from "react";

import { AppShell } from "@/components/shell/app-shell";
import { RoleProvider } from "@/components/shell/role-provider";
import { ServiceWorkerRegistrar } from "@/components/shell/service-worker-registrar";

import "./globals.css";

const ibmPlexSans = IBM_Plex_Sans({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-sans",
  display: "swap",
});

const ibmPlexCondensed = IBM_Plex_Sans_Condensed({
  subsets: ["latin"],
  weight: ["500", "600", "700"],
  variable: "--font-condensed",
  display: "swap",
});

const ibmPlexMono = IBM_Plex_Mono({
  subsets: ["latin"],
  weight: ["400", "500"],
  variable: "--font-mono",
  display: "swap",
});

export const metadata: Metadata = {
  title: {
    default: "KONTER OS",
    template: "%s · KONTER OS",
  },
  description: "Sistem operasional kasir, stok, dan keuangan double-entry untuk konter HP.",
  applicationName: "KONTER OS",
  manifest: "/manifest.json",
  icons: {
    icon: [
      { url: "/icons/icon.svg", type: "image/svg+xml" },
      { url: "/favicon.ico", sizes: "any" },
    ],
    apple: "/icons/icon.svg",
  },
  appleWebApp: {
    capable: true,
    title: "KONTER OS",
    statusBarStyle: "default",
  },
};

export const viewport: Viewport = {
  themeColor: "#0e6e64",
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({ children }: Readonly<{ children: ReactNode }>) {
  return (
    <html
      lang="id"
      className={`${ibmPlexSans.variable} ${ibmPlexCondensed.variable} ${ibmPlexMono.variable} h-full antialiased`}
    >
      <body className="min-h-full flex flex-col">
        <RoleProvider>
          <AppShell>{children}</AppShell>
          <ServiceWorkerRegistrar />
        </RoleProvider>
      </body>
    </html>
  );
}

import type { Metadata } from "next";
import type { ReactNode } from "react";
import { Geist, Geist_Mono } from "next/font/google";
import "./globals.css";

import { BETRIEB, websiteUrl } from "@/lib/site";

const geistSans = Geist({
  variable: "--font-geist-sans",
  subsets: ["latin"],
});

const geistMono = Geist_Mono({
  variable: "--font-geist-mono",
  subsets: ["latin"],
});

// `metadataBase` ist die Grundlage fuer jede relative Canonical-Angabe und
// fuer Open Graph. Ohne sie waeren die Verweise in den Unterseiten relativ
// und damit fuer Suchmaschinen und soziale Netze unbrauchbar.
export const metadata: Metadata = {
  metadataBase: new URL(websiteUrl()),
  title: {
    default: `${BETRIEB.langName}`,
    template: `%s · ${BETRIEB.name}`,
  },
  description:
    "Alter Telegraf – Hendl-Eck in Graz. Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in der Stadt.",
  applicationName: BETRIEB.langName,
  alternates: { canonical: "/" },
  openGraph: {
    type: "website",
    locale: "de_AT",
    siteName: BETRIEB.langName,
    title: BETRIEB.langName,
    description:
      "Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in Graz.",
    url: "/",
  },
  robots: {
    index: true,
    follow: true,
  },
};

export default function RootLayout({
  children,
}: {
  children: ReactNode;
}) {
  return (
    <html
      lang="de"
      className={`${geistSans.variable} ${geistMono.variable} h-full antialiased`}
    >
      <body className="min-h-full flex flex-col">{children}</body>
    </html>
  );
}
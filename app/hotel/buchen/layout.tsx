import type { Metadata } from "next";
import type { ReactNode } from "react";

// Die Buchungsstrecke ist eine Client-Komponente und kann deshalb selbst
// keine Metadaten ausliefern. Dieses Layout traegt sie nach.
//
// `index: false` ist Absicht: in einem Suchergebnis hat ein halb
// ausgefuelltes Formular nichts zu suchen - gefunden werden soll die
// Zimmerseite, die hierher fuehrt.
export const metadata: Metadata = {
  title: "Zimmer buchen",
  description:
    "Zimmer im Alter Telegraf in Graz direkt online buchen: freie Termine prüfen, Preis sehen, verbindlich buchen.",
  alternates: { canonical: "/hotel/buchen" },
  robots: { index: false, follow: true },
};

export default function BuchenLayout({ children }: { children: ReactNode }) {
  return children;
}

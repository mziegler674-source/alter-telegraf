import type { MetadataRoute } from "next";

import { websiteUrl } from "@/lib/site";

/**
 * Die oeffentlich auffindbaren Seiten.
 *
 * Der Verwaltungsbereich, die Anmeldung und die Buchungsstrecke stehen
 * absichtlich nicht hier: die ersten beiden gehoeren nicht in einen Index,
 * die Buchungsstrecke ist ein Vorgang und keine Zielseite.
 */
export default function sitemap(): MetadataRoute.Sitemap {
  const basis = websiteUrl();
  const heute = new Date();

  const seiten: { pfad: string; prioritaet: number; frequenz: "daily" | "weekly" | "monthly" | "yearly" }[] = [
    { pfad: "/", prioritaet: 1, frequenz: "weekly" },
    { pfad: "/hotel", prioritaet: 0.9, frequenz: "weekly" },
    { pfad: "/fruehstueck", prioritaet: 0.7, frequenz: "monthly" },
    { pfad: "/restaurant", prioritaet: 0.9, frequenz: "weekly" },
    { pfad: "/restaurant/speisekarte", prioritaet: 0.8, frequenz: "weekly" },
    { pfad: "/restaurant/gassenverkauf", prioritaet: 0.7, frequenz: "weekly" },
    { pfad: "/kontakt", prioritaet: 0.6, frequenz: "monthly" },
    { pfad: "/agb", prioritaet: 0.3, frequenz: "yearly" },
    { pfad: "/stornobedingungen", prioritaet: 0.3, frequenz: "yearly" },
    { pfad: "/datenschutz", prioritaet: 0.3, frequenz: "yearly" },
    { pfad: "/impressum", prioritaet: 0.3, frequenz: "yearly" },
  ];

  return seiten.map((seite) => ({
    url: `${basis}${seite.pfad}`,
    lastModified: heute,
    changeFrequency: seite.frequenz,
    priority: seite.prioritaet,
  }));
}

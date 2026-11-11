import type { MetadataRoute } from "next";

import { websiteUrl } from "@/lib/site";

/**
 * Was Suchmaschinen lesen duerfen.
 *
 * Der Verwaltungsbereich und die Schnittstellen sind ausgenommen. Das ist
 * kein Schutz - Schutz leistet die Anmeldung -, sondern verhindert, dass
 * Verwaltungsseiten in Suchergebnissen auftauchen.
 */
export default function robots(): MetadataRoute.Robots {
  return {
    rules: [
      {
        userAgent: "*",
        allow: "/",
        disallow: ["/admin", "/admin/", "/api/", "/login"],
      },
    ],
    sitemap: `${websiteUrl()}/sitemap.xml`,
    host: websiteUrl(),
  };
}

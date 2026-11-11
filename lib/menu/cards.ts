// Die Karten des Hauses. Jede Karte ist eine eigene PDF.
// Reihenfolge und Titel sind fix hinterlegt - der Betreiber tauscht nur die PDF aus.
//
// `scope` trennt die Karten der Speisekarte im Haus von der Gassenkarte:
// Die Gassenkarte ist EINE zusammenhaengende PDF fuer den gesamten
// Gassenverkauf und gehoert nicht in die Auflistung der Speisekarte.
export const MENU_CARDS = [
  {
    scope: "SPEISEKARTE",
    slug: "hendl-spezialitaeten",
    title: "Hendl-Spezialitäten",
    teaser:
      "Knuspriges Hendl und ausgewählte Geflügelgerichte – das Herzstück unseres Hendl-Ecks.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "suppen-salate-beilagen",
    title: "Suppen, hausgemachte Salate & Beilagen",
    teaser:
      "Frische Vorspeisen, hausgemachte Salate und Beilagen zu unseren Hauptgerichten.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "fisch-vegetarisch",
    title: "Fischgerichte & Vegetarisch",
    teaser: "Fischgerichte und vegetarische Speisen aus unserer Küche.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "gourmet",
    title: "Gourmet",
    teaser: "Unsere Gourmet-Karte.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "nachspeisen",
    title: "Nachspeisen",
    teaser: "Süße Klassiker und hausgemachte Strudel runden den Besuch bei uns ab.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "getraenkekarte",
    title: "Getränkekarte",
    teaser:
      "Vom erfrischenden Getränk bis zum gemütlichen Ausklang – passend zu Ihrem Besuch.",
  },
  {
    scope: "SPEISEKARTE",
    slug: "weinkarte",
    title: "Weinkarte",
    teaser: "Unsere Weinauswahl.",
  },
  {
    scope: "GASSENVERKAUF",
    slug: "gassenkarte",
    title: "Gassenkarte",
    teaser:
      "Unsere gesamte Auswahl zum Mitnehmen - alles in einer Karte, zum Ansehen und Ausdrucken.",
  },
] as const;

export type MenuCardScope = (typeof MENU_CARDS)[number]["scope"];

/** Die Karten eines Bereichs, in der hinterlegten Reihenfolge. */
export function cardsForScope(scope: MenuCardScope) {
  return MENU_CARDS.filter((card) => card.scope === scope);
}

/** Die eine Karte des Gassenverkaufs. */
export const GASSENKARTE = MENU_CARDS.find(
  (card) => card.scope === "GASSENVERKAUF"
)!;

export type MenuCardSlug = (typeof MENU_CARDS)[number]["slug"];

export const MAX_PDF_BYTES = 4 * 1024 * 1024;

export function formatBytes(bytes: number) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

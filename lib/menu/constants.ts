export const MENU_KINDS = ["SPEISEKARTE", "GAESTEVERKAUF"] as const;

export type MenuKind = (typeof MENU_KINDS)[number];

export const MENU_LABELS: Record<MenuKind, string> = {
  SPEISEKARTE: "Speisekarte",
  GAESTEVERKAUF: "Gassenverkauf",
};

export type MenuItem = {
  id: number;
  menu: MenuKind;
  name: string;
  description: string | null;
  price: string;
  active: boolean;
  sortOrder: number;
};

/**
 * Findet eine bereits vorhandene Menuevorlage.
 *
 * Verglichen wird in JavaScript und NICHT in der Abfrage: Eine fehlende
 * Beschreibung ist NULL, und NULL ist in SQL mit nichts gleich - eine
 * Vorlage ohne Beschreibung waere sonst nie wiedergefunden und bei jedem
 * Speichern erneut angelegt worden.
 *
 * Leerraum am Rand zaehlt nicht; der Preis wird als Text verglichen, damit
 * "17.50" und "17.5" nicht als zwei verschiedene Vorlagen gelten.
 */
export type TemplateLike = {
  id: number;
  dish: string;
  description: string | null;
  price: string | number;
};

const vergleichbar = (wert: string | number | null) =>
  wert === null || wert === undefined ? "" : String(wert).trim();

const preisVergleichbar = (wert: string | number) => {
  const zahl = Number(String(wert).replace(",", "."));

  return Number.isFinite(zahl) ? zahl.toFixed(2) : String(wert).trim();
};

export function findMatchingTemplate<T extends TemplateLike>(
  templates: readonly T[],
  gesucht: { dish: string; description: string | null; price: string | number }
): T | null {
  const dish = vergleichbar(gesucht.dish);
  const description = vergleichbar(gesucht.description);
  const price = preisVergleichbar(gesucht.price);

  return (
    templates.find(
      (vorlage) =>
        vergleichbar(vorlage.dish) === dish &&
        vergleichbar(vorlage.description) === description &&
        preisVergleichbar(vorlage.price) === price
    ) ?? null
  );
}

// Der Betreiber tippt "16,90" oder "16.90". Gespeichert wird als Dezimalzahl.
export function parsePriceInput(value: string) {
  return value.trim().replace(/\s/g, "").replace(",", ".");
}

// numeric kommt als "16.90" aus der Datenbank zurueck.
// Darstellung liegt zentral in lib/money.ts.
//
// formatPrice gibt die Zahl OHNE Waehrungszeichen und ist fuer
// Eingabefelder gedacht. Fuer die Anzeige ist formatMoney zu verwenden.
export { formatAmount as formatPrice, formatMoney } from "@/lib/money";

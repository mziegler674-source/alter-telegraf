// Stammdaten des Betriebs an EINER Stelle.
//
// Jede oeffentliche Seite, jede rechtliche Seite und jede E-Mail liest von
// hier. Vorher standen Adresse und Telefonnummer an einem Dutzend Stellen im
// Markup - eine Aenderung musste man suchen.
//
// Jede Angabe traegt ihre Herkunft. Was nicht belegt ist, steht hier nicht.

/** Woher eine Angabe stammt. Steht im Code, nicht auf der Seite. */
type Herkunft =
  | "impressum" // offizielles Impressum auf altertelegraf.at
  | "website" // altertelegraf.at, oeffentliche Seite
  | "datenbank" // hotel.hotel in der Betriebsdatenbank
  | "register"; // Firmenbuch bzw. Wirtschafts-Auskunft

/** Der Betrieb, wie er dem Gast gegenuebertritt. */
export const BETRIEB = {
  name: "Alter Telegraf",
  zusatz: "Hendl-Eck",
  ort: "Graz",
  /** Vollstaendig, fuer Titel und E-Mails. */
  langName: "Alter Telegraf · Hendl-Eck Graz",
} as const;

/** Anschrift. Quelle: Impressum, Website und Datenbank stimmen ueberein. */
export const ANSCHRIFT = {
  strasse: "Grabenstraße 12",
  plz: "8010",
  stadt: "Graz",
  land: "Österreich",
  herkunft: "impressum" satisfies Herkunft,
} as const;

/** Erreichbarkeit. Quelle: Website und Datenbank stimmen ueberein. */
export const KONTAKT = {
  telefon: "+43 316 686558",
  /** Dieselbe Nummer ohne Zwischenraum, fuer tel:-Verweise. */
  telefonRoh: "+43316686558",
  /** Quelle: Impressum ("Fax.: +43 (316) 68 65 58 - 10"). */
  fax: "+43 316 686558-10",
  email: "hotel@altertelegraf.at",
  herkunft: "website" satisfies Herkunft,
} as const;

/**
 * Oeffnungszeiten, wie sie der Betrieb auf altertelegraf.at nennt.
 *
 * Bewusst als Text und nicht als Datenstruktur: eine Struktur wuerde
 * Genauigkeit vortaeuschen, die die Quelle nicht hergibt.
 */
export const ZEITEN = {
  rezeption: "täglich 08:00 – 22:00 Uhr",
  restaurant: "10:00 – 22:00 Uhr, durchgehend warme Küche",
  ruhetag: "Montag ist Ruhetag",
  herkunft: "website" satisfies Herkunft,
} as const;

/**
 * Der Medieninhaber im Sinne des Impressums.
 *
 * `firmenbuch` ist durch eine Wirtschafts-Auskunft zur Anschrift
 * Grabenstraße 12 belegt; das Impressum auf altertelegraf.at nennt sie
 * nicht.
 *
 * `uid` ist am 29.10.2026 amtlich bestaetigt worden: Das MIAS/VIES-Register
 * der Europaeischen Kommission meldet fuer ATU65173377 `isValid: true` und
 * gibt als Inhaber "WFH Hotel-Gastronomie GmbH, Grabenstraße 12,
 * AT-8010 Graz" zurueck - Name und Anschrift stimmen genau. Damit ist die
 * Nummer nicht mehr nur formal gueltig, sondern dem Unternehmen zugeordnet.
 * Abfragbar unter QUELLEN.uidPruefung.
 */
export const MEDIENINHABER = {
  firma: "WFH Hotel-Gastronomie GmbH",
  rechtsform: "Gesellschaft mit beschränkter Haftung",
  inhaber: "Almir Causevic",
  firmenbuch: "FN 333746 d",
  firmenbuchHerkunft: "register" satisfies Herkunft,
  firmenbuchgericht: null,
  uid: "ATU65173377",
  uidBestaetigt: true,
  herkunft: "impressum" satisfies Herkunft,
} as const;

/** Die urspruengliche Website des Betriebs. Dort liegen die AGB als PDF. */
export const QUELLEN = {
  website: "https://www.altertelegraf.at",
  impressum: "https://www.altertelegraf.at/impressum/",
  agbSeite: "https://www.altertelegraf.at/agb-stornierung/",
  /** AGBH 2006 des Fachverbands Hotellerie, vom Betrieb veroeffentlicht. */
  agbPdf: "https://www.altertelegraf.at/wp-content/uploads/2025/05/AGB-Storno-Hotellerie.pdf",
  agbPdfEnglisch: "https://www.altertelegraf.at/wp-content/uploads/2025/05/agbh-englisch.pdf",
  /**
   * MIAS/VIES der Europaeischen Kommission - die amtliche Pruefstelle fuer
   * Umsatzsteuer-Identifikationsnummern. Bestaetigt ATU65173377 samt Name
   * und Anschrift (siehe MEDIENINHABER).
   */
  uidPruefung: "https://ec.europa.eu/taxation_customs/vies/",
} as const;

/** Aufsichts- und Beschwerdestellen, die fuer den Betrieb zutreffen. */
export const STELLEN = {
  datenschutzbehoerde: {
    name: "Österreichische Datenschutzbehörde",
    anschrift: "Barichgasse 40–42, 1030 Wien",
    web: "https://www.dsb.gv.at",
  },
  onlineStreitbeilegung: {
    name: "Internet Ombudsstelle",
    web: "https://www.ombudsstelle.at",
  },
} as const;

/** Dienstleister, die tatsaechlich Daten verarbeiten. Aus dem Code belegt. */
export const DIENSTLEISTER = {
  stripe: {
    name: "Stripe Payments Europe, Ltd.",
    sitz: "Dublin, Irland",
    zweck: "Zahlung und Kartengarantie",
    datenschutz: "https://stripe.com/at/privacy",
  },
  google: {
    name: "Google Ireland Limited",
    sitz: "Dublin, Irland",
    zweck: "Kartenausschnitt auf der Restaurantseite (nur nach Klick)",
    datenschutz: "https://policies.google.com/privacy",
  },
} as const;

/** Die rechtlichen Seiten. Fussbereich und Buchungsstrecke lesen von hier. */
/**
 * Die oeffentlichen Seiten fuer den Fussbereich.
 *
 * Bisher verwies der Fussbereich ausschliesslich auf die rechtlichen
 * Seiten - wer unten ankam, hatte keinen Weg zurueck in die Website.
 * Aus derselben Liste bedient sich auch die Sitemap-Pruefung.
 */
export const SEITEN = [
  { href: "/", titel: "Startseite" },
  { href: "/hotel", titel: "Zimmer" },
  { href: "/fruehstueck", titel: "Frühstück" },
  { href: "/restaurant", titel: "Restaurant" },
  { href: "/restaurant/speisekarte", titel: "Speisekarte" },
  { href: "/restaurant/gassenverkauf", titel: "Gassenverkauf" },
  { href: "/hotel/buchen", titel: "Zimmer buchen" },
] as const;

export const RECHTLICHES = [
  { href: "/impressum", titel: "Impressum" },
  { href: "/datenschutz", titel: "Datenschutz" },
  { href: "/agb", titel: "AGB" },
  { href: "/stornobedingungen", titel: "Stornobedingungen" },
  { href: "/kontakt", titel: "Kontakt" },
] as const;

/**
 * Oeffentliche Adresse der Website.
 *
 * Wird fuer Canonical-Verweise, die Sitemap und Open Graph gebraucht. Auf
 * Vercel steht die Domain in der Umgebung; lokal faellt sie auf localhost
 * zurueck, damit nichts auf eine falsche Domain verweist.
 */
export function websiteUrl(): string {
  const gesetzt = process.env.NEXT_PUBLIC_SITE_URL?.trim();

  if (gesetzt) return gesetzt.replace(/\/+$/, "");

  const vercel = process.env.VERCEL_PROJECT_PRODUCTION_URL?.trim();

  if (vercel) return `https://${vercel}`;

  return "http://localhost:3000";
}

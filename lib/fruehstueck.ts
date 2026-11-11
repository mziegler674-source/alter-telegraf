// Die Frühstücksfotos des Hauses.
//
// Die Originale liegen als 8K-Aufnahmen mit 13 bis 35 MB im Projektordner
// `fruestueck-fotos`. Sie gehören weder ins Repository noch auf eine Seite;
// unter `public/images/fruehstueck` liegt je Foto eine schmale und eine
// breite WebP-Fassung, erzeugt mit dem Skript, das in docs/freigaben.md
// beschrieben ist. Die Seite wählt über `srcset`.
//
// Die Beschreibungen nennen, was tatsächlich zu sehen ist. Sie behaupten
// nicht, dass etwas hausgemacht, regional oder biologisch ist - das ist
// nicht belegt und steht deshalb nirgends.
//
// NICHT übernommen wurden drei Aufnahmen, auf denen ein Mitarbeiter
// deutlich erkennbar ist. Für die Veröffentlichung eines Bildnisses ist
// eine Einwilligung nötig (§ 78 UrhG), und die ist im Projekt nicht
// dokumentiert. Bis das geklärt ist, bleiben sie draußen.

export type Foto = {
  /** Dateiname ohne Breite und Endung. */
  datei: string;
  /** Was auf dem Bild zu sehen ist. Wird als alt-Text ausgegeben. */
  beschreibung: string;
};

/** Pfad einer Fassung. Die Breiten entsprechen den erzeugten Dateien. */
export function bildPfad(datei: string, breite: 800 | 1600 | 2400): string {
  return `/images/fruehstueck/${datei}-${breite}.webp`;
}

/** `srcset` über beide Standardbreiten. */
export function bildSatz(datei: string): string {
  return `${bildPfad(datei, 800)} 800w, ${bildPfad(datei, 1600)} 1600w`;
}

/**
 * Das Titelbild. Als einziges liegt es auch in 2400 Pixel vor, weil es
 * über die volle Fensterbreite läuft.
 */
export const TITELBILD: Foto = {
  datei: "fruehstuecksraum-tische",
  beschreibung:
    "Der Frühstücksraum mit eingedeckten Tischen, hellen Stühlen und Bankpolstern entlang der Fensterseite.",
};

/**
 * Alle verwendbaren Fotos, in der Reihenfolge der Galerie: erst der Raum,
 * dann das Buffet, dann der Kaffee.
 */
export const FOTOS: Foto[] = [
  TITELBILD,
  {
    datei: "fruehstuecksraum-weit",
    beschreibung:
      "Blick durch den Frühstücksraum: eingedeckte Tische, helle Stühle und gerahmte Bilder an den Wänden.",
  },
  {
    datei: "fruehstuecksraum-glaeser",
    beschreibung:
      "Der Frühstücksraum von der Buffetseite aus, im Vordergrund gestapelte Gläser und eine Warmhaltestation.",
  },
  {
    datei: "gedeckter-tisch",
    beschreibung:
      "Ein eingedeckter Tisch mit Salz, Pfeffer und Serviettenhalter auf heller Steinplatte.",
  },
  {
    datei: "zeitungen",
    beschreibung:
      "Mehrere Tageszeitungen liegen für die Gäste auf einer Ablage bereit.",
  },
  {
    datei: "buffet-gebaeck",
    beschreibung:
      "Das Buffet mit Körben voll Semmeln und Gebäck, daneben Teller und Besteck.",
  },
  {
    datei: "buffet-koerbe",
    beschreibung:
      "Gebäckkörbe mit Semmeln und dunklem Gebäck auf der Buffetablage.",
  },
  {
    datei: "gebaeck-weckerl",
    beschreibung: "Ein Korb mit Sesam- und Mohnweckerln.",
  },
  {
    datei: "brotkorb",
    beschreibung: "Dunkles Brot in Scheiben in einem Weidenkorb.",
  },
  {
    datei: "buffet-uebersicht",
    beschreibung:
      "Das Buffet mit Tellerstapeln, Aufstrichen in Portionspackungen und Körben auf einer Steinablage.",
  },
  {
    datei: "aufschnitt",
    beschreibung:
      "Eine Platte mit Schinken, Salami und Käse, daneben eine Servierzange.",
  },
  {
    datei: "lachs",
    beschreibung:
      "Geräucherter Lachs auf einer Platte mit Vorlegegabel, daneben Weichkäse.",
  },
  {
    datei: "kaese-schnittkaese",
    beschreibung: "Schnittkäse in Scheiben auf einer Platte, daneben Salami.",
  },
  {
    datei: "kaese-weichkaese",
    beschreibung: "Weichkäse und Blauschimmelkäse auf einer Käseplatte.",
  },
  {
    datei: "eier",
    beschreibung: "Mehrere braune Eier in einem weißen Tuch.",
  },
  {
    datei: "muesli-spender",
    beschreibung:
      "Zwei Spender mit Cornflakes und Müsli, daneben stehen Schälchen bereit.",
  },
  {
    datei: "obst-zitrusfruechte",
    beschreibung:
      "Eine Schale mit Zitronen, daneben Kiwis und dunkle Früchte.",
  },
  {
    datei: "obst-aepfel",
    beschreibung: "Äpfel in einem Drahtkorb.",
  },
  {
    datei: "espresso",
    beschreibung:
      "Frisch gebrühter Kaffee läuft aus der Siebträgermaschine in eine Tasse.",
  },
  {
    datei: "kaffeetassen",
    beschreibung: "Zwei Tassen stehen unter der Kaffeemaschine bereit.",
  },
  {
    datei: "milchschaum",
    beschreibung: "Milchschaum wird mit einem Löffel auf einen Kaffee gesetzt.",
  },
  {
    datei: "kaffee-und-tee",
    beschreibung:
      "Eine Thermoskanne, gestapelte Tassen und eine Auswahl an Teesorten.",
  },
  {
    datei: "luster",
    beschreibung: "Ein Kristallluster im Gastbereich aus der Nähe.",
  },
];

/**
 * Die Auswahl für die Slideshow. Bewusst kürzer als die Galerie: Sie soll
 * einen Eindruck geben, nicht alles zeigen. Das Titelbild fehlt hier, es
 * steht schon oben auf der Seite.
 */
export const SLIDESHOW: Foto[] = [
  "buffet-gebaeck",
  "gebaeck-weckerl",
  "espresso",
  "lachs",
  "eier",
  "brotkorb",
  "aufschnitt",
  "obst-zitrusfruechte",
  "fruehstuecksraum-weit",
  "muesli-spender",
].map((datei) => {
  const foto = FOTOS.find((f) => f.datei === datei);

  // Ein Tippfehler im Dateinamen soll beim Bauen auffallen und nicht als
  // kaputtes Bild auf der fertigen Seite landen.
  if (!foto) throw new Error(`Unbekanntes Frühstücksfoto: ${datei}`);

  return foto;
});

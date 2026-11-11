"use client";

/* eslint-disable @next/next/no-img-element --
   Die Fotos liegen bereits in zwei festen Breiten als WebP vor und werden
   ueber srcset mit Massangaben ausgeliefert. Genau das, wovor die Regel
   warnt, ist hier also schon erledigt; next/image wuerde die Dateien nur
   ein zweites Mal umrechnen. */

import {
  useCallback,
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";

import { bildPfad, bildSatz, type Foto } from "@/lib/fruehstueck";

/**
 * Slideshow und Galerie für die Frühstücksseite.
 *
 * Bewusst ohne fremde Bibliothek: Gebraucht werden ein Wechsel, ein paar
 * Pfeile und ein Vollbild - das wiegt keine zusätzliche Abhängigkeit auf,
 * die beim Gast geladen werden müsste.
 *
 * Zur Bedienung:
 *   - Pfeiltasten blättern, Escape schließt das Vollbild.
 *   - Auf dem Telefon wird gewischt.
 *   - Der automatische Wechsel läuft langsam (sieben Sekunden) und lässt
 *     sich anhalten. Wer im Betriebssystem weniger Bewegung eingestellt
 *     hat, bekommt ihn gar nicht erst - sonst wäre die Seite für genau
 *     jene unruhig, die das abgestellt haben.
 */

const WECHSEL_MS = 7000;

const WENIGER_BEWEGUNG = "(prefers-reduced-motion: reduce)";

/**
 * Ob im Betriebssystem weniger Bewegung eingestellt ist.
 *
 * Als Abonnement auf eine externe Quelle, nicht als Zustand in einem
 * Effekt: Die Einstellung kann sich waehrend des Besuchs aendern, und ein
 * `setState` im Effekt loest eine zweite Darstellung aus, bevor ueberhaupt
 * etwas zu sehen war.
 *
 * Auf dem Server gibt es kein Fenster. Dort gilt "keine Einschraenkung" -
 * dieselbe Annahme wie im Browser vor dem ersten Abgleich, sodass die
 * erste Darstellung auf beiden Seiten gleich ausfaellt.
 */
function useWenigerBewegung(): boolean {
  return useSyncExternalStore(
    (melden) => {
      const abfrage = window.matchMedia(WENIGER_BEWEGUNG);

      abfrage.addEventListener("change", melden);

      return () => abfrage.removeEventListener("change", melden);
    },
    () => window.matchMedia(WENIGER_BEWEGUNG).matches,
    () => false
  );
}

/** Mindeststrecke, ab der ein Wischen als Blättern zählt. */
const WISCH_SCHWELLE = 50;

export default function FruehstueckGalerie({
  slideshow,
  galerie,
}: {
  slideshow: Foto[];
  galerie: Foto[];
}) {
  return (
    <>
      <Slideshow fotos={slideshow} />
      <Galerie fotos={galerie} />
    </>
  );
}

/* --------------------------------------------------------------------- */

function Slideshow({ fotos }: { fotos: Foto[] }) {
  const [index, setIndex] = useState(0);
  const wischStart = useRef<number | null>(null);

  // null bedeutet: der Einstellung des Systems folgen. Sobald der Gast
  // selbst auf Pause oder Abspielen drueckt, gilt seine Entscheidung.
  const [vomGast, setVomGast] = useState<boolean | null>(null);
  // Der Hook steht fuer sich: In `vomGast ?? !useWenigerBewegung()` wuerde
  // er nur ausgewertet, solange der Gast nichts entschieden hat - und ein
  // Hook, der mal laeuft und mal nicht, bringt die Reihenfolge durcheinander.
  const wenigerBewegung = useWenigerBewegung();
  const laeuft = vomGast ?? !wenigerBewegung;

  const anhalten = () => setVomGast(false);

  const weiter = useCallback(
    (richtung: number) =>
      setIndex((alt) => (alt + richtung + fotos.length) % fotos.length),
    [fotos.length]
  );

  useEffect(() => {
    if (!laeuft) return;

    const uhr = window.setInterval(() => weiter(1), WECHSEL_MS);

    return () => window.clearInterval(uhr);
  }, [laeuft, weiter]);

  return (
    <section
      aria-roledescription="Bilderfolge"
      aria-label="Frühstück im Alter Telegraf"
      className="relative"
      onKeyDown={(event) => {
        if (event.key === "ArrowLeft") {
          event.preventDefault();
          anhalten();
          weiter(-1);
        }

        if (event.key === "ArrowRight") {
          event.preventDefault();
          anhalten();
          weiter(1);
        }
      }}
    >
      <div
        className="relative aspect-[3/2] overflow-hidden rounded-3xl bg-[#211f1b] sm:aspect-[16/9]"
        onTouchStart={(event) => {
          wischStart.current = event.touches[0].clientX;
        }}
        onTouchEnd={(event) => {
          const start = wischStart.current;

          if (start === null) return;

          const strecke = event.changedTouches[0].clientX - start;

          wischStart.current = null;

          if (Math.abs(strecke) < WISCH_SCHWELLE) return;

          anhalten();
          weiter(strecke < 0 ? 1 : -1);
        }}
      >
        {fotos.map((foto, nr) => (
          <img
            key={foto.datei}
            src={bildPfad(foto.datei, 1600)}
            srcSet={bildSatz(foto.datei)}
            sizes="(min-width: 1024px) 60rem, 100vw"
            alt={foto.beschreibung}
            width={1600}
            height={900}
            /* Nur das erste Bild wird sofort geholt. Die übrigen folgen,
               wenn der Browser Luft hat - sonst lädt die Seite zehn große
               Bilder auf einmal, von denen neun niemand sieht. */
            loading={nr === 0 ? "eager" : "lazy"}
            decoding="async"
            aria-hidden={nr !== index}
            className={`absolute inset-0 h-full w-full object-cover transition-opacity duration-700 ${
              nr === index ? "opacity-100" : "opacity-0"
            }`}
          />
        ))}

        <div className="pointer-events-none absolute inset-x-0 bottom-0 h-32 bg-gradient-to-t from-black/60 to-transparent" />

        <Pfeil richtung="zurueck" onClick={() => { anhalten(); weiter(-1); }} />
        <Pfeil richtung="vor" onClick={() => { anhalten(); weiter(1); }} />

        <p className="absolute inset-x-0 bottom-14 px-6 text-center text-sm text-white/90 sm:bottom-16 sm:text-base">
          {fotos[index].beschreibung}
        </p>

        {/* Die Bildnummer für alle, die die Punkte nicht sehen. */}
        <p className="sr-only" aria-live="polite">
          Bild {index + 1} von {fotos.length}: {fotos[index].beschreibung}
        </p>
      </div>

      <div className="mt-5 flex flex-wrap items-center justify-center gap-3">
        <button
          type="button"
          onClick={() => setVomGast(!laeuft)}
          className="rounded-full border border-[#211f1b]/15 px-4 py-1.5 text-xs uppercase tracking-[0.2em] text-[#756f64] transition hover:border-[#b08a4a] hover:text-[#211f1b] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]"
        >
          {laeuft ? "Pause" : "Abspielen"}
        </button>

        <ul className="flex flex-wrap justify-center gap-2">
          {fotos.map((foto, nr) => (
            <li key={foto.datei}>
              <button
                type="button"
                aria-label={`Bild ${nr + 1} von ${fotos.length} anzeigen`}
                aria-current={nr === index ? "true" : undefined}
                onClick={() => {
                  anhalten();
                  setIndex(nr);
                }}
                className={`h-2.5 w-2.5 rounded-full transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a] ${
                  nr === index
                    ? "bg-[#b08a4a]"
                    : "bg-[#211f1b]/20 hover:bg-[#211f1b]/40"
                }`}
              />
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}

function Pfeil({
  richtung,
  onClick,
}: {
  richtung: "zurueck" | "vor";
  onClick: () => void;
}) {
  const zurueck = richtung === "zurueck";

  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={zurueck ? "Vorheriges Bild" : "Nächstes Bild"}
      className={`absolute top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 text-2xl leading-none text-white backdrop-blur-sm transition hover:bg-black/70 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white ${
        zurueck ? "left-3 sm:left-5" : "right-3 sm:right-5"
      }`}
    >
      <span aria-hidden="true">{zurueck ? "‹" : "›"}</span>
    </button>
  );
}

/* --------------------------------------------------------------------- */

function Galerie({ fotos }: { fotos: Foto[] }) {
  const [offen, setOffen] = useState<number | null>(null);

  // Welcher Knopf das Vollbild geöffnet hat. Beim Schließen muss der Fokus
  // genau dorthin zurück, sonst steht er am Seitenanfang und die Stelle
  // ist verloren.
  const ausloeser = useRef<HTMLButtonElement | null>(null);

  return (
    <>
      <ul className="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
        {fotos.map((foto, nr) => (
          <li key={foto.datei}>
            <button
              type="button"
              onClick={(event) => {
                ausloeser.current = event.currentTarget;
                setOffen(nr);
              }}
              className="group block w-full overflow-hidden rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]"
            >
              <img
                src={bildPfad(foto.datei, 800)}
                alt={foto.beschreibung}
                width={800}
                height={450}
                loading="lazy"
                decoding="async"
                className="aspect-[4/3] w-full object-cover transition duration-500 group-hover:scale-105"
              />

              <span className="sr-only">Größer anzeigen</span>
            </button>
          </li>
        ))}
      </ul>

      {offen !== null && (
        <Vollbild
          fotos={fotos}
          index={offen}
          setIndex={setOffen}
          onClose={() => {
            setOffen(null);
            ausloeser.current?.focus();
          }}
        />
      )}
    </>
  );
}

function Vollbild({
  fotos,
  index,
  setIndex,
  onClose,
}: {
  fotos: Foto[];
  index: number;
  setIndex: (nr: number) => void;
  onClose: () => void;
}) {
  const rahmen = useRef<HTMLDivElement>(null);
  const schliessen = useRef<HTMLButtonElement>(null);
  const wischStart = useRef<number | null>(null);

  const weiter = useCallback(
    (richtung: number) => setIndex((index + richtung + fotos.length) % fotos.length),
    [index, fotos.length, setIndex]
  );

  useEffect(() => {
    schliessen.current?.focus();

    // Solange das Vollbild offen ist, soll die Seite dahinter nicht
    // mitscrollen - sonst ist beim Schließen eine andere Stelle im Bild.
    const vorher = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    return () => {
      document.body.style.overflow = vorher;
    };
  }, []);

  useEffect(() => {
    function taste(event: KeyboardEvent) {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
        return;
      }

      if (event.key === "ArrowLeft") {
        event.preventDefault();
        weiter(-1);
        return;
      }

      if (event.key === "ArrowRight") {
        event.preventDefault();
        weiter(1);
        return;
      }

      // Der Fokus bleibt im Vollbild. Ohne das wandert er mit der
      // Tabulatortaste hinter die Überlagerung, wo nichts zu sehen ist.
      if (event.key === "Tab") {
        const ziele = rahmen.current?.querySelectorAll<HTMLElement>("button");

        if (!ziele || ziele.length === 0) return;

        const erstes = ziele[0];
        const letztes = ziele[ziele.length - 1];

        if (event.shiftKey && document.activeElement === erstes) {
          event.preventDefault();
          letztes.focus();
        } else if (!event.shiftKey && document.activeElement === letztes) {
          event.preventDefault();
          erstes.focus();
        }
      }
    }

    document.addEventListener("keydown", taste);

    return () => document.removeEventListener("keydown", taste);
  }, [weiter, onClose]);

  const foto = fotos[index];

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label={`Bild ${index + 1} von ${fotos.length}`}
      className="fixed inset-0 z-50 flex flex-col bg-black/90 p-4 sm:p-8"
      onClick={(event) => {
        // Ein Klick neben das Bild schließt - ein Klick auf das Bild nicht.
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div ref={rahmen} className="flex h-full flex-col">
        <div className="flex justify-end">
          <button
            ref={schliessen}
            type="button"
            onClick={onClose}
            className="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-2xl leading-none text-white transition hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
          >
            <span aria-hidden="true">×</span>
            <span className="sr-only">Vollbild schließen</span>
          </button>
        </div>

        <div
          className="relative flex min-h-0 flex-1 items-center justify-center"
          onTouchStart={(event) => {
            wischStart.current = event.touches[0].clientX;
          }}
          onTouchEnd={(event) => {
            const start = wischStart.current;

            if (start === null) return;

            const strecke = event.changedTouches[0].clientX - start;
            wischStart.current = null;

            if (Math.abs(strecke) >= WISCH_SCHWELLE) weiter(strecke < 0 ? 1 : -1);
          }}
        >
          <img
            src={bildPfad(foto.datei, 1600)}
            srcSet={bildSatz(foto.datei)}
            sizes="100vw"
            alt={foto.beschreibung}
            className="max-h-full max-w-full object-contain"
          />

          <Pfeil richtung="zurueck" onClick={() => weiter(-1)} />
          <Pfeil richtung="vor" onClick={() => weiter(1)} />
        </div>

        <p className="mt-4 text-center text-sm text-white/80">
          {foto.beschreibung}
          <span className="mt-1 block text-xs text-white/50">
            Bild {index + 1} von {fotos.length} · Escape schließt
          </span>
        </p>
      </div>
    </div>
  );
}

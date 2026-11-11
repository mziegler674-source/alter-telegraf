"use client";

import { useEffect, useRef, type ReactNode } from "react";

/**
 * Detailansicht über der Liste.
 *
 * Vorher standen die Einzelheiten zu einem Gast oder einer Buchung weit
 * unten auf derselben Seite: Ein Klick auf "Öffnen" änderte sichtbar
 * nichts, und man musste erst scrollen, um überhaupt zu sehen, dass sich
 * etwas getan hatte. Bei einer langen Liste war die gesuchte Zeile danach
 * nicht mehr zu finden.
 *
 * Jetzt erscheint der Block mittig über der Tabelle. Die Liste bleibt
 * dahinter sichtbar und an ihrer Stelle stehen - geschlossen wird, wo man
 * aufgehört hat.
 *
 * Zur Bedienung:
 *   - Escape schließt.
 *   - Ein Klick neben den Block schließt; ein Klick darauf nicht.
 *   - Der Fokus springt beim Öffnen auf den Block und wandert mit der
 *     Tabulatortaste nicht dahinter.
 *   - Beim Schließen geht der Fokus dorthin zurück, wo er herkam.
 *   - Lange Inhalte scrollen im Block, nicht auf der Seite.
 */
export function DetailModal({
  titel,
  unterzeile,
  aktionen,
  onClose,
  children,
}: {
  titel: string;
  /** Kleine Zeile unter der Überschrift, etwa die laufende Nummer. */
  unterzeile?: ReactNode;
  /** Knöpfe neben "Schließen", zum Beispiel "Bearbeiten". */
  aktionen?: ReactNode;
  onClose: () => void;
  children: ReactNode;
}) {
  const rahmen = useRef<HTMLDivElement>(null);

  // Wo der Fokus herkam. Ohne das steht er nach dem Schließen am
  // Seitenanfang und die Zeile, um die es ging, ist verloren.
  const herkunft = useRef<HTMLElement | null>(null);

  useEffect(() => {
    herkunft.current = document.activeElement as HTMLElement | null;

    rahmen.current?.focus();

    // Die Seite dahinter soll nicht mitscrollen. Beim Schließen steht die
    // Liste dadurch wieder genau dort, wo sie war.
    const vorher = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    return () => {
      document.body.style.overflow = vorher;
      herkunft.current?.focus?.();
    };
  }, []);

  useEffect(() => {
    function taste(event: KeyboardEvent) {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose();
        return;
      }

      if (event.key !== "Tab") return;

      const ziele = rahmen.current?.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      );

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

    document.addEventListener("keydown", taste);

    return () => document.removeEventListener("keydown", taste);
  }, [onClose]);

  return (
    <div
      /* Halbtransparent, damit die Tabelle dahinter sichtbar bleibt - man
         soll sehen, woraus der Block stammt. */
      className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-[#211f1b]/50 p-4 backdrop-blur-[2px] sm:items-center sm:p-6"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div
        ref={rahmen}
        role="dialog"
        aria-modal="true"
        aria-label={titel}
        tabIndex={-1}
        className="my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-4xl flex-col rounded-2xl bg-white shadow-2xl outline-none sm:max-h-[calc(100vh-3rem)]"
      >
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-[#211f1b]/10 px-5 py-4 sm:px-7 sm:py-5">
          <div className="min-w-0">
            <h2 className="font-serif text-xl sm:text-2xl">{titel}</h2>

            {unterzeile && (
              <p className="mt-1 text-sm text-[#756f64]">{unterzeile}</p>
            )}
          </div>

          <div className="flex shrink-0 items-center gap-2">
            {aktionen}

            <button
              type="button"
              onClick={onClose}
              className="flex h-9 w-9 items-center justify-center rounded-full border border-[#211f1b]/15 text-lg leading-none text-[#756f64] transition hover:border-[#211f1b]/40 hover:text-[#211f1b] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]"
            >
              <span aria-hidden="true">×</span>
              <span className="sr-only">Schließen</span>
            </button>
          </div>
        </div>

        {/* Eigener Scrollbereich: Eine Buchung mit vielen Zimmern und
            Zahlungsvorgängen wird lang, die Kopfzeile soll trotzdem
            stehen bleiben. */}
        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-7 sm:py-6">
          {children}
        </div>

        <div className="border-t border-[#211f1b]/10 px-5 py-3 text-right sm:px-7">
          <button
            type="button"
            onClick={onClose}
            className="text-sm font-bold text-[#756f64] underline-offset-4 transition hover:text-[#211f1b] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]"
          >
            Schließen
          </button>
        </div>
      </div>
    </div>
  );
}

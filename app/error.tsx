"use client";

import Link from "next/link";
import { useEffect } from "react";

import { KONTAKT } from "@/lib/site";

/**
 * Was der Gast sieht, wenn auf einer Seite etwas schiefgeht.
 *
 * Bewusst ohne technische Einzelheiten: eine Fehlermeldung aus dem Server
 * kann Interna verraten. Die Kennung (`digest`) steht dabei, damit ein Anruf
 * zuordenbar bleibt - sie ist eine Zufallskennung ohne Inhalt.
 */
export default function Error({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    // Der volle Fehler bleibt im Serverprotokoll; hier nur eine Spur fuer
    // die Browserkonsole bei der Fehlersuche.
    console.error("Seitenfehler:", error.digest ?? error.message);
  }, [error]);

  return (
    <main className="flex min-h-screen flex-1 items-center bg-[#f5f1e8] px-5 py-24 text-[#3a362f] sm:px-8">
      <div className="mx-auto max-w-2xl">
        <p className="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">
          Unerwarteter Fehler
        </p>

        <h1 className="mt-4 font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">
          Da ist etwas schiefgegangen.
        </h1>

        <p className="mt-6 text-lg leading-relaxed">
          Die Seite konnte nicht geladen werden. Es wurde nichts gebucht und
          nichts bezahlt. Bitte versuchen Sie es erneut.
        </p>

        <div className="mt-8 flex flex-wrap gap-3">
          <button
            type="button"
            onClick={reset}
            className="rounded-full bg-[#315c45] px-7 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#264936]"
          >
            Erneut versuchen
          </button>

          <Link
            href="/"
            className="rounded-full border border-[#211f1b]/25 px-7 py-3 text-sm font-bold uppercase tracking-wider text-[#211f1b] transition hover:border-[#315c45] hover:text-[#315c45]"
          >
            Zur Startseite
          </Link>
        </div>

        <p className="mt-10 text-[#756f64]">
          Wenn es weiter nicht geht, rufen Sie uns bitte an:{" "}
          <a
            href={`tel:${KONTAKT.telefonRoh}`}
            className="text-[#315c45] underline underline-offset-4"
          >
            {KONTAKT.telefon}
          </a>
        </p>

        {error.digest && (
          <p className="mt-4 text-xs text-[#9a9389]">
            Kennung für Rückfragen: {error.digest}
          </p>
        )}
      </div>
    </main>
  );
}

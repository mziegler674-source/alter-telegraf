"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { Alert, Badge, Button } from "@/components/hotel-admin/ui";
import { MAX_PDF_BYTES, formatBytes } from "@/lib/menu/cards";

// Upload fuer EINE Karte. Dieselbe Schnittstelle wie die Seite "Karten"
// (/api/admin/karten) - es entsteht kein zweiter Weg, eine PDF abzulegen.
//
// Die Pruefungen liegen serverseitig: Dateigroesse, und ob die Datei
// wirklich eine PDF ist (sie muss mit %PDF- beginnen, nicht bloss so
// heissen). Hier wird die Groesse nur vorab geprueft, damit der Gast nicht
// erst hochlaedt und dann eine Absage bekommt.

type Card = {
  id: number;
  slug: string;
  title: string;
  fileName: string | null;
  sizeBytes: number | null;
  uploadedAt: string | null;
};

function formatDate(value: string | null) {
  if (!value) return null;

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return null;

  return new Intl.DateTimeFormat("de-AT", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
  }).format(date);
}

export default function CardUpload({
  slug,
  publicHref,
}: {
  /** Kennung der Karte, wie in lib/menu/cards.ts hinterlegt. */
  slug: string;
  /** Oeffentliche Seite, auf der die Karte erscheint. */
  publicHref: string;
}) {
  const [card, setCard] = useState<Card | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const input = useRef<HTMLInputElement>(null);

  const fetchCard = useCallback(async () => {
    const response = await fetch("/api/admin/karten", { cache: "no-store" });
    const data = await response.json().catch(() => ({}));

    return { ok: response.ok, data } as {
      ok: boolean;
      data: { cards?: Card[]; error?: string };
    };
  }, []);

  const applyResult = useCallback(
    (result: { ok: boolean; data: { cards?: Card[]; error?: string } }) => {
      if (result.ok) {
        setCard(result.data.cards?.find((eintrag) => eintrag.slug === slug) ?? null);
      } else {
        setError(result.data.error || "Die Karte konnte nicht geladen werden.");
      }

      setLoading(false);
    },
    [slug]
  );

  const load = useCallback(
    async () => applyResult(await fetchCard()),
    [applyResult, fetchCard]
  );

  useEffect(() => {
    fetchCard().then(applyResult);
  }, [fetchCard, applyResult]);

  async function upload() {
    const file = input.current?.files?.[0];

    setError("");
    setSuccess("");

    if (!file) {
      setError("Bitte zuerst eine PDF-Datei auswählen.");
      return;
    }

    if (file.size > MAX_PDF_BYTES) {
      setError(
        `Die Datei ist zu groß (maximal ${MAX_PDF_BYTES / 1024 / 1024} MB).`
      );
      return;
    }

    setBusy(true);

    const body = new FormData();
    body.append("slug", slug);
    body.append("file", file);

    const response = await fetch("/api/admin/karten", { method: "POST", body });
    const data = await response.json().catch(() => ({}));

    setBusy(false);

    if (!response.ok) {
      setError(data.error || "Der Upload ist fehlgeschlagen.");
      return;
    }

    if (input.current) input.current.value = "";

    setSuccess(
      card?.fileName
        ? "Die neue PDF ist online und hat die bisherige ersetzt."
        : "Die PDF ist online und auf der Website abrufbar."
    );

    await load();
  }

  async function removeFile() {
    if (
      !window.confirm(
        "PDF entfernen? Die Karte verschwindet damit von der öffentlichen Seite. Die Datei lässt sich jederzeit neu hochladen."
      )
    ) {
      return;
    }

    setBusy(true);
    setError("");
    setSuccess("");

    const response = await fetch(`/api/admin/karten?slug=${slug}`, {
      method: "DELETE",
    });
    const data = await response.json().catch(() => ({}));

    setBusy(false);

    if (!response.ok) {
      setError(data.error || "Die PDF konnte nicht entfernt werden.");
      return;
    }

    setSuccess("Die PDF wurde entfernt.");
    await load();
  }

  if (loading) {
    return (
      <p className="text-sm text-[#756f64]">Karte wird geladen …</p>
    );
  }

  const uploaded = formatDate(card?.uploadedAt ?? null);

  return (
    <div className="rounded-2xl border border-[#211f1b]/10 bg-white p-6">
      {error && <Alert kind="error">{error}</Alert>}
      {success && <Alert kind="success">{success}</Alert>}

      <div className="flex flex-wrap items-center gap-3">
        <p className="font-serif text-xl">{card?.title ?? "Gassenkarte"}</p>

        {card?.fileName ? (
          <Badge tone="green">online</Badge>
        ) : (
          <Badge tone="amber">noch keine PDF</Badge>
        )}
      </div>

      {card?.fileName ? (
        <p className="mt-2 text-sm text-[#756f64]">
          {card.fileName}
          {card.sizeBytes ? ` · ${formatBytes(card.sizeBytes)}` : ""}
          {uploaded ? ` · hochgeladen am ${uploaded}` : ""}
        </p>
      ) : (
        <p className="mt-2 text-sm text-[#756f64]">
          Solange keine PDF hinterlegt ist, erscheint auf der Website kein
          Download.
        </p>
      )}

      <div className="mt-5 flex flex-wrap items-center gap-3">
        <input
          ref={input}
          type="file"
          accept="application/pdf,.pdf"
          aria-label="PDF-Datei für die Gassenkarte auswählen"
          className="max-w-full text-sm file:mr-3 file:min-h-[40px] file:cursor-pointer file:rounded-full file:border-0 file:bg-[#211f1b] file:px-5 file:py-2.5 file:text-sm file:font-semibold file:text-white"
        />

        <Button onClick={upload} disabled={busy}>
          {busy ? "Wird übertragen …" : card?.fileName ? "PDF ersetzen" : "PDF hochladen"}
        </Button>

        {card?.fileName && (
          <>
            <a
              href={`/karten/${slug}`}
              target="_blank"
              rel="noopener noreferrer"
              className="text-sm font-semibold underline underline-offset-4"
            >
              PDF ansehen
            </a>

            <button
              type="button"
              onClick={removeFile}
              disabled={busy}
              className="text-sm font-semibold text-red-700 underline underline-offset-4 disabled:opacity-50"
            >
              PDF entfernen
            </button>
          </>
        )}
      </div>

      <p className="mt-5 text-xs leading-5 text-[#756f64]">
        Eine zusammenhängende PDF für die gesamte Karte, höchstens{" "}
        {MAX_PDF_BYTES / 1024 / 1024} MB. Beim Hochladen wird geprüft, ob es
        sich wirklich um eine PDF handelt. Eine neue Datei ersetzt die
        bisherige sofort –{" "}
        <a
          href={publicHref}
          target="_blank"
          rel="noopener noreferrer"
          className="underline underline-offset-2"
        >
          auf der Website
        </a>{" "}
        ist danach die neue Fassung abrufbar.
      </p>
    </div>
  );
}

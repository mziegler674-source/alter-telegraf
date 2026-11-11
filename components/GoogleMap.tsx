"use client";

import { useState } from "react";

import { ANSCHRIFT, BETRIEB } from "@/lib/site";

// Der Kartenausschnitt wird erst nach einem Klick geladen.
//
// Ein eingebetteter iframe baut die Verbindung zu Google schon beim Anzeigen
// der Seite auf und uebertraegt dabei die IP-Adresse des Gastes - ohne dass
// er gefragt wurde. Deshalb steht hier zuerst nur eine Flaeche mit einer
// Schaltflaeche; die Karte kommt auf Wunsch.
//
// Wer die Karte nicht laden will, kommt ueber den Verweis auf Google Maps
// oder ueber die Adresse genauso ans Ziel.

const EINBETTUNG =
  "https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2716.967292200588!2d15.436336976710377!3d47.080105024185706!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x476e35853eede0f9%3A0x3c43408b39d9d434!2sHotel%20Alter%20Telegraf!5e0!3m2!1sde!2sat!4v1789086326463!5m2!1sde!2sat";

const ROUTE = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(
  `${BETRIEB.name} ${ANSCHRIFT.strasse} ${ANSCHRIFT.plz} ${ANSCHRIFT.stadt}`
)}`;

export default function GoogleMap() {
  const [geladen, setGeladen] = useState(false);

  if (geladen) {
    return (
      <div className="h-full w-full">
        <iframe
          src={EINBETTUNG}
          width="100%"
          height="100%"
          style={{ border: 0, minHeight: "320px" }}
          allowFullScreen
          loading="lazy"
          referrerPolicy="strict-origin-when-cross-origin"
          title={`${BETRIEB.name} auf Google Maps`}
        />
      </div>
    );
  }

  return (
    <div className="flex h-full min-h-[320px] w-full flex-col items-center justify-center gap-5 bg-[#2b2822] px-6 py-10 text-center">
      <div>
        <p className="font-serif text-xl text-white">
          {ANSCHRIFT.strasse}, {ANSCHRIFT.plz} {ANSCHRIFT.stadt}
        </p>

        <p className="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-white/55">
          Die Karte wird von Google geladen. Dabei erhält Google Ihre
          IP-Adresse. Sie wird erst geladen, wenn Sie es möchten.
        </p>
      </div>

      <div className="flex flex-wrap items-center justify-center gap-3">
        <button
          type="button"
          onClick={() => setGeladen(true)}
          className="rounded-full bg-[#d8c39a] px-6 py-3 text-sm font-bold uppercase tracking-wider text-[#211f1b] transition hover:bg-[#eadbbd]"
        >
          Karte laden
        </button>

        <a
          href={ROUTE}
          target="_blank"
          rel="noreferrer noopener"
          className="rounded-full border border-white/30 px-6 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:border-[#d8c39a] hover:text-[#d8c39a]"
        >
          In Google Maps öffnen
        </a>
      </div>
    </div>
  );
}

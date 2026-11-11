import "server-only";

import { NextResponse } from "next/server";

import { HttpError, handle, readBody } from "@/lib/admin-api";
import { callerIdentifier, consumeRateLimit } from "@/lib/rate-limit";
import type { BedType } from "@/lib/hotel/availability";
import {
  createBooking,
  parseGuest,
  parseStayQuery,
} from "@/lib/hotel/booking-service";

// Erstellt eine Online-Buchung. Alles wird serverseitig erneut geprueft:
// Zeitraum, Belegung, Verfuegbarkeit, Bettart und Preis. Werte aus dem
// Frontend werden nie uebernommen.

// Grenzen gegen den Missbrauch der Buchungsstrecke. Jede Buchung belegt
// ein Zimmer, loest eine Bestaetigung aus und kann eine Kartengarantie
// anfordern. Ohne Zaehlung liesse sich das Haus in einer Schleife
// ausbuchen, ohne dass je jemand anreist.
//
// Zwei Merkmale, weil jedes fuer sich umgangen werden kann. Die Werte
// lassen mehrere Zimmer in einem Anlauf und einen zweiten Versuch nach
// einer abgelehnten Karte zu.
const LIMIT_AUFRUFER = { limit: 8, windowSeconds: 900 };
const LIMIT_ADRESSE = { limit: 5, windowSeconds: 900 };

export async function POST(request: Request) {
  return handle("Hotel booking", async () => {
    const aufrufer = consumeRateLimit(
      "buchung-aufrufer",
      callerIdentifier(request),
      LIMIT_AUFRUFER
    );

    if (!aufrufer.allowed) {
      throw new HttpError(
        429,
        "Zu viele Buchungsversuche. Bitte in einigen Minuten erneut versuchen oder rufen Sie das Hotel an: +43 316 686558.",
        { retryAfterSeconds: aufrufer.retryAfterSeconds }
      );
    }

    const body = await readBody(request);

    const stay = parseStayQuery(body);
    const guest = parseGuest((body.guest ?? {}) as Record<string, unknown>);

    const roomTypeId = Number(body.roomTypeId);

    if (!Number.isInteger(roomTypeId) || roomTypeId < 1) {
      throw new HttpError(400, "Bitte eine Zimmerart wählen.");
    }

    // Erst nach der Pruefung der Eingaben zaehlen: Ein Formularfehler darf
    // das Limit nicht verbrauchen.
    const adresse = consumeRateLimit("buchung-adresse", guest.email, LIMIT_ADRESSE);

    if (!adresse.allowed) {
      throw new HttpError(
        429,
        "Für diese E-Mail-Adresse liegen bereits mehrere Buchungsversuche vor. Bitte in einigen Minuten erneut versuchen oder rufen Sie das Hotel an: +43 316 686558.",
        { retryAfterSeconds: adresse.retryAfterSeconds }
      );
    }

    const booking = await createBooking({
      stay,
      roomTypeId,
      bedType: String(body.bedType ?? "") as BedType,
      guest,
      acceptedTerms: body.acceptedTerms === true,
      acceptedPrivacy: body.acceptedPrivacy === true,
      // Nur die Referenz der Kartenhinterlegung. Sie wird serverseitig beim
      // Anbieter nachgeprueft, bevor eine Buchung entsteht.
      cardSetupRef: typeof body.cardSetupRef === "string" ? body.cardSetupRef : null,
      // Nur zum Vergleich: Weicht der Betrag von der Serverrechnung ab,
      // entsteht keine Buchung, sondern ein Hinweis mit dem neuen Preis.
      expectedTotal: typeof body.expectedTotal === "string" ? body.expectedTotal : null,
      // Streuwert der angezeigten Stornobedingungen. Nur zum Vergleich: Der
      // Server rechnet seinen eigenen aus dem eingefrorenen Text.
      acceptedPolicyHash:
        typeof body.acceptedPolicyHash === "string" ? body.acceptedPolicyHash : null,
    });

    return NextResponse.json({ booking }, { status: 201 });
  });
}

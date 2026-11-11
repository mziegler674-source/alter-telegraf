import { NextResponse } from "next/server";
import bcrypt from "bcryptjs";

import { db } from "@/prisma/db";
import { createSession } from "@/lib/auth";
import { callerIdentifier, consumeRateLimit } from "@/lib/rate-limit";

// Grenzen gegen das Durchprobieren von Passwoertern. Vorher war dieser
// Endpunkt unbegrenzt aufrufbar - bei einem Konto, das Buchungen, Preise
// und Gastdaten verwaltet, ist das die naheliegendste Angriffsflaeche.
//
// Zwei Merkmale, weil jedes fuer sich umgangen werden kann:
//
//   je Aufrufer:  bremst die Schleife von einer Adresse,
//   je Konto:     bremst die Streuung ueber viele Adressen gegen EIN Konto.
//
// Die Werte lassen Tippfehler und einen zweiten Anlauf zu, aber kein
// Durchprobieren. Was dieser Schutz nicht leistet, steht in
// lib/rate-limit.ts: Er zaehlt je Instanz, nicht global.
const LIMIT_AUFRUFER = { limit: 10, windowSeconds: 600 };
const LIMIT_KONTO = { limit: 5, windowSeconds: 600 };

// Vergleichswert fuer eine unbekannte E-Mail-Adresse. Es ist der Streuwert
// eines Zufallswertes, gehoert zu keinem Konto und ist kein Geheimnis.
//
// Er muss ein GUELTIGER bcrypt-Streuwert sein: Bei einem fehlerhaften Wert
// kehrt der Vergleich sofort zurueck, und genau der Zeitunterschied, der
// hier verdeckt werden soll, waere wieder messbar (geprueft: 0 ms gegen
// 230 ms je Vergleich).
const VERGLEICHSWERT =
  "$2b$12$Qog7cQAiJHgJamMYUoDmEu7KGciZuvav5arRUnmJPRZvzlxYo19mK";

function zuViele(retryAfterSeconds: number) {
  return NextResponse.json(
    { error: "Zu viele Anmeldeversuche. Bitte in einigen Minuten erneut versuchen." },
    { status: 429, headers: { "Retry-After": String(retryAfterSeconds) } }
  );
}

export async function POST(request: Request) {
  try {
    // Vor dem Lesen des Koerpers zaehlen: Ein abgewiesener Versuch soll
    // keine Datenbankabfrage und keinen bcrypt-Vergleich ausloesen.
    const aufrufer = consumeRateLimit(
      "anmeldung-aufrufer",
      callerIdentifier(request),
      LIMIT_AUFRUFER
    );

    if (!aufrufer.allowed) {
      return zuViele(aufrufer.retryAfterSeconds);
    }

    const body = await request.json();

    const email =
      typeof body.email === "string" ? body.email.trim().toLowerCase() : "";

    const password =
      typeof body.password === "string" ? body.password : "";

    if (!email || !password) {
      return NextResponse.json(
        { error: "E-Mail und Passwort sind erforderlich." },
        { status: 400 }
      );
    }

    const konto = consumeRateLimit("anmeldung-konto", email, LIMIT_KONTO);

    if (!konto.allowed) {
      return zuViele(konto.retryAfterSeconds);
    }

    const user = await db.orm.public.User.first({
        email,
      });

    // Auch ohne Treffer wird verglichen. Sonst antwortet der Endpunkt bei
    // einer unbekannten Adresse messbar schneller und verraet damit,
    // welche Adressen es gibt.
    const passwordValid = await bcrypt.compare(
      password,
      user?.passwordHash ?? VERGLEICHSWERT
    );

    if (!user || !passwordValid) {
      return NextResponse.json(
        { error: "E-Mail oder Passwort ist falsch." },
        { status: 401 }
      );
    }

    const token = await createSession(user.id);

    const response = NextResponse.json({
      success: true,
    });

    response.cookies.set("session", token, {
      httpOnly: true,
      secure: process.env.NODE_ENV === "production",
      sameSite: "lax",
      path: "/",
      maxAge: 60 * 60 * 24 * 7,
    });

    return response;
  } catch (error) {
    console.error("Login error:", error);

    return NextResponse.json(
      { error: "Ein interner Fehler ist aufgetreten." },
      { status: 500 }
    );
  }
}

import "server-only";

import { createHash } from "node:crypto";

import { readStripeEvent, verifyStripeSignature } from "./stripe-webhook";
import {
  PaymentError,
  type PaymentProvider,
  type StoredCard,
  type WebhookEvent,
} from "./provider";

// Stripe-Anbindung ueber die REST-API. Bewusst ohne zusaetzliche
// Abhaengigkeit: Der Umfang ist klein, und so bleibt nachvollziehbar, was
// ueber die Leitung geht.
//
// Die Karte wird als Zahlungsmethode HINTERLEGT (SetupIntent), nicht als
// Autorisierung gehalten. Eine Kartenautorisierung verfaellt nach wenigen
// Tagen und taugt deshalb nicht als Garantie fuer eine Buchung, die Wochen
// in der Zukunft liegt.

const API = "https://api.stripe.com/v1";

/** Kurzer, stabiler Fingerabdruck fuer Idempotenzschluessel. */
const fingerabdruck = (wert: string) =>
  createHash("sha256").update(wert.trim().toLowerCase(), "utf8").digest("hex").slice(0, 32);

/**
 * Zeitfenster fuer den Idempotenzschluessel des SetupIntent.
 *
 * Zwei Anfragen, die sich ueberholen, fallen in dasselbe Fenster und
 * ergeben denselben Vorgang. Ein spaeterer, absichtlicher zweiter Anlauf
 * faellt in ein anderes und bekommt einen eigenen.
 */
const FENSTER_MS = 15_000;

const warte = (ms: number) => new Promise((fertig) => setTimeout(fertig, ms));

/** Formulardaten flach kodieren, wie Stripe sie erwartet. */
function encode(data: Record<string, string | number | undefined>) {
  const params = new URLSearchParams();

  for (const [key, value] of Object.entries(data)) {
    if (value !== undefined) params.append(key, String(value));
  }

  return params.toString();
}

export class StripeProvider implements PaymentProvider {
  readonly name = "stripe";

  constructor(
    private readonly secretKey: string,
    private readonly publishableKey: string,
    private readonly webhookSecret: string
  ) {}

  private async call(
    pfad: string,
    data?: Record<string, string | number | undefined>,
    idempotencyKey?: string
  ) {
    const response = await fetch(`${API}${pfad}`, {
      method: data ? "POST" : "GET",
      headers: {
        Authorization: `Bearer ${this.secretKey}`,
        ...(data ? { "Content-Type": "application/x-www-form-urlencoded" } : {}),
        ...(idempotencyKey ? { "Idempotency-Key": idempotencyKey } : {}),
      },
      body: data ? encode(data) : undefined,
    });

    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
      // Die Meldung des Anbieters kann Kartenhinweise enthalten, aber nie
      // vollstaendige Kartendaten. Trotzdem wird sie gekuerzt weitergegeben.
      const grund = typeof body?.error?.message === "string" ? body.error.message : "unbekannt";

      throw new PaymentError(`Stripe (${pfad}): ${grund.slice(0, 200)}`);
    }

    return body;
  }

  /**
   * Wie `call`, liefert aber null, wenn der Anbieter den Datensatz nicht
   * kennt. Eine erfundene oder abgelaufene Kennung ist kein Stoerfall des
   * Anbieters, sondern eine ungueltige Eingabe - sie darf keinen 502
   * ausloesen.
   */
  private async callOptional(pfad: string) {
    const response = await fetch(`${API}${pfad}`, {
      headers: { Authorization: `Bearer ${this.secretKey}` },
    });

    const body = await response.json().catch(() => ({}));

    if (response.status === 404 || body?.error?.code === "resource_missing") {
      return null;
    }

    if (!response.ok) {
      const grund = typeof body?.error?.message === "string" ? body.error.message : "unbekannt";

      throw new PaymentError(`Stripe (${pfad}): ${grund.slice(0, 200)}`);
    }

    return body;
  }

  /**
   * Beginnt die Kartenhinterlegung - und zwar WIEDERHOLBAR.
   *
   * Frueher legte jeder Aufruf einen neuen Kunden und einen neuen
   * SetupIntent an. Das Kartenfeld im Browser startet aber mehrfach: React
   * haengt Komponenten in der Entwicklung absichtlich zweimal ein, ein Gast
   * laedt die Seite neu, oder er aendert noch seinen Namen. So entstanden
   * verwaiste Kunden ohne Karte - und wer sie im Dashboard oeffnete, sah
   * eine Kundenansicht ohne Zahlungsmethode.
   *
   * Deshalb wird hier nichts blind angelegt, sondern zuerst gesucht:
   *
   *   1. Gibt es zu dieser E-Mail schon einen Kunden? Dann den aeltesten -
   *      das ist bei wiederholten Aufrufen immer derselbe.
   *   2. Hat dieser Kunde schon einen SetupIntent, der noch auf eine Karte
   *      wartet? Dann den.
   *
   * Angelegt wird nur, was fehlt. Die Entscheidung liegt damit auf dem
   * Server und nicht in der Annahme, der Browser rufe genau einmal auf.
   */
  async startCardSetup(input: { email: string; name: string; reference: string }) {
    const customer = await this.findeOderLegeKundenAn(input);
    // Die Referenz des Aufrufers wird bewusst NICHT an Stripe
    // weitergereicht: Sie traegt einen Zeitstempel und waere bei jedem
    // Aufruf anders - ein Idempotenzschluessel vertraegt das nicht. Der
    // Vorgang bekommt stattdessen eine aus seinen eigenen Merkmalen
    // abgeleitete, wiederholbare Kennung.
    void input.reference;

    const setupIntent = await this.findeOderLegeSetupIntentAn(String(customer.id));

    return {
      clientSecret: setupIntent.client_secret as string,
      publishableKey: this.publishableKey,
      customerRef: customer.id as string,
    };
  }

  /** Den Kunden zu dieser E-Mail - vorhanden oder neu. */
  private async findeOderLegeKundenAn(input: {
    email: string;
    name: string;
    reference: string;
  }) {
    // Stripe sucht auf genaue Uebereinstimmung der E-Mail. Gewaehlt wird
    // der AELTESTE Treffer - so faellt die Wahl bei wiederholten Aufrufen
    // stets auf denselben Kunden, auch wenn aus frueheren Durchlaeufen
    // mehrere existieren.
    const vorhanden = await this.sucheKundeNachEMail(input.email);

    if (vorhanden) return vorhanden;

    // Suchen und dann anlegen ist NICHT atomar: Zwei gleichzeitige
    // Anfragen finden beide nichts und legen beide an - im Testlauf
    // nachgewiesen. Der Idempotenzschluessel schliesst diese Luecke, weil
    // Stripe bei gleichem Schluessel denselben Kunden zurueckgibt statt
    // einen zweiten anzulegen.
    //
    // Der Schluessel haengt allein an der E-Mail und ist damit fuer jede
    // Wiederholung derselbe. Stripe vergisst ihn nach 24 Stunden; danach
    // greift wieder die Suche oben.
    try {
      // WICHTIG: Ein Idempotenzschluessel darf nur mit IMMER GLEICHEN
      // Parametern verwendet werden - sonst weist Stripe ihn ab. Die
      // Referenz des Aufrufers enthaelt einen Zeitstempel und waere damit
      // bei jedem Aufruf anders. Sie gehoert deshalb nicht hierher,
      // sondern an den SetupIntent: Dort beschreibt sie ohnehin den
      // einzelnen Vorgang, waehrend der Kunde dem Gast dauerhaft gehoert.
      //
      // Der Name geht in den Schluessel ein, damit auch er zu den
      // gleichbleibenden Parametern passt. Weil die Suche oben vorher
      // laeuft, entsteht dadurch kein zweiter Kunde: Ein vorhandener wird
      // gefunden, bevor es zu diesem Aufruf kommt.
      //
      // Das Zeitfenster im Schluessel ist wichtig: Stripe merkt sich eine
      // Antwort 24 Stunden lang. Ohne Fenster bekaeme ein spaeterer Aufruf
      // einen Kunden zurueck, den es womoeglich gar nicht mehr gibt -
      // etwa weil er geloescht wurde. Die Folge waere "No such customer"
      // beim naechsten Schritt. Das Fenster ist gerade lang genug, um
      // gleichzeitige Anfragen zusammenzufuehren, und kurz genug, um
      // keinen veralteten Stand zu konservieren.
      return await this.call(
        "/customers",
        {
          email: input.email,
          name: input.name,
        },
        `kunde-${fingerabdruck(`${input.email}|${input.name}`)}-${Math.floor(
          Date.now() / FENSTER_MS
        )}`
      );
    } catch (fehler) {
      // Stripe weist einen zweiten Aufruf mit demselben Schluessel ab,
      // SOLANGE der erste noch laeuft. Dann war eine gleichzeitige Anfrage
      // schneller - und ihr Kunde ist gleich da. Also kurz warten und noch
      // einmal suchen, statt den Gast mit einem Fehler stehen zu lassen.
      const gefunden = await this.sucheKundeNachEMail(input.email, 3);

      if (gefunden) return gefunden;

      throw fehler;
    }
  }

  /** Sucht den Kunden, bei Bedarf mit kurzen Wiederholungen. */
  private async sucheKundeNachEMail(email: string, versuche = 1) {
    for (let i = 0; i < versuche; i++) {
      if (i > 0) await warte(300);

      const suche = await this.call(
        `/customers?email=${encodeURIComponent(email)}&limit=100`
      );

      const treffer = ((suche.data as Record<string, unknown>[] | undefined) ?? [])
        .filter((k) => k.deleted !== true)
        .sort((a, b) => Number(a.created ?? 0) - Number(b.created ?? 0));

      if (treffer.length > 0) return treffer[0];
    }

    return null;
  }

  /**
   * Ein SetupIntent, der noch auf eine Karte wartet - vorhanden oder neu.
   *
   * Ein bereits abgeschlossener (`succeeded`) wird NICHT wiederverwendet:
   * Er laesst sich nicht erneut bestaetigen, und eine vorhandene Garantie
   * darf durch einen neuen Versuch nicht ueberschrieben werden. Fuer eine
   * zweite Karte entsteht dann ein eigener Vorgang.
   */
  private async findeOderLegeSetupIntentAn(customerId: string) {
    const suche = await this.call(
      `/setup_intents?customer=${encodeURIComponent(customerId)}&limit=100`
    );

    const offen = ((suche.data as Record<string, unknown>[] | undefined) ?? []).find(
      (s) => s.status === "requires_payment_method" && s.usage === "off_session"
    );

    if (offen && typeof offen.client_secret === "string") return offen;

    // Zahlungsarten verwaltet Stripe inzwischen im Dashboard des Kontos;
    // `payment_method_types` wird von der aktuellen API-Version abgelehnt.
    // `allow_redirects: never` haelt Verfahren mit Weiterleitung heraus -
    // eine Garantie soll den Gast nicht aus der Buchungsstrecke fuehren.
    //
    // Dass am Ende wirklich eine KARTE hinterlegt ist, prueft
    // `confirmCardSetup` selbst. Darauf verlassen wir uns, nicht auf die
    // Einstellungen im Dashboard.
    // Dasselbe Zeitfenster -> derselbe Vorgang. Siehe FENSTER_MS.
    const schluessel = `setup-${fingerabdruck(customerId)}-${Math.floor(
      Date.now() / FENSTER_MS
    )}`;

    try {
      return await this.call(
        "/setup_intents",
        {
          customer: customerId,
          usage: "off_session",
          "automatic_payment_methods[enabled]": "true",
          "automatic_payment_methods[allow_redirects]": "never",
          // Auch hier muessen die Parameter zum Schluessel passen: Die
          // Referenz des Aufrufers traegt einen Zeitstempel und waere bei
          // zwei Aufrufen im selben Fenster verschieden. Vermerkt wird
          // deshalb der Schluessel selbst - er benennt den Vorgang
          // eindeutig und ist fuer beide Aufrufe derselbe.
          "metadata[reference]": schluessel,
        },
        schluessel
      );
    } catch (fehler) {
      // Wie beim Kunden: Eine gleichzeitige Anfrage war schneller.
      for (let i = 0; i < 3; i++) {
        await warte(300);

        const nochmal = await this.call(
          `/setup_intents?customer=${encodeURIComponent(customerId)}&limit=100`
        );

        const treffer = ((nochmal.data as Record<string, unknown>[] | undefined) ?? []).find(
          (s) => s.status === "requires_payment_method" && typeof s.client_secret === "string"
        );

        if (treffer) return treffer;
      }

      throw fehler;
    }
  }

  async confirmCardSetup(setupRef: string) {
    // Nur Kennungen von Stripe annehmen. Ohne das landet jede Eingabe des
    // Browsers im Pfad der Anfrage.
    if (!/^seti_[A-Za-z0-9_]+$/.test(setupRef)) return null;

    // Kunde und Zahlungsmethode in einem Aufruf mitladen: Die E-Mail haengt
    // am Kunden, die Art an der Methode - beides wird hier gebraucht.
    const setupIntent = await this.callOptional(
      `/setup_intents/${encodeURIComponent(setupRef)}` +
        "?expand[]=customer&expand[]=payment_method"
    );

    if (!setupIntent) return null;
    if (setupIntent.status !== "succeeded") return null;
    if (!setupIntent.customer || !setupIntent.payment_method) return null;

    const kunde = setupIntent.customer as Record<string, unknown> | string;
    const methode = setupIntent.payment_method as Record<string, unknown> | string;

    const customerRef = typeof kunde === "string" ? kunde : String(kunde.id);
    const methodRef = typeof methode === "string" ? methode : String(methode.id);

    // Es muss eine KARTE sein. Eine Garantie, die sich nicht spaeter
    // belasten laesst, waere keine - und was das Dashboard anbietet, liegt
    // nicht in unserer Hand.
    const art = typeof methode === "string" ? null : String(methode.type ?? "");

    if (art !== null && art !== "card") return null;

    const customerEmail =
      typeof kunde === "string" || typeof kunde.email !== "string"
        ? null
        : kunde.email;

    const metadata = (setupIntent.metadata as Record<string, string> | undefined) ?? {};

    // Marke und letzte vier Stellen stehen an der bereits erweitert
    // geladenen Zahlungsmethode - es braucht keinen zusaetzlichen Aufruf.
    const karte =
      typeof methode === "string"
        ? null
        : ((methode.card as Record<string, unknown> | undefined) ?? null);

    return {
      customerRef,
      methodRef,
      customerEmail,
      reference: typeof metadata.reference === "string" ? metadata.reference : null,
      cardBrand: typeof karte?.brand === "string" ? karte.brand : null,
      cardLast4: typeof karte?.last4 === "string" ? karte.last4 : null,
    };
  }

  async chargeStoredCard(input: {
    card: StoredCard;
    amountInCents: number;
    currency: string;
    description: string;
    idempotencyKey: string;
  }) {
    // Stripe meldet BEIDE Fehlschlaege als HTTP 402 mit einem Fehlerobjekt,
    // nicht als Antwort mit abweichendem Status. Geprueft am 20.10.2026 im
    // Testmodus: eine abgelehnte Karte ergibt code "card_declined" mit
    // payment_intent.status "requires_payment_method".
    //
    // Deshalb wird hier NICHT geworfen: Eine abgelehnte oder
    // bestaetigungspflichtige Belastung ist ein fachliches Ergebnis, kein
    // Stoerfall des Anbieters. Geworfen wird nur, wenn gar keine Aussage
    // vorliegt - dann weiss der Aufrufer nichts und darf nichts annehmen.
    const antwort = await fetch(`${API}/payment_intents`, {
      method: "POST",
      headers: {
        Authorization: `Bearer ${this.secretKey}`,
        "Content-Type": "application/x-www-form-urlencoded",
        "Idempotency-Key": input.idempotencyKey,
      },
      body: encode({
        amount: input.amountInCents,
        currency: input.currency.toLowerCase(),
        customer: input.card.customerRef,
        payment_method: input.card.methodRef,
        off_session: "true",
        confirm: "true",
        description: input.description,
      }),
    });

    const body = await antwort.json().catch(() => ({}));

    if (antwort.ok) {
      const status = String(body.status);

      return {
        chargeRef: String(body.id),
        succeeded: status === "succeeded",
        status,
        outcome:
          status === "succeeded"
            ? ("SUCCEEDED" as const)
            : status === "requires_action" || status === "requires_confirmation"
              ? ("REQUIRES_ACTION" as const)
              : ("DECLINED" as const),
        code: null,
      };
    }

    const fehler = (body?.error ?? {}) as {
      code?: string;
      message?: string;
      payment_intent?: { id?: string; status?: string };
    };

    const intentId = fehler.payment_intent?.id;

    // Ohne Kennung der Belastung laesst sich nichts zuordnen und nichts
    // festhalten - das ist ein echter Stoerfall.
    if (!intentId) {
      const grund = typeof fehler.message === "string" ? fehler.message : "unbekannt";

      throw new PaymentError(`Stripe (/payment_intents): ${grund.slice(0, 200)}`);
    }

    const code = typeof fehler.code === "string" ? fehler.code : null;

    return {
      chargeRef: String(intentId),
      succeeded: false,
      status: String(fehler.payment_intent?.status ?? "unbekannt"),
      outcome:
        code === "authentication_required"
          ? ("REQUIRES_ACTION" as const)
          : ("DECLINED" as const),
      code,
    };
  }

  async releaseStoredCard(card: StoredCard) {
    await this.call(`/payment_methods/${encodeURIComponent(card.methodRef)}/detach`, {});
  }

  verifyWebhook(rawBody: string, signatureHeader: string | null): WebhookEvent | null {
    if (!verifyStripeSignature(rawBody, signatureHeader, this.webhookSecret)) {
      return null;
    }

    let event: Record<string, unknown>;

    try {
      event = JSON.parse(rawBody);
    } catch {
      return null;
    }

    return readStripeEvent(event);
  }
}

export { readStripeEvent, verifyStripeSignature };

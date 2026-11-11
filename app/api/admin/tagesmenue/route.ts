import "server-only";
import "temporal-polyfill/full/global";

import { NextResponse } from "next/server";
import { cookies } from "next/headers";

import { findMatchingTemplate } from "@/lib/menu/constants";
import { db } from "@/prisma/db";
import { ROLES, type Role } from "@/lib/admin-api";
import { verifySession } from "@/lib/auth";

const dayNumbers: Record<string, number> = {
    Dienstag: 2,
    Mittwoch: 3,
    Donnerstag: 4,
    Freitag: 5,
    Samstag: 6,
    Sonntag: 7,
};

export async function POST(request: Request) {
    try {
        // Session prüfen
        const cookieStore = await cookies();
        const token = cookieStore.get("session")?.value;

        if (!token) {
            return NextResponse.json(
                { error: "Nicht angemeldet." },
                { status: 401 }
            );
        }

        const session = await verifySession(token);

        if (!session) {
            return NextResponse.json(
                { error: "Ungültige Session." },
                { status: 401 }
            );
        }

        // Benutzer laden
        const user = await db.orm.public.User.first({
            id: session.userId,
        });

        if (!user) {
            return NextResponse.json(
                { error: "Benutzer nicht gefunden." },
                { status: 401 }
            );
        }

        // Eine unbekannte oder leere Rolle gilt als nicht berechtigt - wie
        // in lib/admin-api.ts.
        if (!ROLES.includes(user.role as Role)) {
            return NextResponse.json(
                { error: "Für diesen Bereich fehlt die Berechtigung." },
                { status: 403 }
            );
        }

        // Request-Daten lesen
        const body = await request.json();

        const selectedDay =
            typeof body.selectedDay === "string"
                ? body.selectedDay
                : "";

        const dish =
            typeof body.dish === "string"
                ? body.dish.trim()
                : "";

        const description =
            typeof body.description === "string"
                ? body.description.trim()
                : "";

        const price =
            typeof body.price === "string"
                ? body.price.trim()
                : "";

        const visible = Boolean(body.visible);

        const weekday = dayNumbers[selectedDay];

        // Eingaben prüfen
        if (!weekday) {
            return NextResponse.json(
                { error: "Ungültiger Wochentag." },
                { status: 400 }
            );
        }

        if (!dish) {
            return NextResponse.json(
                { error: "Bitte ein Gericht eingeben." },
                { status: 400 }
            );
        }

        if (!price) {
            return NextResponse.json(
                { error: "Bitte einen Preis eingeben." },
                { status: 400 }
            );
        }

        // Aktuelles Tagesmenü speichern
        const menu = await db.orm.public.DailyMenu.upsert({
            create: {
                weekday,
                dish,
                description: description || null,
                price,
                visible,
                restaurantId: user.restaurantId,
            },

            update: {
                dish,
                description: description || null,
                price,
                visible,
            },

            conflictOn: {
                restaurantId: user.restaurantId,
                weekday,
            },
        });

        // Das Tagesmenue ist an dieser Stelle GESPEICHERT. Was jetzt noch
        // folgt, betrifft nur die Vorlagenliste und darf das Speichern
        // nicht nachtraeglich als gescheitert erscheinen lassen.
        //
        // Die Vorlagen werden in JavaScript verglichen und nicht ueber die
        // Abfrage: Eine fehlende Beschreibung ist NULL, und NULL ist in SQL
        // mit nichts gleich - eine Vorlage ohne Beschreibung waere sonst
        // nie wiedergefunden und bei jedem Speichern erneut angelegt worden.
        const gesuchteBeschreibung = description || null;

        const kandidaten = await db.orm.public.MenuTemplate
            .where({ restaurantId: user.restaurantId, dish })
            .select("id", "dish", "description", "price")
            .all();

        const existingTemplate = findMatchingTemplate(kandidaten, {
            dish,
            description: gesuchteBeschreibung,
            price,
        });

        if (existingTemplate) {
            // Kein Fehler: Das Menue ist gespeichert, die Vorlage bestand
            // schon und wird wiederverwendet statt ein zweites Mal angelegt.
            return NextResponse.json({
                success: true,
                templateReused: true,
                templateId: existingTemplate.id,
                message:
                    "Gespeichert. Dieses Menü war bereits als Vorlage vorhanden und wurde wiederverwendet.",
                menu,
            });
        }

        const template = await db.orm.public.MenuTemplate.create({
            dish,
            description: gesuchteBeschreibung,
            price,
            restaurantId: user.restaurantId,
        });

        return NextResponse.json({
            success: true,
            templateReused: false,
            templateId: template.id,
            menu,
        });
    } catch (error) {
        console.error("Daily menu save error:", error);

        return NextResponse.json(
            {
                error:
                    "Das Tagesmenü konnte nicht gespeichert werden.",
            },
            { status: 500 }
        );
    }
}
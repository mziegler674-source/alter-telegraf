import "server-only";

import type { ReactNode } from "react";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";

import HotelAdminShell from "@/components/hotel-admin/HotelAdminShell";
import { verifySession } from "@/lib/auth";
import { db } from "@/prisma/db";

/**
 * Die Hotelverwaltung aendert Buchungen, Preise und Stornobedingungen und
 * ist deshalb der Rolle "admin" vorbehalten - dieselbe Grenze, die
 * requireHotelAdmin() auf der API-Seite zieht.
 *
 * Ohne diese Pruefung bekaeme ein Konto der Rolle "employee" die Seiten
 * zu sehen, aber von jeder Abfrage eine 403 - also eine Oberflaeche ohne
 * Inhalt. Die Anmeldung selbst prueft bereits app/admin/layout.tsx.
 */
export default async function HotelAdminLayout({ children }: { children: ReactNode }) {
  const cookieStore = await cookies();
  const token = cookieStore.get("session")?.value;
  const session = token ? await verifySession(token) : null;
  const user = session ? await db.orm.public.User.first({ id: session.userId }) : null;

  if (!user) {
    redirect("/login");
  }

  if (user.role !== "admin") {
    redirect("/admin");
  }

  return <HotelAdminShell>{children}</HotelAdminShell>;
}

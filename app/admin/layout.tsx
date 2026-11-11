import "server-only";

import type { ReactNode } from "react";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";

import { ROLES, type Role } from "@/lib/admin-api";
import { verifySession } from "@/lib/auth";
import { db } from "@/prisma/db";

/**
 * Schuetzt den gesamten Verwaltungsbereich.
 *
 * Es genuegt nicht, das Sitzungstoken zu pruefen: Es ist sieben Tage
 * gueltig und bleibt es auch, wenn das Konto inzwischen entfernt oder
 * seine Rolle entzogen wurde. Deshalb wird das Konto bei jedem Aufruf
 * geladen und seine Rolle geprueft - genau wie in requireAdmin() auf der
 * API-Seite. Eine unbekannte Rolle gilt als nicht berechtigt.
 */
export default async function AdminLayout({
  children,
}: {
  children: ReactNode;
}) {
  const cookieStore = await cookies();
  const token = cookieStore.get("session")?.value;

  if (!token) {
    redirect("/login");
  }

  const session = await verifySession(token);

  if (!session) {
    redirect("/login");
  }

  const user = await db.orm.public.User.first({ id: session.userId });

  if (!user || !ROLES.includes(user.role as Role)) {
    redirect("/login");
  }

  return children;
}

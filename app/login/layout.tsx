import type { Metadata } from "next";
import type { ReactNode } from "react";

// Die Anmeldeseite ist eine Client-Komponente; die Metadaten kommen deshalb
// von hier. Sie gehoert in keinen Suchindex.
export const metadata: Metadata = {
  title: "Anmeldung",
  robots: { index: false, follow: false },
};

export default function LoginLayout({ children }: { children: ReactNode }) {
  return children;
}

import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  async redirects() {
    return [
      // Der Bereich heisst jetzt Gassenverkauf. Die alte Adresse bleibt
      // gueltig und leitet dauerhaft weiter, damit bestehende Links,
      // Lesezeichen und Suchmaschineneintraege nicht ins Leere laufen.
      {
        source: "/restaurant/gaesteverkauf",
        destination: "/restaurant/gassenverkauf",
        permanent: true,
      },
      {
        source: "/admin/gaesteverkauf",
        destination: "/admin/gassenverkauf",
        permanent: true,
      },
    ];
  },
};

export default nextConfig;

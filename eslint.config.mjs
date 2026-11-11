import { defineConfig, globalIgnores } from "eslint/config";
import nextVitals from "eslint-config-next/core-web-vitals";
import nextTs from "eslint-config-next/typescript";

const eslintConfig = defineConfig([
  ...nextVitals,
  ...nextTs,
  // Override default ignores of eslint-config-next.
  globalIgnores([
    // Default ignores of eslint-config-next:
    ".next/**",
    "out/**",
    "build/**",
    "next-env.d.ts",

    // Von Prisma erzeugte Vertragsartefakte. Sie sind versioniert, damit
    // der Migrationsgraph nachvollziehbar bleibt, aber sie sind generiert:
    // Regeln fuer handgeschriebenen Code (ungenutzte Namen, leere
    // Objekttypen) gehoeren nicht darauf angewendet. Sie machten 326 der
    // 329 Lint-Befunde aus und verdeckten die echten.
    "migrations/snapshots/**",
    "prisma/contract.d.ts",
  ]),
]);

export default eslintConfig;

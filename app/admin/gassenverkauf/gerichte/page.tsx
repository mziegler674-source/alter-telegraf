import MenuEditor from "@/components/menu-admin/MenuEditor";

// Die Einzelgerichte des Gassenverkaufs. Sie stammen aus der Zeit vor der
// Gassenkarte. Gepflegt wird der Gassenverkauf jetzt ueber die PDF unter
// /admin/gassenverkauf; diese Liste bleibt erreichbar, damit die bereits
// erfassten Eintraege nicht verloren gehen.
export default function GassenverkaufGerichtePage() {
  return (
    <MenuEditor
      menu="GAESTEVERKAUF"
      title="Gassenverkauf · Einzelne Gerichte"
      intro="Diese Liste wird auf der Website nur angezeigt, solange keine Gassenkarte als PDF hinterlegt ist. Die Einträge bleiben erhalten."
      publicHref="/restaurant/gassenverkauf"
    />
  );
}

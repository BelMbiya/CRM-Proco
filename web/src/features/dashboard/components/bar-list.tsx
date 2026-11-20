/**
 * Classement en barres horizontales (une seule série : pas de légende, le titre la nomme).
 * Valeur toujours écrite en texte à droite : la longueur aide, le nombre fait foi.
 */
export function BarList({
  items,
  format = (value) => String(value),
  empty = "Aucune donnée sur la période.",
}: {
  items: { key: string; label: React.ReactNode; value: number }[];
  format?: (value: number) => string;
  empty?: string;
}) {
  if (items.length === 0) return <p className="py-6 text-center text-sm text-muted-foreground">{empty}</p>;

  const max = Math.max(1, ...items.map((item) => item.value));

  return (
    <ul className="grid gap-2.5">
      {items.map((item) => (
        <li key={item.key} className="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 text-sm">
          <span className="truncate">{item.label}</span>
          <svg viewBox="0 0 100 8" preserveAspectRatio="none" className="h-2 w-full" aria-hidden>
            <rect x={0} y={0} width={100} height={8} rx={2} className="fill-muted" />
            {item.value > 0 && (
              <rect
                x={0}
                y={0}
                width={Math.max(1.5, (item.value / max) * 100)}
                height={8}
                rx={2}
                className="fill-series-1"
              />
            )}
          </svg>
          <span className="text-right font-medium tabular-nums">{format(item.value)}</span>
        </li>
      ))}
    </ul>
  );
}

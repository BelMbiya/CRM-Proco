"use client";

import { PauseIcon, PhoneIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";

import { Button } from "@/components/ui/button";

import { secondsLeft } from "../call";

/**
 * Pause entre deux appels enchaînés : « Appel suivant dans 5 s ». Toute action de l'agent ailleurs
 * (clic, touche) ou un onglet masqué annule : un appel ne part jamais pendant qu'il fait autre chose.
 * Le déclenchement n'a lieu qu'une fois, même si l'écran se redessine.
 */
export function NextCallCountdown({
  deadline,
  onElapsed,
  onCancel,
}: {
  deadline: number;
  onElapsed: () => void;
  onCancel: () => void;
}) {
  const [now, setNow] = useState(() => Date.now());
  const fired = useRef(false);
  const root = useRef<HTMLDivElement>(null);
  const left = secondsLeft(deadline, now);

  useEffect(() => {
    const timer = window.setInterval(() => {
      const current = Date.now();
      setNow(current);
      if (!fired.current && secondsLeft(deadline, current) === 0) {
        fired.current = true;
        window.clearInterval(timer);
        onElapsed();
      }
    }, 250);
    return () => window.clearInterval(timer);
  }, [deadline, onElapsed]);

  useEffect(() => {
    const elsewhere = (event: Event) => {
      if (event.target instanceof Node && root.current?.contains(event.target)) return;
      onCancel();
    };
    const hidden = () => {
      if (document.hidden) onCancel();
    };
    window.addEventListener("pointerdown", elsewhere);
    window.addEventListener("keydown", elsewhere);
    document.addEventListener("visibilitychange", hidden);
    return () => {
      window.removeEventListener("pointerdown", elsewhere);
      window.removeEventListener("keydown", elsewhere);
      document.removeEventListener("visibilitychange", hidden);
    };
  }, [onCancel]);

  return (
    <div ref={root} className="grid justify-items-center gap-3" role="status">
      <p className="text-muted-foreground">
        Appel suivant dans <span className="font-semibold text-foreground tabular-nums">{left} s</span>
      </p>
      <div className="flex flex-wrap justify-center gap-2">
        <Button
          size="lg"
          onClick={() => {
            fired.current = true;
            onElapsed();
          }}
        >
          <PhoneIcon data-icon="inline-start" />
          Appeler maintenant
        </Button>
        <Button size="lg" variant="outline" onClick={onCancel}>
          <PauseIcon data-icon="inline-start" />
          Rester ici
        </Button>
      </div>
    </div>
  );
}

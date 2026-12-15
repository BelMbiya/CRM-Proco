"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeftIcon, CirclePlayIcon, ClockIcon, UsersIcon } from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo, useRef, useState } from "react";

import { PageHeader } from "@/components/layout/page-header";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { meQuery } from "@/features/auth/api";
import { cn } from "@/lib/utils";

import { type Guide, formatDuration, guideSearchParams, parseGuide, videoUrl, visibleGuides } from "../model";

/** Vidéos guides : catalogue filtré par les droits de l'utilisateur, lecteur avec chapitres. */
export function GuidePage() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { data: user } = useQuery(meQuery);

  const guides = useMemo(() => visibleGuides(user), [user]);
  const current = useMemo(
    () => parseGuide(new URLSearchParams(searchParams.toString()), guides),
    [searchParams, guides],
  );

  const open = useCallback(
    (slug: string | null) => {
      const query = guideSearchParams(slug).toString();
      router.push(query ? `${pathname}?${query}` : pathname, { scroll: false });
    },
    [pathname, router],
  );

  return (
    <div className="grid gap-6">
      <PageHeader
        title="Guides vidéo"
        description="Une courte vidéo commentée par opération. Sous-titres et chapitres pour aller droit à l'étape voulue."
      />

      {current && <GuidePlayer key={current.slug} guide={current} onClose={() => open(null)} />}

      <section aria-label="Toutes les vidéos" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {guides.map((guide) => (
          <GuideCard
            key={guide.slug}
            guide={guide}
            active={guide.slug === current?.slug}
            onOpen={() => open(guide.slug)}
          />
        ))}
      </section>
    </div>
  );
}

function GuideCard({ guide, active, onOpen }: { guide: Guide; active: boolean; onOpen: () => void }) {
  return (
    <button
      type="button"
      onClick={onOpen}
      aria-current={active ? "true" : undefined}
      className={cn(
        "group grid overflow-hidden rounded-xl border bg-card text-left transition-colors outline-none hover:border-primary/50 focus-visible:ring-2 focus-visible:ring-ring",
        active && "border-primary ring-1 ring-primary",
      )}
    >
      <span className="relative block aspect-video overflow-hidden bg-muted">
        {/* Vignette statique (public/videos/guide) : pas d'optimisation d'image nécessaire. */}
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={videoUrl(guide, "jpg")}
          alt=""
          loading="lazy"
          decoding="async"
          className="size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
        />
        <span className="absolute inset-0 grid place-items-center bg-foreground/0 transition-colors group-hover:bg-foreground/10">
          <CirclePlayIcon className="size-12 text-white drop-shadow-md" aria-hidden />
        </span>
        <span className="absolute right-2 bottom-2 rounded-md bg-black/75 px-1.5 py-0.5 text-xs font-medium text-white tabular-nums">
          {formatDuration(guide.durationSeconds)}
        </span>
      </span>
      <span className="grid gap-1 p-4">
        <span className="font-medium">{guide.title}</span>
        <span className="text-sm text-muted-foreground">{guide.summary}</span>
        <span className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
          <UsersIcon className="size-3.5" aria-hidden />
          {guide.audience}
        </span>
      </span>
    </button>
  );
}

function GuidePlayer({ guide, onClose }: { guide: Guide; onClose: () => void }) {
  const video = useRef<HTMLVideoElement>(null);
  const [time, setTime] = useState(0);

  // Chapitre en cours : le dernier dont le début est passé.
  const activeChapter = guide.chapters.findLastIndex((chapter) => chapter.start <= time + 0.05);

  const seek = (start: number) => {
    const element = video.current;
    if (!element) return;
    element.currentTime = start;
    void element.play().catch(() => undefined);
  };

  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
        <div className="grid gap-1">
          <CardTitle className="text-lg">{guide.title}</CardTitle>
          <CardDescription className="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span className="flex items-center gap-1.5">
              <UsersIcon className="size-3.5" aria-hidden />
              {guide.audience}
            </span>
            <span className="flex items-center gap-1.5 tabular-nums">
              <ClockIcon className="size-3.5" aria-hidden />
              {formatDuration(guide.durationSeconds)}
            </span>
          </CardDescription>
        </div>
        <Button variant="outline" size="sm" onClick={onClose}>
          <ArrowLeftIcon aria-hidden />
          Toutes les vidéos
        </Button>
      </CardHeader>
      <CardContent className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        {/* Conteneur dédié : une extension (contrôle de vitesse…) peut injecter un élément à côté
            de <video> ; dans la grille, il prendrait la place de la vidéo. */}
        <div className="min-w-0">
          <video
            ref={video}
            controls
            autoPlay
            playsInline
            preload="metadata"
            poster={videoUrl(guide, "jpg")}
            onTimeUpdate={(event) => setTime(event.currentTarget.currentTime)}
            className="aspect-video w-full rounded-lg bg-black"
          >
            <source src={videoUrl(guide, "mp4")} type="video/mp4" />
            <track kind="captions" src={videoUrl(guide, "vtt")} srcLang="fr" label="Français" default />
          </video>
        </div>

        <nav aria-label="Étapes de la vidéo">
          <ol className="grid gap-1">
            {guide.chapters.map((chapter, index) => (
              <li key={chapter.start}>
                <button
                  type="button"
                  onClick={() => seek(chapter.start)}
                  aria-current={index === activeChapter ? "step" : undefined}
                  className={cn(
                    "flex w-full gap-3 rounded-md px-2 py-1.5 text-left text-sm transition-colors outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring",
                    index === activeChapter && "bg-primary/10 text-foreground",
                  )}
                >
                  <span
                    className={cn(
                      "grid size-6 shrink-0 place-items-center rounded-full border text-xs font-medium tabular-nums",
                      index === activeChapter
                        ? "border-primary bg-primary text-primary-foreground"
                        : "text-muted-foreground",
                    )}
                  >
                    {index + 1}
                  </span>
                  <span className="grid gap-0.5">
                    <span>{chapter.text}</span>
                    <span className="text-xs text-muted-foreground tabular-nums">{formatDuration(chapter.start)}</span>
                  </span>
                </button>
              </li>
            ))}
          </ol>
        </nav>
      </CardContent>
    </Card>
  );
}

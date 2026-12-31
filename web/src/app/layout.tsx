import type { Metadata, Viewport } from "next";
import { Geist, Geist_Mono } from "next/font/google";
import { cookies, headers } from "next/headers";

import { Providers } from "@/components/providers";
import { getBranding } from "@/lib/branding";
import { THEME_COOKIE, parseTheme, themeClass } from "@/lib/theme";
import { cn } from "@/lib/utils";

import "@/styles/global.css";

const geistSans = Geist({ variable: "--font-geist-sans", subsets: ["latin"], display: "swap" });
const geistMono = Geist_Mono({ variable: "--font-geist-mono", subsets: ["latin"], display: "swap" });

export async function generateMetadata(): Promise<Metadata> {
  const { companyName, faviconUrl } = await getBranding();

  return {
    title: { default: companyName, template: `%s · ${companyName}` },
    description: "Centre de relation client",
    // Icône de l'entreprise (Paramètres > Logos), sinon une icône neutre.
    icons: { icon: faviconUrl ?? "/images/app/icone.svg" },
    robots: { index: false, follow: false },
  };
}

export const viewport: Viewport = {
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#fafafb" },
    { media: "(prefers-color-scheme: dark)", color: "#1c1d22" },
  ],
};

export default async function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const [cookieStore, headerStore, branding] = await Promise.all([cookies(), headers(), getBranding()]);
  const theme = parseTheme(cookieStore.get(THEME_COOKIE)?.value);
  // Nonce CSP de la requête (posé par src/proxy.ts), transmis aux librairies qui injectent des <style>.
  const nonce = headerStore.get("x-nonce") ?? undefined;

  return (
    <html
      lang="fr"
      className={cn(geistSans.variable, geistMono.variable, themeClass(theme), "h-full")}
      // Couleurs de marque de l'instance (validées côté API et dans getBranding).
      style={
        {
          "--brand": branding.primaryColor,
          "--brand-accent": branding.accentColor ?? branding.primaryColor,
        } as React.CSSProperties
      }
      suppressHydrationWarning
    >
      <body className="min-h-full">
        <Providers initialTheme={theme} nonce={nonce}>
          {children}
        </Providers>
      </body>
    </html>
  );
}

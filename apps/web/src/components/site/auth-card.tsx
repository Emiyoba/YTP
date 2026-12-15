import Image from "next/image";
import type { ReactNode } from "react";
import { BadgeCheckIcon, GraduationCapIcon, HandCoinsIcon } from "lucide-react";

import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { site } from "@/lib/site";

/**
 * U8 (D-220 V4): beside the login and registration forms on desktop, a navy panel with the YTP mark,
 * the tagline and the platform's promises (words already used on the public pages). Hidden on phones,
 * where the form stays as it was.
 */
function BrandPanel() {
  return (
    <div aria-hidden="true" className="relative hidden overflow-hidden rounded-2xl bg-gradient-to-br from-brand-navy to-brand-navy-700 p-10 text-white lg:flex lg:flex-col">
      <div className="pointer-events-none absolute -top-24 -right-20 size-72 rounded-full bg-brand-blue/30 blur-3xl" />
      <span className="relative grid size-16 place-items-center rounded-2xl bg-white shadow-sm ring-1 ring-brand-gold/40">
        <Image src="/brand/ytp-mark-128.png" alt="" width={128} height={128} className="size-12" />
      </span>
      <p className="relative mt-8 text-sm font-semibold uppercase tracking-wider text-brand-sky">{site.name}</p>
      <p className="relative mt-2 text-3xl font-bold tracking-tight text-balance">{site.tagline}</p>
      <ul className="relative mt-auto space-y-3 pt-10 text-sm text-white/85">
        <li className="flex items-center gap-3">
          <BadgeCheckIcon className="size-5 shrink-0 text-brand-gold" />
          Organisations are verified by the YTP team before they can publish.
        </li>
        <li className="flex items-center gap-3">
          <GraduationCapIcon className="size-5 shrink-0 text-brand-gold" />
          Registration for young people is free.
        </li>
        <li className="flex items-center gap-3">
          <HandCoinsIcon className="size-5 shrink-0 text-brand-gold" />
          YTP never asks applicants for money.
        </li>
      </ul>
    </div>
  );
}

/**
 * Card layout shared by the login, registration and password pages. `brand` adds the desktop brand
 * panel (login and registration, U8).
 */
export function AuthCard({
  title,
  description,
  children,
  footer,
  brand = false,
}: {
  title: string;
  description: string;
  children: ReactNode;
  footer?: ReactNode;
  brand?: boolean;
}) {
  const card = (
    <Card className="w-full max-w-md">
      <CardHeader>
        <CardTitle>
          <h1 className="text-xl font-bold text-brand-navy">{title}</h1>
        </CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent>{children}</CardContent>
      {footer && <CardFooter className="justify-center text-sm text-muted-foreground">{footer}</CardFooter>}
    </Card>
  );

  if (!brand) {
    return <section className="flex flex-1 items-start justify-center bg-secondary/60 px-4 py-12 sm:py-16">{card}</section>;
  }

  return (
    <section className="flex flex-1 items-start justify-center bg-secondary/60 px-4 py-12 sm:py-16">
      <div className="grid w-full max-w-5xl items-stretch gap-8 lg:grid-cols-2">
        <BrandPanel />
        <div className="flex items-start justify-center lg:items-center">{card}</div>
      </div>
    </section>
  );
}

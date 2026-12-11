"use client";

import { useRouter } from "next/navigation";

import { MenteeDeclaration } from "@/components/mentorship/mentee-mentorship";

/** Asks for the adult declaration (K6), then reloads the page so it can show what needs it. */
export function DeclareThenReload() {
  const router = useRouter();
  return (
    <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
      <MenteeDeclaration onDone={() => router.refresh()} />
    </div>
  );
}

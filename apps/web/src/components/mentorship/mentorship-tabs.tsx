"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

import { WORK_TABS, workTabForHash } from "@/lib/mentorship-tabs";

/**
 * On a mentorship page: sends an old section link (`/app/mentorship/m/{id}#messages`, sent in M7.8b notices)
 * to its tab (U6b, D-220). It never fetches data.
 */
export function WorkHashForward({ mentorshipId }: { mentorshipId: string }) {
  const router = useRouter();
  useEffect(() => {
    const tab = workTabForHash(window.location.hash);
    if (tab && tab !== WORK_TABS[0].id) router.replace(`/app/mentorship/m/${mentorshipId}?tab=${tab}`);
  }, [router, mentorshipId]);
  return null;
}

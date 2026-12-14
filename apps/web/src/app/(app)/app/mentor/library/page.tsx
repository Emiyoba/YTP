import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorLibrary } from "@/components/mentorship/mentorship-library";
import { adminGet } from "@/lib/auth/admin-data";
import type { LibraryMeta, Material, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "My library" };

/** Mentor workspace, the mentor's library of materials (U5; content from M7.6a). */
export default function MentorLibraryPage() {
  return (
    <MentorPage path="/app/mentor/library" title="My library" intro="Files and links you keep to share with your mentees.">
      <LibraryLoader />
    </MentorPage>
  );
}

async function LibraryLoader() {
  const [library, topics] = await Promise.all([
    adminGet<{ data: Material[]; meta: LibraryMeta }>("/mentorship/library"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
  ]);
  if (library.status !== "ok" || topics.status !== "ok") return <MentorLoadError what="Your library" />;
  return <MentorLibrary initial={library.data.data} meta={library.data.meta} topics={topics.data.data} />;
}

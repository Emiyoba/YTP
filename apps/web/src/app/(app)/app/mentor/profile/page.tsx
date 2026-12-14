import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorProfileEditor } from "@/components/mentorship/mentor-profile-editor";
import { adminGet } from "@/lib/auth/admin-data";
import type { MentorProfileState, NamedRef, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentor profile" };

/** Mentor workspace, the mentor's own profile (U5; content from M7.2). */
export default function MentorProfilePage() {
  return (
    <MentorPage path="/app/mentor/profile" title="Mentor profile" intro="What mentees see when they look for a mentor, and when you are free." bare>
      <ProfileLoader />
    </MentorPage>
  );
}

async function ProfileLoader() {
  const [state, topics, languages, industries] = await Promise.all([
    adminGet<{ data: MentorProfileState }>("/mentorship/mentor-profile"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: NamedRef[] }>("/reference/industries"),
  ]);
  if (state.status !== "ok" || topics.status !== "ok" || languages.status !== "ok" || industries.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
        <MentorLoadError what="Your mentor profile" />
      </div>
    );
  }
  return <MentorProfileEditor initial={state.data.data} topics={topics.data.data} languages={languages.data.data} industries={industries.data.data} />;
}

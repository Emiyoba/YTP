import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorProfileEditor } from "@/components/mentorship/mentor-profile-editor";
import { adminGet } from "@/lib/auth/admin-data";
import type { MentorProfileState, NamedRef, Topic } from "@/lib/mentorship";
import { workspaceContent } from "@/lib/workspaces";

const content = workspaceContent.mentor;

export const metadata: Metadata = { title: content.title };

/** The Mentor workspace (M7.2): the mentor's own profile. Requests and sessions come in later stages. */
export default function MentorWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="mentor" path="/app/mentor">
        {(user) => (
          <>
            <WorkspaceHeading title={content.title} intro={<>Welcome, {user.first_name}. {content.intro}</>} />
            <MentorProfileLoader />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function MentorProfileLoader() {
  const [state, topics, languages, industries] = await Promise.all([
    adminGet<{ data: MentorProfileState }>("/mentorship/mentor-profile"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: NamedRef[] }>("/reference/industries"),
  ]);
  if (state.status !== "ok" || topics.status !== "ok" || languages.status !== "ok" || industries.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
        <FormMessage tone="error">Your mentor profile could not be loaded. Please reload the page.</FormMessage>
      </div>
    );
  }
  return <MentorProfileEditor initial={state.data.data} topics={topics.data.data} languages={languages.data.data} industries={industries.data.data} />;
}

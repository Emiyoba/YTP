import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MenteeMentorship } from "@/components/mentorship/mentee-mentorship";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { BlockRow, MenteeRequestsPayload, MentorshipRow, NamedRef, ProfileView, Topic } from "@/lib/mentorship";

/**
 * The mentee's mentorship content (M7.4 §4.5, D-156), shared by /app/mentorship and the Talent workspace
 * section /app/talent/mentorship (as account settings are, D-031). Render inside <Suspense>: it reads the session.
 */
export async function MenteeMentorshipContent({ next }: { next: string }) {
  await requireUser({ next });
  const [requests, mentorships, views, blocks, topics, languages, industries] = await Promise.all([
    adminGet<MenteeRequestsPayload>("/mentorship/requests"),
    adminGet<{ data: MentorshipRow[] }>("/mentorship/mentorships"),
    adminGet<{ data: ProfileView[] }>("/mentorship/profile-views"),
    adminGet<{ data: BlockRow[] }>("/mentorship/blocks"),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: NamedRef[] }>("/reference/industries"),
  ]);
  const ok =
    requests.status === "ok" && mentorships.status === "ok" && views.status === "ok" && blocks.status === "ok" && topics.status === "ok" && languages.status === "ok" && industries.status === "ok";

  return (
    <>
      <WorkspaceHeading title="Mentorship" intro="Find a mentor who can guide your studies, career or business. YTP mentorship is free, online only and for adults." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {ok ? (
          <MenteeMentorship
            requests={requests.data}
            mentorships={mentorships.data.data}
            views={views.data.data}
            blocks={blocks.data.data}
            topics={topics.data.data}
            languages={languages.data.data}
            industries={industries.data.data}
          />
        ) : (
          <FormMessage tone="error">
            {requests.status === "forbidden" ? "Verify your email address to take part in mentorship." : "Mentorship could not be loaded. Please reload the page."}
          </FormMessage>
        )}
      </div>
    </>
  );
}

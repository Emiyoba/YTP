import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { ProfileSections } from "@/components/talent/profile-sections";

/** My Talent Profile: heading and section menu. Access is checked by the talent layout. */
export default function TalentProfileLayout({ children }: LayoutProps<"/app/talent/profile">) {
  return (
    <>
      <WorkspaceHeading
        title="My Talent Profile"
        intro="Your profile is private unless you choose otherwise in Privacy. Save at any time and continue later."
      />
      <ProfileSections />
      <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">{children}</div>
    </>
  );
}

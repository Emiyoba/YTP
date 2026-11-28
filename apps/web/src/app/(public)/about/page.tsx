import type { Metadata } from "next";

import { PageHero } from "@/components/site/page-hero";
import { site } from "@/lib/site";

export const metadata: Metadata = { title: "About" };

export default function AboutPage() {
  return (
    <>
      <PageHero
        eyebrow="About"
        title={`About the ${site.name}`}
        description={`The ${site.name} is a digital platform owned and operated by the ${site.owner} (${site.ownerShort}).`}
      />
      <section className="mx-auto w-full max-w-3xl space-y-10 px-4 py-14 sm:px-6">
        <div>
          <h2 className="text-xl font-bold text-brand-navy sm:text-2xl">What the portal is for</h2>
          <p className="mt-3 text-muted-foreground">
            The portal helps young people present their talent, find work and internships, earn
            from their skills, learn from mentors and keep building their abilities, all in one
            place.
          </p>
        </div>
        <div>
          <h2 className="text-xl font-bold text-brand-navy sm:text-2xl">Our commitments</h2>
          <ul className="mt-3 list-disc space-y-2 pl-5 text-muted-foreground">
            <li>Essential youth services remain free.</li>
            <li>Personal information and documents are kept private and protected.</li>
            <li>Employers and opportunities are reviewed before they are published.</li>
            <li>Paid features are optional and clearly priced.</li>
          </ul>
        </div>
        <div>
          <h2 className="text-xl font-bold text-brand-navy sm:text-2xl">Ownership</h2>
          <p className="mt-3 text-muted-foreground">
            {site.ownerShort} owns the platform and is responsible for its operation. More
            information about {site.ownerShort} will be published here.
          </p>
        </div>
      </section>
    </>
  );
}

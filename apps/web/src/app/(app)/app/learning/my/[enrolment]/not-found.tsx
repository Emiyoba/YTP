import Link from "next/link";

/** An enrolment that isn't this person's, or doesn't exist (M8.6). */
export default function EnrolmentNotFound() {
  return (
    <div className="mx-auto w-full max-w-3xl space-y-3 px-4 py-12 text-center sm:px-6">
      <h1 className="text-2xl font-bold text-brand-navy">We couldn&apos;t find this course in your learning.</h1>
      <p>
        <Link href="/app/learning/my" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Go to My learning
        </Link>
      </p>
    </div>
  );
}

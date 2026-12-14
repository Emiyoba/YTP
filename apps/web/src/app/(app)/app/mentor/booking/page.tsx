import type { Metadata } from "next";

import { MentorLoadError, MentorPage } from "@/components/mentorship/mentor-page";
import { MentorBookingSettings, type BookingSettings } from "@/components/mentorship/mentor-booking-settings";
import { adminGet } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Booking settings" };

/** Mentor workspace, how mentees book sessions (U5; content from M7.5a). */
export default function MentorBookingPage() {
  return (
    <MentorPage path="/app/mentor/booking" title="Booking settings" intro="How long sessions last and how mentees book them from your weekly times.">
      <BookingLoader />
    </MentorPage>
  );
}

async function BookingLoader() {
  const booking = await adminGet<{ data: BookingSettings }>("/mentorship/mentor-profile/booking");
  if (booking.status !== "ok") return <MentorLoadError what="Your booking settings" />;
  return <MentorBookingSettings initial={booking.data.data} />;
}

import { redirect } from "next/navigation";

/** The Learning Centre moved out of the Talent workspace so every account has it (M8.5 B1, X29). */
export default function TalentLearningPage() {
  redirect("/app/learning");
}

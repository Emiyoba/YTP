import { CourseUnavailable } from "@/components/learning/catalogue-course";

/** B11: an old link to a course that is no longer in the catalogue (answered as 404). */
export default function CourseNotFound() {
  return <CourseUnavailable base="/app/learning" />;
}

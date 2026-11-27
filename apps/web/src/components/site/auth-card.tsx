import type { ReactNode } from "react";

import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";

/**
 * Layout for the login and registration placeholders.
 * Accounts are delivered in milestone M1; until then the form is visibly disabled.
 */
export function AuthCard({
  title,
  description,
  children,
  footer,
}: {
  title: string;
  description: string;
  children: ReactNode;
  footer: ReactNode;
}) {
  return (
    <section className="flex flex-1 items-start justify-center bg-secondary/60 px-4 py-12 sm:py-16">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle className="text-xl font-bold text-brand-navy">{title}</CardTitle>
          <CardDescription>{description}</CardDescription>
        </CardHeader>
        <CardContent>
          <p
            role="status"
            className="mb-5 rounded-lg border border-primary/20 bg-secondary px-3 py-2 text-sm text-secondary-foreground"
          >
            Accounts are not open yet. This form will be enabled in an upcoming release.
          </p>
          {children}
        </CardContent>
        <CardFooter className="justify-center text-sm text-muted-foreground">{footer}</CardFooter>
      </Card>
    </section>
  );
}

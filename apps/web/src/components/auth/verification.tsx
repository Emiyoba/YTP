"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button, buttonVariants } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";

/** Posts the signed link parameters to the API once, then reports the result. */
export function VerifyEmailConfirm() {
  const params = useSearchParams();
  const [state, setState] = useState<"pending" | "done" | "failed">("pending");
  const [message, setMessage] = useState("Confirming your email address…");
  const sent = useRef(false);

  useEffect(() => {
    if (sent.current) return;
    sent.current = true;
    api
      .post<{ message: string }>("/auth/email/verify", {
        id: params.get("id"),
        hash: params.get("hash"),
        expires: params.get("expires"),
        signature: params.get("signature"),
      })
      .then((res) => {
        setState("done");
        setMessage(res.message);
      })
      .catch((e: unknown) => {
        setState("failed");
        setMessage(
          e instanceof ApiError && e.status === 422
            ? "This confirmation link is invalid or has expired. Sign in to request a new one."
            : describeError(e),
        );
      });
  }, [params]);

  return (
    <div className="space-y-4">
      <FormMessage tone={state === "failed" ? "error" : state === "done" ? "success" : "info"}>{message}</FormMessage>
      {state !== "pending" && (
        <Link href="/app" className={buttonVariants({ size: "lg", className: "h-10 w-full" })}>
          Continue
        </Link>
      )}
    </div>
  );
}

export function ResendVerificationButton() {
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);

  async function resend() {
    setPending(true);
    try {
      const res = await api.post<{ message: string }>("/auth/email/resend");
      setMessage({ tone: "success", text: res.message });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-3">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <Button type="button" variant="outline" size="lg" className="h-10 w-full" onClick={resend} disabled={pending}>
        {pending ? "Sending…" : "Send a new confirmation email"}
      </Button>
    </div>
  );
}

export function LogoutButton({ variant = "ghost", className }: { variant?: "ghost" | "outline"; className?: string }) {
  const router = useRouter();
  const [pending, setPending] = useState(false);

  async function logout() {
    setPending(true);
    try {
      await api.post("/auth/logout");
    } catch {
      // Already signed out or unreachable: either way, leave the app.
    }
    router.replace("/login");
    router.refresh();
    // Next.js keeps left pages hidden with their state (cacheComponents), so this header can come
    // back after the next sign-in in the same tab: it must not come back disabled.
    setPending(false);
  }

  return (
    <Button type="button" variant={variant} className={className} onClick={logout} disabled={pending}>
      {pending ? "Logging out…" : "Log out"}
    </Button>
  );
}

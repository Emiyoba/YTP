# Project Context

## What YTP is

The **Youth Talent Portal (YTP)** is a digital platform that helps young people
in Zambia present their talent, find work and internships, earn from their
skills, learn from mentors and keep building their abilities.

- **Owner and operator:** Interns Association of Zambia (IAZ)
- **Brand:** "Youth Talent Portal", "Powered by IAZ"
- **Tagline:** *Your Talent. Your Opportunities. Your Future.*

## Who it serves

| Audience | What they do on YTP |
|---|---|
| Young people (youth / talent) | Build a profile, apply for opportunities, sell skills, find mentors, learn |
| Employers and organisations | Post jobs and internships, review applicants |
| Clients | Buy services from young professionals in the Skills Marketplace |
| Mentors | Offer guidance and sessions |
| IAZ staff and administrators | Moderate content, verify organisations, manage the platform, view analytics |

## Modules

1. **Talent Registry** — youth profiles, skills, education, experience, private documents
2. **Jobs and Internships** — postings, applications, employer verification, moderation
3. **Skills Marketplace** — service listings, orders, completion, commission
4. **Mentorship** — mentor profiles, requests, sessions, goals
5. **AI Career Assistant** — CV and application help, career planning (provider deferred)
6. **Learning Centre** — courses, resources, progress, certificates
7. **Subscriptions** — plans and entitlements
8. **Credits** — YTP Credits wallet and ledger
9. **IAZ Administration and Analytics** — moderation, user management, reporting

## Business principles

- **Essential youth services are free.** Creating a profile, applying for
  opportunities and core learning and mentorship never require payment.
- **Monetisation** uses subscriptions and YTP Credits for optional features.
- **Marketplace commission** is configurable, starting at **10%** of
  *completed* transactions only.
- **Payment providers are replaceable.** Every provider sits behind an adapter
  interface; no provider-specific code leaks into business logic.

## Non-negotiable engineering constraints

- Role-based access control enforced on the server for every resource.
- UUID primary keys on all tables.
- Validation on every API input.
- Private document storage, served only through short-lived signed URLs.
- Append-only audit logs for sensitive actions.
- Financial operations inside database transactions, with idempotency.
- Payments confirmed only by **server-side verification** with the provider.
- **Separate** payment and credit ledgers.
- Secrets only in environment variables, never in code or Git.
- Database changes only through migrations.
- Automated tests for every milestone.
- **Never invent payment gateway endpoints**; integrate only from official
  documentation and sandbox credentials supplied by IAZ.

## Content rules for the public site

- No invented statistics, testimonials or partner logos.
- Features not yet available must be labelled as planned or coming soon.
- All factual copy about IAZ should be reviewed by IAZ before launch.

## Currently deferred

- Anthropic API (AI Career Assistant) — no paid calls until approved.
- All live payment integrations — development uses a fake gateway only.

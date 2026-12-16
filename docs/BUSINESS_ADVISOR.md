# Goals, advisor and content studio

## Goals and preferences
`business_goals` (goal type + priority 1–3: phone inquiries, website traffic, local visibility, AI visibility,
reputation, appointments, new cities, conversion) and `business_preferences` (budget range, weekly time, technical level, channels, target
audience, main services, growth areas). Edited on the Goals tab (`UpdateGoalsRequest`, members with
write access). They enter the context as `goal.<type>` evidence and add +6 to the priority of
recommendations that serve a goal.

## Advisor (`BusinessAdvisorService`)
* Read-only: answers questions about the business from the context; it cannot change data, publish,
  or contact anyone (no tools).
* Conversations are private to the user who started them, inside the tenant.
* Each question consumes `monthly_advisor_messages` (released if the call fails). Question max 1,000
  characters; the question and recent history go only into untrusted data blocks.
* Bounded memory: the last 4 messages plus a deterministic summary after 8 messages.
* Output: answer, cited evidence ids, `insufficient_data` flag, suggested follow-ups. Rendered with
  SafeMarkdown.
* Suggested starter questions are translated strings (no AI call).

## Content studio (`ContentStudioService`)
Ten draft types: meta title, meta description, business description, service page outline, FAQ, Google
Business Profile post, social post, review response, blog topics, structured data (JSON-LD suggestion).
* Drafts only. There is no publish path; the owner copies and edits.
* Each generation consumes `monthly_content_generations` (released on failure) and always calls the model
  (no reuse), with type-specific guidance in the trusted instruction.
* Review responses need the owner to paste the review text (scrubbed, untrusted); the model must not
  invent offers, prices or facts. Output lists claims to verify and notes; simulated output is marked.
* Drafts can be edited (`draft`) and deleted (audited).

# AI prompts

## Where prompts live
* **Code defaults:** `app/Modules/Ai/Prompts/PromptCatalog.php` — one entry per task (`business_summary`,
  `business_intelligence`, `competitor_analysis`, `reputation_analysis`, `opportunity_discovery`,
  `recommendations`, `content_generation`, `business_advisor`, `geo_query_generation`,
  `geo_visibility_query`, `mention_extraction`, `keyword_suggestion`) with its system text, task template and
  the **allowed variables**.
* **Database:** `ai_prompts` (one per key, `published_version_id`, `is_active`) and `ai_prompt_versions`
  (`version`, `status` draft/published/archived, `system_instructions`, `user_template`, `change_note`,
  `assigned_model`, author, `published_at`). The catalog is seeded as version 1 (`AiSeeder`, and lazily by
  `PromptRepository::published()` if missing). Seeding never overwrites edited prompts.
* **Output schemas are code, not prompts** (`AiSchemas`). An admin cannot weaken validation by editing a
  prompt.

## Templates
Only `{{variable}}` placeholders from the prompt's allow-list (`language`, `today`, `business_name`,
`content_type`, …). `AiPromptRenderer::problems()` refuses unknown variables and anything that looks like
template code (`{!!`, `@php`, `<?php`, `{%`, stray `{{`/`}}`). Variable values are trusted Visilumo values;
they are still stripped of template syntax and control characters and cut to 500 characters.

Customer or third-party text (business context, reviews, questions, competitor data) is **never** a
variable. It is passed as `untrusted` data and wrapped by `PromptGuard` in `<untrusted_data>` blocks, after
the task instruction, with a fixed preamble telling the model to treat it as data. See AI_SECURITY.md.

## Admin workflow (Filament → AI → Prompts, super admin only)
1. **New draft** from the published version (copy) — the published version keeps serving.
2. **Edit** the draft (system text, template, change note, optional assigned model).
3. **Preview** renders the draft with demo variables.
4. **Test run** executes the draft against the **fake** provider with demo context (never a paid call) and
   shows the validated output or the validation errors.
5. **Publish**: validation runs again; the previous published version becomes archived; audit
   `admin.prompt_published`.
6. **Rollback**: publish an archived version again.

Reports record the prompt version used (`prompt_version_id` on outputs, `ai_prompt_version_id` on
executions) and the version is part of the report fingerprint, so a new prompt version produces a new
report instead of reusing an old one.

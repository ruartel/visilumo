<?php

namespace App\Modules\Content;

use App\Enums\AiTaskType;
use App\Enums\ContentType;
use App\Enums\Feature;
use App\Models\Business;
use App\Models\GeneratedContent;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Intelligence\BusinessContextBuilder;
use Throwable;

/**
 * AI drafts for the owner (meta tags, descriptions, FAQ, posts, review responses...). Drafts only:
 * nothing is ever published. Drafts use only facts from the business profile and evidence; missing
 * facts become [placeholders] and are listed in claims_to_verify. Each generation consumes one
 * MonthlyContentGenerations unit, refunded when the generation fails.
 */
class ContentStudioService
{
    /** Extra per-type guidance (trusted, Visilumo-controlled). */
    private const GUIDANCE = [
        'meta_title' => 'One page title, at most 60 characters, including the main service and city when known.',
        'meta_description' => 'One meta description, at most 155 characters, with a clear call to action.',
        'business_description' => 'A 80-150 word description of the business for a website or business profile.',
        'service_page_outline' => 'An outline (headings and bullet points) for a service page, including an FAQ section.',
        'faq' => '5-8 frequently asked questions with short answers. Do not invent prices, guarantees or credentials.',
        'gbp_post' => 'A short Google Business Profile post (up to 1,500 characters) with a call to action.',
        'social_post' => 'A short social media post (up to 600 characters) with 2-4 relevant hashtags.',
        'review_response' => 'A polite, personal response to the review in the review data block. Do not include personal data.',
        'blog_topics' => '8 blog topic ideas with one-sentence angles, relevant to local customers.',
        'structured_data' => 'A JSON-LD LocalBusiness (or the most specific schema.org type) block using only the provided facts; use placeholders for unknown fields.',
    ];

    public function __construct(
        private readonly AiManager $ai,
        private readonly AiSettings $settings,
        private readonly EntitlementService $entitlements,
        private readonly BusinessContextBuilder $contexts,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{instructions?: string|null, review_text?: string|null}  $input
     *
     * @throws AiException
     * @throws FeatureLimitExceeded
     */
    public function generate(Business $business, User $user, ContentType $type, string $locale, array $input = [], ?GeneratedContent $parent = null): GeneratedContent
    {
        if ($this->settings->killSwitchEnabled()) {
            throw new AiException('kill_switch');
        }
        if (! $this->settings->featureEnabled('content')) {
            throw new AiException('feature_disabled');
        }
        $organization = Organization::query()->findOrFail($business->organization_id);
        $this->entitlements->consume($organization, Feature::MonthlyContentGenerations);

        try {
            $context = $this->contexts->build($business, null, $locale, 8_000);
            $untrusted = [];
            if (! empty($input['instructions'])) {
                $untrusted['owner_instructions'] = mb_substr((string) $input['instructions'], 0, 500);
            }
            if ($type === ContentType::ReviewResponse) {
                $review = trim((string) ($input['review_text'] ?? ''));
                if ($review === '') {
                    throw new AiException('insufficient_data');
                }
                $untrusted['review'] = $this->contexts->scrubPersonal(mb_substr($review, 0, 1500));
            }

            $result = $this->ai->run(new AiTaskRequest(
                task: AiTaskType::ContentGeneration,
                business: $business,
                user: $user,
                context: $context->only(['business', 'goals', 'preferences', 'business_metrics']),
                variables: ['content_type' => str_replace('_', ' ', $type->value), 'content_guidance' => self::GUIDANCE[$type->value]],
                untrusted: $untrusted,
                locale: $locale,
                allowReuse: false, // "regenerate" must produce a new draft
            ));
        } catch (Throwable $e) {
            $this->entitlements->release($organization, Feature::MonthlyContentGenerations);
            throw $e;
        }

        $content = new GeneratedContent;
        $content->forceFill([
            'organization_id' => $business->organization_id,
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'parent_id' => $parent?->getKey(),
            'ai_execution_id' => $result->execution->getKey(),
            'content_type' => $type->value,
            'locale' => $locale,
            'input' => array_filter(['instructions' => $input['instructions'] ?? null, 'has_review' => isset($untrusted['review']) ?: null]),
            'content' => (string) $result->output['content'],
            'notes' => ['notes' => $result->output['notes'] ?? [], 'claims_to_verify' => $result->output['claims_to_verify'] ?? [], 'simulated' => $result->provenance->value === 'simulated'],
            'status' => 'generated',
        ])->save();
        $this->audit->log('content.generated', $content, ['type' => $type->value], organizationId: $business->organization_id, userId: $user->getKey());

        return $content;
    }

    /** Owner edits are stored as a draft (the AI text is not kept separately). */
    public function saveDraft(GeneratedContent $content, User $user, string $text): GeneratedContent
    {
        $content->forceFill(['content' => mb_substr($text, 0, 10_000), 'status' => 'draft', 'edited_at' => now()])->save();

        return $content;
    }

    public function delete(GeneratedContent $content, User $user): void
    {
        $this->audit->log('content.deleted', $content, ['type' => $content->content_type->value], organizationId: $content->organization_id, userId: $user->getKey());
        $content->delete();
    }
}

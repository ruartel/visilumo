<?php

namespace App\Modules\Ai\Data;

use App\Enums\AiTaskType;
use App\Models\Business;
use App\Models\User;

/**
 * Input of AiManager::run(). $context is the evidence pack from BusinessContextBuilder (or a smaller
 * subset); it is serialized as untrusted data. $variables are trusted, Visilumo-controlled values that
 * fill the prompt template placeholders. $untrusted holds extra customer/third-party text (a question,
 * a review) that is always sent inside data blocks.
 */
final readonly class AiTaskRequest
{
    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, scalar|null>  $variables
     * @param  array<string, string>  $untrusted
     * @param  list<string>  $evidenceIds  Evidence ids the output may reference (validation)
     */
    public function __construct(
        public AiTaskType $task,
        public ?Business $business,
        public ?User $user = null,
        public ?int $scanId = null,
        public array $context = [],
        public array $variables = [],
        public array $untrusted = [],
        public string $locale = 'he',
        public array $evidenceIds = [],
        public ?string $providerOverride = null,
        public ?string $modelOverride = null,
        public ?bool $webSearchOverride = null,
        public ?string $plainQuestion = null,
        public bool $allowReuse = true,
        public ?string $promptKey = null,
        public ?int $promptVersionId = null,
        public ?string $sampleKey = null,
    ) {}
}

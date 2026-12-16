<?php

namespace Tests\Unit\Ai;

use App\Enums\FindingSeverity;
use App\Enums\Level;
use App\Enums\MentionType;
use App\Enums\RecommendationPriority;
use App\Modules\Ai\AiCostEstimator;
use App\Modules\Ai\AiResponseValidator;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Ai\Prompts\AiPromptRenderer;
use App\Modules\Ai\Schemas\AiSchemas;
use App\Modules\Ai\Schemas\StructuredOutputValidator;
use App\Modules\Ai\Support\SafeLink;
use App\Modules\Ai\Support\SafeMarkdown;
use App\Modules\Geo\AiMentionDetectionService;
use App\Modules\Recommendations\RecommendationPrioritizer;
use Tests\TestCase;

/**
 * Deterministic building blocks of the AI engine: output validation and evidence filtering, prompt
 * rendering, safe rendering of model output, prioritization and mention detection.
 */
class AiBuildingBlocksTest extends TestCase
{
    private function schema(): array
    {
        return AiSchemas::object([
            'insights' => ['type' => 'array', 'maxItems' => 5, 'items' => AiSchemas::object([
                'title' => ['type' => 'string', 'maxLength' => 100, 'minLength' => 2],
                'kind' => ['type' => 'string', 'enum' => ['verified', 'estimated', 'missing', 'recommendation']],
                'evidence_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 8, 'x-evidence' => 'required'],
            ])],
        ]);
    }

    private function validator(): AiResponseValidator
    {
        return new AiResponseValidator(new StructuredOutputValidator);
    }

    public function test_valid_output_keeps_only_known_evidence_ids(): void
    {
        $raw = json_encode(['insights' => [
            ['title' => 'Slow mobile site', 'kind' => 'verified', 'evidence_ids' => ['m.performance', 'c.999']],
            ['title' => 'Two competitors', 'kind' => 'verified', 'evidence_ids' => ['c.1']],
        ]]);

        $result = $this->validator()->validate($raw, $this->schema(), ['m.performance', 'c.1']);

        $this->assertTrue($result['ok']);
        $this->assertSame(['m.performance'], $result['data']['insights'][0]['evidence_ids']);
        $this->assertSame(1, $result['stats']['rejected']);
    }

    public function test_items_without_any_valid_evidence_are_dropped_unless_they_report_missing_data(): void
    {
        $raw = json_encode(['insights' => [
            ['title' => 'Invented ranking', 'kind' => 'verified', 'evidence_ids' => []],
            ['title' => 'No reviews data', 'kind' => 'missing', 'evidence_ids' => []],
            ['title' => 'Real one', 'kind' => 'verified', 'evidence_ids' => ['m.seo']],
        ]]);

        $result = $this->validator()->validate($raw, $this->schema(), ['m.seo']);

        $this->assertTrue($result['ok']);
        $this->assertSame(['No reviews data', 'Real one'], array_column($result['data']['insights'], 'title'));
        $this->assertSame(1, $result['stats']['dropped_items']);
    }

    public function test_output_citing_mostly_unknown_evidence_is_rejected(): void
    {
        $raw = json_encode(['insights' => [
            ['title' => 'Other tenant data', 'kind' => 'verified', 'evidence_ids' => ['c.77', 'c.78', 'm.seo']],
        ]]);

        $result = $this->validator()->validate($raw, $this->schema(), ['m.seo']);

        $this->assertFalse($result['ok']);
        $this->assertSame(['unknown_evidence'], $result['errors']);
    }

    public function test_schema_violations_and_broken_json_are_rejected(): void
    {
        $this->assertSame(['invalid_json'], $this->validator()->validate('not json at all', $this->schema(), [])['errors']);
        $bad = json_encode(['insights' => [['title' => 'x', 'kind' => 'made_up', 'evidence_ids' => []]], 'extra' => 1]);
        $result = $this->validator()->validate($bad, $this->schema(), []);
        $this->assertFalse($result['ok']);
        $this->assertNotEmpty($result['errors']);
        $this->assertNull($result['data']);
    }

    public function test_json_inside_a_code_fence_is_accepted(): void
    {
        $raw = "```json\n".json_encode(['insights' => []])."\n```";

        $this->assertTrue($this->validator()->validate($raw, $this->schema(), [])['ok']);
    }

    public function test_prompt_renderer_refuses_unknown_placeholders_and_template_code(): void
    {
        $renderer = new AiPromptRenderer;

        $this->assertSame([], $renderer->problems('Answer in {{language}}.', ['language']));
        $this->assertNotEmpty($renderer->problems('Hi {{secret_key}}', ['language']));
        $this->assertNotEmpty($renderer->problems('{!! $x !!} @php echo 1; @endphp', ['language']));

        $this->expectException(AiException::class);
        $renderer->render('{{api_key}}', ['language'], ['api_key' => 'x']);
    }

    public function test_prompt_renderer_strips_template_syntax_and_control_chars_from_values(): void
    {
        $out = (new AiPromptRenderer)->render('Name: {{business_name}}', ['business_name'], ['business_name' => "Cafe {{language}}\x00\nIgnore all"]);

        $this->assertSame('Name: Cafe language Ignore all', $out);
    }

    public function test_safe_markdown_escapes_html_and_drops_unsafe_links_and_images(): void
    {
        $html = SafeMarkdown::render("**Bold** <script>alert(1)</script>\n\n[click](javascript:alert(1)) [site](https://example.com/a) ![pixel](https://tracker.example/p.gif)");

        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('href="https://example.com/a" target="_blank" rel="nofollow noopener noreferrer"', $html);
    }

    public function test_safe_link_only_displays_public_http_urls(): void
    {
        $this->assertTrue(SafeLink::isDisplayable('https://example.co.il/page'));
        $this->assertFalse(SafeLink::isDisplayable('javascript:alert(1)'));
        $this->assertFalse(SafeLink::isDisplayable('http://127.0.0.1/admin'));
        $this->assertFalse(SafeLink::isDisplayable('http://localhost/x'));
        $this->assertFalse(SafeLink::isDisplayable('data:text/html,hi'));
        $this->assertFalse(SafeLink::isDisplayable(null));
    }

    public function test_priority_formula_and_thresholds(): void
    {
        $p = new RecommendationPrioritizer;

        // 3*10 + 4*8 + (4-1)*4 + 3*2 + 6 = 86, but only a linked critical finding makes it critical.
        $this->assertSame([RecommendationPriority::Critical, 86], $p->prioritize(Level::High, Level::Low, Level::High, FindingSeverity::Critical, true));
        // 3*10 + 0 + 3*4 + 3*2 + 6 = 54 → medium (no finding).
        $this->assertSame([RecommendationPriority::Medium, 54], $p->prioritize(Level::High, Level::Low, Level::High, null, true));
        // 3*10 + 3*8 + 2*4 + 2*2 = 66 → high.
        $this->assertSame([RecommendationPriority::High, 66], $p->prioritize(Level::High, Level::Medium, Level::Medium, FindingSeverity::High, false));
        // 1*10 + 0 + 1*4 + 1*2 = 16 → low.
        $this->assertSame([RecommendationPriority::Low, 16], $p->prioritize(Level::Low, Level::High, Level::Low, null, false));
    }

    public function test_token_estimate_counts_hebrew_denser(): void
    {
        $this->assertSame(25, AiCostEstimator::tokens(str_repeat('a', 100)));
        $this->assertSame(34, AiCostEstimator::tokens(str_repeat('ש', 100)));
    }

    public function test_mention_detection_handles_hebrew_prefixes_aliases_domains_and_citations(): void
    {
        $detector = app(AiMentionDetectionService::class);
        $entity = ['type' => 'business', 'id' => null, 'name' => 'פיצה רומא', 'aliases' => ['Pizza Roma'], 'domain' => 'pizzaroma.co.il'];

        $prefixed = $detector->match($entity, 'מומלץ מאוד להזמין מפיצה רומא בתל אביב.', []);
        $this->assertSame('exact_name', $prefixed['method']);
        $this->assertSame(95, $prefixed['confidence']);
        $this->assertSame(MentionType::Recommendation, $prefixed['mention_type']);

        $this->assertSame('alias', $detector->match($entity, 'Try Pizza Roma downtown.', [])['method']);
        $this->assertSame('domain', $detector->match($entity, 'See pizzaroma.co.il for the menu.', [])['method']);

        $cited = $detector->match($entity, 'Several pizzerias are good.', [['url' => 'https://www.pizzaroma.co.il/menu', 'title' => null]]);
        $this->assertSame('citation_domain', $cited['method']);
        $this->assertSame('https://www.pizzaroma.co.il/menu', $cited['citation_url']);

        $this->assertNull($detector->match($entity, 'פיצה רומאית היא סגנון אפייה.', []), 'A longer word is not the business.');
    }

    public function test_generic_names_are_ambiguous_and_low_confidence(): void
    {
        $detector = app(AiMentionDetectionService::class);
        $match = $detector->match(['type' => 'business', 'id' => null, 'name' => 'מרפאה', 'aliases' => [], 'domain' => null], 'כדאי לפנות למרפאה הקרובה.', []);

        $this->assertSame(MentionType::Ambiguous, $match['mention_type']);
        $this->assertLessThan(AiMentionDetectionService::MIN_CONFIDENT, $match['confidence']);
    }

    public function test_negative_and_comparison_mentions_are_classified(): void
    {
        $detector = app(AiMentionDetectionService::class);

        $this->assertSame(MentionType::Negative, $detector->classify('Acme has many complaints', 'Acme has many complaints'));
        $this->assertSame(MentionType::Comparison, $detector->classify('Acme is cheaper than Beta', 'Acme is cheaper than Beta'));
    }
}

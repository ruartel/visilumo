<?php

namespace App\Http\Controllers\Ai;

use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\GenerateContentRequest;
use App\Models\Business;
use App\Models\GeneratedContent;
use App\Modules\Content\ContentStudioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContentStudioController extends Controller
{
    use HandlesAiErrors;

    public function index(Request $request, Business $business): View
    {
        $this->authorize('view', $business);
        $history = GeneratedContent::query()->where('business_id', $business->getKey())->latest('id')->limit(30)->get();
        $selected = $request->integer('content') ? $history->firstWhere('id', $request->integer('content')) : $history->first();

        return view('ai.content', ['business' => $business, 'history' => $history, 'selected' => $selected, 'types' => ContentType::cases()]);
    }

    public function store(GenerateContentRequest $request, Business $business, ContentStudioService $studio): RedirectResponse
    {
        $parent = $request->integer('parent_id')
            ? GeneratedContent::query()->where('business_id', $business->getKey())->findOrFail($request->integer('parent_id'))
            : null;

        return $this->attempt(
            fn () => $studio->generate($business, $request->user(), ContentType::from($request->string('content_type')->toString()), $request->string('locale')->toString(),
                ['instructions' => $request->input('instructions'), 'review_text' => $request->input('review_text')], $parent),
            fn (GeneratedContent $content) => redirect()->route('businesses.content.index', [$business, 'content' => $content->id])->with('status', __('ai.content.generated')),
        );
    }

    public function update(Request $request, Business $business, GeneratedContent $content, ContentStudioService $studio): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($content->business_id === $business->getKey(), 404);
        $data = $request->validate(['content' => ['required', 'string', 'max:10000']]);
        $studio->saveDraft($content, $request->user(), $data['content']);

        return back()->with('status', __('ai.content.saved'));
    }

    public function destroy(Request $request, Business $business, GeneratedContent $content, ContentStudioService $studio): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($content->business_id === $business->getKey(), 404);
        $studio->delete($content, $request->user());

        return redirect()->route('businesses.content.index', $business)->with('status', __('ai.content.deleted'));
    }
}

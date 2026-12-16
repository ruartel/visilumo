<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AdvisorConversation;
use App\Models\Business;
use App\Modules\Advisor\BusinessAdvisorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only AI business advisor. Conversations are private to the user who started them. */
class AdvisorController extends Controller
{
    use HandlesAiErrors;

    public function index(Request $request, Business $business, BusinessAdvisorService $advisor): View
    {
        $this->authorize('view', $business);
        $conversations = AdvisorConversation::query()->where('business_id', $business->getKey())->where('user_id', $request->user()->getKey())
            ->latest('last_message_at')->limit(20)->get();
        $current = $request->integer('conversation') ? $conversations->firstWhere('id', $request->integer('conversation')) : null;

        return view('ai.advisor', [
            'business' => $business,
            'conversations' => $conversations,
            'current' => $current,
            'messages' => $current ? $current->messages()->orderBy('id')->get() : collect(),
            'suggested' => $advisor->suggestedQuestions(),
        ]);
    }

    public function store(Request $request, Business $business, BusinessAdvisorService $advisor): RedirectResponse
    {
        $this->authorize('useAi', $business);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:'.(int) config('visilumo.ai.advisor.max_question_chars', 1000)],
            'conversation_id' => ['nullable', 'integer'],
        ]);
        $conversation = isset($data['conversation_id'])
            ? AdvisorConversation::query()->where('business_id', $business->getKey())->where('user_id', $request->user()->getKey())->findOrFail($data['conversation_id'])
            : null;

        return $this->attempt(
            fn () => $advisor->ask($business, $request->user(), $data['question'], $conversation, app()->getLocale()),
            fn ($message) => redirect()->route('businesses.advisor.index', [$business, 'conversation' => $message->advisor_conversation_id]),
        );
    }
}

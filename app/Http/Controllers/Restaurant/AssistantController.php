<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Assistant;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gokatale AI chat, opened from the button on every back-office page (Laravel and legacy screens). */
class AssistantController extends Controller
{
    /** The public website (no login): questions about Gokatale only, limited per visitor and per day. */
    public function site(Request $request): JsonResponse
    {
        if ($bad = $this->guard($request)) return $bad;
        if (! Assistant::siteEnabled()) {
            return response()->json(['ok' => false, 'error' => Assistant::visible() ? 'Gokatale AI is being set up and will answer here very soon. For help now, chat with us on WhatsApp (the green button).' : 'The assistant is switched off.'], 503);
        }

        return response()->json((new Assistant(null, (string) $request->ip()))->ask($this->history($request), $request->input('question')));
    }

    public function siteStatus(Request $request): JsonResponse
    {
        return response()->json(['ok' => Assistant::siteEnabled(), 'left' => Assistant::siteEnabled() ? (new Assistant(null, (string) $request->ip()))->left() : 0]);
    }

    private function guard(Request $request): ?JsonResponse
    {
        // This JSON-only endpoint is exempt from CSRF (legacy pages have no Laravel token). A page on another site cannot
        // send this custom header or a JSON body without a CORS preflight, which is never allowed here.
        if ($request->header('X-Requested-With') !== 'XMLHttpRequest' || ! $request->isJson()) {
            return response()->json(['ok' => false, 'error' => 'Bad request.'], 400);
        }
        $origin = $request->header('Origin');
        if ($origin && parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
            return response()->json(['ok' => false, 'error' => 'Bad request.'], 403);
        }

        return null;
    }

    /** Earlier turns as plain text; they must alternate and start with the user, as the API expects. */
    private function history(Request $request): array
    {
        $d = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:30'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:6000'],
        ]);
        $history = [];
        foreach ($d['history'] ?? [] as $m) {
            $want = count($history) % 2 === 0 ? 'user' : 'assistant';
            if ($m['role'] === $want) $history[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        if (count($history) % 2 === 1) array_pop($history);

        return $history;
    }

    public function chat(Request $request, Tenant $tenant): JsonResponse
    {
        if ($bad = $this->guard($request)) return $bad;
        if (! Assistant::enabled()) {
            return response()->json(['ok' => false, 'error' => Assistant::visible() ? 'Gokatale AI is being set up and will answer here very soon. For help now, use Help & support or WhatsApp.' : 'The assistant is switched off.'], 503);
        }

        return response()->json((new Assistant($tenant))->ask($this->history($request), $request->input('question')));
    }


    public function status(Tenant $tenant): JsonResponse
    {
        return response()->json(['ok' => Assistant::enabled(), 'ready' => Assistant::enabled(), 'left' => Assistant::enabled() ? (new Assistant($tenant))->left() : 0, 'name' => $tenant->user->full_name]);
    }
}

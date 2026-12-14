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
    public function chat(Request $request, Tenant $tenant): JsonResponse
    {
        // Legacy pages carry no Laravel CSRF token, so this JSON-only endpoint is exempt from it. A page on another
        // site cannot send this custom header or a JSON body without a CORS preflight, which is never allowed here.
        if ($request->header('X-Requested-With') !== 'XMLHttpRequest' || ! $request->isJson()) {
            return response()->json(['ok' => false, 'error' => 'Bad request.'], 400);
        }
        $origin = $request->header('Origin');
        if ($origin && parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
            return response()->json(['ok' => false, 'error' => 'Bad request.'], 403);
        }
        if (! Assistant::enabled()) {
            return response()->json(['ok' => false, 'error' => 'The assistant is switched off.'], 503);
        }
        $d = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:30'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:6000'],
        ]);
        // Turns must alternate and start with the user, as the API expects.
        $history = [];
        foreach ($d['history'] ?? [] as $m) {
            $want = count($history) % 2 === 0 ? 'user' : 'assistant';
            if ($m['role'] === $want) $history[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        if (count($history) % 2 === 1) array_pop($history);
        while ($history && $history[0]['role'] !== 'user') array_shift($history);

        return response()->json((new Assistant($tenant))->ask($history, $d['question']));
    }

    public function status(Tenant $tenant): JsonResponse
    {
        return response()->json(['ok' => Assistant::enabled(), 'left' => Assistant::enabled() ? (new Assistant($tenant))->left() : 0, 'name' => $tenant->user->full_name]);
    }
}

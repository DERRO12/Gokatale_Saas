<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Free AI services for Gokatale AI. Each one has its own key, saved in Super admin > Gokatale AI. They are tried one
 * after the other: when one has no free questions left (or fails), the next one answers.
 */
class FreeAi
{
    /**
     * Name, API address and the usual free model. Free models are withdrawn often: when one stops, the problem shows
     * in Super admin > Gokatale AI, where another model can be typed without a new release. Checked 29 Dec 2026.
     */
    public const SERVICES = [
        'gemini' => ['name' => 'Google Gemini', 'base' => 'https://generativelanguage.googleapis.com/v1beta', 'model' => 'gemini-3.5-flash-lite'],
        'groq' => ['name' => 'Groq', 'base' => 'https://api.groq.com/openai/v1', 'model' => 'openai/gpt-oss-120b'],
        'openrouter' => ['name' => 'OpenRouter', 'base' => 'https://openrouter.ai/api/v1', 'model' => 'openrouter/free'],
        'custom' => ['name' => 'Other service', 'base' => '', 'model' => ''],
    ];

    /** Seconds one question may take over all free services together. */
    private const TIME = 60;

    private const MAX_TOKENS = 2000;

    /** The service that is asked first. */
    public static function first(): string
    {
        $p = (string) PlatformSetting::read('ai_free_provider', 'gemini');

        return isset(self::SERVICES[$p]) ? $p : 'gemini';
    }

    /** Address, model and key of one service, or null when it is not set up. */
    public static function service(string $id): ?array
    {
        $s = self::SERVICES[$id] ?? null;
        if (! $s) return null;
        $s['id'] = $id;
        $s['key'] = PlatformSetting::readSecret('ai_key_'.$id);
        $s['model'] = PlatformSetting::read('ai_model_'.$id, '') ?: $s['model'];
        if ($id === 'custom') $s['base'] = rtrim((string) PlatformSetting::read('ai_free_base_url', ''), '/');

        return $s['key'] !== '' && $s['base'] !== '' && $s['model'] !== '' ? $s : null;
    }

    /** Services with a key, in the order they are asked. */
    public static function ready(): array
    {
        $ids = array_unique([self::first(), ...array_keys(self::SERVICES)]);

        return array_values(array_filter(array_map(fn ($id) => self::service($id), $ids)));
    }

    /** The last answer or problem of a service, for the admin page: [ok, text, at]. */
    public static function last(string $id): ?array
    {
        return Cache::get('gk.ai.last.'.$id);
    }

    /** Forgets old problems, after a key or model was changed. */
    public static function reset(string $id): void
    {
        Cache::forget('gk.ai.last.'.$id);
        Cache::forget('gk.ai.pause.'.$id);
    }

    /**
     * Asks the services in order. Null when none could answer.
     *
     * @param  list<array{role:string,content:string}>  $messages
     * @param  list<array{name:string,description:string,inputSchema:array}>  $tools
     * @param  \Closure(string, array): string  $run  runs one tool and gives its result as JSON
     */
    public static function answer(string $system, array $messages, array $tools, \Closure $run): ?string
    {
        $until = microtime(true) + self::TIME;
        foreach (self::ready() as $s) {
            if (Cache::has('gk.ai.pause.'.$s['id'])) continue;
            if ($until - microtime(true) < 5) return null;
            try {
                return self::ask($s, $system, $messages, $tools, $run, $until);
            } catch (FreeAiException $e) {
                // Do not lose time on it again with the next question.
                if ($e->pause > 0) Cache::put('gk.ai.pause.'.$s['id'], 1, $e->pause);
                if ($e->getCode() !== 429) report($e);
            } catch (\Throwable $e) {
                report($e);   // an answer in a shape we do not know: the next service may do better
            }
        }

        return null;
    }

    /** One short question to one service, from the Test button. @throws FreeAiException */
    public static function test(array $s): string
    {
        self::reset($s['id']);

        return self::ask($s, 'You check that a connection works. Answer with one short sentence.', [['role' => 'user', 'content' => 'Say that you are ready to help.']], [], fn () => '', microtime(true) + 40);
    }

    private static function ask(array $s, string $system, array $messages, array $tools, \Closure $run, float $until): string
    {
        try {
            $text = trim($s['id'] === 'gemini' ? self::gemini($s, $system, $messages, $tools, $run, $until) : self::openAi($s, $system, $messages, $tools, $run, $until));
            if ($text === '') throw new FreeAiException($s['name'].' gave an empty answer. Try again, or choose another model.');
            self::note($s['id'], true, 'Working');

            return $text;
        } catch (FreeAiException $e) {
            self::note($s['id'], false, $e->getMessage());
            throw $e;
        }
    }

    private static function note(string $id, bool $ok, string $text): void
    {
        Cache::put('gk.ai.last.'.$id, ['ok' => $ok, 'text' => $text, 'at' => now()->toDateTimeString()], now()->addDays(14));
    }

    /**
     * Gemini's own API and not its OpenAI-style one: keys made since 2026 (they start with AQ.) are not reliably
     * accepted there.
     */
    private static function gemini(array $s, string $system, array $messages, array $tools, \Closure $run, float $until): string
    {
        $contents = array_map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => (string) $m['content']]]], $messages);
        $body = ['systemInstruction' => ['parts' => [['text' => $system]]], 'generationConfig' => ['maxOutputTokens' => self::MAX_TOKENS * 2]];
        if ($tools) {
            $body['tools'] = [['functionDeclarations' => array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['inputSchema']], $tools)]];
        }
        for ($round = 0; $round < 5; $round++) {
            $res = self::post($s, $s['base'].'/models/'.$s['model'].':generateContent', $body + ['contents' => $contents], $until);
            // Objects, not arrays: the model's turn goes back exactly as it came (empty arguments stay {}, signatures stay).
            $turn = json_decode($res->body())->candidates[0]->content ?? null;
            $calls = $results = [];
            $text = '';
            foreach ($turn->parts ?? [] as $p) {
                if (isset($p->functionCall)) $calls[] = $p->functionCall;
                elseif (isset($p->text) && empty($p->thought)) $text .= $p->text;
            }
            if (! $calls) return $text;
            foreach ($calls as $c) {
                $out = $run((string) $c->name, json_decode(json_encode($c->args ?? []), true) ?: []);
                $results[] = ['functionResponse' => array_filter(['id' => $c->id ?? null, 'name' => $c->name]) + ['response' => ['result' => $out]]];
            }
            $contents[] = $turn;
            $contents[] = ['role' => 'user', 'parts' => $results];
        }
        throw new FreeAiException($s['name'].' needed too many steps for one question.');
    }

    /** Groq, OpenRouter and any other service with an OpenAI-style chat API. */
    private static function openAi(array $s, string $system, array $messages, array $tools, \Closure $run, float $until): string
    {
        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) $msgs[] = ['role' => $m['role'], 'content' => (string) $m['content']];
        $body = ['model' => $s['model'], 'max_tokens' => self::MAX_TOKENS];
        if ($s['id'] === 'groq' && str_starts_with($s['model'], 'openai/gpt-oss')) $body['reasoning_effort'] = 'low';   // thinking counts in the small free allowance
        if ($tools) $body['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['inputSchema']]], $tools);
        for ($round = 0; $round < 5; $round++) {
            try {
                $res = self::post($s, $s['base'].'/chat/completions', $body + ['messages' => $msgs], $until);
            } catch (FreeAiException $e) {
                if ($e->getCode() !== 400 || $round > 0 || empty($body['tools'])) throw $e;
                // Some free models cannot use tools: answer without figures, and never invent them.
                unset($body['tools']);
                $msgs[0]['content'] .= "\n\nYou cannot read the business's figures right now. If they are needed, say so and link to the right report. Never state a figure.";
                $res = self::post($s, $s['base'].'/chat/completions', $body + ['messages' => $msgs], $until);
            }
            $msg = $res->json('choices.0.message') ?? [];
            $calls = $msg['tool_calls'] ?? [];
            if (! $calls) return (string) ($msg['content'] ?? '');
            $msgs[] = ['role' => 'assistant', 'content' => $msg['content'] ?? null, 'tool_calls' => $calls];
            foreach ($calls as $c) {
                $msgs[] = ['role' => 'tool', 'tool_call_id' => (string) ($c['id'] ?? ''),
                    'content' => $run((string) ($c['function']['name'] ?? ''), json_decode((string) ($c['function']['arguments'] ?? ''), true) ?: [])];
            }
        }
        throw new FreeAiException($s['name'].' needed too many steps for one question.');
    }

    private static function post(array $s, string $url, array $body, float $until, bool $again = true): Response
    {
        $left = (int) ($until - microtime(true));
        if ($left < 2) throw new FreeAiException($s['name'].' took too long to answer.');
        $http = Http::acceptJson()->connectTimeout(min(10, $left))->timeout(min(40, $left))
            ->withOptions(['force_ip_resolve' => 'v4']);   // as the installer does: IPv6 on the server is not relied on
        $http = $s['id'] === 'gemini' ? $http->withHeaders(['x-goog-api-key' => $s['key']])
            : $http->withToken($s['key'])->withHeaders(['HTTP-Referer' => url('/'), 'X-Title' => PlatformSetting::read('platform_name') ?: 'Gokatale POS']);
        try {
            $res = $http->post($url, $body);
        } catch (ConnectionException $e) {
            // The address and curl's own error number, never the key: enough to tell a blocked server from a slow service.
            $c = $e->getPrevious() instanceof \GuzzleHttp\Exception\ConnectException ? $e->getPrevious()->getHandlerContext() : [];
            $no = (int) ($c['errno'] ?? 0);
            throw new FreeAiException(match (true) {
                $no === 6 => 'This server could not find the address of '.$s['name'].' (DNS problem on the server).',
                $no === 28 && ($c['appconnect_time'] ?? 0) > 0 => $s['name'].' was reached but did not answer in time. Try again in a minute.',
                in_array($no, [7, 28], true) => 'This server cannot open a connection to '.$s['name'].'. The key was not checked. The server\'s outgoing connections (port 443) may be blocked: ask the VPS company.',
                default => 'No secure connection to '.$s['name'].' from this server. The key was not checked.',
            }.($no ? ' (code '.$no.')' : ''), 0, 60);
        }
        if ($res->successful()) return $res;

        $status = $res->status();
        $wait = (int) ceil((float) $res->header('Retry-After'));
        // Over the limit for this minute: a short wait is better than losing the answer.
        if ($status === 429 && $again && $wait > 0 && $wait <= 8 && $wait + 5 < $until - microtime(true)) {
            sleep($wait);

            return self::post($s, $url, $body, $until, false);
        }
        $why = $res->json('error.message') ?? $res->json('0.error.message') ?? '';
        $why = is_string($why) ? mb_substr($why, 0, 250) : '';
        if (in_array($status, [401, 403], true) || ($status === 400 && stripos($why, 'api key') !== false)) {
            throw new FreeAiException($s['name'].' did not accept the key. Copy it again from their site, or make a new one.'.($why ? ' They say: '.$why : ''), 401, 600);
        }
        throw match (true) {
            $status === 429 => new FreeAiException($s['name'].' has no free questions left for now (too many this minute or today).', 429, max(60, min(3600, $wait))),
            $status === 402 => new FreeAiException($s['name'].' asks for payment for this model. Use a free model.', 402, 600),
            $status === 404 => new FreeAiException($s['name'].' no longer has the model "'.$s['model'].'", or it is not free. Type another model below.'.($why ? ' They say: '.$why : ''), 404, 600),
            $status === 413 => new FreeAiException('The question was too long for '.$s['name'].'\'s free limit.', 413),
            default => new FreeAiException($s['name'].' answered with error '.$status.'.'.($why ? ' They say: '.$why : ''), $status, $status >= 500 ? 60 : 0),
        };
    }
}

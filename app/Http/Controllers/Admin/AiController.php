<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\FreeAi;
use App\Services\FreeAiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Super admin > Gokatale AI: how to get free AI keys, where to paste them, and the assistant's limits. */
class AiController extends Controller
{
    private const DEFAULTS = ['ai_assistant' => '1', 'ai_engine' => 'auto', 'ai_free_provider' => 'gemini', 'ai_daily_limit' => '40', 'ai_site' => '1', 'ai_site_visitor_limit' => '10', 'ai_site_daily_limit' => '300'];

    /** How to get each key. The limits are the services' own figures on 29 Dec 2026, except where the text says otherwise. */
    private const GUIDES = [
        'gemini' => [
            'why' => 'Best one to start with: only a Google account is needed, it works in Uganda, and it is said to allow the most free questions.',
            'link' => 'https://aistudio.google.com/apikey', 'button' => 'Open Google AI Studio', 'starts' => 'AQ. or AIza',
            'steps' => ['Open Google AI Studio and sign in with a Google (Gmail) account.', 'Accept the terms the first time.', 'Press "Create API key". If it asks for a project, take the one it suggests or make a new one.', 'Copy the key and paste it in the box below.', 'Do not add a bank card or "Set up billing" there: that ends the free use.'],
            'limit' => 'Google shows your exact free limit at aistudio.google.com/rate-limit. Other sites report about 500 a day for this model; Google does not publish a number.',
            'privacy' => 'With a free key, Google may use the questions and answers to improve its products.',
        ],
        'groq' => [
            'why' => 'Very fast. A good second key for when Gemini has no free questions left.',
            'link' => 'https://console.groq.com/keys', 'button' => 'Open Groq keys', 'starts' => 'gsk_',
            'steps' => ['Open the Groq console and sign up with Google or an email address. No bank card is needed.', 'Go to "API Keys" and press "Create API Key".', 'Type a name, for example Gokatale, and confirm.', 'Copy the key straight away, because Groq shows it only once.', 'Paste it in the box below.'],
            'limit' => '100 requests a day and 10 a minute (lowered by Groq in December 2026).',
            'privacy' => 'Groq says it does not keep the questions and answers by default. It may log them for up to 30 days when it looks into errors or abuse.',
        ],
        'openrouter' => [
            'why' => 'A spare key. It picks any free model that is available, so answers can be slower and less even.',
            'link' => 'https://openrouter.ai/settings/keys', 'button' => 'Open OpenRouter keys', 'starts' => 'sk-or-',
            'steps' => ['Open OpenRouter and sign up with Google or an email address. No bank card is needed.', 'Go to "Keys" and press "Create key".', 'Type a name, for example Gokatale. Leave the credit limit empty.', 'Copy the key straight away, because it is shown only once.', 'Paste it in the box below.'],
            'limit' => '50 requests a day and 20 a minute. An account that has ever bought 10 dollars of credit gets 1,000 a day.',
            'privacy' => 'Some of the companies that run its free models may keep the questions and train on them.',
        ],
    ];

    private function rules(): array
    {
        $rules = [
            'ai_assistant' => ['required', 'in:0,1'], 'ai_site' => ['required', 'in:0,1'],
            'ai_engine' => ['required', 'in:auto,claude,free,basic'],
            'ai_free_provider' => ['required', 'in:'.implode(',', array_keys(FreeAi::SERVICES))],
            'ai_daily_limit' => ['required', 'integer', 'min:0', 'max:1000'],
            'ai_site_visitor_limit' => ['required', 'integer', 'min:0', 'max:100'],
            'ai_site_daily_limit' => ['required', 'integer', 'min:0', 'max:10000'],
            'ai_free_base_url' => ['nullable', 'url:https', 'max:200'],
            'anthropic_api_key' => ['nullable', 'string', 'max:300', 'regex:/^\s*sk-ant-[A-Za-z0-9_\-]+\s*$/'],
        ];
        foreach (array_keys(FreeAi::SERVICES) as $id) {
            $rules['ai_key_'.$id] = ['nullable', 'string', 'max:300', 'regex:/^\s*[A-Za-z0-9_\-\.:]+\s*$/'];
            $rules['ai_model_'.$id] = ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-\.:\/~]+$/'];
        }

        return $rules;
    }

    public function edit(): View
    {
        $values = $saved = $last = [];
        foreach (array_keys($this->rules()) as $k) {
            if (self::secret($k)) $saved[$k] = PlatformSetting::readSecret($k) !== '';
            else $values[$k] = PlatformSetting::read($k, self::DEFAULTS[$k] ?? '');
        }
        foreach (array_keys(FreeAi::SERVICES) as $id) $last[$id] = FreeAi::last($id);

        return view('admin.ai', ['services' => FreeAi::SERVICES, 'guides' => self::GUIDES, 'values' => $values, 'saved' => $saved, 'last' => $last]);
    }

    private static function secret(string $k): bool
    {
        return $k === 'anthropic_api_key' || str_starts_with($k, 'ai_key_');
    }

    /** Saves everything on the page. The buttons "Save and test" and "Remove key" also name one service. */
    public function update(Request $request): RedirectResponse
    {
        $d = $request->validate($this->rules(), [
            'anthropic_api_key.regex' => 'The Anthropic API key starts with sk-ant-.',
            'ai_key_*.regex' => 'That does not look like a key. Copy only the key, without spaces or quotes.',
            'ai_key_gemini.regex' => 'That does not look like a Gemini key. Copy only the key, without spaces or quotes.',
            'ai_key_groq.regex' => 'That does not look like a Groq key. Copy only the key, without spaces or quotes.',
            'ai_key_openrouter.regex' => 'That does not look like an OpenRouter key. Copy only the key, without spaces or quotes.',
        ]);
        foreach (array_keys($this->rules()) as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if (self::secret($k)) {
                if ($v !== '') PlatformSetting::writeSecret($k, $v);
            } else {
                PlatformSetting::write($k, $v);
            }
        }
        foreach (array_keys(FreeAi::SERVICES) as $id) {
            if (($d['ai_key_'.$id] ?? '') || $request->input('remove') === $id) FreeAi::reset($id);
        }

        $to = fn (string $id) => redirect()->to(route('admin.ai.edit').'#'.$id);
        $id = (string) $request->input('remove');
        if (isset(FreeAi::SERVICES[$id])) {
            PlatformSetting::writeSecret('ai_key_'.$id, '');

            return $to($id)->with('ok', 'The '.FreeAi::SERVICES[$id]['name'].' key was removed.');
        }
        $id = (string) $request->input('test');
        if (isset(FreeAi::SERVICES[$id])) {
            $s = FreeAi::service($id);
            if (! $s) return $to($id)->with('error', 'Settings saved. '.FreeAi::SERVICES[$id]['name'].' cannot be tested yet: paste its key first'.($id === 'custom' ? ', with the address and the model' : '').'.');
            try {
                return $to($id)->with('ok', $s['name'].' works. It answered: "'.mb_substr(FreeAi::test($s), 0, 200).'"');
            } catch (FreeAiException $e) {
                return $to($id)->with('error', 'Settings saved, but the test failed. '.$e->getMessage());
            }
        }

        return back()->with('ok', 'Gokatale AI settings saved.');
    }
}

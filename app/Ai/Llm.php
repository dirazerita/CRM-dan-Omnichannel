<?php

namespace App\Ai;

use App\Support\SafeHttp;
use App\Support\Tenant;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pintu ke model bahasa. Pemilik bisnis memakai kunci API miliknya sendiri:
 * Claude (SDK resmi Anthropic) atau layanan lain dengan format chat completions.
 */
class Llm
{
    public const DEFAULT_MODEL = 'claude-opus-5-6';

    public static function provider(): string
    {
        return Tenant::secret('ai.key') ? (string) Tenant::setting('ai.provider', 'anthropic') : 'demo';
    }

    public static function ready(): bool
    {
        return self::provider() !== 'demo';
    }

    public static function model(): string
    {
        return (string) (Tenant::setting('ai.model') ?: self::DEFAULT_MODEL);
    }

    /**
     * Satu putaran percakapan, termasuk memanggil alat sampai model selesai menjawab.
     *
     * @param  list<array{role:string,content:string|array}>  $messages  isi bisa teks atau [['type'=>'text','text'=>..], ['type'=>'image','mime'=>..,'data'=>base64]]
     * @param  list<array{name:string,description:string,schema:array}>  $tools
     * @param  ?callable(string,array):string  $exec
     * @return array{text:string,json:?array,input_tokens:int,output_tokens:int,stop:string}
     */
    public static function chat(string $system, array $messages, array $tools = [], ?callable $exec = null, ?array $schema = null, int $maxTurns = 6): array
    {
        if (! self::ready()) {
            throw new RuntimeException('Kunci AI belum diisi. Buka Pengaturan > AI.');
        }

        return self::provider() === 'anthropic'
            ? self::anthropic($system, $messages, $tools, $exec, $schema, $maxTurns)
            : self::compatible($system, $messages, $tools, $exec, $schema, $maxTurns);
    }

    private static function anthropic(string $system, array $messages, array $tools, ?callable $exec, ?array $schema, int $maxTurns): array
    {
        $client = new \Anthropic\Client(apiKey: Tenant::secret('ai.key'), requestOptions: ['timeout' => 90.0, 'maxRetries' => 1]);
        $msgs = array_map(fn ($m) => ['role' => $m['role'], 'content' => is_string($m['content']) ? $m['content'] : array_map(fn ($p) => $p['type'] === 'image'
            ? ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $p['mime'], 'data' => $p['data']]] : ['type' => 'text', 'text' => $p['text']], $m['content'])], $messages);
        $args = [
            'model' => self::model(), 'maxTokens' => 8000,
            // Instruksi dan daftar alat tidak berubah antar pesan, jadi disimpan di cache agar lebih murah.
            'system' => [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            'outputConfig' => ['effort' => (string) Tenant::setting('ai.effort', 'low')] + ($schema ? ['format' => ['type' => 'json_schema', 'schema' => $schema]] : []),
        ];
        if ($tools) {
            $args['tools'] = array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'inputSchema' => $t['schema']], $tools);
        }
        $in = $out = 0;
        for ($i = 0; $i < $maxTurns; $i++) {
            $r = $client->messages->create(...$args, messages: $msgs);
            $in += $r->usage->inputTokens + (int) ($r->usage->cacheReadInputTokens ?? 0) + (int) ($r->usage->cacheCreationInputTokens ?? 0);
            $out += $r->usage->outputTokens;
            $text = '';
            $calls = [];
            foreach ($r->content as $b) {
                if ($b->type === 'text') {
                    $text .= $b->text;
                } elseif ($b->type === 'tool_use') {
                    $calls[] = $b;
                }
            }
            if ($r->stopReason === 'tool_use' && $calls && $exec) {
                $msgs[] = ['role' => 'assistant', 'content' => $r->content];
                $msgs[] = ['role' => 'user', 'content' => array_map(fn ($b) => ['type' => 'tool_result', 'toolUseID' => $b->id, 'content' => $exec($b->name, (array) $b->input)], $calls)];

                continue;
            }
            if (in_array($r->stopReason, ['refusal', 'schema_enforcement_failed'], true)) {
                return ['text' => '', 'json' => null, 'input_tokens' => $in, 'output_tokens' => $out, 'stop' => $r->stopReason];
            }

            return ['text' => trim($text), 'json' => $schema ? json_decode($text, true) : null, 'input_tokens' => $in, 'output_tokens' => $out, 'stop' => (string) $r->stopReason];
        }

        return ['text' => '', 'json' => null, 'input_tokens' => $in, 'output_tokens' => $out, 'stop' => 'max_turns'];
    }

    private static function compatible(string $system, array $messages, array $tools, ?callable $exec, ?array $schema, int $maxTurns): array
    {
        $base = rtrim((string) Tenant::setting('ai.base_url'), '/');
        if ($base === '') {
            throw new RuntimeException('Alamat API AI belum diisi.');
        }
        if ($schema) {
            $system .= "\n\nJawab hanya dengan JSON yang mengikuti skema ini:\n".json_encode($schema, JSON_UNESCAPED_UNICODE);
        }
        $msgs = [['role' => 'system', 'content' => $system], ...array_map(fn ($m) => ['role' => $m['role'], 'content' => is_string($m['content']) ? $m['content'] : array_map(fn ($p) => $p['type'] === 'image'
            ? ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$p['mime'].';base64,'.$p['data']]] : $p, $m['content'])], $messages)];
        $in = $out = 0;
        for ($i = 0; $i < $maxTurns; $i++) {
            $body = ['model' => self::model(), 'messages' => $msgs];
            if ($tools) {
                $body['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']]], $tools);
            }
            $r = SafeHttp::to($base.'/chat/completions')->timeout(90)->withToken(Tenant::secret('ai.key'))->post($base.'/chat/completions', $body);
            if ($r->failed()) {
                throw new RuntimeException('Layanan AI menjawab kode '.$r->status().': '.Str::limit((string) ($r->json('error.message') ?? $r->body()), 200));
            }
            $in += (int) $r->json('usage.prompt_tokens');
            $out += (int) $r->json('usage.completion_tokens');
            $msg = $r->json('choices.0.message') ?? [];
            if (! empty($msg['tool_calls']) && $exec) {
                $msgs[] = $msg;
                foreach ($msg['tool_calls'] as $call) {
                    $msgs[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'content' => $exec($call['function']['name'], json_decode($call['function']['arguments'] ?: '{}', true) ?: [])];
                }

                continue;
            }
            $text = trim((string) ($msg['content'] ?? ''));
            $json = null;
            if ($schema) {
                $json = json_decode(preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text), true);
            }

            return ['text' => $text, 'json' => $json, 'input_tokens' => $in, 'output_tokens' => $out, 'stop' => (string) $r->json('choices.0.finish_reason')];
        }

        return ['text' => '', 'json' => null, 'input_tokens' => $in, 'output_tokens' => $out, 'stop' => 'max_turns'];
    }
}

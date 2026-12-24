<?php

namespace Tests\Feature;

use App\Ai\Llm;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Menjalankan SDK resmi terhadap server tiruan di komputer ini, untuk memeriksa bentuk permintaan dan pembacaan jawaban. */
class AnthropicTest extends TestCase
{
    use RefreshDatabase;

    public function test_permintaan_dan_panggilan_alat(): void
    {
        $dir = sys_get_temp_dir().'/anthropic-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/index.php', <<<'PHP'
        <?php
        $n = count(glob(__DIR__.'/req-*'));
        file_put_contents(__DIR__."/req-$n.json", file_get_contents('php://input'));
        header('Content-Type: application/json');
        $base = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]];
        echo json_encode($base + ($n === 0
            ? ['stop_reason' => 'tool_use', 'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'tanda'], ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'cari', 'input' => ['q' => 'garansi']]]]
            : ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Garansi satu tahun.']]]));
        PHP);
        $port = random_int(20000, 40000);
        $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $dir.'/index.php'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        try {
            for ($i = 0; $i < 50 && ! @fsockopen('127.0.0.1', $port); $i++) {
                usleep(100000);
            }
            putenv("ANTHROPIC_BASE_URL=http://127.0.0.1:{$port}");
            $w = $this->shop();
            $w->putSecrets(['ai.key' => 'kunci-uji']);
            Tenant::set($w->fresh());
            $seen = [];
            $r = Llm::chat('Kamu CS', [['role' => 'user', 'content' => 'Garansinya?']], [['name' => 'cari', 'description' => 'Cari', 'schema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string']], 'required' => ['q'], 'additionalProperties' => false]]], function ($n, $a) use (&$seen) {
                $seen[] = [$n, $a];

                return 'Garansi 1 tahun';
            });
        } finally {
            putenv('ANTHROPIC_BASE_URL');
            proc_terminate($p);
        }
        $this->assertSame([['cari', ['q' => 'garansi']]], $seen);
        $this->assertSame(['Garansi satu tahun.', 20, 10], [$r['text'], $r['input_tokens'], $r['output_tokens']]);
        $a = json_decode(file_get_contents($dir.'/req-0.json'), true);
        $b = json_decode(file_get_contents($dir.'/req-1.json'), true);
        $this->assertSame('claude-opus-5-6', $a['model']);
        $this->assertSame(['effort' => 'low'], $a['output_config']);
        $this->assertSame('ephemeral', $a['system'][0]['cache_control']['type']);
        $this->assertSame('object', $a['tools'][0]['input_schema']['type']);
        $this->assertEquals(['type' => 'thinking', 'thinking' => '', 'signature' => 'tanda'], $b['messages'][1]['content'][0]);
        $this->assertSame('tu_1', $b['messages'][2]['content'][0]['tool_use_id']);
    }
}

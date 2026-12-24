<?php

namespace App\Integrations;

use App\Models\AppInstall;
use App\Services\EventBus;
use App\Support\SafeHttp;
use App\Support\Tenant;
use Illuminate\Http\Client\Response;
use RuntimeException;

/** Mengirim kejadian ke aplikasi yang dipasang dari Toko aplikasi. */
class Sender
{
    public static function handle(string $event, array $ctx): void
    {
        $apps = AppInstall::where('is_active', true)->get()->filter(fn ($a) => in_array($event, $a->events ?? [], true) && (Catalog::get($a->app)['kind'] ?? '') === 'event');
        if ($apps->isEmpty()) {
            return;
        }
        $p = EventBus::payload($event, $ctx);
        $ws = Tenant::id();
        foreach ($apps as $a) {
            $run = fn () => Tenant::run($ws, fn () => self::deliver($a, $p));
            app()->runningInConsole() ? $run() : defer($run)->always();
        }
    }

    public static function deliver(AppInstall $a, array $p): bool
    {
        try {
            $r = self::send($a, $p, self::brief($p));
            if ($r && $r->failed()) {
                throw new RuntimeException('Ditolak dengan kode '.$r->status().': '.mb_substr(strip_tags($r->body()), 0, 200));
            }
            $a->update(['runs' => $a->runs + ($r ? 1 : 0), 'last_run_at' => now(), 'last_error' => null]);

            return true;
        } catch (\Throwable $e) {
            // Pesan galat bisa memuat alamat webhook, yang merupakan rahasia.
            $a->update(['last_error' => mb_substr(str_replace(array_filter(array_map('strval', array_values($a->secrets ?? [])), fn ($x) => strlen($x) > 5), '***', $e->getMessage()), 0, 480), 'last_run_at' => now()]);

            return false;
        }
    }

    /** @return array{title:string,name:string,phone:string,email:string,value:float,detail:string,url:?string} */
    public static function brief(array $p): array
    {
        $c = $p['contact'] ?? [];
        $detail = match (true) {
            isset($p['order']) => $p['order']['number'].': '.collect($p['order']['items'])->map(fn ($i) => $i['qty'].' x '.$i['name'])->join(', '),
            isset($p['ticket']) => $p['ticket']['number'].': '.$p['ticket']['subject'], isset($p['deal']) => $p['deal']['title'], isset($p['message']) => mb_substr((string) $p['message']['text'], 0, 300),
            isset($p['booking']) => (string) $p['booking']['service'], isset($p['data']) => collect($p['data'])->map(fn ($v, $k) => is_scalar($v) ? $k.': '.$v : null)->filter()->join("\n"), default => '',
        };

        return ['title' => EventBus::EVENTS[$p['event']] ?? $p['event'], 'name' => (string) ($c['name'] ?? ''), 'phone' => ltrim((string) ($c['phone'] ?? ''), '+'), 'email' => (string) ($c['email'] ?? ''), 'value' => (float) ($p['order']['total'] ?? $p['deal']['value'] ?? 0), 'detail' => $detail, 'url' => $p['order']['url'] ?? null];
    }

    private static function send(AppInstall $a, array $p, array $b): ?Response
    {
        $v = fn (string $k) => (string) $a->value($k);
        $post = fn (string $u, array $d, array $h = []) => SafeHttp::to($u)->withHeaders($h)->acceptJson()->post($u, $d);
        $line = trim($b['title'].($b['name'] ? ' - '.$b['name'] : '').($b['value'] > 0 ? ', '.rupiah($b['value']) : '')."\n".$b['detail']);
        $at = now(tz())->format('Y-m-d H:i');
        $job = mb_substr($b['title'].': '.trim(($b['name'] ? $b['name'].', ' : '').$b['detail'], ', '), 0, 200);
        [$first, $last] = array_pad(explode(' ', $b['name'], 2), 2, '');

        return match ($a->app) {
            'slack', 'google_chat' => $post($v('url'), ['text' => $line]),
            'discord' => $post($v('url'), ['content' => mb_substr($line, 0, 1900), 'allowed_mentions' => ['parse' => []]]),
            'teams' => $post($v('url'), ['type' => 'message', 'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive', 'content' => ['type' => 'AdaptiveCard', 'version' => '1.4', 'body' => [['type' => 'TextBlock', 'weight' => 'Bolder', 'text' => $b['title'], 'wrap' => true], ['type' => 'TextBlock', 'text' => $line, 'wrap' => true]]]]]]),
            'telegram_notify' => $post('https://api.telegram.org/bot'.$v('token').'/sendMessage', ['chat_id' => $v('chat_id'), 'text' => $line]),
            'ntfy' => SafeHttp::to($v('url'))->withHeaders(['Title' => '=?UTF-8?B?'.base64_encode($b['title']).'?='])->withBody($line, 'text/plain')->post($v('url')),
            // Apps Script menjawab dengan pengalihan ke halaman hasil; barisnya sudah tertulis saat itu.
            'google_sheets' => self::redirectOk($post($v('url'), ['sheet' => $b['title'], 'header' => ['Waktu', 'Nama', 'Telepon', 'Email', 'Nilai', 'Keterangan'], 'row' => [$at, self::cell($b['name']), self::cell($b['phone']), self::cell($b['email']), $b['value'], self::cell($b['detail'])]])),
            'airtable' => $post('https://api.airtable.com/v0/'.rawurlencode($v('base')).'/'.rawurlencode($v('table')), ['fields' => ['Kejadian' => $b['title'], 'Nama' => $b['name'], 'Telepon' => $b['phone'], 'Email' => $b['email'], 'Nilai' => (string) $b['value'], 'Keterangan' => $b['detail'], 'Waktu' => $at], 'typecast' => true], ['Authorization' => 'Bearer '.$v('token')]),
            'notion' => $post('https://api.notion.com/v1/pages', ['parent' => ['database_id' => $v('database')], 'properties' => ['title' => ['title' => [['text' => ['content' => mb_substr($b['title'].($b['name'] ? ' - '.$b['name'] : ''), 0, 200)]]]]], 'children' => [['object' => 'block', 'type' => 'paragraph', 'paragraph' => ['rich_text' => [['type' => 'text', 'text' => ['content' => mb_substr($line."\n".$at, 0, 1900)]]]]]]], ['Authorization' => 'Bearer '.$v('token'), 'Notion-Version' => '2022-06-28']),
            'trello' => $post('https://api.trello.com/1/cards?'.http_build_query(['key' => $v('key'), 'token' => $v('token')]), ['idList' => $v('list'), 'name' => mb_substr($b['detail'] ?: $b['title'], 0, 200), 'desc' => $line]),
            'mailchimp' => $b['email'] ? SafeHttp::to($u = 'https://'.self::dc($v('key')).'.api.mailchimp.com/3.0/lists/'.rawurlencode($v('list')).'/members/'.md5(mb_strtolower($b['email'])))->withBasicAuth('crm', $v('key'))->put($u, ['email_address' => $b['email'], 'status_if_new' => 'pending', 'merge_fields' => ['FNAME' => $first, 'LNAME' => $last]]) : null,
            'brevo' => $b['email'] ? $post('https://api.brevo.com/v3/contacts', ['email' => $b['email'], 'attributes' => ['FIRSTNAME' => $first, 'LASTNAME' => $last], 'listIds' => [(int) $v('list')], 'updateEnabled' => true], ['api-key' => $v('key')]) : null,
            'hubspot' => $b['email'] || $b['phone'] ? self::conflictOk($post('https://api.hubapi.com/crm/v3/objects/contacts', ['properties' => array_filter(['email' => $b['email'], 'firstname' => $first, 'lastname' => $last, 'phone' => $b['phone']])], ['Authorization' => 'Bearer '.$v('token')])) : null,
            'ga4' => isset($p['order']) ? $post('https://www.google-analytics.com/mp/collect?'.http_build_query(['measurement_id' => $v('measurement_id'), 'api_secret' => $v('secret')]), ['client_id' => 'crm.'.($p['order']['contact_id'] ?? $p['order']['id']), 'events' => [['name' => 'purchase', 'params' => ['transaction_id' => $p['order']['number'], 'currency' => 'IDR', 'value' => $p['order']['total'], 'items' => array_map(fn ($i) => ['item_name' => $i['name'], 'quantity' => $i['qty'], 'price' => $i['price']], $p['order']['items'])]]]]) : null,
            'lark' => self::must($post($v('url'), ['msg_type' => 'text', 'content' => ['text' => $line]]), fn ($r) => ! $r->json('code'), 'msg'),
            'clickup' => $post('https://api.clickup.com/api/v2/list/'.rawurlencode($v('list')).'/task', ['name' => $job, 'description' => $line], ['Authorization' => $v('token')]),
            'asana' => $post('https://app.asana.com/api/1.0/tasks', ['data' => ['name' => $job, 'notes' => $line, 'projects' => [$v('list')]]], ['Authorization' => 'Bearer '.$v('token')]),
            'jira' => SafeHttp::to($u = 'https://'.self::host($v('shop'), 'atlassian.net').'/rest/api/2/issue')->withBasicAuth($v('email'), $v('token'))->acceptJson()->post($u, ['fields' => ['project' => ['key' => $v('list')], 'summary' => str_replace("\n", ' ', $job), 'description' => $line, 'issuetype' => ['name' => $v('table') ?: 'Task']]]),
            'monday' => self::must($post('https://api.monday.com/v2', ['query' => 'mutation ($b: ID!, $n: String!) { create_item(board_id: $b, item_name: $n) { id } }', 'variables' => ['b' => $v('list'), 'n' => $job]], ['Authorization' => $v('token'), 'API-Version' => '2026-10']), fn ($r) => ! $r->json('errors'), 'errors.0.message'),
            'zendesk' => SafeHttp::to($u = 'https://'.self::host($v('shop'), 'zendesk.com').'/api/v2/tickets.json')->withBasicAuth($v('email').'/token', $v('token'))->acceptJson()->post($u, ['ticket' => ['subject' => $job, 'comment' => ['body' => $line]] + ($b['email'] ? ['requester' => ['name' => $b['name'] ?: $b['email'], 'email' => $b['email']]] : [])]),
            'freshdesk' => $b['email'] || $b['phone'] ? SafeHttp::to($u = 'https://'.self::host($v('shop'), 'freshdesk.com').'/api/v2/tickets')->withBasicAuth($v('key'), 'X')->acceptJson()->post($u, array_filter(['subject' => $job, 'description' => nl2br(e($line)), 'name' => $b['name'] ?: 'Pelanggan', 'email' => $b['email'], 'phone' => $b['phone']]) + ['status' => 2, 'priority' => 1, 'source' => 2]) : null,
            'pipedrive' => $b['name'] !== '' ? $post('https://'.self::host($v('shop'), 'pipedrive.com').'/api/v2/persons', array_filter(['name' => $b['name'], 'emails' => $b['email'] ? [['value' => $b['email'], 'primary' => true]] : null, 'phones' => $b['phone'] ? [['value' => '+'.$b['phone'], 'primary' => true]] : null]), ['x-api-token' => $v('token')]) : null,
            'klaviyo' => $b['email'] || $b['phone'] ? self::conflictOk($post('https://a.klaviyo.com/api/profiles', ['data' => ['type' => 'profile', 'attributes' => array_filter(['email' => $b['email'], 'phone_number' => $b['phone'] ? '+'.$b['phone'] : null, 'first_name' => $first, 'last_name' => $last])]], ['Authorization' => 'Klaviyo-API-Key '.$v('key'), 'revision' => '2025-10-15'])) : null,
            'mailerlite' => $b['email'] ? $post('https://connect.mailerlite.com/api/subscribers', array_filter(['email' => $b['email'], 'fields' => array_filter(['name' => $first, 'last_name' => $last, 'phone' => $b['phone']]), 'groups' => $v('list') !== '' ? [$v('list')] : null, 'status' => 'unconfirmed']), ['Authorization' => 'Bearer '.$v('key')]) : null,
            'activecampaign' => $b['email'] ? SafeHttp::to($u = 'https://'.self::host($v('shop'), 'api-us1.com').'/api/3/contact/sync')->withHeaders(['Api-Token' => $v('key')])->acceptJson()->post($u, ['contact' => ['email' => $b['email'], 'firstName' => $first, 'lastName' => $last, 'phone' => $b['phone']]]) : null,
            'kirimemail' => $b['email'] ? SafeHttp::to($u = 'https://api.kirim.email/v3/subscriber/')->withHeaders(['Auth-Id' => $v('client'), 'Auth-Token' => hash_hmac('sha256', $v('client').'::'.$v('token').'::'.($ts = time()), $v('token')), 'Timestamp' => (string) $ts])->acceptJson()->asForm()->post($u, ['email' => $b['email'], 'full_name' => $b['name'] ?: $b['email'], 'lists' => $v('list'), 'fields' => ['phone' => $b['phone']]]) : null,
            'mailketing' => $b['email'] ? $post('https://api.mailketing.co.id/api/v2/subscribers', array_filter(['list_id' => (int) $v('list'), 'email' => $b['email'], 'first_name' => $first, 'last_name' => $last, 'mobile' => $b['phone']]), ['Authorization' => 'Bearer '.$v('token')]) : null,
            'tiktok_events' => isset($p['order']) ? self::must($post('https://business-api.tiktok.com/open_api/v1.3/event/track/', ['event_source' => 'web', 'event_source_id' => $v('list'), 'data' => [['event' => 'CompletePayment', 'event_time' => time(), 'event_id' => $p['order']['number'], 'user' => (object) array_filter(['email' => $b['email'] ? hash('sha256', mb_strtolower(trim($b['email']))) : null, 'phone' => $b['phone'] ? hash('sha256', '+'.$b['phone']) : null]), 'properties' => ['currency' => 'IDR', 'value' => $p['order']['total'], 'contents' => array_map(fn ($i) => ['content_name' => $i['name'], 'quantity' => $i['qty'], 'price' => $i['price']], $p['order']['items'])]]]], ['Access-Token' => $v('token')]), fn ($r) => ! $r->json('code'), 'message') : null,
            'accurate' => isset($p['order']) ? Accounting::accurate($a, $p['order']) : null,
            'jurnal' => isset($p['order']) ? Accounting::jurnal($a, $p['order']) : null,
            'zapier', 'make', 'n8n', 'pabbly' => $post($v('url'), $p),
            default => null,
        };
    }

    private static function dc(string $key): string
    {
        $d = substr((string) strrchr($key, '-'), 1);

        return preg_match('/^[a-z]{2}\d{1,3}$/', $d) ? $d : throw new RuntimeException('API key Mailchimp harus berakhiran kode pusat data, misalnya -us21.');
    }

    /** Beberapa layanan menjawab kode 200 juga saat menolak. */
    private static function must(Response $r, \Closure $ok, string $why): Response
    {
        return $r->failed() || $ok($r) ? $r : throw new RuntimeException('Ditolak: '.mb_substr((string) ($r->json($why) ?? 'tanpa keterangan'), 0, 250));
    }

    /** Nama toko atau subdomain boleh diisi pendek, dengan akhiran, atau disalin dari bilah alamat. */
    private static function host(string $s, string $zone): string
    {
        $h = preg_replace('~^https?://|/.*$~', '', mb_strtolower(trim($s)));
        $h = str_contains($h, '.') ? $h : $h.'.'.$zone;

        return preg_match('/^[a-z0-9][a-z0-9-]*(\.[a-z0-9-]+)+$/', $h) && str_ends_with($h, $zone === 'api-us1.com' ? '.com' : '.'.$zone) ? $h : throw new RuntimeException('Nama akun belum benar. Contoh: nama-anda.'.$zone);
    }

    /** Teks dari pelanggan tidak boleh dibaca spreadsheet sebagai rumus. */
    private static function cell(string $s): string
    {
        return $s !== '' && str_contains('=+-@', $s[0]) ? "'".$s : $s;
    }

    private static function redirectOk(Response $r): ?Response
    {
        return $r->redirect() ? new Response(new \GuzzleHttp\Psr7\Response(200)) : $r;
    }

    private static function conflictOk(Response $r): ?Response
    {
        return $r->status() === 409 ? new Response(new \GuzzleHttp\Psr7\Response(200)) : $r;
    }
}

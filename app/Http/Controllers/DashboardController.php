<?php

namespace App\Http\Controllers;

use App\Models\AiAction;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\KbArticle;
use App\Models\Order;
use App\Models\Quote;
use App\Models\SurveyResponse;
use App\Models\Target;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\Reports;
use App\Support\Tenant;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        $todo = [];
        $add = function (string $icon, int $n, string $text, string $url, string $tone = '') use (&$todo) {
            if ($n > 0) {
                $todo[] = compact('icon', 'n', 'text', 'url', 'tone');
            }
        };
        $chats = null;
        if (izin('inbox.view')) {
            $c = fn () => Conversation::visibleTo($u)->where('status', 'open');
            $add('timer', $c()->where('sla_breached', true)->whereNotNull('waiting_since')->count(), 'chat melewati batas waktu balas', route('inbox', ['view' => 'late']), 'bad');
            $add('message-circle', $c()->where('assignee_id', $u->id)->where('unread_count', '>', 0)->count(), 'chat Anda belum dibalas', route('inbox', ['view' => 'mine']));
            $add('user-plus', $c()->whereNull('assignee_id')->where('bot_active', false)->count(), 'chat belum ada petugasnya', route('inbox', ['view' => 'unassigned']));
            $chats = $c()->whereNotNull('waiting_since')->with('contact', 'channel', 'assignee')->orderBy('waiting_since')->limit(6)->get();
        }
        if (izin('ai.approve')) {
            $add('bot', AiAction::where('status', 'pending')->count(), 'tindakan AI menunggu persetujuan', route(izin('automation.edit') ? 'ai.index' : 'inbox'), 'warn');
        }
        if (izin('payments.verify')) {
            $add('receipt', Order::where('payment_status', 'review')->count(), 'bukti bayar perlu dicek', route('orders.index', ['payment' => 'review']), 'warn');
        }
        if (izin('commerce.view')) {
            $add('package', Order::where('payment_status', 'paid')->whereIn('status', ['new', 'processing'])->count(), 'pesanan lunas belum dikirim', route('orders.index', ['status' => 'processing']));
        }
        if (izin('tickets.view')) {
            $add('ticket', Ticket::whereNotIn('status', ['resolved', 'closed'])->where('resolve_due_at', '<', now())->count(), 'tiket lewat batas waktu', route('tickets.index', ['view' => 'late']), 'bad');
        }
        if (izin('quotes.approve')) {
            $add('file-check', Quote::where('status', 'approval')->count(), 'penawaran menunggu persetujuan', route('quotes.index', ['status' => 'approval']), 'warn');
        }
        $deals = fn () => Deal::where('status', 'open')->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $u->id));
        if (izin('deals.view')) {
            $add('hourglass', $deals()->with('stage')->get()->filter->isRotting()->count(), 'deal terlalu lama diam', route('deals.index', ['rotting' => 1]), 'warn');
        }
        [$a, $b] = Reports::range('30d');
        $stats = [];
        if (izin('reports.view')) {
            $in = Reports::inbox($a, $b);
            $stats['inbox'] = $in;
            $stats['csat'] = SurveyResponse::whereBetween('answered_at', [$a, $b])->whereHas('survey', fn ($q) => $q->where('type', 'csat'))->avg('score');
            if (izin('commerce.view')) {
                $stats['commerce'] = Reports::commerce($a, $b);
            }
        }
        if (izin('deals.view')) {
            $stats['deals'] = ['open' => $deals()->sum('value'), 'n' => $deals()->count(), 'won' => Deal::where('status', 'won')->whereBetween('closed_at', [$a, $b])->when(! izin('deals.all'), fn ($q) => $q->where('owner_id', $u->id))->sum('value')];
        }
        $target = Target::where('user_id', $u->id)->where('period', now(tz())->format('Y-m'))->where('metric', 'won_value')->first();
        $won = $target ? Deal::where('status', 'won')->where('closed_at', '>=', now(tz())->startOfMonth()->utc())->where(fn ($q) => $q->where('owner_id', $u->id)->orWhereHas('splits', fn ($s) => $s->where('user_id', $u->id)))->with('splits')->get()->sum(fn ($d) => $d->value * (\App\Services\Deals::shares($d)[$u->id] ?? 0)) : 0;

        return view('app.dashboard', [
            'todo' => $todo, 'chats' => $chats, 'stats' => $stats, 'target' => $target, 'won' => $won,
            'tasks' => Task::where('user_id', $u->id)->whereNull('done_at')->whereNotNull('due_at')->where('due_at', '<=', now(tz())->endOfDay()->utc())->with('contact')->orderBy('due_at')->limit(8)->get(),
            'setup' => izin('settings.manage') ? $this->setup() : [],
        ]);
    }

    /** Langkah awal untuk ruang kerja baru; hilang sendiri bila semua sudah selesai. */
    private function setup(): array
    {
        $ws = Tenant::get();
        $steps = [
            ['Hubungkan kanal chat pertama', Channel::where('type', '!=', 'webchat')->exists(), route('channels.index')],
            ['Undang anggota tim', $ws->users()->count() > 1, route('team.index')],
            ['Tambah atau impor kontak', Contact::exists(), route('contacts.index')],
            ['Tulis jawaban untuk pertanyaan yang sering muncul', KbArticle::exists(), route('kb.index')],
            ['Isi jam kerja dan pesan otomatis', (bool) $ws->setting('inbox.away'), route('settings.show', 'inbox')],
        ];

        return collect($steps)->every(fn ($s) => $s[1]) ? [] : $steps;
    }
}

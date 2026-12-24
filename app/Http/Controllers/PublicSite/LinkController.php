<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\CampaignRecipient;
use App\Models\ChatLink;
use App\Services\EventBus;
use App\Services\Timelines;
use App\Support\Tenant;
use Illuminate\Http\Request;

class LinkController extends PublicController
{
    private function recipient(string $code): CampaignRecipient
    {
        $x = CampaignRecipient::where('click_code', $code)->firstOrFail();
        $c = \App\Models\Campaign::withoutGlobalScope('workspace')->findOrFail($x->campaign_id);
        Tenant::set(\App\Models\Workspace::findOrFail($c->workspace_id));

        return $x;
    }

    /** Pembuka pratinjau tautan di WhatsApp atau Slack bukan klik dari orang. */
    private function isBot(Request $r): bool
    {
        return (bool) preg_match('/bot|crawl|spider|preview|facebookexternalhit|WhatsApp|Slack|Telegram/i', (string) $r->userAgent());
    }

    public function click(Request $r, string $code)
    {
        $x = $this->recipient($code);
        abort_unless($x->campaign->link_url, 404);
        if (! $this->isBot($r)) {
            $x->update(['clicked_at' => $x->clicked_at ?? now()]);
        }

        return redirect()->away($x->campaign->link_url);
    }

    public function open(Request $r, string $code)
    {
        $x = $this->recipient($code);
        if (in_array($x->status, ['sent', 'delivered'], true)) {
            $x->update(['status' => 'read']);
        }

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store']);
    }

    public function chat(Request $r, string $code)
    {
        $l = $this->find(ChatLink::class, $code, 'code');
        if (! $this->isBot($r)) {
            $l->increment('clicks');
        }

        return redirect()->away($l->target);
    }

    public function unsubscribe(string $code)
    {
        $x = $this->recipient($code);

        return view('public.unsubscribe', ['ws' => Tenant::get(), 'done' => (bool) $x->contact?->opted_out_at]);
    }

    public function unsubscribed(string $code)
    {
        $c = $this->recipient($code)->contact;
        if ($c && ! $c->opted_out_at) {
            $c->update(['opted_out_at' => now()]);
            Timelines::add($c, 'optout', 'Berhenti berlangganan lewat email');
            EventBus::fire('contact.opted_out', ['contact' => $c]);
        }

        return back();
    }
}

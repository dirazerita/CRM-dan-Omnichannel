<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversionEvent;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

/** Lacak iklan yang membawa chat, lalu kirim konversinya kembali ke Meta. */
class Attribution
{
    public static function fromReferral(Contact $contact, Conversation $c, array $ref): void
    {
        if (empty($contact->referral)) {
            $contact->update(['referral' => $ref, 'source_detail' => $ref['headline'] ?? $ref['ref'] ?? null]);
        }
        if (! empty($ref['ad_id'])) {
            self::record($contact, 'Lead', 0);
            EventBus::fire('ad.clicked', ['contact' => $contact, 'conversation' => $c, 'data' => $ref]);
        }
    }

    public static function record(?Contact $contact, string $event, float $value): void
    {
        if (! $contact) {
            return;
        }
        $ref = $contact->referral ?? [];
        $e = ConversionEvent::create(['contact_id' => $contact->id, 'event' => $event, 'value' => $value, 'ad_id' => $ref['ad_id'] ?? null, 'click_id' => $ref['click_id'] ?? null]);
        self::sendToMeta($e, $contact);
    }

    /** Conversions API untuk pesan bisnis. Belum diuji ke akun iklan asli. */
    private static function sendToMeta(ConversionEvent $e, Contact $contact): void
    {
        $dataset = Tenant::setting('ads.dataset_id');
        $token = Tenant::secret('ads.token');
        $wa = Channel::where('type', 'whatsapp')->where('is_demo', false)->first();
        if (! $dataset || ! $token || ! $e->click_id || ! $wa) {
            return;
        }
        $r = Http::timeout(20)->post('https://graph.facebook.com/'.config('omni.graph_version')."/{$dataset}/events", ['access_token' => $token, 'data' => [[
            'event_name' => $e->event === 'Lead' ? 'LeadSubmitted' : $e->event, 'event_time' => time(), 'action_source' => 'business_messaging', 'messaging_channel' => 'whatsapp',
            'user_data' => ['whatsapp_business_account_id' => $wa->cred('waba_id'), 'ctwa_clid' => $e->click_id], 'custom_data' => ['currency' => Tenant::get()->currency, 'value' => $e->value],
        ]]]);
        $e->update($r->successful() ? ['status' => 'sent'] : ['status' => 'failed', 'error' => mb_substr((string) ($r->json('error.message') ?? $r->status()), 0, 300)]);
    }
}

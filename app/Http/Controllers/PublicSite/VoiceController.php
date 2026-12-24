<?php

namespace App\Http\Controllers\PublicSite;

use App\Omni\Drivers\Twilio;
use App\Support\Tenant;
use App\Voice\CallFlow;
use Illuminate\Http\Request;

/** Webhook telepon dari Twilio. Setiap permintaan wajib bertanda tangan. */
class VoiceController extends PublicController
{
    public function __invoke(Request $r, string $slug, string $step, ?string $call = null, ?int $leg = null)
    {
        $this->shop($slug);
        $token = (string) Tenant::secret('voice.token');
        abort_unless($token !== '' && hash_equals(Twilio::signature($r->fullUrl(), $r->post(), $token), (string) $r->header('X-Twilio-Signature')), 403, 'Tanda tangan webhook tidak cocok.');

        return response(CallFlow::handle($step, $call, $leg, $r->all()))->header('Content-Type', 'text/xml');
    }
}

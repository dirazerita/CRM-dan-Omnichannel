<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\Payments;
use Illuminate\Http\Request;

class PaymentNoticeController extends Controller
{
    public function midtrans(Request $r)
    {
        return response()->json(['status' => Payments::midtransNotice($r->all())]);
    }

    public function xendit(Request $r)
    {
        return response()->json(['status' => Payments::xenditNotice($r->all(), $r->header('x-callback-token'))]);
    }
}

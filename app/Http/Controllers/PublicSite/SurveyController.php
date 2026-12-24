<?php

namespace App\Http\Controllers\PublicSite;

use App\Models\SurveyResponse;
use App\Services\Surveys;
use App\Support\Tenant;
use Illuminate\Http\Request;

class SurveyController extends PublicController
{
    public function show(string $token)
    {
        $x = $this->find(SurveyResponse::class, $token);

        return view('public.survey', ['ws' => Tenant::get(), 'x' => $x, 's' => $x->survey]);
    }

    public function store(Request $r, string $token)
    {
        $x = $this->find(SurveyResponse::class, $token);
        abort_if($x->answered_at, 422, 'Survei ini sudah Anda isi. Terima kasih.');
        $nps = $x->survey->type === 'nps';
        $d = $r->validate(['score' => 'required|integer|between:'.($nps ? '0,10' : '1,5'), 'comment' => 'nullable|string|max:2000'], ['score.required' => 'Pilih nilainya dulu.']);
        Surveys::answer($x, (int) $d['score'], $d['comment'] ?? null);

        return back();
    }
}

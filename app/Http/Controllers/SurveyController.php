<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Services\Reports;
use App\Services\Surveys;
use Illuminate\Http\Request;

class SurveyController extends Controller
{
    public function index(Request $r)
    {
        [$a, $b] = Reports::range($r->query('rentang', '30d'));
        $q = fn (string $t) => SurveyResponse::whereBetween('created_at', [$a, $b])->whereHas('survey', fn ($s) => $s->where('type', $t));
        $csat = $q('csat')->whereNotNull('answered_at')->get();

        return view('surveys.index', ['surveys' => Survey::withCount(['responses', 'responses as answered_count' => fn ($x) => $x->whereNotNull('answered_at')])->get(), 'csat' => $csat->avg('score'), 'csat_n' => $csat->count(), 'sent' => $q('csat')->count(), 'nps' => Surveys::nps($q('nps')->whereNotNull('answered_at')), 'nps_n' => $q('nps')->whereNotNull('answered_at')->count(),
            'dist' => collect(range(5, 1))->mapWithKeys(fn ($s) => [$s => $csat->where('score', $s)->count()]),
            'rows' => SurveyResponse::whereNotNull('answered_at')->when($r->query('nilai') === 'rendah', fn ($x) => $x->where(fn ($w) => $w->where(fn ($y) => $y->whereHas('survey', fn ($s) => $s->where('type', 'csat'))->where('score', '<=', 2))->orWhere(fn ($y) => $y->whereHas('survey', fn ($s) => $s->where('type', 'nps'))->where('score', '<=', 6))))->with('survey', 'contact', 'user')->latest('answered_at')->paginate(25)->withQueryString()]);
    }

    public function review(Request $r, SurveyResponse $response)
    {
        $response->update($r->validate(['review_note' => 'nullable|string|max:2000']));

        return $this->done('Tindak lanjut disimpan');
    }
}

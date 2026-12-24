<?php

namespace App\Services;

use App\Models\ScoreRule;

class Scoring
{
    public static function apply(string $event, array $ctx): void
    {
        $contact = $ctx['contact'] ?? null;
        if (! $contact) {
            return;
        }
        $text = mb_strtolower((string) ($ctx['message']->body ?? $ctx['data']['tag'] ?? ''));
        $points = 0;
        foreach (ScoreRule::where('event', $event)->where('is_active', true)->get() as $r) {
            if (! $r->keyword || collect(explode(',', mb_strtolower($r->keyword)))->map('trim')->filter()->contains(fn ($k) => str_contains($text, $k))) {
                $points += $r->points;
            }
        }
        if ($points) {
            $contact->update(['score' => max(0, $contact->score + $points)]);
        }
    }
}

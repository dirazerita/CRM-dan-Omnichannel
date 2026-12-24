<?php

namespace App\Support;

use App\Models;
use App\Omni\ChannelTypes;
use App\Services\Actions;
use App\Services\Automation;

/** Daftar pilihan untuk editor syarat dan aksi. */
class Meta
{
    public static function lists(): array
    {
        return [
            'tag' => Models\Tag::orderBy('name')->pluck('name', 'name'), 'user' => Tenant::get()->activeUsers()->pluck('name', 'users.id'), 'team' => Models\Team::orderBy('name')->pluck('name', 'id'), 'priority' => Models\Conversation::PRIORITIES,
            'lifecycle' => Models\LifecycleStage::orderBy('position')->pluck('name', 'id'), 'stage' => Models\Stage::with('pipeline')->orderBy('pipeline_id')->orderBy('position')->get()->mapWithKeys(fn ($s) => [$s->id => $s->pipeline->name.': '.$s->name]),
            'template' => Models\MessageTemplate::where('status', 'APPROVED')->pluck('name', 'id'), 'wa_form' => Models\WaForm::where('status', 'PUBLISHED')->pluck('name', 'id'), 'agent' => Models\AiAgent::pluck('name', 'id'), 'flow' => Models\Flow::whereNotNull('graph')->pluck('name', 'id'), 'sequence' => Models\Sequence::pluck('name', 'id'), 'survey' => Models\Survey::pluck('name', 'id'),
            'hours' => ['open' => 'Sedang buka', 'closed' => 'Sedang tutup'], 'sentiment' => ['positif' => 'Positif', 'netral' => 'Netral', 'negatif' => 'Negatif'], 'bool' => ['1' => 'Ya', '0' => 'Tidak'],
            'channel' => collect(ChannelTypes::all())->map(fn ($c) => $c['label']),
        ];
    }

    public static function automation(): array
    {
        $text = ['contains' => 'mengandung salah satu', 'is' => 'sama dengan', 'not' => 'bukan'];
        $pick = ['is' => 'adalah', 'not' => 'bukan'];

        return ['actions' => Actions::LIST, 'fields' => Automation::FIELDS, 'lists' => self::lists(), 'ops' => ['text' => $text, 'number' => ['gte' => 'minimal', 'lte' => 'maksimal', 'is' => 'sama dengan'], 'default' => $pick]];
    }

    public static function segment(): array
    {
        $l = self::lists();
        $fields = ContactFilter::fields();
        foreach (Models\CustomField::where('entity', 'contact')->orderBy('position')->get() as $f) {
            $fields['custom.'.$f->key] = [$f->label, $f->type === 'number' ? 'number' : 'text'];
        }
        $l['stage'] = $l['lifecycle'];

        return ['fields' => $fields, 'lists' => $l, 'ops' => collect(['text', 'number', 'days', 'birthday', 'bool'])->mapWithKeys(fn ($t) => [$t => ContactFilter::ops($t)])->all() + ['default' => ContactFilter::ops('x')]];
    }

    /** Bersihkan daftar aksi dari formulir. */
    public static function cleanActions(?array $rows): array
    {
        return collect($rows)->filter(fn ($r) => isset(Actions::LIST[$r['type'] ?? '']))->map(fn ($r) => ['type' => $r['type'], 'value' => $r['value'] ?? null])->values()->all();
    }

    public static function cleanRules(?array $rows): array
    {
        return collect($rows)->filter(fn ($r) => ! empty($r['field']))->map(fn ($r) => ['field' => $r['field'], 'op' => $r['op'] ?? 'is', 'value' => $r['value'] ?? null])->values()->all();
    }
}

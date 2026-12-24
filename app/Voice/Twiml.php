<?php

namespace App\Voice;

use App\Support\Tenant;

/** Penyusun jawaban TwiML. Simulator telepon membaca bentuk yang sama. */
class Twiml
{
    private string $x = '';

    public static function make(): self
    {
        return new self;
    }

    private function attrs(array $a): string
    {
        return collect($a)->filter(fn ($v) => $v !== null && $v !== false && $v !== '')->map(fn ($v, $k) => ' '.$k.'="'.e($v === true ? 'true' : (string) $v).'"')->implode('');
    }

    public function tag(string $name, array $attrs = [], string $body = '', bool $raw = false): self
    {
        $this->x .= "<{$name}".$this->attrs($attrs).($body === '' ? '/>' : '>'.($raw ? $body : e($body))."</{$name}>");

        return $this;
    }

    public function say(?string $text): self
    {
        $text = trim((string) $text);

        return $text === '' ? $this : $this->tag('Say', ['language' => 'id-ID', 'voice' => Tenant::setting('voice.tts', 'Google.id-ID-Standard-A')], $text);
    }

    public function gather(array $attrs, string $text): self
    {
        return $this->tag('Gather', $attrs + ['method' => 'POST', 'language' => 'id-ID'], self::make()->say($text)->x, true);
    }

    /** Masuk ke ruang bicara milik panggilan ini. */
    public function room(string $name, array $attrs, array $dial = []): self
    {
        return $this->tag('Dial', $dial, '<Conference'.$this->attrs($attrs + ['beep' => 'false']).'>'.e($name).'</Conference>', true);
    }

    public function __toString(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Response>'.$this->x.'</Response>';
    }
}

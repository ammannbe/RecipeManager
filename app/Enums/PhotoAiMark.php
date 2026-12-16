<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The AI mark of a recipe photo: one value, so a photo is never both. "Enhanced" is a real photo an AI
 * only improved ("Enhance with AI"); "Generated" was created by an AI. Stored as `ai_mark` in the
 * photo JSON, with `is_ai_generated` derived from it for older readers and clients.
 */
enum PhotoAiMark: string implements HasLabel
{
    case Original = 'original';
    case Enhanced = 'enhanced';
    case Generated = 'generated';

    public function getLabel(): string
    {
        return match ($this) {
            PhotoAiMark::Original => __('Original'),
            PhotoAiMark::Enhanced => __('AI enhanced'),
            PhotoAiMark::Generated => __('AI generated'),
        };
    }

    /**
     * Label for photo captions, null for original photos.
     */
    public function caption(): ?string
    {
        return $this === PhotoAiMark::Original ? null : $this->getLabel();
    }

    /**
     * The mark of stored photo data or input (import JSON, MCP, form): `ai_mark` when valid,
     * otherwise the legacy `is_ai_generated` (rows and clients from before the mark existed).
     *
     * @param  array<string, mixed>  $photo
     */
    public static function fromArray(array $photo): self
    {
        $mark = $photo['ai_mark'] ?? null;

        if ($mark instanceof self) {
            return $mark;
        }

        if (is_string($mark) && ($case = self::tryFrom($mark)) !== null) {
            return $case;
        }

        return filter_var($photo['is_ai_generated'] ?? false, FILTER_VALIDATE_BOOLEAN) ? self::Generated : self::Original;
    }

    /**
     * The stored fields: the mark and the flag derived from it.
     *
     * @return array{ai_mark: string, is_ai_generated: bool}
     */
    public function attributes(): array
    {
        return ['ai_mark' => $this->value, 'is_ai_generated' => $this === PhotoAiMark::Generated];
    }
}

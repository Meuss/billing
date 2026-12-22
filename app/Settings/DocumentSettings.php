<?php

namespace App\Settings;

use App\Enums\Language;
use Spatie\LaravelSettings\Settings;

/** Starting content of new Estimates and Contracts. Existing documents keep the copy they were created with. */
class DocumentSettings extends Settings
{
    // Rows of array{fr: string, en: string}. Not a @var: the settings package cannot parse array shapes.
    public array $default_sections;

    // Rows of array{fr: string, en: string}. Not a @var: the settings package cannot parse array shapes.
    public array $default_checklist;

    // Rows of array{title_fr: string, title_en: string, body_fr: string, body_en: string}. Not a @var: the settings package cannot parse array shapes.
    public array $default_clauses;

    public static function group(): string
    {
        return 'documents';
    }

    /** @return list<string> */
    public function sectionsFor(Language $language): array
    {
        return array_column($this->default_sections, $language->value);
    }

    /** @return list<string> */
    public function checklistFor(Language $language): array
    {
        return array_column($this->default_checklist, $language->value);
    }

    /** @return list<array{title: string, body: string}> */
    public function clausesFor(Language $language): array
    {
        return array_map(fn (array $clause): array => [
            'title' => $clause["title_{$language->value}"],
            'body' => (string) $clause["body_{$language->value}"],
        ], $this->default_clauses);
    }
}

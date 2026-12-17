<?php

namespace App\Modules\Learning\Services;

use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use Illuminate\Support\Collection;

/**
 * V14: "What changed" between a version and the one it was copied from. Parts are matched through
 * `copied_from_id`; a part with no match was added, an old part nothing points at was removed.
 */
class VersionDiff
{
    private const FIELDS = [
        'title' => 'Title', 'summary' => 'Summary', 'objectives' => 'What learners will learn', 'category_id' => 'Category',
        'level' => 'Level', 'language' => 'Language', 'language_other' => 'Language', 'estimated_hours' => 'Estimated hours',
        'prerequisites' => 'Before you start', 'issues' => 'What learners get', 'access' => 'Who can join',
        'image_document_id' => 'Course image', 'third_party_material' => 'Material from others',
    ];

    private const ITEM_FIELDS = ['title', 'required', 'body', 'document_id', 'file_mode', 'url', 'video_host_id', 'summary', 'pass_mark', 'max_attempts', 'is_final'];

    /**
     * @return array{base_version_no: int, fields: list<string>, parts: list<array{part: string, title: string, change: string}>}|null
     */
    public function between(Version $version): ?array
    {
        $base = $version->based_on_version_id === null ? null : Version::find($version->based_on_version_id);
        if ($base === null) {
            return null;
        }
        $fields = [];
        foreach (self::FIELDS as $field => $label) {
            if ($this->norm($version->getAttribute($field)) !== $this->norm($base->getAttribute($field))) {
                $fields[] = $label;
            }
        }
        $old = $this->parts($base);
        $new = $this->parts($version);
        $parts = [];
        foreach ($new as $part) {
            $was = $part['from'] === null ? null : ($old[$part['from']] ?? null);
            if ($was === null) {
                $parts[] = ['part' => $part['part'], 'title' => $part['title'], 'change' => 'added'];

                continue;
            }
            if ($was['values'] !== $part['values']) {
                $parts[] = ['part' => $part['part'], 'title' => $part['title'], 'change' => 'changed'];
            } elseif ($was['place'] !== $this->place($part, $new, $old)) {
                $parts[] = ['part' => $part['part'], 'title' => $part['title'], 'change' => 'moved'];
            }
        }
        $kept = $new->pluck('from')->filter()->all();
        foreach ($old as $id => $part) {
            if (! in_array($id, $kept, true)) {
                $parts[] = ['part' => $part['part'], 'title' => $part['title'], 'change' => 'removed'];
            }
        }

        return ['base_version_no' => $base->version_no, 'fields' => array_values(array_unique($fields)), 'parts' => $parts];
    }

    /**
     * Every module, lesson and item, keyed by id: its kind, title, copied-from id, comparable values and place
     * (parent's id plus position).
     *
     * @return Collection<string, array{part: string, title: string, from: ?string, values: array<mixed>, parent: ?string, position: int, place: string}>
     */
    private function parts(Version $version): Collection
    {
        $rows = collect();
        foreach ($version->modules()->with('lessons.items.questions.options')->get() as $m) {
            $rows[$m->id] = ['part' => 'module', 'title' => $m->title, 'from' => $m->copied_from_id, 'values' => [$m->title, $m->summary], 'parent' => null, 'position' => $m->position, 'place' => '/'.$m->position];
            foreach ($m->lessons as $l) {
                $rows[$l->id] = ['part' => 'lesson', 'title' => $l->title, 'from' => $l->copied_from_id, 'values' => [$l->title, $l->summary], 'parent' => $m->id, 'position' => $l->position, 'place' => $m->id.'/'.$l->position];
                foreach ($l->items as $i) {
                    $rows[$i->id] = ['part' => 'item', 'title' => $i->title, 'from' => $i->copied_from_id, 'values' => [...array_map(fn ($f) => $i->getAttribute($f), self::ITEM_FIELDS), $this->questions($i)], 'parent' => $l->id, 'position' => $i->position, 'place' => $l->id.'/'.$i->position];
                }
            }
        }

        return $rows;
    }

    /** The new part's place in the old version's terms: its parent's original id plus its position. */
    private function place(array $part, Collection $new, Collection $old): string
    {
        if ($part['parent'] === null) {
            return '/'.$part['position'];
        }

        return ($new[$part['parent']]['from'] ?? 'new').'/'.$part['position'];
    }

    /**
     * M8.7: a quiz's questions, options and right answers as one comparable value.
     *
     * @return list<array<mixed>>
     */
    private function questions(Item $item): array
    {
        return $item->questions->map(fn ($q) => [$q->kind, $q->text, $q->explanation, $q->options->map(fn ($o) => [$o->text, $o->is_correct])->all()])->all();
    }

    private function norm(mixed $value): string
    {
        return json_encode(is_numeric($value) ? (float) $value : $value) ?: '';
    }
}

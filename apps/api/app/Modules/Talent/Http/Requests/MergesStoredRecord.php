<?php

namespace App\Modules\Talent\Http\Requests;

use App\Modules\Talent\Support\MonthDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Conventional partial PATCH for owned records: fields omitted from the
 * request keep their stored values; an explicit null clears an optional
 * field. The request is merged with the stored record BEFORE validation, so
 * every rule (including cross-field status/date rules) is checked against
 * the record's final state. Another user's record is 404 before validation,
 * so validation errors cannot reveal whether a record exists.
 */
trait MergesStoredRecord
{
    /** @return list<string> Fields this request may set. */
    abstract protected function editableFields(): array;

    /** @return class-string<Model> */
    abstract protected function recordModel(): string;

    abstract protected function routeKey(): string;

    /** @return list<string> Fields cleaned as plain text when present. */
    abstract protected function textFields(): array;

    protected function prepareForValidation(): void
    {
        // Clean only the text fields actually sent (omitted stays omitted).
        $cleaned = [];
        foreach ($this->textFields() as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $cleaned[$field] = SaveTalentProfileRequest::plainText($this->input($field));
            }
        }
        $this->merge($cleaned);

        $id = $this->route($this->routeKey());
        if ($id === null) {
            return; // create (POST): no stored record to merge
        }

        $record = $this->recordModel()::where('user_id', $this->user()->id)->whereKey($id)->first();
        abort_if($record === null, 404);

        $stored = [];
        foreach ($this->editableFields() as $field) {
            if (! $this->has($field)) {
                $value = $record->getAttribute($field);
                $stored[$field] = $value instanceof Carbon ? MonthDate::format($value) : $value;
            }
        }
        $this->merge($stored);
    }
}

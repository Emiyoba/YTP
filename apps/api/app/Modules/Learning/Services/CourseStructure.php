<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningLesson as Lesson;
use App\Modules\Learning\Models\LearningModule as Module;
use App\Modules\Learning\Models\LearningQuizOption as Option;
use App\Modules\Learning\Models\LearningQuizQuestion as Question;
use App\Modules\Learning\Models\LearningVideoHost as VideoHost;
use App\Modules\Mentorship\Services\MentorshipFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A draft's structure (M8.3 §4.2; R5 to R7, C3 to C5, C8, C9): modules → lessons → items. Every change locks the
 * open version, checks the limits and is audited with ids only. Reordering sends the whole tree's order at once.
 */
class CourseStructure
{
    public const MAX_MODULES = 20;

    public const MAX_LESSONS = 20;

    public const MAX_ITEMS = 30;

    public const MAX_QUESTIONS = 50;

    public const MAX_OPTIONS = 8;

    public function __construct(
        private readonly CourseAuthors $authors,
        private readonly Courses $courses,
        private readonly CourseFiles $files,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{title: string, summary?: ?string} $data */
    public function addModule(User $user, string $courseId, array $data): Module
    {
        return $this->change($user, $courseId, 'module.added', function (Course $course, Version $version) use ($data) {
            $count = Module::where('version_id', $version->id)->count();
            $this->limit($count, self::MAX_MODULES, 'A course can have at most '.self::MAX_MODULES.' modules.');

            return Module::create(['version_id' => $version->id, 'position' => $count + 1, ...$data]);
        });
    }

    /** @param array{title?: string, summary?: ?string} $data */
    public function updateModule(User $user, string $courseId, string $moduleId, array $data): Module
    {
        return $this->change($user, $courseId, 'module.changed', function (Course $course, Version $version) use ($moduleId, $data) {
            $module = $this->module($version, $moduleId);
            $module->update($data);

            return $module;
        });
    }

    public function removeModule(User $user, string $courseId, string $moduleId): void
    {
        $this->change($user, $courseId, 'module.removed', function (Course $course, Version $version) use ($user, $moduleId) {
            $module = $this->module($version, $moduleId);
            $docs = Item::whereIn('lesson_id', Lesson::where('module_id', $module->id)->select('id'))->whereNotNull('document_id')->pluck('document_id');
            $module->delete();
            $this->close(Module::where('version_id', $version->id));
            $docs->each(fn ($d) => $this->files->releaseIfUnused($user, $d));

            return $module;
        });
    }

    /** @param array{title: string, summary?: ?string} $data */
    public function addLesson(User $user, string $courseId, string $moduleId, array $data): Lesson
    {
        return $this->change($user, $courseId, 'lesson.added', function (Course $course, Version $version) use ($moduleId, $data) {
            $module = $this->module($version, $moduleId);
            $count = Lesson::where('module_id', $module->id)->count();
            $this->limit($count, self::MAX_LESSONS, 'A module can have at most '.self::MAX_LESSONS.' lessons.');

            return Lesson::create(['module_id' => $module->id, 'position' => $count + 1, ...$data]);
        });
    }

    /** @param array{title?: string, summary?: ?string} $data */
    public function updateLesson(User $user, string $courseId, string $lessonId, array $data): Lesson
    {
        return $this->change($user, $courseId, 'lesson.changed', function (Course $course, Version $version) use ($lessonId, $data) {
            $lesson = $this->lesson($version, $lessonId);
            $lesson->update($data);

            return $lesson;
        });
    }

    public function removeLesson(User $user, string $courseId, string $lessonId): void
    {
        $this->change($user, $courseId, 'lesson.removed', function (Course $course, Version $version) use ($user, $lessonId) {
            $lesson = $this->lesson($version, $lessonId);
            $docs = Item::where('lesson_id', $lesson->id)->whereNotNull('document_id')->pluck('document_id');
            $lesson->delete();
            $this->close(Lesson::where('module_id', $lesson->module_id));
            $docs->each(fn ($d) => $this->files->releaseIfUnused($user, $d));

            return $lesson;
        });
    }

    /** @param array<string, mixed> $data validated by the controller; shaped here per kind */
    public function addItem(User $user, string $courseId, string $lessonId, array $data): Item
    {
        return $this->change($user, $courseId, 'item.added', function (Course $course, Version $version) use ($lessonId, $data) {
            $lesson = $this->lesson($version, $lessonId);
            $count = Item::where('lesson_id', $lesson->id)->count();
            $this->limit($count, self::MAX_ITEMS, 'A lesson can have at most '.self::MAX_ITEMS.' items.');
            $fields = $this->shape($course, $version, (string) $data['kind'], $data, null);

            return Item::create(['lesson_id' => $lesson->id, 'position' => $count + 1, 'kind' => $data['kind'], ...$fields]);
        });
    }

    /** @param array<string, mixed> $data */
    public function updateItem(User $user, string $courseId, string $itemId, array $data): Item
    {
        return $this->change($user, $courseId, 'item.changed', function (Course $course, Version $version) use ($user, $itemId, $data) {
            $item = $this->item($version, $itemId);
            $old = $item->document_id;
            $item->update($this->shape($course, $version, $item->kind, $data, $item));
            if ($old !== null && $old !== $item->document_id) {
                $this->files->releaseIfUnused($user, $old);
            }

            return $item;
        });
    }

    public function removeItem(User $user, string $courseId, string $itemId): void
    {
        $this->change($user, $courseId, 'item.removed', function (Course $course, Version $version) use ($user, $itemId) {
            $item = $this->item($version, $itemId);
            $item->delete();
            $this->close(Item::where('lesson_id', $item->lesson_id));
            if ($item->document_id !== null) {
                $this->files->releaseIfUnused($user, $item->document_id);
            }

            return $item;
        });
    }

    /**
     * The whole tree's order in one request: every module, lesson and item of the draft exactly once. Lessons
     * and items may move to another module or lesson (within limits). Anything missing, extra or repeated means
     * someone else changed the structure: 409.
     *
     * @param  list<array{id: string, lessons: list<array{id: string, items: list<string>}>}>  $tree
     */
    public function reorder(User $user, string $courseId, array $tree): void
    {
        $this->change($user, $courseId, 'order.changed', function (Course $course, Version $version) use ($tree) {
            $modules = Module::where('version_id', $version->id)->pluck('id')->all();
            $lessons = Lesson::whereIn('module_id', $modules)->pluck('id')->all();
            $items = Item::whereIn('lesson_id', $lessons)->pluck('id')->all();
            $sentModules = array_column($tree, 'id');
            $sentLessons = array_merge([], ...array_map(fn ($m) => array_column($m['lessons'], 'id'), $tree));
            $sentItems = array_merge([], ...array_map(fn ($m) => array_merge([], ...array_column($m['lessons'], 'items')), $tree));
            foreach ([[$modules, $sentModules], [$lessons, $sentLessons], [$items, $sentItems]] as [$have, $sent]) {
                $sorted = $sent;
                sort($have);
                sort($sorted);
                abort_unless($have === $sorted, 409, 'Someone else changed this course\'s structure. Reload to see their changes.');
            }
            foreach ($tree as $mi => $m) {
                $this->limit(count($m['lessons']) - 1, self::MAX_LESSONS, 'A module can have at most '.self::MAX_LESSONS.' lessons.');
                Module::whereKey($m['id'])->update(['position' => $mi + 1]);
                foreach ($m['lessons'] as $li => $l) {
                    $this->limit(count($l['items']) - 1, self::MAX_ITEMS, 'A lesson can have at most '.self::MAX_ITEMS.' items.');
                    Lesson::whereKey($l['id'])->update(['module_id' => $m['id'], 'position' => $li + 1]);
                    foreach ($l['items'] as $ii => $i) {
                        Item::whereKey($i)->update(['lesson_id' => $l['id'], 'position' => $ii + 1]);
                    }
                }
            }

            return $version;
        });
    }

    /* Helpers ------------------------------------------------------------------------------------------ */

    /**
     * @template T
     *
     * @param  callable(Course, Version): T  $step
     * @return T
     */
    private function change(User $user, string $courseId, string $what, callable $step): mixed
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course, $what, $step) {
            $version = $this->courses->lockedDraft($course, null);
            $result = $step($course, $version);
            $version->touch();
            VersionLog::author($version->id, $user->id);
            $this->audit->record('learning.structure.changed', $user, $course, metadata: [
                'course_id' => $course->id, 'change' => $what, 'id' => $result instanceof Model ? $result->getKey() : null,
            ]);

            return $result;
        });
    }

    /**
     * The columns an item of `$kind` fills (R5 to R7, C3 to C5). On update, missing keys keep their value.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function shape(Course $course, Version $version, string $kind, array $data, ?Item $item): array
    {
        $get = fn (string $k) => array_key_exists($k, $data) ? $data[$k] : $item?->getAttribute($k);
        $common = ['title' => $get('title'), 'required' => (bool) ($get('required') ?? true)];
        if ($common['title'] === null) {
            throw ValidationException::withMessages(['title' => 'Give the item a title.']);
        }

        return match ($kind) {
            'text' => $common + ['body' => $this->need($get('body'), 'body', 'Write the text.')],
            'file' => $common + $this->fileFields($course, $version, $get('document_id'), $get('file_mode'), $item),
            'video' => $common + $this->videoFields((string) $this->need(array_key_exists('url', $data) ? $data['url'] : ($item?->source_url ?? $item?->url), 'url', 'Give the video\'s address.'))
                + ['summary' => $this->need(mb_strlen((string) $get('summary')) >= 20 ? $get('summary') : null, 'summary', 'Write a summary of the video: at least 20 characters.')],
            'link' => $common + ['url' => MentorshipFiles::checkedLink((string) $this->need($get('url'), 'url', 'Give the website address.'), 'url'), 'summary' => $get('summary')],
            Item::QUIZ => $common + $this->quizFields($version, $data, $item, $common['required']),
            default => throw ValidationException::withMessages(['kind' => 'Choose text, file, video link, website link or quiz.']),
        };
    }

    /**
     * K4, K5, K11: a quiz's pass mark (default 70), attempt limit (default 3; null is unlimited) and final flag. A
     * final quiz must be required; making one final clears the flag on any other quiz of the version.
     *
     * @param  array<string, mixed>  $data
     * @return array{pass_mark: int, max_attempts: ?int, is_final: bool}
     */
    private function quizFields(Version $version, array $data, ?Item $item, bool $required): array
    {
        $pass = array_key_exists('pass_mark', $data) ? $data['pass_mark'] : ($item?->pass_mark ?? Item::DEFAULT_PASS_MARK);
        $max = array_key_exists('max_attempts', $data) ? $data['max_attempts'] : ($item === null ? Item::DEFAULT_MAX_ATTEMPTS : $item->max_attempts);
        $final = (bool) (array_key_exists('is_final', $data) ? $data['is_final'] : ($item?->is_final ?? false));
        if ($final && ! $required) {
            throw ValidationException::withMessages(['is_final' => 'A final quiz must be required. Make it required, or untick "This is the final quiz".']);
        }
        if ($final) {
            Item::whereIn('lesson_id', Lesson::whereIn('module_id', Module::where('version_id', $version->id)->select('id'))->select('id'))
                ->where('is_final', true)->when($item !== null, fn ($q) => $q->whereKeyNot($item->id))->update(['is_final' => false]);
        }

        return ['pass_mark' => (int) $pass, 'max_attempts' => $max === null ? null : (int) $max, 'is_final' => $final];
    }

    /* Quiz questions (M8.7 K1, K2) ------------------------------------------------------------------------ */

    /** @param array{kind: string, text: string, explanation?: ?string, options: list<array{text?: ?string, is_correct?: bool}>} $data */
    public function addQuestion(User $user, string $courseId, string $itemId, array $data): Question
    {
        return $this->change($user, $courseId, 'question.added', function (Course $course, Version $version) use ($itemId, $data) {
            $item = $this->quiz($version, $itemId);
            $count = Question::where('item_id', $item->id)->count();
            $this->limit($count, self::MAX_QUESTIONS, 'A quiz can have at most '.self::MAX_QUESTIONS.' questions.');
            $options = $this->options($data['kind'], $data['options']);
            $question = Question::create(['item_id' => $item->id, 'position' => $count + 1, 'kind' => $data['kind'], 'text' => $data['text'], 'explanation' => $data['explanation'] ?? null]);
            $this->saveOptions($question, $options);

            return $question;
        });
    }

    /** @param array{text?: string, explanation?: ?string, options?: list<array{text?: ?string, is_correct?: bool}>} $data */
    public function updateQuestion(User $user, string $courseId, string $questionId, array $data): Question
    {
        return $this->change($user, $courseId, 'question.changed', function (Course $course, Version $version) use ($questionId, $data) {
            $question = $this->question($version, $questionId);
            $question->update(array_intersect_key($data, array_flip(['text', 'explanation'])));
            if (array_key_exists('options', $data)) {
                $this->saveOptions($question, $this->options($question->kind, $data['options']));
            }

            return $question;
        });
    }

    public function removeQuestion(User $user, string $courseId, string $questionId): void
    {
        $this->change($user, $courseId, 'question.removed', function (Course $course, Version $version) use ($questionId) {
            $question = $this->question($version, $questionId);
            $question->delete();
            $this->close(Question::where('item_id', $question->item_id));

            return $question;
        });
    }

    /** @param list<string> $ids every question of the quiz exactly once, in the new order */
    public function reorderQuestions(User $user, string $courseId, string $itemId, array $ids): void
    {
        $this->change($user, $courseId, 'question.order', function (Course $course, Version $version) use ($itemId, $ids) {
            $item = $this->quiz($version, $itemId);
            $have = Question::where('item_id', $item->id)->pluck('id')->all();
            $sent = $ids;
            sort($have);
            sort($sent);
            abort_unless($have === $sent, 409, 'Someone else changed this quiz. Reload to see their changes.');
            foreach (array_values($ids) as $i => $id) {
                Question::whereKey($id)->update(['position' => $i + 1]);
            }

            return $item;
        });
    }

    /**
     * K1: 2 to 8 options; one answer and true or false have exactly one right option, several answers at least one.
     * True or false always has the options "True" and "False", in that order.
     *
     * @param  list<array{text?: ?string, is_correct?: bool}>  $options
     * @return list<array{text: string, is_correct: bool}>
     */
    private function options(string $kind, array $options): array
    {
        if ($kind === Question::TRUE_FALSE) {
            if (count($options) !== 2) {
                throw ValidationException::withMessages(['options' => 'Say whether "True" or "False" is right.']);
            }
            $options = [['text' => 'True', 'is_correct' => (bool) ($options[0]['is_correct'] ?? false)], ['text' => 'False', 'is_correct' => (bool) ($options[1]['is_correct'] ?? false)]];
        }
        $options = array_map(fn ($o) => ['text' => trim((string) ($o['text'] ?? '')), 'is_correct' => (bool) ($o['is_correct'] ?? false)], array_values($options));
        if (count($options) < 2 || count($options) > self::MAX_OPTIONS) {
            throw ValidationException::withMessages(['options' => 'Give between 2 and '.self::MAX_OPTIONS.' options.']);
        }
        foreach ($options as $o) {
            if ($o['text'] === '') {
                throw ValidationException::withMessages(['options' => 'Write every option, or remove the empty ones.']);
            }
        }
        $right = count(array_filter(array_column($options, 'is_correct')));
        if ($kind !== Question::SEVERAL && $right !== 1) {
            throw ValidationException::withMessages(['options' => 'Mark exactly one right answer.']);
        }
        if ($kind === Question::SEVERAL && $right < 1) {
            throw ValidationException::withMessages(['options' => 'Mark at least one right answer.']);
        }

        return $options;
    }

    /** @param list<array{text: string, is_correct: bool}> $options */
    private function saveOptions(Question $question, array $options): void
    {
        Option::where('question_id', $question->id)->delete();
        foreach ($options as $i => $o) {
            Option::create(['question_id' => $question->id, 'position' => $i + 1, ...$o]);
        }
    }

    /** @return array{document_id: string, file_mode: string} */
    private function fileFields(Course $course, Version $version, mixed $documentId, mixed $mode, ?Item $item): array
    {
        $documentId = (string) $this->need($documentId, 'document_id', 'Upload a file.');
        if ($item?->document_id !== $documentId) {
            $this->files->providerDocument($course, $documentId);
            if ($item === null && $this->files->fileCount($version->id) >= CourseFiles::MAX_FILES) {
                throw ValidationException::withMessages(['document_id' => 'A course can have at most '.CourseFiles::MAX_FILES.' files.']);
            }
        }

        return ['document_id' => $documentId, 'file_mode' => in_array($mode, ['view', 'download'], true) ? $mode : 'view'];
    }

    /**
     * C5: the address must be `https` on an active allowed host. YouTube is stored as its privacy-enhanced
     * address and Vimeo as its plain page; the address given is kept in `source_url`.
     *
     * @return array{url: string, source_url: string, video_host_id: string}
     */
    public static function videoFields(string $address): array
    {
        $url = MentorshipFiles::checkedLink($address, 'url');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $match = VideoHost::where('active', true)->get()->first(fn (VideoHost $h) => in_array($host, array_map('strtolower', $h->domains), true));
        if ($match === null) {
            throw ValidationException::withMessages(['url' => 'Videos can only come from these sites: '.VideoHost::where('active', true)->orderBy('name')->pluck('name')->implode(', ').'.']);
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $normal = match ($match->key) {
            'youtube' => ($id = self::youtubeId($host, $path, $query)) !== null ? 'https://www.youtube-nocookie.com/embed/'.$id : null,
            'vimeo' => preg_match('#^/(?:video/)?(\d{5,12})(?:/|$)#', $path, $m) ? 'https://vimeo.com/'.$m[1] : null,
            default => $url,
        };
        if ($normal === null) {
            throw ValidationException::withMessages(['url' => 'That doesn\'t look like a link to one '.$match->name.' video. Copy the address of the video\'s own page.']);
        }

        return ['url' => $normal, 'source_url' => $url, 'video_host_id' => $match->id];
    }

    /** @param array<string, mixed> $query */
    private static function youtubeId(string $host, string $path, array $query): ?string
    {
        $id = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            is_string($query['v'] ?? null) => $query['v'],
            (bool) preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $path, $m) => $m[1],
            default => null,
        };

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    private function need(mixed $value, string $field, string $message): mixed
    {
        if ($value === null || $value === '') {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $value;
    }

    private function limit(int $count, int $max, string $message): void
    {
        if ($count >= $max) {
            throw ValidationException::withMessages(['limit' => $message]);
        }
    }

    /** Closes gaps after a removal: positions 1..n in the current order (deferred unique constraint). */
    private function close(Builder $siblings): void
    {
        foreach ($siblings->orderBy('position')->pluck('id')->values() as $i => $id) {
            $siblings->getModel()->newQuery()->whereKey($id)->update(['position' => $i + 1]);
        }
    }

    private function module(Version $version, string $id): Module
    {
        $module = Module::whereKey($id)->where('version_id', $version->id)->first();
        abort_if($module === null, 404);

        return $module;
    }

    private function lesson(Version $version, string $id): Lesson
    {
        $lesson = Lesson::whereKey($id)->whereIn('module_id', Module::where('version_id', $version->id)->select('id'))->first();
        abort_if($lesson === null, 404);

        return $lesson;
    }

    private function item(Version $version, string $id): Item
    {
        $item = Item::whereKey($id)->whereIn('lesson_id', Lesson::whereIn('module_id', Module::where('version_id', $version->id)->select('id'))->select('id'))->first();
        abort_if($item === null, 404);

        return $item;
    }

    private function quiz(Version $version, string $id): Item
    {
        $item = $this->item($version, $id);
        abort_unless($item->kind === Item::QUIZ, 404);

        return $item;
    }

    private function question(Version $version, string $id): Question
    {
        $question = Question::whereKey($id)->whereIn('item_id', Item::whereIn('lesson_id', Lesson::whereIn('module_id', Module::where('version_id', $version->id)->select('id'))->select('id'))->select('id'))->first();
        abort_if($question === null, 404);

        return $question;
    }
}

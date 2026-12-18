<?php

namespace Tests\Feature\Learning;

use App\Modules\Learning\Models\LearningReport;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M8.11 private text (M8_11_PLAN E3, D-265), checked from the outside as M7.11 V3 did: after a full flow through the
 * API, a reporter's details are stored only in learning_reports.details and a holder's certificate appeal only in
 * learning_certificates.appeal_text. Every text and JSON column of every table is scanned (audit, events,
 * notifications and jobs included), and no email and no answer to the provider carries either. Notifications are
 * real here (array mailer, sync queue), so the emails can be read.
 */
class M8PrivateTextTest extends IdentityTestCase
{
    use PublishesCourses;

    private const SECRETS = [
        'report details' => 'Reporter-only words: the trainer asked me for money on WhatsApp.',
        'certificate appeal' => 'Appeal-only words: my cousin sat next to me but did not help.',
    ];

    private const HOMES = [
        'report details' => ['learning_reports.details'],
        'certificate appeal' => ['learning_certificates.appeal_text'],
    ];

    public function test_report_details_and_certificate_appeals_stay_in_their_own_column_and_are_never_emailed(): void
    {
        $this->makeTrainer();
        [$course, $slug] = $this->publishCourse();
        $learner = $this->user('youth');
        $enrolment = $this->enrolIn($slug, $learner);
        foreach (collect($this->itemsOf($enrolment, $learner))->where('required', true) as $item) {
            $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/items/{$item['id']}/complete")->assertOk();
        }
        $certificate = $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$enrolment}/certificate", ['name' => 'Mutale Banda'])->assertCreated()->json('data.id');

        // A report with details, acted on by a moderator: the provider is warned and told why, in the moderator's words.
        $report = $this->actingAsFresh($learner)->postJson('/api/v1/learning/reports', [
            'target_type' => 'course', 'target_id' => $course, 'reason' => 'misleading', 'details' => self::SECRETS['report details'],
        ])->assertCreated()->json('data.id');
        $moderator = $this->user('iaz_admin');
        $this->actingAsFresh($moderator)->getJson("/api/v1/admin/learning/moderation/reports/{$report}")->assertOk()
            ->assertJsonPath('data.details', self::SECRETS['report details']);
        $this->resetRateLimits();
        $this->actingAsFresh($moderator)->postJson('/api/v1/admin/learning/moderation/actions', [
            'action' => 'warn_provider', 'target_id' => $this->providerId(), 'reason' => 'Please keep every contact with learners on YTP.', 'report_id' => $report,
        ])->assertCreated();
        $this->assertNotSame('open', LearningReport::findOrFail($report)->status);

        // A revoked certificate, the holder's appeal, decided by a different administrator.
        $admin = $this->user('iaz_admin');
        $second = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/certificates/{$certificate}/revoke", ['reason' => 'The answers were shared in a group.'])->assertOk();
        $this->actingAsFresh($learner)->postJson("/api/v1/learning/certificates/{$certificate}/appeal", ['text' => self::SECRETS['certificate appeal']])->assertOk();
        $this->actingAsFresh($second)->postJson("/api/v1/admin/learning/certificates/{$certificate}/appeal", ['outcome' => 'restored', 'reason' => 'The answers were the learner\'s own.'])->assertOk();

        // What the provider can read: their moderation notices, their notifications and their learners.
        foreach (['/api/v1/learning/moderation', '/api/v1/me/notifications?workspace=learning', $this->courseUrl($course, '/learners'), $this->courseUrl($course)] as $url) {
            $body = $this->actingAsFresh($this->trainer)->getJson($url)->assertOk()->getContent();
            foreach (self::SECRETS as $label => $secret) {
                $this->assertStringNotContainsString($secret, $body, "The provider reads the {$label} at {$url}");
            }
        }

        // Every text and JSON column of every table.
        $found = [];
        $columns = DB::select("SELECT table_name, column_name FROM information_schema.columns c
            WHERE table_schema = 'public' AND data_type IN ('text', 'character varying', 'json', 'jsonb')
              AND EXISTS (SELECT 1 FROM information_schema.tables t WHERE t.table_schema = 'public' AND t.table_name = c.table_name AND t.table_type = 'BASE TABLE')");
        $this->assertGreaterThan(100, count($columns));
        foreach ($columns as $c) {
            $values = DB::table($c->table_name)->whereRaw('"'.$c->column_name.'"::text LIKE ANY (?)', ['{'.implode(',', array_map(fn ($s) => '"%'.$s.'%"', self::SECRETS)).'}'])
                ->pluck($c->column_name);
            foreach ($values as $value) {
                foreach (self::SECRETS as $label => $secret) {
                    if (str_contains((string) $value, $secret)) {
                        $found[$label][] = "{$c->table_name}.{$c->column_name}";
                    }
                }
            }
        }
        foreach (self::HOMES as $label => $homes) {
            $where = array_values(array_unique($found[$label] ?? []));
            sort($where);
            $this->assertSame($homes, $where, "Where the {$label} is stored");
        }

        // The emails sent during the flow carry neither.
        $emails = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertGreaterThan(0, count($emails), 'The flow sends emails');
        foreach ($emails as $email) {
            foreach (self::SECRETS as $label => $secret) {
                $this->assertStringNotContainsString($secret, $email->toString(), "An email carries the {$label}");
            }
        }
    }
}

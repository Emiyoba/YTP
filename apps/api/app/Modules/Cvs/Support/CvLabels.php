<?php

namespace App\Modules\Cvs\Support;

/**
 * Wording printed on CVs, matching the web app's labels (apps/web/src/lib/talent-labels.ts and
 * the education form). Snapshots store the resolved words, so a saved version keeps the wording
 * it had when it was saved.
 */
final class CvLabels
{
    public const SECTIONS = [
        'experience' => 'Experience',
        'education' => 'Education',
        'certifications' => 'Certifications',
        'skills' => 'Skills',
        'languages' => 'Languages',
        'projects' => 'Projects',
        'links' => 'Links',
        'referees' => 'Referees',
    ];

    private const EDUCATION_LEVELS = [
        'secondary' => 'Secondary school', 'certificate' => 'Certificate', 'diploma' => 'Diploma',
        'advanced_diploma' => 'Advanced diploma', 'bachelors' => "Bachelor's degree", 'honours' => 'Honours degree',
        'postgraduate_diploma' => 'Postgraduate diploma', 'masters' => "Master's degree", 'doctorate' => 'Doctorate',
        'other' => 'Other',
    ];

    private const EDUCATION_STATUSES = [
        'in_progress' => 'Currently studying', 'completed' => 'Completed',
        'awaiting_results' => 'Awaiting results', 'discontinued' => 'Discontinued',
    ];

    private const EXPERIENCE_TYPES = [
        'employment' => 'Employment', 'internship' => 'Internship', 'attachment' => 'Attachment',
        'volunteering' => 'Volunteering', 'freelancing' => 'Freelancing', 'entrepreneurship' => 'Own business',
        'leadership' => 'Leadership role', 'community' => 'Community work', 'informal' => 'Informal work',
    ];

    private const PROJECT_TYPES = [
        'academic' => 'Academic project', 'practical' => 'Practical project', 'research' => 'Research',
        'achievement' => 'Achievement or award', 'other' => 'Other',
    ];

    private const LINK_KINDS = [
        'portfolio' => 'Portfolio', 'linkedin' => 'LinkedIn', 'github' => 'GitHub', 'website' => 'Website', 'other' => 'Other',
    ];

    private const PROFICIENCY = ['beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced', 'expert' => 'Expert'];

    private const EXPERIENCE_BANDS = ['lt_1' => 'Less than 1 year', '1_2' => '1–2 years', '3_5' => '3–5 years', 'gt_5' => 'More than 5 years'];

    private const LANGUAGE_LEVELS = ['basic' => 'Basic', 'intermediate' => 'Intermediate', 'fluent' => 'Fluent'];

    public static function educationLevel(?string $v): ?string
    {
        return $v === null ? null : (self::EDUCATION_LEVELS[$v] ?? $v);
    }

    public static function educationStatus(?string $v): ?string
    {
        return $v === null ? null : (self::EDUCATION_STATUSES[$v] ?? $v);
    }

    public static function experienceType(?string $v): ?string
    {
        return $v === null ? null : (self::EXPERIENCE_TYPES[$v] ?? $v);
    }

    public static function projectType(?string $v): ?string
    {
        return $v === null ? null : (self::PROJECT_TYPES[$v] ?? $v);
    }

    public static function linkKind(?string $v): ?string
    {
        return $v === null ? null : (self::LINK_KINDS[$v] ?? $v);
    }

    public static function proficiency(?string $v): ?string
    {
        return $v === null ? null : (self::PROFICIENCY[$v] ?? $v);
    }

    public static function experienceBand(?string $v): ?string
    {
        return $v === null ? null : (self::EXPERIENCE_BANDS[$v] ?? $v);
    }

    /** "Fluent (spoken), writing: Intermediate", "First language (signed)". */
    public static function language(string $mode, ?string $level, ?string $written, bool $first): string
    {
        $parts = [($first ? 'First language' : (self::LANGUAGE_LEVELS[$level ?? ''] ?? (string) $level)).' ('.($mode === 'signed' ? 'signed' : 'spoken').')'];
        if ($mode !== 'signed' && $written !== null && $written !== 'none') {
            $parts[] = 'writing: '.(self::LANGUAGE_LEVELS[$written] ?? $written);
        }

        return implode(', ', $parts);
    }
}

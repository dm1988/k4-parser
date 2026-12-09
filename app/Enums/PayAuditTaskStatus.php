<?php

namespace App\Enums;

/**
 * Where one pay audit preparation task stands, computed from saved records on every visit.
 */
enum PayAuditTaskStatus: string
{
    /** The pilot has to supply a fact or record. */
    case NeedsInput = 'needs_input';

    /** The pilot has to look at something and decide. */
    case NeedsReview = 'needs_review';

    /** Unsupported by this version: the pilot cannot finish it here. */
    case Unsupported = 'unsupported';

    case Complete = 'complete';

    /** Nothing in these dates calls for it. */
    case NotApplicable = 'not_applicable';

    /** Facts the schedule cannot show, recorded only when they happened. */
    case IfApplicable = 'if_applicable';

    public function label(): string
    {
        return match ($this) {
            self::NeedsInput => 'Needs input',
            self::NeedsReview => 'Needs review',
            self::Unsupported => 'Unsupported',
            self::Complete => 'Complete',
            self::NotApplicable => 'Not applicable',
            self::IfApplicable => 'If it applies',
        };
    }

    /** Whether the pilot still has something to do. */
    public function isOpen(): bool
    {
        return $this === self::NeedsInput || $this === self::NeedsReview;
    }

    /** Whether the task counts toward preparation progress. */
    public function isCounted(): bool
    {
        return $this !== self::NotApplicable && $this !== self::IfApplicable;
    }

    /**
     * The status a group of tasks shows: the most pressing one among them.
     *
     * @param  list<self>  $statuses
     */
    public static function worst(array $statuses): self
    {
        foreach ([self::NeedsInput, self::NeedsReview, self::Unsupported, self::Complete, self::IfApplicable] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return self::NotApplicable;
    }
}

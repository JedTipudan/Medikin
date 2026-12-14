<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

/**
 * Immutable event payload dispatched when a medication activity is recorded or corrected.
 */
final class ActivityEvent
{
    public function __construct(
        public readonly string $eventName,        // e.g. MedicationTaken, MedicationGiven, MedicationSkipped, MedicationMissed, MedicationActivityCorrected
        public readonly int $userId,
        public readonly array $activity,
        public readonly array $medication,
        public readonly ?string $previousStatus = null,
        public readonly ?string $correctionReason = null,
        public readonly string $platform = 'web'
    ) {}
}

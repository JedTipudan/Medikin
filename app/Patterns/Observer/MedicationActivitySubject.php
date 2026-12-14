<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

/**
 * PATTERN 3: OBSERVER (Behavioral Design Pattern)
 * Subject that maintains a list of attached observers and notifies them
 * whenever a medication activity event occurs.
 */
final class MedicationActivitySubject
{
    /** @var array<string, ActivityObserverInterface> */
    private array $observers = [];

    public function attach(ActivityObserverInterface $observer): void
    {
        $this->observers[spl_object_hash($observer)] = $observer;
    }

    public function detach(ActivityObserverInterface $observer): void
    {
        unset($this->observers[spl_object_hash($observer)]);
    }

    public function notify(ActivityEvent $event): void
    {
        foreach ($this->observers as $observer) {
            $observer->update($event);
        }
    }

    /**
     * Convenience helper that attaches MediKin's four standard domain observers.
     */
    public static function createDefault(): self
    {
        $subject = new self();
        $subject->attach(new InventoryObserver());
        $subject->attach(new DashboardObserver());
        $subject->attach(new ActivityHistoryObserver());
        $subject->attach(new AuditObserver());
        return $subject;
    }
}

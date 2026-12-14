<?php
declare(strict_types=1);

namespace App\Patterns\Observer;

/**
 * PATTERN 3: OBSERVER (Behavioral Design Pattern)
 * Observer contract implemented by components that react to medication activity events.
 */
interface ActivityObserverInterface
{
    public function update(ActivityEvent $event): void;
}

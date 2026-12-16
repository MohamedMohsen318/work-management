<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TicketStatus: string
{
    use HasOptions;

    case Open = 'open';
    case InProgress = 'in_progress';
    case WaitingForOperations = 'waiting_for_operations';
    case WaitingForCustomerResponse = 'waiting_for_customer_response';
    case OnHold = 'on_hold';
    case Reopened = 'reopened';
    case Resolved = 'resolved';
    /** Not published yet: private to its creator, and kept out of every open list, counter and notification. */
    case Draft = 'draft';
    /** A resolved ticket put away: counts as closed (leaves the open lists) and can be restored to Open. */
    case Archived = 'archived';

    public static function langKey(): string
    {
        return 'ticket_status';
    }

    /** The party responsible while the ticket sits in this status (null = clock is not running). */
    public function workflowOwner(): ?WorkflowOwner
    {
        return match ($this) {
            self::Open, self::WaitingForOperations => WorkflowOwner::Operations,
            self::InProgress, self::Reopened => WorkflowOwner::Tech,
            self::WaitingForCustomerResponse => WorkflowOwner::Customer,
            self::OnHold, self::Resolved, self::Draft, self::Archived => null,
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Resolved, self::Archived], true);
    }

    public function isDraft(): bool
    {
        return $this === self::Draft;
    }

    /** The one draft/closed rule: open work is anything that is neither closed nor a draft. */
    public function isOpen(): bool
    {
        return ! $this->isClosed() && ! $this->isDraft();
    }

    /** @return list<string> Stored values of every status for which isOpen() is false. */
    public static function notOpenValues(): array
    {
        return array_values(array_map(
            static fn (self $status): string => $status->value,
            array_filter(self::cases(), static fn (self $status): bool => ! $status->isOpen()),
        ));
    }

    /** Resolving is its own action (result + summary), not an entry of allowedTransitions(). */
    public function canBeResolved(): bool
    {
        return $this->isOpen();
    }

    public function isArchived(): bool
    {
        return $this === self::Archived;
    }

    public function isWaiting(): bool
    {
        return in_array($this, [self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold], true);
    }

    /**
     * The status machine. Resolved is never a target here: see canBeResolved() and Ticket::resolve().
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        $targets = match ($this) {
            self::Open => [self::InProgress, self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold],
            self::InProgress, self::Reopened => [self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold],
            // A waiting ticket can be picked up again, handed to the other party, or parked.
            self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold => [
                self::InProgress, self::Open, self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold,
            ],
            self::Resolved => [self::Reopened, self::Archived],
            self::Draft => [self::Open],
            self::Archived => [self::Open],
        };

        return array_values(array_filter($targets, fn (self $status): bool => $status !== $this));
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}

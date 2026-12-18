<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketStatus: string
{
    use HasOptions;

    case Open = 'open';
    case InProgress = 'in_progress';

    case WaitingForTechnical = 'waiting_for_technical';
    case WaitingForOperations = 'waiting_for_operations';
    case WaitingForCustomerResponse = 'waiting_for_customer_response';
    case OnHold = 'on_hold';
    case Reopened = 'reopened';
    case Resolved = 'resolved';

    case Draft = 'draft';

    case Archived = 'archived';

    public static function langKey(): string
    {
        return 'ticket_status';
    }

    public function owner(): ?WorkflowOwner
    {
        return match ($this) {
            self::Open, self::WaitingForOperations => WorkflowOwner::Operations,
            self::InProgress, self::WaitingForTechnical, self::Reopened => WorkflowOwner::Tech,
            self::WaitingForCustomerResponse => WorkflowOwner::Customer,
            self::OnHold, self::Resolved, self::Draft, self::Archived => null,
        };
    }

    public function workflowOwner(): ?WorkflowOwner
    {
        return $this->owner();
    }

    public function holdingKind(): ?TeamKind
    {
        return match ($this) {
            self::Open, self::WaitingForOperations, self::WaitingForCustomerResponse => TeamKind::Operations,
            self::InProgress, self::WaitingForTechnical, self::Reopened => TeamKind::Technical,
            self::Draft, self::OnHold, self::Resolved, self::Archived => null,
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

    public function canBeResolved(): bool
    {
        return in_array(self::Resolved, $this->allowedTransitions(), true);
    }

    public function isArchived(): bool
    {
        return $this === self::Archived;
    }

    public function isWaiting(): bool
    {
        return in_array($this, [
            self::WaitingForTechnical, self::WaitingForOperations, self::WaitingForCustomerResponse, self::OnHold,
        ], true);
    }

    /**
     * The status machine: every status this one may move to for somebody. Role and team kind are applied by
     * transitionsFor(); this is the first of the two refusals in TicketWorkflowService::guard().
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        $targets = match ($this) {
            self::Draft => [self::Open],
            self::Open => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],
            self::WaitingForTechnical => [self::InProgress, self::WaitingForOperations, self::OnHold, self::Resolved],
            self::InProgress => [self::WaitingForOperations, self::OnHold, self::Resolved],
            self::WaitingForOperations => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],
            self::WaitingForCustomerResponse => [self::WaitingForTechnical, self::WaitingForOperations, self::OnHold, self::Resolved],
            self::OnHold => [self::Open, self::WaitingForTechnical, self::WaitingForOperations],
            self::Reopened => [self::InProgress],
            self::Resolved => [self::Reopened, self::Archived],
            self::Archived => [self::Open],
        };

        return array_values(array_filter($targets, fn (self $status): bool => $status !== $this));
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * The role map: for one role and the team kind that holds the ticket, which targets each status allows.
     * Written from the twenty-seven rows, in order; the comment on each row is its number there.
     *
     * OM = operations manager, TM = technical manager, OM/TM = the manager whose kind matches the holding team
     * (only rows that leave a status with no owner). The owner passes every legal row. No member of either team
     * changes a status at all. A draft row belongs to its creator, which no role map can express: the service
     * enforces that one with the existing DraftAccess rule.
     *
     * @return array<string, list<self>>
     */
    public static function transitionsFor(UserRole $role, ?TeamKind $holding): array
    {
        if ($role === UserRole::Owner) {
            return self::allRows();
        }

        $manager = match ($role) {
            UserRole::OperationsTeamManager => TeamKind::Operations,
            UserRole::TechnicalTeamManager => TeamKind::Technical,
            default => null,
        };

        if ($manager === null) {
            return [];
        }

        $ownerless = $manager === $holding;

        $rows = [];

        if ($manager === TeamKind::Operations) {
            $rows += [

                self::Open->value => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],

                self::WaitingForOperations->value => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],

                self::WaitingForCustomerResponse->value => [self::WaitingForTechnical, self::WaitingForOperations, self::OnHold, self::Resolved],
            ];
        }

        if ($manager === TeamKind::Technical) {
            $rows += [

                self::WaitingForTechnical->value => [self::InProgress, self::WaitingForOperations, self::OnHold, self::Resolved],

                self::InProgress->value => [self::WaitingForOperations, self::OnHold, self::Resolved],

                self::Reopened->value => [self::InProgress],
            ];
        }

        if ($ownerless) {

            $rows[self::OnHold->value] = [self::Open, self::WaitingForTechnical, self::WaitingForOperations];

            $rows[self::Resolved->value] = [self::Reopened, self::Archived];

            $rows[self::Archived->value] = [self::Open];
        }

        return $rows;
    }

    /** May this role make this move on a ticket held by this team kind? @see transitionsFor() */
    public static function canTransition(UserRole $role, self $from, self $to, ?TeamKind $holding): bool
    {
        if (! $from->canTransitionTo($to)) {
            return false;
        }

        return in_array($to, self::transitionsFor($role, $holding)[$from->value] ?? [], true);
    }

    /**
     * Every row  as one map: the machine, with Resolved and Archived included as targets.
     *
     * @return array<string, list<self>>
     */
    private static function allRows(): array
    {
        $rows = [];

        foreach (self::cases() as $status) {
            $rows[$status->value] = $status->allowedTransitions();
        }

        return $rows;
    }
}

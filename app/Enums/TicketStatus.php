<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The ten ticket statuses, and the two facts the whole workflow is built on (paper 4.1 and 4.2):
 * who holds the clock in a status, and which team kind holds the ticket. Both live here and nowhere else.
 *
 * The transition table is written once, in transitionsFor(), straight from the twenty-seven rows of paper 4.2.
 * The machine (allowedTransitions) and the role map (transitionsFor) are projections of that table, so a policy, a
 * Blade form and the matrix test cannot drift apart.
 */
enum TicketStatus: string
{
    use HasOptions;

    case Open = 'open';
    case InProgress = 'in_progress';
    /** Handed to the technical team and not picked up yet: the queue between operations and technical. */
    case WaitingForTechnical = 'waiting_for_technical';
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

    /** The party responsible while the ticket sits in this status (null = nobody's clock is running). */
    public function owner(): ?WorkflowOwner
    {
        return match ($this) {
            self::Open, self::WaitingForOperations => WorkflowOwner::Operations,
            self::InProgress, self::WaitingForTechnical, self::Reopened => WorkflowOwner::Tech,
            self::WaitingForCustomerResponse => WorkflowOwner::Customer,
            self::OnHold, self::Resolved, self::Draft, self::Archived => null,
        };
    }

    /**
     * The same answer under its original name. Kept because StatsService, the reports and the history table read it,
     * and because one rule with two names is better than two methods that can disagree.
     */
    public function workflowOwner(): ?WorkflowOwner
    {
        return $this->owner();
    }

    /**
     * The team kind that must hold a ticket in this status (paper 4.1). Null means the rule does not apply: a draft
     * keeps its creator's team, and on_hold, resolved and archived keep whatever team the ticket had.
     */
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

    /**
     * Resolving is its own action (result + summary), so it has its own entry point, but it is still a row of the
     * table: a status can be resolved exactly when Resolved is one of its legal targets. on_hold is not, on purpose
     * (paper 4.2: resume first, then resolve).
     */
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
     * Written from the twenty-seven rows of paper 4.2, in order; the comment on each row is its number there.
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
            default => null, // a member changes no status
        };

        if ($manager === null) {
            return [];
        }

        $ownerless = $manager === $holding; // OM/TM rows: the manager of the team that holds the ticket

        // Row 1 (draft -> open) is not in the role map on purpose: its actor is the ticket's creator, which no role
        // can express. TicketWorkflowService checks authorship first for a draft, before the role map.
        $rows = [];

        if ($manager === TeamKind::Operations) {
            $rows += [
                // 2-5  open -> waiting_for_technical, waiting_for_customer_response, on_hold, resolved
                self::Open->value => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],
                // 13-16 waiting_for_operations -> ...
                self::WaitingForOperations->value => [self::WaitingForTechnical, self::WaitingForCustomerResponse, self::OnHold, self::Resolved],
                // 17-20 waiting_for_customer_response -> ...
                self::WaitingForCustomerResponse->value => [self::WaitingForTechnical, self::WaitingForOperations, self::OnHold, self::Resolved],
            ];
        }

        if ($manager === TeamKind::Technical) {
            $rows += [
                // 6-9  waiting_for_technical -> in_progress, waiting_for_operations, on_hold, resolved
                self::WaitingForTechnical->value => [self::InProgress, self::WaitingForOperations, self::OnHold, self::Resolved],
                // 10-12 in_progress -> waiting_for_operations, on_hold, resolved
                self::InProgress->value => [self::WaitingForOperations, self::OnHold, self::Resolved],
                // 24   reopened -> in_progress
                self::Reopened->value => [self::InProgress],
            ];
        }

        if ($ownerless) {
            // 21-23 on_hold -> open, waiting_for_technical, waiting_for_operations
            $rows[self::OnHold->value] = [self::Open, self::WaitingForTechnical, self::WaitingForOperations];
            // 25-26 resolved -> reopened, archived
            $rows[self::Resolved->value] = [self::Reopened, self::Archived];
            // 27   archived -> open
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
     * Every row of paper 4.2 as one map: the machine, with Resolved and Archived included as targets.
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

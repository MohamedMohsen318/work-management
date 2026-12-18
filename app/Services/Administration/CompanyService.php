<?php

declare(strict_types=1);

namespace App\Services\Administration;

use App\Enums\CompanyStatus;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\CompanyMerge;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Rules\CompanyRuleException;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompanyService
{
    public function __construct(
        private readonly ActivityRecorder $activity,
        private readonly IssueClusterService $clusters,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): Company
    {
        return DB::transaction(function () use ($data): Company {
            $name = $this->cleanName((string) $data['name']);

            $company = new Company([
                'name' => $name,
                'slug' => $this->uniqueSlug($data['slug'] ?? null, $name),
                'contact_name' => $data['contact_name'] ?? null,
                'contact_email' => $data['contact_email'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'status' => $data['status'] ?? CompanyStatus::Active->value,
                'notes' => $data['notes'] ?? null,
            ]);

            $company->save();

            return $company->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Company $company, array $data, User $actor): Company
    {
        return DB::transaction(function () use ($company, $data): Company {
            $locked = Company::query()->lockForUpdate()->findOrFail((int) $company->getKey());

            foreach (['contact_name', 'contact_email', 'contact_phone', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            if (array_key_exists('name', $data)) {
                $name = $this->cleanName((string) $data['name']);

                if ($name !== $locked->name) {
                    $locked->name = $name;

                    $locked->slug = $this->uniqueSlug($data['slug'] ?? null, $name, (int) $locked->getKey());
                }
            }

            if (array_key_exists('slug', $data) && $data['slug'] !== null && $data['slug'] !== '') {
                $locked->slug = $this->uniqueSlug((string) $data['slug'], $locked->name, (int) $locked->getKey());
            }

            if (array_key_exists('status', $data)) {
                $locked->status = $data['status'];
            }

            $locked->save();

            return $locked->refresh();
        });
    }

    public function changeStatus(Company $company, CompanyStatus $status, User $actor): Company
    {
        return DB::transaction(function () use ($company, $status): Company {
            $locked = Company::query()->lockForUpdate()->findOrFail((int) $company->getKey());
            $locked->status = $status;
            $locked->save();

            return $locked->refresh();
        });
    }

    public function delete(Company $company, User $actor): void
    {
        DB::transaction(function () use ($company): void {
            $locked = Company::query()->lockForUpdate()->findOrFail((int) $company->getKey());
            $live = $locked->tickets()->where('status', '!=', TicketStatus::Archived->value)->count();

            if ($live > 0) {
                throw CompanyRuleException::hasLiveTickets($live);
            }

            $locked->delete();
        });
    }

    public function merge(Company $from, Company $into, User $actor): Company
    {
        return DB::transaction(function () use ($from, $into, $actor): Company {
            if ((int) $from->getKey() === (int) $into->getKey()) {
                throw CompanyRuleException::mergeIntoSelf();
            }

            $locked = Company::query()->whereKey([$from->getKey(), $into->getKey()])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked->get($from->getKey()) ?? Company::query()->findOrFail((int) $from->getKey());
            $target = $locked->get($into->getKey()) ?? Company::query()->findOrFail((int) $into->getKey());
            $ticketIds = Ticket::withTrashed()->where('company_id', $source->getKey())->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $moved = Ticket::withTrashed()->whereKey($ticketIds)->update(['company_id' => $target->getKey()]);

            if ($moved !== count($ticketIds)) {
                throw new \RuntimeException('The company merge did not move every selected ticket.');
            }

            $target->fill([
                'contact_name' => $target->contact_name ?: $source->contact_name,
                'contact_email' => $target->contact_email ?: $source->contact_email,
                'contact_phone' => $target->contact_phone ?: $source->contact_phone,
            ])->save();

            $source->delete();

            $clustersMoved = $this->clusters->mergeForCompany($source, $target, $actor);

            CompanyMerge::query()->create([
                'from_company_id' => $source->getKey(),
                'into_company_id' => $target->getKey(),
                'from_name' => $source->name,
                'from_slug' => $source->slug,
                'tickets_moved' => count($ticketIds),
                'clusters_moved' => $clustersMoved,
                'merged_by' => $actor->getKey(),
                'merged_at' => now(),
            ]);

            foreach (Ticket::withTrashed()->whereKey($ticketIds)->get() as $ticket) {
                $this->activity->record($ticket, TicketActivityAction::CompanyChanged, $actor, [
                    'from' => $source->name,
                    'to' => $target->name,
                    'name' => $target->name,
                ]);
            }

            return $target->refresh();
        });
    }

    private function cleanName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name));

        return $collapsed === null ? trim($name) : $collapsed;
    }

    private function uniqueSlug(?string $given, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug((string) ($given ?? ''));
        $base = $base === '' ? Str::slug($name) : $base;
        $base = $base === '' ? 'company-'.substr(sha1($name), 0, 8) : Str::limit($base, 140, '');

        $slug = $base;
        $n = 1;

        while (Company::query()->where('slug', $slug)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $n++;
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\CompanyStatus;
use App\Enums\TicketStatus;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use App\Services\Administration\CompanyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The companies screen: every role reads it, the owner and the operations manager change it.
 * A company is addressed by id everywhere, never by slug, so reusing a slug after a soft delete cannot point an old
 * bookmark at a different customer (2.1).
 */
class CompanyController extends Controller
{
    public function __construct(private readonly CompanyService $companies) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Company::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
        ]);

        return view('companies.index', [
            'companies' => Company::query()
                ->search($filters['q'] ?? null)
                ->withStatus($filters['status'] ?? null)
                ->withCount(['tickets' => fn ($q) => $q->visibleTo($request->user())->where('status', '!=', TicketStatus::Draft->value)])
                ->orderBy('name')->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
            'filters' => array_filter($filters, static fn ($v): bool => $v !== null && $v !== ''),
            'statuses' => CompanyStatus::cases(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Company::class);

        return view('companies.create', ['statuses' => CompanyStatus::cases()]);
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        $company = $this->companies->create($request->validated(), $request->user());

        return redirect()->route('companies.edit', $company)->with('success', __('company.flash.created', ['name' => $company->name]));
    }

    public function edit(Request $request, Company $company): View
    {
        $this->authorize('view', $company);

        $tickets = $company->tickets()->visibleTo($request->user())->where('status', '!=', TicketStatus::Draft->value);

        return view('companies.edit', [
            'company' => $company,
            'statuses' => CompanyStatus::cases(),
            'targets' => Company::query()->whereKeyNot($company->getKey())->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'tickets' => (clone $tickets)->with('team')->latest('id')->limit(20)->get(),
            'ticketCount' => $tickets->count(),
            'merges' => $company->mergesInto()->with('intoCompany', 'mergedBy')->latest('id')->get(),
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse
    {
        $this->companies->update($company, $request->validated(), $request->user());

        return back()->with('success', __('ui.flash.saved'));
    }

    public function changeStatus(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('changeStatus', $company);

        $data = $request->validate(['status' => ['required', Rule::enum(CompanyStatus::class)]]);

        $this->companies->changeStatus($company, CompanyStatus::from($data['status']), $request->user());

        return back()->with('success', __('company.flash.status_saved'));
    }

    public function destroy(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);
        $this->companies->delete($company, $request->user());

        return redirect()->route('companies.index')->with('success', __('company.flash.deleted', ['name' => $company->name]));
    }

    public function merge(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('merge', $company);

        $data = $request->validate([
            'into_company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')->whereNot('id', $company->getKey())],
        ]);

        $target = Company::query()->findOrFail((int) $data['into_company_id']);

        $this->companies->merge($company, $target, $request->user());

        return redirect()->route('companies.edit', $target)
            ->with('success', __('company.flash.merged', ['from' => $company->name, 'into' => $target->name]));
    }
}
